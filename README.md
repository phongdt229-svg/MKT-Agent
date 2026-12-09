# Marketing AI Platform

Bản MVP của nền tảng Marketing AI, xây theo [docs/MARKETING_AI_PROJECT_PLAN.md](docs/MARKETING_AI_PROJECT_PLAN.md):
**AI Manager** lập kế hoạch và chia việc, **con người phê duyệt** trước khi bất kỳ nhiệm vụ nào được tạo.

Stack: Laravel 12 (PHP 8.2), MySQL, Blade (không cần build frontend), Sanctum (API token), Laravel Queue.

## Phạm vi đã triển khai

| Giai đoạn | Nội dung |
|---|---|
| 1. Nền tảng | Đăng nhập, 6 vai trò RBAC ([config/rbac.php](config/rbac.php)), cô lập dữ liệu theo tổ chức, Audit Log, request ID |
| 2. Campaign | CRUD chiến dịch, lọc/tìm kiếm, lưu trữ (không xóa cứng) |
| 3. Task Management | TSK-01→10: tạo/sửa, phân công cho người hoặc Agent, ưu tiên, máy trạng thái, deadline, ước lượng, kết quả bàn giao, lịch sử thay đổi, bình luận, lọc, danh sách và Kanban |
| 4. Provider & Agent | Provider adapter (Anthropic qua SDK chính thức, OpenAI-compatible, Mock), API key mã hóa, kiểm tra kết nối, Agent Registry có phiên bản cấu hình, 9 Agent khởi điểm |
| 5. AI Manager & Approval | Nhập mục tiêu → AI Run chạy nền → kế hoạch có cấu trúc (PLAN §6.4) → chờ duyệt → Phê duyệt / Từ chối / Yêu cầu chỉnh sửa / Nhận xét; sửa tay tạo phiên bản mới; chỉ đề xuất được duyệt mới tạo nhiệm vụ (một lần duy nhất) |

Ngoài phạm vi (theo PLAN §1.2): tự đăng bài, tự chạy quảng cáo, tự gửi email hàng loạt, Agent tự thực thi nhiệm vụ.

## Cài đặt

```bash
composer install
cp .env.example .env
php artisan key:generate
# Tạo database MySQL "mkt_agent" (hoặc đặt DB_CONNECTION=sqlite để thử nhanh)
php artisan migrate --seed
```

Chạy ứng dụng (2 terminal):

```bash
php artisan serve          # http://127.0.0.1:8000
php artisan queue:work     # bắt buộc: AI Manager chạy nền qua queue
```

### Tài khoản mẫu (mật khẩu: `password`)

| Email | Vai trò |
|---|---|
| admin@example.com | Quản trị hệ thống |
| manager@example.com | Marketing Manager (duyệt được) |
| team_leader@example.com | Team Leader |
| marketer@example.com | Nhân viên Marketing |
| reviewer@example.com | Người phê duyệt |
| auditor@example.com | Kiểm toán |

Luồng demo: đăng nhập `marketer` → **AI Manager** → gửi mục tiêu → đăng nhập `reviewer` → **Phê duyệt** → nhiệm vụ xuất hiện trong **Nhiệm vụ / Kanban**.
Người tạo đề xuất không thể tự phê duyệt đề xuất của mình.

### Dùng Claude thật

Mặc định mọi Agent dùng **Mock Provider** (không gọi mạng) để chạy được ngay. Để dùng Claude:

1. Đăng nhập `admin` → **AI Provider** → sửa "Anthropic Claude", nhập API key, bật → **Kiểm tra**.
   (Hoặc đặt `ANTHROPIC_API_KEY` trong `.env` trước khi seed.)
2. **Agent Registry** → mở `AI Manager` → chọn Provider "Anthropic Claude".

Model mặc định `claude-opus-5-5`. Adapter ([app/Services/Ai/Adapters/AnthropicAdapter.php](app/Services/Ai/Adapters/AnthropicAdapter.php)) dùng SDK `anthropic-ai/sdk`, bật **server-side fallback** (`fallbacks: "default"`) để khi model từ chối yêu cầu, API tự chuyển sang model dự phòng; vẫn xử lý `stop_reason: refusal` nếu cả chuỗi đều từ chối.

## API

Base path `/api/v1`, xác thực bằng Bearer token: `POST /api/v1/auth/login` → `data.token`.
Response theo [docs/API_SPECIFICATION.md](docs/API_SPECIFICATION.md): `{data, meta.request_id}` / `{error: {code, message, details}, meta}`.

| Method | Endpoint |
|---|---|
| GET/POST | `/campaigns`, GET/PATCH/DELETE `/campaigns/{id}` |
| GET/POST | `/campaigns/{id}/tasks`, `/tasks` |
| GET/PATCH | `/tasks/{id}`; POST `/tasks/{id}/assign`, `/transition`, `/comments` |
| GET/POST | `/providers`; PATCH `/providers/{id}`; POST `/providers/{id}/test` |
| GET/POST | `/agents`; GET/PATCH `/agents/{id}` |
| POST | `/ai/plans` → **202** + `run_id` (hỗ trợ header `Idempotency-Key`) |
| GET/PUT | `/ai/plans/{id}` (PUT = sửa đề xuất → phiên bản mới) |
| GET | `/ai/runs/{uuid}`; POST `/ai/runs/{uuid}/cancel` |
| GET | `/approvals`; POST `/approvals/{id}/decision` (`approve` / `reject` / `request_changes` / `comment`) |
| GET | `/reports/usage?days=30` |

## Kiểm soát an toàn

- API key mã hóa (`encrypted` cast), chỉ hiển thị 4 ký tự cuối, không có trong response/log/audit.
- Kiểm tra quyền ở backend cho mọi thao tác (Gate + Policy); dữ liệu cô lập theo tổ chức.
- Đầu ra AI được kiểm tra và chuẩn hóa ([PlanNormalizer](app/Services/Ai/PlanNormalizer.php)); Agent không hợp lệ bị loại bỏ.
- Nhập liệu của người dùng được đánh dấu là dữ liệu, không phải chỉ thị hệ thống, trong prompt.
- Giới hạn chi phí: số AI Run/người/ngày, ngân sách USD/tháng của tổ chức, rate limit endpoint AI.
- Không giao nhiệm vụ cho Agent đang tắt hoặc Provider không hoạt động.

## Kiểm thử

```bash
php artisan test
```

36 feature test bao phủ máy trạng thái nhiệm vụ, phân quyền, cô lập tổ chức, luồng AI Manager → phê duyệt → tạo nhiệm vụ, chỉnh sửa/phiên bản, idempotency, lỗi Provider và bảo vệ API key.

## Phòng sản xuất video (fanpage)

Menu **🎬 Sản xuất video**. Mỗi video đi qua 4 khâu, mỗi khâu do một Agent phụ trách:

1. **Biên kịch AI** (`script_writer`) viết kịch bản ngang 16:9 (mặc định 2 phút) theo cảnh: hình ảnh, lời thoại, chữ trên màn hình, prompt cho AI làm phim, kèm caption + hashtag.
2. **Đạo diễn phim AI** (`video_producer`) dựng phim. Hiện dùng dịch vụ **Mock** (bản xem trước storyboard, không phải file video thật). Thêm Veo/Runway/Kling: viết class `implements App\Services\Studio\Video\VideoGenerator`, khai báo trong `config/studio.php` và đặt `VIDEO_PROVIDER`.
3. **Phê duyệt**: Manager/Reviewer duyệt, yêu cầu chỉnh sửa hoặc từ chối (người tạo không tự duyệt được). Có thể sửa tay kịch bản/caption hoặc nhờ AI viết lại.
4. **Quản lý Fanpage** (`fanpage_manager`) đăng video + caption lên fanpage ngay sau khi được duyệt (không bao giờ đăng trùng).

Fanpage quản lý ở menu **📘 Fanpage**: chế độ *Giả lập* (mặc định) hoặc *Đăng thật* qua Facebook Graph API (cần Page Access Token có quyền `pages_manage_posts`; token được mã hóa). Đăng thật yêu cầu video là file thật, nên chỉ dùng được khi đã cấu hình dịch vụ làm phim thật.

## DB local đầy đủ dữ liệu mẫu

```bash
php artisan db:seed --class=DemoDataSeeder   # thêm dữ liệu mẫu (chạy lại an toàn, không xóa gì)
php artisan demo:reset                        # XÓA SẠCH DB rồi tạo lại toàn bộ dữ liệu mẫu (có hỏi xác nhận)
```

Dữ liệu mẫu bao phủ mọi chức năng: 3 chiến dịch, nhiệm vụ ở mọi trạng thái (kèm bình luận, lịch sử, nhiệm vụ con), kế hoạch AI ở mọi trạng thái, video ở mọi trạng thái, 3 fanpage giả lập, Agent bật/tắt + lịch sử phiên bản, Provider (Mock, Claude, Ollama), ~35 ngày lịch sử AI Run có token & chi phí, Audit Log và một tài khoản bị khóa (`nghiviec@example.com`).
Tài khoản admin riêng cho máy local khai báo trong `.env`: `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD`.

## Báo cáo token & chi phí

Menu **📊 Token & chi phí** (quyền `reports.view`: Admin, Manager, Kiểm toán): tổng chi phí (USD và quy đổi VND), token vào/ra, tỷ lệ thành công, mức dùng ngân sách tháng, biểu đồ theo ngày, phân tích theo model / Agent / loại công việc / người yêu cầu / chiến dịch, 10 lần chạy tốn nhất và xuất CSV. Bảng giá model ở `config/ai.php`, tỷ giá ở `AI_USD_VND_RATE`.
