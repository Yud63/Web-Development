# Thiết kế phân hệ Kế toán

Trạng thái: **bản nháp 1, chưa duyệt**. Dựa trên các đề xuất G0 chưa được duyệt; chỗ phụ thuộc ghi `[G0-số]`, trỏ tới `../g0/G0_QUESTIONS.md`. G0 đổi thì sửa thiết kế trước, rồi mới sửa code.

| File | Nội dung |
| --- | --- |
| [ERD.md](ERD.md) | Bảng, khóa, ràng buộc, cách chống ghi trùng |
| [STATES.md](STATES.md) | Trạng thái và các bước chuyển hợp lệ |
| [API.md](API.md) | Màn hình, route, quyền, mã lỗi, hợp đồng với Invoicing |

## Cần duyệt trước khi code

- [ ] **Đơn vị/doanh nghiệp:** code nền chưa có bảng này. Bản nháp tạm đặt `acc_units` trong Kế toán; cần hỏi các nhóm khác có dùng chung không.
- [ ] **Hợp đồng với Invoicing** (cuối API.md) phải được nhóm Invoicing đồng ý `[G0-7]`.
- [ ] **Khoản thu của khách:** đề không có luồng thu riêng trong Kế toán. Bản nháp giả định Invoicing gửi sang như một yêu cầu hạch toán.
- [ ] Nợ/Có, kỳ, duyệt, tiền tệ theo `[G0-1]` đến `[G0-5]`.
