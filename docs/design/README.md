# Thiết kế phân hệ Kế toán

Điền sau khi chốt G0. Mỗi bảng/API phải ghi mã FR/MF truy vết.

- `ERD.md`: bảng, khóa, unique/index, trạng thái, module sở hữu dữ liệu. Không dùng ENUM ở tầng DB; tiền dùng decimal hoặc số nguyên đơn vị nhỏ.
- `STATES.md`: vòng đời bút toán, kỳ, dòng sao kê, đề nghị AI (SYS-01) và các chuyển trạng thái hợp lệ.
- `API.md`: route, method, quyền, request/response, lỗi, idempotency key.
