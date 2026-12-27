<script setup lang="ts">
import { NButton, NColorPicker, NFlex } from 'naive-ui'
import { shallowRef } from 'vue'

defineProps<{ disabled: boolean }>()
const emit = defineEmits<{
    wrap: [tag: string, value?: string]
    dialog: [type: 'spoiler' | 'url' | 'align']
    undo: []
    clear: []
}>()

const swatches = ['#4B9E5F', '#BF3F53', '#E4A341', '#5896F5']
const color = shallowRef(swatches[0])
const picking = shallowRef(false)
</script>

<template>
    <n-flex class="bbcode-toolbar" role="group" aria-label="BBCode 编辑栏" justify="start" :size="6"
        :inert="disabled || undefined">
        <n-button v-for="tag in ['b', 'i', 'u', 's']" :key="tag" tertiary @click="emit('wrap', tag)">
            <component :is="tag">{{ tag.toUpperCase() }}</component>
        </n-button>
        <span class="color-control">
            <n-button tertiary :aria-expanded="picking" @click="picking = true">色</n-button>
            <n-color-picker v-model:show="picking" v-model:value="color" :modes="['hex']" :show-alpha="false"
                :swatches="swatches" :actions="['confirm']" placement="top" @confirm="emit('wrap', 'color', color)" />
        </span>
        <n-button tertiary @click="emit('wrap', 'blackout')">涂黑</n-button>
        <n-button tertiary @click="emit('wrap', 'img')">图</n-button>
        <n-button tertiary @click="emit('dialog', 'spoiler')">折叠</n-button>
        <n-button tertiary @click="emit('dialog', 'url')">链接</n-button>
        <n-button tertiary @click="emit('dialog', 'align')">对齐</n-button>
        <n-button tertiary @click="emit('undo')">撤回</n-button>
        <n-button tertiary type="warning" @click="emit('clear')">清空</n-button>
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
