// import '@/js/bootstrap';    项目使用alova代替axios，这里没有使用bootstrap.js的默认配置
import '@/css/app.scss';

import { createApp } from 'vue'
import { createPinia } from 'pinia'
import router from '@/routes/routes.js';
import root_component from '@/vue/App.vue'
import AndroidBootstrapError from '@/vue/AndroidBootstrapError.vue'
import { initializeWebSession, watchSession } from '@/js/webSession'
import { initializeAndroidAuth, isAndroidApp } from '@/js/androidAuth'
import dayjs from 'dayjs'
import utc from 'dayjs/plugin/utc';
import timezone from 'dayjs/plugin/timezone';

dayjs.extend(utc)
dayjs.extend(timezone)
dayjs.tz.setDefault("Asia/Shanghai") //设置默认时区为UTC+8

async function start() {
    try {
        await initializeAndroidAuth()
    } catch {
        createApp(AndroidBootstrapError, {
            onRetry: () => window.location.reload(),
        }).mount('#app')
        return
    }

    if (!isAndroidApp()) {
        try {
            await initializeWebSession()
        } catch {
            const retry = document.createElement('button')
            retry.textContent = '未能确认登录状态，点击重试'
            retry.onclick = () => location.reload()
            document.querySelector('#app').replaceChildren(retry)
            return
        }
    }
    const pinia = createPinia()
    const app = createApp(root_component)
    app.use(router)
    app.use(pinia)
    app.mount('#app')
    if (!isAndroidApp()) watchSession()
}

void start()
