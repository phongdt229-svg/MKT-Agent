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
| 4. Provider & Agent | Provider adapter (Google Gemini, Mock để demo / kiểm thử), API key mã hóa, kiểm tra kết nối, Agent Registry có phiên bản cấu hình, 9 Agent khởi điểm |
| 5. AI Manager & Approval | Nhập mục tiêu → AI Run chạy nền → kế hoạch có cấu trúc (PLAN §6.4) → chờ duyệt → Phê duyệt / Từ chối / Yêu cầu chỉnh sửa / Nhận xét; sửa tay tạo phiên bản mới; chỉ đề xuất được duyệt mới tạo nhiệm vụ (một lần duy nhất) |

Ngoài phạm vi (theo PLAN §1.2): tự đăng bài, tự chạy quảng cáo, tự gửi email hàng loạt, Agent tự thực thi nhiệm vụ.

## Chạy nhanh bằng Docker

Cần có `.env` (đặt `DB_CONNECTION=sqlite`), thư mục `vendor/` và file `database/database.sqlite` đã migrate + seed.

```bash
docker compose up -d --build                   # web + queue + bộ lập lịch, có sẵn GD và ffmpeg
ln -s ../storage/app/public public/storage     # một lần, để xem được video/ảnh
docker compose exec web php artisan test
docker compose restart queue scheduler         # sau khi sửa code hoặc .env
```

## Cài đặt

```bash
composer install
cp .env.example .env
php artisan key:generate
# Tạo database MySQL "mkt_agent" (hoặc đặt DB_CONNECTION=sqlite để thử nhanh)
php artisan migrate --seed
```

Chạy ứng dụng (3 terminal):

```bash
php artisan serve          # http://127.0.0.1:8000
php artisan queue:work     # bắt buộc: AI Manager chạy nền qua queue
php artisan schedule:work  # bắt buộc nếu dùng hẹn giờ đăng + nhắc việc quá hạn
```

Trên server thay `schedule:work` bằng cron mỗi phút: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`.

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

### Dùng Gemini thật

Mặc định Agent dùng **Mock Provider** (không gọi mạng) để chạy được ngay. Để dùng Gemini:

1. Đặt `GEMINI_API_KEY` trong `.env` (chung key với làm phim), chạy `php artisan config:clear`.
2. Đăng nhập `admin` → **AI Provider** → bật "Google Gemini" → **Kiểm tra**.
3. **Agent AI** → mở từng Agent → chọn Provider "Google Gemini".

Model mặc định `gemini-3.5-flash-lite` (rẻ). Adapter: [app/Services/Ai/Adapters/GeminiAdapter.php](app/Services/Ai/Adapters/GeminiAdapter.php).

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

## Đăng tay, link theo dõi, khách tiềm năng

- **Đăng tay**: fanpage chế độ *Đăng tay* — bài được duyệt sẽ chờ bạn tự đăng trên Facebook, xác nhận link bài rồi nhập số liệu.
- **🔗 Link theo dõi** (`/links`): link ngắn `/l/{mã}` gắn UTM, đếm lượt bấm, bỏ qua bot.
- **🧲 Khách tiềm năng** (`/leads`): form công khai `/f/{mã}` (chống bot bằng ô ẩn, giới hạn tần suất), trạng thái chăm sóc, thông báo cho quản lý.
- **📊 Phân tích kênh** (`/reports/channels`): lượt bấm, khách và số chốt theo nguồn / chiến dịch.

Link và form chỉ dùng được với khách bên ngoài khi app chạy ở địa chỉ công khai.

## Mật khẩu

Người dùng tự đổi ở `/account/password`; Admin đặt mật khẩu tạm ở **Người dùng**. "Quên mật khẩu" gửi email nên cần cấu hình `MAIL_*` (mailer `log` không gửi được) và `APP_URL` đúng địa chỉ thật.

## DB local đầy đủ dữ liệu mẫu

```bash
php artisan db:seed --class=DemoDataSeeder   # thêm dữ liệu mẫu (chạy lại an toàn, không xóa gì)
php artisan demo:reset                        # XÓA SẠCH DB rồi tạo lại toàn bộ dữ liệu mẫu (có hỏi xác nhận)
```

Dữ liệu mẫu bao phủ mọi chức năng: 3 chiến dịch, nhiệm vụ ở mọi trạng thái (kèm bình luận, lịch sử, nhiệm vụ con), kế hoạch AI ở mọi trạng thái, video ở mọi trạng thái, 3 fanpage giả lập, Agent bật/tắt + lịch sử phiên bản, Provider (Mock, Google Gemini), ~35 ngày lịch sử AI Run có token & chi phí, Audit Log và một tài khoản bị khóa (`nghiviec@example.com`).
Tài khoản admin riêng cho máy local khai báo trong `.env`: `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD`.

## Báo cáo token & chi phí

Menu **📊 Token & chi phí** (quyền `reports.view`: Admin, Manager, Kiểm toán): tổng chi phí (USD và quy đổi VND), token vào/ra, tỷ lệ thành công, mức dùng ngân sách tháng, biểu đồ theo ngày, phân tích theo model / Agent / loại công việc / người yêu cầu / chiến dịch, 10 lần chạy tốn nhất, **hiệu năng AI** (thời gian phản hồi trung bình / 95% / chậm nhất và tỷ lệ thành công theo Provider·model và Agent, PLAN §7.4) và xuất CSV. Bảng giá model ở `config/ai.php`, tỷ giá ở `AI_USD_VND_RATE`.

## Đội ngũ Agent AI & tạo Agent từ mô tả

- Menu **🤖 Đội ngũ Agent** (quyền `agents.view`): Agent nào đang làm gì (tự cập nhật mỗi 10 giây, cùng logic với Văn phòng 3D), chỉ số cả đội, thẻ từng Agent (lần chạy, tỷ lệ thành công, thời gian trung bình, việc đang mở, biểu đồ hoạt động), bảng xếp hạng hiệu suất (sản phẩm đầu ra, tỷ lệ làm lại, nhiệm vụ xong / trễ hạn, chi phí mỗi kết quả) và dòng hoạt động gần đây. Bấm tên Agent để xem chi tiết: khối lượng theo ngày, theo loại công việc / model, lỗi thường gặp, nhiệm vụ đang mở, 15 lần chạy gần nhất.
- **💰 Chi phí theo Agent** (menu Công cụ khác, quyền `reports.view`): chi phí từng Agent gộp theo ngày / tháng / năm, biểu đồ cột chồng theo Agent, bảng tổng (AI viết + làm phim, quy đổi VND, trung bình mỗi kỳ, tỷ trọng), bảng ma trận kỳ × Agent (6 Agent tốn nhất + "Khác", tô kỳ tốn nhất), xem riêng một Agent (lần chạy, thành công / lỗi, token vào / ra theo từng kỳ) và xuất CSV. Chi phí làm phim tính cho Đạo diễn phim AI.
- **✨ Tạo Agent từ mô tả công việc** (quyền `agents.manage`): nhập mô tả → hệ thống soạn bản nháp (tên, mã, vai trò, năng lực, hướng dẫn, input/output schema) rồi điền sẵn form "Thêm Agent" để người dùng kiểm tra và bấm Lưu. Hai cách: *Mẫu tự động* (không gọi AI, miễn phí) hoặc *AI soạn* (AI Manager, ghi AI Run, tính ngân sách; AI lỗi thì tự dùng bản theo mẫu).

## Kho kiến thức, mẫu video, tạo hàng loạt, ước tính chi phí

- **Kho kiến thức** (`/knowledge`): dán hoặc tải file .txt / .md / .csv (FAQ, chính sách, mô tả sản phẩm, bảng giá). Khi viết kịch bản, caption, kế hoạch hay làm nhiệm vụ, app tự chọn tối đa 4 tài liệu liên quan nhất theo từ khóa trong tiêu đề / brief (không gọi AI, tối đa ~6.000 ký tự) và gửi kèm prompt. Ô "Thử tra cứu" cho xem trước AI sẽ nhận tài liệu nào.
- **Mẫu video**: lưu brief, thời lượng, fanpage, giọng điệu để chọn lại ở form tạo video (nút "Lưu làm mẫu" trên trang video hoặc ở trang tạo hàng loạt).
- **Tạo nhiều video** (`/studio/bulk`): mỗi dòng `Tên video | nội dung riêng`, tối đa 20 video / lần; xem trước số lượt AI, chi phí và lịch đăng (cách nhau N giờ) rồi mới xác nhận. Mặc định không tự làm phim để tránh tốn tiền cho kịch bản chưa ưng.
- **Ước tính chi phí** (`/cost-estimate`): số video × (token viết kịch bản + tiền làm phim theo giây). Khi có từ 3 lần AI viết thật trở lên, số token được hiệu chỉnh theo dữ liệu thật 90 ngày.

## Triển khai lên server & sao lưu

Xem [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md): cấu hình `.env` production, Supervisor cho queue worker / bộ lập lịch ([deploy/supervisor/mkt-agent.conf](deploy/supervisor/mkt-agent.conf)), email SMTP, sao lưu `php artisan db:backup` (tự chạy mỗi ngày, giữ 14 bản).

Lưu video trên **Cloudflare R2** thay vì ổ cứng server (`VIDEO_STORAGE_DISK=r2`, chi tiết ở DEPLOYMENT.md mục 7): kiểm tra kết nối trong **Cấu hình làm phim**, chuyển video cũ bằng `php artisan video:move-to-cloud`.

Đưa dữ liệu local lên production (chi tiết ở DEPLOYMENT.md mục 6):
- **Toàn bộ**: `php artisan data:export-full` ở local → `php artisan data:import-full <file.zip>` trên server (tự backup trước, ghi đè DB + file tải lên).
- **Chỉ cấu hình**: menu admin **Chuyển dữ liệu** xuất/nhập JSON thương hiệu, kho kiến thức, chiến dịch, fanpage, agent, mẫu video; có xem trước, chỉ thêm/cập nhật, không chứa key hay token.

Độ tin cậy và lưu trữ (PLAN §7.1, §7.2, §10):
- **Model dự phòng**: trong AI Provider điền "Model dự phòng"; model chính quá tải / mất kết nối sau khi retry thì app tự gọi model dự phòng 1 lần.
- `php artisan ai:recover-stale` (mỗi 10 phút): AI Run / video / bài đăng bị kẹt do worker dừng giữa chừng được đánh dấu lỗi và báo người dùng; không tự đăng lại.
- `php artisan data:prune` (mỗi ngày, `--dry-run` để xem trước): dọn thông báo cũ, đầu ra AI thô, job lỗi theo `config/retention.php`. Chính sách chi tiết ở [docs/SECURITY_PERMISSION.md](docs/SECURITY_PERMISSION.md).

## Agent thực hiện nhiệm vụ (Giai đoạn 6)

- Ở trang nhiệm vụ đã giao cho Agent, bấm **▶ Giao Agent thực hiện**. Agent tạo một **bản nháp kết quả** (Markdown, có phiên bản v1, v2, …), rồi nhiệm vụ chuyển sang *Chờ kiểm tra*.
- Người có quyền `tasks.manage` có ba lựa chọn:
  - **Nghiệm thu & hoàn thành**: nhiệm vụ chuyển sang *Hoàn thành*.
  - **Yêu cầu làm lại** kèm nhận xét: Agent tạo phiên bản mới.
  - **Sửa kết quả** bằng tay: lưu thành phiên bản mới.
- Ở trang kế hoạch AI đã duyệt có nút giao **toàn bộ** nhiệm vụ của Agent cùng lúc.
- Agent chỉ soạn bản nháp. Agent không đăng bài, không gửi email và không chi tiền.
- API:
  - `POST /api/v1/tasks/{id}/execute` (body: `feedback` để yêu cầu làm lại)
  - `GET /api/v1/tasks/{id}/deliverables`
  - `POST /api/v1/tasks/{id}/deliverable/accept`
- Cần chạy `php artisan queue:work` để Agent xử lý.

## Làm phim AI bằng Gemini

Video được tạo bằng mô hình `gemini-omni-1.2-flash` của Gemini API. Mô hình Veo trên Gemini API đã ngừng hoạt động từ 22/10/2026.

1. Dán key vào `.env`: `GEMINI_API_KEY=...`. Tài khoản Google AI Studio phải bật thanh toán, vì gói miễn phí không tạo được video.
2. Đổi `VIDEO_PROVIDER=gemini`, rồi khởi động lại `php artisan queue:work --timeout=900`.
3. Mỗi cảnh trong kịch bản được tạo thành một đoạn video 3–15 giây, khung ngang 16:9, có âm thanh và lồng tiếng Việt. Các đoạn được lưu ở `storage/app/public/studio/{id}/v{n}/`.
4. Nếu máy đã cài **ffmpeg** (`FFMPEG_PATH`), các đoạn sẽ được ghép thành `final.mp4`. Chưa có ffmpeg thì trang video phát lần lượt từng cảnh, nhưng chưa đăng được lên fanpage thật.
5. Giới hạn chi phí:
   - `GEMINI_VIDEO_MAX_USD` (mặc định $15 mỗi video): video có chi phí ước tính vượt mức này sẽ không được gửi đi.
   - `GEMINI_VIDEO_RESOLUTION`: chọn `360p`, `720p`, `1080p` hoặc `4k`.
6. Nếu lỗi giữa chừng, bấm **Làm lại phim** để làm tiếp từ cảnh bị lỗi. Các cảnh đã xong sẽ không bị tạo lại nên không tốn thêm tiền.
7. Video vẫn phải được duyệt rồi mới đăng lên fanpage.
8. Khi đăng lên fanpage thật, app **upload trực tiếp file** lên `graph-video.facebook.com`, nên đăng được ngay cả khi app chạy ở localhost. File tối đa 1 GB. Video nằm ở URL công khai bên ngoài thì vẫn gửi bằng `file_url`.

## Thông báo, lịch nội dung, hẹn giờ đăng, ngân sách AI

- **Thông báo (🔔 trên thanh trên cùng)**: báo khi có việc cần duyệt, khi được duyệt / bị từ chối / yêu cầu sửa, khi phim làm xong hoặc lỗi, khi video đã đăng hoặc đăng lỗi, khi được giao nhiệm vụ, khi Agent nộp kết quả, khi nhiệm vụ quá hạn (8:00 mỗi sáng, `NOTIFY_OVERDUE_AT`) và khi ngân sách AI chạm ngưỡng. Muốn gửi kèm email: đặt `NOTIFY_MAIL=true` và cấu hình `MAIL_*` trong `.env`.
- **Lịch nội dung (`/calendar`)**: lịch tháng gồm ngày lễ Việt Nam (âm + dương lịch), video hẹn giờ / đã đăng, deadline nhiệm vụ, ngày chạy chiến dịch. Cột phải gợi ý các dịp lễ sắp tới kèm nút **Lập kế hoạch với AI** (điền sẵn mục tiêu và hạn chót).
- **Hẹn giờ đăng**: chọn giờ (giờ Việt Nam) khi tạo video hoặc trên trang video. Duyệt xong video chuyển sang **Đã duyệt · hẹn giờ đăng** và lệnh `studio:publish-scheduled` (chạy mỗi phút) sẽ đăng đúng giờ. Có nút **Đăng ngay**. Video vẫn bắt buộc phải được duyệt.
- **Ngân sách AI theo tháng**: tính chung chi phí viết chữ + làm video. Admin chỉnh ở **Token & chi phí → Ngân sách AI** (để trống = dùng `AI_MONTHLY_BUDGET_USD`, 0 = không giới hạn). Cảnh báo Admin/Manager khi đạt ngưỡng (mặc định 80%) và khi hết; hết ngân sách thì chặn lập kế hoạch, viết kịch bản và làm phim mới (kể cả dừng giữa chừng khi đang làm phim Gemini).

## Hướng dẫn sử dụng & người dùng mới

- **Hướng dẫn sử dụng (`/help`)**: nút **❓ Hướng dẫn** ở thanh trên cùng và cuối menu trái. Nội dung chia theo tính năng và **chỉ hiện chương đúng với vai trò** của người xem, có ô tìm kiếm (gõ không dấu cũng được), bảng vai trò & quyền và câu hỏi thường gặp. Nội dung soạn trong `app/Support/UserGuide.php`.
- **Tour giới thiệu**: tự mở ở Dashboard lần đầu đăng nhập, chỉ vào từng khu vực (bỏ các bước người đó không có quyền). Bấm *Bỏ qua* / *Xong* hoặc phím Esc thì không tự mở lại; xem lại bằng **▶ Xem lại tour** (`/?tour=1`).
- **Bắt đầu nhanh** trên Dashboard: danh sách việc nên thử trong ngày đầu theo vai trò, **tự đánh dấu** dựa trên việc thật (đã tạo video, đã lập kế hoạch, đã duyệt, đã mở lịch…). Có nút *Ẩn*; bật lại trong trang Hướng dẫn.

## Thương hiệu, hiệu quả bài đăng & KPI chiến dịch

- **🏷️ Thương hiệu (`/brand`)**: hồ sơ thương hiệu (giọng văn, khách hàng mục tiêu, nên/không nên, **từ cấm**, **câu khẳng định đã duyệt**, hashtag, website) và **sản phẩm – giá – ưu đãi** (có hạn ưu đãi). Dữ liệu được gửi kèm **mọi prompt AI** (kế hoạch, kịch bản video, nhiệm vụ Agent) trong thẻ `<brand_data>`. Nội dung AI viết được soát tự động: ⛔ từ cấm, ⚠️ giá / % không có trong hồ sơ — hiện ở trang video và kết quả nhiệm vụ; có ô "Kiểm tra nội dung" cho bài tự viết. Quyền sửa: `brand.manage` (Admin, Manager, Team Leader).
- **📈 Hiệu quả bài đăng (`/reports/performance`)**: lệnh `metrics:sync` (mỗi giờ) lấy lượt xem, tiếp cận, cảm xúc, bình luận, chia sẻ, thời gian xem TB của video đã đăng trong 60 ngày; lưu lịch sử để vẽ biểu đồ. Fanpage thật cần token có quyền `pages_read_engagement` + `read_insights` (thiếu `read_insights` thì chỉ có cảm xúc/bình luận). Fanpage giả lập dùng số liệu mô phỏng.
- **🎯 KPI chiến dịch** (trang chiến dịch): KPI tự động (lượt xem, tiếp cận, tương tác, số bài) hoặc nhập tay (khách tiềm năng, đơn hàng, doanh thu, chỉ số khác); so với tiến độ thời gian; tổng chi phí = chi phí quảng cáo nhập tay + chi phí AI (quy đổi `AI_USD_VND_RATE`); chi phí / kết quả (CPM, CPL, CPA) và ROAS; báo 🔔 khi KPI đạt mục tiêu.
