<?php

namespace App\Services\Articles;

use App\Models\ArticleGeneration;
use RuntimeException;

/**
 * Ném ra khi biên tập viên đã có đủ yêu cầu đang chạy. Trước đây chốt này âm
 * thầm trả về yêu cầu cũ, nên bấm tạo bài với tiêu đề mới thì màn hình vẫn báo
 * "Đang viết bài" trong khi tiêu đề đó chưa bao giờ được gửi đi.
 */
class ActiveRequestException extends RuntimeException
{
    /** @param  iterable<int, ArticleGeneration>  $active */
    public function __construct(public readonly iterable $active)
    {
        $titles = collect($active)
            ->map(fn (ArticleGeneration $generation): string => '«'.($generation->input['title'] ?? '—').'»')
            ->implode(', ');

        parent::__construct(
            'Bạn đang có yêu cầu chạy dở: '.$titles.'. '
            .'Hãy chờ các bài đó xong rồi gửi tiêu đề mới.',
        );
    }
}
