import { expect, test, type Page } from '@playwright/test'
import { mockPage } from './fixtures/thread'

async function session(page: Page, current: () => string | null, open = true) {
    await page.route('**/api/session', route => route.fulfill({ json: {
        code: 200, data: { authenticated: !!current(), partition: current(), migration_open: open },
    } }))
}

async function legacy(page: Page) {
    await page.addInitScript(() => {
        if (sessionStorage.getItem('seeded')) return
        sessionStorage.setItem('seeded', 'true')
        localStorage.setItem('Token', 'test-pat')
        localStorage.setItem('Binggan', 'Synthetic')
        localStorage.setItem('userMyEmoji:Synthetic', '[]')
        localStorage.setItem('preference', 'saved')
    })
}

test('migration uses the body only and recovers the full menu credential without storing it', async ({ page }) => {
    await mockPage(page)
    await legacy(page)
    let partition: string | null = null
    await session(page, () => partition)
    let exchanges = 0
    let profiles = 0
    await page.route('**/sanctum/csrf-cookie', route => route.fulfill({ status: 204 }))
    await page.route('**/api/session/migrate', async route => {
        exchanges++
        expect(route.request().headers().authorization).toBeUndefined()
        expect(route.request().headers()['x-xsrf-token']).toBe('fixture')
        expect(route.request().postDataJSON()).toEqual({ legacy_token: 'test-pat', binggan: 'Synthetic' })
        partition = 'new-context'
        await route.abort()
    })
    await page.route('**/api/user/show', route => {
        profiles++
        expect(route.request().headers()['x-login-context']).toBe('new-context')
        expect(route.request().headers().authorization).toBeUndefined()
        expect(route.request().postDataJSON()).toEqual({ initialize: true })
        return route.fulfill({ json: { code: 200, data: {
            binggan: { nickname: 'tester', coin: 300 }, own_binggan: 'Synthetic',
            my_emoji_version: null, emoji_excluded: [], my_battle_chara: [],
            pingbici: { content_pingbici: [], title_pingbici: [], fjf_pingbici: [] },
        } } })
    })
    await page.goto('/thread/10001/1')
    for (const iteration of [1, 2]) {
        if (iteration === 2) await page.reload()
        await page.locator('img[src="/ui/user-center.png"]').hover()
        await expect(page.getByText('Synthetic', { exact: true })).toBeVisible()
        expect(profiles).toBe(iteration)
        expect(exchanges).toBe(1)
        expect(await page.evaluate(() => JSON.stringify(localStorage))).not.toMatch(/Synthetic|test-pat/)
        expect(await page.evaluate(() => localStorage.getItem('preference'))).toBe('saved')
    }
})

test('closed window clears legacy storage only once without sending credentials', async ({ page }) => {
    await legacy(page)
    await session(page, () => null, false)
    const writes: string[] = []
    page.on('request', request => { if (request.method() === 'POST') writes.push(request.url()) })
    await page.goto('/')
    await expect(page.getByPlaceholder('请输入饼干')).toBeVisible()
    expect(await page.evaluate(() => localStorage.getItem('preference'))).toBeNull()
    await page.evaluate(() => localStorage.setItem('preference', 'new'))
    await page.reload()
    await expect(page.getByPlaceholder('请输入饼干')).toBeVisible()
    expect(await page.evaluate(() => localStorage.getItem('preference'))).toBe('new')
    expect(writes).toEqual([])
})

for (const next of [null, 'different']) {
    test('preserves drafts after another tab changes authentication to ' + next, async ({ page, context }) => {
        await mockPage(page)
        let identity: string | null = 'original'
        await session(page, () => identity)
        await page.goto('/thread/10001/1')
        await page.getByPlaceholder('正文内容').fill('只留在内存的草稿')
        const other = await context.newPage()
        await other.goto('/privacy/android')
        identity = next
        await other.evaluate(() => localStorage.setItem('web-login-changed', '1'))
        await expect(page.getByRole('button', { name: '复制未发送内容' })).toBeVisible()
        await expect(page.locator('textarea[readonly]')).toHaveValue('只留在内存的草稿')
        await expect(page.getByRole('button', { name: next ? '刷新页面' : '重新登录' })).toHaveCount(1)
        expect(await page.evaluate(() => JSON.stringify(localStorage))).not.toContain('只留在内存的草稿')
    })
}

test('419 verifies the session without replaying the submitted reply', async ({ page }) => {
    await mockPage(page)
    let attempts = 0
    await page.route('**/sanctum/csrf-cookie', route => route.fulfill({ status: 204 }))
    await page.route('**/api/posts/create', route => {
        attempts++
        expect(route.request().headers()['x-login-context']).toBe('fixture')
        expect(route.request().postDataJSON()).not.toHaveProperty('binggan')
        return route.fulfill({ status: 419, json: { code: 419 } })
    })
    await page.goto('/thread/10001/1')
    await page.getByPlaceholder('正文内容').fill('保留我的回复')
    await page.getByRole('button', { name: '提交', exact: true }).click()
    await expect(page.getByText('页面验证已过期，请核实结果后手动重试')).toBeVisible()
    await expect(page.getByPlaceholder('正文内容')).toHaveValue('保留我的回复')
    expect(attempts).toBe(1)
})

test('migration refuses redirects and preserves credentials when the outcome is unknown', async ({ page }) => {
    await mockPage(page)
    await legacy(page)
    await session(page, () => null)
    let redirected = false
    page.on('request', request => {
        if (request.url().endsWith('/api/redirected')) redirected = true
    })
    await page.route('**/sanctum/csrf-cookie', route => route.fulfill({ status: 204 }))
    await page.route('**/api/session/migrate', route => route.fulfill({
        status: 307, headers: { Location: '/api/redirected' },
    }))
    await page.goto('/')
    await expect(page.getByText('未能确认登录状态，点击重试')).toBeVisible()
    expect(redirected).toBe(false)
    expect(await page.evaluate(() => localStorage.Token)).toBe('test-pat')
})

test('rate limited migration keeps credentials for a manual retry', async ({ page }) => {
    await mockPage(page)
    await legacy(page)
    await session(page, () => null)
    await page.route('**/sanctum/csrf-cookie', route => route.fulfill({ status: 204 }))
    await page.route('**/api/session/migrate', route => route.fulfill({ status: 429 }))
    await page.goto('/')
    await expect(page.getByText('未能确认登录状态，点击重试')).toBeVisible()
    expect(await page.evaluate(() => [localStorage.Token, localStorage.Binggan])).toEqual(['test-pat', 'Synthetic'])
})

test('confirmed 401 protects the draft without resubmitting', async ({ page }) => {
    await mockPage(page)
    let current: string | null = 'fixture'
    await session(page, () => current)
    let attempts = 0
    await page.route('**/api/posts/create', route => {
        attempts++
        current = null
        return route.fulfill({ status: 401, json: { code: 401 } })
    })
    await page.goto('/thread/10001/1')
    await page.getByPlaceholder('正文内容').fill('未发送')
    await page.getByRole('button', { name: '提交', exact: true }).click()
    await expect(page.locator('textarea[readonly]')).toHaveValue('未发送')
    expect(attempts).toBe(1)
})

test('cancelling logout preserves a draft and confirmation sends one request', async ({ page }) => {
    await mockPage(page)
    let current: string | null = 'fixture'
    await session(page, () => current)
    let logouts = 0
    await page.route('**/api/logout', route => {
        logouts++
        current = null
        return route.fulfill({ json: { code: 200 } })
    })
    await page.goto('/thread/10001/1')
    const editor = page.getByPlaceholder('正文内容')
    await editor.fill('退出前的草稿')
    for (const name of ['取消', '确定']) {
        await page.locator('img[src="/ui/user-center.png"]').hover()
        await page.getByText('退出饼干', { exact: true }).first().click()
        await expect(page.locator('textarea[readonly]')).toHaveValue('退出前的草稿')
        await page.getByRole('button', { name, exact: true }).click()
        if (name === '取消') {
            await expect(page.locator('textarea[readonly]')).toHaveCount(0)
            await expect(editor).toHaveValue('退出前的草稿')
            expect(logouts).toBe(0)
        }
    }
    await expect(page.getByPlaceholder('请输入饼干')).toBeVisible()
    expect(logouts).toBe(1)
})

test('a second storage change supersedes the pending session probe', async ({ page }) => {
    await mockPage(page)
    await session(page, () => 'original')
    await page.goto('/thread/10001/1')
    await page.getByPlaceholder('正文内容').fill('不能交给新账号')
    let release!: () => void
    const pending = new Promise<void>(resolve => { release = resolve })
    let probes = 0
    await page.route('**/api/session', async route => {
        const partition = ++probes === 1 ? 'original' : 'new'
        if (partition === 'original') await pending
        await route.fulfill({ json: { code: 200, data: { authenticated: true, partition, migration_open: true } } })
    })
    const notify = () => page.evaluate(() => window.dispatchEvent(new StorageEvent('storage', { key: 'web-login-changed' })))
    await notify()
    await expect.poll(() => probes).toBe(1)
    await notify()
    release()
    await expect(page.getByRole('button', { name: '刷新页面' })).toHaveCount(1)
    await expect(page.locator('textarea[readonly]')).toHaveValue('不能交给新账号')
    expect(probes).toBe(2)
})

for (const confirmed of [true, false]) {
    test('only an explicit migration rejection clears legacy credentials, confirmed=' + confirmed, async ({ page }) => {
        await mockPage(page)
        await legacy(page)
        await session(page, () => null)
        await page.route('**/sanctum/csrf-cookie', route => route.fulfill({ status: 204 }))
        await page.route('**/api/session/migrate', route => route.fulfill(confirmed
            ? { status: 401, json: { code: 21401 } }
            : { status: 401, body: 'Proxy authentication required' }))
        await page.goto('/')
        if (confirmed) await expect(page.getByPlaceholder('请输入饼干')).toBeVisible()
        else await expect(page.getByText('未能确认登录状态，点击重试')).toBeVisible()
        expect(await page.evaluate(() => localStorage.getItem('Token'))).toBe(confirmed ? null : 'test-pat')
    })
}

for (const mode of ['clipboard', 'fallback', 'manual']) {
    test('draft copy after session expiry uses ' + mode, async ({ page }) => {
        await mockPage(page)
        await page.addInitScript(mode => {
            Object.defineProperty(navigator, 'clipboard', {
                configurable: true,
                value: mode === 'fallback' ? undefined : {
                    async writeText(value: string) {
                        if (mode === 'manual') throw new DOMException('Denied', 'NotAllowedError')
                        document.body.dataset.copied = value
                    },
                },
            })
            document.execCommand = command => {
                const el = document.activeElement
                if (command !== 'copy' || mode !== 'fallback' || !(el instanceof HTMLTextAreaElement)) return false
                document.body.dataset.copied = el.value.slice(el.selectionStart, el.selectionEnd)
                return true
            }
        }, mode)
        let identity: string | null = 'original'
        await session(page, () => identity)
        await page.goto('/thread/10001/1')
        const text = '第一行草稿\n第二行'
        await page.getByPlaceholder('正文内容').fill(text)
        identity = null
        await page.evaluate(() => window.dispatchEvent(new StorageEvent('storage', { key: 'web-login-changed' })))
        await page.getByRole('button', { name: '复制未发送内容' }).click()
        await expect(page.getByText('请先保存尚未发表的内容', { exact: true })).toHaveCount(0)
        const draft = page.locator('textarea[readonly]')
        await expect(draft).toHaveValue(text)
        if (mode === 'manual') {
            await expect(page.getByText('请手动选择并复制上方文字')).toBeVisible()
            await expect(draft).toBeFocused()
            expect(await draft.evaluate((el: HTMLTextAreaElement) => el.value.slice(el.selectionStart, el.selectionEnd))).toBe(text)
            await expect(page.getByText('已复制', { exact: true })).toHaveCount(0)
        } else {
            await expect(page.getByText('已复制', { exact: true })).toBeVisible()
            await expect(page.locator('body')).toHaveAttribute('data-copied', text)
        }
    })
}
