<?php

namespace Tests\Feature;

use App\Common\ResponseCode;
use App\Jobs\ProcessAdminActive;
use App\Models\Accuse;
use App\Models\Admin;
use App\Models\Forum;
use App\Models\Loudspeaker;
use App\Models\MobileSession;
use App\Models\Post;
use App\Models\Thread;
use App\Models\User;
use App\Services\MobileSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Redis;
use Laravel\Sanctum\Sanctum;
use ReflectionProperty;
use Tests\TestCase;

class AccuseTest extends TestCase
{
    use RefreshDatabase;

    private Forum $forum;
    private Thread $thread;
    private Post $post;
    private User $reporter;
    private User $target;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake([ProcessAdminActive::class]);

        $this->reporter = User::factory()->create(['binggan' => 'reporter_binggan']);
        $this->target = User::factory()->create(['binggan' => 'target_binggan']);
        Redis::del($this->deletedPostPenaltyKey($this->target));

        $this->forum = Forum::create([
            'name' => '测试板块',
            'description' => 'test forum',
            'status' => 1,
            'accessible_coin' => 0,
        ]);

        $this->thread = new Thread();
        $this->thread->forum_id = $this->forum->id;
        $this->thread->title = '测试主题';
        $this->thread->sub_title = '[测试]';
        $this->thread->is_delay = 0;
        $this->thread->is_deleted = 0;
        $this->thread->is_private = false;
        $this->thread->locked_by_coin = 0;
        $this->thread->created_binggan = $this->target->binggan;
        $this->thread->save();

        $this->post = Post::withoutEvents(fn () => Post::create([
            'forum_id' => $this->forum->id,
            'thread_id' => $this->thread->id,
            'content' => '被举报回复内容',
            'created_binggan' => $this->target->binggan,
        ]));
    }

    public function test_pending_reports_move_with_the_thread(): void
    {
        $this->createAccuseForPost($this->post);
        $forum = $this->forum->replicate();
        $forum->name = '新板块';
        $forum->save();
        $this->browser(User::factory()->admin()->create())->postJson('/api/admin/transfer_thread', [
            'thread_id' => $this->thread->id, 'forum_id' => $forum->id, 'nissin_clear' => false,
        ])->assertJsonPath('code', ResponseCode::SUCCESS);
        $this->assertSame($forum->id, Accuse::sole()->forum_id);
    }

    public function test_user_can_create_accuse_and_list_is_anonymous(): void
    {
        Sanctum::actingAs($this->reporter);

        $response = $this->postJson('/api/accuses', $this->payload());

        $response->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'thread_id' => $this->thread->id,
                'post_id' => $this->post->id,
                'status' => 'pending',
            ],
        ]);

        $this->assertSame($this->target->id, Accuse::first()->target_user_id);

        $list = $this->getJson('/api/accuses')->json('data.data.0');

        $this->assertArrayNotHasKey('handled_by', $list);
        $this->assertArrayNotHasKey('handle_action', $list);
        $this->assertArrayNotHasKey('handle_note', $list);
        $this->assertNull($list['target_recent_count']);
        $this->assertNull($list['target_deleted_post_penalty_count']);
        $this->assertNull($list['reasons'][0]['reporter_recent_count']);
        $this->assertStringNotContainsString($this->reporter->binggan, json_encode($list));
        $this->assertStringNotContainsString($this->target->binggan, json_encode($list));
    }

    public function test_banned_user_cannot_create_accuse(): void
    {
        $this->reporter->forceFill(['is_banned' => true])->save();
        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', $this->payload())
            ->assertJson(['code' => ResponseCode::USER_BANNED]);

        $this->assertDatabaseCount('accuses', 0);
        $this->assertDatabaseCount('accuse_reasons', 0);
    }

    public function test_locked_user_cannot_create_accuse(): void
    {
        $this->reporter->forceFill(['locked_until' => now()->addHour()])->save();
        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', $this->payload())
            ->assertJson(['code' => ResponseCode::USER_LOCKED]);

        $this->assertDatabaseCount('accuses', 0);
        $this->assertDatabaseCount('accuse_reasons', 0);
    }

    public function test_user_can_accuse_self_deleted_post(): void
    {
        $this->post->is_deleted = 1;
        $this->post->save();

        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', $this->payload())->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'thread_id' => $this->thread->id,
                'post_id' => $this->post->id,
                'status' => 'pending',
            ],
        ]);
    }

    public function test_user_cannot_accuse_admin_deleted_post(): void
    {
        $this->post->is_deleted = 2;
        $this->post->save();

        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', $this->payload())
            ->assertJson(['code' => ResponseCode::POST_NOT_FOUND]);
    }

    public function test_user_cannot_accuse_post_in_deleted_thread(): void
    {
        $this->thread->is_deleted = 1;
        $this->thread->save();

        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', $this->payload())
            ->assertJson(['code' => ResponseCode::THREAD_NOT_FOUND]);
    }

    public function test_index_accepts_numeric_pending_only_query(): void
    {
        Sanctum::actingAs($this->reporter);

        $this->getJson('/api/accuses?page=1&pending_only=0')
            ->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->getJson('/api/accuses?page=1&pending_only=1')
            ->assertJson(['code' => ResponseCode::SUCCESS]);
    }

    public function test_same_user_cannot_accuse_same_post_twice(): void
    {
        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::USER_CANNOT]);

        $this->assertSame(1, Accuse::count());
        $this->assertSame(1, Accuse::first()->reasons()->count());
    }

    public function test_different_users_merge_into_one_pending_accuse(): void
    {
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        $accuse = Accuse::first();
        $secondReporter = User::factory()->create(['binggan' => 'second_reporter']);

        Sanctum::actingAs($secondReporter);
        $this->postJson('/api/accuses', $this->payload(['reason' => '第二个用户举报理由']))->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'id' => $accuse->id,
                'status' => 'pending',
            ],
        ]);

        $accuse->refresh();
        $this->assertSame('pending', $accuse->status);
        $this->assertSame(2, $accuse->reasons()->count());
    }

    public function test_different_user_cannot_accuse_handled_item_again(): void
    {
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        $accuse = Accuse::first();
        $accuse->update([
            'status' => 'handled',
            'handled_by_user_id' => $this->reporter->id,
            'handle_action' => 'ignore',
            'handle_note' => '忽略',
        ]);

        $secondReporter = User::factory()->create(['binggan' => 'second_reporter']);
        Sanctum::actingAs($secondReporter);
        $this->postJson('/api/accuses', $this->payload(['reason' => '第二个用户举报理由']))->assertJson([
            'code' => ResponseCode::USER_CANNOT,
            'message' => '该回复的举报已处理',
        ]);

        $accuse->refresh();
        $this->assertSame('handled', $accuse->status);
        $this->assertSame($this->reporter->id, $accuse->handled_by_user_id);
        $this->assertSame(1, $accuse->reasons()->count());
    }

    public function test_same_user_sees_handled_message_when_accuse_was_already_handled(): void
    {
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        Accuse::first()->update([
            'status' => 'handled',
            'handled_by_user_id' => $this->reporter->id,
            'handle_action' => 'ignore',
            'handle_note' => '忽略',
        ]);

        $this->postJson('/api/accuses', $this->payload())->assertJson([
            'code' => ResponseCode::USER_CANNOT,
            'message' => '该回复的举报已处理',
        ]);
    }

    public function test_admin_can_see_counts_and_ignore_accuse(): void
    {
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        $admin = User::factory()->admin()->create(['binggan' => 'admin_binggan']);
        $adminPermission = new Admin();
        $adminPermission->user_id = $admin->id;
        $adminPermission->name = '测试管理员';
        $adminPermission->forums = [$this->forum->id];
        $adminPermission->save();

        Sanctum::actingAs($admin, ['forum_admin', 'senior_admin', 'admin']);
        Redis::setex($this->deletedPostPenaltyKey($this->target), 24 * 3600, 4);

        $list = $this->getJson('/api/accuses')->json('data.data.0');
        $this->assertSame(1, $list['target_recent_count']);
        $this->assertSame(4, $list['target_deleted_post_penalty_count']);
        $this->assertSame(1, $list['reasons'][0]['reporter_recent_count']);

        $this->postJson('/api/accuses/' . $list['id'] . '/handle', [
            'action' => 'ignore',
        ])->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'status' => 'handled',
                'handled_by' => '测试管理员',
                'handle_action' => 'ignore',
                'handle_note' => '忽略',
            ],
        ]);

        Bus::assertDispatched(ProcessAdminActive::class, function (ProcessAdminActive $job) use ($admin, $list) {
            $payload = $this->adminActivePayload($job);

            return $payload['user_id'] === $admin->id
                && $payload['active'] === '忽略举报'
                && $payload['active_type'] === 'accuse_ignore'
                && $payload['content'] === null
                && $payload['post_id'] === $list['post_id']
                && $payload['thread_id'] === $list['thread_id']
                && $payload['thread_title'] === $list['thread_title']
                && $payload['floor'] === $list['floor']
                && $payload['user_id_target'] === $this->target->id
                && $payload['binggan_target'] === $this->target->binggan;
        });
    }

    public function test_my_pending_only_returns_only_admin_forums(): void
    {
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        $otherForum = Forum::create([
            'name' => '其他板块',
            'description' => 'other forum',
            'status' => 1,
            'accessible_coin' => 0,
        ]);

        $otherThread = new Thread();
        $otherThread->forum_id = $otherForum->id;
        $otherThread->title = '其他主题';
        $otherThread->sub_title = '[测试]';
        $otherThread->is_delay = 0;
        $otherThread->is_deleted = 0;
        $otherThread->is_private = false;
        $otherThread->locked_by_coin = 0;
        $otherThread->created_binggan = $this->target->binggan;
        $otherThread->save();

        $otherPost = Post::withoutEvents(fn () => Post::create([
            'forum_id' => $otherForum->id,
            'thread_id' => $otherThread->id,
            'content' => '其他被举报回复内容',
            'created_binggan' => $this->target->binggan,
        ]));

        $this->postJson('/api/accuses', $this->payload([
            'thread_id' => $otherThread->id,
            'post_id' => $otherPost->id,
            'floor' => $otherPost->floor,
            'reason' => '另一个有效举报理由',
        ]))->assertJson(['code' => ResponseCode::SUCCESS]);

        $admin = User::factory()->admin()->create(['binggan' => 'admin_binggan']);
        $adminPermission = new Admin();
        $adminPermission->user_id = $admin->id;
        $adminPermission->name = '测试管理员';
        $adminPermission->forums = [$this->forum->id];
        $adminPermission->save();

        Sanctum::actingAs($admin, ['forum_admin']);

        $response = $this->getJson('/api/accuses?my_pending_only=1');

        $response->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'pending_count' => 2,
                'my_pending_count' => 1,
            ],
        ]);

        $this->assertCount(1, $response->json('data.data'));
        $this->assertSame($this->forum->id, $response->json('data.data.0.forum_id'));
        $this->assertTrue($response->json('data.data.0.can_manage'));
    }

    public function test_admin_without_forum_permission_sees_user_view_and_cannot_operate(): void
    {
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        $otherForum = Forum::create([
            'name' => '无权限板块',
            'description' => 'no permission forum',
            'status' => 1,
            'accessible_coin' => 0,
        ]);

        $admin = User::factory()->admin()->create(['binggan' => 'admin_binggan']);
        $adminPermission = new Admin();
        $adminPermission->user_id = $admin->id;
        $adminPermission->name = '测试管理员';
        $adminPermission->forums = [$otherForum->id];
        $adminPermission->save();

        Sanctum::actingAs($admin, ['forum_admin', 'senior_admin', 'admin']);

        $list = $this->getJson('/api/accuses')->json('data.data.0');

        $this->assertFalse($list['can_manage']);
        $this->assertArrayNotHasKey('handled_by', $list);
        $this->assertArrayNotHasKey('handle_action', $list);
        $this->assertArrayNotHasKey('handle_note', $list);
        $this->assertNull($list['target_recent_count']);
        $this->assertNull($list['target_deleted_post_penalty_count']);
        $this->assertNull($list['reasons'][0]['reporter_recent_count']);

        $this->postJson('/api/accuses/' . $list['id'] . '/handle', [
            'action' => 'ignore',
        ])->assertJson(['code' => ResponseCode::ADMIN_UNAUTHORIZED]);

        $this->putJson('/api/accuses/' . $list['id'] . '/uncertain', [
            'uncertain' => true,
        ])->assertJson(['code' => ResponseCode::ADMIN_UNAUTHORIZED]);

        $this->postJson('/api/accuses/' . $list['id'] . '/hint')
            ->assertJson(['code' => ResponseCode::ADMIN_UNAUTHORIZED]);

        $this->assertSame('pending', Accuse::first()->status);
        $this->assertFalse(Accuse::first()->uncertain);
    }

    public function test_admin_delete_action_marks_accuse_handled_after_post_is_deleted(): void
    {
        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        $admin = $this->createAdmin();

        Sanctum::actingAs($admin, ['forum_admin']);

        $accuse = Accuse::first();
        $this->postJson('/api/accuses/' . $accuse->id . '/handle', [
            'action' => 'delete',
            'reason' => '违反规则删除',
            'reduce_olo' => false,
        ])->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'status' => 'handled',
                'handle_action' => 'delete',
                'handle_note' => '违反规则删除',
            ],
        ]);

        $this->assertSame(2, Post::suffix(intval($this->thread->id / 10000))->find($this->post->id)->is_deleted);
    }

    public function test_admin_delete_action_converts_self_deleted_post_to_admin_deleted(): void
    {
        $this->post->is_deleted = 1;
        $this->post->save();

        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->payload())->assertJson(['code' => ResponseCode::SUCCESS]);

        $admin = $this->createAdmin();

        Sanctum::actingAs($admin, ['forum_admin']);

        $accuse = Accuse::first();
        $this->postJson('/api/accuses/' . $accuse->id . '/handle', [
            'action' => 'delete',
            'reason' => '自删规避举报',
            'reduce_olo' => false,
        ])->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'status' => 'handled',
                'handle_action' => 'delete',
                'handle_note' => '自删规避举报',
            ],
        ]);

        $this->assertSame(2, Post::suffix(intval($this->thread->id / 10000))->find($this->post->id)->is_deleted);
    }

    public function test_direct_admin_post_delete_marks_matching_accuse_handled(): void
    {
        $this->createAccuseForPost($this->post);
        $admin = $this->createAdmin();

        Sanctum::actingAs($admin, ['forum_admin']);

        $this->deleteJson('/api/admin/post_delete/' . $this->post->id, [
            'thread_id' => $this->thread->id,
            'content' => '帖子页直接删帖',
            'reduce_olo' => true,
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertAccuseHandled($this->post->id, $admin, 'delete', '帖子页直接删帖', true);
    }

    public function test_direct_admin_post_delete_converts_self_deleted_post(): void
    {
        $this->post->is_deleted = 1;
        $this->post->save();
        $this->createAccuseForPost($this->post);
        $admin = $this->createAdmin();

        Sanctum::actingAs($admin, ['forum_admin']);

        $this->deleteJson('/api/admin/post_delete/' . $this->post->id, [
            'thread_id' => $this->thread->id,
            'content' => '帖子页直接转管理员删除',
            'reduce_olo' => false,
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertSame(2, Post::suffix(intval($this->thread->id / 10000))->find($this->post->id)->is_deleted);
        $this->assertAccuseHandled($this->post->id, $admin, 'delete', '帖子页直接转管理员删除', false);
    }

    public function test_direct_admin_delete_all_marks_only_covered_author_accuses_handled(): void
    {
        $coveredPost = $this->createPost($this->thread, $this->target, '同作者被删全回复');
        $otherTarget = User::factory()->create(['binggan' => 'other_target_binggan']);
        $otherAuthorPost = $this->createPost($this->thread, $otherTarget, '其他作者回复');
        $otherThread = $this->createThread('其他主题');
        $otherThreadPost = $this->createPost($otherThread, $this->target, '其他主题同作者回复');

        foreach ([$this->post, $coveredPost, $otherAuthorPost, $otherThreadPost] as $post) {
            $this->createAccuseForPost($post);
        }

        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, ['forum_admin']);

        $this->postJson('/api/admin/post_delete_all', [
            'thread_id' => $this->thread->id,
            'post_id' => $this->post->id,
            'content' => '帖子页直接删全',
            'reduce_olo' => false,
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertAccuseHandled($this->post->id, $admin, 'deleteAll', '帖子页直接删全', false);
        $this->assertAccuseHandled($coveredPost->id, $admin, 'deleteAll', '帖子页直接删全', false);
        $this->assertSame('pending', Accuse::where('post_id', $otherAuthorPost->id)->first()->status);
        $this->assertSame('pending', Accuse::where('post_id', $otherThreadPost->id)->first()->status);
    }

    public function test_direct_admin_delete_all_includes_self_deleted_author_posts(): void
    {
        $selfDeletedPost = $this->createPost($this->thread, $this->target, '同作者自删回复');
        $selfDeletedPost->is_deleted = 1;
        $selfDeletedPost->save();
        $adminDeletedPost = $this->createPost($this->thread, $this->target, '同作者管理员已删回复');
        $adminDeletedPost->is_deleted = 2;
        $adminDeletedPost->save();

        foreach ([$this->post, $selfDeletedPost, $adminDeletedPost] as $post) {
            if ($post->is_deleted != 2) {
                $this->createAccuseForPost($post);
            }
        }

        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, ['forum_admin']);

        $this->postJson('/api/admin/post_delete_all', [
            'thread_id' => $this->thread->id,
            'post_id' => $this->post->id,
            'content' => '帖子页直接删全含自删',
            'reduce_olo' => false,
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertSame(2, Post::suffix(intval($this->thread->id / 10000))->find($this->post->id)->is_deleted);
        $this->assertSame(2, Post::suffix(intval($this->thread->id / 10000))->find($selfDeletedPost->id)->is_deleted);
        $this->assertSame(2, Post::suffix(intval($this->thread->id / 10000))->find($adminDeletedPost->id)->is_deleted);
        $this->assertAccuseHandled($this->post->id, $admin, 'deleteAll', '帖子页直接删全含自删', false);
        $this->assertAccuseHandled($selfDeletedPost->id, $admin, 'deleteAll', '帖子页直接删全含自删', false);
    }

    public function test_direct_admin_user_lock_marks_matching_accuse_handled(): void
    {
        $this->createAccuseForPost($this->post);
        $admin = $this->createAdmin();

        Sanctum::actingAs($admin, ['forum_admin']);

        $this->postJson('/api/admin/user_lock', [
            'thread_id' => $this->thread->id,
            'post_id' => $this->post->id,
            'content' => '帖子页直接封禁',
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertAccuseHandled($this->post->id, $admin, 'lock', '帖子页直接封禁', false);
    }

    public function test_fourth_admin_lock_permanently_bans_and_revokes_mobile_sessions(): void
    {
        $this->target->forceFill(['locked_count' => 3, 'locked_until' => null])->save();
        app(MobileSessionService::class)->create(
            $this->target,
            'target-installation',
            'Pixel Test',
            '0.1.0',
        );
        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, ['forum_admin']);

        $this->postJson('/api/admin/user_lock', [
            'thread_id' => $this->thread->id,
            'post_id' => $this->post->id,
            'content' => '第四次封禁',
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertTrue($this->target->fresh()->is_banned);
        $this->assertNotNull(MobileSession::where('user_id', $this->target->id)->firstOrFail()->revoked_at);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $this->target->id,
            'client_type' => 'android',
        ]);
    }

    public function test_direct_admin_user_ban_marks_matching_accuse_handled(): void
    {
        $this->createAccuseForPost($this->post);
        $admin = $this->createAdmin();
        app(MobileSessionService::class)->create(
            $this->target,
            'target-installation',
            'Pixel Test',
            '0.1.0',
        );
        $webTokenId = $this->target->createToken('web')->accessToken->id;

        Sanctum::actingAs($admin, ['forum_admin', 'admin']);

        $this->postJson('/api/admin/user_ban', [
            'thread_id' => $this->thread->id,
            'post_id' => $this->post->id,
            'content' => '帖子页直接碎饼',
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertAccuseHandled($this->post->id, $admin, 'ban', '帖子页直接碎饼', false);
        $this->assertNotNull(MobileSession::where('user_id', $this->target->id)->firstOrFail()->revoked_at);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $this->target->id,
            'client_type' => 'android',
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $webTokenId, 'client_type' => 'web']);
    }

    public function test_store_rejects_post_that_does_not_belong_to_thread(): void
    {
        Sanctum::actingAs($this->reporter);

        $otherThread = new Thread();
        $otherThread->forum_id = $this->forum->id;
        $otherThread->title = '另一个主题';
        $otherThread->sub_title = '[测试]';
        $otherThread->created_binggan = $this->target->binggan;
        $otherThread->save();

        $this->postJson('/api/accuses', $this->payload(['thread_id' => $otherThread->id]))
            ->assertJson(['code' => ResponseCode::PARAM_FAILED]);
    }

    public function test_user_can_accuse_loudspeaker_and_other_users_merge_reasons(): void
    {
        $loudspeaker = $this->createLoudspeaker();

        Sanctum::actingAs($this->reporter);
        $this->postJson('/api/accuses', $this->loudspeakerPayload($loudspeaker))
            ->assertJson([
                'code' => ResponseCode::SUCCESS,
                'data' => [
                    'target_type' => 'loudspeaker',
                    'loudspeaker_id' => $loudspeaker->id,
                    'loudspeaker_content' => '被举报大喇叭',
                    'loudspeaker_color' => '#ff0000',
                    'can_manage' => false,
                ],
            ]);

        $this->postJson('/api/accuses', $this->loudspeakerPayload($loudspeaker))
            ->assertJson([
                'code' => ResponseCode::USER_CANNOT,
                'message' => '你已经举报过这个大喇叭了',
            ]);

        $secondReporter = User::factory()->create(['binggan' => 'second_reporter']);
        Sanctum::actingAs($secondReporter);
        $this->postJson('/api/accuses', $this->loudspeakerPayload($loudspeaker, ['reason' => '第二个大喇叭举报理由']))
            ->assertJson(['code' => ResponseCode::SUCCESS]);

        $accuse = Accuse::where('loudspeaker_id', $loudspeaker->id)->firstOrFail();
        $this->assertSame('loudspeaker', $accuse->target_type);
        $this->assertSame(2, $accuse->reasons()->count());
    }

    public function test_only_admin_can_handle_loudspeaker_accuse_and_forum_admin_cannot_see_result(): void
    {
        $loudspeaker = $this->createLoudspeaker();
        $this->createAccuseForLoudspeaker($loudspeaker);
        $accuse = Accuse::where('loudspeaker_id', $loudspeaker->id)->firstOrFail();

        $forumAdmin = $this->createAdmin();
        Sanctum::actingAs($forumAdmin, ['forum_admin']);

        $list = $this->getJson('/api/accuses')->json('data.data.0');
        $this->assertFalse($list['can_manage']);
        $this->assertArrayNotHasKey('handled_by', $list);
        $this->assertArrayNotHasKey('handle_action', $list);

        $this->postJson('/api/accuses/' . $accuse->id . '/handle', [
            'action' => 'ignore',
        ])->assertJson(['code' => ResponseCode::ADMIN_UNAUTHORIZED]);

        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, ['forum_admin', 'admin']);

        $this->postJson('/api/accuses/' . $accuse->id . '/handle', [
            'action' => 'ignore',
        ])->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'can_manage' => true,
                'handled_by' => '测试管理员',
                'handle_action' => 'ignore',
                'handle_note' => '忽略',
            ],
        ]);

        Bus::assertDispatched(ProcessAdminActive::class, function (ProcessAdminActive $job) use ($admin) {
            $payload = $this->adminActivePayload($job);

            return $payload['user_id'] === $admin->id
                && $payload['active'] === '忽略举报'
                && $payload['active_type'] === 'accuse_ignore'
                && $payload['content'] === null
                && $payload['post_id'] === null
                && $payload['thread_id'] === null
                && $payload['thread_title'] === null
                && $payload['floor'] === null
                && $payload['user_id_target'] === $this->target->id
                && $payload['binggan_target'] === $this->target->binggan;
        });

        Sanctum::actingAs($forumAdmin, ['forum_admin']);
        $handledList = $this->getJson('/api/accuses')->json('data.data.0');
        $this->assertFalse($handledList['can_manage']);
        $this->assertArrayNotHasKey('handled_by', $handledList);
        $this->assertArrayNotHasKey('handle_action', $handledList);
        $this->assertArrayNotHasKey('handle_note', $handledList);
    }

    public function test_my_pending_only_includes_loudspeaker_for_admin_only(): void
    {
        $loudspeaker = $this->createLoudspeaker();
        $this->createAccuseForLoudspeaker($loudspeaker);

        $forumAdmin = $this->createAdmin();
        Sanctum::actingAs($forumAdmin, ['forum_admin']);

        $forumAdminResponse = $this->getJson('/api/accuses?my_pending_only=1');
        $forumAdminResponse->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'my_pending_count' => 0,
            ],
        ]);
        $this->assertCount(0, $forumAdminResponse->json('data.data'));

        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, ['forum_admin', 'admin']);

        $adminResponse = $this->getJson('/api/accuses?my_pending_only=1');
        $adminResponse->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'my_pending_count' => 1,
                'data' => [
                    [
                        'target_type' => 'loudspeaker',
                        'can_manage' => true,
                    ],
                ],
            ],
        ]);
    }

    public function test_admin_can_toggle_loudspeaker_accuse_uncertain(): void
    {
        $loudspeaker = $this->createLoudspeaker();
        $this->createAccuseForLoudspeaker($loudspeaker);
        $accuse = Accuse::where('loudspeaker_id', $loudspeaker->id)->firstOrFail();

        $forumAdmin = $this->createAdmin();
        Sanctum::actingAs($forumAdmin, ['forum_admin']);

        $this->putJson('/api/accuses/' . $accuse->id . '/uncertain', [
            'uncertain' => true,
        ])->assertJson(['code' => ResponseCode::ADMIN_UNAUTHORIZED]);

        $admin = $this->createAdmin();
        Sanctum::actingAs($admin, ['admin']);

        $this->putJson('/api/accuses/' . $accuse->id . '/uncertain', [
            'uncertain' => true,
        ])->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'target_type' => 'loudspeaker',
                'can_manage' => true,
                'uncertain' => true,
            ],
        ]);

        $this->assertTrue($accuse->refresh()->uncertain);
    }

    public function test_loudspeaker_accuse_only_accepts_ignore_and_delete(): void
    {
        $loudspeaker = $this->createLoudspeaker();
        $this->createAccuseForLoudspeaker($loudspeaker);
        $accuse = Accuse::where('loudspeaker_id', $loudspeaker->id)->firstOrFail();
        $admin = $this->createAdmin();

        Sanctum::actingAs($admin, ['forum_admin', 'senior_admin', 'admin']);

        foreach (['deleteAll', 'lock', 'ban'] as $action) {
            $this->postJson('/api/accuses/' . $accuse->id . '/handle', [
                'action' => $action,
                'reason' => '不允许的处理',
            ])->assertJson(['code' => ResponseCode::ADMIN_UNAUTHORIZED]);
        }

        $this->postJson('/api/accuses/' . $accuse->id . '/hint')
            ->assertJson(['code' => ResponseCode::ADMIN_UNAUTHORIZED]);
    }

    public function test_loudspeaker_delete_requires_reason_records_admin_active_and_syncs_pending_accuse(): void
    {
        $loudspeaker = $this->createLoudspeaker();
        $this->createAccuseForLoudspeaker($loudspeaker);
        $admin = $this->createAdmin();

        Sanctum::actingAs($admin, ['admin']);

        $this->postJson('/api/admin/del_loudspeaker', [
            'binggan' => $admin->binggan,
            'loudspeaker_id' => $loudspeaker->id,
        ])->assertStatus(422);

        $this->postJson('/api/admin/del_loudspeaker', [
            'binggan' => $admin->binggan,
            'loudspeaker_id' => $loudspeaker->id,
            'content' => '强制删除原因',
        ])->assertJson(['code' => ResponseCode::SUCCESS]);

        $this->assertSoftDeleted('loudspeakers', ['id' => $loudspeaker->id]);
        $this->assertAccuseHandledByLoudspeaker($loudspeaker, $admin, 'delete', '强制删除原因');

        Bus::assertDispatched(ProcessAdminActive::class, function (ProcessAdminActive $job) {
            $payload = $this->adminActivePayload($job);

            return $payload['active_type'] === 'del_loudspeaker'
                && $payload['content'] === '强制删除原因';
        });
    }

    public function test_accuse_center_delete_loudspeaker_deletes_and_marks_accuse_handled(): void
    {
        $loudspeaker = $this->createLoudspeaker();
        $this->createAccuseForLoudspeaker($loudspeaker);
        $admin = $this->createAdmin();
        $accuse = Accuse::where('loudspeaker_id', $loudspeaker->id)->firstOrFail();

        Sanctum::actingAs($admin, ['admin']);

        $this->postJson('/api/accuses/' . $accuse->id . '/handle', [
            'action' => 'delete',
            'reason' => '举报中心删除原因',
        ])->assertJson([
            'code' => ResponseCode::SUCCESS,
            'data' => [
                'status' => 'handled',
                'handle_action' => 'delete',
                'handle_note' => '举报中心删除原因',
            ],
        ]);

        $this->assertSoftDeleted('loudspeakers', ['id' => $loudspeaker->id]);
        $this->assertAccuseHandledByLoudspeaker($loudspeaker, $admin, 'delete', '举报中心删除原因');
    }

    /** @dataProvider submissionTargetProvider */
    public function test_submission_rechecks_handled_status_inside_transaction(bool $loudspeaker): void
    {
        if ($loudspeaker) {
            $speaker = $this->createLoudspeaker();
            $this->createAccuseForLoudspeaker($speaker);
            $payload = $this->loudspeakerPayload($speaker);
        } else {
            $this->createAccuseForPost($this->post);
            $payload = $this->payload();
        }
        $accuse = Accuse::firstOrFail();
        $admin = $this->createAdmin();
        $handled = false;
        Accuse::retrieved(function (Accuse $retrieved) use (&$handled, $accuse, $admin) {
            if (!$handled && $retrieved->id === $accuse->id) {
                $handled = true;
                app(\App\Services\AccuseHandlingService::class)->markPendingByAccuseIds(
                    [$accuse->id], $admin, 'ignore', '忽略'
                );
            }
        });
        Sanctum::actingAs(User::factory()->create());
        try {
            $this->postJson('/api/accuses', $payload)->assertJson([
                'code' => ResponseCode::USER_CANNOT,
                'message' => $loudspeaker ? '该大喇叭的举报已处理' : '该回复的举报已处理',
            ]);
        } finally {
            Accuse::flushEventListeners();
        }
        $this->assertTrue($handled);
        $this->assertSame(1, $accuse->reasons()->count());
    }

    public static function submissionTargetProvider(): array
    {
        return [[false], [true]];
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'thread_id' => $this->thread->id,
            'post_id' => $this->post->id,
            'floor' => $this->post->floor,
            'reason' => '这是一个有效举报理由',
        ], $override);
    }

    private function createAdmin(): User
    {
        $admin = User::factory()->admin()->create(['binggan' => 'admin_binggan_' . User::count()]);
        $adminPermission = new Admin();
        $adminPermission->user_id = $admin->id;
        $adminPermission->name = '测试管理员';
        $adminPermission->forums = [$this->forum->id];
        $adminPermission->save();

        return $admin;
    }

    private function createThread(string $title): Thread
    {
        $thread = new Thread();
        $thread->forum_id = $this->forum->id;
        $thread->title = $title;
        $thread->sub_title = '[测试]';
        $thread->is_delay = 0;
        $thread->is_deleted = 0;
        $thread->is_private = false;
        $thread->locked_by_coin = 0;
        $thread->created_binggan = $this->target->binggan;
        $thread->save();

        return $thread;
    }

    private function createPost(Thread $thread, User $target, string $content): Post
    {
        return Post::withoutEvents(fn () => Post::create([
            'forum_id' => $thread->forum_id,
            'thread_id' => $thread->id,
            'content' => $content,
            'created_binggan' => $target->binggan,
        ]));
    }

    private function createAccuseForPost(Post $post): void
    {
        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', [
            'thread_id' => $post->thread_id,
            'post_id' => $post->id,
            'floor' => $post->floor,
            'reason' => '这是一个有效举报理由',
        ])->assertJson(['code' => ResponseCode::SUCCESS]);
    }

    private function createLoudspeaker(): Loudspeaker
    {
        return Loudspeaker::create([
            'sub_id' => 0,
            'user_id' => $this->target->id,
            'created_binggan' => $this->target->binggan,
            'thread_id' => $this->thread->id,
            'content' => '被举报大喇叭',
            'color' => '#ff0000',
            'effective_date' => now(),
            'expire_date' => now()->addDay(),
            'days' => 1,
        ]);
    }

    private function loudspeakerPayload(Loudspeaker $loudspeaker, array $override = []): array
    {
        return array_merge([
            'target_type' => 'loudspeaker',
            'loudspeaker_id' => $loudspeaker->id,
            'reason' => '这是一个有效举报理由',
        ], $override);
    }

    private function createAccuseForLoudspeaker(Loudspeaker $loudspeaker): void
    {
        Sanctum::actingAs($this->reporter);

        $this->postJson('/api/accuses', $this->loudspeakerPayload($loudspeaker))
            ->assertJson(['code' => ResponseCode::SUCCESS]);
    }

    private function assertAccuseHandled(Post|int $post, User $admin, string $action, string $note, bool $reduceOlo): void
    {
        $postId = $post instanceof Post ? $post->id : $post;
        $accuse = Accuse::where('post_id', $postId)->first();

        $this->assertSame('handled', $accuse->status);
        $this->assertSame($admin->id, $accuse->handled_by_user_id);
        $this->assertNotNull($accuse->handled_at);
        $this->assertSame($action, $accuse->handle_action);
        $this->assertSame($note, $accuse->handle_note);
        $this->assertSame($reduceOlo, $accuse->handle_reduce_olo);
    }

    private function assertAccuseHandledByLoudspeaker(Loudspeaker $loudspeaker, User $admin, string $action, string $note): void
    {
        $accuse = Accuse::where('loudspeaker_id', $loudspeaker->id)->first();

        $this->assertSame('handled', $accuse->status);
        $this->assertSame($admin->id, $accuse->handled_by_user_id);
        $this->assertNotNull($accuse->handled_at);
        $this->assertSame($action, $accuse->handle_action);
        $this->assertSame($note, $accuse->handle_note);
        $this->assertFalse($accuse->handle_reduce_olo);
    }

    private function adminActivePayload(ProcessAdminActive $job): array
    {
        $property = new ReflectionProperty($job, 'admin_active');
        $property->setAccessible(true);

        return $property->getValue($job);
    }

    private function deletedPostPenaltyKey(User $user): string
    {
        return 'deleted_post_penalty_count_' . $user->id;
    }
}
