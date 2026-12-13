<?php

namespace Tests\Unit;

use App\Support\LunarCalendar;
use App\Support\OfficeTheme;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OfficeThemeTest extends TestCase
{
    /** Ngày âm lịch Việt Nam đã biết (lịch Việt Nam, múi giờ +7). */
    public static function lunarDates(): array
    {
        return [
            'Tết Giáp Thìn' => [1, 1, 2024, '2024-02-10'],
            'Tết Ất Tỵ' => [1, 1, 2025, '2025-01-29'],
            'Tết Bính Ngọ' => [1, 1, 2026, '2026-02-17'],
            'Tết Đinh Mùi' => [1, 1, 2027, '2027-02-06'],
            'Giỗ Tổ 2024' => [10, 3, 2024, '2024-04-18'],
            'Giỗ Tổ 2025' => [10, 3, 2025, '2025-04-07'],
            'Trung Thu 2024' => [15, 8, 2024, '2024-09-17'],
            'Trung Thu 2025 (sau tháng 6 nhuận)' => [15, 8, 2025, '2025-10-06'],
            'Ông Táo 2025' => [23, 12, 2024, '2025-01-22'],
        ];
    }

    #[DataProvider('lunarDates')]
    public function test_lunar_to_solar(int $d, int $m, int $y, string $expected): void
    {
        $this->assertSame($expected, LunarCalendar::toSolar($d, $m, $y)->format('Y-m-d'));
    }

    public function test_can_chi(): void
    {
        $this->assertSame('Bính Ngọ', LunarCalendar::canChi(2026));
        $this->assertSame('Đinh Mùi', LunarCalendar::canChi(2027));
        $this->assertSame('Giáp Thìn', LunarCalendar::canChi(2024));
    }

    public static function themeDates(): array
    {
        return [
            ['2027-01-29', 'tet'],          // ông Công ông Táo Đinh Mùi
            ['2027-02-14', 'tet'],          // Valentine trùng Tết → ưu tiên Tết
            ['2026-12-31', 'new_year'],
            ['2027-01-02', 'new_year'],
            ['2027-01-04', 'year_end_party'],   // tất niên: sau Tết Dương lịch
            ['2027-01-27', 'year_end_party'],   // ngày cuối trước đợt trang trí Tết (Tết 6/2/2027 − 10)
            ['2027-01-28', 'tet'],
            ['2026-02-07', 'year_end_party'],
            ['2026-12-10', 'christmas'],
            ['2026-12-12', 'christmas'],    // 12.12 trùng Noel → ưu tiên Noel
            ['2026-09-20', 'mid_autumn'],
            ['2027-09-09', 'mid_autumn'],   // 9.9 trùng dịp Trung Thu 2027 → ưu tiên Trung Thu
            ['2026-09-09', 'mega_sale'],
            ['2026-04-25', 'hung_kings'],
            ['2026-04-30', 'reunification'],
            ['2026-09-02', 'national_day'],
            ['2026-03-08', 'women_day'],
            ['2026-06-01', 'children_day'],
            ['2026-10-20', 'vn_women_day'],
            ['2026-10-31', 'halloween'],
            ['2026-11-11', 'mega_sale'],
            ['2026-11-27', 'mega_sale'],    // Black Friday 2026
            ['2026-11-20', 'teachers_day'],
            ['2026-03-20', 'spring'],
            ['2026-06-15', 'summer'],
            ['2026-08-10', 'autumn'],
            ['2026-11-05', 'winter'],
        ];
    }

    #[DataProvider('themeDates')]
    public function test_theme_by_date(string $date, string $key): void
    {
        $this->assertSame($key, OfficeTheme::resolve(CarbonImmutable::parse($date))['key']);
    }

    public function test_tet_shows_new_lunar_year_and_greeting(): void
    {
        $t = OfficeTheme::resolve(CarbonImmutable::parse('2027-01-30'));
        $this->assertSame(2027, $t['year']);
        $this->assertSame('Đinh Mùi', $t['can_chi']);
        $this->assertSame('CHÚC MỪNG NĂM MỚI', $t['greeting']);
        $this->assertSame('15/02/2027', $t['until']);

        $ny = OfficeTheme::resolve(CarbonImmutable::parse('2026-12-30'));
        $this->assertSame('HAPPY NEW YEAR 2027', $ny['greeting']);
        $this->assertSame('BLACK FRIDAY', OfficeTheme::resolve(CarbonImmutable::parse('2026-11-27'))['greeting']);
    }

    public function test_next_event_and_preview(): void
    {
        $t = OfficeTheme::resolve(CarbonImmutable::parse('2026-12-30'));
        $this->assertSame('year_end_party', $t['next']['key']);   // tất niên 22/01 đến trước Tết
        $this->assertSame('22/01/2027', $t['next']['date']);
        $this->assertSame(23, $t['next']['days']);
        $this->assertSame('tet', OfficeTheme::resolve(CarbonImmutable::parse('2027-01-20'))['next']['key']);

        $p = OfficeTheme::resolve(CarbonImmutable::parse('2026-06-15'), 'mid_autumn');
        $this->assertSame('mid_autumn', $p['key']);
        $this->assertTrue($p['preview']);

        $bad = OfficeTheme::resolve(CarbonImmutable::parse('2026-06-15'), '<script>');
        $this->assertSame('summer', $bad['key']);
        $this->assertFalse($bad['preview']);
    }

    public function test_year_end_party_greeting_and_calendar(): void
    {
        $t = OfficeTheme::resolve(CarbonImmutable::parse('2027-01-15'));
        $this->assertSame('YEAR END PARTY 2026', $t['greeting']);   // tổng kết năm vừa qua
        $this->assertSame(2026, $t['year']);
        $this->assertArrayHasKey('year_end_party', OfficeTheme::options());

        $events = collect(OfficeTheme::eventsBetween(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-31')));
        $yep = $events->firstWhere('key', 'year_end_party');
        $this->assertNotNull($yep);
        $this->assertSame('2027-01-22', $yep['date']);               // thứ Sáu cuối cùng trước Tết − 10 ngày
    }
}
