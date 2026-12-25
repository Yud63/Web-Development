# Câu hỏi G0: phân hệ Kế toán

Trạng thái: **đề xuất của nhóm, chưa được duyệt**. Chỉ code quy tắc nghiệp vụ sau khi cột "Duyệt" có tên người duyệt và ngày.

Nguồn câu hỏi: **Đề** = đề yêu cầu chốt (mục 11 yêu cầu Kế toán hoặc chuẩn AI); **Nhóm** = nhóm phát hiện khi đọc yêu cầu.

| # | Câu hỏi | Nguồn | Đề xuất của nhóm | Duyệt (ai, ngày) |
| --- | --- | --- | --- | --- |
| 1 | Chuẩn kế toán và hệ thống tài khoản? | Đề | Thông tư 99/2025/TT-BTC (thay Thông tư 200 từ 01/01/2026), chỉ nạp các tài khoản cần cho 5 luồng. Phương án khác: Thông tư 133 cho doanh nghiệp nhỏ và vừa. Thuế suất lấy từ hóa đơn, không tự tính. | |
| 2 | Độ chính xác tiền tệ, sai số, làm tròn? | Đề | VND 0 số lẻ, ngoại tệ 2 số lẻ; tổng Nợ phải bằng đúng tổng Có (sai số 0); làm tròn nửa lên. | |
| 3 | Đa tiền tệ, tỷ giá? | Nhóm | Hạch toán bằng VND; lưu nguyên tệ và tỷ giá nhập tay trên chứng từ. Không làm đánh giá lại chênh lệch tỷ giá cuối kỳ. | |
| 4 | Hạn mức duyệt, tách người lập và người duyệt? | Đề | Người lập không được tự duyệt. Hạn mức là cấu hình, không ghi cứng trong code. | |
| 5 | Ai mở lại kỳ đã khóa? | Đề | Chỉ Kế toán trưởng, bắt buộc nhập lý do, sinh phiên bản báo cáo mới. | |
| 6 | "Người duyệt chi" là ai? | Nhóm | Một quyền riêng, mặc định gán cho Kế toán trưởng. | |
| 7 | Ai giữ công nợ, ai chặn phân bổ vượt? | Nhóm | Kế toán giữ sổ công nợ và kiểm tra số còn nợ khi duyệt chi; Invoicing giữ phân bổ và chặn phân bổ vượt. Cần thống nhất với nhóm Invoicing. | |
| 8 | Nguồn dữ liệu cho hai model AI? | Đề | **Chưa có.** Xin giảng viên nguồn dữ liệu, hoặc duyệt bộ dữ liệu công khai mà nhóm tìm được. | |
| 9 | "Chấp nhận" kết quả dự báo nghĩa là gì? | Nhóm | Lưu thành kịch bản được duyệt để so với thực tế; không tạo bút toán. | |
| 10 | Phần cứng train và chạy model? | Đề | Nhóm ghi cấu hình máy: CPU ..., GPU ..., RAM ... | |
| 11 | Thiếu trạng thái Từ chối, Hủy, Mở lại? | Nhóm | Bổ sung: bút toán có Từ chối và Hủy (chỉ khi chưa ghi sổ); kỳ có Mở lại. Đều lưu lý do. | |
| 12 | Số dư đầu kỳ, quản lý tài khoản, bút toán đảo? | Nhóm | Làm mức tối thiểu: nạp sẵn tài khoản, nhập số dư đầu kỳ một lần, có bút toán đảo. | |
| 13 | Super Admin có thấy và thao tác được ở mọi đơn vị không? | Nhóm | Code đang tạm dùng: có, theo cách code nền cho Super Admin qua mọi kiểm tra quyền. | |
| 14 | Đơn vị ngừng hoạt động có xem và thao tác được không? | Nhóm | Code đang tạm dùng: vẫn được, mới lưu cờ `is_active` và chưa chặn gì. | |
