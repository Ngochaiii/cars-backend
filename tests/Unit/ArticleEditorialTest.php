<?php

namespace Tests\Unit;

use App\Services\Articles\ArticleEditorial;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ArticleEditorialTest extends TestCase
{
    public function test_cleans_wrappers_without_damaging_tables_or_links(): void
    {
        $html = ArticleEditorial::clean("```html\n<!--x--><p><strong>&nbsp;</strong><br></p><p>Xe<br><br><a href=\"/vf-7\">VF 7</a></p><table><tr><td></td><td>7</td></tr></table>\n```");
        $this->assertSame('<p>Xe<br><a href="/vf-7">VF 7</a></p><table><tr><td></td><td>7</td></tr></table>', $html);
    }

    public function test_invalid_bytes_are_rejected_before_dom_parsing(): void
    {
        $this->expectException(RuntimeException::class);
        ArticleEditorial::clean("Xe\xFF");
    }

    public function test_flags_editorial_issues_across_fields(): void
    {
        $warnings = ArticleEditorial::warnings([
            'article_html' => '<p>## Xe **vượt trội**!!</p><p>So sÃ¡nh</p>',
            'seo_title' => 'Xe 稳定', 'meta_description' => 'Chắc chắn rồi!',
            'faq' => [['question' => 'Giá?', 'answer' => 'Hy vọng bài viết hữu ích.']],
        ]);
        foreach (['Markdown', 'vượt trội', 'dấu câu', 'mã hóa', '稳定', 'Mô tả SEO có lời thoại', 'FAQ 1 có lời thoại'] as $issue) {
            $this->assertStringContainsString($issue, implode("\n", $warnings));
        }
    }

    public function test_keeps_units_and_normal_editorial_language(): void
    {
        $this->assertSame([], ArticleEditorial::warnings([
            'article_html' => '<p>Dưới đây là bảng dự toán. Pin 60 kWh, 30 °C, 300 N·m, CO₂, 80% — <a href="/xe#gia">xem giá</a>.</p>',
            'seo_title' => 'VF 7', 'meta_description' => 'Khoang xe rộng rãi.',
        ]));
    }
}
