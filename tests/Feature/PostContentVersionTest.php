<?php

namespace Tests\Feature;

use App\Common\PostContent;
use App\Common\ResponseCode;
use App\Http\Middleware\ThrottlePost;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PostContentVersionTest extends TestCase
{
    use RefreshDatabase;

    private array $payload;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->withoutMiddleware([ThrottleRequests::class, ThrottlePost::class]);
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $forum = Forum::create(['name' => '测试', 'description' => '']);
        $thread = new Thread;
        $thread->forceFill([
            'id' => 20001, 'forum_id' => $forum->id, 'title' => '测试', 'created_binggan' => $user->binggan,
        ])->save();
        $this->payload = [
            'thread_id' => $thread->id, 'forum_id' => $forum->id,
            'binggan' => $user->binggan, 'content' => '[b]文字[/b]<b>文字</b>',
        ];
        Post::create([
            'thread_id' => $thread->id, 'forum_id' => $forum->id, 'created_binggan' => $user->binggan,
            'floor' => 0, 'content' => '<b>0楼</b>',
        ]);
    }

    public function test_legacy_submissions_are_text_before_cutoff_and_never_html(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(15, 59, 59));
        foreach ([[], ['content_version' => 1]] as $version) {
            $this->postJson('/api/posts/create', $this->payload + $version)->assertJsonPath('code', 200);
        }
        foreach ([0, '0', 3, null, true, [2]] as $invalid) {
            $this->postJson('/api/posts/create', $this->payload + ['content_version' => $invalid])
                ->assertJsonPath('code', ResponseCode::PARAM_FAILED);
        }
        $this->assertSame([0, 1, 1], DB::table('posts_2')->orderBy('floor')->pluck('content_version')->all());
        $this->assertDatabaseCount('posts_1', 0);
    }

    public function test_cutoff_and_all_read_paths(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(16, 0, 0));
        foreach (['posts/create', 'hongbao/store', 'hongbao_post/store'] as $endpoint) {
            foreach ([[], ['content_version' => 1]] as $version) {
                $this->postJson('/api/'.$endpoint, $this->payload + $version + [
                    'hongbao_id' => 1, 'hongbao_post_id' => 1, 'hongbao_key_word' => 'test',
                ])->assertJsonPath('code', ResponseCode::PARAM_FAILED);
            }
        }
        $id = $this->postJson('/api/posts/create', $this->payload + ['content_version' => 2, 'floor' => 0])
            ->assertJsonPath('code', 200)->json('data.post_id');
        $this->assertDatabaseCount('posts_2', 2);
        $this->getJson('/api/threads/20001')->assertJsonPath('data.posts_data.data.0.content_version', 0)
            ->assertJsonPath('data.posts_data.data.1.content_version', 2);
        $this->getJson("/api/posts/$id?thread_id=20001")->assertJsonPath('data.content_version', 2)
            ->assertJsonPath('data.floor', 1)->assertJsonPath('data.content', $this->payload['content']);
        $this->getJson("/api/posts/batch?thread_id=20001&post_ids[]=$id")->assertJsonPath('data.0.content_version', 2);
    }

    public function test_reward_preserves_message_bbcode_but_escapes_the_floor_reference(): void
    {
        $sender = User::factory()->create(['coin' => 10000]);
        Sanctum::actingAs($sender);
        $message = '[b]谢谢[/b][img]https://cdn.test/reward.png[/img]<i>原文</i>';
        $this->postJson('/api/user/reward', [
            'binggan' => $sender->binggan, 'forum_id' => $this->payload['forum_id'],
            'thread_id' => 20001, 'post_id' => Post::suffix(2)->where('floor', 0)->firstOrFail()->id,
            'post_floor_message' => '@№0 [/quote]', 'coin' => 100, 'content' => $message,
        ])->assertJsonPath('code', ResponseCode::SUCCESS);

        $post = Post::suffix(2)->where('floor', 1)->firstOrFail();
        $this->assertSame(PostContent::BBCODE, $post->content_version);
        $this->assertSame('[quote]@№0 \[/quote\][/quote]'."\n我为你打赏了100块奥利奥\n——".$message, $post->content);
    }

    public function test_system_messages_escape_bbcode_and_raw_inserts_default_to_text(): void
    {
        $this->postJson('/api/posts/create_roll', $this->payload + [
            'roll_name' => '[b]测试[/b]', 'roll_range' => 1, 'roll_num' => 1,
        ])->assertJsonPath('code', 200);
        $post = Post::suffix(2)->where('floor', 1)->firstOrFail();
        $this->assertSame(PostContent::BBCODE, $post->content_version);
        $this->assertStringContainsString('\[b\]测试\[/b\]', $post->content);
        DB::table('posts_1')->insert([
            'thread_id' => 10001, 'forum_id' => $this->payload['forum_id'], 'floor' => 1, 'content' => 'text',
            'created_binggan' => $this->payload['binggan'],
        ]);
        $this->assertSame(1, DB::table('posts_1')->value('content_version'));
    }
}
