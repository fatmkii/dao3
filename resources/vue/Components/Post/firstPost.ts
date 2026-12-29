import { h, type VNodeChild } from 'vue'
import { renderBBCode } from './bbcode'
import DOMPurify from 'dompurify'
import type { PostDisplayOptions } from './formatPostContent'
import { inlineCss, themeCss } from './postCss'
import { imageAttrs, safeUrl, textParts } from './postMarkup'

const tags = [
    'br', 'p', 'div', 'span', 'section', 'article', 'header', 'footer', 'main', 'aside', 'center',
    'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code', 'hr', 'strong', 'b', 'em',
    'i', 'u', 'del', 's', 'small', 'mark', 'sub', 'sup', 'ruby', 'rt', 'ol', 'ul', 'li',
    'table', 'tbody', 'thead', 'tfoot', 'tr', 'td', 'th', 'details', 'summary',
    'a', 'img', 'audio', 'video', 'source',
]

function decorateText(root: DocumentFragment, options: PostDisplayOptions) {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT)
    const nodes: Text[] = []
    while (walker.nextNode()) nodes.push(walker.currentNode as Text)
    for (const node of nodes) {
        if (node.parentElement?.closest('a,pre,code')) continue
        const parts = textParts(node.data, options)
        if (parts.length === 1 && !parts[0].href && !parts[0].highlight) continue
        const result = document.createDocumentFragment()
        for (const part of parts) {
            if (part.href) {
                const a = document.createElement('a')
                a.href = part.href
                a.rel = 'noopener noreferrer'
                a.target = '_blank'
                a.textContent = part.text
                result.append(a)
            } else if (part.highlight) {
                const span = document.createElement('span')
                span.className = 'highlight'
                span.textContent = part.text
                result.append(span)
            } else result.append(part.text)
        }
        node.replaceWith(result)
    }
}

// 只在净化后的独立文本节点内解析 BBCode，避免把格式写进 HTML 属性或 CSS。
function mixedChildren(parent: ParentNode, options: PostDisplayOptions, literal = false): ReturnType<typeof renderBBCode> {
    let hasMedia = false
    const result: VNodeChild[] = []
    for (const node of parent.childNodes) {
        if (node instanceof Text) {
            if (literal) {
                result.push(node.data)
                continue
            }
            const parsed = renderBBCode(node.data, options)
            hasMedia ||= parsed.hasMedia
            result.push(parsed.nodes)
        } else if (node instanceof HTMLElement) {
            const tag = node.localName
            const attrs = Object.fromEntries(Array.from(node.attributes, attr => [attr.name, attr.value]))
            const children = mixedChildren(node, options, literal || ['a', 'pre', 'code'].includes(tag))
            hasMedia ||= tag === 'audio' || tag === 'video' || children.hasMedia
            result.push(h(tag, attrs, children.nodes))
        }
    }
    return { nodes: result, hasMedia }
}

export function firstPost(content: string, options: PostDisplayOptions, mixed = false) {
    if (!DOMPurify.isSupported) return
    const decorate = !options.disableStyles
    const noImage = !!options.noImageMode
    const root = DOMPurify.sanitize(content, {
        RETURN_DOM_FRAGMENT: true, FORCE_BODY: true,
        ALLOWED_TAGS: decorate ? [...tags, 'style'] : tags,
        ALLOWED_ATTR: ['class', 'href', 'src', 'alt', 'title', 'open', 'colspan', 'rowspan', ...(decorate ? ['style'] : [])],
        ALLOW_DATA_ATTR: false, ALLOW_ARIA_ATTR: false,
    })
    if (!root) return
    let css = ''
    for (const el of root.querySelectorAll('*')) {
        const tag = el.localName
        if (tag === 'style') {
            css += themeCss(el.textContent ?? '', noImage, !!options.preview)
            el.remove()
            continue
        }
        const classes = Array.from(el.classList)
        el.removeAttribute('class')
        if (decorate) {
            for (const name of classes) {
                if (/^[a-zA-Z_][\w-]*$/.test(name)) el.classList.add('decoration-' + name)
            }
        }
        if (tag === 'span' && classes.some(name => /^quote[-_]content$/.test(name))) el.classList.add('quote-content')
        if (el.hasAttribute('style')) {
            const style = inlineCss(el.getAttribute('style')!, noImage)
            if (style) el.setAttribute('style', style)
            else el.removeAttribute('style')
        }
        if (el.hasAttribute('href')) {
            const href = tag === 'a' && safeUrl(el.getAttribute('href')!, true)
            if (href) el.setAttribute('href', href)
            else el.removeAttribute('href')
        }
        const src = safeUrl(el.getAttribute('src') ?? '')
        el.removeAttribute('src')
        if (tag === 'img') {
            const kind = classes.some(name => /^emoji[-_]img$/.test(name)) ? 'emoji' :
                classes.some(name => /^custom[-_]emoji[-_]img$/.test(name)) ? 'customemoji' : 'img'
            const attrs = src && imageAttrs(src, kind, options)
            if (!attrs) el.remove()
            else for (const [name, value] of Object.entries(attrs)) el.setAttribute(name, value)
        } else if (tag === 'audio' || tag === 'video' || tag === 'source') {
            if (src) el.setAttribute('src', src)
            if (tag !== 'source') {
                el.setAttribute('controls', '')
                el.setAttribute('preload', 'none')
            }
        }
    }
    if (mixed) return { ...mixedChildren(root, options), css }
    if (options.useUrlMode || options.mentions?.length) decorateText(root, options)
    const container = document.createElement('template')
    container.content.append(root)
    return { html: container.innerHTML, css }
}
