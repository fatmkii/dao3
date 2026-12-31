import { useAndroidAppBridge } from '@/composables/useAndroidAppBridge'
import { isAndroidApp } from '@/js/androidAuth'
import { notifyLoginChange } from '@/js/webSession'

export function userLogout() {
    if (isAndroidApp()) {
        useAndroidAppBridge().requestAuthRefresh().catch(() => undefined)
        return
    }
    notifyLoginChange()
    window.dispatchEvent(new Event('forum-session-ended'))
    window.location.assign('/')
}
