import { h } from 'vue'

export const editors = new Set<() => string>()

export function draftText() {
    return [...editors].map(read => read()).filter(Boolean).join('\n\n')
}

export function protectDrafts(message: string, action: string, proceed: () => void) {
    const text = draftText()
    if (!text) return proceed()
    window.$dialog.warning({
        title: message, content: draftMessage('请先保存尚未发表的内容', text),
        maskClosable: false, closeOnEsc: false, closable: false,
        positiveText: action, onPositiveClick: proceed,
    })
}

export function draftMessage(message: string, text: string) {
    if (!text) return message
    return () => h('div', [
        h('p', message),
        h('p', '你还有尚未发表的内容，退出后将会丢失'),
        h('textarea', { readonly: true, value: text, style: 'width:100%;height:8em' }),
        h('button', {
            onClick: async () => {
                try {
                    await navigator.clipboard.writeText(text)
                    window.$message.success('已复制')
                } catch {
                    window.$message.warning('请手动选择并复制上方文字')
                }
            },
        }, '复制未发送内容'),
    ])
}
