# Triển khai MKT-AGENT lên server

Hướng dẫn cho server Linux (Ubuntu) với Nginx, PHP 8.2 trở lên và MySQL / MariaDB. Bản Docker xem phần "Chạy nhanh bằng Docker" trong README.

## 1. Cài code

```bash
cd /var/www && git clone <repo> mkt-agent && cd mkt-agent
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
```

Cần các extension PHP: `pdo_mysql`, `mbstring`, `gd`, `zip`, `curl`, `intl`. Cần cài thêm `ffmpeg` để ghép các cảnh thành 1 video và đọc độ dài clip.

## 2. Cấu hình `.env` (bắt buộc)

| Biến | Giá trị trên server |
|---|---|
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` (để `true` sẽ lộ thông tin khi có lỗi) |
| `APP_URL` | `https://ten-mien-cua-ban` (dùng trong link quên mật khẩu, link theo dõi) |
| `DB_*` | database và user riêng, **không dùng root** |
| `QUEUE_CONNECTION` | `database` |
| `MAIL_*` | SMTP thật (xem ví dụ trong `.env.example`) để gửi email quên mật khẩu và thông báo |
| `GEMINI_API_KEY` | key Google AI Studio (gói trả phí nếu làm phim) |
| `VIDEO_PROVIDER` | `gemini` để làm phim thật, `mock` để chạy thử |
| `GEMINI_VIDEO_MAX_USD`, `AI_MONTHLY_BUDGET_USD` | giới hạn chi phí mỗi video và mỗi tháng |
| `BACKUP_*` | đường dẫn `mysqldump`, số bản giữ lại, giờ sao lưu |

Không commit file `.env` lên git.

## 3. Database và tối ưu

```bash
php artisan migrate --force
php artisan db:seed --force        # chỉ lần đầu: tạo tổ chức, tài khoản admin, Agent
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache
```

Đăng nhập lần đầu bằng tài khoản admin vừa tạo, **đổi mật khẩu ngay** (menu tài khoản → Đổi mật khẩu).

## 4. Queue worker và bộ lập lịch (Supervisor)

Viết kịch bản, làm phim, đăng fanpage đều chạy nền, nên worker phải luôn chạy:

```bash
sudo apt install supervisor
sudo cp deploy/supervisor/mkt-agent.conf /etc/supervisor/conf.d/
sudo nano /etc/supervisor/conf.d/mkt-agent.conf   # sửa đường dẫn và user cho đúng
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status                          # 2 tiến trình RUNNING
```

Nếu không dùng `schedule:work` trong Supervisor, có thể dùng cron thay thế:
`* * * * * cd /var/www/mkt-agent && php artisan schedule:run >> /dev/null 2>&1`

Bộ lập lịch lo các việc: đăng video / bài đã hẹn giờ (mỗi phút), lấy số liệu bài đăng (mỗi giờ), nhắc việc quá hạn và sao lưu database (mỗi ngày).

## 5. Sao lưu

- Tự động mỗi ngày lúc `BACKUP_DAILY_AT` (mặc định 02:00 giờ VN), giữ `BACKUP_KEEP` bản (mặc định 14) trong `storage/app/backups`.
- Chạy tay: `php artisan db:backup`.
- **Nên chép thư mục backup ra nơi khác** (ổ khác, Google Drive, S3…) vì backup nằm cùng server.
- Sao lưu thêm `storage/app/public` (video, ảnh đã tải lên) và file `.env`.

Khôi phục MySQL:

```bash
gunzip -c storage/app/backups/db-20270101-020000.sql.gz | mysql -u <user> -p <database>
```

## 6. Mỗi lần cập nhật code

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart     # worker nạp code mới (quan trọng: worker cũ giữ code cũ trong bộ nhớ)
```

## 7. Kiểm tra sau khi triển khai

- `https://ten-mien/up` trả về 200.
- Đăng nhập, tạo 1 video với `VIDEO_PROVIDER=mock`: kịch bản được viết, phim giả lập xong, duyệt rồi đăng lên fanpage giả lập.
- Thử "Quên mật khẩu" để chắc email gửi được.
- `php artisan db:backup` tạo được file trong `storage/app/backups`.
- `composer audit` không còn cảnh báo bảo mật (gói chỉ dùng khi phát triển như `laravel/pint` không cài trên server khi dùng `--no-dev`).
