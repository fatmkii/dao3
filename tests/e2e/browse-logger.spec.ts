import { mockSession } from './fixtures/session';
import { expect, test, type BrowserContext, type Page } from '@playwright/test';

const threadId = 123;

const forum = {
    id: 1,
    sub_id: 0,
    name: '浏览进度测试岛',
    description: 'test forum',
    status: 1,
    is_anonymous: 0,
    accessible_coin: 0,
    is_nissin: 0,
    banners: [],
    default_heads: 0,
    deleted_at: null,
};

const thread = {
    id: threadId,
    sub_id: 0,
    forum_id: forum.id,
    vote_question_id: null,
    gamble_question_id: null,
    crowd_id: null,
    hongbao_id: null,
    nickname: '测试用户',
    title: '浏览进度测试主题',
    sub_title: '',
    random_heads_group: 1,
    posts_num: 599,
    title_color: null,
    anti_jingfen: false,
    nissin_date: null,
    has_nissined: false,
    can_battle: false,
    is_delay: false,
    locked_by_coin: 0,
    is_private: false,
    created_at: '2026-09-04 12:00:00',
    updated_at: '2026-09-04 12:00:00',
};

function post(floor: number) {
    return {
        id: 1000 + floor,
        created_at: '2026-09-04 12:00:00',
        is_deleted: 0,
        thread_id: threadId,
        battle_id: null,
        hongbao_id: null,
        floor,
        random_head: 0,
        created_by_admin: 0,
        content: `浏览进度测试楼层 ${floor}`,
        nickname: '测试用户',
        is_your_post: false,
        hongbao_data: null,
    };
}

async function mockBrowseLoggerApis(page: Page | BrowserContext, getLastPage = () => 3) {
    await page.route('**/api/user/show', (route) => route.fulfill({
        json: {
            code: 200,
            message: 'success',
            data: {
                binggan: {
                    nickname: '测试用户',
                    coin: 0,
                    coin_in_bank: 0,
                    use_pingbici: false,
                    new_msg: false,
                    user_lv: 0,
                    locked_ttl: 0,
                },
                my_battle_chara: [],
                pingbici: {
                    content_pingbici: [],
                    fjf_pingbici: [],
                    title_pingbici: [],
                },
                my_emoji_version: null,
                emoji_excluded: [],
            },
        },
    }));
    await page.route('**/api/forums/**', async (route) => {
        const path = new URL(route.request().url()).pathname;

        if (path === '/api/forums/') {
            await route.fulfill({ json: { code: 200, message: 'success', data: [forum] } });
            return;
        }

        await route.fulfill({
            json: {
                code: 200,
                message: 'success',
                data: {
                    forum_data: forum,
                    threads_data: { currentPage: 1, lastPage: 1, data: [thread] },
                    subtitles_exclude: null,
                },
            },
        });
    });
    await page.route(`**/api/threads/${threadId}**`, (route) => {
        const params = new URL(route.request().url()).searchParams;
        const lastPage = params.has('search_content') ? 1 : getLastPage();
        const currentPage = params.get('page') === 'latest' ? lastPage : Number(params.get('page') ?? 1);
        const floors = Array.from({ length: 200 }, (_, index) => post(index + (currentPage - 1) * 200));
        return route.fulfill({
            json: {
                code: 200,
                message: 'success',
                data: {
                    forum_data: forum,
                    thread_data: { ...thread, posts_num: getLastPage() * 200 - 1 },
                    posts_data: {
                        currentPage,
                        lastPage,
                        data: currentPage === 1 ? floors : [post(0), ...floors],
                    },
                    your_post_floors: [],
                    watermark_string: 'test-watermark',
                },
            },
        });
    });
    await page.route('**/api/loudspeaker/show**', (route) => route.fulfill({
        json: { code: 200, message: 'success', data: [] },
    }));
}

async function initializeStorage(page: Page, floor: number) {
    await mockSession(page);
    await page.addInitScript(({ id, initialFloor }) => {
        if (sessionStorage.getItem('browseFixtureInitialized')) return;
        sessionStorage.setItem('browseFixtureInitialized', 'true');
        localStorage.setItem('sessionEmoji:fixture', JSON.stringify({
            version: null,
            emojis: [],
        }));
        if (!localStorage.getItem('browseLogger:fixture')) {
            localStorage.setItem('browseLogger:fixture', JSON.stringify({
                [id]: { expireTime: Date.now() + 86_400_000, floor: initialFloor },
            }));
        }
    }, { id: threadId, initialFloor: floor });
}

test('continue reading uses the latest progress after a refresh', async ({ page }) => {
    await initializeStorage(page, 210);
    await mockBrowseLoggerApis(page);

    await page.goto(`/forum/${forum.id}`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('button', { name: /210楼/ }).click();

    await expect(page).toHaveURL(new RegExp(`/thread/${threadId}/2$`));
    await expect(page.getByText('№210', { exact: true })).toBeInViewport();

    await page.evaluate(({ id }) => {
        localStorage.setItem('browseLogger:fixture', JSON.stringify({
            [id]: { expireTime: Date.now() + 86_400_000, floor: 260 },
        }));
    }, { id: threadId });
    await page.reload({ waitUntil: 'domcontentloaded' });

    await expect(page).toHaveURL(new RegExp(`/thread/${threadId}/2$`));
    await expect(page.getByText('№260', { exact: true })).toBeInViewport();
});

test('an explicit floor hash remains stable after a refresh', async ({ page }) => {
    await initializeStorage(page, 260);
    await mockBrowseLoggerApis(page);

    await page.goto(`/thread/${threadId}/2#f_220`, { waitUntil: 'domcontentloaded' });

    await expect(page).toHaveURL(new RegExp(`/thread/${threadId}/2#f_220$`));
    await expect(page.getByText('№220', { exact: true })).toBeInViewport();

    await page.reload({ waitUntil: 'domcontentloaded' });

    await expect(page).toHaveURL(new RegExp(`/thread/${threadId}/2#f_220$`));
    await expect(page.getByText('№220', { exact: true })).toBeInViewport();
});

async function openHistory(page: Page) {
    const expand = page.getByRole('button', { name: '展开侧栏' });
    const history = page.getByRole('button', { name: '浏览历史' });
    await expect(expand.or(history).first()).toBeVisible();
    if (await expand.isVisible()) await expand.click();
    await history.click();
    const dialog = page.getByRole('dialog', { name: '浏览历史' });
    await expect(dialog).toBeVisible();
    return dialog;
}

test('history uses local data and offers all three jumps in the sidebar', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await initializeStorage(page, 260);
    let lastPage = 3;
    await mockBrowseLoggerApis(page, () => lastPage);
    await page.goto(`/forum/${forum.id}`);
    await expect(page.getByRole('button', { name: '展开侧栏' })).toBeVisible();
    await expect(page.getByRole('button', { name: '浏览历史' })).toBeHidden();
    const threadRequests: (string | null)[] = [];
    page.on('request', (request) => {
        const url = new URL(request.url());
        if (url.pathname === `/api/threads/${threadId}`) threadRequests.push(url.searchParams.get('page'));
    });
    const empty = await openHistory(page);
    await expect(empty.getByText('暂无浏览历史')).toBeVisible();
    expect(threadRequests).toEqual([]);
    await page.keyboard.press('Escape');

    await page.getByRole('button', { name: /260楼/ }).click();
    await expect(page.getByText('№260', { exact: true })).toBeInViewport();
    await page.evaluate(() => window.scrollTo(0, 0));
    const samePage = await openHistory(page);
    const beforeResume = threadRequests.length;
    await samePage.getByRole('link', { name: '浏览到 260 楼' }).click();
    await expect(samePage).toBeHidden();
    await expect(page.getByText('№260', { exact: true })).toBeInViewport();
    expect(threadRequests).toHaveLength(beforeResume);

    lastPage = 4;
    const beforeLatest = threadRequests.length;
    const latest = (await openHistory(page)).getByRole('link', { name: '最新一页' });
    expect(threadRequests).toHaveLength(beforeLatest);
    await expect(latest).toHaveAttribute('href', `/thread/${threadId}/latest`);
    await latest.click();
    await expect(page).toHaveURL(new RegExp(`/thread/${threadId}/4$`));
    await expect(page.getByText('№600', { exact: true })).toBeAttached();
    expect(threadRequests.slice(beforeLatest)).toEqual(['latest']);

    lastPage = 5;
    await page.keyboard.press('Control+x');
    await expect(page.getByText(`${thread.title} [999]`)).toBeVisible();
    await expect(page).toHaveURL(new RegExp(`/thread/${threadId}/4$`));
    expect(threadRequests.slice(beforeLatest)).toEqual(['latest', '4']);
    await (await openHistory(page)).getByRole('link', { name: thread.title }).click();
    await expect(page).toHaveURL(new RegExp(`/thread/${threadId}$`));
    await expect(page.getByText('№1', { exact: true })).toBeAttached();

    await page.goto(`/forum/${forum.id}`);
    await (await openHistory(page)).getByRole('link', { name: '浏览到 260 楼' }).click();
    await expect(page.getByText('№260', { exact: true })).toBeInViewport();
});

test('history deduplicates visits, renews progress and hides expired entries', async ({ page }) => {
    await initializeStorage(page, 210);
    await mockBrowseLoggerApis(page);
    const now = Date.now();
    await page.clock.setFixedTime(now);
    const longTitle = '上次浏览的长标题'.repeat(20);
    await page.goto(`/forum/${forum.id}`);
    await page.evaluate(({ now, longTitle }) => {
        const entry = (title: string, visitedAt: number) => ({
            floor: 0, expireTime: visitedAt + 86_400_000, visit: { title, lastPage: 1, visitedAt },
        });
        const log = JSON.parse(localStorage.getItem('browseLogger:fixture')!);
        log[124] = entry(longTitle, now - 1000);
        log[125] = entry('已过期的主题', now - 86_400_000);
        localStorage.setItem('browseLogger:fixture', JSON.stringify(log));
    }, { now, longTitle });
    await page.goto(`/thread/${threadId}/2`);
    await expect(page.getByText('№210', { exact: true })).toBeInViewport();
    await page.clock.setFixedTime(now + 5000);
    await page.locator('#f_250').evaluate(element => {
        window.scrollBy(0, element.getBoundingClientRect().top - 95);
    });
    await expect.poll(() => page.evaluate(id => JSON.parse(localStorage.getItem('browseLogger:fixture')!)[id], threadId))
        .toMatchObject({ floor: 250, expireTime: now + 5000 + 86_400_000, visit: { visitedAt: now + 5000 } });

    await page.clock.setFixedTime(now + 10_000);
    await page.goto(`/thread/${threadId}?search=回复`);
    await expect(page.getByText('№1', { exact: true })).toBeAttached();
    await page.setViewportSize({ width: 390, height: 844 });
    const dialog = await openHistory(page);
    await expect(dialog.getByRole('listitem')).toHaveCount(2);
    const first = dialog.getByRole('listitem').first();
    await expect(first.getByRole('link', { name: thread.title })).toBeVisible();
    await expect(first.getByRole('link', { name: '浏览到 250 楼' })).toBeVisible();
    await expect(first.getByRole('link', { name: '最新一页' })).toHaveAttribute('href', `/thread/${threadId}/latest`);
    const longLink = dialog.getByRole('link', { name: longTitle });
    await expect(longLink).toBeVisible();
    expect(await longLink.locator('.n-ellipsis').evaluate(element => element.scrollWidth > element.clientWidth)).toBe(true);
    await expect.poll(() => page.evaluate(id => JSON.parse(localStorage.getItem('browseLogger:fixture')!)[id], threadId))
        .toMatchObject({ floor: 250, expireTime: now + 10_000 + 86_400_000, visit: { visitedAt: now + 10_000 } });

    await page.route('**/api/threads/124**', route =>
        route.fulfill({ json: { code: 23410, message: '主题已被日清' } }));
    await dialog.getByRole('listitem').filter({ hasText: longTitle }).getByRole('link', { name: '最新一页' }).click();
    await expect(page.getByText('主题已被日清', { exact: true })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect((await openHistory(page)).getByRole('link', { name: longTitle })).toBeVisible();
});

test('history keeps only the ten most recent topics and preserves older reading progress', async ({ page }) => {
    await initializeStorage(page, 210);
    await mockBrowseLoggerApis(page);
    await page.goto(`/forum/${forum.id}`, { waitUntil: 'domcontentloaded' });
    await page.getByRole('button', { name: /210楼/ }).waitFor();
    await page.evaluate(id => {
        const log = JSON.parse(localStorage.getItem('browseLogger:fixture')!);
        const now = Date.now();
        for (let index = 1; index <= 12; index++) {
            const visitedAt = now - (13 - index) * 1000;
            log[id + index] = {
                floor: index,
                expireTime: visitedAt + 86_400_000,
                visit: { title: `历史主题 ${index}`, lastPage: 1, visitedAt },
            };
        }
        localStorage.setItem('browseLogger:fixture', JSON.stringify(log));
    }, threadId);

    const dialog = await openHistory(page);
    await expect(dialog.getByRole('listitem')).toHaveCount(10);
    await expect(dialog.getByRole('listitem').first().getByRole('link', { name: '历史主题 12' })).toBeVisible();
    await expect(dialog.getByRole('link', { name: '历史主题 2', exact: true })).toHaveCount(0);
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();

    await page.getByRole('button', { name: /210楼/ }).click();
    await expect(page.getByText('№210', { exact: true })).toBeInViewport();
    const updated = await openHistory(page);
    await expect(updated.getByRole('listitem')).toHaveCount(10);
    await expect(updated.getByRole('listitem').first().getByRole('link', { name: thread.title })).toBeVisible();
    await expect(updated.getByRole('link', { name: '历史主题 3', exact: true })).toHaveCount(0);
    const saved = await page.evaluate(id => {
        const log = JSON.parse(localStorage.getItem('browseLogger:fixture')!);
        return { count: Object.values(log).filter(entry => (entry as { visit?: unknown }).visit).length, older: log[id + 3] };
    }, threadId);
    expect(saved.count).toBe(10);
    expect(saved.older.floor).toBe(3);
    expect(saved.older.visit).toBeUndefined();
});

test('history follows the new-window setting and logout clears its reading progress', async ({ page }) => {
    await initializeStorage(page, 210);
    await page.addInitScript(() => localStorage.setItem('new_window_to_post', 'true'));
    await mockBrowseLoggerApis(page.context());
    await page.route('**/api/logout', route => route.fulfill({ json: { code: 200, data: {} } }));
    await page.goto(`/thread/${threadId}/2`);
    await expect(page.getByText('№210', { exact: true })).toBeInViewport();
    const dialog = await openHistory(page);
    const link = dialog.getByRole('link', { name: '最新一页' });
    await expect(link).toHaveAttribute('target', '_blank');
    const popup = page.waitForEvent('popup');
    await link.click();
    const tab = await popup;
    await expect(tab).toHaveURL(new RegExp(`/thread/${threadId}/3$`));
    await tab.close();
    await expect(dialog).toBeHidden();

    await page.locator('img[src="/ui/user-center.png"]').click();
    await page.getByText('退出饼干', { exact: true }).click();
    await page.getByRole('button', { name: '确定', exact: true }).click();
    await expect(page).toHaveURL(/\/$/);
    expect(await page.evaluate(() => localStorage.getItem('browseLogger:fixture'))).toBeNull();
});
