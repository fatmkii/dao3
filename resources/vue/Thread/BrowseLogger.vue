<script setup lang="ts">
import { pageForFloor, useBrowseLogger, type BrowseMetadata } from '@/js/func/browseLogger'
import { NAlert } from 'naive-ui'
import { computed, nextTick, onActivated, onDeactivated, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'

const props = defineProps<{
    postsListLoading: boolean
    isSearch: boolean
    threadId: number
    page: number
    metadata?: BrowseMetadata
}>()

const route = useRoute()
const browseLogger = useBrowseLogger()
const floor = computed(() => browseLogger.data.value[props.threadId]?.floor)
const showThis = ref(false)
let scrollTimer: ReturnType<typeof setTimeout> | undefined

function scrollWatch() {
    if (props.postsListLoading || !props.metadata) return
    const path = route.fullPath
    clearTimeout(scrollTimer)
    scrollTimer = setTimeout(() => {
        if (path !== route.fullPath || props.postsListLoading || !props.metadata) return

        const elements = document.elementsFromPoint(window.innerWidth / 2, 100)
        const visibleFloor = Math.max(0, ...elements.map(element => Number(element.getAttribute('floor')) || 0))
        if (visibleFloor > (floor.value ?? 0)) {
            browseLogger.logFloor(props.threadId, visibleFloor, props.metadata)
        }
    }, 100)
}

watch(() => props.postsListLoading, async (loading) => {
    showThis.value = false
    if (loading || props.isSearch || route.hash) return
    const path = route.fullPath
    await nextTick()
    if (path !== route.fullPath || props.postsListLoading || !props.metadata || floor.value === undefined) return

    const lastPage = pageForFloor(floor.value)
    if (lastPage === props.page && floor.value !== 0) {
        const target = document.getElementById('f_' + floor.value)
        if (target) {
            target.scrollIntoView({ behavior: 'auto', block: 'center' })
            window.$message.success(`已自动滚到上次浏览进度${floor.value}楼`)
        }
    }
    showThis.value = lastPage > props.page
})

function stopScrollWatch() {
    showThis.value = false
    clearTimeout(scrollTimer)
    window.removeEventListener('scroll', scrollWatch)
}

onActivated(() => window.addEventListener('scroll', scrollWatch))
onDeactivated(stopScrollWatch)
onUnmounted(stopScrollWatch)
</script>

<template>
    <n-alert v-if="showThis && !isSearch && floor !== undefined" type="success" closable style="border-radius: 10px;">
        你上次已经浏览到{{ floor }}楼，
        <router-link :to="{ name: 'thread', params: { threadId, page: pageForFloor(floor) } }"
            @click="showThis = false">
            点击这里
        </router-link>
        跳转
    </n-alert>
</template>
