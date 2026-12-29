<script setup lang="ts">
import { computed, h, onBeforeUnmount, ref, watch, watchPostEffect } from 'vue'
import { useCommonStore } from '@/stores/common'
import { renderBBCode } from './bbcode'
import { firstPost } from './firstPost'
import type { PostDisplayOptions } from './formatPostContent'

const props = defineProps<{
    content: string
    format: 'first' | 'mixed' | 'legacy' | 'text' | 'bbcode'
    options: PostDisplayOptions
    parsed?: ReturnType<typeof renderBBCode> & { css?: string }
}>()
const first = computed(() => {
    if (props.format === 'first') return firstPost(props.content, props.options)
    if (props.format === 'mixed') return props.parsed ?? firstPost(props.content, props.options, true)
})
const Mixed = () => h('span', { class: 'first-post-content' }, first.value?.nodes)
const Decoration = () => first.value?.css ? h('style', first.value.css) : null
const Reply = () => props.parsed?.nodes ?? renderBBCode(props.content, props.options).nodes
const emit = defineEmits<{
    elementChange: [element: HTMLSpanElement | null]
    imageClick: [image: HTMLImageElement]
}>()
const commonStore = useCommonStore()
const element = ref<HTMLSpanElement | null>(null)
const style = computed(() => ({ fontSize: commonStore.userCustom.fontSizePost + 'px' }))
watch(element, value => emit('elementChange', value), { flush: 'post' })
onBeforeUnmount(() => emit('elementChange', null))

// CSS 背景位于图标后面。只有当前主题的单张背景图加载成功后才隐藏原图标。
watchPostEffect(onCleanup => {
    if (!first.value?.css || props.options.preview || props.options.noImageMode) return
    const page = element.value?.closest('.thread-page')
    const button = page?.querySelector(':scope > .sidebar > .sidebar-button')
    if (!button) return
    const background = getComputedStyle(button).backgroundImage
    const url = background.match(/^url\("(https:\/\/[^"]+)"\)$/)?.[1]
    if (!url) return
    const image = new Image()
    image.onload = () => {
        if (getComputedStyle(button).backgroundImage === background) button.setAttribute('data-custom-icon', '')
    }
    image.src = url
    onCleanup(() => {
        image.onload = null
        button.removeAttribute('data-custom-icon')
    })
})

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
            <span v-else-if="'html' in first" class="first-post-content" v-html="first.html"></span>
        </template>
        <Reply v-else-if="format === 'bbcode'" />
        <template v-else>{{ content }}</template>
    </span>
</template>
