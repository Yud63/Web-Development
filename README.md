# ERP.Core — Phân hệ Kế toán (Accounting), repo làm việc của nhóm

Repo này chỉ chứa **phần nhóm tự làm** cho phân hệ số 1 Kế toán của đề tài ERP.Core: code module, pipeline AI và tài liệu thiết kế. Không chứa bộ code nền của đề tài.

> Repo đề tài chung chỉ được đọc. Code ở đây được chép vào **fork** của repo gốc khi nộp PR; chỉ Leader tích hợp vào repo gốc.

## Cấu trúc

| Thư mục | Nội dung | Khi nộp |
| --- | --- | --- |
| `Modules/Accounting/` | Code Laravel của 5 luồng ACC-MF-01..05 và tích hợp AI | Chép đè vào `Modules/Accounting/` trong fork |
| `ml/acc_ai_01_recon/` | ACC-AI-01: xếp hạng phương án đối soát ngân hàng | Theo quy định nộp AI của nhóm/Leader |
| `ml/acc_ai_02_cashflow/` | ACC-AI-02: dự báo dòng tiền theo đơn vị và kịch bản | Như trên |
| `docs/g0/` | Câu hỏi và quyết định G0 | Đính kèm PR |
| `docs/design/` | ERD, trạng thái, API | Đính kèm PR |

Các file `Modules/Accounting/Config/config.php`, `Routes/web.php`, `REQUIREMENTS.md` và `Examples/` đã có sẵn trong repo gốc nên **không** đặt ở đây, tránh ghi đè.

## Cách làm việc

1. Thiết kế và khai báo trước: điền `Modules/Accounting/CUSTOMIZATION.md` cho từng mã thay đổi.
2. Chốt G0 (`docs/g0/G0_QUESTIONS.md`) trước khi code quy tắc nghiệp vụ.
3. Chạy thử trên bản code nền của đề tài: chép `Modules/Accounting/` của repo này vào thư mục code nền trên máy, chạy Docker theo README đề tài.
4. Khi nộp: tạo nhánh `feat/accounting-ACC-MF-xx` trên fork, chép file, commit, mở PR về repo gốc.

## Tài liệu tham chiếu (trong repo đề tài)

`REQUIREMENTS.md`, `Modules/Accounting/REQUIREMENTS.md`, `CUSTOMIZATION_GUIDE.md`, `AI_REQUIREMENTS_STANDARD.md`, `STUDENT_EXAMPLES.md`, `IMPLEMENTATION_AUDIT.md`, `REFERENCE_SOURCES.md`.
