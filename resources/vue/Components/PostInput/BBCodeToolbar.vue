<script setup lang="ts">
import { useStorage } from '@vueuse/core'
import { NButton, NColorPicker, NFlex } from 'naive-ui'
import { shallowRef } from 'vue'

defineProps<{ disabled: boolean }>()
const emit = defineEmits<{
    wrap: [tag: string, value?: string]
    dialog: [type: 'spoiler' | 'url' | 'align']
}>()

const expanded = shallowRef(false)
const defaultColors = ['#4B9E5F', '#BF3F53', '#E4A341', '#5896F5']
const maxRecentColors = 4
const recentColors = useStorage<string[]>('bbcode_recent_colors', [], localStorage, { writeDefaults: false })
if (recentColors.value.length > maxRecentColors) recentColors.value = recentColors.value.slice(-maxRecentColors)
const color = shallowRef(defaultColors[0])
const picking = shallowRef(false)

function confirmColor() {
    const value = color.value.toUpperCase()
    if (!defaultColors.includes(value)) {
        recentColors.value = [...recentColors.value.filter(item => item !== value), value].slice(-maxRecentColors)
    }
    emit('wrap', 'color', value)
}
</script>

<template>
    <n-flex class="bbcode-toolbar" role="group" aria-label="BBCode 编辑栏" justify="start" :size="6"
        :inert="disabled || undefined">
        <n-button v-for="tag in ['b', 'i']" :key="tag" tertiary @click="emit('wrap', tag)">
            <component :is="tag">{{ tag.toUpperCase() }}</component>
        </n-button>
        <n-button tertiary @click="emit('wrap', 'size', '24')">大</n-button>
        <span class="color-control">
            <n-button tertiary :aria-expanded="picking" @click="picking = true">色</n-button>
            <n-color-picker v-model:show="picking" v-model:value="color" :modes="['hex']" :show-alpha="false"
                :swatches="[...defaultColors, ...recentColors]" :actions="['confirm']" placement="top" @confirm="confirmColor" />
        </span>
        <n-button tertiary @click="emit('wrap', 'blackout')" title="涂黑">黑</n-button>
        <n-button tertiary @click="emit('wrap', 'img')">图</n-button>
        <n-button tertiary @click="emit('dialog', 'spoiler')" title="折叠">折</n-button>
        <template v-if="expanded">
            <n-button v-for="tag in ['u', 's']" :key="tag" tertiary @click="emit('wrap', tag)">
                <component :is="tag">{{ tag.toUpperCase() }}</component>
            </n-button>
            <n-button tertiary @click="emit('dialog', 'url')">链接</n-button>
            <n-button tertiary @click="emit('dialog', 'align')">对齐</n-button>
            <n-button tertiary @click="emit('wrap', 'audio')" title="插入 HTTPS 音频直链">音频</n-button>
            <n-button tertiary @click="emit('wrap', 'video')" title="插入 HTTPS 视频直链">视频</n-button>
        </template>
        <n-button tertiary :aria-expanded="expanded" @click="expanded = !expanded">
            {{ expanded ? '收回' : '更多' }}
        </n-button>
    </n-flex>
</template>

<style scoped>
.bbcode-toolbar .n-button {
    min-width: 34px;
    padding: 0 9px;
}

.color-control {
    position: relative;
    display: flex;
}

/* 保留取色面板的定位锚点，用文字按钮作为触发器。 */
.color-control .n-color-picker {
    position: absolute;
    inset: 0;
    visibility: hidden;
}
</style>
