import { h, ref } from 'vue'
import { NFlex, NInput, type InputInst } from 'naive-ui'
import FButton from '@/vue/Custom/FButton.vue'

export const editors = new Set<() => string>()

export function draftText() {
    return [...editors].map(read => read()).filter(Boolean).join('\n\n')
}

export function protectDrafts(message: string, action: string, proceed: () => void) {
    const text = draftText()
    if (!text) return proceed()
    window.$dialog.warning({
        title: message, content: draftMessage('', text),
        maskClosable: false, closeOnEsc: false, closable: false,
        positiveText: action, onPositiveClick: proceed,
    })
}

export function draftMessage(message: string, text: string) {
    if (!text) return message
    const input = ref<InputInst | null>(null)

    async function copyDraft() {
        if (navigator.clipboard?.writeText) {
            try {
                await navigator.clipboard.writeText(text)
                window.$message.success('已复制')
                return
            } catch {
                // Browser permissions may block the async clipboard API.
            }
        }

        const textarea = input.value?.textareaElRef
        if (!textarea) return
        textarea.focus()
        textarea.select()
        try {
            if (document.execCommand('copy')) {
                window.$message.success('已复制')
                return
            }
        } catch {
            // Leave the visible draft selected for manual copying.
        }
        textarea.select()
        window.$message.warning('请手动选择并复制上方文字')
    }

    return () => h(NFlex, { vertical: true }, () => [
        message && h('div', message),
        h('div', '页面即将刷新，你可以把未发送的草稿复制下来'),
        h(NInput, { ref: input, type: 'textarea', readonly: true, value: text, rows: 5 }),
        h(FButton, { type: 'primary', secondary: true, onClick: copyDraft }, () => '复制未发送内容'),
    ])
}
