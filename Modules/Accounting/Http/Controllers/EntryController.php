<?php

namespace Modules\Accounting\Http\Controllers;

use App\Models\User;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\Accounting\Enums\AccountingPermission as P;
use Modules\Accounting\Enums\EntryStatus;
use Modules\Accounting\Enums\EntryType;
use Modules\Accounting\Exceptions\AccountingException;
use Modules\Accounting\Models\Account;
use Modules\Accounting\Models\AuditLog;
use Modules\Accounting\Models\Currency;
use Modules\Accounting\Models\Entry;
use Modules\Accounting\Services\EntryService;
use Modules\Accounting\Services\PostingService;
use Modules\Accounting\Services\UnitAccess;
use Modules\Accounting\Support\CurrentUnit;

/** Màn hình bút toán. Controller chỉ đọc form và hiển thị; mọi quy tắc nằm trong service. */
class EntryController
{
    public function __construct(
        private CurrentUnit $current,
        private UnitAccess $access,
        private EntryService $entries,
        private PostingService $postings,
    ) {}

    public function index(Request $request): View
    {
        $unit = $this->current->get($request->user()) ?? abort(404);
        $this->access->authorize($request->user(), $unit->id, P::View);
        $status = EntryStatus::tryFrom($request->string('status')->toString());

        return view('accounting::entries.index', [
            'entries' => Entry::visibleTo($request->user())->where('unit_id', $unit->id)
                ->when($status, fn ($q) => $q->where('status', $status))
                ->with(['posting', 'creator'])->withSum('lines', 'debit_base')
                ->orderByDesc('entry_date')->orderByDesc('created_at')->paginate(20)->withQueryString(),
            'status' => $status,
            'currency' => Currency::findOrFail($unit->base_currency),
            'canCreate' => $this->access->allows($request->user(), $unit, P::CreateEntries),
        ]);
    }

    public function create(Request $request): View
    {
        $unit = $this->current->get($request->user()) ?? abort(404);
        $this->access->authorize($request->user(), $unit->id, P::CreateEntries);

        return $this->form(new Entry(['unit_id' => $unit->id, 'type' => EntryType::Manual]));
    }

    public function store(Request $request): RedirectResponse
    {
        $extra = $request->validate([
            'unit_id' => ['required', 'integer', 'min:1'],
            'type' => ['required', Rule::in([EntryType::Manual->value, EntryType::Opening->value])],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $data = $this->input($request);

        return $this->attempt(fn () => $this->entries->create($request->user(), (int) $extra['unit_id'], $data,
            $extra['idempotency_key'], EntryType::from($extra['type'])), 'Đã lưu bản nháp.');
    }

    public function show(Request $request, string $entry): View
    {
        $user = $request->user();
        $entry = $this->find($user, $entry)->load(['lines.account', 'posting.poster', 'creator', 'original.posting', 'reversal.reversalEntry.posting', 'unit']);
        $own = $entry->created_by === $user->id && $this->access->allows($user, $entry->unit, P::CreateEntries);
        $approver = $this->access->allows($user, $entry->unit, P::ApproveEntries);
        $waiting = $entry->status === EntryStatus::Submitted;

        return view('accounting::entries.show', [
            'entry' => $entry,
            'currency' => Currency::findOrFail($entry->currency),
            'reason' => AuditLog::where('subject_type', 'entry')->where('subject_id', $entry->id)
                ->whereIn('event', ['rejected', 'cancelled'])->latest('id')->value('reason'),
            'can' => [
                'edit' => $own && $entry->status->editable(),
                'submit' => $own && $entry->status === EntryStatus::Draft,
                'approve' => $approver && $waiting && $entry->created_by !== $user->id,
                'reject' => $approver && $waiting,
                'reverse' => $entry->status === EntryStatus::Posted && ! $entry->reversal
                    && $this->access->allows($user, $entry->unit, P::CreateEntries),
            ],
        ]);
    }

    public function edit(Request $request, string $entry): View
    {
        $entry = $this->find($request->user(), $entry)->load('lines');
        abort_unless($entry->created_by === $request->user()->id && $entry->status->editable(), 403);

        return $this->form($entry);
    }

    public function update(Request $request, string $entry): RedirectResponse
    {
        $data = $this->input($request);

        return $this->attempt(fn () => $this->entries->update($request->user(), $entry, $this->version($request), $data), 'Đã lưu thay đổi.');
    }

    public function submit(Request $request, string $entry): RedirectResponse
    {
        return $this->attempt(fn () => $this->entries->submit($request->user(), $entry, $this->version($request)), 'Đã gửi duyệt.');
    }

    public function cancel(Request $request, string $entry): RedirectResponse
    {
        return $this->attempt(fn () => $this->entries->cancel($request->user(), $entry, $this->version($request), $this->reason($request)), 'Đã hủy bút toán.');
    }

    public function approve(Request $request, string $entry): RedirectResponse
    {
        return $this->attempt(fn () => $this->postings->approve($request->user(), $entry, $this->version($request))->entry, 'Đã ghi sổ.');
    }

    public function reject(Request $request, string $entry): RedirectResponse
    {
        return $this->attempt(fn () => $this->postings->reject($request->user(), $entry, $this->version($request), $this->reason($request)), 'Đã từ chối.');
    }

    private function find(User $user, string $id): Entry
    {
        $entry = Entry::visibleTo($user)->findOrFail($id);
        $this->access->authorize($user, $entry->unit_id, P::View);

        return $entry;
    }

    private function form(Entry $entry): View
    {
        return view('accounting::entries.form', [
            'entry' => $entry,
            'accounts' => Account::where('unit_id', $entry->unit_id)->where('is_postable', true)->where('is_active', true)->orderBy('code')->get(),
            'key' => (string) Str::uuid(),
        ]);
    }

    /** Bỏ các dòng để trống, giữ số tiền ở dạng chuỗi. Chặn "1.000" để không bị hiểu nhầm thành 1 đồng. */
    private function input(Request $request): array
    {
        $request->merge(['lines' => array_values(array_filter((array) $request->input('lines'),
            fn ($line) => is_array($line) && (($line['account_id'] ?? '') || ($line['debit'] ?? '') || ($line['credit'] ?? ''))))]);
        $money = ['nullable', 'string', 'regex:/^\d{1,16}(\.\d{1,2})?$/'];
        $data = $request->validate([
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:500'],
            'document_ref' => ['required', 'string', 'max:100'],
            'document_date' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.account_id' => ['required', 'integer', 'min:1'],
            'lines.*.debit' => $money,
            'lines.*.credit' => $money,
            'lines.*.partner_type' => ['nullable', Rule::in(['customer', 'supplier'])],
            'lines.*.partner_name' => ['nullable', 'string', 'max:200'],
            'lines.*.description' => ['nullable', 'string', 'max:500'],
        ], ['lines.*.debit.regex' => 'Số tiền chỉ gồm chữ số, không có dấu chấm ngăn cách.',
            'lines.*.credit.regex' => 'Số tiền chỉ gồm chữ số, không có dấu chấm ngăn cách.']);

        return $data;
    }

    private function version(Request $request): int
    {
        return (int) $request->validate(['version' => ['required', 'integer', 'min:1']])['version'];
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
    }

    /** Thành công thì mở bút toán; lỗi nghiệp vụ thì quay lại trang cũ kèm hướng dẫn. */
    private function attempt(Closure $action, string $message): RedirectResponse
    {
        try {
            $entry = $action();
        } catch (AccountingException $e) {
            return back()->withInput()->with('accounting_error', ['code' => $e->errorCode, 'message' => $e->getMessage()]);
        }

        return redirect()->route('modules.accounting.entries.show', $entry->id)->with('status', $message);
    }
}
