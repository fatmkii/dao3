<?php

namespace Tests\Feature;

use App\Common\ResponseCode;
use App\Models\Forum;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ThreadPaginationTest extends TestCase
{
    use RefreshDatabase;

    private Thread $thread;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::factory()->create();
        $forum = Forum::create(['name' => '主题分页测试', 'description' => 'test']);
        $this->thread = new Thread;
        $this->thread->forceFill([
            'id' => 10001,
            'forum_id' => $forum->id,
            'title' => '末页测试',
            'created_binggan' => $user->binggan,
        ])->save();
        Sanctum::actingAs($user, ['normal']);
    }

    private function postRow(int $floor): array
    {
        return [
            'thread_id' => $this->thread->id,
            'forum_id' => $this->thread->forum_id,
            'created_binggan' => $this->thread->created_binggan,
            'floor' => $floor,
            'content' => "测试楼层 {$floor}",
            'created_at' => now(),
        ];
    }

    public function test_latest_reads_the_new_page_when_a_reply_crosses_the_page_boundary(): void
    {
        DB::table('posts_1')->insert(array_map($this->postRow(...), range(0, 199)));
        $url = '/api/threads/'.$this->thread->id;

        $this->getJson($url.'?page=latest')
            ->assertJsonPath('code', ResponseCode::SUCCESS)
            ->assertJsonPath('data.posts_data.currentPage', 1)
            ->assertJsonPath('data.posts_data.lastPage', 1)
            ->assertJsonPath('data.posts_data.data.199.floor', 199);

        DB::table('posts_1')->insert($this->postRow(200));

        $this->getJson($url.'?page=latest')
            ->assertJsonPath('code', ResponseCode::SUCCESS)
            ->assertJsonPath('data.posts_data.currentPage', 2)
            ->assertJsonPath('data.posts_data.lastPage', 2)
            ->assertJsonCount(2, 'data.posts_data.data')
            ->assertJsonPath('data.posts_data.data.0.floor', 0)
            ->assertJsonPath('data.posts_data.data.1.content', '测试楼层 200');

        $this->getJson($url.'?page=1')
            ->assertJsonPath('code', ResponseCode::SUCCESS)
            ->assertJsonPath('data.posts_data.currentPage', 1)
            ->assertJsonPath('data.posts_data.lastPage', 2)
            ->assertJsonCount(200, 'data.posts_data.data')
            ->assertJsonPath('data.posts_data.data.199.floor', 199);
    }

    public function test_latest_uses_the_existing_daily_clear_check(): void
    {
        $this->thread->forum->forceFill(['is_nissin' => 1])->save();
        $this->thread->forceFill(['has_nissined' => true])->save();

        $this->getJson('/api/threads/'.$this->thread->id.'?page=latest')
            ->assertJsonPath('code', ResponseCode::THREAD_WAS_NISSINED)
            ->assertJsonMissingPath('data.posts_data');
    }
}
