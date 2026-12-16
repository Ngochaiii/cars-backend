<?php

namespace App\Services\Articles;

use App\Support\RichText;
use RuntimeException;

final class ArticleEditorial
{
    public static function clean(string $html): string
    {
        if (! mb_check_encoding($html, 'UTF-8')) {
            throw new RuntimeException('Thân bài sai mã hóa UTF-8. Vui lòng tạo lại bài.');
        }

        $html = preg_replace('/\A\s*```(?:html)?\s*(.*?)\s*```\s*\z/isu', '$1', $html) ?? $html;
        $html = preg_replace('~<!--.*?-->~s', '', $html) ?? $html;
        $html = RichText::clean($html);
        $html = preg_replace('~(?:<br>\s*){2,}~iu', '<br>', $html) ?? $html;
        // Gỡ từ trong ra ngoài, giữ ô bảng rỗng để không lệch cột.
        do {
            $before = $html;
            $html = preg_replace('~<(p|h[2-4]|strong|em|b|i|li|ul|ol|blockquote)>(?:\s|&nbsp;|<br>|\x{200B})*</\1>~iu', '', $html) ?? $html;
        } while ($before !== $html);

        return trim($html);
    }

    /** @return list<string> */
    public static function warnings(array $result): array
    {
        $body = preg_replace('~</(?:p|h[2-4]|li|td|th)>|<br>~i', "\n", $result['article_html']);
        $fields = ['Thân bài' => strip_tags($body), 'Tóm tắt' => $result['excerpt'] ?? '',
            'Tiêu đề SEO' => $result['seo_title'], 'Mô tả SEO' => $result['meta_description']];
        foreach ($result['faq'] ?? [] as $i => $item) {
            $fields['FAQ '.($i + 1)] = $item['question']."\n".$item['answer'];
        }

        $warnings = [];
        foreach ($fields as $label => $value) {
            $text = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/�|Ã[\x{80}-\x{BF}]|Ä‘|á[»º]|â€|\x{FEFF}/u', $text)) {
                $warnings[] = "$label có dấu hiệu lỗi mã hóa tiếng Việt.";
            }
            if (preg_match('/[\p{sc=Han}\p{sc=Hiragana}\p{sc=Katakana}\p{sc=Hangul}\p{sc=Thai}\p{sc=Arabic}\p{sc=Cyrillic}]+/u', $text, $match)) {
                $warnings[] = "$label có chữ khác hệ Latin, kiểm tra tên riêng hoặc lỗi lẫn ngôn ngữ: ".mb_substr($match[0], 0, 30);
            }
            if (preg_match('/\*\*|^\h*#{1,6}\h|\[[^\]]+\]\(|```|~~.+?~~/mu', $text)) {
                $warnings[] = "$label có dấu hiệu sót Markdown. Chuyển sang định dạng của trình soạn thảo.";
            }
            if (preg_match('/chắc chắn rồi|dưới đây là bài viết|hy vọng bài viết|hãy nhắn cho tôi|tôi có thể giúp bạn/iu', $text, $match)) {
                $warnings[] = "$label có lời thoại chatbot, kiểm tra cụm “$match[0]”.";
            }
            if (str_contains($text, '!!') || substr_count($text, '!') >= 3 || substr_count($text, '—') >= 4 || preg_match_all('/“[^”]+”|"[^"]+"/u', $text) >= 4) {
                $warnings[] = "$label dùng nhiều dấu câu nhấn mạnh. Kiểm tra giọng quảng cáo.";
            }
            if (preg_match_all('/trong bối cảnh hiện nay|không thể phủ nhận|đóng vai trò then chốt|vượt trội|hoàn toàn phù hợp|hoàn hảo|đảm bảo khả năng giữ giá|vượt cấp|(?:hỗ trợ|tư vấn) (?:chu đáo|tận tình|chi tiết) nhất/iu', $text, $matches)) {
                $warnings[] = "$label có cụm từ cần xem lại: ".implode(', ', array_unique($matches[0])).'. Nêu điều kiện, tiêu chí và căn cứ cụ thể hoặc bỏ lời quảng cáo.';
            }
        }

        return $warnings;
    }
}
