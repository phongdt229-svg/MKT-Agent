<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/**
 * Đổi ngày âm lịch Việt Nam → dương lịch (thuật toán thiên văn của Hồ Ngọc Đức, múi giờ +7).
 * Dùng múi giờ +7 nên kết quả theo lịch Việt Nam (có năm lệch 1 ngày/1 tháng so với lịch Trung Quốc).
 */
final class LunarCalendar
{
    private const TZ = 7.0;

    private const CAN = ['Canh', 'Tân', 'Nhâm', 'Quý', 'Giáp', 'Ất', 'Bính', 'Đinh', 'Mậu', 'Kỷ'];

    private const CHI = ['Thân', 'Dậu', 'Tuất', 'Hợi', 'Tý', 'Sửu', 'Dần', 'Mão', 'Thìn', 'Tỵ', 'Ngọ', 'Mùi'];

    /** Ngày dương lịch của ngày âm $day/$month năm âm $year (tháng thường, không nhuận). */
    public static function toSolar(int $day, int $month, int $year): CarbonImmutable
    {
        if ($month < 11) {
            $a11 = self::lunarMonth11($year - 1);
            $b11 = self::lunarMonth11($year);
        } else {
            $a11 = self::lunarMonth11($year);
            $b11 = self::lunarMonth11($year + 1);
        }
        $k = (int) floor(0.5 + ($a11 - 2415021.076998695) / 29.530588853);
        $off = $month - 11;
        if ($off < 0) {
            $off += 12;
        }
        if ($b11 - $a11 > 365) { // năm có tháng nhuận
            $leapOff = self::leapMonthOffset($a11);
            if ($off >= $leapOff) {
                $off++;
            }
        }
        [$d, $m, $y] = self::jdToDate(self::newMoonDay($k + $off) + $day - 1);

        return CarbonImmutable::create($y, $m, $d, 0, 0, 0, 'Asia/Ho_Chi_Minh');
    }

    /** Tên năm can chi, ví dụ 2026 → "Bính Ngọ". */
    public static function canChi(int $year): string
    {
        return self::CAN[$year % 10].' '.self::CHI[$year % 12];
    }

    private static function jdFromDate(int $dd, int $mm, int $yy): int
    {
        $a = intdiv(14 - $mm, 12);
        $y = $yy + 4800 - $a;
        $m = $mm + 12 * $a - 3;

        return $dd + intdiv(153 * $m + 2, 5) + 365 * $y + intdiv($y, 4) - intdiv($y, 100) + intdiv($y, 400) - 32045;
    }

    /** @return array{int,int,int} [ngày, tháng, năm] */
    private static function jdToDate(int $jd): array
    {
        $a = $jd + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv($b * 146097, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);

        return [$e - intdiv(153 * $m + 2, 5) + 1, $m + 3 - 12 * intdiv($m, 10), $b * 100 + $d - 4800 + intdiv($m, 10)];
    }

    private static function newMoon(int $k): float
    {
        $T = $k / 1236.85;
        $T2 = $T * $T;
        $T3 = $T2 * $T;
        $dr = M_PI / 180;
        $jd1 = 2415020.75933 + 29.53058868 * $k + 0.0001178 * $T2 - 0.000000155 * $T3
            + 0.00033 * sin((166.56 + 132.87 * $T - 0.009173 * $T2) * $dr);
        $M = 359.2242 + 29.10535608 * $k - 0.0000333 * $T2 - 0.00000347 * $T3;
        $Mpr = 306.0253 + 385.81691806 * $k + 0.0107306 * $T2 + 0.00001236 * $T3;
        $F = 21.2964 + 390.67050646 * $k - 0.0016528 * $T2 - 0.00000239 * $T3;
        $c1 = (0.1734 - 0.000393 * $T) * sin($M * $dr) + 0.0021 * sin(2 * $dr * $M)
            - 0.4068 * sin($Mpr * $dr) + 0.0161 * sin($dr * 2 * $Mpr)
            - 0.0004 * sin($dr * 3 * $Mpr)
            + 0.0104 * sin($dr * 2 * $F) - 0.0051 * sin($dr * ($M + $Mpr))
            - 0.0074 * sin($dr * ($M - $Mpr)) + 0.0004 * sin($dr * (2 * $F + $M))
            - 0.0004 * sin($dr * (2 * $F - $M)) - 0.0006 * sin($dr * (2 * $F + $Mpr))
            + 0.0010 * sin($dr * (2 * $F - $Mpr)) + 0.0005 * sin($dr * (2 * $Mpr + $M));
        $deltat = $T < -11
            ? 0.001 + 0.000839 * $T + 0.0002261 * $T2 - 0.00000845 * $T3 - 0.000000081 * $T * $T3
            : -0.000278 + 0.000265 * $T + 0.000262 * $T2;

        return $jd1 + $c1 - $deltat;
    }

    private static function newMoonDay(int $k): int
    {
        return (int) floor(self::newMoon($k) + 0.5 + self::TZ / 24);
    }

    /** Kinh độ mặt trời chia 12 cung (0..11) tại đầu ngày Julius $jdn. */
    private static function sunLongitude(int $jdn): int
    {
        $T = ($jdn - 0.5 - self::TZ / 24 - 2451545.0) / 36525;
        $T2 = $T * $T;
        $dr = M_PI / 180;
        $M = 357.52910 + 35999.05030 * $T - 0.0001559 * $T2 - 0.00000048 * $T * $T2;
        $L0 = 280.46645 + 36000.76983 * $T + 0.0003032 * $T2;
        $DL = (1.914600 - 0.004817 * $T - 0.000014 * $T2) * sin($dr * $M)
            + (0.019993 - 0.000101 * $T) * sin($dr * 2 * $M) + 0.000290 * sin($dr * 3 * $M);
        $L = ($L0 + $DL) * $dr;
        $L -= M_PI * 2 * floor($L / (M_PI * 2));

        return (int) floor($L / M_PI * 6);
    }

    /** Ngày bắt đầu tháng 11 âm lịch của năm $yy. */
    private static function lunarMonth11(int $yy): int
    {
        $off = self::jdFromDate(31, 12, $yy) - 2415021;
        $k = (int) floor($off / 29.530588853);
        $nm = self::newMoonDay($k);

        return self::sunLongitude($nm) >= 9 ? self::newMoonDay($k - 1) : $nm;
    }

    private static function leapMonthOffset(int $a11): int
    {
        $k = (int) floor(($a11 - 2415021.076998695) / 29.530588853 + 0.5);
        $i = 1;
        $arc = self::sunLongitude(self::newMoonDay($k + $i));
        do {
            $last = $arc;
            $i++;
            $arc = self::sunLongitude(self::newMoonDay($k + $i));
        } while ($arc !== $last && $i < 14);

        return $i - 1;
    }
}
