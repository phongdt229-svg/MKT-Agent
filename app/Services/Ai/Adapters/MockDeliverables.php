<?php

namespace App\Services\Ai\Adapters;

/**
 * Kết quả mẫu theo từng loại Agent cho Mock Provider (Giai đoạn 6).
 * Không gọi mạng; nội dung là dữ liệu mô phỏng, luôn kèm giả định để người nghiệm thu kiểm tra.
 */
class MockDeliverables
{
    public static function for(string $agentCode, string $title, bool $revision): array
    {
        $note = $revision ? "\n\n> ✏️ Phiên bản đã chỉnh theo nhận xét của người nghiệm thu." : '';
        $body = match ($agentCode) {
            'content_writer' => self::article($title),
            'seo_specialist' => self::seo($title),
            'research_analyst' => self::research($title),
            'ads_specialist' => self::ads($title),
            'social_media_specialist' => self::social($title),
            'data_analyst' => self::data($title),
            'brand_specialist', 'marketing_qa' => self::review($title),
            default => self::generic($title),
        };

        return [
            'summary' => $body['summary'].($revision ? ' (đã chỉnh theo nhận xét)' : ''),
            'deliverable' => "# {$title}\n\n".$body['content'].$note,
            'checklist' => $body['checklist'],
            'assumptions' => ['Dữ liệu mô phỏng từ Mock Provider, chưa dùng AI thật.', 'Số liệu thị trường cần được xác minh trước khi sử dụng.'],
            'questions' => $body['questions'] ?? ['Có cần điều chỉnh giọng văn theo bộ nhận diện thương hiệu không?'],
        ];
    }

    private static function article(string $title): array
    {
        return [
            'summary' => 'Bản nháp bài viết ~600 chữ gồm mở bài, 3 ý chính và lời kêu gọi hành động.',
            'content' => <<<'MD'
**Sapo:** Cuối năm là dịp để doanh nghiệp nói lời cảm ơn. Một món quà được chuẩn bị chu đáo sẽ giúp đội ngũ cảm thấy được trân trọng và gắn bó hơn.

## 1. Chọn quà theo giá trị, không theo giá tiền
Quà ý nghĩa là quà phù hợp với người nhận: một bộ trà cho người yêu sự tĩnh lặng, một sổ tay da cho người thích ghi chép.

## 2. Cá nhân hóa để món quà "biết nói"
In tên người nhận, kèm một tấm thiệp viết tay của quản lý trực tiếp — chi phí nhỏ nhưng giá trị cảm xúc lớn.

## 3. Chuẩn bị sớm, giao đúng hẹn
Đặt quà trước Tết ít nhất 3–4 tuần để tránh cao điểm vận chuyển.

## Lời kết
Món quà Tết là lời cảm ơn hữu hình. **Liên hệ ngay để nhận tư vấn bộ quà phù hợp cho doanh nghiệp bạn.**
MD,
            'checklist' => ['Kiểm tra giọng văn đúng thương hiệu', 'Bổ sung hình ảnh minh họa', 'Gắn link CTA đúng trang đích'],
        ];
    }

    private static function seo(string $title): array
    {
        return [
            'summary' => 'Bộ 8 từ khóa chia theo ý định tìm kiếm, kèm cấu trúc bài và meta đề xuất.',
            'content' => <<<'MD'
## Bộ từ khóa đề xuất
| Từ khóa | Ý định | Độ ưu tiên | Ghi chú |
|---|---|---|---|
| quà tết doanh nghiệp | Mua hàng | Cao | Từ khóa chính |
| quà tết cho nhân viên | Thông tin | Cao | Bài hướng dẫn |
| hộp quà tết cao cấp | Mua hàng | Trung bình | Trang danh mục |
| quà tết in logo | Mua hàng | Trung bình | Trang dịch vụ |
| gợi ý quà tết ý nghĩa | Thông tin | Trung bình | Bài blog |
| quà tết dưới 500k | Thông tin | Thấp | Bài so sánh |
| cách gói quà tết đẹp | Thông tin | Thấp | Nội dung bổ trợ |
| đặt quà tết số lượng lớn | Mua hàng | Cao | Landing page B2B |

> ⚠️ Lượng tìm kiếm chưa có số liệu thật — cần kiểm tra bằng công cụ SEO.

## Cấu trúc bài trụ cột
- H1: Quà Tết doanh nghiệp 2027: hướng dẫn chọn & đặt quà
- H2: Tiêu chí chọn quà · Bảng giá theo ngân sách · Quy trình đặt số lượng lớn · FAQ

## Meta đề xuất
- **Title:** Quà Tết doanh nghiệp 2027 – In logo, giao toàn quốc
- **Description:** Bộ quà Tết cho nhân viên & đối tác, cá nhân hóa theo doanh nghiệp. Nhận báo giá trong 24h.
MD,
            'checklist' => ['Xác minh lượng tìm kiếm bằng công cụ SEO', 'Kiểm tra từ khóa trùng với trang hiện có', 'Duyệt meta title ≤ 60 ký tự'],
        ];
    }

    private static function research(string $title): array
    {
        return [
            'summary' => 'Khung phân tích 5 đối thủ theo sản phẩm, giá, kênh và điểm khác biệt, kèm cơ hội cho chiến dịch.',
            'content' => <<<'MD'
## Phạm vi
5 đối thủ trực tiếp cùng phân khúc (tên cụ thể cần đội ngũ bổ sung — Agent không tự bịa thương hiệu).

## Khung so sánh
| Tiêu chí | Đối thủ A | Đối thủ B | Đối thủ C | Chúng ta |
|---|---|---|---|---|
| Khoảng giá | ? | ? | ? | Cần xác nhận |
| Kênh chính | Facebook | Website | Sàn TMĐT | Facebook + Website |
| Cá nhân hóa | Có | Không | Có | Có |
| Giao toàn quốc | Có | Có | Không | Có |

## Nhận định ban đầu
1. Thị trường cạnh tranh mạnh ở phân khúc giá trung bình.
2. **Cơ hội:** cá nhân hóa + giao đúng hẹn là điểm khác biệt có thể truyền thông.
3. **Rủi ro:** cuộc đua giảm giá sát Tết.

## Bước tiếp theo
- Thu thập bảng giá thực tế của từng đối thủ.
- Theo dõi quảng cáo của đối thủ qua Thư viện quảng cáo của Meta.
MD,
            'checklist' => ['Điền tên và số liệu thật của đối thủ', 'Kiểm chứng nhận định bằng dữ liệu bán hàng'],
            'questions' => ['Danh sách đối thủ chính thức là những thương hiệu nào?'],
        ];
    }

    private static function ads(string $title): array
    {
        return [
            'summary' => 'Đề xuất cấu trúc 3 nhóm quảng cáo theo phễu, thông điệp và tỷ lệ phân bổ ngân sách (không tự chạy quảng cáo).',
            'content' => <<<'MD'
## Cấu trúc chiến dịch đề xuất
| Nhóm | Mục tiêu | Đối tượng | Thông điệp | Tỷ lệ ngân sách |
|---|---|---|---|---|
| Nhận diện | Reach/Video view | Chủ DN, HR 28–45 | "Quà Tết gửi trọn tri ân" | 30% |
| Cân nhắc | Traffic | Người xem video ≥ 50% | "Cá nhân hóa – in logo" | 40% |
| Chuyển đổi | Lead | Truy cập web 14 ngày | "Nhận báo giá trong 24h" | 30% |

## Ghi chú
- **Agent không tự tạo hoặc chạy quảng cáo.** Cần người có quyền duyệt ngân sách và thiết lập trên trình quản lý quảng cáo.
- Ngân sách tổng chưa được chốt — tỷ lệ chỉ là đề xuất.
MD,
            'checklist' => ['Chốt ngân sách tổng', 'Kiểm tra chính sách quảng cáo của Meta', 'Chuẩn bị 3 mẫu creative'],
            'questions' => ['Ngân sách quảng cáo tối đa là bao nhiêu?'],
        ];
    }

    private static function social(string $title): array
    {
        return [
            'summary' => 'Lịch đăng 2 tuần (6 bài) với chủ đề, định dạng và khung giờ đề xuất.',
            'content' => <<<'MD'
## Lịch đăng đề xuất
| Ngày | Chủ đề | Định dạng | Giờ đăng |
|---|---|---|---|
| T2 tuần 1 | Câu chuyện thương hiệu | Video ngang 2 phút | 20:00 |
| T4 tuần 1 | 5 gợi ý quà Tết | Album ảnh | 12:00 |
| T6 tuần 1 | Hậu trường đóng gói | Video ngắn | 19:30 |
| T2 tuần 2 | Khách hàng nói gì | Ảnh + trích dẫn* | 20:00 |
| T4 tuần 2 | Mini game bình luận | Bài viết | 12:00 |
| T6 tuần 2 | Ưu đãi đặt sớm | Video ngang | 19:30 |

\* Chỉ dùng phản hồi khách hàng thật, có sự đồng ý.

> Mọi bài đăng vẫn phải qua phê duyệt trước khi lên fanpage.
MD,
            'checklist' => ['Đối chiếu lịch với các video trong Phòng sản xuất', 'Xác nhận chương trình mini game hợp lệ'],
        ];
    }

    private static function data(string $title): array
    {
        return [
            'summary' => 'Mẫu báo cáo chuyển đổi tuần với các chỉ số cần theo dõi và cách tính.',
            'content' => <<<'MD'
## Chỉ số theo dõi
| Chỉ số | Cách tính | Nguồn dữ liệu | Giá trị tuần này |
|---|---|---|---|
| Lượt truy cập trang đích | Sessions | Công cụ phân tích web | *(cần nhập)* |
| Tỷ lệ chuyển đổi | Lead / Sessions | Form + phân tích web | *(cần nhập)* |
| Chi phí / Lead | Chi phí QC / Lead | Trình quản lý QC | *(cần nhập)* |

> Agent không có quyền truy cập dữ liệu thật — các ô giá trị để trống cho người phụ trách điền.

## Nhận định
Khi có số liệu, so sánh với tuần trước và mục tiêu KPI của chiến dịch.
MD,
            'checklist' => ['Kết nối nguồn dữ liệu', 'Điền số liệu tuần', 'So sánh với KPI'],
        ];
    }

    private static function review(string $title): array
    {
        return [
            'summary' => 'Danh sách 5 điểm cần chỉnh về giọng văn/chính tả và mức độ ưu tiên.',
            'content' => <<<'MD'
## Kết quả rà soát
| # | Vị trí | Vấn đề | Đề xuất | Mức độ |
|---|---|---|---|---|
| 1 | Tiêu đề chính | Quá dài (78 ký tự) | Rút gọn ≤ 60 ký tự | Trung bình |
| 2 | Đoạn 2 | Dùng từ "siêu rẻ" chưa đúng giọng thương hiệu | "Hợp lý", "tiết kiệm" | Cao |
| 3 | Nút CTA | Hai cách viết khác nhau | Thống nhất "Dùng thử miễn phí" | Trung bình |
| 4 | Chân trang | Thiếu dấu câu | Bổ sung dấu chấm | Thấp |
| 5 | Ảnh banner | Chữ trên ảnh khó đọc | Tăng độ tương phản | Trung bình |
MD,
            'checklist' => ['Áp dụng các chỉnh sửa mức Cao trước khi xuất bản'],
        ];
    }

    private static function generic(string $title): array
    {
        return [
            'summary' => 'Bản nháp kết quả gồm mục tiêu, các bước thực hiện và kết quả bàn giao.',
            'content' => "## Mục tiêu\nHoàn thành nhiệm vụ \"{$title}\" theo brief của chiến dịch.\n\n## Các bước thực hiện\n1. Thu thập thông tin đầu vào.\n2. Xây dựng bản nháp.\n3. Rà soát và đề xuất chỉnh sửa.\n\n## Kết quả bàn giao\n- Bản nháp chi tiết (cần người phụ trách bổ sung dữ liệu thật).",
            'checklist' => ['Đối chiếu với brief', 'Bổ sung dữ liệu thật'],
        ];
    }
}
