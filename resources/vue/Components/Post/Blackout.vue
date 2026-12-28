<script setup lang="ts">
import { shallowRef } from 'vue'

const revealed = shallowRef(false)
function reveal() {
    revealed.value = true
}
</script>

<template>
    <slot v-if="revealed" />
    <span v-else class="blackout" role="button" tabindex="0" aria-label="显示涂黑内容"
        @click.stop.prevent="reveal" @keydown.enter.stop.prevent="reveal" @keydown.space.stop.prevent="reveal">
        <span inert><slot /></span>
    </span>
</template>

<style scoped>
.blackout {
    cursor: pointer;
    background: #000;
    border-radius: 2px;
}
.blackout > span {
    opacity: 0;
    pointer-events: none;
    user-select: none;
}
</style>
