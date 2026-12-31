import { useAndroidAppBridge } from '@/composables/useAndroidAppBridge'
import { isAndroidApp } from '@/js/androidAuth'
import { endLocalSession, notifyLoginChange } from '@/js/webSession'

export function userLogout() {
    if (isAndroidApp()) {
        useAndroidAppBridge().requestAuthRefresh().catch(() => undefined)
        return
    }
    notifyLoginChange()
    endLocalSession()
    window.location.assign('/')
}
