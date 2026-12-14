<?php

namespace Tests\Unit;

use App\Support\Hashtags;
use PHPUnit\Framework\TestCase;

class HashtagsTest extends TestCase
{
    /** AI hay viết sẵn hashtag trong caption: bài đăng không được lặp hashtag. */
    public function test_tags_already_in_caption_are_not_repeated(): void
    {
        $caption = "Cà phê sữa đá Góc Phố ☕\n\n#CaPheGocPho #CaPheSuaDa";

        $this->assertSame($caption, Hashtags::append($caption, ['#CaPheGocPho', '#capheSUAda']));
        $this->assertSame($caption."\n\n#TinhTao", Hashtags::append($caption, ['#CaPheGocPho', '#TinhTao']));
    }

    public function test_partial_matches_do_not_count_and_duplicates_are_dropped(): void
    {
        // "#CaPhe" nằm trong "#CaPheSuaDa" nhưng là hashtag khác
        $this->assertSame(['#CaPhe'], Hashtags::missing('Uống #CaPheSuaDa', ['#CaPhe', '#CaPheSuaDa']));
        $this->assertSame(['#A'], Hashtags::missing('', ['#A', ' #a ', '', null]));
        $this->assertSame('Chỉ có chữ', Hashtags::append('Chỉ có chữ', null));
    }
}
