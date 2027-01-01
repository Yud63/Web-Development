# Trạng thái và chuyển trạng thái

Bản nháp 1, chưa duyệt. Chuyển trạng thái chỉ thực hiện trong service, không nhận trạng thái từ request. Bước nào không có trong bảng là không hợp lệ và trả 409. Mọi bước đều ghi `acc_audits`.

## Bút toán `acc_entries`

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> submitted
    submitted --> posted
    submitted --> rejected
    rejected --> draft
    draft --> cancelled
    posted --> [*]
    cancelled --> [*]
```

| Từ | Sang | Ai | Điều kiện |
| --- | --- | --- | --- |
| draft | submitted | Kế toán viên | Nợ = Có; ít nhất 2 dòng; tài khoản được hạch toán; kỳ đang nhận bút toán |
| submitted | posted | Kế toán trưởng, khác người lập `[G0-4]` | Kiểm tra lại toàn bộ và version trong transaction, cấp số |
| submitted | rejected | Kế toán trưởng | Bắt buộc lý do `[G0-11]` |
| rejected | draft | Người lập | Tăng version |
| draft | cancelled | Người lập | Bắt buộc lý do |

Kỳ bị khóa đúng lúc duyệt: giữ nguyên `submitted`, báo lỗi `period_closed`. Đã `posted` thì không đổi nữa; sai thì lập bút toán đảo.

## Kỳ kế toán `acc_periods`

```mermaid
stateDiagram-v2
    [*] --> open
    open --> reconciling
    reconciling --> open
    reconciling --> closed
    closed --> open : mo lai
```

| Từ | Sang | Ai | Điều kiện |
| --- | --- | --- | --- |
| open | reconciling | Kế toán trưởng | Vẫn ghi sổ được để xử lý chênh lệch |
| reconciling | open | Kế toán trưởng | Hủy việc khóa |
| reconciling | closed | Kế toán trưởng | Đã chốt đối soát bắt buộc của kỳ; không còn lỗi bắt buộc; ngoại lệ đã có người duyệt; tạo snapshot trong cùng transaction |
| closed | open | Kế toán trưởng | Bắt buộc lý do; lần khóa sau tạo phiên bản báo cáo mới `[G0-5]` |

## Yêu cầu hạch toán `acc_posting_requests`

| Trạng thái | Ý nghĩa | Bước tiếp |
| --- | --- | --- |
| received | Đã nhận từ Invoicing | drafted, held, superseded |
| held | Thiếu tài khoản, kỳ khóa hoặc dữ liệu sai; có `error_code` | drafted sau khi bổ sung |
| drafted | Kế toán viên đã lập bút toán. Bị từ chối thì sửa và gửi lại như bút toán thường | posted; received nếu bút toán bị hủy |
| posted | Đã ghi sổ, đã báo mã về Invoicing | kết thúc |
| needs_adjustment | Phiên bản mới của hóa đơn đã có bút toán | drafted sau khi đảo (hoặc hủy, nếu chưa ghi sổ) bút toán cũ |
| superseded | Đã có phiên bản mới hơn thay thế | kết thúc |
| reversed | Bút toán đã bị đảo | kết thúc |

Gửi lại cùng nguồn và phiên bản: nội dung giống thì trả kết quả đã có, nội dung khác thì trả 409.

## Công nợ `acc_open_items`

`open` → `partial` → `settled`; `open` → `reversed` khi bút toán gốc bị đảo và chưa trả đồng nào. Trạng thái suy ra từ số tiền, không sửa tay.

## Đề nghị chi `acc_payment_requests`

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> submitted
    draft --> cancelled
    submitted --> awaiting_payment
    submitted --> rejected
    rejected --> draft
    awaiting_payment --> paid
    awaiting_payment --> cancelled
    paid --> allocated
    allocated --> [*]
    cancelled --> [*]
```

| Từ | Sang | Ai | Điều kiện |
| --- | --- | --- | --- |
| draft | submitted | Kế toán viên | Không vượt số còn nợ; đủ thông tin người nhận |
| submitted | awaiting_payment | Người duyệt chi, khác người lập `[G0-4, G0-6]` | Trong hạn mức; giữ chỗ số tiền trên công nợ |
| submitted | rejected | Người duyệt chi | Bắt buộc lý do |
| awaiting_payment | paid | Kế toán viên | Có bằng chứng chi, đúng số tiền; ghi sổ và gửi sang Invoicing trong cùng transaction |
| awaiting_payment | cancelled | Người duyệt chi | Chưa chi; bắt buộc lý do; trả lại phần giữ chỗ |
| paid | allocated | Hệ thống | Invoicing xác nhận đã phân bổ; giảm công nợ |

Số tiền vượt dư nợ bị chặn ở đây. Đề yêu cầu xử lý phần vượt bằng khoản trả trước riêng; đợt này chưa làm.

Bút toán chi được ghi sổ ngay khi xác nhận bằng chứng, không duyệt lần hai, vì khoản chi đã qua người duyệt chi. Trưởng nhóm chốt ngày 01/01/2027.

## Đối soát

- **Dòng sao kê:** `unmatched` → `partial` → `matched`; `unmatched` hoặc `partial` → `needs_review` khi có nhiều khả năng hoặc cần giải thích.
- **Nhóm ghép:** `proposed` → `confirmed` hoặc `rejected`; `confirmed` → `undone` khi sao kê chưa chốt.
- **Sao kê:** `imported` → `reconciling` → `finalized`. Chốt được khi mọi dòng chưa ghép đều đã phân loại.

## Yêu cầu AI `acc_ai_requests` (SYS-01)

```mermaid
stateDiagram-v2
    [*] --> requested
    requested --> queued
    queued --> running
    running --> proposed
    running --> abstained
    running --> failed
    proposed --> accepted
    proposed --> rejected
    proposed --> expired
    queued --> expired
    running --> expired
```

`expired` khi dữ liệu nguồn đổi phiên bản hoặc người yêu cầu mất quyền. `accepted` với ACC-MF-06 tạo nhóm ghép `proposed`, kế toán vẫn phải xác nhận; với ACC-MF-07 chỉ lưu thành kịch bản được duyệt `[G0-9]`.
