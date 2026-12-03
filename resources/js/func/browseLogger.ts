import { getAccessToken, getBinggan, getScopedLocalStorage, isAndroidApp } from '@/js/androidAuth'
import { computed, readonly, shallowRef } from 'vue'

export interface BrowseMetadata {
    title: string
    lastPage: number
}

interface BrowseLogEntry {
    expireTime: number
    floor: number
    visit?: BrowseMetadata & { visitedAt: number }
}

type BrowseLog = Record<number, BrowseLogEntry | undefined>

const storageKey = 'browseLogger'
const day = 24 * 60 * 60 * 1000
const historyLimit = 10
const storage = getScopedLocalStorage()
const data = shallowRef<BrowseLog>({})
const history = computed(() => listVisits(data.value))
let accountIsCurrent: (() => boolean) | undefined

function listVisits(entries: BrowseLog) {
    return Object.entries(entries)
        .flatMap(([id, entry]) => entry?.visit ? [{ id: Number(id), floor: entry.floor, ...entry.visit }] : [])
        .sort((a, b) => b.visitedAt - a.visitedAt)
}

function trimHistory(entries: BrowseLog) {
    const olderVisits = listVisits(entries).slice(historyLimit)
    for (const { id } of olderVisits) {
        // 主题列表仍使用这条续读楼层。
        delete entries[id]?.visit
    }
    return olderVisits.length > 0
}

export function pageForFloor(floor: number) {
    return Math.ceil((floor + 1) / 200)
}

function readLog(now: number): BrowseLog {
    let raw: string | null
    try {
        raw = storage.getItem(storageKey)
    } catch {
        return data.value
    }

    try {
        const parsed: BrowseLog | null = JSON.parse(raw ?? 'null')
        const entries: BrowseLog = {}
        for (const [key, entry] of Object.entries(parsed ?? {})) {
            const id = Number(key)
            if (!Number.isSafeInteger(id) || id < 1 || !entry ||
                !Number.isFinite(entry.expireTime) || entry.expireTime <= now ||
                !Number.isSafeInteger(entry.floor) || entry.floor < 0) continue

            const { visit } = entry
            entries[id] = { floor: entry.floor, expireTime: entry.expireTime }
            if (typeof visit?.title === 'string' && Number.isSafeInteger(visit.lastPage) &&
                visit.lastPage >= 1 && Number.isSafeInteger(visit.visitedAt) &&
                visit.visitedAt >= 0 && visit.visitedAt <= 8.64e15) {
                entries[id].visit = visit
            }
        }
        return entries
    } catch {
        return {}
    }
}

function reload() {
    const entries = accountIsCurrent?.() ? readLog(Date.now()) : {}
    if (trimHistory(entries)) saveLog(entries)
    data.value = entries
}

function saveLog(entries: BrowseLog) {
    try {
        storage.setItem(storageKey, JSON.stringify(entries))
    } catch {
        // 阅读进度仍可在当前页面使用。
    }
}

function update(threadId: number, metadata: BrowseMetadata, floor?: number) {
    if (!accountIsCurrent?.()) return

    const now = Date.now()
    const entries = readLog(now)
    const previous = entries[threadId]
    if (floor !== undefined && floor <= (previous?.floor ?? 0)) return

    entries[threadId] = {
        floor: floor ?? previous?.floor ?? 0,
        expireTime: now + day,
        visit: { ...(floor === undefined ? metadata : previous?.visit ?? metadata), visitedAt: now },
    }
    trimHistory(entries)
    data.value = entries
    saveLog(entries)
}

export function clearBrowseLogger() {
    data.value = {}
    try {
        storage.removeItem(storageKey)
    } catch {
        // 存储不可用时仍清除内存记录。
    }
}

export function useBrowseLogger() {
    if (!accountIsCurrent) {
        const binggan = getBinggan()
        const token = getAccessToken()
        accountIsCurrent = () => Boolean(binggan && token && binggan === getBinggan() &&
            (isAndroidApp() || token === getAccessToken()))
        reload()
        window.addEventListener('storage', (event) => {
            if (event.key === null || event.key === storageKey || event.key.endsWith(':' + storageKey) ||
                event.key === 'Binggan' || event.key === 'Token') reload()
        })
    }

    return {
        data: readonly(data),
        history,
        reload,
        recordVisit: (threadId: number, metadata: BrowseMetadata) => update(threadId, metadata),
        logFloor: (threadId: number, floor: number, metadata: BrowseMetadata) => update(threadId, metadata, floor),
    }
}
