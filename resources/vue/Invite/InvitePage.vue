<script setup lang="ts">
import { inviteRedeemPoster } from '@/api/methods/user'
import { useAndroidAppBridge } from '@/composables/useAndroidAppBridge'
import { useUserStore } from '@/stores/user'
import RegisterHintModal from '@/vue/TopBar/RegisterHintModal.vue'
import { FButton, FInput } from '@custom'
import { useRequest } from 'alova'
import { NAlert, NCard, NFormItem } from 'naive-ui'
import { ref } from 'vue'

import { notifyLoginChange } from '@/js/webSession'
const userStore = useUserStore()
const { isAndroidApp } = useAndroidAppBridge()
const inviteCode = ref('')
const claimed = ref(false)
const registerHint = ref<InstanceType<typeof RegisterHintModal> | null>(null)
const { loading, send, onSuccess } = useRequest(inviteRedeemPoster, { immediate: false })

document.title = '邀请注册'

onSuccess(({ data }) => {
    if (data.manual_login) window.$message.warning('已领取，请保存饼干后手动导入')
    notifyLoginChange(true)
    inviteCode.value = ''
    claimed.value = true
    registerHint.value?.show(data.binggan)
    data.binggan = ''
})

function redeemInvite() {
    const code = inviteCode.value.trim()
    if (!code || loading.value || claimed.value) return

    void send(code).catch(() => undefined)
}
</script>

<template>
    <main class="invite-page">
        <n-card title="邀请注册" size="small">
            <n-alert v-if="isAndroidApp" type="info">
                请在浏览器打开此页领取，再到 App 导入饼干。
            </n-alert>
            <span v-else-if="claimed">领取成功，请保存新饼干。</span>
            <n-alert v-else-if="userStore.userLoginStatus" type="info">
                请先退出当前饼干，再打开此页领取。
            </n-alert>
            <form v-else @submit.prevent="redeemInvite">
                <n-form-item  :label-props="{ for: 'invite-code' }">
                    <f-input v-model:value="inviteCode" :disabled="loading" placeholder="请输入邀请码"
                        :input-props="{ id: 'invite-code', autocomplete: 'off', autocapitalize: 'off', spellcheck: false }" />
                </n-form-item>
                <f-button type="primary" attr-type="submit" :loading="loading" :disabled="loading || !inviteCode.trim()">
                    领取饼干
                </f-button>
            </form>
        </n-card>
        <RegisterHintModal ref="registerHint" />
    </main>
</template>

<style scoped>
.invite-page {
    width: min(28rem, calc(100% - 2rem));
    margin: clamp(1.5rem, 6vh, 3.5rem) auto;
}
</style>
