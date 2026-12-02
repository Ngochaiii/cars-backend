<?php

namespace Tests\Feature;

use App\Filament\Resources\Posts\Pages\ListPosts;
use App\Models\Post;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Bài xoá trong admin chỉ bị xoá mềm. Không nhìn thấy, không khôi phục và
 * không xoá hẳn được chính là cái bẫy làm slug bị chiếm mà không ai hiểu vì sao.
 */
class PostTrashTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'trash@test.local', 'password' => 'x']));
    }

    public function test_bai_da_xoa_chi_hien_khi_loc_thung_rac(): void
    {
        $con = Post::create(['title' => 'Bài còn', 'status' => 'draft']);
        $xoa = Post::create(['title' => 'Bài đã xoá', 'status' => 'draft']);
        $xoa->delete();

        Livewire::test(ListPosts::class)
            ->assertCanSeeTableRecords([$con])
            ->assertCanNotSeeTableRecords([$xoa])
            ->filterTable('trashed', false)
            ->assertCanSeeTableRecords([$xoa])
            ->assertCanNotSeeTableRecords([$con]);
    }

    public function test_khoi_phuc_dua_bai_tro_lai_danh_sach(): void
    {
        $post = Post::create(['title' => 'Bài cần khôi phục', 'status' => 'draft']);
        $post->delete();

        Livewire::test(ListPosts::class)
            ->filterTable('trashed', false)
            ->callAction(TestAction::make('restore')->table($post));

        $this->assertNull($post->fresh()->deleted_at);
    }

    public function test_xoa_vinh_vien_tra_lai_slug_cho_bai_moi(): void
    {
        $post = Post::create(['title' => 'VF 7 thiết kế tương lai', 'status' => 'draft']);
        $post->delete();

        Livewire::test(ListPosts::class)
            ->filterTable('trashed', false)
            ->callAction(TestAction::make('forceDelete')->table($post));

        $this->assertDatabaseMissing('posts', ['id' => $post->id]);
        $this->assertSame('vf-7-thiet-ke-tuong-lai', Post::create(['title' => 'VF 7 thiết kế tương lai', 'status' => 'draft'])->slug);
    }

    public function test_bai_chua_xoa_thi_khong_co_nut_khoi_phuc(): void
    {
        $post = Post::create(['title' => 'Bài bình thường', 'status' => 'draft']);

        Livewire::test(ListPosts::class)
            ->assertActionHidden(TestAction::make('restore')->table($post))
            ->assertActionHidden(TestAction::make('forceDelete')->table($post));
    }
}
