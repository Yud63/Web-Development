<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Enums\InvoicePart;
use Modules\Accounting\Enums\InvoiceType;
use Modules\Accounting\Enums\PostingRequestStatus as Status;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Models\PostingRequest;
use Modules\Accounting\Support\Money;

/** Nhận hóa đơn từ Invoicing và lập bút toán công nợ (ACC-MF-02 bước 1 đến 3). */
final class PostingRequestService
{
    public function __construct(
        private UnitAccess $access,
        private Periods $periods,
        private EntryService $entries,
        private AccountMappings $mappings,
        private Audit $audit,
        private Outbox $outbox,
    ) {}

    /**
     * Invoicing gọi hàm này với thông điệp invoice.posting_requested (docs/design/API.md).
     * Gửi lại cùng hóa đơn và phiên bản thì trả về kết quả đã có, không tạo thêm.
     */
    public function receive(array $message): PostingRequest
    {
        $message = $this->validated($message);
        $hash = hash('sha256', json_encode(array_diff_key($message, ['event_id' => 1, 'occurred_at' => 1])));
        if ($existing = $this->existing($message)) {
            return $this->sameContent($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($message, $hash): PostingRequest {
                $request = PostingRequest::create(array_intersect_key($message, array_flip(['unit_id', 'event_id',
                    'source_module', 'source_type', 'source_id', 'source_version']))
                    + ['payload' => $message, 'payload_hash' => $hash, 'status' => Status::Received]);
                $versions = $this->lockVersions($request);
                if ($versions->contains(fn ($other) => $other->source_version > $request->source_version)) {
                    $request->status = Status::Superseded; // Bản cũ tới sau bản mới.
                } else {
                    // Bản trước chưa có bút toán thì bỏ, chỉ xử lý bản mới.
                    $versions->filter(fn ($other) => $other->status->draftable())
                        ->each(fn ($other) => $other->update(['status' => Status::Superseded]));
                    try {
                        $this->check($request);
                    } catch (AccountingException $e) {
                        $this->hold($request, $e);
                    }
                }
                $request->save();
                $this->audit->record($request->unit_id, null, 'posting_request', $request->id, 'received', null, $request->status->value, $request->error_message);

                return $request;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // Hai lần gửi đến cùng lúc: lần sau nhận kết quả của lần trước.
            return $this->sameContent($this->existing($message) ?? throw $e, $hash);
        }
    }

    /**
     * Kế toán viên lập bút toán từ hóa đơn. Bấm nhiều lần chỉ có một bút toán.
     * Thiếu tài khoản hoặc kỳ đã khóa thì hóa đơn chuyển sang Treo kèm lý do, không ném lỗi.
     */
    public function draft(User $user, string $id, string $entryDate): PostingRequest
    {
        return DB::transaction(function () use ($user, $id, $entryDate): PostingRequest {
            $request = PostingRequest::visibleTo($user)->lockForUpdate()->findOrFail($id);
            $this->access->authorize($user, $request->unit_id, AccountingPermission::CreateEntries);
            if (in_array($request->status, [Status::Drafted, Status::Posted], true)) {
                return $request;
            }
            if (! $request->status->draftable()) {
                throw new AccountingException('source_changed', 'Phiên bản hóa đơn này không còn hiệu lực.');
            }
            $from = $request->status->value;
            try {
                // Transaction con: lỗi giữa chừng thì không để lại bút toán dở.
                $entry = DB::transaction(function () use ($user, $request, $entryDate): Entry {
                    $this->check($request);

                    return $this->entry($user, $request, $entryDate);
                });
                $request->fill(['status' => Status::Drafted, 'entry_id' => $entry->id, 'error_code' => null, 'error_message' => null]);
            } catch (AccountingException $e) {
                $this->hold($request, $e);
            }
            $request->save();
            $this->audit->record($request->unit_id, $user->id, 'posting_request', $request->id, $request->status->value,
                $from, $request->status->value, $request->error_message);

            return $request;
        }, 3);
    }

    /** Bước 2 và 3: chọn tài khoản theo loại hóa đơn, đưa tiền trước thuế, thuế và tổng vào đúng bên. */
    private function entry(User $user, PostingRequest $request, string $entryDate): Entry
    {
        $period = $this->periods->forDate($request->unit_id, $entryDate);
        if (! $period->status->acceptsPosting()) {
            throw new AccountingException('period_closed', "Kỳ {$period->period_no}/{$period->fiscal_year} đã khóa.");
        }
        $type = $request->source_type;
        $payload = $request->payload;
        $sums = $this->sums($payload);
        $lines = [];
        foreach ([InvoicePart::Total, InvoicePart::Net, InvoicePart::Tax] as $part) {
            if ($part === InvoicePart::Tax && $sums['tax']->equals($sums['zero'])) {
                continue; // Hóa đơn không có thuế.
            }
            // Bán: tổng ở bên Nợ (131). Mua: tổng ở bên Có (331). Hai phần còn lại ở bên đối diện.
            $debit = ($part === InvoicePart::Total) === ($type === InvoiceType::Sale);
            $partner = $part === InvoicePart::Total;
            $lines[] = [
                'account_id' => $this->mappings->account($request->unit_id, $type, $part)->id,
                'debit' => $debit ? (string) $sums[$part->value] : '0',
                'credit' => $debit ? '0' : (string) $sums[$part->value],
                'partner_type' => $partner ? $type->direction()->partnerType() : null,
                'partner_ref' => $partner ? $payload['partner_ref'] : null,
                'partner_name' => $partner ? $payload['partner_name'] : null,
                'description' => $part->label(),
            ];
        }

        return $this->entries->create($user, $request->unit_id, [
            'entry_date' => $entryDate, 'description' => "{$type->label()} {$payload['document_ref']}, {$payload['partner_name']}",
            'document_ref' => $payload['document_ref'], 'document_date' => $payload['document_date'], 'lines' => $lines,
        ], (string) Str::uuid(), EntryType::Invoice);
    }

    /** Nội dung hóa đơn phải đúng, và phiên bản cũ không còn bút toán đang hiệu lực. */
    private function check(PostingRequest $request): void
    {
        $payload = $request->payload;
        if ($payload['currency'] !== $request->unit->base_currency) {
            throw new AccountingException('currency_not_supported', "Hóa đơn dùng {$payload['currency']}, hiện chỉ hỗ trợ {$request->unit->base_currency}.");
        }
        $sums = $this->sums($payload);
        if (! $sums['net']->plus($sums['tax'])->equals($sums['total']) || $sums['total']->compare($sums['zero']) <= 0) {
            throw new AccountingException('invoice_total_mismatch',
                "Tiền trước thuế {$sums['net']->format()} cộng thuế {$sums['tax']->format()} khác tổng {$sums['total']->format()}.");
        }
        $live = $this->lockVersions($request)->first(fn ($other) => in_array($other->status, [Status::Drafted, Status::Posted], true));
        if ($live) {
            throw new AccountingException('source_posted', "Phiên bản {$live->source_version} của hóa đơn này đang có bút toán.");
        }
    }

    /** @return array{zero: Money, net: Money, tax: Money, total: Money} */
    private function sums(array $payload): array
    {
        $currency = Currency::query()->findOrFail($payload['currency']);
        try {
            $sums = ['zero' => Money::of('0', $currency), 'net' => Money::of('0', $currency), 'tax' => Money::of('0', $currency)];
            foreach ($payload['lines'] as $line) {
                $sums['net'] = $sums['net']->plus(Money::of($line['net'], $currency));
                $sums['tax'] = $sums['tax']->plus(Money::of($line['tax'], $currency));
            }

            return $sums + ['total' => Money::of($payload['total'], $currency)];
        } catch (\InvalidArgumentException $e) {
            throw new AccountingException('invoice_total_mismatch', $e->getMessage());
        }
    }

    private function hold(PostingRequest $request, AccountingException $e): void
    {
        $changed = $request->error_code !== $e->errorCode;
        $request->fill(['status' => $e->errorCode === 'source_posted' ? Status::NeedsAdjustment : Status::Held,
            'error_code' => $e->errorCode, 'error_message' => $e->getMessage()]);
        if ($changed) { // Bấm lại mà vẫn lỗi cũ thì không gửi thêm thông điệp.
            $this->outbox->enqueue('posting.held', $this->source($request) + ['error_code' => $e->errorCode, 'message' => $e->getMessage()]);
        }
    }

    /** Phần nhận dạng hóa đơn trong mọi thông điệp gửi lại Invoicing. */
    public function source(PostingRequest $request): array
    {
        return ['unit_id' => $request->unit_id, 'source_type' => $request->source_type->value,
            'source_id' => $request->source_id, 'source_version' => $request->source_version];
    }

    /** Các phiên bản khác của cùng hóa đơn. */
    public function lockVersions(PostingRequest $request)
    {
        return PostingRequest::query()->where('source_module', $request->source_module)->where('source_type', $request->source_type)
            ->where('source_id', $request->source_id)->whereKeyNot($request->id)->orderBy('source_version')->lockForUpdate()->get();
    }

    private function existing(array $message): ?PostingRequest
    {
        return PostingRequest::query()->where(array_intersect_key($message, array_flip(['source_module', 'source_type', 'source_id', 'source_version'])))->first()
            ?? PostingRequest::query()->where('event_id', $message['event_id'])->first();
    }

    private function sameContent(PostingRequest $request, string $hash): PostingRequest
    {
        if ($request->payload_hash !== $hash) {
            throw new AccountingException('idempotency_mismatch', 'Hóa đơn và phiên bản này đã nhận với nội dung khác. Sửa hóa đơn thì phải tăng phiên bản.');
        }

        return $request;
    }

    /** Sai mẫu thì từ chối ngay, không lưu. Số tiền phải là chuỗi để không bị đổi qua float. */
    private function validated(array $message): array
    {
        $money = ['required', 'string', 'regex:/^\d{1,16}(\.\d{1,4})?$/'];
        $validator = Validator::make($message, [
            'event_id' => ['required', 'string', 'max:64'],
            'occurred_at' => ['required', 'date'],
            'source_module' => ['required', 'string', 'max:40'],
            'source_type' => ['required', Rule::enum(InvoiceType::class)],
            'source_id' => ['required', 'string', 'max:64'],
            'source_version' => ['required', 'integer', 'min:1'],
            'unit_id' => ['required', 'integer', 'exists:acc_units,id'],
            'document_ref' => ['required', 'string', 'max:100'],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'partner_ref' => ['required', 'string', 'max:64'],
            'partner_name' => ['required', 'string', 'max:200'],
            'currency' => ['required', 'string', 'exists:acc_currencies,code'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
            'lines.*.net' => $money,
            'lines.*.tax' => $money,
            'total' => $money,
        ]);
        if ($validator->fails()) {
            throw new AccountingException('invalid_message', 'Thông điệp hóa đơn sai mẫu: '.implode(' ', $validator->errors()->all()));
        }

        return $validator->validated();
    }
}
