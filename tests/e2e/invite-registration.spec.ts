import { mockSession } from './fixtures/session';
import { expect, test, type Page } from '@playwright/test';

const inviteCode = 'f1'.repeat(16);

async function mockAccount(page: Page, admin = 0) {
    await page.route('**/api/user/show', route => route.fulfill({
        json: {
            code: 200,
            data: {
                binggan: { admin, admin_forums: [], nickname: '测试账号', coin: 300 },
                pingbici: { content_pingbici: [], fjf_pingbici: [], title_pingbici: [] },
                my_battle_chara: [],
                my_emoji_version: null,
                emoji_excluded: [],
            },
        },
    }));
    await page.route('**/api/user/my_emoji', route => route.fulfill({
        json: { code: 200, data: { my_emoji_version: null, my_emoji: [] } },
    }));
}

test('a guest claims a binggan from the direct invite page and signs in', async ({ page }) => {
    await page.addInitScript(() => {
        const original = Storage.prototype.setItem;
        Storage.prototype.setItem = function (key, value) {
            if (key === 'web-login-changed') throw new DOMException('Full', 'QuotaExceededError');
            original.call(this, key, value);
        };
    });
    let session: string | null = null;
    await mockSession(page, () => session);
    await mockAccount(page);
    const submittedCodes: string[] = [];
    await page.route('**/api/invite/redeem', route => {
        const { invite_code } = route.request().postDataJSON();
        submittedCodes.push(invite_code);
        if (invite_code === inviteCode) session = 'claimed';
        return route.fulfill({
            json: invite_code === inviteCode
                ? { code: 200, data: { binggan: 'newCookie' } }
                : { code: 21403, message: '邀请码无效、已使用或已过期。' },
        });
    });

    await page.goto('/invite');
    const input = page.getByRole('textbox', { name: '邀请码' });
    const claim = page.getByRole('button', { name: '领取饼干', exact: true });
    await expect(claim).toBeDisabled();
    await input.fill('00'.repeat(16));
    await claim.click();
    await expect(page.getByText(/邀请码无效、已使用或已过期/)).toBeVisible();
    await expect(input).toHaveValue('00'.repeat(16));

    await input.fill(` ${inviteCode} `);
    await input.press('Enter');
    await expect(page.getByText('欢迎加入小火锅！')).toBeVisible();
    await expect(page.getByText('newCookie', { exact: true })).toBeVisible();
    expect(submittedCodes).toEqual(['00'.repeat(16), inviteCode]);
    expect(await page.evaluate(() => [localStorage.getItem('Binggan'), localStorage.getItem('Token')]))
        .toEqual([null, null]);

    await page.getByRole('button', { name: '已保存饼干', exact: true }).click();
    await expect(page).toHaveURL(new URL('/', page.url()).href);
    await page.goto('/invite');
    await expect(page.getByText('请先退出当前饼干，再打开此页领取。')).toBeVisible();
    await expect(claim).toHaveCount(0);
});

test('a super admin can cancel, confirm and copy an invite for a repeat email', async ({ page }) => {
    await mockAccount(page, 99);
    await page.route(url => url.pathname === '/api/admin/actives', route => route.fulfill({
        json: { code: 200, data: { data: [], last_page: 1 } },
    }));
    await mockSession(page);
    await page.addInitScript(() => {
        Object.defineProperty(navigator, 'clipboard', {
            value: {
                async writeText(text: string) {
                    sessionStorage.setItem('copiedInvite', text);
                },
            },
        });
    });
    const requests: Array<{ email: string | null, confirm_duplicate: boolean }> = [];
    await page.route('**/api/admin/invites', route => {
        const payload = route.request().postDataJSON();
        requests.push(payload);
        return route.fulfill({
            json: {
                code: 200,
                data: payload.confirm_duplicate
                    ? { invite_code: inviteCode, expires_at: '2026-12-09T12:00:00+08:00' }
                    : { requires_confirmation: true, redeemed_count: 1, active_unused_count: 2 },
            },
        });
    });

    await page.goto('/admin-center');
    await page.getByText('超管操作', { exact: true }).click();
    const email = page.getByRole('textbox', { name: '邮箱（选填）' });
    const generate = page.getByRole('button', { name: '生成邀请码', exact: true });
    const dialog = page.getByRole('dialog');
    await email.fill(' Member@example.com ');
    await generate.click();
    await expect(dialog).toContainText('已领取 1 次，还有 2 个仍有效的未用邀请码');
    await dialog.getByRole('button', { name: '取消' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByRole('button', { name: '复制邀请码' })).toHaveCount(0);
    expect(requests).toHaveLength(1);

    await generate.click();
    await dialog.getByRole('button', { name: '确定生成' }).click();
    await expect(dialog).toBeHidden();
    await expect(page.getByText(inviteCode, { exact: true })).toBeVisible();
    await expect(page.getByText('2026-12-09 12:00:00 到期')).toBeVisible();
    await page.getByRole('button', { name: '复制邀请码' }).click();
    await expect.poll(() => page.evaluate(() => sessionStorage.getItem('copiedInvite'))).toBe(inviteCode);
    expect(requests).toEqual([
        { email: 'Member@example.com', confirm_duplicate: false },
        { email: 'Member@example.com', confirm_duplicate: false },
        { email: 'Member@example.com', confirm_duplicate: true },
    ]);
});
