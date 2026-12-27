# Chạy code nền ERP.Core trên Windows

Mục tiêu: mỗi thành viên mở được `http://localhost:8080` và dùng thử trang mẫu Kế toán.

`env.example` trong thư mục này do nhóm soạn theo `config/` và `docker-compose.yml` của đề tài, vì bản code được phát không kèm file mẫu. Các mật khẩu trong đó chỉ dùng cho máy cá nhân.

**Đã thử ngày 22/12/2026:** cấu hình này chạy được với MySQL 8.0 và PHP 8.3 trên Linux: migrate, seed, đăng nhập và bộ kiểm tra mẫu đều qua. **Ngày 25/12/2026:** build Docker trên Windows đã chạy được trên máy Duy, khoảng 200 giây, không lỗi. Bạn nào gặp lỗi khác hãy ghi lại ở cuối file.

## 1. Cài đặt

- Docker Desktop (bật WSL 2), Git.
- Tắt MySQL của XAMPP/Laragon nếu đang chạy, vì Docker dùng cổng 3306.

## 2. Chuẩn bị

Giải nén code đề tài vào một thư mục **riêng**, không nằm trong repo nhóm, ví dụ `D:\ERP`. Nên chọn đường dẫn ngắn, không dấu. Chép `env.example` vào đó và đổi tên thành `.env`.

## 3. Chạy lần đầu (PowerShell, tại thư mục code đề tài)

```powershell
# Build image, lần đầu có thể khá lâu
docker compose --profile mysql build app

# Bật web và MySQL, rồi tạo khóa ứng dụng
docker compose --profile mysql up -d --no-build app
docker compose --profile mysql exec -T app php artisan key:generate

# BẮT BUỘC tạo lại container để nhận khóa mới, nếu không sẽ báo "No application encryption key"
docker compose --profile mysql up -d --no-build --force-recreate app

# Tạo bảng, dữ liệu ban đầu và bật các worker
docker compose --profile mysql exec -T app php artisan migrate --seed
docker compose --profile mysql up -d --no-build

# Tạo tài khoản sinh viên trên máy mình
docker compose --profile mysql exec -T app php artisan examples:seed-students --per-module=4
```

Xem mật khẩu của bốn tài khoản Kế toán:

```powershell
Import-Csv storage\app\private\training-students\student_accounts.csv -Encoding UTF8 |
  Where-Object module -eq 'Accounting' | Select-Object email, password
```

Mỗi máy sinh mật khẩu riêng. Không gửi file này lên Git.

## 4. Kiểm tra đã đạt

- [ ] Mở `http://localhost:8080`, đăng nhập `sv.accounting.01@erp.test`.
- [ ] Mở `/modules/accounting/examples`, thấy 3 bản nháp mẫu.
- [ ] Sửa một bản nháp cho lệch Nợ/Có, bấm kiểm tra, kết quả là "cần xem lại".
- [ ] Chạy `docker compose --profile mysql exec -T app php tests/Training/verify.php`, dòng cuối có `PASS`.

## 5. Dùng hằng ngày

```powershell
docker compose --profile mysql up -d --no-build      # bật
docker compose --profile mysql stop                  # tắt, giữ dữ liệu
docker compose --profile mysql logs --tail 50 app    # xem lỗi
```

Không chạy `docker compose down -v`: lệnh này xóa toàn bộ database.

## 6. Đưa code của nhóm vào chạy thử

Chép thư mục `Modules\Accounting` của repo nhóm đè vào `D:\ERP\Modules\Accounting`, rồi chạy:

```powershell
docker compose --profile mysql exec -T app php artisan optimize:clear
docker compose --profile mysql exec -T app php artisan migrate
docker compose --profile mysql exec -T app php artisan queue:restart
```

Nạp quyền và dữ liệu mẫu. Cần đủ 4 tài khoản tạo ở mục 3; ai trước đây chạy `--per-module=2` thì chạy lại lệnh đó với `4`. Bốn lệnh dưới, chạy đúng thứ tự, chạy lại nhiều lần không sinh thêm dữ liệu:

```powershell
docker compose --profile mysql exec -T app php artisan db:seed --class='Modules\Accounting\Database\Seeders\AccountingPermissionSeeder'
docker compose --profile mysql exec -T app php artisan db:seed --class='Modules\Accounting\Database\Seeders\AccountingDemoSeeder'
docker compose --profile mysql exec -T app php artisan db:seed --class='Modules\Accounting\Database\Seeders\AccountingCurrencySeeder'
docker compose --profile mysql exec -T app php artisan db:seed --class='Modules\Accounting\Database\Seeders\AccountingChartSeeder'
```

| Tài khoản | Đơn vị | Vai trò |
| --- | --- | --- |
| `sv.accounting.01@erp.test` | DEMO-A | Kế toán viên |
| `sv.accounting.02@erp.test` | DEMO-A | Kế toán trưởng |
| `sv.accounting.03@erp.test` | DEMO-A | Kiểm soát viên |
| `sv.accounting.04@erp.test` | DEMO-B | Kế toán viên |

Chạy kiểm thử, từng lệnh một. Không bấm trên web trong lúc chạy:

```powershell
docker compose --profile mysql exec -T app php Modules/Accounting/Tests/verify.php
docker compose --profile mysql exec -T app php tests/Training/verify.php
docker compose --profile mysql exec -T app php Modules/Accounting/Tests/concurrency.php
```

`AccountingChartSeeder` nạp 22 tài khoản và 24 kỳ (năm 2026, 2027) cho mỗi đơn vị mẫu.

Cả ba lệnh kiểm thử phải kết thúc bằng dòng `PASS`. Sau đó đăng nhập tài khoản 01, mở `/modules/accounting/overview`: chỉ thấy DEMO-A.

## 7. Lỗi thường gặp

| Hiện tượng | Cách xử lý |
| --- | --- |
| Cổng 3306 đã bị dùng | Tắt MySQL/XAMPP trên máy rồi chạy lại |
| Cổng 8080 đã bị dùng | Đổi `APP_PORT` và `APP_URL` trong `.env`, chạy lại lệnh `up` có `--force-recreate` |
| `No application encryption key` | Chạy lại lệnh `--force-recreate` ở bước 3 |
| Bản nháp cứ "chờ" mãi | Worker chưa chạy: `docker compose --profile mysql up -d --no-build examples-worker` |

## Ghi chú của nhóm

