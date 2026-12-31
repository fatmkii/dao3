import type { Page } from '@playwright/test'

export async function mockSession(page: Page, current: () => string | null = () => 'fixture') {
    await page.context().route('**/api/session', route => {
        const partition = current()
        return route.fulfill({ json: { code: 200, data: {
            authenticated: Boolean(partition), partition, migration_open: false,
        } } })
    })
    await page.context().addInitScript(() => { document.cookie = 'XSRF-TOKEN=fixture; Path=/' })
}
