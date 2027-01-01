<?php

namespace Modules\Accounting\Support;

/** Bước tiếp theo cho từng mã lỗi trong docs/design/API.md. Thêm mã lỗi mới thì thêm một dòng ở đây. */
final class ErrorHelp
{
    private const NEXT = [
        'forbidden' => 'Liên hệ Kế toán trưởng của đơn vị để được giao đúng vai trò.',
        'self_approval' => 'Nhờ một người duyệt khác, vì bạn là người lập hồ sơ này.',
        'version_conflict' => 'Tải lại trang để xem bản mới nhất rồi thao tác lại.',
        'invalid_transition' => 'Tải lại trang để xem trạng thái hiện tại của hồ sơ.',
        'idempotency_mismatch' => 'Tải lại trang rồi gửi lại, không dùng nút quay lại của trình duyệt.',
        'period_closed' => 'Chọn ngày thuộc kỳ đang mở, hoặc nhờ Kế toán trưởng mở lại kỳ.',
        'period_not_found' => 'Kiểm tra lại ngày chứng từ, hoặc nhờ Kế toán trưởng tạo kỳ.',
        'period_overlap' => 'Chọn khoảng ngày khác không trùng với kỳ đã có.',
        'unbalanced' => 'Sửa các dòng để tổng Nợ bằng đúng tổng Có.',
        'account_not_postable' => 'Chọn tài khoản chi tiết đang được dùng.',
        'mapping_missing' => 'Khai báo tài khoản cho loại hóa đơn này rồi xử lý lại.',
        'exceeds_open_amount' => 'Giảm số tiền xuống không quá số còn nợ.',
        'exceeds_limit' => 'Nhờ người có hạn mức cao hơn duyệt.',
        'duplicate_proof' => 'Kiểm tra lại số tham chiếu, bằng chứng này đã được dùng.',
        'over_matched' => 'Giảm số tiền ghép xuống không quá phần chưa ghép.',
        'currency_mismatch' => 'Chọn các dòng có cùng loại tiền.',
        'invalid_line' => 'Sửa dòng được nêu trong thông báo rồi lưu lại.',
        'document_required' => 'Nhập số và ngày của chứng từ gốc.',
        'partner_required' => 'Nhập khách hàng hoặc nhà cung cấp cho dòng tài khoản 131, 331.',
        'reason_required' => 'Nhập lý do rồi thực hiện lại.',
        'opening_exists' => 'Xem lại bút toán số dư đầu kỳ đã có của đơn vị.',
        'already_reversed' => 'Mở bút toán gốc để xem bút toán đảo đã có.',
        'open_item_in_use' => 'Hủy đề nghị chi đang chờ của hóa đơn này trước khi đảo.',
        'invalid_message' => 'Báo nhóm Invoicing gửi lại hóa đơn đúng mẫu.',
        'invoice_total_mismatch' => 'Báo nhóm Invoicing kiểm tra lại số tiền rồi gửi phiên bản mới.',
        'currency_not_supported' => 'Hiện chỉ hạch toán được hóa đơn VND.',
        'source_posted' => 'Mở bút toán của phiên bản cũ. Đã ghi sổ thì lập bút toán đảo, chưa ghi sổ thì hủy.',
        'source_changed' => 'Tải lại trang rồi mở phiên bản mới nhất của hóa đơn.',
        'payment_invalid' => 'Sửa lại đề nghị chi theo thông báo.',
        'allocation_mismatch' => 'Đối chiếu lại số tiền phân bổ với nhóm Invoicing.',
        'not_reversible' => 'Chỉ đảo được bút toán đã ghi sổ.',
    ];

    public static function next(string $code): string
    {
        return self::NEXT[$code] ?? 'Thử lại. Nếu vẫn lỗi, báo quản trị viên kèm mã lỗi bên dưới.';
    }
}
