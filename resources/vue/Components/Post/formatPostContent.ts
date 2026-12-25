import DOMPurify from 'dompurify'
import { postCss } from './postCss'

export interface PostDisplayOptions {
    firstPost?: boolean
    noImageMode?: boolean
    noEmojiMode?: boolean
    noCustomEmojiMode?: boolean
    useUrlMode?: boolean
    disableStyles?: boolean
    mentions?: number[]
}

const basicTags = ['br', 'span', 'a', 'img', 'b', 'strong', 'del', 's', 'details', 'summary']
const firstTags = [...basicTags, 'p', 'div', 'section', 'article', 'header', 'footer', 'main', 'aside',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'hr', 'em', 'i', 'u', 'small',
    'mark', 'sub', 'sup', 'ol', 'ul', 'li', 'table', 'tbody', 'thead', 'tfoot', 'tr', 'td', 'th',
    'center', 'ruby', 'rt', 'audio', 'video', 'source']
const attrs = ['href', 'src', 'alt', 'title', 'class', 'open']

function safeUrl(raw: string, link = false) {
    if (!raw.trim()) return ''
    try {
        const url = new URL(raw, location.href)
        if (url.protocol === 'https:' || (url.protocol === 'http:' && (link || url.origin === location.origin))) return url.href
    } catch { /* Ignore malformed URLs. */ }
    return ''
}

function decorateText(root: DocumentFragment, options: PostDisplayOptions) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT)
    const nodes: Text[] = []
    while (walker.nextNode()) nodes.push(walker.currentNode as Text)
    const pattern = /@№\d+|(?:https?:\/\/|www\.)[\w\-@:]+(?:\.[\w\-@:]+)+(?:[\w.,@?^=%&:\/~+#-]*[\w@?^=%&\/~+#-])?/gi
    for (const node of nodes) {
        if (node.parentElement?.closest('a,style')) continue
        const parts = document.createDocumentFragment()
        let offset = 0
        for (const match of node.data.matchAll(pattern)) {
            const text = match[0]
            const mention = text.startsWith('@№')
            if (mention ? !options.mentions?.includes(Number(text.slice(2))) :
                !options.useUrlMode || /\.(png|jpe?g|webp|gif)$/i.test(text)) continue
            const tag = document.createElement(mention ? 'span' : 'a')
            if (mention) tag.className = 'highlight'
            else {
                const href = safeUrl(/^www\./i.test(text) ? 'http://' + text : text, true)
                if (!href) continue
                tag.setAttribute('href', href)
                tag.setAttribute('target', '_blank')
                tag.setAttribute('rel', 'noopener noreferrer')
            }
            tag.textContent = text
            parts.append(node.data.slice(offset, match.index), tag)
            offset = match.index! + text.length
        }
        if (offset) {
            parts.append(node.data.slice(offset))
            node.replaceWith(parts)
        }
    }
}

export function formatPostContent(content: string, options: PostDisplayOptions = {}) {
    const decorate = options.firstPost && !options.disableStyles
    const links = (options.useUrlMode && /https?:|www\./i.test(content)) || (options.mentions?.length && content.includes('@№'))
    if (!DOMPurify.isSupported) return content
    if (!/[<&]/.test(content) && !links) return content
    const root = DOMPurify.sanitize(content, {
        RETURN_DOM_FRAGMENT: true, FORCE_BODY: true,
        ALLOWED_TAGS: decorate ? [...firstTags, 'style'] : options.firstPost ? firstTags : basicTags,
        ALLOWED_ATTR: decorate ? [...attrs, 'id', 'style', 'width', 'height', 'colspan', 'rowspan'] : attrs,
        ALLOW_DATA_ATTR: false, ALLOW_ARIA_ATTR: false,
    })
    for (const el of root.querySelectorAll('*')) {
        const tag = el.localName
        if (tag === 'style') el.textContent = postCss(el.textContent ?? '', false, !!options.noImageMode)
        if (el.hasAttribute('style')) el.setAttribute('style', postCss(el.getAttribute('style')!, true, !!options.noImageMode))
        if (el.hasAttribute('href')) {
            const href = tag === 'a' && safeUrl(el.getAttribute('href')!, true)
            if (href) el.setAttribute('href', href)
            else el.removeAttribute('href')
        }
        const emoji = tag === 'img' && /^emoji[-_]img$/.test(el.className)
        const custom = tag === 'img' && /^custom[-_]emoji[-_]img$/.test(el.className)
        const quote = tag === 'span' && /^quote[-_]content$/.test(el.className)
        if (!decorate && !emoji && !custom && !quote) el.removeAttribute('class')
        if (tag === 'img' || tag === 'video' || tag === 'audio' || tag === 'source') {
            const src = safeUrl(el.getAttribute('src') ?? '')
            if (tag === 'video' || tag === 'audio') {
                el.setAttribute('controls', '')
                el.setAttribute('preload', 'none')
            } else if (!src || (emoji && options.noEmojiMode) || (custom && options.noCustomEmojiMode)) {
                el.remove()
                continue
            }
            if (tag === 'img' && !emoji && !custom && options.noImageMode) {
                el.setAttribute('origin-src', src)
                el.setAttribute('src', '/img_svg.svg')
                el.className = 'img-svg'
            } else if (src) el.setAttribute('src', src)
            else el.removeAttribute('src')
        } else el.removeAttribute('src')
    }
    if (links) decorateText(root, options)
    return root
}
