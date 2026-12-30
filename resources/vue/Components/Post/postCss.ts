import { generate, parse, walk, type CssNode } from 'css-tree'

const background = ['background', 'background-image', 'background-color', 'background-repeat',
    'background-size', 'background-position', 'background-attachment']
const card = [...background, 'border', 'border-color', 'border-width', 'border-style', 'border-radius', 'box-shadow']
const colors = ['color', 'background-color', 'border-color']
const avatar = ['content']
const pseudoText = ['content', 'color']
const appearance = [...card, 'color', 'font-weight', 'font-size', 'font-style', 'text-decoration', 'text-shadow', 'letter-spacing']
const local = [...appearance, 'text-align', 'line-height', 'margin', 'padding']

function safeDeclaration(node: CssNode, allowed: string[], noImage: boolean): string {
    if (node.type !== 'Declaration' || node.value.type !== 'Value') return ''
    const prop = node.property.toLowerCase()
    if (!allowed.includes(prop)) return ''
    if (allowed === pseudoText) {
        const value = node.value.children.first
        if (node.value.children.size !== 1 || !value) return ''
        if (prop === 'content') {
            if (value.type !== 'String' || Array.from(value.value).length > 50 ||
                /[\p{Cc}\p{Bidi_Control}\u2028\u2029]/u.test(value.value)) return ''
            return 'content:' + generate(value) + ';'
        }
        if (value.type !== 'Hash' && value.type !== 'Identifier') return ''
    }
    if (prop === 'content' && (node.value.children.size !== 1 || node.value.children.first?.type !== 'Url')) return ''
    const outside = allowed === appearance
    let valid = true
    walk(node.value, child => {
        switch (child.type) {
            case 'Value': case 'Hash': case 'Number': case 'Percentage': case 'Operator': break
            case 'Identifier':
                if (!/^[a-z-]+$/i.test(child.name)) valid = false
                break
            case 'Dimension':
                if (outside && ['border', 'border-width', 'letter-spacing', 'text-shadow', 'box-shadow'].includes(prop)) {
                    const limit = prop.endsWith('shadow') ? 16 : 4
                    if (child.unit !== 'px' || Math.abs(Number(child.value)) > limit) valid = false
                }
                if (!/^(px|em|rem|deg)$/i.test(child.unit)) valid = false
                if (child.unit !== 'deg' && Math.abs(Number(child.value)) > (child.unit === 'px' ? 128 : 8)) valid = false
                break
            case 'Function':
                if (!/^(rgb|rgba|hsl|hsla|linear-gradient|radial-gradient)$/i.test(child.name)) valid = false
                break
            case 'Url':
                if (noImage || !['background', 'background-image', 'content'].includes(prop) || !/^https:\/\//i.test(child.value)) {
                    valid = false
                    break
                }
                try {
                    const url = new URL(child.value)
                    if (url.username || url.password || url.protocol !== 'https:') valid = false
                    child.value = url.href
                } catch { valid = false }
                break
            default: valid = false
        }
    })
    if (!valid) return ''
    const value = generate(node.value)
    if (!CSS.supports(prop, value)) return ''
    if (outside && prop === 'font-size' && parseFloat(value) > 24) return ''
    if (outside && prop.endsWith('shadow') && node.value.children.toArray().some(n => n.type === 'Operator' && n.value === ',')) return ''
    if (prop === 'font-size' && !/^(1[2-9]|[23]\d|4[0-8])px$/.test(value)) return ''
    if (prop === 'line-height' && !/^(normal|[12](\.\d+)?|3)$/.test(value)) return ''
    if (['margin', 'padding', 'letter-spacing', 'border-width'].includes(prop) && /[%\-]/.test(value)) return ''
    return prop + ':' + value + ';'
}

export function inlineCss(source: string, noImage: boolean) {
    try {
        const tree = parse(source, { context: 'declarationList' })
        if (tree.type === 'DeclarationList') {
            return tree.children.toArray().map(node => safeDeclaration(node, local, noImage)).join('')
        }
    } catch { /* Ignore malformed styles. */ }
    return ''
}

// 只接受静态的标签、类、楼层号与有限层级，先验证再加页面作用域。
function targets(selector: CssNode, preview: boolean): [string, string[]][] {
    if (selector.type !== 'Selector' || selector.children.size > 12) return []
    let scope = preview ? '.first-post-preview' : '#app'
    const name = generate(selector)
    if (name === 'body' || name === '#app') return [[preview ? scope : name, background]]
    let depth = 1
    let hover = false
    let pseudo = false
    let specificTarget = false
    for (const part of selector.children) {
        if (part.type === 'Combinator') {
            if (![' ', '>'].includes(part.name) || ++depth > 4) return []
            specificTarget = false
            continue
        }
        if ((part.type === 'ClassSelector' && /^[a-zA-Z_][\w-]*$/.test(part.name)) ||
            (part.type === 'IdSelector' && /^f_\d+$/.test(part.name))) {
            specificTarget = true
            continue
        }
        if (part.type === 'TypeSelector' && /^[a-zA-Z][\w-]*$/.test(part.name)) continue
        if ((part.type === 'PseudoClassSelector' || part.type === 'PseudoElementSelector') &&
            /^(before|after)$/i.test(part.name) && !part.children && part === selector.children.last && specificTarget) {
            pseudo = true
            if (!preview) scope = '#app .thread-page'
            continue
        }
        if (part.type === 'PseudoClassSelector' && part.name === 'hover' && !part.children && part === selector.children.last) {
            hover = true
            continue
        }
        return []
    }
    const restricted = pseudo ? pseudoText : hover ? colors : undefined
    const result: [string, string[]][] = [[scope + ' ' + name, restricted ?? appearance]]
    if (/^img\.head_\d+$/.test(name)) {
        const page = preview ? scope : '#app .thread-page'
        result.push([page + ' .random-head-container > ' + name, avatar])
    }
    // HTML 净化后自定义类名带前缀。正文可以保留独立的间距规则。
    const content = scope + ' .first-post-content'
    if (name === '.post-span' || name === '.post-content') result.push([content, local])
    if (name.includes('.')) {
        result.push([content + ' ' + name.replaceAll('.', '.decoration-'), restricted ?? local])
    }
    return result
}

export function themeCss(source: string, noImage: boolean, preview: boolean) {
    let result = ''
    try {
        const sheet = parse(source)
        if (sheet.type !== 'StyleSheet') return ''
        for (const rule of sheet.children) {
            if (rule.type !== 'Rule' || rule.prelude.type !== 'SelectorList') continue
            // 同类目标共用声明，避免长选择器列表反复解析、放大同一段 CSS。
            const groups = new Map<string[], string[]>()
            for (const selector of rule.prelude.children) {
                for (const [destination, properties] of targets(selector, preview)) {
                    if (!groups.has(properties)) groups.set(properties, [])
                    groups.get(properties)!.push(destination)
                }
            }
            for (const [properties, destinations] of groups) {
                const declarations = rule.block.children.toArray()
                    .map(node => safeDeclaration(node, properties, noImage)).join('')
                if (declarations) result += destinations.join(',') + '{' + declarations + '}'
            }
        }
    } catch { return '' }
    return result
}
