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

Dữ liệu mẫu bao phủ mọi chức năng: 3 chiến dịch, nhiệm vụ ở mọi trạng thái (kèm bình luận, lịch sử, nhiệm vụ con), kế hoạch AI ở mọi trạng thái, video ở mọi trạng thái, 3 fanpage giả lập, Agent bật/tắt + lịch sử phiên bản, Provider (Mock, Claude, Ollama), ~35 ngày lịch sử AI Run có token & chi phí, Audit Log và một tài khoản bị khóa (`nghiviec@example.com`).
Tài khoản admin riêng cho máy local khai báo trong `.env`: `DEMO_ADMIN_EMAIL`, `DEMO_ADMIN_PASSWORD`.

## Báo cáo token & chi phí

Menu **📊 Token & chi phí** (quyền `reports.view`: Admin, Manager, Kiểm toán): tổng chi phí (USD và quy đổi VND), token vào/ra, tỷ lệ thành công, mức dùng ngân sách tháng, biểu đồ theo ngày, phân tích theo model / Agent / loại công việc / người yêu cầu / chiến dịch, 10 lần chạy tốn nhất và xuất CSV. Bảng giá model ở `config/ai.php`, tỷ giá ở `AI_USD_VND_RATE`.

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

## Làm phim AI bằng Magic Hour (credit miễn phí, đăng ký được từ Việt Nam)

1. Đăng ký bằng email tại [magichour.ai/developer](https://magichour.ai/developer) (không cần thẻ), tạo API key.
2. Dán vào `.env`: `MAGICHOUR_API_KEY=...`, đổi `VIDEO_PROVIDER=magichour`, chạy `php artisan config:clear` rồi khởi động lại queue worker.
3. Gói Free chỉ dùng `ltx-2.5`, `minimax-h3` hoặc `wan-2.2` ở **480p**. Giá 24 credit/giây, nên video **10 giây = 240 credit**. Số credit được tặng xem trong tài khoản Magic Hour.
4. `MAGICHOUR_VIDEO_MAX_CREDITS` (mặc định 600) chặn video tốn quá nhiều credit. Nếu hết credit, app báo rõ còn bao nhiêu credit và cần bao nhiêu. Yêu cầu bị từ chối thì không bị trừ credit.
5. Mỗi cảnh gửi kèm `Idempotency-Key`, nên gửi lại sau lỗi mạng không bị trừ credit hai lần. Cảnh lỗi được Magic Hour hoàn credit.
6. ltx-2.5 có âm thanh; app nhờ mô hình đọc lời thoại tiếng Việt, nhưng chất lượng giọng không bằng Gemini.

## Làm phim AI miễn phí bằng Zhipu CogVideoX-Flash (để thử)

Mô hình `cogvideox-flash` của Zhipu AI cho tạo video miễn phí qua API. Chất lượng thấp hơn Gemini, mỗi cảnh chỉ khoảng 5–6 giây và **không có giọng đọc**.

1. Đăng ký tại [open.bigmodel.cn](https://open.bigmodel.cn) (bản quốc tế: [z.ai](https://z.ai), khi đó đặt `ZHIPU_BASE_URL=https://api.z.ai/api/paas/v4`), tạo API key.
2. Dán vào `.env`: `ZHIPU_API_KEY=...`, đổi `VIDEO_PROVIDER=zhipu`, chạy `php artisan config:clear` rồi khởi động lại queue worker.
3. Để thử nhanh, tạo video **10 giây** (kịch bản chỉ 1 cảnh). Video dài hơn được làm theo từng cảnh rồi ghép bằng ffmpeg giống Gemini.
4. Nếu gói miễn phí báo quá tải (429), app tự chờ rồi gửi lại. Cảnh bị bộ lọc nội dung chặn thì sửa `video_prompt` của cảnh và bấm **Làm lại phim**.
5. Video miễn phí thường chỉ được dùng thử, không dùng cho mục đích thương mại. Đọc điều khoản của Zhipu trước khi đăng lên fanpage thật.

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
