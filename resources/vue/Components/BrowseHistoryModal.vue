<script setup lang="ts">
import { getScopedLocalStorage } from '@/js/androidAuth'
import { pageForFloor, useBrowseLogger } from '@/js/func/browseLogger'
import { useCommonStore } from '@/stores/common'
import { useStorage } from '@vueuse/core'
import dayjs from 'dayjs'
import { NEllipsis, NEmpty, NModal, NText } from 'naive-ui'
import { nextTick, watch } from 'vue'
import { useRoute } from 'vue-router'

const show = defineModel<boolean>('show', { required: true })
const route = useRoute()
const commonStore = useCommonStore()
const newWindow = useStorage('new_window_to_post', false, getScopedLocalStorage(), { writeDefaults: false })
const { history, reload } = useBrowseLogger()

watch(show, (visible) => {
    if (visible) reload()
})

let pendingResume: { id: number; floor: number } | undefined

function isCurrentPage(id: number, floor: number) {
    return route.name === 'thread' && Number(route.params.threadId) === id &&
        Number(route.params.page || 1) === pageForFloor(floor) && !route.query.search
}

function resume(event: MouseEvent, id: number, floor: number) {
    if (!newWindow.value && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey &&
        isCurrentPage(id, floor)) {
        pendingResume = { id, floor }
    }
    show.value = false
}

async function restoreSamePage() {
    const target = pendingResume
    pendingResume = undefined
    await nextTick()
    if (target && isCurrentPage(target.id, target.floor)) {
        document.getElementById('f_' + target.floor)?.scrollIntoView({ block: 'center' })
    }
}
</script>

<template>
    <n-modal v-model:show="show" preset="card" title="浏览历史" aria-label="浏览历史" size="small" closable
        :style="{ maxWidth: commonStore.modalMaxWidth }" @close="show = false" @after-leave="restoreSamePage">
        <n-empty v-if="history.length === 0" description="暂无浏览历史" />
        <ul v-else class="history-list">
            <li v-for="entry in history" :key="entry.id" class="history-entry">
                <router-link class="history-title" :to="{ name: 'thread', params: { threadId: entry.id } }"
                    :target="newWindow ? '_blank' : undefined" @click="show = false">
                    <n-ellipsis>{{ entry.title }}</n-ellipsis>
                </router-link>
                <div class="history-details">
                    <n-text depth="3" tag="time" :datetime="new Date(entry.visitedAt).toISOString()">
                        {{ dayjs(entry.visitedAt).tz().format('M月D日 HH:mm') }}
                    </n-text>
                    <router-link :to="{ name: 'thread', params: { threadId: entry.id, page: entry.lastPage } }"
                        :target="newWindow ? '_blank' : undefined" @click="show = false">
                        最新一页
                    </router-link>
                    <router-link :to="{ name: 'thread', params: { threadId: entry.id, page: pageForFloor(entry.floor) } }"
                        :target="newWindow ? '_blank' : undefined" @click="resume($event, entry.id, entry.floor)">
                        浏览到 {{ entry.floor }} 楼
                    </router-link>
                </div>
            </li>
        </ul>
    </n-modal>
</template>

<style scoped>
.history-list {
    max-height: 65vh;
    overflow-y: auto;
    margin: 0;
    padding: 0;
    list-style: none;
}

.history-entry {
    padding: 8px 2px;
}

.history-title {
    display: block;
}

.history-details {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 12px;
    font-size: 0.875em;
}
</style>
