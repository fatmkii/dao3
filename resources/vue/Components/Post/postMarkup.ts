import type { PostDisplayOptions } from './formatPostContent'

export function safeUrl(value: string, link = false): string | undefined {
    if (!value.trim()) return
    try {
        const url = new URL(value, location.href)
        if (url.username || url.password) return
        if (url.protocol === 'https:' || (url.protocol === 'http:' && (link || url.origin === location.origin))) {
            return url.href
        }
    } catch { /* Invalid URLs are not clickable. */ }
}

export function imageAttrs(src: string, kind: string, options: PostDisplayOptions): Record<string, string> | undefined {
    if (kind === 'emoji') return options.noEmojiMode ? undefined : { src, class: 'emoji-img' }
    if (kind === 'customemoji') return options.noCustomEmojiMode ? undefined : { src, class: 'custom-emoji-img' }
    if (options.noImageMode) return { src: '/img_svg.svg', class: 'img-svg', 'origin-src': src }
    return { src }
}

type TextPart = { text: string, href?: string, highlight?: boolean }

// 只处理文本节点，不向属性、链接或代码块中插入标记。
export function textParts(value: string, options: PostDisplayOptions): TextPart[] {
    const parts: TextPart[] = []
    const pattern = /@№\d+|(?:https?:\/\/|www\.)[\w\-@:]+(?:\.[\w\-@:]+)+(?:[\w.,@?^=%&:\/~+#-]*[\w@?^=%&\/~+#-])?/gi
    let offset = 0
    for (const match of value.matchAll(pattern)) {
        const text = match[0]
        const mention = text.startsWith('@№')
        if (mention ? !options.mentions?.includes(Number(text.slice(2))) :
            !options.useUrlMode || /\.(png|jpe?g|webp|gif)$/i.test(text)) continue
        const href = mention ? undefined : safeUrl(/^www\./i.test(text) ? 'http://' + text : text, true)
        if (!mention && !href) continue
        if (match.index > offset) parts.push({ text: value.slice(offset, match.index) })
        parts.push({ text, href, highlight: mention })
        offset = match.index + text.length
    }
    if (offset < value.length) parts.push({ text: value.slice(offset) })
    return parts
}
