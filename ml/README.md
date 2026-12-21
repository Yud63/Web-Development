# Pipeline AI của phân hệ Kế toán

Hai task huấn luyện và đánh giá riêng, theo AI_REQUIREMENTS_STANDARD.md. Chạy hoàn toàn nội bộ; không gọi API bên thứ ba ở bất kỳ bước nào.

| Task | Thư mục | Nhóm metric | Ngưỡng tối thiểu (mục 5 chuẩn AI) |
| --- | --- | --- | --- |
| ACC-AI-01 Xếp hạng phương án đối soát ngân hàng | `acc_ai_01_recon/` | Ranking | NDCG@5 ≥ 0,65; Recall@5 ≥ 0,80; hơn baseline mạnh nhất ≥ 5 điểm % |
| ACC-AI-02 Dự báo dòng tiền theo đơn vị và kịch bản | `acc_ai_02_cashflow/` | Forecast | WAPE/MASE giảm ≥ 10% so với seasonal-naive; coverage khoảng 80% trong 70–90% |

## Mỗi task phải có (gate G1–G2)

- `experiment_protocol.md`: khóa trước khi train (EXP-01).
- `AI_MODEL_CARD.md`.
- `data/MANIFEST.md`: nguồn, giấy phép, schema, checksum, split IDs (DATA-01..03). Dữ liệu thật không commit.
- `src/`: chuẩn bị dữ liệu, train, evaluate, serve, chạy lại được bằng lệnh.
- `reports/`: metric, CI 95%, slice, hai baseline, hai ablation, ít nhất 20 lỗi phân tích.

Chưa có dữ liệu đủ quy mô thì ghi "chưa đủ điều kiện huấn luyện" và dừng ở G0, không dựng dữ liệu ngẫu nhiên để nghiệm thu.
