<?php

namespace Modules\Accounting\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Accounting\Enums\AccountingPermission;
use Modules\Accounting\Enums\DebtDirection;
use Modules\Accounting\Enums\PaymentStatus;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\OpenItem;
use Modules\Accounting\Models\Payment;
use Modules\Accounting\Support\Money;

/** Đề nghị chi trả nhà cung cấp (ACC-MF-03 bước 1 đến 4): lập, sửa, gửi, duyệt, từ chối, hủy. */
final class PaymentService
{
    public function __construct(
        private UnitAccess $access,
        private Accounts $accounts,
        private OpenItems $openItems,
        private ApprovalLimit $limits,
        private Audit $audit,
    ) {}

    /**
     * Lập bản nháp. Gửi lại cùng $key và cùng nội dung thì trả về bản đã có.
     * $data: beneficiary_name, beneficiary_bank, beneficiary_account, pay_account_id, document_ref,
     * document_date, description, items[] = [open_item_id, amount].
     */
    public function create(User $user, int $unitId, array $data, string $key): Payment
    {
        $unit = $this->access->authorize($user, $unitId, AccountingPermission::CreatePayments);
        $hash = hash('sha256', json_encode($data));
        $identity = ['unit_id' => $unitId, 'created_by' => $user->id, 'idempotency_key' => $key];
        if ($existing = Payment::query()->where($identity)->first()) {
            return $this->sameRequest($existing, $hash);
        }

        try {
            return DB::transaction(function () use ($user, $unit, $data, $hash, $identity): Payment {
                $payment = new Payment($identity + ['currency' => $unit->base_currency, 'request_hash' => $hash]);
                $this->write($payment, $data);
                $this->audit->record($unit->id, $user->id, 'payment', $payment->id, 'created', null, PaymentStatus::Draft->value);

                return $payment->load('items');
            });
        } catch (UniqueConstraintViolationException $e) {
            // Hai yêu cầu giống nhau đến cùng lúc: người sau nhận kết quả của người trước.
            return $this->sameRequest(Payment::query()->where($identity)->first() ?? throw $e, $hash);
        }
    }

    /** Sửa bản nháp hoặc bản bị từ chối. Bản bị từ chối trở lại trạng thái nháp. */
    public function update(User $user, string $id, int $version, array $data): Payment
    {
        return DB::transaction(function () use ($user, $id, $version, $data): Payment {
            $payment = $this->lockOwn($user, $id, $version, [PaymentStatus::Draft, PaymentStatus::Rejected]);
            $from = $payment->status;
            $payment->status = PaymentStatus::Draft;
            $payment->version++;
            $this->write($payment, $data);
            $this->audit->record($payment->unit_id, $user->id, 'payment', $payment->id, 'updated', $from->value, PaymentStatus::Draft->value);

            return $payment->load('items');
        });
    }

    /** Gửi duyệt: số tiền không vượt phần nợ chưa có ai đề nghị. Bước này chưa giữ chỗ. */
    public function submit(User $user, string $id, int $version): Payment
    {
        return DB::transaction(function () use ($user, $id, $version): Payment {
            $payment = $this->lockOwn($user, $id, $version, [PaymentStatus::Draft]);
            $this->eachItem($payment, fn (OpenItem $item, Money $amount) => $this->openItems->assertAvailable($item, $amount));

            return $this->move($user, $payment, PaymentStatus::Submitted, 'submitted');
        }, 3);
    }

    /** Duyệt và giữ chỗ số nợ trong một transaction. Hai người cùng duyệt phần còn lại thì chỉ một người qua được. */
    public function approve(User $user, string $id, int $version): Payment
    {
        return DB::transaction(function () use ($user, $id, $version): Payment {
            $payment = $this->lock($user, $id, $version, AccountingPermission::ApprovePayments, [PaymentStatus::Submitted]);
            if ($payment->created_by === $user->id) { // Áp dụng cả Kế toán trưởng và Super Admin.
                throw new AccountingException('self_approval', 'Người lập không được tự duyệt.');
            }
            $this->limits->assertWithin($user, $payment->unit_id, AccountingPermission::ApprovePayments, $this->money($payment->amount, $payment->currency));
            $this->eachItem($payment, fn (OpenItem $item, Money $amount) => $this->openItems->reserve($item, $amount));
            $payment->fill(['approved_by' => $user->id, 'approved_at' => now()]);

            return $this->move($user, $payment, PaymentStatus::AwaitingPayment, 'approved');
        }, 3); // Hai giao dịch khóa chéo nhau thì tự thử lại.
    }

    public function reject(User $user, string $id, int $version, string $reason): Payment
    {
        $reason = $this->reason($reason, 'Từ chối');

        return DB::transaction(fn (): Payment => $this->move($user,
            $this->lock($user, $id, $version, AccountingPermission::ApprovePayments, [PaymentStatus::Submitted]),
            PaymentStatus::Rejected, 'rejected', $reason));
    }

    /** Người lập hủy bản nháp của mình. Đã duyệt mà chưa chi thì chỉ người duyệt chi được hủy, và số nợ giữ chỗ được trả lại. */
    public function cancel(User $user, string $id, int $version, string $reason): Payment
    {
        $reason = $this->reason($reason, 'Hủy');

        return DB::transaction(function () use ($user, $id, $version, $reason): Payment {
            if (Payment::visibleTo($user)->findOrFail($id)->status !== PaymentStatus::AwaitingPayment) {
                return $this->move($user, $this->lockOwn($user, $id, $version, [PaymentStatus::Draft]), PaymentStatus::Cancelled, 'cancelled', $reason);
            }
            $payment = $this->lock($user, $id, $version, AccountingPermission::ApprovePayments, [PaymentStatus::AwaitingPayment]);
            $this->eachItem($payment, fn (OpenItem $item, Money $amount) => $this->openItems->release($item, $amount));

            return $this->move($user, $payment, PaymentStatus::Cancelled, 'cancelled', $reason);
        }, 3);
    }

    /** Khóa đề nghị chi rồi mới kiểm tra quyền, trạng thái và version. Phần 4 cũng dùng hàm này. */
    public function lock(User $user, string $id, int $version, AccountingPermission $permission, array $allowed): Payment
    {
        $payment = Payment::visibleTo($user)->lockForUpdate()->findOrFail($id);
        $this->access->authorize($user, $payment->unit_id, $permission);
        if (! in_array($payment->status, $allowed, true)) {
            throw new AccountingException('invalid_transition', 'Trạng thái hiện tại không cho phép thao tác này.');
        }
        if ($payment->version !== $version) {
            throw new AccountingException('version_conflict', 'Đề nghị chi đã được thay đổi sau khi bạn mở.');
        }

        return $payment->load('items');
    }

    private function lockOwn(User $user, string $id, int $version, array $allowed): Payment
    {
        $payment = $this->lock($user, $id, $version, AccountingPermission::CreatePayments, $allowed);
        abort_unless($payment->created_by === $user->id, 403, 'Chỉ người lập được sửa, gửi hoặc hủy đề nghị chi.');

        return $payment;
    }

    /** Khóa các khoản nợ theo thứ tự id rồi làm $action(khoản nợ, số tiền) cho từng dòng. */
    private function eachItem(Payment $payment, callable $action): void
    {
        $items = $this->openItems->lock($payment->items->pluck('open_item_id')->all());
        foreach ($payment->items as $line) {
            $action($items[$line->open_item_id], $this->money($line->amount, $payment->currency));
        }
    }

    private function write(Payment $payment, array $data): void
    {
        $account = $this->accounts->postable($payment->unit_id, (int) $data['pay_account_id']);
        if (! str_starts_with($account->code, '112')) {
            throw new AccountingException('payment_invalid', 'Tài khoản chi phải là tiền gửi ngân hàng (112).');
        }
        $amounts = [];
        $zero = $total = $this->money('0', $payment->currency);
        foreach ($data['items'] as $row) {
            $amount = $this->money($row['amount'], $payment->currency);
            if (isset($amounts[$row['open_item_id']]) || $amount->compare($zero) <= 0) {
                throw new AccountingException('payment_invalid', 'Mỗi hóa đơn chỉ chọn một lần và số tiền phải lớn hơn 0.');
            }
            $amounts[$row['open_item_id']] = $amount;
            $total = $total->plus($amount);
        }
        $items = OpenItem::query()->where('unit_id', $payment->unit_id)->where('direction', DebtDirection::Payable)
            ->where('currency', $payment->currency)->whereIn('id', array_keys($amounts))->get();
        if ($amounts === [] || $items->count() !== count($amounts)) {
            throw new AccountingException('payment_invalid', 'Có khoản nợ không phải nợ phải trả của đơn vị này.');
        }
        if ($items->pluck('partner_ref')->unique()->count() > 1) {
            throw new AccountingException('payment_invalid', 'Một đề nghị chi chỉ trả cho một nhà cung cấp.');
        }
        $payment->fill(array_intersect_key($data, array_flip(['beneficiary_name', 'beneficiary_bank', 'beneficiary_account',
            'document_ref', 'document_date', 'description'])) + ['pay_account_id' => $account->id, 'amount' => $total->toDatabase(),
                'partner_ref' => $items->first()->partner_ref, 'partner_name' => $items->first()->partner_name]);
        $payment->save();
        $payment->items()->delete();
        $payment->items()->createMany(array_map(fn (string $id, Money $amount) => ['open_item_id' => $id, 'amount' => $amount->toDatabase()],
            array_keys($amounts), $amounts));
    }

    private function money(mixed $amount, string $currency): Money
    {
        try {
            return Money::of($amount, Currency::query()->findOrFail($currency));
        } catch (InvalidArgumentException $e) {
            throw new AccountingException('payment_invalid', $e->getMessage());
        }
    }

    private function reason(string $reason, string $action): string
    {
        return trim($reason) !== '' ? trim($reason) : throw new AccountingException('reason_required', "$action phải có lý do.");
    }

    /** Đổi trạng thái và ghi nhật ký. Gọi sau khi đã khóa. */
    public function move(User $user, Payment $payment, PaymentStatus $to, string $event, ?string $reason = null): Payment
    {
        $from = $payment->status;
        $payment->status = $to;
        $payment->version++;
        $payment->save();
        $this->audit->record($payment->unit_id, $user->id, 'payment', $payment->id, $event, $from->value, $to->value, $reason);

        return $payment;
    }

    private function sameRequest(Payment $payment, string $hash): Payment
    {
        if ($payment->request_hash !== $hash) {
            throw new AccountingException('idempotency_mismatch', 'Mã yêu cầu này đã dùng cho nội dung khác.');
        }

        return $payment->load('items');
    }
}
