<?php

namespace Tests\Feature;

use App\Models\KnowledgeDoc;
use App\Models\Organization;
use App\Models\VideoProject;
use App\Services\Studio\ScriptPrompt;
use App\Support\Knowledge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\SetsUpOrganization;
use Tests\TestCase;

class KnowledgeBaseTest extends TestCase
{
    use RefreshDatabase, SetsUpOrganization;

    private function doc(array $attrs): KnowledgeDoc
    {
        return KnowledgeDoc::withoutGlobalScopes()->create($attrs + [
            'organization_id' => $this->org->id, 'category' => 'other', 'is_active' => true,
        ]);
    }

    public function test_picks_relevant_documents_by_keywords(): void
    {
        $this->setUpOrganization();
        $ship = $this->doc(['title' => 'Chính sách giao hàng', 'tags' => ['giao hàng', 'ship'], 'content' => "Miễn phí giao hàng nội thành cho đơn từ 200.000đ.\nGiao trong 2 giờ."]);
        $coffee = $this->doc(['title' => 'Cà phê sữa đá Góc Phố', 'category' => 'product', 'content' => 'Cà phê phin Robusta, sữa đặc, giá 29.000đ.']);
        $this->doc(['title' => 'Tuyển dụng', 'content' => 'Tuyển nhân viên pha chế.']);
        $this->doc(['title' => 'Cà phê muối (ngừng bán)', 'content' => 'Cà phê muối.', 'is_active' => false]);
        $always = $this->doc(['title' => 'Giờ mở cửa', 'content' => 'Mở cửa 7h–22h hằng ngày.', 'always_include' => true]);

        $ids = Knowledge::relevant($this->org->id, 'Video quảng cáo cà phê sữa đá buổi sáng')->pluck('doc.id')->all();
        $this->assertSame($always->id, $ids[0]); // tài liệu "luôn gửi kèm" đứng đầu
        $this->assertContains($coffee->id, $ids);
        $this->assertNotContains($ship->id, $ids);
        $this->assertCount(2, $ids); // không lấy tài liệu không liên quan / đang tắt

        // Không khớp nửa từ: "an" không khớp "giao hàng"
        $this->assertSame([$always->id], Knowledge::relevant($this->org->id, 'an')->pluck('doc.id')->all());

        // Tổ chức khác không thấy tài liệu
        $other = Organization::create(['name' => 'Khác']);
        $this->assertTrue(Knowledge::relevant($other->id, 'cà phê sữa đá')->isEmpty());
    }

    public function test_long_document_is_trimmed_to_relevant_paragraphs(): void
    {
        $lines = array_map(fn ($i) => "Đoạn {$i}: nội dung chung chung không liên quan ".str_repeat('lorem ipsum ', 20), range(1, 40));
        $lines[30] = 'Chính sách đổi trả: đổi trả miễn phí trong 30 ngày nếu lỗi do nhà sản xuất.';
        $excerpt = Knowledge::excerpt(implode("\n", $lines), Knowledge::terms('đổi trả 30 ngày'), 800);

        $this->assertLessThanOrEqual(805, mb_strlen($excerpt));
        $this->assertStringContainsString('đổi trả miễn phí trong 30 ngày', $excerpt);
    }

    public function test_script_prompt_includes_knowledge_and_counts_usage(): void
    {
        $this->setUpOrganization();
        $doc = $this->doc(['title' => 'Bánh mì Hội An', 'content' => 'Bánh mì nướng than, pate nhà làm, giá 25.000đ.']);
        $video = VideoProject::withoutGlobalScopes()->create([
            'organization_id' => $this->org->id, 'title' => 'Bánh mì Hội An buổi sáng', 'brief' => 'Quảng cáo bánh mì', 'duration_seconds' => 30,
        ]);

        $prompt = ScriptPrompt::prompt($video, null, null);
        $this->assertStringContainsString('<knowledge>', $prompt);
        $this->assertStringContainsString('pate nhà làm', $prompt);
        $this->assertSame(1, $doc->fresh()->used_count);
    }

    public function test_manage_permissions_upload_and_try_search(): void
    {
        $this->setUpOrganization();
        $file = UploadedFile::fake()->createWithContent('faq.txt', "\xEF\xBB\xBFHỏi: Có giao hàng tỉnh không?\nĐáp: Có, 2–4 ngày.");

        $this->actingAs($this->users['marketer'])->post('/knowledge', ['title' => 'FAQ', 'category' => 'faq', 'content' => 'x'])->assertForbidden();
        $this->actingAs($this->users['manager'])->post('/knowledge', [
            'title' => 'FAQ giao hàng', 'category' => 'faq', 'tags' => 'giao hàng, tỉnh', 'file' => $file, 'is_active' => '1',
        ])->assertRedirect('/knowledge');

        $doc = KnowledgeDoc::withoutGlobalScopes()->firstOrFail();
        $this->assertSame('faq.txt', $doc->source_name);
        $this->assertStringStartsWith('Hỏi: Có giao hàng tỉnh', $doc->content); // đã bỏ BOM
        $this->assertSame(['giao hàng', 'tỉnh'], $doc->tags);

        // Thiếu cả nội dung lẫn file
        $this->actingAs($this->users['manager'])->post('/knowledge', ['title' => 'Rỗng', 'category' => 'faq'])->assertSessionHasErrors('content');
        // Chỉ nhận file chữ
        $this->actingAs($this->users['manager'])->post('/knowledge', ['title' => 'PDF', 'category' => 'faq', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])->assertSessionHasErrors('file');

        $this->actingAs($this->users['manager'])->get('/knowledge')->assertOk()->assertSee('Thêm vào kho');
        // Ai cũng xem và thử tra cứu được
        $this->actingAs($this->users['marketer'])->get('/knowledge?test='.urlencode('giao hàng đi tỉnh'))
            ->assertOk()->assertSee('FAQ giao hàng')->assertSee('Đoạn gửi cho AI');

        $this->actingAs($this->users['manager'])->put("/knowledge/{$doc->id}", ['title' => 'FAQ', 'category' => 'faq', 'content' => 'Mới'])->assertRedirect();
        $this->assertFalse($doc->fresh()->is_active);
        $this->actingAs($this->users['manager'])->delete("/knowledge/{$doc->id}")->assertRedirect();
        $this->assertSame(0, KnowledgeDoc::withoutGlobalScopes()->count());
    }
}
