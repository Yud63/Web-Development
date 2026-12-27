# Khai báo custom Accounting

## Giai đoạn 1 · Phần 5 — Khung giao diện và kiểm thử

**Phụ trách:** Phát. Phạm vi ACC-CHG-00, giao diện dùng chung cho ACC-MF-01 đến ACC-MF-05.

Trang tổng quan hiển thị đơn vị hiện tại, vai trò của người dùng và các chức năng được cấp quyền. Trên màn hình nhỏ (960px trở xuống), menu mặc định đóng và mở khi bấm nút Menu. Chức năng chưa có đường dẫn hiển thị “Đang làm” và không có liên kết.

Các trang tổng quan, danh sách và chi tiết đơn vị dùng chung `accounting::layout`. Trang con đặt nội dung trong `@section('page')`. Ba thành phần dùng chung là `<x-accounting::table>`, `<x-accounting::status />` và `<x-accounting::messages />`. Khung tự hiển thị thông báo.

Giữ nguyên kiểm tra quyền trong `Navigation.php` và `CurrentUnit.php`, layout của ERP.Core, `Routes/web.php` và trang bài mẫu. Phần giao diện không thay đổi cấu trúc cơ sở dữ liệu.

### Kiểm thử Phần 5

Chạy `php Modules/Accounting/Tests/verify.php` với 9 ca giao diện và 19 ca đơn vị, phân quyền.

| Hệ quản trị | Kết quả |
| --- | --- |
| MySQL | Đạt 28/28 ca, 121 phép kiểm tra |
| PostgreSQL 15.20 | Đạt 28/28 ca, 121 phép kiểm tra |
| SQL Server 2022 | Chưa chạy được bộ kiểm thử Accounting do lỗi migration của code nền |

SQL Server kết nối thành công nhưng dừng ở `2026_12_14_010000_create_ai_tables` do lỗi cú pháp `ON DELETE RESTRICT`. Nhóm sẽ xử lý sau khi đủ 5 phần và chạy lại bộ kiểm thử Accounting.

---

Theo mẫu mục 4 của CUSTOMIZATION_GUIDE.md. Trạng thái: **bản nháp, chưa duyệt**. Mới có code 5 phần của ACC-CHG-00 (25-27/12/2026); các mục còn lại chưa có code. Thiết kế chi tiết nằm trong `docs/design/`, câu hỏi `G0-số` nằm trong `docs/g0/G0_QUESTIONS.md` của repo nhóm.

Trước khi code một mục: điền người phụ trách, chốt các câu G0 mà mục đó nhắc tới, rồi Leader duyệt.

Dẫn chứng Odoo lấy từ tài liệu bản 18.0, đọc theo bản nguồn mà REFERENCE_SOURCES.md chỉ định.

## ACC-CHG-00: Nền chung: đơn vị, tài khoản, kỳ, tiền, quyền, nhật ký

- **Mã thay đổi / người phụ trách:** ACC-CHG-00 / Phần 1 (đơn vị, thành viên, phân quyền): Duy. Phần 2 (tiền tệ, đánh số chứng từ): Duyen. Phần 3 (tài khoản, kỳ kế toán): Dung. Phần 4 (nhật ký thao tác, outbox): Khai. Phần 5 (giao diện chung, kiểm thử): Phat
- **FR, MF, AC liên quan:** Nền cho ACC-FR-01 đến ACC-FR-07; mục 3, 4, 8 của yêu cầu
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18, [Accounting cheat sheet](https://www.odoo.com/documentation/18.0/applications/finance/accounting/get_started/cheat_sheet.html), mục Chart of accounts: tài khoản có loại và số dư tính từ các dòng bút toán.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: số dư = Nợ trừ Có. Cần xác nhận: chuẩn kế toán và danh sách tài khoản (G0-1), số lẻ và làm tròn (G0-2), tỷ giá (G0-3), số dư đầu kỳ (G0-12).
- **Phạm vi đợt này; phần chưa triển khai:**
  - Đã làm (Phần 1): đơn vị, thành viên, 9 quyền, 3 vai trò, kiểm tra quyền theo đơn vị, 2 trang chỉ đọc, dữ liệu mẫu, kiểm thử.
  - Đã làm (Phần 2): `Money`, `Sequences`, `DocumentType`, model và seeder tiền tệ, migration `2026_12_26_020000_create_acc_currencies_and_sequences_tables.php` thêm `acc_currencies` và `acc_sequences`, ca kiểm thử `money_sequences.php` và `concurrency.php`. Số lẻ và làm tròn chờ duyệt G0-2, G0-3.
  - Đã làm (Phần 3, Dung): migration `2026_12_26_030000_create_acc_accounts_and_periods_tables.php` thêm `acc_accounts` và `acc_periods`; lớp `Accounts`, `Periods`; lỗi nghiệp vụ dùng chung `AccountingException`; `AccountingChartSeeder`; ca kiểm thử `accounts_periods.php`.
    - Tài khoản: 22 tài khoản chọn từ danh mục Thông tư 99/2025/TT-BTC, khai báo ở `Support/DefaultAccounts.php`. Mã không trùng trong một đơn vị. Chỉ tài khoản chi tiết, còn dùng, đúng đơn vị mới được hạch toán. Danh sách chờ duyệt G0-1.
    - Kỳ: 12 kỳ mỗi năm theo tháng dương lịch, không chồng ngày. Kỳ `open` và `reconciling` nhận bút toán, kỳ `closed` thì không. Lấy năm tài chính trùng năm dương lịch là tạm, chưa có người duyệt.
    - Chưa có màn hình cho tài khoản và kỳ. Khóa và mở lại kỳ thuộc ACC-CHG-05; số dư đầu kỳ chờ G0-12.
  - Đã làm (Phần 4): bảng `acc_audits` (chỉ thêm, không sửa/xóa), bảng `acc_outbox`, lớp `Audit` & `Outbox`, job `DispatchOutboxEvent` (bỏ qua khi đang `processing`, thu hồi khi `processing` quá 10 phút, quá 3 lần chuyển `failed`).
  - Đã làm (Phần 5): trang tổng quan, menu theo quyền, bộ chọn đơn vị, thành phần giao diện dùng chung; chi tiết ở đầu tài liệu.
  - Chưa làm, vẫn thuộc ACC-CHG-00: chạy kiểm thử trên SQL Server.
  - Ngoài phạm vi: màn hình tạo đơn vị và gán thành viên, đánh giá lại tỷ giá.
- **Route, request/response và lỗi:** GET `/modules/accounting/units` (danh sách đơn vị của người đang đăng nhập), GET `/modules/accounting/units/{unit}` (chi tiết). Lỗi: chưa đăng nhập thì chuyển về trang đăng nhập; không có `access Accounting` hoặc thiếu quyền thao tác trả 403; đơn vị của người khác và đơn vị không tồn tại trả 404 giống hệt nhau; phân hệ bị tắt trả 404. Đơn vị và thành viên nạp bằng seeder.
- **Vai trò, permission, phạm vi:** 9 permission và 3 vai trò theo bảng trong `docs/design/API.md`, khai báo trong code tại `Enums/UnitRole.php`. **Ma trận là bản tạm, chưa duyệt (G0-4, G0-6).** Vai trò của từng người ở từng đơn vị lưu ở `acc_unit_members`; không gán 3 vai trò spatie trực tiếp cho người dùng, vì vai trò spatie áp dụng cho mọi đơn vị. Tạm thời chưa duyệt: Super Admin thấy mọi đơn vị (G0-13); đơn vị ngừng hoạt động vẫn xem được (G0-14).
- **Bảng, khóa, trạng thái, dữ liệu gốc:** `docs/design/ERD.md` mục 1. Đã tạo: `acc_units`, `acc_unit_members`, `acc_currencies`, `acc_sequences`, `acc_accounts`, `acc_periods`, `acc_audits`, `acc_outbox`. Accounting giữ tài khoản và kỳ. `acc_units` là tạm, chờ thống nhất vì code nền chưa có bảng đơn vị.
- **Migration, dữ liệu cũ, phục hồi:** `2026_12_26_010000_create_acc_units_tables.php`, `2026_12_26_020000_create_acc_currencies_and_sequences_tables.php`, `2026_12_26_020000_create_acc_audits_and_outbox_tables.php`, `2026_12_26_030000_create_acc_accounts_and_periods_tables.php`; mỗi file thêm 2 bảng. Khóa ngoại dùng `noActionOnDelete()`, lý do ở `docs/design/ERD.md`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** Đã có: `UnitAccess` (`unitsFor`, `find`, `allows`, `authorize`), trait `BelongsToUnit` (`visibleTo`), `Accounts` (`loadDefaults`, `postable`), `Periods` (`create`, `createYear`, `forDate`, `forPosting`; `forPosting` phải gọi trong transaction ghi sổ và khóa dòng kỳ), `Audit` (`record`, `forUnit`), `Outbox` (`enqueue` trong transaction + `DB::afterCommit`), `DispatchOutboxEvent` (queue `default`, khóa dòng `lockForUpdate()`, bỏ qua khi đang `processing`, thu hồi về `pending` nếu `processing` quá 10 phút, tối đa 3 lần thử thì `failed`, chống trùng bằng `event_id`). Việc thu hồi cần `DB_QUEUE_RETRY_AFTER` lớn hơn 600 giây; `docs/setup/env.example` đang đặt 1500. Chưa có: `Ledger`.
- **Config/env mới:** Không.
- **Module phụ thuộc; hợp đồng tích hợp:** Không phụ thuộc module khác.
- **Kiểm tra theo AC:** Phần 1 là nền, chưa hoàn thành AC nào.
  - MySQL, máy Duy (Windows, Docker), 26/12/2026: `Modules/Accounting/Tests/verify.php` đạt 19 ca, 0 ca lỗi, 78 phép kiểm tra; `tests/Training/verify.php` của code nền `PASS`, 580 phép kiểm tra. Thử trên trình duyệt: tài khoản 01 chỉ thấy DEMO-A, 04 chỉ thấy DEMO-B, 01 mở đơn vị của 04 thì nhận 404.
  - PostgreSQL, máy thử trên Linux, 25/12/2026: 19 ca đạt.
  - SQL Server, máy thử trên Linux, 25/12/2026: **code nền gốc không migrate được**, do khóa ngoại ở phần AI và phần bài mẫu (Training). Trên bản sao đã sửa các khóa ngoại đó, 19 ca của nhóm đạt nhưng `tests/Training/verify.php` của code nền vẫn lỗi. Nhóm không sửa code nền; cần báo giảng viên.
  - Phần 2, MySQL, máy Duyen (Windows, Docker), 27/12/2026: `Modules/Accounting/Tests/verify.php` đạt 28 ca, 0 ca lỗi, 118 phép kiểm tra; `Tests/concurrency.php` PASS, 8 tiến trình, 200/200 số khác nhau. PostgreSQL và SQL Server chưa kiểm thử Phần 2.
  - Phần 3 ghép với Phần 1, 2, máy thử trên Linux, 27/12/2026: 37 ca `PASS` trên MySQL và PostgreSQL, trong đó 9 ca của Phần 3 (`accounts_periods.php`). Chưa chạy SQL Server.
  - Phần 4 ghép với Phần 1, 2, 3, máy thử trên Linux, 27/12/2026: 45 ca `PASS` trên MySQL và PostgreSQL. Thử worker tắt giữa chừng: sự kiện được thu hồi và chạy lại trên cả hai. Chưa chạy SQL Server.
  - Cả 5 phần ghép lại, máy thử trên Linux, 27/12/2026: 54 ca `PASS`, 266 phép kiểm tra trên cả MySQL và PostgreSQL; `Tests/concurrency.php` PASS 200/200; `tests/Training/verify.php` của code nền PASS trên MySQL. Chưa chạy SQL Server.
  - Cả 5 phần, MySQL, máy Duy (Windows, Docker), 27/12/2026: `Modules/Accounting/Tests/verify.php` đạt 54 ca, 0 ca lỗi, 266 phép kiểm tra; `Tests/concurrency.php` PASS 200/200.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy `Modules/Accounting/Tests/verify.php`, rồi mở `/modules/accounting/overview`. Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Không.
- **Người review / Leader tích hợp / PR:** Duy / Duy / PR #2 (Phần 4), #3 (Phần 3), #4 (Phần 2), #5 (Phần 5)

## ACC-CHG-01: Lập và duyệt bút toán thủ công

- **Mã thay đổi / người phụ trách:** ACC-CHG-01 / chưa phân công
- **FR, MF, AC liên quan:** ACC-FR-01, ACC-MF-01, ACC-AC-01, ACC-RQ-CORE-01
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18, [Accounting cheat sheet](https://www.odoo.com/documentation/18.0/applications/finance/accounting/get_started/cheat_sheet.html), mục Journal entries: mỗi giao dịch ghi Nợ và Có trên nhiều tài khoản trong một bút toán.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: ghi sổ kép. Cần xác nhận: tách người lập và người duyệt, hạn mức (G0-4), sai số cân đối (G0-2), trạng thái từ chối và hủy (G0-11). Nguồn Odoo không chứng minh quy trình duyệt này.
- **Phạm vi đợt này; phần chưa triển khai:** Làm: lập, gửi duyệt, duyệt, từ chối, đảo, sổ tài khoản. Chưa làm: bút toán định kỳ, nhập hàng loạt.
- **Route, request/response và lỗi:** Nhóm route MF-01 trong `docs/design/API.md`. Lỗi: `unbalanced`, `period_closed`, `self_approval`, `version_conflict`.
- **Vai trò, permission, phạm vi:** `entries.create` để lập, `entries.approve` để duyệt; theo đơn vị.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** ERD mục 2. Mỗi bút toán ghi sổ một lần nhờ `unique(entry_id)` ở `acc_postings`.
- **Migration, dữ liệu cũ, phục hồi:** Migration mới, chỉ thêm bảng `acc_*`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** `EntryService`, `PostingService` (dùng chung cho MF-02, 03, 04). Duyệt chạy trực tiếp trong một transaction, không qua queue. Lập bút toán chống trùng bằng idempotency key.
- **Config/env mới:** Không.
- **Module phụ thuộc; hợp đồng tích hợp:** Không.
- **Kiểm tra theo AC:** Chưa chạy. AC-01: bút toán cân ghi đúng một lần, bút toán lệch không đổi số dư. RQ-CORE-01: hai người duyệt cùng lúc chỉ ghi một lần; lệch 0,01 bị chặn; kỳ khóa lúc duyệt thì giữ chờ.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy lại ca chính ở dòng "Kiểm tra theo AC". Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Không.
- **Người review / Leader tích hợp / PR:** Chưa phân công / Duy / chưa có PR

## ACC-CHG-02: Ghi nhận công nợ từ hóa đơn

- **Mã thay đổi / người phụ trách:** ACC-CHG-02 / chưa phân công
- **FR, MF, AC liên quan:** ACC-FR-02, ACC-MF-02, ACC-AC-02, ACC-RQ-CORE-02
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18, [Customer invoices](https://www.odoo.com/documentation/18.0/applications/finance/accounting/customer_invoices.html), mục Invoice creation và Invoice confirmation: hóa đơn nháp chưa ảnh hưởng kế toán; hóa đơn đã xác nhận thì không sửa trực tiếp.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: chỉ hạch toán hóa đơn đã phát hành. Cần xác nhận: sơ đồ tài khoản và thuế (G0-1), bên nào giữ công nợ (G0-7).
- **Phạm vi đợt này; phần chưa triển khai:** Làm: nhận yêu cầu, lập bút toán chờ duyệt, tạo công nợ, trả mã về Invoicing. Chưa làm: tự tính thuế, nợ xấu.
- **Route, request/response và lỗi:** Nhóm route MF-02. Nhận hóa đơn qua service nội bộ, không mở HTTP. Lỗi: `mapping_missing`, `period_closed`, `idempotency_mismatch`.
- **Vai trò, permission, phạm vi:** `entries.create` để xử lý, `entries.approve` để duyệt.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** ERD mục 3. Chống trùng bằng unique nguồn và phiên bản. Hóa đơn gốc thuộc Invoicing, ở đây chỉ lưu bản chụp.
- **Migration, dữ liệu cũ, phục hồi:** Migration mới, chỉ thêm bảng `acc_*`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** `PostingRequestService`, job `ProcessPostingRequest` (queue `default`, gửi lại an toàn, có `held` kèm lý do).
- **Config/env mới:** Không.
- **Module phụ thuộc; hợp đồng tích hợp:** Invoicing: `invoice.posting_requested`, `posting.completed`, `posting.held`. Chưa thống nhất.
- **Kiểm tra theo AC:** Chưa chạy. AC-02: gửi hai lần chỉ có một công nợ. RQ-CORE-02: gửi ba lần sổ phát sinh một lần; hóa đơn sửa sau ghi sổ phải qua điều chỉnh; thiếu tài khoản thì treo.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy lại ca chính ở dòng "Kiểm tra theo AC". Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Không.
- **Người review / Leader tích hợp / PR:** Chưa phân công / Duy / chưa có PR

## ACC-CHG-03: Duyệt chi trả công nợ nhà cung cấp

- **Mã thay đổi / người phụ trách:** ACC-CHG-03 / chưa phân công
- **FR, MF, AC liên quan:** ACC-FR-03, ACC-MF-03, ACC-AC-03, ACC-RQ-CORE-03
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18, [Payments](https://www.odoo.com/documentation/18.0/applications/finance/accounting/payments.html), mục Registering a partial payment và Payments matching: trả một phần, một khoản trả ghép với nhiều hóa đơn.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: trả một phần, trả nhiều hóa đơn. Cần xác nhận: người duyệt chi (G0-6), hạn mức và tách người (G0-4), ranh giới với Invoicing (G0-7).
- **Phạm vi đợt này; phần chưa triển khai:** Làm: đề nghị chi, duyệt, bằng chứng, ghi sổ, bàn giao phân bổ. Chưa làm: trả trước, lệnh chi gửi thẳng ngân hàng.
- **Route, request/response và lỗi:** Nhóm route MF-03. Lỗi: `exceeds_open_amount`, `exceeds_limit`, `duplicate_proof`, `self_approval`.
- **Vai trò, permission, phạm vi:** `payments.create` để lập, `payments.approve` để duyệt.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** ERD mục 3. Giữ chỗ bằng `reserved_amount`; bằng chứng chi unique theo tài khoản và mã ngân hàng. Phân bổ thuộc Invoicing.
- **Migration, dữ liệu cũ, phục hồi:** Migration mới, chỉ thêm bảng `acc_*`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** `PaymentService`. Khóa công nợ theo id tăng dần. Bàn giao qua `acc_outbox`, không coi là xong khi Invoicing chưa xác nhận.
- **Config/env mới:** `accounting_options.payment_limit`: chưa có giá trị, chờ G0-4.
- **Module phụ thuộc; hợp đồng tích hợp:** Invoicing: `payment.evidence_confirmed`, `allocation.confirmed`, `allocation.rejected`. Chưa thống nhất.
- **Kiểm tra theo AC:** Chưa chạy. AC-03: một bằng chứng không dùng hai lần. RQ-CORE-03: hai người cùng trả phần còn lại thì chỉ một người thành công.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy lại ca chính ở dòng "Kiểm tra theo AC". Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Không.
- **Người review / Leader tích hợp / PR:** Chưa phân công / Duy / chưa có PR

## ACC-CHG-04: Đối soát sao kê ngân hàng

- **Mã thay đổi / người phụ trách:** ACC-CHG-04 / chưa phân công
- **FR, MF, AC liên quan:** ACC-FR-04, ACC-MF-04, ACC-AC-04, ACC-RQ-CORE-04
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18, [Bank reconciliation](https://www.odoo.com/documentation/18.0/applications/finance/accounting/bank/reconciliation.html), mục Match existing entries, Batch payments và Manual operations: ghép dòng sao kê với bút toán có sẵn, ghép nhiều khoản, ghi thêm bút toán tay.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: ghép một hoặc nhiều dòng, phần chênh lệch hạch toán riêng. Cần xác nhận: sai số (G0-2), đa tiền tệ (G0-3), mẫu file sao kê.
- **Phạm vi đợt này; phần chưa triển khai:** Làm: nhập CSV/XLSX, chống trùng, gợi ý theo quy tắc, ghép một phần và ghép nhóm, chốt, xuất tồn. Chưa làm: kết nối ngân hàng, ghép khác tiền tệ.
- **Route, request/response và lỗi:** Nhóm route MF-04. Lỗi: `over_matched`, `currency_mismatch`, `invalid_transition`.
- **Vai trò, permission, phạm vi:** `bank.reconcile`.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** ERD mục 4. Dòng sao kê unique theo tài khoản và `line_key`.
- **Migration, dữ liệu cũ, phục hồi:** Migration mới, chỉ thêm bảng `acc_*`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** `StatementImporter` (job, queue `default`), `MatchingService`, `RuleMatcher` (cũng là baseline cho AI-01). Nhập lại file không tạo dòng trùng.
- **Config/env mới:** `accounting_options.import_max_rows`: chưa chốt.
- **Module phụ thuộc; hợp đồng tích hợp:** Không. Khoản thu của khách do Invoicing gửi sang.
- **Kiểm tra theo AC:** Chưa chạy. AC-04: đã ghép + chưa ghép = tổng sao kê. RQ-CORE-04: một khoản thu cho hai hóa đơn và một khoản phí; lỗi giữa bước không ghi dở.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy lại ca chính ở dòng "Kiểm tra theo AC". Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Phần gợi ý AI ở ACC-CHG-06.
- **Người review / Leader tích hợp / PR:** Chưa phân công / Duy / chưa có PR

## ACC-CHG-05: Khóa kỳ và báo cáo nội bộ

- **Mã thay đổi / người phụ trách:** ACC-CHG-05 / chưa phân công
- **FR, MF, AC liên quan:** ACC-FR-05, ACC-MF-05, ACC-AC-05, ACC-RQ-CORE-05
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18, [Year-end closing](https://www.odoo.com/documentation/18.0/applications/finance/accounting/reporting/year_end.html), mục Before closure và Lock everything date: kiểm tra trước khi khóa; sau ngày khóa không sửa hoặc ghi mới bút toán thuộc kỳ.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: danh sách kiểm tra và chặn ghi sau khóa. **Khác nguồn:** Odoo tự dời bút toán sang ngày sau ngày khóa, còn đề yêu cầu chặn, nên nhóm chặn. Cần xác nhận: quyền mở lại kỳ (G0-5), mẫu báo cáo (G0-1).
- **Phạm vi đợt này; phần chưa triển khai:** Làm: kiểm tra, khóa, snapshot, bảng cân đối phát sinh. Chưa làm: báo cáo khác cho đến khi chốt mẫu, nộp cơ quan nhà nước.
- **Route, request/response và lỗi:** Nhóm route MF-05. Lỗi: `period_closed`, `invalid_transition`.
- **Vai trò, permission, phạm vi:** `periods.manage`.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** ERD mục 5. Snapshot và báo cáo chỉ thêm, có phiên bản.
- **Migration, dữ liệu cũ, phục hồi:** Migration mới, chỉ thêm bảng `acc_*`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** `PeriodCloseService`. Khóa dòng kỳ trước khi đọc. Xuất báo cáo lớn chạy job.
- **Config/env mới:** Không.
- **Module phụ thuộc; hợp đồng tích hợp:** Dashboard đọc số liệu kỳ đã ghi sổ và trạng thái khóa; hợp đồng chưa bàn.
- **Kiểm tra theo AC:** Chưa chạy. AC-05: sau khóa không ghi được, báo cáo cũ không bị đè. RQ-CORE-05: ghi sổ đồng thời với khóa kỳ không lọt; cùng snapshot cho cùng kết quả.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy lại ca chính ở dòng "Kiểm tra theo AC". Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Phần dự báo ở ACC-CHG-07.
- **Người review / Leader tích hợp / PR:** Chưa phân công / Duy / chưa có PR

## ACC-CHG-06: AI-01: Xếp hạng phương án đối soát

- **Mã thay đổi / người phụ trách:** ACC-CHG-06 / chưa phân công
- **FR, MF, AC liên quan:** ACC-FR-06, ACC-MF-06, ACC-AC-06, ACC-AI-01-RQ-01 đến RQ-10
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Microsoft Dynamics 365 Business Central, [Reconcile bank accounts with Copilot](https://learn.microsoft.com/en-us/dynamics365/business-central/bank-reconciliation-with-copilot): gợi ý ghép giao dịch ngân hàng với bút toán. Dẫn theo REFERENCE_SOURCES.md của đề, nhóm chưa tự trích mục cụ thể.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: chỉ gợi ý, người dùng quyết định. Model và ngưỡng là yêu cầu của đề, không phải của Microsoft.
- **Phạm vi đợt này; phần chưa triển khai:** Chưa bắt đầu. Chờ dữ liệu (G0-8).
- **Route, request/response và lỗi:** Nhóm route MF-06, 07.
- **Vai trò, permission, phạm vi:** `ai.request`; chấp nhận cần `bank.reconcile`.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** ERD mục 6.
- **Migration, dữ liệu cũ, phục hồi:** Migration mới, chỉ thêm bảng `acc_*`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** Job `RankMatches`, queue riêng `accounting-ai` và worker riêng; sửa `docker-compose.yml` cần Leader duyệt. Timeout nhỏ hơn retry-after.
- **Config/env mới:** Địa chỉ model server nội bộ: chưa chốt.
- **Module phụ thuộc; hợp đồng tích hợp:** Model server do nhóm tự chạy trong Docker.
- **Kiểm tra theo AC:** Chưa chạy. 30 ca tích hợp theo SYS-05.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy lại ca chính ở dòng "Kiểm tra theo AC". Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Xem `ml/acc_ai_01_recon/`. Chưa có dữ liệu, checkpoint hay kết quả đo. Bằng chứng không gọi API ngoài: chưa có.
- **Người review / Leader tích hợp / PR:** Chưa phân công / Duy / chưa có PR

## ACC-CHG-07: AI-02: Dự báo dòng tiền

- **Mã thay đổi / người phụ trách:** ACC-CHG-07 / chưa phân công
- **FR, MF, AC liên quan:** ACC-FR-07, ACC-MF-07, ACC-AC-07, ACC-AI-02-RQ-01 đến RQ-10
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Microsoft Dynamics 365 Finance, [Cash forecast](https://learn.microsoft.com/en-us/dynamics365/finance/finance-insights/cash-flow-forecast-intro): dự báo dòng tiền từ dữ liệu tài chính. Theo REFERENCE_SOURCES.md, tính năng này đã ngừng phát triển, chỉ dùng làm dẫn chứng nghiệp vụ.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: dự báo để tham khảo. Cần xác nhận: ý nghĩa của "chấp nhận" dự báo (G0-9).
- **Phạm vi đợt này; phần chưa triển khai:** Chưa bắt đầu. Chờ dữ liệu (G0-8).
- **Route, request/response và lỗi:** Nhóm route MF-06, 07.
- **Vai trò, permission, phạm vi:** `ai.request`; chấp nhận cần `periods.manage`.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** ERD mục 6. Chạy trên snapshot, không tạo bút toán.
- **Migration, dữ liệu cũ, phục hồi:** Migration mới, chỉ thêm bảng `acc_*`. Chưa có dữ liệu cũ. Khôi phục: sao lưu database trước khi chạy; rollback xóa bảng `acc_*` chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:** Job `ForecastCash`, cùng queue `accounting-ai`.
- **Config/env mới:** Như ACC-CHG-06.
- **Module phụ thuộc; hợp đồng tích hợp:** Hóa đơn mở lấy từ `acc_open_items`.
- **Kiểm tra theo AC:** Chưa chạy. 30 ca tích hợp theo SYS-05.
- **Triển khai, smoke test, khôi phục:** Theo `docs/setup/README.md` mục 6. Smoke test: chạy lại ca chính ở dòng "Kiểm tra theo AC". Khôi phục: quay về bản code trước, giữ nguyên bảng mới.
- **AI:** Xem `ml/acc_ai_02_cashflow/`. Chưa có dữ liệu, checkpoint hay kết quả đo. Bằng chứng không gọi API ngoài: chưa có.
- **Người review / Leader tích hợp / PR:** Chưa phân công / Duy / chưa có PR
