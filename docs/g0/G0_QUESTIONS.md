# Câu hỏi G0: phân hệ Kế toán

Trạng thái: dòng có tên ở cột "Duyệt" là **trưởng nhóm chốt để làm, không phải giảng viên duyệt**; các dòng còn lại là đề xuất. Chỉ code quy tắc nghiệp vụ sau khi cột "Duyệt" có tên người duyệt và ngày.

Nguồn câu hỏi: **Đề** = đề yêu cầu chốt (mục 11 yêu cầu Kế toán hoặc chuẩn AI); **Nhóm** = nhóm phát hiện khi đọc yêu cầu.

| # | Câu hỏi | Nguồn | Đề xuất của nhóm | Duyệt (ai, ngày) |
| --- | --- | --- | --- | --- |
| 1 | Chuẩn kế toán và hệ thống tài khoản? | Đề | Thông tư 99/2025/TT-BTC (thay Thông tư 200 từ 01/01/2026), chỉ nạp các tài khoản cần cho 5 luồng. Phương án khác: Thông tư 133 cho doanh nghiệp nhỏ và vừa. Thuế suất lấy từ hóa đơn, không tự tính. | Duy (trưởng nhóm), 28/12/2026 |
| 2 | Độ chính xác tiền tệ, sai số, làm tròn? | Đề | VND 0 số lẻ, tổng Nợ phải bằng đúng tổng Có (sai số 0), làm tròn nửa lên. Ngoại tệ để sau. | Duy (trưởng nhóm), 28/12/2026 |
| 3 | Đa tiền tệ, tỷ giá? | Nhóm | Làm VND trước, ngoại tệ để sau. | Duy (trưởng nhóm), 28/12/2026 |
| 4 | Hạn mức duyệt, tách người lập và người duyệt? | Đề | Người lập không được tự duyệt, kể cả Kế toán trưởng và Super Admin. Hạn mức cấu hình theo từng người tại đơn vị (`acc_unit_members.approval_limit`), để trống là không giới hạn. Hiện để trống. | Duy (trưởng nhóm), 28/12/2026 |
| 5 | Ai mở lại kỳ đã khóa? | Đề | Chỉ Kế toán trưởng, bắt buộc nhập lý do, sinh phiên bản báo cáo mới. | Duy (trưởng nhóm), 28/12/2026 |
| 6 | "Người duyệt chi" là ai? | Nhóm | Một quyền riêng, mặc định gán cho Kế toán trưởng. Hạn mức dùng chung với hạn mức duyệt bút toán. | Duy (trưởng nhóm), 01/01/2027 |
| 7 | Ai giữ công nợ, ai chặn phân bổ vượt? | Nhóm | Kế toán giữ sổ công nợ và kiểm tra số còn nợ khi duyệt chi; Invoicing giữ phân bổ và chặn phân bổ vượt. **Chưa thống nhất với nhóm Invoicing.** | Duy (trưởng nhóm), 01/01/2027 |
| 8 | Nguồn dữ liệu cho hai model AI? | Đề | **Chưa có.** Xin giảng viên nguồn dữ liệu, hoặc duyệt bộ dữ liệu công khai mà nhóm tìm được. | |
| 9 | "Chấp nhận" kết quả dự báo nghĩa là gì? | Nhóm | Lưu thành kịch bản được duyệt để so với thực tế; không tạo bút toán. | |
| 10 | Phần cứng train và chạy model? | Đề | Nhóm ghi cấu hình máy: CPU ..., GPU ..., RAM ... | |
| 11 | Thiếu trạng thái Từ chối, Hủy, Mở lại? | Nhóm | Bút toán có Từ chối (bắt buộc lý do, sửa rồi gửi lại được) và Hủy (chỉ bản nháp, bắt buộc lý do). | Duy (trưởng nhóm), 28/12/2026 |
| 12 | Số dư đầu kỳ, quản lý tài khoản, bút toán đảo? | Nhóm | Số dư đầu kỳ nhập một lần cho mỗi đơn vị, dưới dạng bút toán và phải duyệt. Đã ghi sổ thì không sửa, chỉ đảo; mỗi bút toán đảo một lần và bản đảo cũng phải duyệt. | Duy (trưởng nhóm), 28/12/2026 |
| 13 | Super Admin có thấy và thao tác được ở mọi đơn vị không? | Nhóm | Code đang tạm dùng: có, theo cách code nền cho Super Admin qua mọi kiểm tra quyền. | |
| 14 | Đơn vị ngừng hoạt động có xem và thao tác được không? | Nhóm | Code đang tạm dùng: vẫn được, mới lưu cờ `is_active` và chưa chặn gì. | |
| 15 | Tài khoản nào bắt buộc có đối tượng? | Nhóm | 131 và 331, tính cả tài khoản con. | Duy (trưởng nhóm), 28/12/2026 |
| 16 | Chứng từ gốc của bút toán gồm gì? | Nhóm | Bắt buộc số và ngày chứng từ. Chưa làm tải file lên. | Duy (trưởng nhóm), 28/12/2026 |
| 17 | Số bút toán có dạng nào? | Nhóm | `BT-2026-000001`, mỗi đơn vị đánh lại từ 1 theo năm, chỉ cấp khi ghi sổ. | Duy (trưởng nhóm), 28/12/2026 |
| 18 | Hóa đơn hạch toán vào tài khoản nào? | Nhóm | Bán: Nợ 131 / Có 511, 33311. Mua hàng: Nợ 156, 1331 / Có 331. Mua dịch vụ: Nợ 642, 1331 / Có 331. Tiền thuế lấy từ hóa đơn. Kế toán trưởng đổi được cho từng đơn vị; thiếu tài khoản thì treo. | Duy (trưởng nhóm), 01/01/2027 |
| 19 | Bút toán chi có duyệt lần hai không? | Nhóm | Không. Có mã giao dịch ngân hàng thì ghi sổ ngay Nợ 331 / Có 112, vì đề nghị chi đã được duyệt. | Duy (trưởng nhóm), 01/01/2027 |
| 20 | Trả một phần, trả vượt, trả trước? | Nhóm | Được trả một phần và trả nhiều hóa đơn của cùng nhà cung cấp. Trả vượt bị chặn. Khoản trả trước chưa làm ở Giai đoạn 3. | Duy (trưởng nhóm), 01/01/2027 |
| 21 | Hóa đơn đã ghi sổ mà bị sửa? | Nhóm | Đảo bút toán cũ rồi ghi lại theo phiên bản mới. | Duy (trưởng nhóm), 01/01/2027 |
