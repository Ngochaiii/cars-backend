<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use Tests\TestCase;

/**
 * Bản ghi xoá mềm vẫn giữ slug trong chỉ mục unique của database. Nếu phép
 * dò slug trùng bỏ qua chúng thì tạo lại bản ghi cùng tiêu đề sẽ vỡ 1062 —
 * đúng lỗi gặp khi xoá bài nháp AI rồi tạo lại cùng tiêu đề.
 */
class SlugUniquenessTest extends TestCase
{
    public function test_bai_da_xoa_van_giu_slug_nen_bai_moi_phai_doi_duoi(): void
    {
        $cu = Post::create(['title' => 'VF 7 thiết kế tương lai', 'status' => 'draft']);
        $this->assertSame('vf-7-thiet-ke-tuong-lai', $cu->slug);
        $cu->delete();

        $moi = Post::create(['title' => 'VF 7 thiết kế tương lai', 'status' => 'draft']);

        $this->assertSame('vf-7-thiet-ke-tuong-lai-2', $moi->slug);
    }

    public function test_dong_xe_da_xoa_cung_giu_slug(): void
    {
        Product::create(['name' => 'VinFast VF 7', 'status' => 'published'])->delete();

        $moi = Product::create(['name' => 'VinFast VF 7', 'status' => 'published']);

        $this->assertSame('vinfast-vf-7-2', $moi->slug);
    }

    public function test_trang_tinh_da_xoa_cung_giu_slug(): void
    {
        Page::create(['title' => 'Giới thiệu đại lý', 'status' => 'published'])->delete();

        $moi = Page::create(['title' => 'Giới thiệu đại lý', 'status' => 'published']);

        $this->assertSame('gioi-thieu-dai-ly-2', $moi->slug);
    }

    public function test_nhieu_ban_ghi_da_xoa_thi_dem_tiep_khong_vap(): void
    {
        Post::create(['title' => 'Tin nội bộ', 'status' => 'draft'])->delete();
        Post::create(['title' => 'Tin nội bộ', 'status' => 'draft'])->delete();

        $moi = Post::create(['title' => 'Tin nội bộ', 'status' => 'draft']);

        $this->assertSame('tin-noi-bo-3', $moi->slug);
    }

    public function test_tu_doi_slug_cua_chinh_minh_thi_khong_bi_tinh_la_trung(): void
    {
        $post = Post::create(['title' => 'Bài giữ nguyên slug', 'status' => 'draft']);

        $post->update(['title' => 'Đổi tiêu đề nhưng giữ slug']);

        $this->assertSame('bai-giu-nguyen-slug', $post->fresh()->slug);
    }
}
