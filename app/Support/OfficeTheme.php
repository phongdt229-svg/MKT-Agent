<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Giao diện văn phòng 3D theo ngày lễ / sự kiện Việt Nam, ngoài dịp lễ thì theo mùa.
 * Các dịp âm lịch (Tết Nguyên Đán, Giỗ Tổ, Trung Thu) tính bằng LunarCalendar.
 */
final class OfficeTheme
{
    /** key => [tên, biểu tượng]. Thứ tự = độ ưu tiên khi các dịp trùng nhau. */
    public const EVENTS = [
        'tet' => ['Tết Nguyên Đán', '🧧'],
        'new_year' => ['Tết Dương lịch', '🎆'],
        'year_end_party' => ['Year End Party – Tất niên', '🥂'],
        'christmas' => ['Giáng sinh', '🎄'],
        'mid_autumn' => ['Tết Trung Thu', '🏮'],
        'hung_kings' => ['Giỗ Tổ Hùng Vương', '🇻🇳'],
        'reunification' => ['Lễ 30/4 – 1/5', '🇻🇳'],
        'national_day' => ['Quốc khánh 2/9', '🇻🇳'],
        'valentine' => ['Lễ Tình nhân 14/2', '💝'],
        'women_day' => ['Quốc tế Phụ nữ 8/3', '💐'],
        'vn_women_day' => ['Phụ nữ Việt Nam 20/10', '🌷'],
        'children_day' => ['Quốc tế Thiếu nhi 1/6', '🎈'],
        'teachers_day' => ['Nhà giáo Việt Nam 20/11', '📚'],
        'halloween' => ['Halloween', '🎃'],
        'mega_sale' => ['Ngày hội mua sắm', '🛍️'],
    ];

    public const SEASONS = [
        'spring' => ['Mùa xuân', '🌸'],
        'summer' => ['Mùa hè', '☀️'],
        'autumn' => ['Mùa thu', '🍂'],
        'winter' => ['Mùa đông', '❄️'],
    ];

    /** Danh sách để chọn xem thử: key => "biểu tượng tên". */
    public static function options(): array
    {
        $out = [];
        foreach (self::EVENTS + self::SEASONS as $key => [$name, $icon]) {
            $out[$key] = "{$icon} {$name}";
        }

        return $out;
    }

    /**
     * Giao diện cho ngày $date; $preview (nếu hợp lệ) để xem thử một giao diện bất kỳ.
     *
     * @return array{key:string,kind:string,name:string,icon:string,greeting:string,year:int,can_chi:string,until:?string,preview:bool,next:?array}
     */
    public static function resolve(CarbonInterface $date, ?string $preview = null): array
    {
        $day = CarbonImmutable::parse($date->format('Y-m-d'), 'Asia/Ho_Chi_Minh');
        $windows = self::windows($day);

        $active = null;
        if ($preview !== null && isset(self::options()[$preview])) {
            $active = ['key' => $preview, 'start' => null, 'end' => null, 'on' => null, 'label' => null];
        } else {
            foreach (array_keys(self::EVENTS) as $key) {
                foreach ($windows[$key] ?? [] as $w) {
                    if ($day->betweenIncluded($w['start'], $w['end'])) {
                        $active = ['key' => $key] + $w;
                        break 2;
                    }
                }
            }
            $active ??= ['key' => self::season($day), 'start' => null, 'end' => null, 'on' => null, 'label' => null];
        }

        $key = $active['key'];
        $isEvent = isset(self::EVENTS[$key]);
        [$name, $icon] = $isEvent ? self::EVENTS[$key] : self::SEASONS[$key];
        $name = $active['label'] ?? $name;

        // Năm hiển thị: Tết Nguyên Đán / Tết Dương lịch hướng tới năm mới sắp đến
        $year = (int) $day->year;
        if ($key === 'new_year' && $day->month === 12) {
            $year++;
        }
        if ($key === 'year_end_party') {
            // Tiệc tất niên (tháng 1–2) tổng kết năm vừa qua; xem thử trong năm thì lấy năm hiện tại
            $year = (int) ($active['on'] ?? $day)->year - (($active['on'] ?? $day)->month <= 6 ? 1 : 0);
        }
        if ($key === 'tet') {
            $year = $active['on'] !== null ? (int) $active['on']->year : ($day->month >= 6 ? $year + 1 : $year);
        }

        return [
            'key' => $key,
            'kind' => $isEvent ? 'event' : 'season',
            'name' => $name,
            'icon' => $icon,
            'greeting' => $key === 'mega_sale' && $active['label'] !== null ? mb_strtoupper($active['label']) : self::greeting($key, $year),
            'year' => $year,
            'can_chi' => LunarCalendar::canChi($year),
            'until' => $active['end']?->format('d/m/Y'),
            'preview' => $preview !== null && isset(self::options()[$preview]),
            'next' => self::next($day, $windows),
        ];
    }

    /** Ngày lễ âm lịch thêm cho lịch nội dung (không đổi giao diện văn phòng). */
    public const CALENDAR_LUNAR = [
        [23, 12, 'Ông Công ông Táo', '🐟', -1],
        [15, 1, 'Rằm tháng Giêng', '🌕', 0],
        [5, 5, 'Tết Đoan Ngọ', '🍑', 0],
        [15, 7, 'Lễ Vu Lan', '🪷', 0],
    ];

    /**
     * Các ngày lễ / sự kiện marketing trong khoảng [$from, $to] để hiển thị trên lịch nội dung.
     *
     * @return list<array{date: string, key: string, name: string, icon: string}>
     */
    public static function eventsBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        $from = CarbonImmutable::parse($from->format('Y-m-d'), 'Asia/Ho_Chi_Minh');
        $to = CarbonImmutable::parse($to->format('Y-m-d'), 'Asia/Ho_Chi_Minh');
        $out = [];
        foreach ([$from, $to] as $anchor) {
            foreach (self::windows($anchor) as $key => $list) {
                foreach ($list as $w) {
                    $d = $w['on']->format('Y-m-d');
                    $out[$key.$d] = ['date' => $d, 'key' => $key, 'name' => $w['label'] ?? self::EVENTS[$key][0], 'icon' => self::EVENTS[$key][1]];
                }
            }
            foreach ([$anchor->year - 1, $anchor->year, $anchor->year + 1] as $y) {
                foreach (self::CALENDAR_LUNAR as [$day, $month, $name, $icon, $yearOffset]) {
                    $d = LunarCalendar::toSolar($day, $month, $y + $yearOffset + ($yearOffset < 0 ? 1 : 0))->format('Y-m-d');
                    $out['lunar'.$name.$d] = ['date' => $d, 'key' => 'lunar', 'name' => $name, 'icon' => $icon];
                }
            }
        }
        $out = array_filter($out, fn ($e) => $e['date'] >= $from->format('Y-m-d') && $e['date'] <= $to->format('Y-m-d'));
        usort($out, fn ($a, $b) => [$a['date'], $a['name']] <=> [$b['date'], $b['name']]);

        return array_values($out);
    }

    /** Mùa theo khí hậu miền Bắc: xuân 2–4, hè 5–7, thu 8–10, đông 11–1. */
    public static function season(CarbonInterface $day): string
    {
        return match (true) {
            $day->month >= 2 && $day->month <= 4 => 'spring',
            $day->month >= 5 && $day->month <= 7 => 'summer',
            $day->month >= 8 && $day->month <= 10 => 'autumn',
            default => 'winter',
        };
    }

    private static function greeting(string $key, int $year): string
    {
        return match ($key) {
            'tet' => 'CHÚC MỪNG NĂM MỚI',
            'new_year' => "HAPPY NEW YEAR {$year}",
            'year_end_party' => "YEAR END PARTY {$year}",
            'christmas' => 'MERRY CHRISTMAS',
            'mid_autumn' => 'TRUNG THU ĐOÀN VIÊN',
            'hung_kings' => 'GIỖ TỔ HÙNG VƯƠNG 10/3',
            'reunification' => 'MỪNG 30/4 – 1/5',
            'national_day' => 'MỪNG QUỐC KHÁNH 2/9',
            'valentine' => 'HAPPY VALENTINE',
            'women_day' => 'MỪNG NGÀY 8/3',
            'vn_women_day' => 'MỪNG NGÀY 20/10',
            'children_day' => 'HAPPY CHILDREN DAY',
            'teachers_day' => 'TRI ÂN THẦY CÔ 20/11',
            'halloween' => 'HAPPY HALLOWEEN',
            'mega_sale' => 'MEGA SALE',
            'spring' => 'XUÂN SANG RỘN RÀNG',
            'summer' => 'SUMMER VIBES',
            'autumn' => 'THU VỀ DỊU DÀNG',
            default => 'ĐÔNG ẤM ÁP',
        };
    }

    /**
     * Khoảng ngày trang trí của từng dịp, xét năm trước / năm nay / năm sau để bắt được dịp vắt qua năm.
     *
     * @return array<string, list<array{start:CarbonImmutable,end:CarbonImmutable,on:CarbonImmutable}>>
     */
    private static function windows(CarbonImmutable $day): array
    {
        $w = [];
        $add = function (string $key, CarbonImmutable $on, int $before, int $after, ?string $label = null) use (&$w) {
            $w[$key][] = ['start' => $on->subDays($before), 'end' => $on->addDays($after), 'on' => $on, 'label' => $label];
        };
        $date = fn (int $y, int $m, int $d) => CarbonImmutable::create($y, $m, $d, 0, 0, 0, 'Asia/Ho_Chi_Minh');

        foreach ([$day->year - 1, $day->year, $day->year + 1] as $y) {
            $add('tet', LunarCalendar::toSolar(1, 1, $y), 9, 9);              // từ ông Công ông Táo tới mùng 10
            $add('new_year', $date($y, 1, 1), 3, 2);                           // 29/12 – 3/1
            // Tiệc tất niên: từ 4/1 tới trước đợt trang trí Tết Nguyên Đán (Tết − 10 ngày);
            // ngày gợi ý trên lịch = thứ Sáu cuối cùng trong khoảng đó (các công ty hay tổ chức tối thứ Sáu)
            $yepStart = $date($y, 1, 4);
            $yepEnd = LunarCalendar::toSolar(1, 1, $y)->subDays(10);
            if ($yepEnd->greaterThanOrEqualTo($yepStart)) {
                $friday = $yepEnd->isFriday() ? $yepEnd : $yepEnd->previous(CarbonInterface::FRIDAY);
                $w['year_end_party'][] = ['start' => $yepStart, 'end' => $yepEnd, 'on' => $friday->greaterThanOrEqualTo($yepStart) ? $friday : $yepEnd, 'label' => null];
            }
            $add('christmas', $date($y, 12, 25), 24, 1);                       // cả tháng 12 tới 26/12
            $add('mid_autumn', LunarCalendar::toSolar(15, 8, $y), 10, 1);
            $add('hung_kings', LunarCalendar::toSolar(10, 3, $y), 2, 0);
            $add('reunification', $date($y, 4, 30), 3, 1);                     // 27/4 – 1/5
            $add('national_day', $date($y, 9, 2), 3, 0);                       // 30/8 – 2/9
            $add('valentine', $date($y, 2, 14), 3, 0);
            $add('women_day', $date($y, 3, 8), 3, 0);
            $add('vn_women_day', $date($y, 10, 20), 3, 0);
            $add('children_day', $date($y, 6, 1), 3, 0);
            $add('teachers_day', $date($y, 11, 20), 3, 0);
            $add('halloween', $date($y, 10, 31), 7, 0);
            foreach ([[9, 9], [10, 10], [11, 11], [12, 12]] as [$m, $d]) {      // ngày đôi sàn TMĐT 9.9 – 12.12
                $add('mega_sale', $date($y, $m, $d), 1, 0, "Sale {$m}.{$d}");
            }
            $add('mega_sale', $date($y, 11, 1)->modify('fourth friday of november'), 3, 0, 'Black Friday');
        }

        return $w;
    }

    /** Dịp lễ sắp tới gần nhất (chưa bắt đầu) để gợi ý chuẩn bị chiến dịch. */
    private static function next(CarbonImmutable $day, array $windows): ?array
    {
        $best = null;
        foreach ($windows as $key => $list) {
            foreach ($list as $w) {
                if ($w['on']->greaterThan($day) && $w['start']->greaterThan($day) && ($best === null || $w['on']->lessThan($best['on']))) {
                    $best = ['key' => $key, 'on' => $w['on'], 'label' => $w['label']];
                }
            }
        }

        return $best === null ? null : [
            'key' => $best['key'],
            'name' => $best['label'] ?? self::EVENTS[$best['key']][0],
            'icon' => self::EVENTS[$best['key']][1],
            'date' => $best['on']->format('d/m/Y'),
            'days' => (int) $day->diffInDays($best['on']),
        ];
    }
}
