<script setup lang="ts">
import { computed, h, onBeforeUnmount, ref, watch } from 'vue'
import { useCommonStore } from '@/stores/common'
import { renderBBCode } from './bbcode'
import { firstPost } from './firstPost'
import type { PostDisplayOptions } from './formatPostContent'

const props = defineProps<{
    content: string
    format: 'first' | 'mixed' | 'legacy' | 'text' | 'bbcode'
    options: PostDisplayOptions
}>()
const first = computed(() => props.format === 'first' || props.format === 'mixed'
    ? firstPost(props.content, props.options, props.format === 'mixed') : undefined)
const Mixed = () => h('span', { class: 'first-post-content' }, first.value?.nodes)
const Decoration = () => first.value?.css ? h('style', first.value.css) : null
const Reply = () => renderBBCode(props.content, props.options)
const emit = defineEmits<{
    elementChange: [element: HTMLSpanElement | null]
    imageClick: [image: HTMLImageElement]
}>()
const commonStore = useCommonStore()
const element = ref<HTMLSpanElement | null>(null)
const style = computed(() => ({ fontSize: commonStore.userCustom.fontSizePost + 'px' }))
watch(element, value => emit('elementChange', value), { flush: 'post' })
onBeforeUnmount(() => emit('elementChange', null))

function handleClick(event: MouseEvent) {
    const target = event.target
    if (!(target instanceof HTMLImageElement)) return
    if (target.classList.contains('img-svg')) {
        const oldSrc = target.getAttribute('src')
        target.setAttribute('src', target.getAttribute('origin-src') ?? '')
        target.setAttribute('origin-src', oldSrc ?? '')
    } else {
        emit('imageClick', target)
    }
}
</script>

<template>
    <span v-if="format === 'legacy'" ref="element" class="post-span" :style="style" @click="handleClick" v-html="content"></span>
    <span v-else ref="element" class="post-span" :style="style" @click="handleClick">
        <template v-if="first">
            <Decoration />
            <Mixed v-if="first.nodes" />
            <span v-else class="first-post-content" v-html="first.html"></span>
        </template>
        <Reply v-else-if="format === 'bbcode'" />
        <template v-else>{{ content }}</template>
    </span>
</template>
