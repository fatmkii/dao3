import { generate, parse, walk, type CssNode } from 'css-tree'

// Only direct, static background URLs may load resources. Reject unknown syntax
// rather than passing the parser's unparsed Raw nodes through to the browser.
const functions = new Set((
    'rgb rgba hsl hsla hwb lab lch oklab oklch color color-mix calc min max clamp ' +
    'linear-gradient radial-gradient conic-gradient repeating-linear-gradient repeating-radial-gradient ' +
    'repeating-conic-gradient translate translatex translatey translatez translate3d scale scalex scaley ' +
    'scale3d rotate rotatex rotatey rotatez rotate3d skew skewx skewy matrix matrix3d perspective ' +
    'cubic-bezier steps linear blur brightness contrast grayscale hue-rotate invert opacity saturate ' +
    'sepia drop-shadow repeat minmax fit-content'
).split(' '))

function safeValue(value: CssNode, background: boolean) {
    let valid = true
    walk(value, node => {
        if (node.type === 'Raw' || (node.type === 'Function' && !functions.has(node.name.toLowerCase()))) valid = false
        if (node.type === 'Url') {
            if (!background || !/^https:\/\//i.test(node.value)) {
                valid = false
                return
            }
            try {
                const url = new URL(node.value)
                if (url.protocol !== 'https:' || url.username || url.password) valid = false
                node.value = url.href
            } catch {
                valid = false
            }
        }
    })
    return valid
}

export function postCss(css: string, inline: boolean, noImage: boolean): string {
    try {
        const tree = parse(css, {
            context: inline ? 'declarationList' : 'stylesheet',
            parseCustomProperty: true,
        })
        walk(tree, function (node, item, list) {
            if (node.type === 'Declaration') {
                const property = node.property.toLowerCase()
                const background = !noImage && (property === 'background' || property === 'background-image')
                if (!safeValue(node.value, background)) list.remove(item)
                return walk.skip
            }
            if (node.type === 'Atrule' && (!/^(media|keyframes|-webkit-keyframes)$/i.test(node.name)
                || !node.block || !node.prelude || !safeValue(node.prelude, false))) {
                list.remove(item)
                return walk.skip
            }
            if (node.type === 'Raw') throw new Error('Invalid post CSS')
        })
        return generate(tree)
    } catch {
        return ''
    }
}
