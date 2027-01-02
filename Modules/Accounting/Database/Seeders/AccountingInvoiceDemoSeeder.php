<?php

namespace Modules\Accounting\Database\Seeders;

use Illuminate\Database\Seeder;
use LogicException;
use Modules\Accounting\Models\Unit;
use Modules\Accounting\Services\PostingRequestService;

/**
 * Hóa đơn MẪU cho đơn vị DEMO-A, dùng khi phân hệ Invoicing chưa có code. Đi qua đúng cửa nhận hóa đơn thật.
 * Chạy lại không nhân đôi. Chạy AccountingMappingSeeder trước.
 */
class AccountingInvoiceDemoSeeder extends Seeder
{
    /** [loại, số hóa đơn, mã đối tượng, tên đối tượng, trước thuế, thuế, tổng]. Hóa đơn cuối cố ý sai tổng để thấy trạng thái Treo. */
    private const INVOICES = [
        ['purchase_goods', 'MAU-MH-01', 'NCC-A', 'Công ty A (mẫu)', '1000000', '100000', '1100000'],
        ['purchase_service', 'MAU-DV-01', 'NCC-A', 'Công ty A (mẫu)', '500000', '50000', '550000'],
        ['sales_invoice', 'MAU-BH-01', 'KH-B', 'Khách hàng B (mẫu)', '2000000', '200000', '2200000'],
        ['purchase_goods', 'MAU-SAI-01', 'NCC-C', 'Công ty C (mẫu)', '1000000', '100000', '1200000'],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new LogicException('Dữ liệu mẫu chỉ chạy khi APP_ENV là local hoặc testing.');
        }
        $unit = Unit::query()->where('code', 'DEMO-A')->firstOrFail();
        foreach (self::INVOICES as [$type, $ref, $partner, $name, $net, $tax, $total]) {
            app(PostingRequestService::class)->receive([
                'event_id' => "demo-{$unit->id}-$ref", 'occurred_at' => '2026-12-28T08:00:00+07:00', 'source_module' => 'InvoicingDemo',
                'source_type' => $type, 'source_id' => "{$unit->id}-$ref", 'source_version' => 1, 'unit_id' => $unit->id,
                'document_ref' => $ref, 'document_date' => '2026-12-28', 'due_date' => '2027-01-31',
                'partner_ref' => $partner, 'partner_name' => $name, 'currency' => 'VND',
                'lines' => [['description' => 'Dòng mẫu', 'net' => $net, 'tax' => $tax]], 'total' => $total,
            ]);
        }
    }
}
