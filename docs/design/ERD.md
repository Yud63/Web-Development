# ERD phân hệ Kế toán

Bản nháp 1, chưa duyệt. Đã tạo bằng migration: `acc_units`, `acc_unit_members`, `acc_currencies`, `acc_sequences`, `acc_accounts`, `acc_periods`, `acc_audits`, `acc_outbox`, `acc_entries`, `acc_entry_lines`, `acc_postings`, `acc_reversals` và 6 bảng ở mục 3. Các bảng khác là thiết kế. Tất cả bảng có tiền tố `acc_`.

## Quy ước chung

- **Khóa chính** UUID cho hồ sơ nghiệp vụ, số tự tăng cho bảng dòng và danh mục.
- **Tiền** `decimal(20,4)`, tỷ giá `decimal(20,8)`. Tính bằng chuỗi/bcmath, không dùng float. Số lẻ thực tế theo `acc_currencies.precision` `[G0-2]`.
- **Trạng thái** lưu `string(24)` kèm PHP Enum, không dùng ENUM của database.
- **`version`** tăng mỗi lần sửa. Người dùng gửi kèm version đang xem; lệch thì trả 409.
- **Không xóa dây chuyền.** Khóa ngoại dùng `noActionOnDelete()`, không dùng `restrictOnDelete()`: SQL Server không nhận từ khóa `RESTRICT` nên migration sẽ lỗi. Với `NO ACTION`, database vẫn chặn xóa dòng cha khi còn dòng con. Chứng từ không bị xóa, chỉ đổi trạng thái.
- **Không đặt unique trên cột có thể NULL**, vì SQL Server coi các NULL là trùng nhau, khác MySQL và PostgreSQL. Phần nào "chỉ có sau khi duyệt" thì tách bảng riêng, như `acc_postings`.
- Tên index dưới 64 ký tự.

## 1. Nền chung

```mermaid
erDiagram
    acc_units ||--o{ acc_unit_members : co
    acc_units ||--o{ acc_accounts : co
    acc_units ||--o{ acc_periods : co
    acc_units ||--o{ acc_sequences : co
    acc_accounts |o--o{ acc_accounts : "tai khoan cha"
```

| Bảng | Cột chính | Ràng buộc |
| --- | --- | --- |
| `acc_units` | code, name, base_currency, timezone, is_active | unique(code). `base_currency` chưa có khóa ngoại vì `acc_currencies` chưa tạo |
| `acc_unit_members` | unit_id, user_id, role, approval_limit (trống là không giới hạn) | unique(unit_id, user_id, role); index(user_id). role: `staff`, `chief`, `controller` |
| `acc_currencies` | code, name, precision | khóa chính là code |
| `acc_accounts` | unit_id, code, name, type, normal_side, parent_id, is_postable, is_active | unique(unit_id, code). Chỉ hạch toán vào tài khoản `is_postable` `[G0-1]` |
| `acc_periods` | unit_id, fiscal_year, period_no, start_date, end_date, status, version | unique(unit_id, fiscal_year, period_no). Các kỳ không chồng ngày |
| `acc_sequences` | unit_id, fiscal_year, doc_type, next_no | unique(unit_id, fiscal_year, doc_type) |
| `acc_audits` | unit_id, actor_id, subject_type, subject_id, event, from_status, to_status, reason, created_at | Chỉ thêm, không sửa. index(subject_type, subject_id) |
| `acc_outbox` | event_id, topic, payload, status, attempts, last_error, available_at, sent_at | unique(event_id). Ghi cùng transaction với nghiệp vụ, worker gửi sau; bỏ qua khi đang `processing`, quá 10 phút thu hồi về `pending`, quá 3 lần chuyển `failed` |

## 2. Bút toán (ACC-MF-01)

```mermaid
erDiagram
    acc_periods ||--o{ acc_entries : thuoc
    acc_entries ||--|{ acc_entry_lines : gom
    acc_accounts ||--o{ acc_entry_lines : "hach toan"
    acc_entries ||--o| acc_postings : "ghi so"
    acc_entries ||--o| acc_reversals : "bi dao boi"
```

| Bảng | Cột chính | Ràng buộc |
| --- | --- | --- |
| `acc_entries` | unit_id, period_id, entry_date, type (manual, invoice, payment, bank_fee, opening, reversal), description, document_ref, document_date, currency, fx_rate, status, version, created_by, idempotency_key, request_hash, reverses_entry_id | unique(unit_id, created_by, idempotency_key). `entry_date` nằm trong kỳ |
| `acc_entry_lines` | entry_id, line_no, account_id, partner_type, partner_ref, partner_name, description, debit, credit, debit_base, credit_base | unique(entry_id, line_no). Đúng một phía lớn hơn 0 |
| `acc_postings` | entry_id, unit_id, fiscal_year, entry_no, posted_by, posted_at | **unique(entry_id)**; unique(unit_id, fiscal_year, entry_no) |
| `acc_reversals` | original_entry_id, reversal_entry_id, reason | unique(original_entry_id); unique(reversal_entry_id). Chỉ thêm dòng lúc bút toán đảo được ghi sổ `[G0-12]` |

**Vì sao tách `acc_postings`:** một dòng ở đây nghĩa là "đã ghi sổ". `unique(entry_id)` bảo đảm hai người duyệt cùng lúc chỉ tạo một lần ghi sổ, kể cả khi code có lỗi. Sổ tài khoản luôn tính từ `acc_entry_lines` nối với `acc_postings`.

## 3. Công nợ và chi trả (ACC-MF-02, ACC-MF-03)

```mermaid
erDiagram
    acc_posting_requests |o--o| acc_entries : "tao ra"
    acc_posting_requests ||--o| acc_open_items : "sinh cong no"
    acc_payment_requests ||--|{ acc_payment_items : gom
    acc_open_items ||--o{ acc_payment_items : "duoc tra boi"
    acc_payment_requests ||--o| acc_payment_proofs : "co bang chung"
    acc_payment_proofs ||--|| acc_entries : "hach toan"
```

| Bảng | Cột chính | Ràng buộc |
| --- | --- | --- |
| `acc_account_mappings` | unit_id, document_type, line_kind, account_id | unique(unit_id, document_type, line_kind). Thiếu dòng khớp thì treo yêu cầu, không tự đoán |
| `acc_posting_requests` | unit_id, source_module, source_type, source_id, source_version, event_id, payload, payload_hash, status, error_code, error_message, entry_id | **unique(source_module, source_type, source_id, source_version)**; unique(event_id) |
| `acc_open_items` | unit_id, posting_request_id, account_id (131 hoặc 331), direction (receivable, payable), partner_ref, partner_name, document_ref, document_date, currency, original_amount, open_amount, reserved_amount, due_date, status, version | unique(posting_request_id). `0 ≤ reserved ≤ open ≤ original` |
| `acc_payment_requests` | unit_id, partner_ref, partner_name, beneficiary_name, beneficiary_bank, beneficiary_account, currency, amount, pay_account_id, document_ref, document_date, description, status, version, created_by, approved_by, approved_at, idempotency_key, request_hash | unique(unit_id, created_by, idempotency_key). amount = tổng các dòng |
| `acc_payment_items` | payment_request_id, open_item_id, amount | unique(payment_request_id, open_item_id) |
| `acc_payment_proofs` | payment_request_id, pay_account_id, bank_reference, paid_date, amount, entry_id, confirmed_by | **unique(payment_request_id)**; **unique(pay_account_id, bank_reference)**; unique(entry_id) |

**Chống trả vượt nợ:** khi duyệt chi, khóa các dòng `acc_open_items` theo thứ tự id, kiểm tra `amount ≤ open_amount - reserved_amount`, rồi cộng vào `reserved_amount`. Người thứ hai vào sau sẽ thấy phần còn lại đã bị giữ. `open_amount` chỉ giảm khi Invoicing xác nhận đã phân bổ `[G0-7]`.

**Hóa đơn đã ghi sổ mà gửi phiên bản mới:** yêu cầu chuyển sang `needs_adjustment`, kế toán xử lý bằng bút toán đảo rồi hạch toán lại. Không sửa bút toán cũ.

## 4. Đối soát ngân hàng (ACC-MF-04)

```mermaid
erDiagram
    acc_bank_accounts ||--o{ acc_bank_statements : co
    acc_bank_statements ||--|{ acc_bank_lines : gom
    acc_bank_statements ||--o{ acc_match_groups : "doi soat"
    acc_match_groups ||--|{ acc_match_items : gom
    acc_bank_lines |o--o{ acc_match_items : "phia ngan hang"
    acc_entry_lines |o--o{ acc_match_items : "phia so sach"
```

| Bảng | Cột chính | Ràng buộc |
| --- | --- | --- |
| `acc_bank_accounts` | unit_id, account_id, bank_name, account_no_masked, currency | unique(account_id) |
| `acc_bank_statements` | bank_account_id, from_date, to_date, opening_balance, closing_balance, file_hash, status, version | unique(bank_account_id, file_hash) |
| `acc_bank_lines` | statement_id, bank_account_id, line_key, txn_date, amount (âm là chi), currency, reference, description, status | **unique(bank_account_id, line_key)** |
| `acc_match_groups` | statement_id, status, ai_request_id, created_by, confirmed_by, version | |
| `acc_match_items` | group_id, side (bank, ledger), bank_line_id, entry_line_id, amount | Đúng một trong hai cột dòng có giá trị, theo `side` |

- **`line_key`:** dùng mã giao dịch của ngân hàng nếu có. Nếu không, dùng hash(ngày, số tiền, tham chiếu, diễn giải) kèm số thứ tự lần xuất hiện trong ngày, để hai giao dịch giống hệt nhau nhưng có thật không bị bỏ nhầm.
- **Phí ngân hàng:** lập bút toán phí (`type = bank_fee`) và ghi sổ trước, rồi ghép như dòng sổ sách bình thường. Nhờ vậy nhóm ghép luôn cân: tổng phía ngân hàng bằng tổng phía sổ sách.
- **Chống ghép vượt:** khi xác nhận, khóa dòng sao kê và dòng bút toán, tính lại tổng đã ghép từ `acc_match_items` của các nhóm đã xác nhận.
- **ACC-AC-04:** với mỗi sao kê, tổng đã ghép + tổng chưa ghép = tổng các dòng, tính riêng theo thu và chi.

## 5. Khóa kỳ và báo cáo (ACC-MF-05)

```mermaid
erDiagram
    acc_periods ||--o{ acc_close_checks : "kiem tra"
    acc_periods ||--o{ acc_snapshots : chup
    acc_snapshots ||--|{ acc_snapshot_lines : gom
    acc_snapshots ||--o{ acc_reports : "lap tu"
```

| Bảng | Cột chính | Ràng buộc |
| --- | --- | --- |
| `acc_close_checks` | period_id, run_no, check_code, result, detail, exception_by, exception_reason | unique(period_id, run_no, check_code) |
| `acc_snapshots` | period_id, version_no, last_entry_no, data_hash, created_by | unique(period_id, version_no) |
| `acc_snapshot_lines` | snapshot_id, account_id, opening_debit, opening_credit, period_debit, period_credit, closing_debit, closing_credit | unique(snapshot_id, account_id) |
| `acc_reports` | snapshot_id, report_type, template_version, content, content_hash | unique(snapshot_id, report_type, template_version) |

Snapshot và báo cáo chỉ thêm, không sửa. Mở lại kỳ rồi khóa lần nữa tạo `version_no` mới, bản cũ giữ nguyên.

**Ghi sổ đúng lúc khóa kỳ:** cả hai thao tác đều phải khóa dòng `acc_periods` trước tiên rồi mới đọc trạng thái. Ai lấy khóa trước thì xong trước, nên không có bút toán nào lọt vào kỳ đã khóa.

## 6. AI (ACC-MF-06, ACC-MF-07)

```mermaid
erDiagram
    acc_ai_models ||--o{ acc_ai_requests : "chay bang"
    acc_ai_requests ||--o| acc_ai_decisions : "nguoi quyet dinh"
```

| Bảng | Cột chính | Ràng buộc |
| --- | --- | --- |
| `acc_ai_models` | task, version, checkpoint_sha256, schema_version, is_active | unique(task, version) |
| `acc_ai_requests` | unit_id, task, subject_type, subject_id, subject_version, requested_by, model_id, input_snapshot, input_hash, cutoff_at, status, output, confidence, error_code, idempotency_key | unique(requested_by, task, idempotency_key) |
| `acc_ai_decisions` | ai_request_id, decision, reason, actor_id | unique(ai_request_id) |

Model chỉ ghi vào các bảng này. Muốn thành cặp ghép thật vẫn phải qua bước xác nhận của ACC-MF-04.

## Thứ tự khóa dòng

Mọi giao dịch khóa theo đúng thứ tự này để tránh khóa chéo (deadlock):

`acc_periods` → `acc_entries` → `acc_posting_requests` → `acc_payment_requests` → `acc_open_items` (id tăng dần) → `acc_bank_statements` → `acc_bank_lines` → `acc_entry_lines` → `acc_sequences`
