<template>
    <n-card title="密码设定" size="small">
        <n-flex vertical>
            <!-- 说明 -->
            <div>
                <n-text :depth="3">说明：</n-text>
                <span>请自行备份饼干。网页登录闲置满30天失效，无密码时最长180天。设置密码后持续使用可一直续期。</span>
            </div>

            <!-- 数据输入 -->
            <n-form ref="formRef" :model="userInput" label-placement="left" label-width="auto" style="max-width: 400px;"
                :rules="inputRules" :size="commonStore.isMobile ? 'small' : 'medium'">
                <n-form-item label="旧密码" path="passwordOld">
                    <f-input v-model:value="userInput.passwordOld" placeholder="(选填)如果未设定密码可以留空" type="password"
                        :maxlength="20" :minlength="7" :show-password-on="'click'" />
                </n-form-item>
                <n-form-item label="密码" path="passwordNew">
                    <f-input v-model:value="userInput.passwordNew" placeholder="7~20个字符(字母、数字、下划线)" type="password"
                        :maxlength="20" :minlength="7" :show-password-on="'click'" />
                </n-form-item>
                <n-form-item label="重复密码" path="passwordRepeat">
                    <f-input v-model:value="userInput.passwordRepeat" placeholder="再次输入密码" type="password"
                        :maxlength="20" :minlength="7" :show-password-on="'click'" @keyup.enter="setPasswordHandle" />
                </n-form-item>
            </n-form>

            <!-- 提交按钮 -->
            <n-flex size="small" :align="'center'">
                <f-button type="primary" :loading="setPasswordLoading" :disabled="setPasswordLoading"
                    @click="setPasswordHandle">提交</f-button>
                <n-text :depth="3">请务必保存好新密码喔</n-text>
            </n-flex>

            <!-- 退出全部设备按钮 -->
            <n-flex size="small" :align="'center'" :justify="'end'">
                <n-text :depth="3">怀疑饼干泄露时用</n-text>
                <f-button type="warning" @click="confirmLogoutAll">退出全部设备</f-button>
            </n-flex>


        </n-flex>
    </n-card>
</template>

<script setup lang="ts">

import { logoutAll } from '@/api/methods/auth'
import { isAndroidApp, changeAndroidPassword, supportsPasswordChange } from '@/js/androidAuth'
import { draftText, draftMessage } from '@/js/func/drafts'
import { userLogout } from '@/js/func/logout'
import { useAndroidAppBridge } from '@/composables/useAndroidAppBridge'
import { useCommonStore } from '@/stores/common'
import { FButton, FInput } from '@custom'
import { useRequest } from 'alova'
import { NCard, NFlex, NForm, NFormItem, NText, type FormInst, type FormItemRule, type FormRules } from 'naive-ui'
import { computed, ref } from 'vue'
import { userSetPasswordPoster, type userSetPasswordParams } from '@/api/methods/auth'

//基础数据
const commonStore = useCommonStore()
const formRef = ref<FormInst | null>(null)

//输入数据
interface userInputInterface {
    passwordOld: string | null,
    passwordNew: string | null,
    passwordRepeat: string | null,
}
const userInput = ref<userInputInterface>({
    passwordOld: null,
    passwordNew: null,
    passwordRepeat: null,
})

//数据验证规则
const inputRules: FormRules = {
    passwordOld: {
        required: false
    },
    passwordNew: {
        required: true,
        validator: (rule: FormItemRule, value: string) => {
            const regExp = /^[a-zA-Z0-9_]+$/;
            if (value === null) {
                return new Error('请输入密码')
            } else if (!regExp.test(value)) {
                return new Error('只能是数字、英文、下划线')
            } else if (value.length < 7) {
                return new Error('最少需要7个字符')
            } else if (value.length > 20) {
                return new Error('最多20个字符')
            }
            return true
        },
        trigger: 'blur'
    },
    passwordRepeat: {
        required: true,
        validator: (rule: FormItemRule, value: string) => value === userInput.value.passwordNew,
        message: '密码不一致',
        trigger: 'blur'
    },
}

//提交变更密码
const { loading: webLoading, send: setPasswordSend, onSuccess: setPasswordOnSuccess } = useRequest(
    (params: userSetPasswordParams) => userSetPasswordPoster(params),
    { immediate: false }
);
const changingNative = ref(false)
const setPasswordLoading = computed(() => webLoading.value || changingNative.value)

function confirmLogoutAll() {
    let pending = false
    window.$dialog.warning({
        title: '退出全部设备',
        content: draftMessage('此饼干的在所有网页和APP都要重新登录，包括当前设备。请先记录好饼干和密码哦。', draftText()),
        positiveText: '确认退出',
        negativeText: '取消',
        async onPositiveClick() {
            if (pending) return false
            pending = true
            try {
                await logoutAll()
            } catch {
                pending = false
                return false
            }
            window.$message.success('已退出全部设备')
            endLogin()
        },
    })
}

function endLogin() {
    if (isAndroidApp()) useAndroidAppBridge().requestAuthRefresh().catch(() => undefined)
    else userLogout()
}

setPasswordOnSuccess(() => {
    if (isAndroidApp()) endLogin()
    clearPasswords()
})

function clearPasswords() {
    userInput.value.passwordOld = null
    userInput.value.passwordNew = null
    userInput.value.passwordRepeat = null
}
function setPasswordHandle() {
    if (setPasswordLoading.value) return
    formRef.value?.validate((errors) => {
        if (errors) {
            window.$message.error('请确认信息填写完整')
        } else {
            const params: userSetPasswordParams = {
                old_password: userInput.value.passwordOld!,
                new_password: userInput.value.passwordNew!,
            }
            if (!isAndroidApp()) {
                setPasswordSend(params).catch(() => window.$message.warning('如密码已更新，请用新密码重新导入。'))
            } else if (supportsPasswordChange()) {
                if (setPasswordLoading.value) return
                changingNative.value = true
                changeAndroidPassword(params.old_password, params.new_password).then(() => {
                    clearPasswords()
                    window.$message.success('密码已更新，其他登录已撤销')
                }).catch(() => window.$message.error('未确认改密成功，请检查旧密码。如已更新，请用新密码重新登录。'))
                    .finally(() => changingNative.value = false)
            } else {
                window.$dialog.warning({
                    title: '修改密码',
                    content: '成功后需用饼干和新密码重新登录一次。请先保存饼干。',
                    positiveText: '继续',
                    negativeText: '取消',
                    onPositiveClick: () => setPasswordSend(params),
                })
            }
        }
    })
}

</script>
