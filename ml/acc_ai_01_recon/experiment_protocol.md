# Experiment protocol — ACC-AI-01 Xếp hạng phương án đối soát ngân hàng

Trạng thái: **chưa khóa**. Khóa trước khi train; không sửa sau khi mở tập test (EXP-01, DATA-03).

| Mục | Nội dung |
| --- | --- |
| Câu hỏi nghiệp vụ | Gắn vào ACC-MF-04 (đối soát): chỉ tạo đề nghị ghép, kế toán duyệt. |
| Input | Dòng sao kê (ngày, tiền tệ, số tiền, diễn giải); bút toán còn mở và phân bổ trước thời điểm đối soát. |
| Target / ground truth | Nhóm dòng sao kê–bút toán đã được kế toán xác nhận; có nhãn không có cặp đúng. |
| Feature và cutoff | Chưa chốt. |
| Dữ liệu, split, hash | Chưa có. Quy mô sàn: 500 contexts, 2.000 candidates, 5.000 cặp có nhãn, 100 contexts test, ≥30% hard negatives; group split theo nguồn và thực thể. |
| Metric chính / phụ | Xem ml/README.md. |
| Hai baseline | Exact amount/date + fuzzy text; ranker tuyến tính. |
| Phương pháp đề xuất | Pairwise/listwise ranker từ đặc trưng số/ngày và encoder diễn giải; sinh ứng viên một–một, một–nhiều có giới hạn rồi xếp hạng. |
| Hai ablation | Chưa chốt (EXP-03). |
| Không gian tuning, phần cứng, thời gian | Chưa chốt. |
| Seed | 3 seed. |
| Ca khó bắt buộc | Phí ngân hàng; cùng số tiền khác khách; gộp nhiều hóa đơn; sai tiền tệ; chưa có bút toán. Có ca kết hợp hai điều kiện khó. |
| Người review | |
