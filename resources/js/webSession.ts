import { onActivated } from 'vue'
import { isAndroidApp } from './androidAuth'
import { protectDrafts } from './func/drafts'

interface Status {
    authenticated: boolean
    partition: string | null
    migration_open: boolean
}

let partition: string | null = null
let blocked = false
let claiming = false
let revision = 0
let checking: Promise<void> | undefined
let csrfRequest: Promise<void> | undefined
const notice = 'web-login-changed'
const accept = { Accept: 'application/json' }

export const loginContext = () => partition
export const sessionBlocked = () => blocked

async function probe(): Promise<Status> {
    const response = await fetch('/api/session', { headers: accept, redirect: 'error', cache: 'no-store', signal: AbortSignal.timeout(15000) })
    if (!response.ok) throw new Error()
    const { code, data } = await response.json()
    if (code !== 200 || typeof data?.authenticated !== 'boolean' ||
        typeof data.migration_open !== 'boolean' || data.authenticated !== Boolean(data.partition)) throw new Error()
    return data
}

function csrfCookie() {
    const pair = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='))
    return pair && decodeURIComponent(pair.slice('XSRF-TOKEN='.length))
}

export async function csrf(force = false) {
    if (force || !csrfCookie()) {
        csrfRequest ??= fetch('/sanctum/csrf-cookie', { headers: accept, redirect: 'error', cache: 'no-store', signal: AbortSignal.timeout(15000) })
            .then(response => { if (!response.ok) throw new Error() })
            .finally(() => { csrfRequest = undefined })
        await csrfRequest
    }
    const token = csrfCookie()
    if (!token) throw new Error('无法初始化登录，请检查浏览器 Cookie 设置')
    return token
}

export function clearLegacy() {
    for (const key of Object.keys(localStorage)) {
        if (['Binggan', 'Token', 'browseLogger'].includes(key) ||
            key.startsWith('userMyEmoji:') || key.startsWith('alova.')) localStorage.removeItem(key)
    }
}

export function notifyLoginChange(created = false) {
    claiming = created
    clearLegacy()
    try {
        localStorage.setItem(notice, String(Date.now()) + '-' + Math.random())
    } catch {
        // A full storage quota must not prevent delivery of a newly claimed binggan.
    }
}

export function endLocalSession() {
    blocked = true
    partition = null
    window.dispatchEvent(new Event('forum-session-ended'))
}

async function restore() {
    let status = await probe()
    const legacy_token = localStorage.getItem('Token')
    const binggan = localStorage.getItem('Binggan')
    if (!status.authenticated && (legacy_token || binggan)) {
        if (!status.migration_open) {
            localStorage.clear()
        } else if (legacy_token && binggan) {
            let invalid = false
            try {
                const token = await csrf(true)
                status = await probe()
                if (!status.authenticated && status.migration_open) {
                    const response = await fetch('/api/session/migrate', {
                        method: 'POST', redirect: 'error', cache: 'no-store', signal: AbortSignal.timeout(15000),
                        headers: { ...accept, 'Content-Type': 'application/json', 'X-XSRF-TOKEN': token },
                        body: JSON.stringify({ legacy_token, binggan }),
                    })
                    if (response.status === 401 || response.status === 422) {
                        const result = await response.json()
                        invalid = response.status === 401 ? result.code === 21401 :
                            Boolean(result.errors?.legacy_token || result.errors?.binggan)
                    }
                }
            } catch {
                // A lost response can still mean the session was created.
            }
            status = await probe()
            if (!status.authenticated && !status.migration_open) localStorage.clear()
            else if (!status.authenticated && !invalid) throw new Error()
        }
    }
    clearLegacy()
    partition = status.partition
}

export async function initializeWebSession() {
    if (navigator.locks) await navigator.locks.request('forum-session', restore)
    else await restore()
}

export function recheckSession() {
    if (isAndroidApp() || blocked || claiming) return Promise.resolve()
    checking ??= (async () => {
        let status: Status
        // A storage notification may arrive after the server has already answered an older probe.
        while (true) {
            const started = revision
            try {
                status = await probe()
                if (started === revision) break
            } catch (error) {
                if (started === revision) throw error
            }
        }
        if (blocked || claiming) return
        if (status.partition === partition) {
            if (status.authenticated) clearLegacy()
            else if (!status.migration_open && (localStorage.getItem('Token') || localStorage.getItem('Binggan'))) localStorage.clear()
            return
        }
        const switched = status.authenticated
        endLocalSession()
        protectDrafts(switched ? '登录账号已变化' : '登录状态已失效，请先保存尚未发表的内容',
            switched ? '刷新页面' : '重新登录', () => {
                if (switched) location.reload()
                else location.assign('/')
            })
    })().finally(() => { checking = undefined })
    return checking
}

export function useSessionRecheckOnActivation() {
    let activated = false
    onActivated(() => {
        if (activated) void recheckSession().catch(() => undefined)
        activated = true
    })
}

export function watchSession() {
    const check = () => recheckSession().catch(() => undefined)
    window.addEventListener('storage', event => {
        if (event.key === notice || !event.key) {
            revision++
            void check()
        }
    })
    window.addEventListener('pageshow', event => { if (event.persisted) void check() })
    document.addEventListener('visibilitychange', () => { if (!document.hidden) void check() })
}
