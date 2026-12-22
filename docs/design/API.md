# Màn hình, route và quyền

Bản nháp 1, chưa duyệt.

## Quy ước

- Tiền tố `/modules/accounting`, tên route `modules.accounting.*`. Hiện `/modules/accounting` đang chuyển hướng tới trang mẫu; khi có màn hình thật thì đổi dòng đó trong `Routes/web.php`, giữ nguyên `/modules/accounting/examples`.
- Mọi route có `auth` và `can:access Accounting`. Quyền chi tiết và phạm vi đơn vị kiểm tra tiếp trong service theo `acc_unit_members`.
- `{id}` của đơn vị khác trả **404**, không tiết lộ hồ sơ có tồn tại.
- Thao tác tạo và duyệt gửi kèm `idempotency_key`; thao tác trên hồ sơ có sẵn gửi kèm `version`.
- Người gửi, đơn vị, trạng thái, tổng tiền do máy chủ xác định, không lấy từ request.

## Quyền

| Permission | Kế toán viên | Kế toán trưởng | Kiểm soát viên |
| --- | --- | --- | --- |
| `accounting.view` | Có | Có | Có |
| `accounting.entries.create` | Có | Có | |
| `accounting.entries.approve` | | Có | |
| `accounting.payments.create` | Có | Có | |
| `accounting.payments.approve` `[G0-6]` | | Có | |
| `accounting.bank.reconcile` | Có | Có | |
| `accounting.periods.manage` | | Có | |
| `accounting.ai.request` | Có | Có | |
| `accounting.audit.view` | | Có | Có |

Code nền cho Super Admin vượt qua mọi kiểm tra Gate. Vì vậy quy tắc "người lập không tự duyệt" phải kiểm tra trong service, không chỉ bằng permission.

## Route

| Luồng | Method và đường dẫn | Việc | Quyền |
| --- | --- | --- | --- |
| MF-01 | GET `/entries`, GET `/entries/{id}` | Danh sách, chi tiết | view |
| MF-01 | POST `/entries`, PUT `/entries/{id}` | Lập, sửa bản nháp | entries.create |
| MF-01 | POST `/entries/{id}/submit`, `/cancel` | Gửi duyệt, hủy nháp | entries.create |
| MF-01 | POST `/entries/{id}/approve`, `/reject` | Duyệt ghi sổ, từ chối | entries.approve |
| MF-01 | POST `/entries/{id}/reverse` | Lập bút toán đảo (vẫn phải duyệt) | entries.create |
| MF-01 | GET `/ledger` | Sổ tài khoản theo kỳ | view |
| MF-02 | GET `/posting-requests`, GET `/posting-requests/{id}` | Yêu cầu từ hóa đơn | view |
| MF-02 | POST `/posting-requests/{id}/retry` | Xử lý lại sau khi bổ sung tài khoản | entries.create |
| MF-02 | GET `/open-items` | Công nợ phải thu, phải trả | view |
| MF-03 | GET `/payments`, POST `/payments`, PUT `/payments/{id}` | Đề nghị chi | view / payments.create |
| MF-03 | POST `/payments/{id}/submit`, `/proof` | Gửi duyệt, nhập bằng chứng chi | payments.create |
| MF-03 | POST `/payments/{id}/approve`, `/reject`, `/cancel` | Duyệt, từ chối, hủy | payments.approve |
| MF-04 | POST `/bank/statements` | Nhập file sao kê, chạy nền | bank.reconcile |
| MF-04 | GET `/bank/statements/{id}` | Màn hình đối soát | view |
| MF-04 | POST `/bank/statements/{id}/matches` | Tạo nhóm ghép | bank.reconcile |
| MF-04 | POST `/bank/matches/{id}/confirm`, `/reject`, `/undo` | Xác nhận, từ chối, bỏ ghép | bank.reconcile |
| MF-04 | POST `/bank/statements/{id}/finalize`, GET `/bank/statements/{id}/export` | Chốt, xuất danh sách tồn | bank.reconcile / view |
| MF-05 | POST `/periods/{id}/start-close`, `/checks`, `/close`, `/reopen` | Khóa và mở lại kỳ | periods.manage |
| MF-05 | GET `/reports`, GET `/reports/{id}` | Báo cáo đã chốt | view |
| MF-06, 07 | POST `/ai/requests`, GET `/ai/requests/{id}` | Yêu cầu gợi ý, xem kết quả | ai.request |
| MF-06, 07 | POST `/ai/requests/{id}/decision` | Chấp nhận, từ chối kèm lý do | bank.reconcile (MF-06), periods.manage (MF-07) |

## Mã lỗi

| HTTP | `error_code` | Khi nào |
| --- | --- | --- |
| 403 | `forbidden`, `self_approval` | Thiếu quyền; tự duyệt hồ sơ mình lập |
| 404 | | Không tồn tại hoặc ngoài đơn vị được giao |
| 409 | `version_conflict`, `invalid_transition`, `idempotency_mismatch` | Hồ sơ đã đổi; sai trạng thái; dùng lại key cho nội dung khác |
| 409 | `period_closed` | Kỳ đã khóa |
| 422 | `unbalanced`, `account_not_postable`, `mapping_missing` | Lệch Nợ/Có; tài khoản không dùng được; thiếu sơ đồ tài khoản |
| 422 | `exceeds_open_amount`, `exceeds_limit`, `duplicate_proof`, `over_matched`, `currency_mismatch` | Vượt nợ; vượt hạn mức; trùng bằng chứng; ghép vượt; sai tiền tệ |

## Hợp đồng với Invoicing (đề xuất, chưa thống nhất) `[G0-7]`

Gọi nội bộ qua service và event của Laravel, không qua HTTP. Mỗi thông điệp có `event_id`, `source_type`, `source_id`, `source_version`, `occurred_at`.

| Chiều | Thông điệp | Nội dung chính |
| --- | --- | --- |
| Invoicing → Accounting | `invoice.posting_requested` | Loại hóa đơn, đối tượng, tiền tệ, hạn trả, các dòng trước thuế và thuế, tổng |
| Invoicing → Accounting | `receipt.posting_requested` | Khoản thu của khách, tài khoản nhận, tham chiếu |
| Accounting → Invoicing | `posting.completed` / `posting.held` | Mã và số bút toán, hoặc mã lỗi |
| Accounting → Invoicing | `payment.evidence_confirmed` | Mã khoản chi, bằng chứng, danh sách hóa đơn và số tiền |
| Invoicing → Accounting | `allocation.confirmed` / `allocation.rejected` | Mã khoản chi, số tiền thực phân bổ từng hóa đơn, lý do nếu từ chối |

Khi Invoicing chưa có code, thông điệp nằm ở `acc_outbox` với trạng thái chờ và màn hình ghi "Chờ Invoicing". Không tự đánh dấu thành công. Nếu Invoicing từ chối phân bổ, đề nghị chi giữ ở `paid` và cần kế toán xử lý.
