# Phân hệ Kế toán (Accounting)

Phân hệ số 1 của ERP.Core: ghi sổ, theo dõi công nợ, chi trả nhà cung cấp, đối soát ngân hàng, khóa kỳ và báo cáo nội bộ, kèm hai mô hình AI do nhóm tự huấn luyện.

**Hiện tại (31/12/2026):** Giai đoạn 1 (nền chung) và Giai đoạn 2 (bút toán, ACC-MF-01) đã xong code, bộ kiểm thử đạt 88/88 ca trên MySQL. Các luồng ACC-MF-02 đến ACC-MF-05 và hai mô hình AI chưa có code. Các quy tắc nghiệp vụ hiện do trưởng nhóm chốt để làm, chưa phải giảng viên duyệt.

| Mục | Nội dung |
| --- | --- |
| 1 đến 3 | Các mô hình sẽ làm, Giai đoạn 1 và 2 đã làm, tổng quan các giai đoạn |
| 4, 5 | Cách chạy thử, nội dung cần giảng viên xác nhận |
| 6 | Khai báo ACC-CHG-00 (đã có code), theo mẫu ở mục 4 của [CUSTOMIZATION_GUIDE.md](../../CUSTOMIZATION_GUIDE.md) |
| 7 | Khai báo ACC-CHG-01 (đã có code) và thiết kế ACC-CHG-02 đến 07 (chưa có code), bấm vào từng dòng để xem chi tiết |

## 1. Các mô hình sẽ làm

```mermaid
flowchart LR
    SK["Sao kê ngân hàng"] --> MF04["MF-04<br/>Đối soát"]
    AI1["AI-01<br/>Xếp hạng đối soát"] -.->|gợi ý| MF04
    INV["Phân hệ Invoicing"] -->|hóa đơn| MF02["MF-02<br/>Công nợ"]
    MF01["MF-01<br/>Bút toán"] --> SO[("Sổ kế toán")]
    MF02 --> SO
    MF02 -->|còn nợ| MF03["MF-03<br/>Chi trả"]
    MF03 --> SO
    SO --> MF04
    SO --> MF05["MF-05<br/>Khóa kỳ, báo cáo"]
    AI2["AI-02<br/>Dự báo dòng tiền"] -.->|gợi ý| MF05
    classDef ai fill:#fff3cd,stroke:#b58100,color:#332400
    class AI1,AI2 ai
```

Nét liền là luồng dữ liệu nghiệp vụ, nét đứt là gợi ý của AI để người dùng quyết định.

### 5 luồng nghiệp vụ

| Mã | Luồng | Kết quả cần có |
| --- | --- | --- |
| ACC-MF-01 | Lập và duyệt bút toán thủ công | Bút toán cân được ghi sổ đúng một lần, bút toán lệch không làm đổi số dư |
| ACC-MF-02 | Ghi nhận công nợ từ hóa đơn | Gửi trùng hóa đơn chỉ tạo một công nợ |
| ACC-MF-03 | Duyệt chi trả công nợ nhà cung cấp | Một bằng chứng chi không dùng được hai lần cho cùng khoản nợ |
| ACC-MF-04 | Đối soát sao kê ngân hàng | Tổng đã ghép cộng chưa ghép bằng tổng sao kê |
| ACC-MF-05 | Khóa kỳ và báo cáo tài chính nội bộ | Sau khi khóa thì không ghi thêm được, báo cáo cũ không bị ghi đè |

### 2 mô hình AI

| | ACC-AI-01: Xếp hạng phương án đối soát | ACC-AI-02: Dự báo dòng tiền |
| --- | --- | --- |
| Đầu vào | Dòng sao kê, bút toán còn mở | Thu chi theo tuần, hóa đơn mở, hạn thanh toán, số dư |
| Mô hình | Mô hình xếp hạng (pairwise hoặc listwise ranker) | Mô hình đa chuỗi thời gian, quantile loss |
| Đầu ra | 3 phương án ghép tốt nhất kèm lý do | Dự báo 4, 8, 12 tuần với mức thấp, giữa, cao (p10, p50, p90) |
| 2 baseline | Khớp tiền, ngày và chữ gần giống; ranker tuyến tính | Lặp lại theo mùa; kế hoạch thu chi theo ngày đến hạn |
| Ngưỡng của đề | NDCG@5 từ 0,65; Recall@5 từ 0,80 | Sai số thấp hơn ít nhất 10% so với baseline theo mùa |
| Dùng trong | ACC-MF-04 | ACC-MF-05 |

Cả hai do nhóm tự huấn luyện, chạy nội bộ và không gọi API bên ngoài. AI chỉ đưa ra gợi ý: người dùng quyết định, AI không tự ghi sổ. Hiện chưa có dữ liệu, mô hình hay kết quả đo nào.

## 2. Đã làm: Giai đoạn 1 và Giai đoạn 2

### Giai đoạn 1: nền chung (ACC-CHG-00)

| Phần | Người làm | Đã có |
| --- | --- | --- |
| 1 | Duy | Đơn vị, thành viên, 9 quyền, 3 vai trò; người dùng chỉ thấy đơn vị của mình |
| 2 | Duyên | Kiểu tiền không dùng float, tiền tệ, đánh số chứng từ không trùng |
| 3 | Dũng | 22 tài khoản mẫu, 12 kỳ mỗi năm; kỳ đã khóa thì không nhận bút toán |
| 4 | Khai | Nhật ký thao tác chỉ thêm, hàng đợi sự kiện có thử lại |
| 5 | Phát | Trang tổng quan, menu theo quyền, chọn đơn vị, bộ kiểm thử |

Chi tiết từng phần:

| Phần | Bảng dữ liệu | Code chính | Kiểm thử |
| --- | --- | --- | --- |
| 1 | `acc_units`, `acc_unit_members` | `UnitAccess`, `BelongsToUnit`, `UnitRole` | 19 ca, `units.php` |
| 2 | `acc_currencies`, `acc_sequences` | `Money`, `Sequences` | 9 ca, `money_sequences.php`; thêm `concurrency.php` chạy 8 tiến trình cấp 200 số |
| 3 | `acc_accounts`, `acc_periods` | `Accounts`, `Periods`, `DefaultAccounts` | 9 ca, `accounts_periods.php` |
| 4 | `acc_audits`, `acc_outbox` | `Audit`, `Outbox`, `DispatchOutboxEvent` | 8 ca, `audit_outbox.php` |
| 5 | Không có | `OverviewController`, `CurrentUnit`, `Navigation`, layout và 3 thành phần dùng chung | 9 ca, `ui.php` |

### Giai đoạn 2: bút toán (ACC-CHG-01, ACC-MF-01)

| Phần | Người làm | Đã có | Code chính | Kiểm thử |
| --- | --- | --- | --- | --- |
| 1 | Duy | 4 bảng bút toán, quy tắc kiểm tra trước khi ghi sổ, cột hạn mức duyệt | `Entry`, `EntryLine`, `Posting`, `Reversal`, `EntryRules` | 3 ca, `entry_tables.php` |
| 2 | Duyên | Lập, sửa, gửi duyệt, hủy bút toán; số dư đầu kỳ | `EntryService` | 10 ca, `entries.php` |
| 3 | Dũng | Duyệt, từ chối, cấp số và ghi sổ | `PostingService` | 8 ca, `postings.php`; thêm `posting_concurrency.php` cho 8 người duyệt cùng lúc |
| 4 | Khai | Đảo bút toán, sổ tài khoản, màn hình nhật ký | `ReversalService`, `LedgerService` | 7 ca, `ledger.php` |
| 5 | Phát | Màn hình danh sách, lập, sửa, xem và duyệt bút toán, dùng được trên điện thoại | `EntryController`, `Resources/views/entries` | 6 ca, `entry_ui.php` |

Đường đi của một bút toán:

```mermaid
stateDiagram-v2
    direction LR
    state "Nháp" as draft
    state "Chờ duyệt" as submitted
    state "Đã ghi sổ" as posted
    state "Từ chối" as rejected
    state "Đã hủy" as cancelled
    [*] --> draft
    draft --> submitted: Nợ bằng Có
    draft --> cancelled: có lý do
    submitted --> posted: người khác duyệt
    submitted --> rejected: có lý do
    rejected --> draft: sửa lại
```

Bút toán đã ghi sổ thì không sửa, không xóa. Ghi sai thì lập bút toán đảo, và bút toán đảo cũng phải được duyệt.

### Cấu trúc thư mục

Các file nhóm thêm vào `Modules/Accounting/`. Số trong ngoặc, nếu có, là phần phụ trách ở Giai đoạn 1:

```text
Modules/Accounting/
├── CUSTOMIZATION.md             Tài liệu này
├── Contracts/                   Giao diện gửi sự kiện (4)
├── Database/
│   ├── Migrations/              5 file, tạo 12 bảng
│   └── Seeders/                 Quyền và đơn vị mẫu (1), tiền tệ (2), tài khoản và kỳ (3)
├── Enums/                       Quyền, vai trò, chứng từ, tài khoản, kỳ, sự kiện, bút toán
├── Exceptions/                  Lỗi nghiệp vụ dùng chung (3)
├── Http/Controllers/            Đơn vị, tổng quan, bút toán, bút toán đảo, sổ tài khoản, nhật ký
├── Jobs/                        Gửi sự kiện ở chế độ nền (4)
├── Models/                      11 model và điều kiện lọc theo đơn vị
├── Providers/                   Đăng ký route, view, migration của phân hệ (1)
├── Resources/views/             Các màn hình, khung giao diện và thành phần dùng chung
├── Routes/                      accounting.php (nền, bút toán), ledger.php (sổ, nhật ký, đảo)
├── Services/                    Kiểm tra quyền, cấp số, tài khoản, kỳ, nhật ký, sự kiện, bút toán, ghi sổ, đảo, sổ
├── Support/                     Kiểu tiền (2), tài khoản mặc định (3), menu, chọn đơn vị, hướng dẫn lỗi (5)
└── Tests/                       verify.php, concurrency.php, posting_concurrency.php và 10 file ca kiểm thử
```

`Config/`, `Examples/`, `REQUIREMENTS.md` và `Routes/web.php` là file có sẵn của đề tài, nhóm không sửa.

### Các bảng đã tạo

```mermaid
erDiagram
    acc_units ||--o{ acc_unit_members : "thành viên"
    acc_units ||--o{ acc_accounts : "tài khoản"
    acc_units ||--o{ acc_periods : "kỳ kế toán"
    acc_units ||--o{ acc_sequences : "số chứng từ"
    acc_units ||--o{ acc_audits : "nhật ký"
    acc_accounts |o--o{ acc_accounts : "tài khoản cha"
    acc_periods ||--o{ acc_entries : "bút toán"
    acc_entries ||--|{ acc_entry_lines : "dòng Nợ, Có"
    acc_accounts ||--o{ acc_entry_lines : "hạch toán"
    acc_entries ||--o| acc_postings : "lần ghi sổ"
    acc_entries ||--o| acc_reversals : "bị đảo"
```

Hai bảng đứng riêng, không nối khóa ngoại: `acc_currencies` (tiền tệ) và `acc_outbox` (sự kiện chờ gửi).

### Cách kiểm tra quyền theo đơn vị

```mermaid
flowchart LR
    A["Yêu cầu của<br/>người dùng"] --> B{"Được vào<br/>phân hệ?"}
    B -->|không| E1["403"]
    B -->|có| C{"Thuộc<br/>đơn vị này?"}
    C -->|không| E2["404"]
    C -->|có| D{"Vai trò có<br/>quyền này?"}
    D -->|không| E3["403"]
    D -->|có| OK["Cho phép"]
```

Người ngoài đơn vị nhận 404, nên không biết đơn vị đó có tồn tại hay không.

### Cách gửi sự kiện sang phân hệ khác

```mermaid
stateDiagram-v2
    direction LR
    state "Chờ gửi" as pending
    state "Đang gửi" as processing
    state "Đã gửi" as sent
    state "Thất bại" as failed
    [*] --> pending
    pending --> processing
    processing --> sent: thành công
    processing --> pending: lỗi hoặc kẹt quá 10 phút
    processing --> failed: đủ 3 lần
```

### Kết quả kiểm thử

Bộ kiểm thử `Tests/verify.php` của nhóm:

| Hệ quản trị | Giai đoạn 1 (27/12/2026) | Giai đoạn 1 và 2 (31/12/2026) |
| --- | --- | --- |
| MySQL | Đạt 54/54 ca | **Đạt 88/88 ca**; 8 người duyệt cùng lúc chỉ ghi sổ một lần |
| PostgreSQL | Đạt 54/54 ca | Chưa chạy |
| SQL Server | Chưa chạy được vì migration của code nền báo lỗi khóa ngoại | Chưa chạy |

Theo hướng dẫn của giảng viên ngày 28/12/2026, nhóm phát triển và kiểm thử trên MySQL.

## 3. Tổng quan các giai đoạn

```mermaid
flowchart LR
    G0["GĐ 0<br/>Chuẩn bị, G0"] --> G1["GĐ 1<br/>Nền chung"]
    G1 --> G2["GĐ 2<br/>Bút toán"] --> G3["GĐ 3<br/>Công nợ, chi trả"] --> G4["GĐ 4<br/>Đối soát, khóa kỳ"]
    G0 --> G5["GĐ 5<br/>Dữ liệu AI"] --> G6["GĐ 6<br/>Huấn luyện AI"]
    G4 --> G7["GĐ 7<br/>Đưa AI vào web"]
    G6 --> G7 --> G8["GĐ 8<br/>Nghiệm thu"]
    classDef xong fill:#d1f0d9,stroke:#2e7d43,color:#10331b
    classDef tiep fill:#cfe5ff,stroke:#2a6bb0,color:#0d2a4a
    class G1,G2 xong
    class G3 tiep
```

Xanh lá: đã xong code. Xanh dương: làm tiếp theo.

| Giai đoạn | Nội dung | Tình trạng |
| --- | --- | --- |
| 0 | Chuẩn bị, thiết kế, chốt câu hỏi G0 | Có bản thiết kế, câu hỏi G0 chờ duyệt |
| 1 | Nền chung | Xong code |
| 2 | Bút toán (ACC-MF-01) | Xong code, đạt 88/88 ca trên MySQL |
| 3 | Công nợ và chi trả (ACC-MF-02, 03) | Tiếp theo, cần thống nhất với phân hệ Invoicing |
| 4 | Đối soát và khóa kỳ (ACC-MF-04, 05) | Chưa làm |
| 5 | Dữ liệu cho 2 mô hình AI | Chưa làm, chưa có nguồn dữ liệu |
| 6 | Huấn luyện và đánh giá 2 mô hình AI | Chưa làm |
| 7 | Đưa AI vào web (ACC-MF-06, 07) | Chưa làm |
| 8 | Kiểm thử toàn bộ và nghiệm thu | Chưa làm |

Giai đoạn 2 đến 4 (nghiệp vụ) và 5 đến 6 (AI) có thể làm song song, gặp nhau ở giai đoạn 7.

## 4. Chạy thử

1. Cài đặt và nạp dữ liệu mẫu theo [hướng dẫn chạy](https://github.com/Yud63/Web-Development/blob/main/docs/setup/README.md).
2. Đăng nhập `sv.accounting.01@erp.test`, mở `/modules/accounting/overview`. Tài khoản này là kế toán viên và chỉ thấy đơn vị DEMO-A.
3. Thử luồng bút toán: tài khoản 01 vào **Bút toán**, lập một bút toán rồi gửi duyệt; đăng nhập `sv.accounting.02@erp.test` (Kế toán trưởng) để duyệt và ghi sổ; mở **Sổ tài khoản** để xem số dư.
4. Chạy bộ kiểm thử: `php Modules/Accounting/Tests/verify.php`. Dòng cuối phải là `PASS`.

Các mục ghi "Đang làm" trên menu là chức năng của giai đoạn sau.

## 5. Nội dung cần giảng viên xác nhận

1. Dùng hệ thống tài khoản theo Thông tư 99/2025/TT-BTC có phù hợp không?
2. VND không có số lẻ, làm tròn nửa lên, tổng Nợ bằng đúng tổng Có, được không?
3. Người lập không được tự duyệt, kể cả Kế toán trưởng, được không? Hạn mức duyệt là bao nhiêu? Hiện để trống, nghĩa là không giới hạn.
4. Dữ liệu nào được dùng để huấn luyện hai mô hình AI? Câu này để lại đến giai đoạn AI.

Ngày 28/12/2026 giảng viên trả lời chung rằng các vấn đề đã có trong hướng dẫn của đề và dùng MySQL. Nhóm chưa nhận được xác nhận riêng cho từng quy tắc ở câu 1 đến 3, nên code đang dùng phương án do trưởng nhóm chốt. Danh sách đầy đủ, đánh số `G0-n`: [G0_QUESTIONS.md](https://github.com/Yud63/Web-Development/blob/main/docs/g0/G0_QUESTIONS.md).

## 6. Khai báo thay đổi ACC-CHG-00: nền chung

Trạng thái: đã có code, **các quy tắc đánh dấu G0 chưa được giảng viên duyệt**. Mục này ghi theo thời điểm kết thúc Giai đoạn 1.

- **Mã thay đổi / người phụ trách:** ACC-CHG-00 / Duy (Phần 1), Duyên (Phần 2), Dũng (Phần 3), Khai (Phần 4), Phát (Phần 5).
- **FR, MF, AC liên quan:** nền cho ACC-FR-01 đến ACC-FR-07; mục 3, 4, 8 của [REQUIREMENTS.md](REQUIREMENTS.md). Chưa hoàn thành ACC-AC nào.
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18.0, [Accounting cheat sheet](https://www.odoo.com/documentation/18.0/applications/finance/accounting/get_started/cheat_sheet.html), mục Chart of accounts: tài khoản có loại, số dư tính từ các dòng bút toán.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** giữ số dư bằng Nợ trừ Có. Cần xác nhận: danh sách tài khoản (G0-1), số lẻ và làm tròn (G0-2), tỷ giá (G0-3), ma trận quyền (G0-4, G0-6), số dư đầu kỳ (G0-12), quyền của Super Admin (G0-13), đơn vị ngừng hoạt động (G0-14), năm tài chính trùng năm dương lịch.
- **Phạm vi đợt này; phần chưa triển khai:**
  - Đã làm: 5 phần ở mục 2.
  - Chưa làm: kiểm thử trên SQL Server; màn hình tài khoản và kỳ; khóa và mở lại kỳ (thuộc ACC-CHG-05).
  - Ngoài phạm vi: màn hình tạo đơn vị và gán thành viên, đánh giá lại tỷ giá.
- **Route, request/response và lỗi:** tiền tố `/modules/accounting`, tên route `modules.accounting.*`.

  | Method và đường dẫn | Tên route | Kết quả |
  | --- | --- | --- |
  | GET `/overview` | `overview` | Trang tổng quan theo đơn vị và quyền |
  | POST `/current-unit` | `current-unit` | Nhận `unit_id`, đổi đơn vị rồi về trang tổng quan |
  | GET `/units` | `units.index` | Danh sách đơn vị của người đăng nhập |
  | GET `/units/{unit}` | `units.show` | Chi tiết một đơn vị |

  Chưa đăng nhập thì chuyển về trang đăng nhập; thiếu quyền trả 403; đơn vị của người khác hoặc không tồn tại đều trả 404; phân hệ bị tắt trả 404. Lỗi nghiệp vụ hiện có: `account_not_postable`, `period_closed`, `period_not_found`, `period_overlap`. Thiết kế đầy đủ: [API.md](https://github.com/Yud63/Web-Development/blob/main/docs/design/API.md).
- **Vai trò, permission, phạm vi:** 3 vai trò theo từng đơn vị (kế toán viên, kế toán trưởng, kiểm soát viên) lưu ở `acc_unit_members`, 9 permission khai báo tại `Enums/AccountingPermission.php`, ma trận tại `Enums/UnitRole.php`. Không gán trực tiếp vai trò spatie `accounting.*` cho người dùng, vì vai trò đó áp dụng cho mọi đơn vị.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** `acc_units`, `acc_unit_members`, `acc_currencies`, `acc_sequences`, `acc_accounts`, `acc_periods`, `acc_audits`, `acc_outbox`. Accounting giữ dữ liệu gốc của tài khoản và kỳ. `acc_units` là bảng tạm vì code nền chưa có bảng đơn vị. Cột, khóa và index: [ERD.md](https://github.com/Yud63/Web-Development/blob/main/docs/design/ERD.md).
- **Migration, dữ liệu cũ, phục hồi:** 4 file trong `Database/Migrations`, mỗi file thêm 2 bảng, không sửa bảng của code nền. Khóa ngoại dùng `noActionOnDelete()` vì SQL Server không nhận `RESTRICT`. Chưa có dữ liệu cũ. Sao lưu database trước khi chạy; rollback sẽ xóa bảng nên chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:**
  - `UnitAccess` kiểm tra quyền theo đơn vị; `Money` tính và làm tròn tiền; `Sequences` cấp số trong transaction.
  - `Accounts` và `Periods` kiểm tra tài khoản và kỳ được phép hạch toán; `Periods::forPosting` khóa dòng kỳ trước khi ghi sổ.
  - `Audit` ghi nhật ký; `Outbox` ghi sự kiện cùng transaction với nghiệp vụ, chống trùng bằng `event_id`.
  - Job `DispatchOutboxEvent` chạy ở queue `default`, thử tối đa 3 lần, thu hồi sự kiện kẹt quá 10 phút. **Hiện chưa có nơi nhận sự kiện**, chờ thống nhất với Invoicing (G0-7).
- **Config/env mới:** không thêm biến mới. Việc thu hồi sự kiện cần `DB_QUEUE_RETRY_AFTER` lớn hơn 600 giây; file mẫu của nhóm đặt 1500.
- **Module phụ thuộc; hợp đồng tích hợp:** hiện không phụ thuộc phân hệ khác.
- **Kiểm tra theo AC và kết quả (27/12/2026):**
  - Đủ 5 phần trên MySQL (Windows, Docker; và Linux) và PostgreSQL (Linux): `Tests/verify.php` đạt 54 ca, 266 phép kiểm tra; `Tests/concurrency.php` cấp 200/200 số khác nhau.
  - `tests/Training/verify.php` của code nền vẫn `PASS` trên MySQL.
  - SQL Server: code nền dừng ở `2026_12_14_010000_create_ai_tables` do `ON DELETE RESTRICT`. Trên bản sao đã sửa khóa ngoại, 19 ca của Phần 1 đạt (25/12/2026); các phần sau chưa chạy. Nhóm không sửa code nền.
- **Triển khai, smoke test, khôi phục:** chạy `migrate`, rồi 4 seeder theo [hướng dẫn chạy](https://github.com/Yud63/Web-Development/blob/main/docs/setup/README.md), mục 6. Smoke test như mục 4 ở trên. Khôi phục: quay về bản code trước, giữ nguyên các bảng mới.
- **AI:** ACC-CHG-00 không có AI. Hai mô hình thuộc ACC-CHG-06 và ACC-CHG-07.
- **Người review / Leader tích hợp / PR:** Duy review trong repo nhóm: [#2](https://github.com/Yud63/Web-Development/pull/2) (Phần 4), [#3](https://github.com/Yud63/Web-Development/pull/3) và [#6](https://github.com/Yud63/Web-Development/pull/6) (Phần 3), [#4](https://github.com/Yud63/Web-Development/pull/4) (Phần 2), [#5](https://github.com/Yud63/Web-Development/pull/5) (Phần 5); Phần 1 được gộp trực tiếp. PR về repo đề tài: chưa có.

## 7. Khai báo ACC-CHG-01 và thiết kế các thay đổi tiếp theo

ACC-CHG-01 đã có code. Các mục còn lại là bản nháp, chưa duyệt và **chưa có code**. Bắt đầu làm mục nào thì điền người phụ trách, chốt các câu G0 của mục đó, rồi trưởng nhóm duyệt.

| Mã | Nội dung | Luồng | Bảng | Cần chốt trước |
| --- | --- | --- | --- | --- |
| ACC-CHG-01 | Lập và duyệt bút toán thủ công | ACC-MF-01 | `acc_entries`, `acc_entry_lines`, `acc_postings`, `acc_reversals` | **Đã có code.** Trưởng nhóm đã chốt G0-2, 4, 11, 12, 15, 16, 17 |
| ACC-CHG-02 | Ghi nhận công nợ từ hóa đơn | ACC-MF-02 | `acc_account_mappings`, `acc_posting_requests`, `acc_open_items` | G0-1, 7 |
| ACC-CHG-03 | Duyệt chi trả công nợ nhà cung cấp | ACC-MF-03 | `acc_payment_requests`, `acc_payment_items`, `acc_payment_proofs` | G0-4, 6, 7 |
| ACC-CHG-04 | Đối soát sao kê ngân hàng | ACC-MF-04 | `acc_bank_accounts`, `acc_bank_statements`, `acc_bank_lines`, `acc_match_groups`, `acc_match_items` | G0-2, 3 |
| ACC-CHG-05 | Khóa kỳ và báo cáo nội bộ | ACC-MF-05 | `acc_close_checks`, `acc_snapshots`, `acc_snapshot_lines`, `acc_reports` | G0-1, 5 |
| ACC-CHG-06 | AI-01: Xếp hạng phương án đối soát | ACC-MF-06 | `acc_ai_models`, `acc_ai_requests`, `acc_ai_decisions` | G0-8 |
| ACC-CHG-07 | AI-02: Dự báo dòng tiền | ACC-MF-07 | `acc_ai_models`, `acc_ai_requests`, `acc_ai_decisions` | G0-8, 9 |

Bấm vào từng dòng dưới đây để xem khai báo đầy đủ. Các đường dẫn `docs/...` và `ml/...` nằm trong [repo làm việc của nhóm](https://github.com/Yud63/Web-Development); "ERD mục n" là các mục trong [ERD.md](https://github.com/Yud63/Web-Development/blob/main/docs/design/ERD.md). Dẫn chứng Odoo lấy từ tài liệu bản 18.0.

<details>
<summary><b>ACC-CHG-01: Lập và duyệt bút toán thủ công</b></summary>

- **Trạng thái:** đã có code, đã gộp vào `main` của repo nhóm ngày 31/12/2026.
- **Mã thay đổi / người phụ trách:** ACC-CHG-01 / Duy (Phần 1), Duyên (Phần 2), Dũng (Phần 3), Khai (Phần 4), Phát (Phần 5).
- **FR, MF, AC liên quan:** ACC-FR-01, ACC-MF-01, ACC-AC-01, ACC-RQ-CORE-01.
- **Phần mềm tham khảo và hành vi được dẫn chứng:** Odoo 18, [Accounting cheat sheet](https://www.odoo.com/documentation/18.0/applications/finance/accounting/get_started/cheat_sheet.html), mục Journal entries: mỗi giao dịch ghi Nợ và Có trên nhiều tài khoản trong một bút toán.
- **Phần giữ nguyên từ nguồn / phần cần xác nhận:** Giữ: ghi sổ kép. Nguồn Odoo không chứng minh quy trình duyệt này. Các quy tắc sau do trưởng nhóm chốt ngày 28/12/2026, chưa phải giảng viên duyệt:
  - Tổng Nợ bằng đúng tổng Có, VND không có số lẻ (G0-2).
  - Người lập không tự duyệt, kể cả Kế toán trưởng và Super Admin; hạn mức theo từng người, để trống là không giới hạn (G0-4).
  - Từ chối và hủy phải có lý do; chỉ hủy được bản nháp (G0-11).
  - Đã ghi sổ thì chỉ đảo, mỗi bút toán đảo một lần; số dư đầu kỳ nhập một lần cho mỗi đơn vị (G0-12).
  - Tài khoản 131 và 331 phải có đối tượng (G0-15); bắt buộc số và ngày chứng từ gốc (G0-16); số có dạng `BT-2026-000001`, chỉ cấp khi ghi sổ (G0-17).
- **Phạm vi đợt này; phần chưa triển khai:**
  - Đã làm: lập, sửa, gửi duyệt, hủy, duyệt, từ chối, đảo bút toán, số dư đầu kỳ, sổ tài khoản, màn hình nhật ký.
  - Chưa làm: màn hình nhập hạn mức duyệt, tải file chứng từ, ngoại tệ, bút toán định kỳ, nhập hàng loạt.
- **Route, request/response và lỗi:** route web Laravel trả trang hoặc chuyển hướng, không phải API JSON. Chi tiết request: mục ACC-MF-01 của [API.md](https://github.com/Yud63/Web-Development/blob/main/docs/design/API.md).

  | Method và đường dẫn | Việc |
  | --- | --- |
  | GET `/entries`, `/entries/create`, `/entries/{entry}`, `/entries/{entry}/edit` | Danh sách, form lập, chi tiết, form sửa |
  | POST `/entries`, PUT `/entries/{entry}` | Lưu bản nháp, lưu thay đổi |
  | POST `/entries/{entry}/submit`, `/cancel` | Gửi duyệt, hủy bản nháp |
  | POST `/entries/{entry}/approve`, `/reject` | Duyệt và ghi sổ, từ chối |
  | POST `/entries/{entry}/reverse` | Lập bút toán đảo ở trạng thái nháp |
  | GET `/ledger`, `/audits` | Sổ tài khoản, nhật ký thao tác |

  Lỗi nghiệp vụ hiện thành thông báo trên trang: `unbalanced`, `invalid_line`, `document_required`, `partner_required`, `account_not_postable`, `period_closed`, `period_not_found`, `self_approval`, `exceeds_limit`, `reason_required`, `invalid_transition`, `version_conflict`, `idempotency_mismatch`, `opening_exists`, `not_reversible`, `already_reversed`. Thiếu quyền trả 403; bút toán không tồn tại hoặc của đơn vị khác trả 404.
- **Vai trò, permission, phạm vi:** kiểm tra theo từng đơn vị. Kế toán viên và Kế toán trưởng được lập, gửi, hủy, đảo; chỉ người lập được sửa, gửi, hủy bút toán của mình. Chỉ Kế toán trưởng được duyệt và từ chối. Kế toán trưởng và Kiểm soát viên xem được nhật ký. Quy tắc không tự duyệt kiểm tra trong `PostingService`, vì code nền cho Super Admin qua mọi kiểm tra quyền.
- **Bảng, khóa, trạng thái, dữ liệu gốc:** `acc_entries`, `acc_entry_lines`, `acc_postings`, `acc_reversals` và cột `approval_limit` ở `acc_unit_members`; [ERD.md](https://github.com/Yud63/Web-Development/blob/main/docs/design/ERD.md) mục 2. `unique(entry_id)` ở `acc_postings` bảo đảm mỗi bút toán chỉ ghi sổ một lần. Accounting giữ dữ liệu gốc của bút toán và sổ.
- **Migration, dữ liệu cũ, phục hồi:** `2026_12_29_010000_create_acc_entries_tables` thêm 4 bảng và 1 cột cho phép trống, không sửa bảng của code nền. Sao lưu database trước khi chạy; rollback sẽ xóa bảng nên chỉ dùng trên máy cá nhân.
- **Service, event/job, queue, timeout, retry, idempotency:**
  - `EntryService` lập, sửa, gửi, hủy; chống tạo trùng bằng `idempotency_key`, chống ghi đè bằng `version`.
  - `PostingService` là nơi duy nhất ghi sổ. Duyệt chạy trong một transaction, khóa kỳ trước rồi khóa bút toán, thử tối đa 3 lần nếu bị khóa chéo, không qua queue. Lỗi ở bước nào thì bút toán vẫn giữ "Chờ duyệt".
  - `ReversalService` lập bản đảo ở trạng thái nháp; quan hệ đảo chỉ ghi khi bản đảo được ghi sổ.
  - `LedgerService` tính sổ từ các dòng của bút toán đã ghi sổ, không lưu số dư riêng.
- **Config/env mới:** Không.
- **Module phụ thuộc; hợp đồng tích hợp:** Không phụ thuộc phân hệ khác. ACC-MF-02, 03, 04 sẽ dùng lại `EntryService` và `PostingService`.
- **Kiểm tra theo AC và kết quả (31/12/2026, MySQL):** `Tests/verify.php` đạt 88/88 ca, 374 phép kiểm tra.

  | Tiêu chí | Ca kiểm thử | Kết quả |
  | --- | --- | --- |
  | ACC-AC-01: bút toán cân ghi sổ đúng một lần | `postings` 01, 02; `entry_tables` 01 | Đạt |
  | ACC-AC-01: bút toán lệch không đổi số dư | `entries` 02; `postings` 05; `ledger` 01 | Đạt |
  | ACC-RQ-CORE-01: nhiều người duyệt cùng lúc chỉ ghi một lần | `posting_concurrency.php`, 8 tiến trình | Đạt, 1 lần ghi sổ |
  | ACC-RQ-CORE-01: lệch 0,01 bị chặn | `entries` 03 | Đạt |
  | ACC-RQ-CORE-01: kỳ khóa lúc duyệt thì giữ chờ, không mất số | `postings` 04 | Đạt |
  | Đảo bút toán đưa số dư về như cũ | `ledger` 03 | Đạt |

  Đã thử trên trình duyệt cả luồng lập, từ chối, sửa, gửi lại, duyệt, đảo và xem sổ. Chưa chạy Giai đoạn 2 trên PostgreSQL và SQL Server.
- **Triển khai, smoke test, khôi phục:** chạy `migrate` theo [hướng dẫn chạy](https://github.com/Yud63/Web-Development/blob/main/docs/setup/README.md), mục 6. Smoke test như mục 4 ở trên. Khôi phục: quay về bản code trước, giữ nguyên các bảng mới.
- **AI:** Không.
- **Người review / Leader tích hợp / PR:** Duy review và tích hợp trong repo nhóm: [#9](https://github.com/Yud63/Web-Development/pull/9) (Phần 1), [#10](https://github.com/Yud63/Web-Development/pull/10) (Phần 2), [#11](https://github.com/Yud63/Web-Development/pull/11) (Phần 3), [#13](https://github.com/Yud63/Web-Development/pull/13) (Phần 4), [#12](https://github.com/Yud63/Web-Development/pull/12) (Phần 5). PR về repo đề tài: chưa có.

</details>

<details>
<summary><b>ACC-CHG-02: Ghi nhận công nợ từ hóa đơn</b></summary>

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

</details>

<details>
<summary><b>ACC-CHG-03: Duyệt chi trả công nợ nhà cung cấp</b></summary>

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

</details>

<details>
<summary><b>ACC-CHG-04: Đối soát sao kê ngân hàng</b></summary>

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

</details>

<details>
<summary><b>ACC-CHG-05: Khóa kỳ và báo cáo nội bộ</b></summary>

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

</details>

<details>
<summary><b>ACC-CHG-06: AI-01: Xếp hạng phương án đối soát</b></summary>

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

</details>

<details>
<summary><b>ACC-CHG-07: AI-02: Dự báo dòng tiền</b></summary>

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

</details>
