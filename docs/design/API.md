# Màn hình, route và quyền

## Accounting · Giai đoạn 1 · Phần 5 — Tổng quan và chọn đơn vị

Các đường dẫn dưới đây trả về giao diện web hoặc chuyển hướng. Cả hai dùng middleware `web`, `module.active:Accounting`, `auth` và `can:access Accounting`.

| Phương thức | Đường dẫn | Tên route | Kết quả |
| --- | --- | --- | --- |
| GET | `/modules/accounting/overview` | `modules.accounting.overview` | Hiển thị tổng quan và các chức năng theo quyền tại đơn vị hiện tại. |
| POST | `/modules/accounting/current-unit` | `modules.accounting.current-unit` | Lưu đơn vị hợp lệ vào phiên rồi chuyển hướng về trang tổng quan. |

**Xác định đơn vị.** `CurrentUnit` đối chiếu lựa chọn trong phiên với danh sách từ `UnitAccess::unitsFor()`. Nếu chưa chọn hoặc quyền đã bị thu hồi, hệ thống lấy đơn vị đầu tiên còn được phép truy cập. Nếu danh sách rỗng, trang hiển thị hướng dẫn và ẩn các mục nghiệp vụ. `Navigation` lọc menu theo quyền tại đơn vị đó.

**Chuyển đơn vị.** Biểu mẫu gửi mã CSRF và `unit_id` bắt buộc, kiểu số nguyên, tối thiểu 1. Dữ liệu không hợp lệ được trả về biểu mẫu kèm lỗi. Đơn vị không tồn tại hoặc ngoài phạm vi truy cập trả về HTTP 404. Quyền truy cập phân hệ vẫn được kiểm tra riêng.

Giữ nguyên `/modules/accounting` và `/modules/accounting/examples`. Các mục “Đang làm” chưa có liên kết nghiệp vụ.

**Kiểm thử Phần 5.** MySQL và PostgreSQL đạt 28/28 ca trên mỗi hệ. SQL Server chưa chạy được bộ kiểm thử Accounting do lỗi migration của code nền. Nhóm sẽ xử lý sau khi đủ 5 phần. Xem [kết quả chi tiết](../../Modules/Accounting/CUSTOMIZATION.md).

---

Bản nháp 1, chưa duyệt. Trong bảng Route, các route đã có code gồm GET `/units` và GET `/units/{unit}` (ACC-CHG-00, Phần 1), GET `/modules/accounting/overview` và POST `/modules/accounting/current-unit` (Phần 5); các route khác là thiết kế.

## Quy ước

- Tiền tố `/modules/accounting`, tên route `modules.accounting.*`. Hiện `/modules/accounting` đang chuyển hướng tới trang mẫu; khi có màn hình thật thì đổi dòng đó trong `Routes/web.php`, giữ nguyên `/modules/accounting/examples`.
- Mọi route có `auth` và `can:access Accounting`. Quyền chi tiết và phạm vi đơn vị kiểm tra tiếp trong code qua `UnitAccess`, theo `acc_unit_members`. **Không dùng `can:accounting.*` ở route**, vì cách đó không biết đang hỏi đơn vị nào.
- Route của nhóm đặt trong `Routes/accounting.php`, tự khai báo đủ 4 lớp: `web`, `module.active:Accounting`, `auth`, `can:access Accounting`.
- `{id}` của đơn vị khác trả **404**, không tiết lộ hồ sơ có tồn tại.
- Thao tác tạo và duyệt gửi kèm `idempotency_key`; thao tác trên hồ sơ có sẵn gửi kèm `version`.
- Người gửi, đơn vị, trạng thái, tổng tiền do máy chủ xác định, không lấy từ request.

## Quyền

Ma trận dưới đây là bản tạm, chưa duyệt `[G0-4]` `[G0-6]`. Code khai báo ở `Enums/UnitRole.php`; đổi bảng này thì sửa cả ở đó và ở `Tests/cases/units.php`.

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

### Cách kiểm tra quyền

Được phép khi đủ cả ba: có `access Accounting`, là thành viên của đơn vị, và vai trò tại đơn vị đó có quyền cần dùng. Không gán vai trò `accounting.staff`, `accounting.chief`, `accounting.controller` trực tiếp cho người dùng.

| Cần làm | Gọi |
| --- | --- |
| Đầu mỗi thao tác | `UnitAccess::authorize($user, $unitId, $permission)`: không vào được phân hệ thì 403, ngoài đơn vị thì 404, thiếu quyền thì 403 |
| Ẩn hiện nút | `UnitAccess::allows($user, $unit, $permission)` |
| Danh sách đơn vị của người dùng | `UnitAccess::unitsFor($user)` |
| Lọc bảng có cột `unit_id` | Model dùng trait `BelongsToUnit`, gọi `visibleTo($user)`. Chỉ lọc phạm vi, vẫn phải gọi `authorize` |

Tạm thời chưa duyệt: Super Admin thấy mọi đơn vị `[G0-13]`; đơn vị ngừng hoạt động vẫn xem được `[G0-14]`.

Code nền cho Super Admin vượt qua mọi kiểm tra Gate. Vì vậy quy tắc "người lập không tự duyệt" phải kiểm tra trong service, không chỉ bằng permission.

## Route

| Luồng | Method và đường dẫn | Việc | Quyền |
| --- | --- | --- | --- |
| Nền (CHG-00) | GET `/units` | Danh sách đơn vị của mình và vai trò tại đó. **Đã có code** | access Accounting |
| Nền (CHG-00) | GET `/units/{unit}` | Tên, tiền hạch toán, múi giờ, trạng thái. **Đã có code** | view |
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

Trong code, lỗi nghiệp vụ ném bằng `AccountingException` với `errorCode` theo bảng này. Chưa có route nào trả các lỗi về kỳ và tài khoản, nên mã HTTP của chúng là dự kiến.

| HTTP | `error_code` | Khi nào |
| --- | --- | --- |
| 403 | `forbidden`, `self_approval` | Thiếu quyền; tự duyệt hồ sơ mình lập |
| 404 | | Không tồn tại hoặc ngoài đơn vị được giao |
| 409 | `version_conflict`, `invalid_transition`, `idempotency_mismatch` | Hồ sơ đã đổi; sai trạng thái; dùng lại key cho nội dung khác |
| 409 | `period_closed` | Kỳ đã khóa |
| 422 | `period_not_found` | Chưa có kỳ kế toán cho ngày chứng từ. **Đã có code** (Phần 3) |
| 422 | `period_overlap` | Tạo kỳ trùng ngày với kỳ đã có trong đơn vị. **Đã có code** (Phần 3) |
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
