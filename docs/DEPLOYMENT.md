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
- Sao lưu thêm `storage/app/public`, `storage/app/private/media` (file còn trên server) và file `.env`; file trên R2 do Cloudflare lưu.

Khôi phục MySQL:

```bash
gunzip -c storage/app/backups/db-20270101-020000.sql.gz | mysql -u <user> -p <database>
```

## 6. Đưa dữ liệu từ local lên production

Có 2 cách, chọn theo mục đích:

**a) Chuyển toàn bộ (lần đầu lên production, ghi đè hết):**

```bash
# Trên máy local
php artisan data:export-full                 # tạo storage/app/exports/mkt-agent-full-<ngày>.zip
php artisan data:export-full --without-files # chỉ DB, không kèm video/ảnh

# Chép file zip lên server (scp/sftp), rồi trên server:
php artisan data:import-full /duong-dan/mkt-agent-full-<ngày>.zip
```

- Gói gồm database (trừ hàng đợi job, cache, phiên đăng nhập) cùng file đã tải lên còn nằm trên server: `storage/app/public` (video cũ) và `storage/app/private/media` (Thư viện file). File đã nằm trên R2 không đóng gói, dữ liệu giữ nguyên đường dẫn R2 (dùng cùng bucket và cùng `APP_KEY` ở production).
- Lệnh nhập hiện thông tin gói, hỏi xác nhận, **tự chạy `db:backup` trước** (backup lỗi thì dừng), xóa các bảng cũ rồi nạp lại, sau đó chạy `migrate --force`, `cache:clear`, `queue:restart`.
- Cần `mysql` và `mysqldump` trên máy. Windows XAMPP: đặt `BACKUP_MYSQLDUMP` và `BACKUP_MYSQL` trỏ tới `C:/xampp/mysql/bin/...exe`.
- API key, token fanpage được mã hóa bằng `APP_KEY`. **Dùng cùng `APP_KEY` với local** thì key vẫn đọc được; khác `APP_KEY` thì app tự xóa các key không giải mã được và báo cần nhập lại.
- Gói chứa dữ liệu thật (người dùng, mật khẩu đã băm, key đã mã hóa): **xóa file zip ở cả hai máy sau khi nhập xong**, không gửi qua kênh công khai.

**b) Chỉ chuyển cấu hình (production đang chạy, không mất dữ liệu):**

Admin vào menu **Chuyển dữ liệu** (`/admin/data-transfer`):
- Ở local: chọn phần cần xuất (thương hiệu & sản phẩm, kho kiến thức, chiến dịch & KPI, fanpage, cấu hình agent, mẫu video) rồi tải file JSON.
- Ở production: tải file lên, **xem trước** từng mục sẽ tạo mới / cập nhật / bỏ qua, chọn phần muốn nhập rồi xác nhận.
- Chỉ thêm và cập nhật (khớp theo tên, mã agent, page ID fanpage), không bao giờ xóa. File JSON không chứa API key, token hay người dùng: fanpage mới ở chế độ đăng thật được tạo ở trạng thái tắt, chờ admin nhập token.

## 7. Lưu video trên Cloudflare R2 (server ít dung lượng)

Mỗi video 2 phút 720p chiếm khoảng 40–45 MB (từng cảnh + file đã ghép). Để server web không tốn dung lượng, lưu video trên Cloudflare R2 (10 GB đầu miễn phí, sau đó khoảng $0,015/GB/tháng, không tính phí tải về):

1. Cloudflare → R2 → tạo bucket (vd. `mkt-videos`) → **Settings → Public access**: bật r2.dev hoặc gắn domain riêng (vd. `video.ten-mien.vn`).
2. R2 → **Manage API tokens** → tạo token quyền *Object Read & Write* cho bucket đó → lấy Access Key ID, Secret, endpoint `https://<account_id>.r2.cloudflarestorage.com`.
3. Trong `.env` trên server:

```env
VIDEO_STORAGE_DISK=r2
R2_ACCESS_KEY_ID=...
R2_SECRET_ACCESS_KEY=...
R2_BUCKET=mkt-videos
R2_ENDPOINT=https://<account_id>.r2.cloudflarestorage.com
R2_PUBLIC_URL=https://pub-xxxx.r2.dev
```

4. `php artisan config:cache && php artisan queue:restart`, rồi vào **Cấu hình làm phim → Kiểm tra kết nối kho lưu trữ**.
5. Chuyển video cũ: `php artisan video:move-to-cloud --dry-run` (xem trước) → `php artisan video:move-to-cloud` → mở vài video kiểm tra → `php artisan video:move-to-cloud --delete-local` (chỉ xóa file đã có bản sao cùng dung lượng trên R2).

Tự xóa video cũ: mặc định chỉ giữ file video **30 ngày gần nhất** (`VIDEO_RETENTION_DAYS`, tối đa 30, `0` = tắt), bộ lập lịch chạy `php artisan video:prune` lúc 03:30 mỗi ngày. Kịch bản, caption, số liệu vẫn giữ; không xóa video đang làm phim, chờ duyệt, đã hẹn giờ, đang đăng hoặc chờ đăng tay. Xem trước: `php artisan video:prune --dry-run`. Admin cũng có nút **Xem trước / Xóa ngay** trong Cấu hình làm phim. Trên trang mỗi video có nút **⬇️ Tải video về máy** (R2: link ký tạm 10 phút, tải thẳng từ R2) để giữ bản gốc trước khi file bị xóa.

Thư viện file (ảnh, clip tự quay, tài liệu) cũng lưu được trên R2: đặt `MEDIA_DISK=r2_media` (file **riêng tư**, chỉ mở qua app bằng link ký tạm 10 phút; mặc định dùng chung bucket video với tên file ngẫu nhiên, muốn tách hẳn thì tạo bucket riêng **không** bật Public access, thêm quyền cho token và đặt `R2_MEDIA_BUCKET`). Chuyển file cũ: `php artisan media:move-to-cloud --dry-run` → `php artisan media:move-to-cloud` → mở thử → `php artisan media:move-to-cloud --delete-local`. Trang Cấu hình làm phim hiện dung lượng R2 đang dùng so với 10 GB miễn phí (`CLOUD_FREE_GB`), cảnh báo khi quá 80%.

Ghi chú: ffmpeg vẫn cần trên server để ghép cảnh (làm trong `storage/app/tmp`, xong tự xóa). Khi đăng fanpage, Facebook tự tải video qua link R2. Video mới nằm trong thư mục có mã khó đoán (`studio/<id>-<mã>/...`) nên không dò được link video chưa duyệt; mã sinh từ `APP_KEY`, giữ nguyên `APP_KEY` khi chuyển server.

## 8. Mỗi lần cập nhật code

```bash
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart     # worker nạp code mới (quan trọng: worker cũ giữ code cũ trong bộ nhớ)
```

## 9. Kiểm tra sau khi triển khai

- `https://ten-mien/up` trả về 200.
- Đăng nhập, tạo 1 video với `VIDEO_PROVIDER=mock`: kịch bản được viết, phim giả lập xong, duyệt rồi đăng lên fanpage giả lập.
- Thử "Quên mật khẩu" để chắc email gửi được.
- `php artisan db:backup` tạo được file trong `storage/app/backups`.
- `composer audit` không còn cảnh báo bảo mật (gói chỉ dùng khi phát triển như `laravel/pint` không cài trên server khi dùng `--no-dev`).
