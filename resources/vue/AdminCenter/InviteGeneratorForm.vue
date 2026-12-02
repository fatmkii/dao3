<script setup lang="ts">
import { generateInvitePoster, type CreatedInviteData } from '@/api/methods/admin'
import copyToClipboard from '@/js/func/copyToClipboard'
import { FButton, FInput } from '@custom'
import { useRequest } from 'alova'
import dayjs from 'dayjs'
import { NDivider, NFlex, NFormItem, NModal, NText } from 'naive-ui'
import { computed, ref, shallowRef } from 'vue'

const email = ref('')
const invite = shallowRef<CreatedInviteData | null>(null)
const confirmation = shallowRef<{ email: string | null, redeemed_count: number, active_unused_count: number } | null>(null)
const { loading, send } = useRequest(generateInvitePoster, { immediate: false })
const generating = computed(() => loading.value || confirmation.value !== null)

async function generateInvite(submittedEmail: string | null, confirmed = false) {
    const result = await send(submittedEmail, confirmed).catch(() => undefined)
    if (!result) return

    if ('requires_confirmation' in result) {
        confirmation.value = { email: submittedEmail, ...result }
        return
    }

    invite.value = result
}

function submit() {
    if (generating.value) return

    invite.value = null
    return generateInvite(email.value.trim() || null)
}

function confirmGeneration() {
    if (!confirmation.value || loading.value) return false

    return generateInvite(confirmation.value.email, true)
}

function updateConfirmation(show: boolean) {
    if (!show) confirmation.value = null
}
</script>

<template>
    <n-divider dashed style="margin-top: 8px; margin-bottom: 8px;">
        <n-text style="font-size: 0.875rem;">生成邀请码</n-text>
    </n-divider>
    <form class="invite-generator" @submit.prevent="submit">
        <n-form-item label="邮箱（选填）" :label-props="{ for: 'invite-email' }">
            <f-input v-model:value="email" :disabled="generating" :maxlength="254"
                :input-props="{ id: 'invite-email', inputmode: 'email', autocomplete: 'off' }" />
        </n-form-item>
        <f-button type="primary" attr-type="submit" :loading="loading" :disabled="generating">生成邀请码</f-button>
        <n-flex v-if="invite" vertical size="small" class="invite-result">
            <code class="invite-code">{{ invite.invite_code }}</code>
            <n-text depth="2">{{ dayjs(invite.expires_at).tz().format('YYYY-MM-DD HH:mm:ss') }} 到期</n-text>
            <f-button style="align-self: flex-start;" @click="copyToClipboard(invite.invite_code)">复制邀请码</f-button>
        </n-flex>
    </form>
    <n-modal :show="confirmation !== null" preset="dialog" type="warning" title="确认生成邀请码"
        positive-text="确定生成" negative-text="取消" :loading="loading" :mask-closable="false"
        :closable="!loading" :close-on-esc="!loading" :negative-button-props="{ disabled: loading }"
        style="width: min(28rem, calc(100% - 2rem));" @positive-click="confirmGeneration" @update:show="updateConfirmation">
        <template v-if="confirmation">
            此邮箱已领取 {{ confirmation.redeemed_count }} 次，还有 {{ confirmation.active_unused_count }} 个仍有效的未用邀请码。确定继续生成吗？
        </template>
    </n-modal>
</template>

<style scoped>
.invite-generator {
    width: 100%;
}

.invite-result {
    margin-top: 0.75rem;
}

.invite-code {
    overflow-wrap: anywhere;
}
</style>
