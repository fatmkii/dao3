import { mockSession } from './session';
import type { Page } from '@playwright/test';

const forum = {
    id: 1, sub_id: 0, name: '测试岛', description: '', status: 1, is_anonymous: 0,
    accessible_coin: 0, is_nissin: 0, banners: [], default_heads: 1, deleted_at: null,
};
const thread = {
    id: 10001, sub_id: 0, forum_id: 1, title: '不可变标题', sub_title: '', nickname: '原始昵称',
    random_heads_group: 1, posts_num: 0, vote_question_id: null, gamble_question_id: null,
    crowd_id: null, hongbao_id: null, title_color: null, anti_jingfen: false,
    nissin_date: null, has_nissined: false, can_battle: false, is_delay: false,
    locked_by_coin: 0, is_private: false, is_your_thread: true,
    can_edit_first_post: true, can_view_first_post_history: true,
    created_at: '2026-10-01 10:00:00', updated_at: '2026-10-01 11:00:00',
};
const firstPost = {
    nickname: '原始昵称', content: '原始正文', content_version: 0, random_head: 1, created_by_admin: 0,
    is_deleted: 0, created_binggan_hash: null,
};
export const context = { thread_data: thread, forum_data: forum, first_post: firstPost, watermark_string: 'test-watermark' };

export async function mockPage(page: Page, owner = true) {
    await mockSession(page);
    await page.route('**://*/api/**', async route => {
        if (new URL(route.request().url()).pathname === '/api/session') return route.fallback();
        const path = new URL(route.request().url()).pathname;
        let data: unknown = [];
        if (path === '/api/user/show') {
            data = {
                binggan: { nickname: '当前昵称', admin: 0, admin_forums: [], coin: 3000, coin_in_bank: 0,
                    use_pingbici: false, new_msg: false, user_lv: 1, locked_ttl: 0 },
                my_battle_chara: [], my_emoji_version: null, emoji_excluded: [],
                pingbici: { content_pingbici: [], fjf_pingbici: [], title_pingbici: [] },
            };
        } else if (path === '/api/user/my_emoji') {
            data = { my_emoji_version: null, my_emoji: [] };
        } else if (path === '/api/forums/') {
            data = [forum];
        } else if (path.endsWith('/first-post/edit')) {
            data = context;
        } else if (path.endsWith('/first-post/history')) {
            const currentPage = Number(new URL(route.request().url()).searchParams.get('page') ?? 1);
            data = { ...context, pagination: { currentPage, lastPage: 2, total: 21 }, versions: currentPage === 1 ? [
                { version: 0, content: '<style>body { background: red }</style>原始正文\n<b>原始排版</b>', version_at: '2026-10-01 10:00:00', is_current: false },
                { version: 1, content: '修改后的正文', version_at: '2026-10-02 10:00:00', is_current: false },
            ] : [{ version: 20, content: '最新正文', version_at: '2026-10-03 10:00:00', is_current: true }] };
        } else if (path === '/api/threads/10001') {
            data = { ...context, thread_data: { ...thread, is_your_thread: owner, can_edit_first_post: owner },
                posts_data: { currentPage: 1, lastPage: 1, data: [{
                    ...firstPost, id: 1000001, thread_id: 10001, floor: 0, is_your_post: owner,
                    created_at: thread.created_at, battle_id: null, hongbao_id: null, hongbao_data: null, edit_count: 2,
                }] }, your_post_floors: [],
            };
        }
        await route.fulfill({ json: { code: 200, message: 'success', data } });
    });
}
