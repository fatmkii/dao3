import { generate, parse, walk, type CssNode } from 'css-tree'

const background = ['background', 'background-image', 'background-color', 'background-repeat',
    'background-size', 'background-position', 'background-attachment']
const card = [...background, 'border', 'border-color', 'border-width', 'border-style', 'border-radius', 'box-shadow']
const button = ['color', 'background-color', 'border-color']
const local = [...card, 'color', 'font-weight', 'font-size', 'font-style', 'text-decoration',
    'text-align', 'line-height', 'letter-spacing', 'margin', 'padding', 'text-shadow']

function safeDeclaration(node: CssNode, allowed: string[], noImage: boolean): string {
    if (node.type !== 'Declaration' || node.value.type !== 'Value') return ''
    const prop = node.property.toLowerCase()
    if (!allowed.includes(prop)) return ''
    let valid = true
    walk(node.value, child => {
        switch (child.type) {
            case 'Value': case 'Hash': case 'Number': case 'Percentage': case 'Operator': break
            case 'Identifier':
                if (!/^[a-z-]+$/i.test(child.name)) valid = false
                break
            case 'Dimension':
                if (!/^(px|em|rem|deg)$/i.test(child.unit)) valid = false
                if (child.unit !== 'deg' && Math.abs(Number(child.value)) > (child.unit === 'px' ? 128 : 8)) valid = false
                break
            case 'Function':
                if (!/^(rgb|rgba|hsl|hsla|linear-gradient|radial-gradient)$/i.test(child.name)) valid = false
                break
            case 'Url':
                if (noImage || !['background', 'background-image'].includes(prop) || !/^https:\/\//i.test(child.value)) {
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

// 选择器只作为装修目标的名字，实际输出使用站点控制的选择器。
function target(name: string, preview: boolean): [string, string[]] | undefined {
    const scope = preview ? '.first-post-preview' : '.thread-page'
    if (name === 'body' || name === '#app') return [preview ? scope : name, background]
    if (name === '.n-button') return [scope + ' .post-theme-button', button]
    if (name === '.post-item' || name === '.thread-title-container' || /^#f_\d+$/.test(name)) {
        return [scope + ' ' + name, card]
    }
    const content = scope + ' .first-post-content'
    if (name === '.post-span' || name === '.post-content') return [content, local]
    if (/^\.[a-zA-Z_][\w-]*$/.test(name)) return [content + ' .decoration-' + name.slice(1), local]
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
                const mapping = target(generate(selector), preview)
                if (!mapping) continue
                const [destination, properties] = mapping
                if (!groups.has(properties)) groups.set(properties, [])
                groups.get(properties)!.push(destination)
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
