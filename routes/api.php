<?php

use App\Http\Controllers\API\AccuseController;
use App\Http\Controllers\API\AdminActivesController;
use App\Http\Controllers\API\AdminController;
use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\BattleController;
use App\Http\Controllers\API\CommonController;
use App\Http\Controllers\API\CrowdController;
use App\Http\Controllers\API\EmojiConstestController;
use App\Http\Controllers\API\ForumController;
use App\Http\Controllers\API\GambleController;
use App\Http\Controllers\API\HongbaoController;
use App\Http\Controllers\API\HongbaoPostController;
use App\Http\Controllers\API\MobileSessionController;
use App\Http\Controllers\API\PostController;
use App\Http\Controllers\API\RegistrationInviteController;
use App\Http\Controllers\API\ThreadController;
use App\Http\Controllers\API\ThreadFirstPostController;
use App\Http\Controllers\API\UserController;
use App\Http\Controllers\API\VoteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::prefix('mobile')->group(function () {
    Route::prefix('recordings')->middleware(['auth:sanctum', 'CheckBinggan:create'])->group(function () {
        Route::get('/config', [\App\Http\Controllers\API\MobileRecordingController::class, 'config']);
        Route::post('/uploads', [\App\Http\Controllers\API\MobileRecordingController::class, 'uploads']);
        Route::post('/{id}/complete', [\App\Http\Controllers\API\MobileRecordingController::class, 'complete'])->whereNumber('id');
    });
    Route::get('/version', [MobileSessionController::class, 'version']);
    Route::get('/registration-status', [MobileSessionController::class, 'registrationStatus']);
    Route::post('/login', [MobileSessionController::class, 'login'])->middleware('throttle:login');
    Route::post('/register', [MobileSessionController::class, 'register']);
    Route::post('/token/refresh', [MobileSessionController::class, 'refresh']);
    Route::post('/logout', [MobileSessionController::class, 'logout']);
});

//Auth系列
Route::get('/session', [AuthController::class, 'status']);
Route::post('/session/migrate', [AuthController::class, 'migrate'])->middleware('throttle:10,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->Middleware('throttle:login')->withoutMiddleware('auth:sanctum'); //导入饼干
    Route::post('/logout', [AuthController::class, 'logout']); //退出饼干
    Route::post('/logout-all', [AuthController::class, 'logoutAll'])->middleware('throttle:10,1');
    Route::post('/mobile/password', [AuthController::class, 'set_password'])->middleware('throttle:5,1')->name('mobile.password');
    Route::post('/set_password', [AuthController::class, 'set_password'])->middleware(['CheckBinggan:show', 'throttle:5,1']);   //设定饼干密码
});

//User系列
Route::prefix('user')->middleware('auth:sanctum')->group(function () {
    Route::post('/show', [UserController::class, 'show']); //获得用户信息
    Route::get('/check_reg_record', [UserController::class, 'check_reg_record'])->withoutMiddleware('auth:sanctum'); //返回注册记录TTL
    Route::post('/register', [UserController::class, 'create'])->withoutMiddleware('auth:sanctum');   //新建饼干
    Route::post('/create_custom', [UserController::class, 'create_custom'])->middleware('CheckBinggan:create');   //新建自定义饼干
    Route::post('/reward', [UserController::class, 'reward'])->middleware('CheckBinggan:create');     //打赏
    Route::post('/pingbici_set', [UserController::class, 'pingbici_set'])->middleware('CheckBinggan:create');     //设定屏蔽词
    Route::post('/pingbici_add', [UserController::class, 'pingbici_add'])->middleware('CheckBinggan:create');     //追加屏蔽词
    Route::post('/my_emoji_set', [UserController::class, 'my_emoji_set'])->middleware('CheckBinggan:create');     //设定表情包
    Route::post('/my_emoji_add', [UserController::class, 'my_emoji_add'])->middleware('CheckBinggan:create');     //追加表情包
    Route::get('/my_emoji', [UserController::class, 'my_emoji_show']);     //获取我的表情包
    Route::post('/water_unlock', [UserController::class, 'water_unlock'])->middleware(['CheckBinggan:create', 'throttle:captcha_unlock']);     //解除灌水锁定
    Route::post('/user_lv_up', [UserController::class, 'user_lv_up'])->middleware('CheckBinggan:create');  //升级饼干
    Route::get('/user_lv_show', [UserController::class, 'user_lv_show'])->middleware('CheckBinggan:show');  //查看饼干等级信息
    // Route::post('/show_messages_index', [UserController::class, 'show_messages_index'])->middleware('CheckBinggan:show'); //获得站内消息列表
    // Route::post('/show_messages_content', [UserController::class, 'show_messages_content'])->middleware('CheckBinggan:show'); //获得站内消息具体内容
    Route::post('/show_medals', [UserController::class, 'show_medals'])->middleware('CheckBinggan:show'); //获得已经获得的成就数据
    Route::post('/show_medal_progress', [UserController::class, 'show_medal_progress'])->middleware('CheckBinggan:show'); //获得某个成就的进度
    Route::get('/my_battle_chara', [UserController::class, 'my_battle_chara_show'])->middleware('CheckBinggan:show'); //查询自定义大乱斗角色
    Route::post('/my_battle_chara_set', [UserController::class, 'my_battle_chara_set'])->middleware('CheckBinggan:create'); //设定自定义大乱斗角色
    Route::post('/bank_deposit', [UserController::class, 'bank_deposit'])->middleware('CheckBinggan:create'); //往银行存款
    Route::post('/bank_withdraw', [UserController::class, 'bank_withdraw'])->middleware('CheckBinggan:create'); //从银行提款
    Route::post('/show_bank', [UserController::class, 'show_bank_deposit'])->middleware('CheckBinggan:show'); //查询银行存款
});

Route::post('/invite/redeem', [RegistrationInviteController::class, 'redeem'])->name('invite.redeem');

//Admin系列
Route::prefix('admin')->middleware('auth:sanctum')->group(function () {
    Route::post('/invites', [RegistrationInviteController::class, 'store'])->name('admin.invites.store');
    Route::post('/thread_delete', [AdminController::class, 'thread_delete']); //删主题
    Route::delete('/post_delete/{post_id}', [AdminController::class, 'post_delete']); //删帖
    Route::put('/post_recover/{post_id}', [AdminController::class, 'post_recover']); //恢复帖子
    Route::post('/post_delete_all', [AdminController::class, 'post_delete_all']); //删主题内该作者全部回帖
    Route::post('/user_ban', [AdminController::class, 'user_ban']); //碎饼
    Route::post('/user_lock', [AdminController::class, 'user_lock']); //封id（临时）
    Route::post('/set_banner', [AdminController::class, 'set_banner']); //设置版头
    Route::post('/check_post', [AdminController::class, 'check_post']); //查某个回复的用户的状态
    Route::post('/thread_set_top', [AdminController::class, 'thread_set_top']); //设置置顶
    Route::post('/thread_cancel_top', [AdminController::class, 'thread_cancel_top']); //取消置顶
    Route::post('/create_medal', [AdminController::class, 'create_medal']); //对用户发放成就
    Route::post('/set_user_olo', [AdminController::class, 'set_user_olo']); //对用户奖罚olo
    Route::get('/global_setting/{key?}', [AdminController::class, 'get_global_setting']); //读取全局变量
    Route::post('/set_global_setting', [AdminController::class, 'set_global_setting']); //设置全局变量
    // Route::post('/create_annoucement', [AdminController::class, 'create_annoucement']); //发布站内公告
    // Route::get('/annoucement', [AdminController::class, 'show_annoucements']); //查看站内公告
    // Route::delete('/annoucement/{annoucement_id}', [AdminController::class, 'del_annoucements']); //查看站内公告
    // Route::post('/check_jingfen', [AdminController::class, 'check_jingfen']); //查精分
    Route::post('/del_loudspeaker', [AdminController::class, 'del_loudspeaker']); //删除大喇叭
    Route::get('/actives', [AdminActivesController::class, 'show']); //查询管理员操作记录
    Route::post('/unlock_uuid', [AdminController::class, 'unlock_uuid']); //解锁一个用户注册的uuid限制
    Route::post('/transfer_thread', [AdminController::class, 'transfer_thread']); //解锁一个用户注册的uuid限制
    Route::post('/watermark_decode', [AdminController::class, 'watermark_decode']); //解混淆水印
    Route::get('/get_daily_data', [AdminController::class, 'get_daily_data']); //查询每日数据
});

//Accuse系列
Route::prefix('accuses')->middleware('auth:sanctum')->group(function () {
    Route::get('', [AccuseController::class, 'index'])->middleware('CheckBinggan:show'); //查看举报列表
    Route::post('', [AccuseController::class, 'store'])->middleware('CheckBinggan:create'); //提交举报
    Route::post('/{accuse}/hint', [AccuseController::class, 'hint']); //举报提示（只能由管理员操作）
    Route::post('/{accuse}/handle', [AccuseController::class, 'handle']); //处理举报（只能由管理员操作）
    Route::put('/{accuse}/uncertain', [AccuseController::class, 'uncertain']); //处理举报（只能由管理员操作）
});

//Forum系列
Route::prefix('forums')->middleware('auth:sanctum')->group(function () {
    Route::get('', [ForumController::class, 'index'])->withoutMiddleware('auth:sanctum'); //查看板块列表
    Route::get('/{forum_id}', [ForumController::class, 'show'])->middleware('CheckBinggan:show'); //查看板块内主题列表（包括预约主题）
});

//thread系列
Route::prefix('threads')->middleware('auth:sanctum')->group(function () {
    Route::get('/{Thread_id}', [ThreadController::class, 'show'])->middleware('CheckBinggan:show'); //查看主题
    Route::get('/{threadId}/first-post/edit', [ThreadFirstPostController::class, 'edit'])->whereNumber('threadId')->middleware('CheckBinggan:create');
    Route::put('/{threadId}/first-post', [ThreadFirstPostController::class, 'update'])->whereNumber('threadId')->middleware('CheckBinggan:create');
    Route::get('/{threadId}/first-post/history', [ThreadFirstPostController::class, 'history'])->whereNumber('threadId')->middleware('CheckBinggan:show');
    Route::post('/create', [ThreadController::class, 'create'])->middleware('CheckBinggan:create')->middleware('ThrottlePost')->middleware('RecordPostActivity'); //发新主题
    Route::delete('/delay/{Thread_id}', [ThreadController::class, 'delay_thread_withdraw'])->middleware('CheckBinggan:create'); //撤回预约主题
    Route::post('/change_color', [ThreadController::class, 'change_color'])->middleware('CheckBinggan:create'); //改标题颜色
});

//Post系列
Route::prefix('posts')->middleware('auth:sanctum')->group(function () {
    Route::get('/batch', [PostController::class, 'showBatch'])->middleware('CheckBinggan:show');
    Route::get('/{id}', [PostController::class, 'show'])->middleware('CheckBinggan:show'); //获得单个帖子数据
    Route::post('/create', [PostController::class, 'create'])->middleware('throttle:new_post')->middleware('CheckBinggan:create')->middleware('ThrottlePost'); //新帖子
    Route::delete('/{id}', [PostController::class, 'destroy'])->middleware('CheckBinggan:create'); //删除帖子
    Route::post('/create_roll', [PostController::class, 'create_roll'])->middleware('CheckBinggan:create'); //新roll点
    Route::put('/recover/{post_id}', [PostController::class, 'recover'])->middleware('CheckBinggan:create'); //恢复删除的帖子
});

//Vote系列
Route::prefix('votes')->middleware('auth:sanctum')->group(function () {
    Route::get('/{vote_id}', [VoteController::class, 'show'])->middleware('CheckBinggan:show'); //显示投票结果
    Route::post('', [VoteController::class, 'store'])->middleware('CheckBinggan:create');  //用户参与投票
});

//Gamble系列
Route::prefix('gambles')->middleware('auth:sanctum')->group(function () {
    Route::get('/{gamble_id}', [GambleController::class, 'show']); //显示菠菜结果
    Route::post('', [GambleController::class, 'store'])->middleware('CheckBinggan:create');  //用户投注
    Route::post('/close', [GambleController::class, 'close']);  //开奖菠菜（只能由管理员操作）
    Route::post('/repeal', [GambleController::class, 'repeal']);  //中止菠菜（只能由管理员操作）
});

//Crowd系列
Route::prefix('crowds')->middleware('auth:sanctum')->group(function () {
    Route::get('/{crowd_id}', [CrowdController::class, 'show']); //显示众筹结果
    Route::post('', [CrowdController::class, 'store'])->middleware('CheckBinggan:create');  //用户参加众筹
    Route::post('/repeal', [CrowdController::class, 'repeal']);  //中止众筹（只能由管理员操作）
});

//IncomeStatement系列
Route::prefix('income')->middleware('auth:sanctum')->group(function () {
    Route::post('/show_day', [UserController::class, 'income_show_day'])->middleware('CheckBinggan:show'); //查看olo收益表（当日）
    Route::get('/show_sum', [UserController::class, 'income_show_sum'])->middleware('CheckBinggan:show'); //查看olo收益表（合计）
    Route::post('/show_day_v2', [UserController::class, 'income_show_day_v2'])->middleware('CheckBinggan:show'); //查看olo收益表（当日）
    Route::get('/show_sum_v2', [UserController::class, 'income_show_sum_v2'])->middleware('CheckBinggan:show'); //查看olo收益表（合计）
});

//Hongbao系列
Route::prefix('hongbao')->middleware('auth:sanctum')->group(function () {
    Route::get('/{hongbao_id}', [HongbaoController::class, 'show'])->middleware('CheckBinggan:show'); //显示红包数据
    Route::post('/store', [HongbaoController::class, 'store'])->middleware('CheckBinggan:show'); //抢主题红包
});

//HongbaoPost系列
Route::prefix('hongbao_post')->middleware('auth:sanctum')->group(function () {
    Route::post('create', [HongbaoPostController::class, 'create'])->middleware('CheckBinggan:create'); //发出新回帖红包
    Route::post('store', [HongbaoPostController::class, 'store'])->middleware('CheckBinggan:create')->middleware('ThrottlePost')->middleware('RecordPostActivity'); //抢回帖红包
});

//Battle系列
Route::prefix('battles')->middleware('auth:sanctum')->group(function () {
    Route::get('/{battle_id}', [BattleController::class, 'show'])->middleware('CheckBinggan:show');  //获取大乱斗数据
    Route::post('', [BattleController::class, 'create'])->middleware('CheckBinggan:create')->middleware('ThrottlePost');  //用户发起大乱斗
    Route::post('/c_roll', [BattleController::class, 'challenger_roll'])->middleware('CheckBinggan:create');  //挑战者投色子
});

//Loudspeaker系列
Route::prefix('loudspeaker')->middleware('auth:sanctum')->group(function () {
    Route::get('/show', [UserController::class, 'show_loudspeaker'])->middleware('CheckBinggan:show'); //获取大喇叭信息
    Route::post('/create', [UserController::class, 'create_loudspeaker'])->middleware('CheckBinggan:create'); //发起大喇叭
    Route::post('/repeal', [UserController::class, 'repeal_loudspeaker'])->middleware('CheckBinggan:create'); //撤回大喇叭

});

//EmojiContest系列
Route::prefix('emoji_contest')->middleware('auth:sanctum')->group(function () {
    Route::get('/ranking', [EmojiConstestController::class, 'ranking'])->middleware('CheckBinggan:show'); //查询各组总票数排名
    Route::get('/{emoji_group_id}', [EmojiConstestController::class, 'show'])->where('emoji_group_id', '[0-9]+')->middleware('CheckBinggan:show'); //查询某表情包投票结果
    Route::get('/show_user_votes', [EmojiConstestController::class, 'show_user_votes'])->middleware('CheckBinggan:show'); //查询用户的投票结果
    Route::post('/user_vote', [EmojiConstestController::class, 'user_vote'])->middleware('CheckBinggan:create'); //用户投票
});

//各种杂项
Route::get('/new_binggan_enable', [CommonController::class, 'new_binggan_enable']); //已废弃
Route::get('/new_binggan_check', [CommonController::class, 'new_binggan_enable_check']);
Route::get('/home_banners', [CommonController::class, 'get_home_banners']);
Route::get('/captcha', [CommonController::class, 'get_captcha'])->middleware(['auth:sanctum', 'throttle:captcha_get']);
Route::get('/new_loudspeaker_enable', [CommonController::class, 'new_loudspeaker_enable']);
Route::post('/img_upload', [CommonController::class, 'img_upload'])->middleware(['auth:sanctum', 'CheckBinggan:create']); //上传图片
Route::post('/store_pool', [CommonController::class, 'store_hongbao_pool'])->middleware('auth:sanctum', 'CheckBinggan:create'); //投入祝福池
Route::get('/get_pool', [CommonController::class, 'get_hongbao_pool'])->middleware('auth:sanctum', 'CheckBinggan:show'); //获取祝福池信息
