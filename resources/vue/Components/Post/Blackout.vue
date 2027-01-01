<script setup lang="ts">
import { shallowRef } from 'vue'

const revealed = shallowRef(false)
function toggle(event: Event) {
    if (revealed.value && event.target instanceof Element && event.target.closest('a, img, audio, video, summary')) return
    event.stopPropagation()
    event.preventDefault()
    revealed.value = !revealed.value
}
</script>

<template>
    <span class="blackout" role="button" tabindex="0" :aria-expanded="revealed"
        :aria-label="revealed ? '重新涂黑内容' : '显示涂黑内容'"
        @click="toggle" @keydown.enter.self="toggle" @keydown.space.self="toggle">
        <span :inert="revealed ? undefined : true"><slot /></span>
    </span>
</template>

<style scoped>
.blackout {
    cursor: pointer;
    border-radius: 2px;
}
.blackout[aria-expanded="false"] {
    background: #000;
}
.blackout[aria-expanded="false"] > span {
    opacity: 0;
    pointer-events: none;
    user-select: none;
}
</style>
