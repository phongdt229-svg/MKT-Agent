<?php

namespace App\Support;

use App\Models\AiPlan;
use App\Models\ApprovalEvent;
use App\Models\SocialAccount;
use App\Models\Task;
use App\Models\TaskHistory;
use App\Models\User;
use App\Models\VideoProject;

/**
 * Nội dung "Hướng dẫn sử dụng" + "Bắt đầu nhanh" cho người mới.
 * Mọi mục đều lọc theo quyền của người đang xem: ai thấy menu nào thì đọc hướng dẫn mục đó.
 */
final class UserGuide
{
    /** Trang được ghi nhận "đã ghé" (route name → khóa). */
    public const TRACKED_PAGES = [
        'help' => 'help',
        'office' => 'office',
        'calendar' => 'calendar',
        'reports.usage' => 'reports',
    ];

    /**
     * Các chương hướng dẫn. `perms` rỗng = ai cũng xem; có giá trị = cần ÍT NHẤT một quyền.
     *
     * @return list<array{key: string, icon: string, title: string, perms: list<string>, intro: string, steps: list<string>, tips: list<string>, link: ?array{0: string, 1: string}}>
     */
    private static function chapters(): array
    {
        return [
            [
                'key' => 'start', 'icon' => '🚀', 'title' => 'Bắt đầu', 'perms' => [],
                'intro' => 'MKT-AGENT là "phòng marketing" có các nhân viên AI (Agent) làm việc cùng đội của bạn: lập kế hoạch, viết nội dung, viết kịch bản và làm video. Con người giao việc, kiểm tra và duyệt — AI không bao giờ tự đăng bài, gửi email hay tiêu tiền khi chưa có người duyệt.',
                'steps' => [
                    'Thanh menu bên trái chỉ hiện những mục bạn có quyền dùng. Vai trò của bạn hiển thị cạnh tên ở góc trên bên phải.',
                    'Mở <strong>Dashboard</strong> mỗi sáng để xem việc của tôi, việc quá hạn và đề xuất đang chờ duyệt.',
                    'Bấm <strong>🔔</strong> để xem thông báo: có việc mới, bài cần duyệt, video đã đăng…',
                    'Phần <strong>Bắt đầu nhanh</strong> trên Dashboard liệt kê vài việc nên thử trong ngày đầu; tự đánh dấu khi bạn làm xong.',
                ],
                'tips' => ['Có thể xem lại tour giới thiệu bất cứ lúc nào bằng nút <strong>▶ Xem lại tour</strong> ở đầu trang này.'],
                'link' => ['dashboard', 'Mở Dashboard'],
            ],
            [
                'key' => 'dashboard', 'icon' => '🏢', 'title' => 'Dashboard & Văn phòng AI 3D', 'perms' => [],
                'intro' => 'Dashboard tóm tắt công việc bằng số liệu; Văn phòng 3D cho bạn "nhìn thấy" các Agent AI và đồng nghiệp đang làm gì.',
                'steps' => [
                    'Dashboard: 4 ô số liệu ở trên (chiến dịch, nhiệm vụ đang mở, đề xuất chờ duyệt, lượt chạy AI tháng này), bên dưới là <em>Việc của tôi</em> và <em>Nhiệm vụ quá hạn</em>.',
                    'Văn phòng 3D: mỗi bàn là một Agent hoặc một người. Người đang có việc ngồi gõ phím; rảnh thì đi ăn, tập gym, xem phim hoặc họp.',
                    'Kéo chuột để xoay, cuộn để phóng to. Bấm vào một nhân vật để xem họ đang làm nhiệm vụ gì.',
                    'Văn phòng tự đổi trang trí theo mùa và ngày lễ Việt Nam (Tết, Trung Thu, Noel…). Dùng thanh <em>Xem thử</em> để xem trước các giao diện.',
                ],
                'tips' => [],
                'link' => ['office', 'Mở Văn phòng 3D'],
            ],
            [
                'key' => 'campaigns', 'icon' => '🎯', 'title' => 'Chiến dịch', 'perms' => ['campaigns.view'],
                'intro' => 'Chiến dịch gom các nhiệm vụ, kế hoạch AI và video phục vụ cùng một mục tiêu (VD: "Khai trương chi nhánh Quận 3").',
                'steps' => [
                    'Vào <strong>Chiến dịch</strong> để xem danh sách; bấm tên chiến dịch để xem nhiệm vụ, tiến độ và ngân sách.',
                    'Manager / Team Leader bấm <strong>+ Chiến dịch</strong> để tạo mới: tên, mục tiêu, ngày bắt đầu – kết thúc.',
                    'Khi tạo nhiệm vụ, kế hoạch AI hay video, chọn chiến dịch tương ứng để báo cáo tách bạch theo chiến dịch.',
                ],
                'tips' => ['Ngày bắt đầu/kết thúc chiến dịch hiện trên <strong>Lịch nội dung</strong>.'],
                'link' => ['campaigns.index', 'Mở Chiến dịch'],
            ],
            [
                'key' => 'brand', 'icon' => '🏷️', 'title' => 'Thương hiệu & sản phẩm', 'perms' => [],
                'intro' => 'Nơi lưu dữ liệu đã xác nhận về thương hiệu: giọng văn, khách hàng mục tiêu, sản phẩm, giá, ưu đãi, từ cấm và các câu khẳng định được phép nói. Mọi yêu cầu gửi AI (kế hoạch, kịch bản, bài viết của Agent) đều kèm dữ liệu này.',
                'steps' => [
                    'Manager / Team Leader vào <strong>🏷️ Thương hiệu</strong>, điền tên, giọng văn, khách hàng mục tiêu; mỗi ô danh sách ghi <em>mỗi dòng 1 ý</em>.',
                    'Thêm từng <strong>sản phẩm / gói</strong> với giá và ưu đãi đang chạy (có ngày hết hạn — hết hạn thì AI tự thôi nhắc).',
                    'Khi duyệt video hoặc nghiệm thu kết quả của Agent, khung <strong>Kiểm tra theo hồ sơ thương hiệu</strong> báo: ⛔ từ cấm, ⚠️ giá / % / con số chưa có trong hồ sơ.',
                    'Ô <strong>🔎 Kiểm tra nội dung</strong> giúp soát nhanh bất kỳ bài viết nào bạn tự viết — không tốn phí AI.',
                ],
                'tips' => ['Càng ghi rõ "câu khẳng định đã duyệt" (VD: "Hơn 5.000 shop đang dùng"), AI càng ít phải viết chung chung hay bịa số liệu.'],
                'link' => ['brand.index', 'Mở Thương hiệu'],
            ],
            [
                'key' => 'tasks', 'icon' => '✅', 'title' => 'Nhiệm vụ & Bảng Kanban', 'perms' => [],
                'intro' => 'Nhiệm vụ có thể giao cho người hoặc cho một Agent AI. Mỗi nhiệm vụ đi qua các trạng thái: Chờ xếp lịch → Cần làm → Đang làm → Chờ review → Hoàn thành (hoặc Bị chặn / Đã hủy).',
                'steps' => [
                    '<strong>Nhiệm vụ</strong>: danh sách có bộ lọc theo trạng thái, quá hạn, chiến dịch. <strong>Bảng Kanban</strong>: xem theo cột trạng thái.',
                    'Mở một nhiệm vụ để đổi trạng thái, bình luận, xem lịch sử thay đổi. Khung <strong>📎 File đính kèm</strong> cho phép gửi kèm ảnh, video, PDF, Word, Excel (lưu vào Thư viện file).',
                    'Nhiệm vụ giao cho Agent AI: bấm <strong>Chạy Agent</strong> → Agent nộp kết quả → bạn đọc rồi <strong>Chấp nhận</strong> hoặc gửi <strong>yêu cầu làm lại</strong> kèm góp ý.',
                    'Chuyển sang <em>Bị chặn</em> phải ghi lý do; nhiệm vụ cần sản phẩm thì phải có kết quả được chấp nhận mới đóng được.',
                ],
                'tips' => [
                    'Nhân viên chỉ thấy nhiệm vụ được giao cho mình; Manager / Team Leader / Người duyệt thấy toàn bộ.',
                    'Nhiệm vụ quá hạn được nhắc qua 🔔 lúc 8:00 mỗi sáng.',
                ],
                'link' => ['tasks.index', 'Mở Nhiệm vụ'],
            ],
            [
                'key' => 'ai', 'icon' => '✨', 'title' => 'Lập kế hoạch với AI Manager', 'perms' => ['ai.plan', 'approvals.decide'],
                'intro' => 'AI Manager nhận mục tiêu của bạn và đề xuất một kế hoạch gồm các nhiệm vụ, giao cho Agent phù hợp. Kế hoạch phải được duyệt mới tạo thành nhiệm vụ thật.',
                'steps' => [
                    'Vào <strong>AI Manager</strong>, điền mục tiêu (càng cụ thể càng tốt: sản phẩm, khách hàng, ngân sách, thời hạn) rồi bấm gửi.',
                    'Chờ vài giây để AI trả kế hoạch. Bạn có thể <strong>sửa</strong> từng nhiệm vụ trước khi gửi duyệt.',
                    'Người có quyền duyệt bấm <strong>Duyệt</strong> → bấm <strong>Tạo nhiệm vụ</strong> để đưa kế hoạch vào danh sách việc.',
                    'Từ <strong>Lịch nội dung</strong>, bấm "Lập kế hoạch với AI" cạnh một ngày lễ để điền sẵn mục tiêu và hạn chót.',
                ],
                'tips' => ['Mỗi lần AI chạy đều có chi phí; xem ở <em>Lịch sử AI Run</em>. Khi tổ chức hết ngân sách AI tháng, yêu cầu mới sẽ bị chặn.'],
                'link' => ['ai.index', 'Mở AI Manager'],
            ],
            [
                'key' => 'studio', 'icon' => '🎬', 'title' => 'Sản xuất video & đăng fanpage', 'perms' => ['studio.produce', 'approvals.decide'],
                'intro' => 'Quy trình 4 bước: Biên kịch AI viết kịch bản → Đạo diễn AI làm phim ngang 16:9 → người duyệt kiểm tra → Quản lý Fanpage đăng kèm caption.',
                'steps' => [
                    'Vào <strong>Sản xuất video</strong>, điền tiêu đề và brief (sản phẩm, khách hàng mục tiêu, thông điệp, điều cần tránh), chọn thời lượng và fanpage.',
                    'Muốn đăng vào giờ cố định, điền <strong>Hẹn giờ đăng</strong> (giờ Việt Nam). Để trống = đăng ngay khi được duyệt.',
                    'Kiểm tra kịch bản: sửa tay hoặc bấm <strong>Nhờ AI viết lại</strong> kèm góp ý. Sau đó bấm <strong>🎥 Làm phim</strong> (AI làm phim, có phí).',
                    'Không muốn tốn phí AI? Dùng khung <strong>🎞️ Tự làm clip cho từng cảnh</strong>: bấm <em>Copy prompt</em> từng cảnh, dán sang Google Flow / CapCut / Canva hoặc tự quay bằng điện thoại, rồi upload clip vào đúng cảnh (hoặc chọn video có sẵn trong Thư viện file). Đủ clip thì bấm <strong>🎬 Ghép &amp; gửi duyệt</strong>.',
                    'Phim xong tự gửi duyệt. Người duyệt xem video + caption rồi chọn Duyệt / Yêu cầu chỉnh sửa / Từ chối.',
                    'Được duyệt: đăng ngay, hoặc chuyển sang <em>Đã duyệt · hẹn giờ đăng</em> và tự đăng đúng giờ. Có nút <strong>Đăng ngay</strong> nếu cần đăng sớm.',
                ],
                'tips' => [
                    'Luôn kiểm tra số liệu, tên sản phẩm, giá và hình ảnh do AI tạo trước khi duyệt.',
                    'Làm phim bằng Gemini tốn tiền thật theo số giây video; chi phí ước tính hiện ngay trên trang video.',
                    'Clip tự làm được chuẩn hóa về khung ngang 1280×720 trước khi ghép, nên clip dọc hoặc khác độ phân giải vẫn dùng được (có viền đen). Máy chủ cần cài ffmpeg để ghép thành 1 file.',
                    'Bạn không thể tự duyệt video do chính mình gửi.',
                ],
                'link' => ['studio.index', 'Mở Sản xuất video'],
            ],
            [
                'key' => 'posts', 'icon' => '📝', 'title' => 'Bài đăng ảnh / chữ / album', 'perms' => ['studio.produce', 'approvals.decide'],
                'intro' => 'Đăng bài fanpage không cần video: chỉ chữ, 1 ảnh hoặc album nhiều ảnh. AI gợi ý 3 phiên bản caption, bạn chọn và sửa, người khác duyệt rồi hệ thống tự đăng.',
                'steps' => [
                    'Vào <strong>Bài đăng ảnh / chữ</strong>, điền tên bài, chọn loại bài (<em>Chỉ chữ</em>, <em>1 ảnh</em> hoặc <em>Album</em> 2–10 ảnh) và fanpage.',
                    'Tải ảnh mới lên ngay trong form, hoặc tích chọn ảnh có sẵn trong Thư viện file. Thứ tự tích chọn là thứ tự ảnh trong album.',
                    'Ghi ý tưởng cho AI (sản phẩm, ưu đãi có thật, giọng văn) và giữ ô <strong>Nhờ AI viết 3 phiên bản caption</strong>. AI viết theo 3 góc: cảm xúc, lợi ích cụ thể, kêu gọi hành động.',
                    'Bấm <strong>Dùng phiên bản này</strong> ở bản ưng ý, sửa thêm caption / hashtag ở khung <em>Nội dung bài</em>, xem trước giống trên Facebook rồi bấm <strong>📤 Gửi duyệt</strong>.',
                    'Người duyệt chọn Duyệt / Yêu cầu chỉnh sửa / Từ chối. Được duyệt: đăng ngay, hoặc tự đăng đúng <strong>giờ hẹn</strong> nếu đã đặt.',
                    'Sau khi đăng, trang bài có khung <strong>📈 Hiệu quả bài đăng</strong> (hiển thị, tiếp cận, cảm xúc, bình luận, chia sẻ, click), tự cập nhật mỗi giờ.',
                ],
                'tips' => [
                    'Sửa nội dung khi bài đang chờ duyệt sẽ rút bài về nháp; cần gửi duyệt lại để người duyệt xem bản mới.',
                    'AI có thể bịa giá hoặc ưu đãi: luôn kiểm tra trước khi gửi duyệt. Bạn không thể tự duyệt bài của chính mình.',
                    'Ảnh trong bài chưa đăng không xóa được khỏi thư viện, để tránh bài bị mất ảnh lúc đăng.',
                ],
                'link' => ['posts.index', 'Mở Bài đăng ảnh / chữ'],
            ],
            [
                'key' => 'performance', 'icon' => '📈', 'title' => 'Hiệu quả bài đăng & KPI chiến dịch', 'perms' => ['reports.view', 'studio.produce', 'approvals.decide', 'campaigns.manage'],
                'intro' => 'Sau khi đăng, hệ thống tự lấy số liệu của từng video và bài ảnh / chữ mỗi giờ (lượt xem hoặc lượt hiển thị, tiếp cận, cảm xúc, bình luận, chia sẻ, thời gian xem / click) và cộng vào KPI của chiến dịch.',
                'steps' => [
                    'Trang video đã đăng có khung <strong>📈 Hiệu quả bài đăng</strong> với biểu đồ lượt xem theo thời gian; bấm <strong>🔄 Cập nhật số liệu</strong> để lấy ngay.',
                    'Menu <strong>📈 Hiệu quả bài đăng</strong> so sánh mọi bài theo lượt xem, tiếp cận, tương tác, tỉ lệ tương tác; lọc theo thời gian, chiến dịch và loại bài (video / ảnh-chữ).',
                    'Trong trang chiến dịch, khung <strong>🎯 KPI & hiệu quả</strong>: Manager / Team Leader thêm KPI (lượt xem, tiếp cận, tương tác… tự động; khách tiềm năng, đơn hàng, doanh thu… nhập tay) và nhập chi phí quảng cáo đã chi.',
                    'Thanh tiến độ có vạch đen = mức cần đạt theo thời gian đã trôi qua: vượt vạch là <em>đúng tiến độ</em>, dưới vạch là <em>chậm tiến độ</em>.',
                    'Hệ thống tự tính tổng chi phí (quảng cáo + AI), chi phí trên mỗi kết quả (CPM, CPL, CPA) và ROAS khi có doanh thu; báo 🔔 khi một KPI đạt mục tiêu.',
                ],
                'tips' => [
                    'Fanpage thật cần token có quyền <code>pages_read_engagement</code> và <code>read_insights</code>; thiếu quyền insights thì chỉ lấy được cảm xúc và bình luận.',
                    'Fanpage giả lập hiển thị số liệu mô phỏng để tập dượt — đừng dùng để báo cáo thật.',
                ],
                'link' => ['reports.performance', 'Mở Hiệu quả bài đăng'],
            ],
            [
                'key' => 'manual', 'icon' => '✋', 'title' => 'Đăng tay lên fanpage', 'perms' => ['studio.produce', 'approvals.decide'],
                'intro' => 'Dùng khi chưa có token Facebook: hệ thống vẫn lo soạn và duyệt, còn việc đăng do bạn làm trên Facebook.',
                'steps' => [
                    'Ở <strong>Fanpage</strong>, chọn chế độ <em>Đăng tay</em> cho trang (người có quyền cấu hình làm).',
                    'Bài hoặc video được duyệt sẽ chuyển sang <em>Đã duyệt · chờ đăng tay</em>.',
                    'Mở bài, sao chép nội dung và tải ảnh / video, đăng lên fanpage rồi dán link bài và bấm xác nhận đã đăng.',
                    'Vài ngày sau, đọc số liệu trên Facebook và nhập vào khung <strong>📈 Hiệu quả bài đăng</strong>.',
                ],
                'tips' => ['Số liệu nhập tay được tính vào báo cáo và KPI chiến dịch như số liệu tự động.'],
                'link' => ['posts.index', 'Mở Bài đăng ảnh / chữ'],
            ],
            [
                'key' => 'links', 'icon' => '🔗', 'title' => 'Link theo dõi', 'perms' => ['reports.view', 'studio.produce', 'campaigns.manage'],
                'intro' => 'Link ngắn gắn nguồn (UTM) để biết khách bấm từ đâu.',
                'steps' => [
                    'Vào <strong>Link theo dõi</strong>, đặt tên, dán địa chỉ đích, ghi nguồn (VD: facebook, zalo) và kênh (VD: social, ads).',
                    'Chọn chiến dịch nếu có, rồi dùng link ngắn trong bài đăng hoặc quảng cáo.',
                    'Số lượt bấm cập nhật ngay trên danh sách; bot xem trước link không được tính.',
                ],
                'tips' => ['Muốn link dùng được với khách bên ngoài thì hệ thống phải chạy trên địa chỉ công khai.'],
                'link' => ['links.index', 'Mở Link theo dõi'],
            ],
            [
                'key' => 'leads', 'icon' => '🧲', 'title' => 'Khách tiềm năng & phân tích kênh', 'perms' => ['campaigns.manage', 'approvals.decide'],
                'intro' => 'Thu số điện thoại khách qua form công khai, theo dõi tới khi thành khách và so sánh các nguồn.',
                'steps' => [
                    'Vào <strong>Khách tiềm năng</strong>, tạo form (tiêu đề, lời giới thiệu, chiến dịch) rồi gửi link form cho khách. Thêm <code>?utm_source=facebook</code> vào cuối link để ghi nhận nguồn.',
                    'Khách gửi form thì người quản lý nhận thông báo 🔔.',
                    'Cập nhật trạng thái: <em>Mới → Đã liên hệ → Thành khách / Không thành</em>.',
                    '<strong>Phân tích kênh</strong> cộng lượt bấm, số khách và số chốt theo nguồn và theo chiến dịch.',
                ],
                'tips' => ['Số điện thoại là dữ liệu cá nhân: không chép ra ngoài, xóa khi khách yêu cầu.'],
                'link' => ['leads.index', 'Mở Khách tiềm năng'],
            ],
            [
                'key' => 'account', 'icon' => '🔑', 'title' => 'Mật khẩu & tài khoản', 'perms' => [],
                'intro' => 'Tự quản lý mật khẩu đăng nhập của bạn.',
                'steps' => [
                    'Bấm <strong>🔑 Đổi mật khẩu</strong> ở thanh trên cùng. Đổi xong, các thiết bị khác bị đăng xuất.',
                    'Quên mật khẩu: bấm <em>Quên mật khẩu?</em> ở trang đăng nhập (cần hệ thống đã cấu hình email), hoặc nhờ Admin đặt mật khẩu tạm ở mục <em>Người dùng</em> rồi đổi lại ngay.',
                ],
                'tips' => [],
                'link' => ['password.change', 'Mở Đổi mật khẩu'],
            ],
            [
                'key' => 'approvals', 'icon' => '🛡️', 'title' => 'Phê duyệt', 'perms' => ['approvals.decide'],
                'intro' => 'Mọi thứ AI tạo ra trước khi được dùng thật (kế hoạch, video và bài ảnh / chữ đăng fanpage) đều phải qua một người duyệt.',
                'steps' => [
                    'Vào <strong>Phê duyệt</strong> (hoặc bấm số "Đề xuất chờ duyệt" trên Dashboard) để xem hàng chờ.',
                    'Mở từng đề xuất, đọc kỹ nội dung và lịch sử phiên bản.',
                    'Chọn <strong>Duyệt</strong>, <strong>Yêu cầu chỉnh sửa</strong> (bắt buộc ghi nhận xét), <strong>Từ chối</strong> (bắt buộc ghi lý do) hoặc chỉ <strong>Gửi nhận xét</strong>.',
                ],
                'tips' => ['Người gửi nhận thông báo ngay khi bạn quyết định.', 'Hệ thống không cho người gửi tự duyệt đề xuất của chính mình.'],
                'link' => ['approvals.index', 'Mở Phê duyệt'],
            ],
            [
                'key' => 'media', 'icon' => '🖼️', 'title' => 'Thư viện file', 'perms' => [],
                'intro' => 'Kho chung của cả nhóm: logo, ảnh sản phẩm, clip quay sẵn, tài liệu brief / bảng giá. Dùng lại khi tạo bài đăng ảnh, ghép clip vào video và đính kèm nhiệm vụ.',
                'steps' => [
                    'Vào <strong>Thư viện file</strong>, chọn tối đa 10 file mỗi lần, có thể đặt tên hiển thị và gắn chiến dịch, rồi bấm <strong>⬆️ Tải lên</strong>.',
                    'Lọc theo <em>Ảnh / Video / Tài liệu</em> hoặc tìm theo tên. Ảnh và video xem ngay trên trang; tài liệu bấm để tải về.',
                    'File đính kèm nhiệm vụ, ảnh tải trong form bài đăng và clip tải cho từng cảnh video đều tự vào thư viện.',
                ],
                'tips' => [
                    'Cho phép: ảnh JPG/PNG/WEBP/GIF ≤ 10 MB, video MP4/MOV/WEBM ≤ 40 MB, tài liệu PDF/Word/Excel/PowerPoint/TXT/CSV ≤ 20 MB. Không nhận SVG hay file chạy được.',
                    'File lưu riêng tư: chỉ thành viên trong tổ chức xem được, không có link công khai.',
                    'Chỉ người tải lên hoặc quản lý mới xóa được file.',
                ],
                'link' => ['media.index', 'Mở Thư viện file'],
            ],
            [
                'key' => 'calendar', 'icon' => '📅', 'title' => 'Lịch nội dung', 'perms' => [],
                'intro' => 'Lịch tháng gom mọi thứ có ngày giờ: ngày lễ Việt Nam (âm & dương lịch), video và bài ảnh / chữ hẹn giờ / đã đăng, deadline nhiệm vụ và ngày chạy chiến dịch.',
                'steps' => [
                    'Bấm <strong>📅 Lịch</strong> ở thanh trên cùng hoặc <strong>Lịch nội dung</strong> trong menu.',
                    'Dùng <em>Tháng trước / Hôm nay / Tháng sau</em> để chuyển tháng; bấm một mục để mở chi tiết.',
                    'Cột phải liệt kê các dịp lễ sắp tới. Nên lên kế hoạch trước 3–4 tuần để kịp làm nội dung.',
                ],
                'tips' => ['Màu sắc: chú thích ở cuối lịch (ngày lễ, video hẹn giờ, đã đăng, deadline, quá hạn, chiến dịch).'],
                'link' => ['calendar', 'Mở Lịch nội dung'],
            ],
            [
                'key' => 'notifications', 'icon' => '🔔', 'title' => 'Thông báo', 'perms' => [],
                'intro' => 'Chuông 🔔 báo những việc liên quan tới bạn, số đỏ là số thông báo chưa đọc.',
                'steps' => [
                    'Bạn được báo khi: được giao nhiệm vụ, Agent nộp kết quả, nhiệm vụ quá hạn, có bài cần duyệt, bài của bạn được duyệt/từ chối, video làm xong / đăng xong / bị lỗi, ngân sách AI sắp hết.',
                    'Bấm một thông báo để đi thẳng tới trang liên quan (thông báo tự đánh dấu đã đọc).',
                    '<strong>Đọc hết</strong> để xóa số đỏ; <strong>Xem tất cả</strong> để lọc các thông báo chưa đọc.',
                ],
                'tips' => [],
                'link' => ['notifications.index', 'Mở Thông báo'],
            ],
            [
                'key' => 'fanpages', 'icon' => '📘', 'title' => 'Fanpage, AI Provider & Agent', 'perms' => ['providers.view', 'agents.view'],
                'intro' => 'Phần cấu hình: kết nối fanpage Facebook, nhà cung cấp AI và danh sách Agent.',
                'steps' => [
                    '<strong>Fanpage</strong>: thêm Page ID và Page Access Token. Token được mã hóa và không bao giờ hiển thị lại; để trống khi sửa = giữ token cũ.',
                    'Fanpage ở chế độ <em>giả lập</em> chỉ mô phỏng việc đăng, phù hợp để tập dượt.',
                    '<strong>AI Provider</strong>: chọn nhà cung cấp và model cho từng Agent. API key được lưu mã hóa.',
                    '<strong>Agent Registry</strong>: bật/tắt Agent, chỉnh vai trò và hướng dẫn cho từng Agent.',
                ],
                'tips' => ['Chỉ Admin mới được thay API key / token.'],
                'link' => null,
            ],
            [
                'key' => 'reports', 'icon' => '📊', 'title' => 'Token, chi phí & ngân sách AI', 'perms' => ['reports.view'],
                'intro' => 'Theo dõi số token, chi phí viết chữ và làm video theo ngày / tháng / năm, theo model và theo hạng mục.',
                'steps' => [
                    'Vào <strong>Token & chi phí</strong>, chọn khoảng thời gian; có nút xuất CSV.',
                    'Khung <strong>Ngân sách AI</strong> cho biết tháng này đã dùng bao nhiêu % hạn mức.',
                    'Admin đặt hạn mức USD/tháng và ngưỡng cảnh báo (mặc định 80%). Admin/Manager được báo khi chạm ngưỡng và khi hết.',
                    'Hết ngân sách: hệ thống chặn lập kế hoạch, viết kịch bản, làm phim mới cho tới khi nâng hạn mức hoặc sang tháng mới.',
                ],
                'tips' => [],
                'link' => ['reports.usage', 'Mở báo cáo'],
            ],
            [
                'key' => 'admin', 'icon' => '🛠️', 'title' => 'Quản trị', 'perms' => ['users.manage', 'audit.view'],
                'intro' => 'Quản lý người dùng, vai trò và xem nhật ký thao tác.',
                'steps' => [
                    '<strong>Người dùng</strong>: thêm thành viên, gán vai trò, khóa tài khoản khi nghỉ việc (không xóa để giữ lịch sử).',
                    '<strong>Audit Log</strong>: mọi thao tác quan trọng (duyệt, đăng, đổi cấu hình, đổi ngân sách) đều được ghi lại kèm người làm và thời điểm.',
                    'Người mới đăng nhập lần đầu sẽ thấy tour giới thiệu và danh sách <em>Bắt đầu nhanh</em> theo đúng vai trò.',
                ],
                'tips' => ['Gán quyền tối thiểu đủ dùng; xem bảng <em>Vai trò & quyền</em> bên dưới.'],
                'link' => null,
            ],
        ];
    }

    /** Câu hỏi thường gặp — ai cũng xem. @return list<array{0: string, 1: string}> */
    public static function faq(): array
    {
        return [
            ['AI có tự đăng bài lên fanpage không?', 'Không. Video và bài ảnh / chữ chỉ được đăng sau khi một người có quyền phê duyệt bấm duyệt; người gửi không thể tự duyệt.'],
            ['Không muốn tốn phí làm phim AI thì sao?', 'Dùng khung "Tự làm clip cho từng cảnh" trong trang video: copy prompt sang Google Flow / CapCut hoặc tự quay, upload clip từng cảnh rồi bấm "Ghép & gửi duyệt". Hoặc đăng bài ảnh / chữ thay cho video.'],
            ['Tôi không thấy menu X?', 'Menu hiển thị theo vai trò. Nhờ Admin cấp vai trò phù hợp nếu bạn cần dùng tính năng đó.'],
            ['Vì sao yêu cầu AI bị chặn?', 'Có thể bạn đã chạy quá số lần cho phép trong ngày, hoặc tổ chức đã dùng hết ngân sách AI của tháng. Thông báo lỗi sẽ nói rõ lý do; liên hệ Admin để nâng hạn mức.'],
            ['Video / bài hẹn giờ không đăng?', 'Bài phải được duyệt trước giờ hẹn và máy chủ phải chạy bộ lập lịch (schedule). Nếu đăng lỗi, bạn sẽ nhận thông báo và có nút "Thử đăng lại".'],
            ['Kết quả AI có chính xác không?', 'AI có thể sai số liệu, tên riêng hoặc giá. Luôn kiểm tra kỹ trước khi duyệt hoặc dùng ra bên ngoài.'],
            ['Giờ trên hệ thống là giờ nào?', 'Giờ hẹn đăng và lịch hiển thị theo giờ Việt Nam (GMT+7).'],
        ];
    }

    public static function allows(User $user, array $perms): bool
    {
        return $perms === [] || collect($perms)->contains(fn ($p) => $user->hasPermission($p));
    }

    /** Chương hướng dẫn người này được xem (đã lọc theo quyền và route tồn tại). */
    public static function chaptersFor(User $user): array
    {
        return array_values(array_filter(self::chapters(), fn ($c) => self::allows($user, $c['perms'])));
    }

    /** Bảng vai trò → quyền, đọc từ config/rbac.php. */
    public static function roles(): array
    {
        $labels = config('rbac.permissions');

        return collect(config('rbac.roles'))->map(fn ($r, $key) => [
            'key' => $key, 'label' => $r['label'],
            'permissions' => in_array('*', $r['permissions'], true) ? ['Toàn quyền'] : array_map(fn ($p) => $labels[$p] ?? $p, $r['permissions']),
        ])->values()->all();
    }

    /**
     * Danh sách "Bắt đầu nhanh" theo vai trò, tự đánh dấu xong dựa trên dữ liệu thật.
     *
     * @return list<array{key: string, title: string, desc: string, url: string, done: bool}>
     */
    public static function checklist(User $user): array
    {
        $state = $user->onboarding ?? [];
        $seen = fn (string $k) => ! empty($state['seen'][$k]);
        $items = [
            ['tour', [], 'Xem tour giới thiệu 1 phút', 'Đi một vòng các khu vực chính của hệ thống.', route('dashboard', ['tour' => 1]), fn () => ! empty($state['tour_done_at'])],
            ['brand', ['brand.manage'], 'Điền hồ sơ thương hiệu', 'Giọng văn, sản phẩm, giá, ưu đãi — để AI viết đúng và không bịa giá.', route('brand.index'), fn () => (bool) (BrandKit::context($user->organization_id))],
            ['help', [], 'Đọc hướng dẫn sử dụng', 'Các bước dùng từng tính năng, đúng với vai trò của bạn.', route('help'), fn () => $seen('help')],
            ['task_own', ['tasks.update_own'], 'Cập nhật một nhiệm vụ', 'Mở một nhiệm vụ, đổi trạng thái hoặc để lại bình luận.', route('tasks.index'), fn () => TaskHistory::where('user_id', $user->id)->exists()],
            ['task_manage', ['tasks.manage'], 'Tạo hoặc giao một nhiệm vụ', 'Giao việc cho đồng nghiệp hoặc cho một Agent AI.', route('tasks.create'), fn () => Task::where('created_by', $user->id)->exists()],
            ['kpi', ['campaigns.manage'], 'Đặt KPI cho một chiến dịch', 'Mục tiêu lượt xem, khách tiềm năng, doanh thu… để theo dõi tiến độ.', route('campaigns.index'), fn () => \App\Models\CampaignKpi::where('updated_by', $user->id)->exists()],
            ['plan', ['ai.plan'], 'Nhờ AI Manager lập kế hoạch', 'Nhập một mục tiêu marketing và xem AI chia việc.', route('ai.index'), fn () => AiPlan::where('requested_by', $user->id)->exists()],
            ['video', ['studio.produce'], 'Tạo video đầu tiên', 'Viết brief, để Biên kịch AI viết kịch bản và làm phim.', route('studio.index'), fn () => VideoProject::where('requested_by', $user->id)->exists()],
            ['post', ['studio.produce'], 'Tạo bài đăng ảnh / chữ', 'Để AI gợi ý 3 caption, chọn một bản rồi gửi duyệt.', route('posts.index'), fn () => \App\Models\SocialPost::where('created_by', $user->id)->exists()],
            ['media', ['media.manage'], 'Tải logo / ảnh sản phẩm lên thư viện', 'Dùng lại khi đăng bài ảnh và ghép video.', route('media.index'), fn () => \App\Models\MediaAsset::where('uploaded_by', $user->id)->exists()],
            ['approve', ['approvals.decide'], 'Xử lý một yêu cầu duyệt', 'Duyệt, yêu cầu chỉnh sửa hoặc nhận xét một đề xuất.', route('approvals.index'), fn () => ApprovalEvent::where('actor_id', $user->id)->whereIn('action', ['approve', 'reject', 'request_changes', 'comment'])->exists()],
            ['calendar', [], 'Xem lịch nội dung', 'Ngày lễ sắp tới, video hẹn giờ và deadline trong tháng.', route('calendar'), fn () => $seen('calendar')],
            ['office', [], 'Ghé Văn phòng AI 3D', 'Xem các Agent và đồng nghiệp đang làm gì.', route('office'), fn () => $seen('office')],
            ['reports', ['reports.view'], 'Xem báo cáo chi phí AI', 'Token, chi phí và ngân sách AI tháng này.', route('reports.usage'), fn () => $seen('reports')],
            ['fanpage', ['providers.manage'], 'Kết nối fanpage', 'Thêm fanpage (thật hoặc giả lập) để đăng video.', route('fanpages.index'), fn () => SocialAccount::where('organization_id', $user->organization_id)->exists()],
            ['budget', ['users.manage'], 'Đặt ngân sách AI tháng', 'Giới hạn chi phí AI và ngưỡng cảnh báo cho tổ chức.', route('reports.usage').'#budget', fn () => $user->organization?->ai_monthly_budget_usd !== null],
        ];

        $out = [];
        foreach ($items as [$key, $perms, $title, $desc, $url, $done]) {
            if (self::allows($user, $perms)) {
                $out[] = ['key' => $key, 'title' => $title, 'desc' => $desc, 'url' => $url, 'done' => (bool) $done()];
            }
        }

        return $out;
    }

    /** Có hiện khung "Bắt đầu nhanh" trên Dashboard không. */
    public static function showChecklist(User $user): bool
    {
        return empty(($user->onboarding ?? [])['dismissed_at']);
    }

    /** Tự mở tour khi người dùng chưa xem lần nào. */
    public static function shouldAutoTour(User $user): bool
    {
        return empty(($user->onboarding ?? [])['tour_done_at']);
    }

    /**
     * Các bước tour (CSS selector của phần tử cần chỉ vào). Bước không có phần tử trên trang sẽ bị bỏ qua phía JS.
     *
     * @return list<array{el: ?string, title: string, body: string}>
     */
    public static function tour(User $user): array
    {
        $steps = [
            [null, [], 'Chào mừng tới '.config('app.name').' 👋', 'Đây là phòng marketing có các nhân viên AI làm việc cùng bạn. AI đề xuất và làm, <strong>con người duyệt</strong> — không có gì được đăng hay tiêu tiền khi chưa có người duyệt. Đi một vòng 1 phút nhé!'],
            ['[data-tour=dashboard]', [], 'Trang chủ', 'Lối tắt tới việc chính: làm video, đăng bài, mục chờ duyệt — mở mỗi sáng.'],
            ['#create-menu summary', [], 'Tạo mới', 'Nút nhanh để tạo video, bài đăng, kế hoạch AI hoặc nhiệm vụ từ bất kỳ trang nào.'],
            ['[data-tour=studio]', ['studio.produce', 'approvals.decide'], 'Sản xuất video', 'Viết brief → AI viết kịch bản, làm phim → người duyệt → tự đăng fanpage (có thể hẹn giờ).'],
            ['[data-tour=posts]', ['studio.produce', 'approvals.decide'], 'Bài đăng ảnh / chữ', 'Đăng bài chữ, 1 ảnh hoặc album: AI gợi ý 3 caption → bạn chọn → người duyệt → tự đăng (có thể hẹn giờ).'],
            ['[data-tour=calendar]', [], 'Lịch nội dung', 'Ngày lễ Việt Nam, video hẹn giờ và deadline trong một lịch tháng.'],
            ['[data-tour=approvals]', ['approvals.decide'], 'Phê duyệt', 'Hàng chờ những thứ cần bạn duyệt trước khi dùng thật.'],
            ['[data-tour=performance]', ['reports.view', 'studio.produce', 'approvals.decide'], 'Hiệu quả bài đăng', 'Lượt xem, tiếp cận, tương tác của từng video và bài đăng — tự cập nhật mỗi giờ và cộng vào KPI chiến dịch.'],
            ['[data-tour=brand]', [], 'Thương hiệu', 'Giọng văn, sản phẩm, giá và ưu đãi đã xác nhận. AI dùng dữ liệu này cho mọi nội dung và cảnh báo khi viết sai giá hay dùng từ cấm.'],
            ['[data-tour=media]', [], 'Thư viện file', 'Logo, ảnh sản phẩm, clip và tài liệu của cả nhóm, lưu riêng tư. Dùng lại khi đăng bài, làm video, đính kèm nhiệm vụ.'],
            ['.nav-more > summary', [], 'Công cụ khác', 'Các mục ít dùng hơn: AI Manager, nhiệm vụ, Kanban, Văn phòng 3D, báo cáo chi phí, quản trị…'],
            ['[data-tour=ai]', ['ai.plan', 'approvals.decide'], 'AI Manager', 'Nhập mục tiêu, AI lập kế hoạch và chia việc cho các Agent.'],
            ['[data-tour=tasks]', [], 'Nhiệm vụ', 'Việc được giao cho bạn hoặc cho Agent AI. Đổi trạng thái, bình luận, nhận kết quả của Agent.'],
            ['[data-tour=office]', [], 'Văn phòng AI 3D', 'Xem các Agent và đồng nghiệp đang làm gì. Trang trí đổi theo mùa và ngày lễ.'],
            ['[data-tour=reports]', ['reports.view'], 'Token & chi phí', 'Theo dõi chi phí AI và ngân sách tháng.'],
            ['[data-tour=bell] summary', [], 'Thông báo', 'Số đỏ là thông báo chưa đọc: việc mới, bài cần duyệt, video đã đăng…'],
            ['[data-tour=help]', [], 'Cần trợ giúp?', 'Hướng dẫn chi tiết từng tính năng luôn ở đây. Danh sách <strong>Bắt đầu nhanh</strong> trên Trang chủ gợi ý việc nên thử trước.'],
        ];

        return array_values(array_map(
            fn ($s) => ['el' => $s[0], 'title' => $s[2], 'body' => $s[3]],
            array_filter($steps, fn ($s) => self::allows($user, $s[1])),
        ));
    }

    /** Ghi nhận trạng thái hướng dẫn của người dùng (gộp với giá trị cũ). */
    public static function remember(User $user, array $patch): void
    {
        $state = array_replace_recursive($user->onboarding ?? [], $patch);
        $user->forceFill(['onboarding' => $state])->saveQuietly();
    }
}
