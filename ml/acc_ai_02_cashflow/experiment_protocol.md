# Experiment protocol — ACC-AI-02 Dự báo dòng tiền theo đơn vị và kịch bản

Trạng thái: **chưa khóa**. Khóa trước khi train; không sửa sau khi mở tập test (EXP-01, DATA-03).

| Mục | Nội dung |
| --- | --- |
| Câu hỏi nghiệp vụ | Gắn vào ACC-MF-05 (khóa kỳ): kịch bản trên snapshot, không tạo bút toán. |
| Input | Thu/chi theo tuần, hóa đơn mở, hạn thanh toán, số dư tại ngày chốt; chỉ dùng thông tin đã biết. |
| Target / ground truth | Tổng thu, chi, số dư thực tế từng tuần tương lai; không dùng hóa đơn tạo sau ngày dự báo. |
| Feature và cutoff | Chưa chốt. |
| Dữ liệu, split, hash | Chưa có. Quy mô sàn: 20 chuỗi × 104 tuần, 3 rolling-origin folds, ≥12 mốc test cuối; không random split. |
| Metric chính / phụ | Xem ml/README.md. |
| Hai baseline | Seasonal naive; kế hoạch thu/chi theo ngày đến hạn. |
| Phương pháp đề xuất | Mô hình đa chuỗi có biến ngoại sinh và quantile loss; dự báo thu/chi riêng rồi đối chiếu số dư; horizon 4/8/12 tuần, p10/p50/p90. |
| Hai ablation | Chưa chốt (EXP-03). |
| Không gian tuning, phần cứng, thời gian | Chưa chốt. |
| Seed | 3 seed. |
| Ca khó bắt buộc | Khách trả một phần; kỳ nghỉ; khoản lớn không lặp; thiếu lịch sử; thay đổi kỳ kế toán. Có ca kết hợp hai điều kiện khó. |
| Người review | |
