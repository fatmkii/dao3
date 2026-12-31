import { createAlova } from 'alova';
import type { Method } from 'alova';
import GlobalFetch from 'alova/GlobalFetch';
import VueHook from 'alova/vue';
import { useCommonStore } from '@/stores/common';
import { useAndroidAppBridge } from '@/composables/useAndroidAppBridge';
import { getAccessToken, isAndroidApp } from '@/js/androidAuth';

import { csrf, loginContext, sessionBlocked, recheckSession } from '@/js/webSession'

async function recoverAndroidAuthentication(method: Method) {
    const { isAndroidApp, requestAuthRefresh } = useAndroidAppBridge()
    if (!isAndroidApp.value) return { handled: false as const }

    if (method.meta?.androidAuthRetried) {
        return { handled: false as const }
    }

    const canRetry = method.type === 'GET' ||
        method.type === 'HEAD' ||
        method.meta?.androidAuthRetry === true
    if (!canRetry) {
        requestAuthRefresh().catch(() => undefined)
        window.$message.warning('登录状态正在恢复。为避免重复提交，请确认操作结果后手动重试。', {
            closable: true,
            duration: 5000,
        })
        return { handled: false as const }
    }

    await requestAuthRefresh()
    method.meta = { ...method.meta, androidAuthRetried: true }
    return { handled: true as const, data: await method.send(true) }
}

//通用的alova实例
export const commonAlova = createAlova({
    statesHook: VueHook,
    requestAdapter: GlobalFetch(),
    beforeRequest: async (method) => {
        if (new URL(method.url, location.origin).origin !== location.origin || sessionBlocked()) throw new Error('请求已暂停')
        method.config.redirect = 'error'
        method.config.headers.Accept = 'application/json';
        const token = getAccessToken()
        if (isAndroidApp() && !token) throw new Error('请重新导入饼干')
        if (token) {
            method.config.headers.Authorization = 'Bearer ' + token
            method.config.credentials = 'omit'
        } else {
            const context = loginContext()
            if (context) method.config.headers['X-Login-Context'] = context
            if (!['GET', 'HEAD'].includes(method.type)) {
                method.config.headers['X-XSRF-TOKEN'] = await csrf()
                if (sessionBlocked()) throw new Error('登录已变化')
            }
        }
    },
    responded: {
        // 请求成功的拦截器
        // 当使用GlobalFetch请求适配器时，第一个参数接收Response对象
        // 第二个参数为当前请求的method实例，你可以用它同步请求前后的配置信息
        onSuccess: async (response, method) => {
            if (sessionBlocked()) throw new Error('登录已变化')
            const commonStore = useCommonStore()
            if (!isAndroidApp() && [419, 409].includes(response.status)) {
                await recheckSession()
                if (!sessionBlocked() && response.status === 419) {
                    await csrf(true)
                    window.$message.warning('页面验证已过期，请核实结果后手动重试')
                }
                throw new Error('请求已中止')
            }
            if (response.status >= 500 && /logout|set_password/.test(method.url)) await recheckSession()
            if (response.status >= 400) {
                commonStore.requestErrorCode = response.status

                if (response.status == 401) {
                    const recovery = await recoverAndroidAuthentication(method)
                    if (recovery.handled) return recovery.data
                    if (!useAndroidAppBridge().isAndroidApp.value) {
                        await recheckSession()
                        if (!sessionBlocked() && loginContext()) window.$message.warning('操作未确认，请核实后手动重试')
                        if (!sessionBlocked() && !loginContext()) commonStore.unauthModalShow = true
                    }
                    throw new Error(response.statusText, { cause: { code: response.status } });
                }

                const json = await response.json();
                if (json.message) {
                    window.$message.error(JSON.stringify(json.message), { closable: true, duration: 5000 }) //json.message有时候是数组，所以需要转为字符串（例如输入验证错误时）
                    throw new Error(json.message, { cause: { code: json.code ?? response.status } });
                } else {
                    window.$message.error(response.statusText, { closable: true, duration: 5000 })
                    throw new Error(response.statusText, { cause: { code: json.code ?? response.status } });
                }
            }

            const json = await response.json();

            if (json.code !== 200) { // 抛出错误或返回reject状态的Promise实例时，此请求将抛出错误

                commonStore.requestErrorCode = json.code

                if (json.code == 21499) {
                    const recovery = await recoverAndroidAuthentication(method)
                    if (recovery.handled) return recovery.data
                    if (!useAndroidAppBridge().isAndroidApp.value) {
                        await recheckSession()
                        if (!sessionBlocked() && loginContext()) window.$message.warning('操作未确认，请核实后手动重试')
                        if (!sessionBlocked() && !loginContext()) commonStore.unauthModalShow = true
                    }
                    throw new Error(json.message, { cause: { code: json.code } });
                }

                window.$message.error(JSON.stringify(json.message), { closable: true, duration: 5000 })//json.message有时候是数组，所以需要转为字符串（例如输入验证错误时）
                throw new Error(json.message, { cause: { code: json.code } });
            }

            if (method.meta?.shouldRemind && !commonStore.userCustom.lessToast) {
                //在method中写入meta.shoudRemind，使请求成功后弹出提示
                window.$message.success(json.message)
            }

            if (sessionBlocked()) throw new Error('登录已变化')
            return json.data;
        },

        // 请求失败的拦截器
        // 请求错误时将会进入该拦截器。
        // 第二个参数为当前请求的method实例，你可以用它同步请求前后的配置信息
        onError: (error, method) => {
            if (/logout|set_password/.test(method.url)) void recheckSession().catch(() => undefined)
            window.$message.error('嗷！好像网络出错了。')
            throw error
        },

        // 请求完成的拦截器
        // 当你需要在请求不论是成功、失败、还是命中缓存都需要执行的逻辑时，可以在创建alova实例时指定全局的`onComplete`拦截器，例如关闭请求 loading 状态。
        // 接收当前请求的method实例
        onComplete: async method => {
            // 处理请求完成逻辑
        }
    },
    errorLogger: false,
    cacheLogger: false
});

//发送到外部的api的实例，不使用通用拦截器
export const externalAlova = createAlova({
    beforeRequest: method => { method.config.credentials = 'omit' },
    statesHook: VueHook,
    requestAdapter: GlobalFetch(),

    responded: {
        // 请求成功的拦截器
        // 当使用GlobalFetch请求适配器时，第一个参数接收Response对象
        // 第二个参数为当前请求的method实例，你可以用它同步请求前后的配置信息
        onSuccess: async (response, method) => {
            const json = await response.json();
            return json;
        },

        // 请求失败的拦截器
        // 请求错误时将会进入该拦截器。
        // 第二个参数为当前请求的method实例，你可以用它同步请求前后的配置信息
        onError: (error, method) => {
            if (/logout|set_password/.test(method.url)) void recheckSession().catch(() => undefined)
            window.$message.error('嗷！好像网络出错了。')
            throw error
        },

        // 请求完成的拦截器
        // 当你需要在请求不论是成功、失败、还是命中缓存都需要执行的逻辑时，可以在创建alova实例时指定全局的`onComplete`拦截器，例如关闭请求 loading 状态。
        // 接收当前请求的method实例
        onComplete: async method => {
            // 处理请求完成逻辑
        }
    },
    errorLogger: false,
    cacheLogger: false
});



//非json数据的alova实例
export const nonJsonAlova = createAlova({
    statesHook: VueHook,
    requestAdapter: GlobalFetch(),
    beforeRequest: (method) => {
    },
    responded: {
        onSuccess: async (response, method) => {
            if (response.status >= 400) {
                throw new Error(response.statusText);
            }
            return response;
        },

        onError: (error, method) => {

        },
        onComplete: async method => {
            // 处理请求完成逻辑
        }
    },
    errorLogger: false,
    cacheLogger: false
});
