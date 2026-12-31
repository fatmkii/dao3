<?php

namespace App\Http\Controllers\API;

use App\Common\PostContent;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\Forum;
use App\Models\Post;
use App\Models\Thread;
use App\Common\ResponseCode;
use App\Jobs\ProcessUserActive;
use App\Models\HongbaoPost;
use App\Models\UserMedalRecord;
use Carbon\Carbon;
use Exception;

class PostController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create(Request $request)
    {
        $request->validate([
            'forum_id' => 'required|integer',
            'thread_id' => 'required|integer',
            'content' => 'required|string|max:20000',
            'recording_id' => 'nullable|integer|min:1',
            'nickname' => 'max:30',
            'post_with_admin' => 'boolean',
        ]);

        $contentVersion = PostContent::replyVersion($request);
        $user = $request->user();

        $thread = Thread::find($request->thread_id);
        if (!$thread || $thread->is_delay == 1 || $thread->is_deleted != 0) {
            return response()->json([
                'code' => ResponseCode::THREAD_NOT_FOUND,
                'message' => ResponseCode::$codeMap[ResponseCode::THREAD_NOT_FOUND],
            ]);
        }

        if ($thread->forum_id != $request->forum_id) {
            throw \Illuminate\Validation\ValidationException::withMessages(['forum_id' => '板块与主题不符']);
        }
        $forum = Forum::find($thread->forum_id);
        if (!$forum) {
            return response()->json([
                'code' => ResponseCode::FORUM_NOT_FOUND,
                'message' => ResponseCode::$codeMap[ResponseCode::FORUM_NOT_FOUND],
            ]);
        }

        //确认是否冒充管理员发帖
        if (
            $request->post_with_admin == true &&
            ! $user->managesForum($thread->forum_id)
        ) {
            return response()->json(
                [
                    'code' => ResponseCode::ADMIN_UNAUTHORIZED,
                    'message' => ResponseCode::$codeMap[ResponseCode::ADMIN_UNAUTHORIZED],
                ],
            );
        }

        //判断是否达到可以访问板块的最少奥利奥
        if ($forum->accessible_coin > 0) {
            if ($user->getCoin() < $forum->accessible_coin && ! ($user->allowsAdmin('admin'))) {
                return response()->json([
                    'code' => ResponseCode::THREAD_UNAUTHORIZED,
                    'message' => sprintf("本小岛需要拥有大于%u奥利奥才能查看喔", $forum->accessible_coin),
                ]);
            }
        }

        //判断奥利奥锁定权限贴
        if ($thread->locked_by_coin > 0) {
            if ($user->getCoin() < $thread->locked_by_coin && ! ($user->allowsAdmin('admin'))) {
                return response()->json([
                    'code' => ResponseCode::THREAD_UNAUTHORIZED,
                    'message' => sprintf("本贴需要拥有大于%u奥利奥才能查看喔", $thread->locked_by_coin),
                ]);
            }
        }

        //判断是否私密主题 
        if ($thread->is_private == true) {
            if ($user->binggan !== $thread->created_binggan && ! $user->allowsAdmin('super_admin')) {
                return response()->json([
                    'code' => ResponseCode::THREAD_IS_PRIVATE,
                    'message' => '本贴是私密主题，只有发帖者可以查看喔',
                ]);
            }
        }

        //执行追加新回复流程
        try {
            DB::beginTransaction();
            $recordingService = app(\App\Services\PostRecordingService::class);
            if ($request->filled('recording_id')) {
                $recordingService->requireThread($request);
            }
            $recording = $recordingService->lockAttachment($request);
            $post = Post::create([
                'created_binggan' => $user->binggan,
                'forum_id' => $request->forum_id,
                'thread_id' => $request->thread_id,
                'content' => $request->content,
                'content_version' => $contentVersion,
                'recording_id' => $recording?->id,
                'nickname' => $request->nickname,
                'created_by_admin' => $request->post_with_admin ? 1 : 0,
                'created_IP' => $request->ip(),
            ]);

            if ($recording) {
                $recording->update(['post_id' => $post->id]);
            }

            $user->coinChange(
                'post', //记录类型
                [
                    'olo' => 10,
                    'content' => '回帖',
                    'type' => 'post',
                ]
            ); //回复+10奥利奥（通过统一接口、记录操作）
            if ($request->nickname != '管理员') { //昵称是管理员的话不记录
                $user->nickname = $request->nickname; //记录昵称
                $user->save();
            }

            // if ($thread->hongbao_id != null) {
            //     HongbaoController::store($request, $thread, $post); //抢红包流程（是否符合条件的判断也在里面）
            // }

            DB::commit();
            $request->attributes->set('anti_spam_post_committed', true);
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        if (
            //26年国庆红包楼
            $request->thread_id == 202487  //TODO 这里每次活动要改
            // && strpos($request->content, '新春快乐') !== false
        ) {
            CommonController::post_hongbao($request, $thread, $post); //执行送红包流程
        }

        //检查成就（抢到特定楼层）
        UserMedalRecord::check_floor($post->floor, $user);

        //检查成就（回帖数量）
        $user_medal_record = $user->UserMedalRecord()->firstOrCreate(); //如果记录不存在就追加
        $user_medal_record->push_posts_num();

        //广播发帖动作
        // $post->broadcast();

        return response()->json(
            [
                'code' => ResponseCode::SUCCESS,
                'message' => '发表回复成功！奥利奥+10',
                'data' => [
                    'forum_id' => $request->forum_id,
                    'thread_id' => $request->thread_id,
                    'post_id' => $post->id,
                ]
            ],
        );
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show(Request $request, $id)
    {
        $validated = $request->validate([
            'binggan' => 'string|nullable',
            'thread_id' => 'integer|required',
        ]);

        $thread = $this->readablePostThread($request, $validated['thread_id']);
        if ($thread instanceof JsonResponse) {
            return $thread;
        }

        $post = Post::suffix(intval($thread->id / 10000))
            ->where('thread_id', $thread->id)
            ->with('recording')
            ->find($id);
        if (!$post) {
            return response()->json([
                'code' => ResponseCode::POST_NOT_FOUND,
                'message' => ResponseCode::$codeMap[ResponseCode::POST_NOT_FOUND],
            ]);
        }

        $this->preparePostsForReader($request, $thread, [$post]);

        return response()->json([
            'code' => ResponseCode::SUCCESS,
            'data' => $post,
            'message' => ResponseCode::$codeMap[ResponseCode::SUCCESS],
        ]);
    }

    public function showBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'binggan' => 'string|nullable',
            'thread_id' => 'required|integer',
            'post_ids' => 'required|array|max:50',
            'post_ids.*' => 'required|integer|min:1|distinct',
        ]);
        $thread = $this->readablePostThread($request, $validated['thread_id']);
        if ($thread instanceof JsonResponse) {
            return $thread;
        }

        $posts = Post::suffix(intval($thread->id / 10000))
            ->where('thread_id', $thread->id)
            ->whereKey($validated['post_ids'])
            ->with('recording')
            ->orderBy('floor')
            ->orderBy('id')
            ->get();
        $this->preparePostsForReader($request, $thread, $posts);

        return response()->json([
            'code' => ResponseCode::SUCCESS,
            'data' => $posts,
            'message' => ResponseCode::$codeMap[ResponseCode::SUCCESS],
        ]);
    }

    private function readablePostThread(Request $request, int $threadId): Thread|JsonResponse
    {
        $CurrentThread = Thread::find($threadId);
        if (!$CurrentThread || $CurrentThread->is_delay == 1 || ($CurrentThread->is_deleted && ! $request->user()->allowsAdmin('super_admin'))) {
            return response()->json([
                'code' => ResponseCode::THREAD_NOT_FOUND,
                'message' => ResponseCode::$codeMap[ResponseCode::THREAD_NOT_FOUND],
            ]);
        }

        $CurrentForum = $CurrentThread->forum;
        if (!$CurrentForum) {
            return response()->json([
                'code' => ResponseCode::FORUM_NOT_FOUND,
                'message' => ResponseCode::$codeMap[ResponseCode::FORUM_NOT_FOUND],
            ]);
        }
        $user = $request->user();

        //判断是否可无饼干访问的板块
        if (!$CurrentForum->is_anonymous && !$user) {
            return response()->json([
                'code' => ResponseCode::USER_NOT_FOUND,
                'message' => '本小岛需要饼干才能查看喔',
            ]);
        }

        //判断是否达到可以访问板块的最少奥利奥
        if ($CurrentForum->accessible_coin > 0) {
            if (!$user) {
                return response()->json([
                    'code' => ResponseCode::USER_NOT_FOUND,
                    'message' => '本小岛需要饼干才能查看喔',
                ]);
            }
            if ($user->getCoin() < $CurrentForum->accessible_coin && ! ($user->allowsAdmin('admin'))) {
                return response()->json([
                    'code' => ResponseCode::THREAD_UNAUTHORIZED,
                    'message' => sprintf("本小岛需要拥有大于%u奥利奥才能查看喔", $CurrentForum->accessible_coin),
                ]);
            }
        }

        //判断奥利奥锁定权限贴
        if ($CurrentThread->locked_by_coin > 0) {
            if (!$user) {
                return response()->json([
                    'code' => ResponseCode::USER_NOT_FOUND,
                    'message' => '本贴需要饼干才能查看喔',
                ]);
            }
            if ($user->getCoin() < $CurrentThread->locked_by_coin && ! ($user->allowsAdmin('admin'))) {
                return response()->json([
                    'code' => ResponseCode::THREAD_UNAUTHORIZED,
                    'message' => sprintf("本贴需要拥有大于%u奥利奥才能查看喔", $CurrentThread->locked_by_coin),
                ]);
            }
        }

        //判断是否私密主题
        if ($CurrentThread->is_private == true) {
            if (!$user) {
                return response()->json([
                    'code' => ResponseCode::USER_NOT_FOUND,
                    'message' => '本贴需要饼干才能查看喔',
                ]);
            }
            if ($user->binggan !== $CurrentThread->created_binggan && ! $user->allowsAdmin('super_admin')) {
                return response()->json([
                    'code' => ResponseCode::THREAD_IS_PRIVATE,
                    'message' => '本贴是私密主题，只有发帖者可以查看喔',
                ]);
            }
        }

        //各种日清模式
        switch ($CurrentForum->is_nissin) {
            case 0:
                break;
            case 1: //按照8点日清模式
                //新日清判断模式
                if ($CurrentThread->has_nissined == True) {
                    if ($user != null && $user->allowsAdmin('super_admin')) {
                        break;
                    } else {
                        return response()->json([
                            'code' => ResponseCode::THREAD_WAS_NISSINED,
                            'message' => ResponseCode::$codeMap[ResponseCode::THREAD_WAS_NISSINED],
                        ]);
                    }
                }
                break;
            case 2: //按照可选日清时间模式
                if (
                    $CurrentForum->is_nissin
                    && $CurrentThread->nissin_date < Carbon::now()
                    && $CurrentThread->sub_id == 0
                ) {
                    if ($user != null && $user->allowsAdmin('super_admin')) {
                        break;
                    } else {
                        return response()->json([
                            'code' => ResponseCode::THREAD_WAS_NISSINED,
                            'message' => ResponseCode::$codeMap[ResponseCode::THREAD_WAS_NISSINED],
                        ]);
                    }
                }
                break;
        }

        return $CurrentThread;
    }

    private function preparePostsForReader(Request $request, Thread $thread, iterable $posts): void
    {
        $user = $request->user();
        $readerBinggan = $user->binggan;
        $readerId = $user->id;
        $includeOwnership = $readerBinggan !== null && $request->query('binggan', $readerBinggan) === $readerBinggan;
        $antiJingfen = $thread->anti_jingfen;
        $showAuthorBinggan = $user->allowsAdmin('super_admin');

        foreach ($posts as $post) {
            if ($includeOwnership) {
                $post->setBinggan($readerBinggan);
            }
            $post->setUserID($readerId);

            if ($antiJingfen) {
                $post->append('created_binggan_hash');
            }
            if ($showAuthorBinggan) {
                $post->makeVisible('created_binggan');
            }
        }
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    public function destroy(Request $request, $id)
    {
        $request->validate([
            'thread_id' => 'required|integer',
        ]);

        $user = $request->user();

        $post = Post::suffix(intval($request->thread_id / 10000))->where('thread_id', $request->thread_id)->find($id);
        //判断删帖操作者饼干和post饼干是否相同
        if (! $post || $post->created_binggan !== $user->binggan) {
            return response()->json(
                [
                    'code' => ResponseCode::USER_UNAUTHORIZED,
                    'message' => '饼干错误',
                    'data' => [
                        'post_id' => $id,
                        // 'created_binggan' => $post->created_binggan,
                    ]
                ],
            );
        }

        try {
            DB::beginTransaction();
            //判断饼干是否足够
            $user = $request->user();
            // $user->coinConsume(300); //删除帖子扣除300奥利奥
            $thread = $post->thread;
            $user->coinChange(
                'normal', //记录类型
                [
                    'olo' => -300,
                    'content' => '删除帖子',
                    'thread_id' => $thread->id,
                    'thread_title' => $thread->title,
                    'post_id' => $post->id,
                    'floor' => $post->floor,
                    'type' => 'default_out',
                ]
            ); //删除帖子扣除300奥利奥（通过统一接口、记录操作）


            $post->is_deleted = 1;
            if ($post->battle_id != null) {
                $post->battle_id = null;
            }
            if ($post->hongbao_id != null) {
                // HongbaoPost::where('id', $post->hongbao_id)->update(['deleted_at' => Carbon::now()]);
                $post->hongbao_id = null;
            }
            $post->save();
            DB::commit();
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        //检查成就
        $user_medal_record = $user->UserMedalRecord()->firstOrCreate();
        $user_medal_record->check_delete_posts_num();

        ProcessUserActive::dispatch(
            [
                'binggan' => $user->binggan,
                'user_id' => $user->id,
                'active' => '用户删除了回帖',
                'thread_id' => $request->thread_id,
                'post_id' => $post->id,
            ]
        );
        return response()->json(
            [
                'code' => ResponseCode::SUCCESS,
                'message' => '删除回复成功！',
                'data' => [
                    'post_id' => $id,
                    '$post' => $post
                ]
            ],
        );
    }

    public function recover(Request $request, $id)
    {
        $request->validate([
            'thread_id' => 'required|integer',
        ]);

        $user= $request->user();

        $post = Post::suffix(intval($request->thread_id / 10000))->where('thread_id', $request->thread_id)->find($id);
        //判断删帖操作者饼干和post饼干是否相同
        if (! $post || $post->created_binggan !== $user->binggan) {
            return response()->json(
                [
                    'code' => ResponseCode::USER_UNAUTHORIZED,
                    'message' => '饼干错误',
                    'data' => [
                        'post_id' => $id,
                        // 'created_binggan' => $post->created_binggan,
                    ]
                ],
            );
        }

        //判断是否可以恢复
        if ($post->is_deleted != 1) {
            return response()->json(
                [
                    'code' => ResponseCode::POST_UNAUTHORIZED,
                    'message' => '该帖子不能恢复！',
                    'data' => [
                        'post_id' => $id,
                    ]
                ],
            );
        }


        try {
            DB::beginTransaction();
            //判断饼干是否足够
            $user = $request->user();
            // $user->coinConsume(300); //恢复帖子扣除300奥利奥
            $thread = $post->thread;
            $user->coinChange(
                'normal', //记录类型
                [
                    'olo' => -300,
                    'content' => '恢复帖子',
                    'thread_id' => $thread->id,
                    'thread_title' => $thread->title,
                    'post_id' => $post->id,
                    'floor' => $post->floor,
                    'type' => 'default_out',
                ]
            ); //恢复帖子扣除300奥利奥（通过统一接口、记录操作）

            $post->is_deleted = 0;
            $post->save();
            DB::commit();
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        ProcessUserActive::dispatch(
            [
                'binggan' => $user->binggan,
                'user_id' => $user->id,
                'active' => '用户恢复了已删除的回帖',
                'thread_id' => $request->thread_id,
                'post_id' => $post->id,
            ]
        );
        return response()->json(
            [
                'code' => ResponseCode::SUCCESS,
                'message' => '恢复回帖成功！',
                'data' => [
                    'post_id' => $id,
                    '$post' => $post
                ]
            ],
        );
    }

    public function create_roll(Request $request)
    {
        $request->validate([
            'recording_id' => 'prohibited',
            'forum_id' => 'required|integer',
            'thread_id' => 'required|integer',
            'roll_name' => 'nullable|string|max:255',
            'roll_event' => 'nullable|string|max:255',
            'roll_num' => 'required|integer|max:100|min:1',
            'roll_range' => 'required|integer|max:10000|min:1',
        ]);

        $user = $request->user();

        $thread = Thread::find($request->thread_id);
        if (! $thread || $thread->is_delay || $thread->is_deleted || $thread->forum_id != $request->forum_id) {
            \App\Services\ThreadReadAccess::deny(ResponseCode::THREAD_NOT_FOUND);
        }
        app(\App\Services\ThreadReadAccess::class)->assertReplyAllowed($thread, $user);

        //生成roll点结果
        $roll_result_arr = array();
        for ($i = 0; $i < $request->roll_num; $i++) {
            array_push($roll_result_arr, rand(1, $request->roll_range));
        }
        $roll_result_str = sprintf(
            "%s d %s = 「%s」.",
            $request->roll_num,
            $request->roll_range,
            join(", ", $roll_result_arr),
        );;
        if ($request->roll_event) {
            $roll_result_str = substr_replace($roll_result_str, "「" . $request->roll_event . "」的结果", 0, 0);
        }
        if ($request->roll_name) {
            $roll_result_str = substr_replace($roll_result_str, "「" . $request->roll_name . "」，", 0, 0);
        }

        //执行追加新roll点的流程
        try {
            DB::beginTransaction();

            $post = Post::create([
                'created_binggan' => $user->binggan,
                'forum_id' => $request->forum_id,
                'thread_id' => $request->thread_id,
                'content' => PostContent::escape($roll_result_str),
                'nickname' => 'Roll点系统',
                'created_by_admin' => 2,
                'created_IP' => $request->ip(),
            ]);

            DB::commit();
        } catch (Exception $e) {
            DB::rollback();
            throw $e;
        }

        //广播发帖动作
        // broadcast(new NewPostBroadcast($request->thread_id, $post->id, $post->floor))->toOthers();
        // $post->broadcast();

        ProcessUserActive::dispatch(
            [
                'binggan' => $user->binggan,
                'user_id' => $user->id,
                'active' => '用户roll点了',
                'thread_id' => $request->thread_id,
                'post_id' => $post->id,
            ]
        );
        return response()->json(
            [
                'code' => ResponseCode::SUCCESS,
                'message' => 'roll点成功！',
                'data' => [
                    // 'forum_id' => $request->forum_id,
                    // 'thread_id' => $request->thread_id,
                    // 'post_id' => $post->id,
                ]
            ],
        );
    }
}
