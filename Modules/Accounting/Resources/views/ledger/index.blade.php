@extends('accounting::layout')
@section('title', 'Sổ tài khoản')
@section('page')
<h1>Sổ tài khoản</h1>
<form method="get" class="acc-panel flex flex-wrap items-end gap-3 text-sm">
    <label>Tài khoản
        <select name="account_id" required class="mt-1 block rounded border border-slate-300 bg-white p-2">
            <option value="">Chọn tài khoản</option>
            @foreach ($accounts as $account)
                <option value="{{ $account->id }}" @selected($ledger && $ledger['account']->is($account))>{{ $account->code }} · {{ $account->name }}</option>
            @endforeach
        </select>
    </label>
    <label>Từ ngày <input type="date" name="from" value="{{ $from }}" class="mt-1 block rounded border border-slate-300 p-2"></label>
    <label>Đến ngày <input type="date" name="to" value="{{ $to }}" class="mt-1 block rounded border border-slate-300 p-2"></label>
    <button class="acc-action" type="submit">Xem sổ</button>
</form>
@if ($ledger)
    <x-accounting::table caption="Tài khoản {{ $ledger['account']->code }} · {{ $ledger['account']->name }} (VND)" :headers="['Ngày', 'Số', 'Chứng từ', 'Diễn giải', 'Nợ', 'Có', 'Số dư']">
        <tr><td colspan="6">Số dư đầu kỳ</td><td class="text-right">{{ $ledger['opening']->format() }}</td></tr>
        @foreach ($ledger['rows'] as $row)
            <tr>
                <td>{{ \Illuminate\Support\Carbon::parse($row['date'])->format('d/m/Y') }}</td>
                <td><a href="{{ url('/modules/accounting/entries/'.$row['entry_id']) }}">{{ $row['number'] }}</a></td>
                <td>{{ $row['document_ref'] }}</td>
                <td>{{ $row['description'] }}@if ($row['partner']) <br><small>{{ $row['partner'] }}</small>@endif</td>
                <td class="text-right">{{ $row['debit']->format() }}</td>
                <td class="text-right">{{ $row['credit']->format() }}</td>
                <td class="text-right">{{ $row['balance']->format() }}</td>
            </tr>
        @endforeach
        <tr class="font-semibold">
            <td colspan="4">Cộng phát sinh và số dư cuối kỳ</td>
            <td class="text-right">{{ $ledger['debit']->format() }}</td>
            <td class="text-right">{{ $ledger['credit']->format() }}</td>
            <td class="text-right">{{ $ledger['closing']->format() }}</td>
        </tr>
    </x-accounting::table>
    <p class="mt-3 text-sm text-slate-600">Số dư bằng Nợ trừ Có. Số âm nghĩa là tài khoản dư Có.</p>
@endif
@endsection
