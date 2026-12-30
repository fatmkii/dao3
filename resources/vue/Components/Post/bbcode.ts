import Blackout from './Blackout.vue'
import parse, { type TagNode } from '@bbob/parser'
import { h, type VNodeChild } from 'vue'
import type { PostDisplayOptions } from './formatPostContent'
import { imageAttrs, safeUrl, textParts } from './postMarkup'

const tags = ['b', 'i', 'u', 's', 'color', 'size', 'align', 'url', 'audio', 'video', 'img', 'emoji', 'customemoji', 'quote', 'spoiler', 'blackout', 'code']

export function escapeBBCode(value: string) {
    return value.replace(/[\\[\]]/g, '\\$&')
}

function link(href: string, children: VNodeChild[]) {
    return h('a', { href, target: '_blank', rel: 'noopener noreferrer' }, children)
}

export function renderBBCode(source: string, options: PostDisplayOptions) {
    let hasMedia = false
    function children(nodes: TagNode['content'], depth: number, insideLink: boolean): VNodeChild[] {
        if (depth > 32) throw new RangeError('BBCode nesting limit')
        const result: VNodeChild[] = []
        let text = ''
        function flush() {
            if (!text) return
            if (insideLink || (!options.useUrlMode && !options.mentions?.length)) result.push(text)
            else for (const part of textParts(text, options)) {
                result.push(part.href ? link(part.href, [part.text]) :
                    part.highlight ? h('span', { class: 'highlight' }, part.text) : part.text)
            }
            text = ''
        }
        for (const node of Array.isArray(nodes) ? nodes : [nodes]) {
            if (!node || typeof node !== 'object') {
                text += node ?? ''
                continue
            }
            flush()
            const { start, end, content } = node
            if (!start || !end) {
                result.push(start ? source.slice(start.from, start.to) : '')
                continue
            }
            // 只读取 [tag=参数]，禁止把用户提供的属性透传给 Vue。
            const tag = String(node.tag).toLowerCase()
            const opening = source.slice(start.from, start.to)
            const attr = opening.match(/^\[\w+=(.*)\]$/)?.[1]?.replace(/^"(.*)"$/, '$1')
            const simple = opening.toLowerCase() === '[' + tag + ']'
            const body = () => children(content ?? [], depth + 1, insideLink || tag === 'url')
            const literal = () => source.slice(start.from, end.to)
            if (source.slice(end.from, end.to).toLowerCase() !== '[/' + tag + ']') {
                result.push(literal())
            } else if (simple && ['b', 'i', 'u', 's'].includes(tag)) {
                result.push(h(tag, body()))
            } else if (simple && tag === 'quote') {
                result.push(h('span', { class: 'quote-content' }, body()))
            } else if (simple && tag === 'blackout') {
                const nested = body()
                result.push(h(Blackout, { key: start.from + ':' + literal() }, () => nested))
            } else if (simple && tag === 'code') {
                result.push(h('code', source.slice(start.to, end.from)))
            } else if (tag === 'spoiler' && (simple || attr)) {
                result.push(h('details', [h('summary', attr || '展开'), ...body()]))
            } else if (tag === 'color' && attr && /^#(?:[\da-f]{3}|[\da-f]{6})$/i.test(attr)) {
                result.push(h('span', { style: { color: attr } }, body()))
            } else if (tag === 'size' && attr && /^(1[2-9]|2\d|3[0-2])$/.test(attr)) {
                result.push(h('span', { style: { fontSize: attr + 'px' } }, body()))
            } else if (tag === 'align' && attr && ['left', 'center', 'right'].includes(attr)) {
                result.push(h('span', { style: { display: 'block', textAlign: attr } }, body()))
            } else if (tag === 'url' && !insideLink) {
                const href = safeUrl(simple ? source.slice(start.to, end.from) : attr ?? '', true)
                result.push(href ? link(href, body()) : literal())
            } else if (simple && (tag === 'audio' || tag === 'video') && !insideLink) {
                const value = source.slice(start.to, end.from).trim()
                const src = /^https:\/\/\S+$/i.test(value) && safeUrl(value)
                if (src) hasMedia = true
                result.push(src ? h(tag, {
                    src, controls: true, preload: 'none',
                    playsInline: tag === 'video' ? true : undefined,
                    style: tag === 'video'
                        ? { width: '640px', maxWidth: '100%', maxHeight: '70vh', verticalAlign: 'middle' }
                        : { width: '260px', maxWidth: '100%', height: '36px', verticalAlign: 'middle' },
                }) : literal())
            } else if (simple && ['img', 'emoji', 'customemoji'].includes(tag)) {
                const src = safeUrl(source.slice(start.to, end.from))
                const attrs = src && imageAttrs(src, tag, options)
                if (!src) result.push(literal())
                else if (attrs) result.push(h('img', attrs))
            } else {
                result.push(literal())
            }
        }
        flush()
        return result
    }

    try {
        const nodes = children(parse(source, {
            onlyAllowTags: tags, contextFreeTags: ['code', 'audio', 'video', 'img', 'emoji', 'customemoji'],
            caseFreeTags: true, enableEscapeTags: true,
        }), 0, false)
        return { nodes, hasMedia }
    } catch {
        return { nodes: [source], hasMedia: false }
    }
}
