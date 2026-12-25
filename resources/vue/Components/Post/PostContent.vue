<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch, watchEffect } from 'vue'
import { useCommonStore } from '@/stores/common'

const props = defineProps<{ html: string | DocumentFragment }>()
const emit = defineEmits<{
    elementChange: [element: HTMLSpanElement | null]
    imageClick: [image: HTMLImageElement]
}>()
const commonStore = useCommonStore()
const element = ref<HTMLSpanElement | null>(null)
const style = computed(() => ({ fontSize: commonStore.userCustom.fontSizePost + 'px' }))
watchEffect(() => {
    element.value?.replaceChildren(typeof props.html === 'string' ? props.html : props.html.cloneNode(true))
})
watch(element, value => emit('elementChange', value), { flush: 'post' })
onBeforeUnmount(() => emit('elementChange', null))

function handleClick(event: MouseEvent) {
    const target = event.target
    if (!(target instanceof HTMLImageElement)) return
    if (target.hasAttribute('origin-src')) {
        const oldSrc = target.getAttribute('src')
        target.setAttribute('src', target.getAttribute('origin-src') ?? '')
        target.setAttribute('origin-src', oldSrc ?? '')
    } else {
        emit('imageClick', target)
    }
}
</script>

<template>
    <span ref="element" class="post-span" :style="style" @click="handleClick"></span>
</template>
