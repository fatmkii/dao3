<script setup lang="ts">
import { FButton, FInput, FInputGroupLabel } from '@custom'
import { NCard, NFlex, NInputGroup, NModal, NRadioButton, NRadioGroup, NSelect, NText } from 'naive-ui'
import { computed, shallowRef } from 'vue'
import { useCommonStore } from '@/stores/common'

const commonStore = useCommonStore()
const emit = defineEmits<{
    insertCode: [code: string]
    align: [direction: string]
}>()

const fields = {
    spoiler: { label: '折叠内容', first: '显示内容', second: '隐藏内容' },
    url: { label: '超链接', first: '显示文字', second: '链接网址' },
    img: { label: '图片', first: '图片链接', second: '' },
    s: { label: '删除线', first: '删除文字', second: '' },
    align: { label: '对齐', first: '', second: '' },
}
type Kind = keyof typeof fields
const htmlOptions = (['spoiler', 'url', 'img', 's'] as const).map(value => ({ value, label: fields[value].label }))
const visible = shallowRef(false)
const html = shallowRef(false)
const kind = shallowRef<Kind>('spoiler')
const first = shallowRef('')
const second = shallowRef('')
const direction = shallowRef('center')
const code = computed(() => {
    const a = first.value
    const b = second.value
    switch (kind.value) {
        case 'spoiler': return html.value ? `<details><summary>${a}</summary>${b}</details>` : `[spoiler=${a}]${b}[/spoiler]`
        case 'url': return html.value ? `<a href="${b}">${a}</a>` : `[url=${b}]${a}[/url]`
        case 'img': return `<img src="${a}">`
        case 's': return `<del>${a}</del>`
        case 'align': return `[align=${direction.value}]${a}[/align]`
    }
})

function setKind(type: Kind, selection = '') {
    kind.value = type
    first.value = type === 'spoiler' ? '显示内容' : selection || (type === 'url' ? '点我跳转' : '')
    second.value = type === 'spoiler' ? selection || '隐藏内容' : ''
    direction.value = 'center'
}

function show(type?: 'spoiler' | 'url' | 'align', selection = '') {
    html.value = !type
    setKind(type ?? 'spoiler', selection)
    visible.value = true
}
defineExpose({ show })

// 弹窗退出时会恢复触发按钮的焦点，等它退出后再把光标交回正文。
let confirmed = false
function insert() {
    confirmed = true
    visible.value = false
}

function afterLeave() {
    if (!confirmed) return
    confirmed = false
    if (kind.value === 'align') emit('align', direction.value)
    else emit('insertCode', code.value)
}
</script>

<template>
    <n-modal v-model:show="visible" @after-leave="afterLeave">
        <n-card :style="{ maxWidth: commonStore.modalMaxWidth }" :title="html ? '快捷代码' : fields[kind].label"
            closable @close="visible = false" size="small" role="dialog">
            <n-flex vertical>
                <n-text>代码预览：</n-text>
                <n-text style="overflow-wrap: anywhere">{{ code }}</n-text>
                <n-input-group v-if="html">
                    <f-input-group-label style="width: 5.2rem;">代码内容</f-input-group-label>
                    <n-select :value="kind" :options="htmlOptions" @update:value="setKind($event)" />
                </n-input-group>
                <n-radio-group v-if="kind === 'align'" v-model:value="direction">
                    <n-radio-button value="center">居中</n-radio-button>
                    <n-radio-button value="left">居左</n-radio-button>
                    <n-radio-button value="right">居右</n-radio-button>
                </n-radio-group>
                <template v-else>
                    <n-input-group>
                        <f-input-group-label style="width: 5.2rem;">{{ fields[kind].first }}</f-input-group-label>
                        <f-input v-model:value="first" :placeholder="fields[kind].first" @keyup.enter="insert" />
                    </n-input-group>
                    <n-input-group v-if="fields[kind].second">
                        <f-input-group-label style="width: 5.2rem;">{{ fields[kind].second }}</f-input-group-label>
                        <f-input v-model:value="second" :placeholder="fields[kind].second" @keyup.enter="insert" />
                    </n-input-group>
                </template>
            </n-flex>
            <template #action>
                <n-flex justify="end">
                    <f-button type="primary" @click="insert">插入</f-button>
                    <f-button @click="visible = false">关闭</f-button>
                </n-flex>
            </template>
        </n-card>
    </n-modal>
</template>
