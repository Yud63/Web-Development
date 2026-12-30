@extends('accounting::layout')
@section('title', 'Nhật ký')
@section('page')
@php($events = ['created' => 'Lập', 'updated' => 'Sửa', 'submitted' => 'Gửi duyệt', 'posted' => 'Duyệt, ghi sổ', 'rejected' => 'Từ chối', 'cancelled' => 'Hủy'])
<h1>Nhật ký thao tác</h1>
<x-accounting::table caption="Mới nhất ở trên" :headers="['Lúc', 'Người thao tác', 'Việc', 'Hồ sơ', 'Trạng thái', 'Lý do']" :empty="$logs->isEmpty()" empty-text="Chưa có thao tác nào.">
    @foreach ($logs as $log)
        <tr>
            <td>{{ $log->created_at->timezone($timezone)->format('d/m/Y H:i') }}</td>
            <td>{{ $log->actor?->name ?? 'Hệ thống' }}</td>
            <td>{{ $events[$log->event] ?? $log->event }}</td>
            <td>@if ($log->subject_type === 'entry')<a href="{{ url('/modules/accounting/entries/'.$log->subject_id) }}">Bút toán</a>@else{{ $log->subject_type }}@endif</td>
            <td>@if ($log->to_status)<x-accounting::status :value="$log->to_status" />@endif</td>
            <td>{{ $log->reason }}</td>
        </tr>
    @endforeach
</x-accounting::table>
<div class="mt-4">{{ $logs->links() }}</div>
@endsection
