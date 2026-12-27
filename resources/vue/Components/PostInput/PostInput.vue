<template>
    <n-flex vertical :inert="mode === 'edit_thread' && disabled ? true : undefined">
        <!-- 实时预览用组件 -->
        <n-flex v-if="showPreview" vertical :class="{ 'first-post-preview': mode !== 'post' }">
            <n-card v-if="mode !== 'post'" class="thread-title-container" size="small" key="title-card">
                <span class="thread-title" :style="{ fontSize: commonStore.userCustom.fontSizeThreadList + 'px' }">
                    {{ titleInput || '标题预览' }} [0]
                </span>
            </n-card>
            <PostItem :post-data="postDataForPreview" :forum-id="0" :preview-mode="true"
                :no-image-mode="noImageMode" :no-emoji-mode="noEmojiMode" :no-custom-emoji-mode="noCustomEmojiMode"
                :use-url-mode="useUrlMode" />
        </n-flex>
        <!-- 昵称输入及功能 -->
        <n-flex size="small" :wrap="false" :align="'center'"
            :style="{ paddingRight: commonStore.isMobile ? '24px' : '0px' }">
            <n-input-group style="max-width: 300px;">
                <f-input-group-label style="width: 3.2rem;">昵称</f-input-group-label>
                <f-input :maxlength="30" v-model:value="nicknameInput" :disabled="mode === 'edit_thread'" show-count :input-props="nicknameInputStyle" />
            </n-input-group>
            <n-dropdown :trigger="commonStore.isMobile ? 'click' : 'hover'" :options="funcOptions"
                placement="bottom-start">
                <f-button size="medium" style="flex-shrink:0" :secondary="false">功能</f-button>
            </n-dropdown>
        </n-flex>
        <!-- 标题输入 -->
        <n-input-group v-if="mode !== 'post'">
            <f-input-group-label style="width: 3.2rem;">标题</f-input-group-label>
            <f-input :maxlength="100" v-model:value="titleInput" :disabled="mode === 'edit_thread'" show-count placeholder="标题内容" />
        </n-input-group>
        <!-- 表情包 -->
        <EmojiTab :auto-hide="emojiAutoHide" :random-heads-group="randomHeadsGroup" @append-emoji="emojiAppend" />
        <!-- 功能图标栏 -->
        <n-flex :size="commonStore.isMobile ? 'small' : 'medium'" justify="end" :align="'center'"
            :style="{ paddingRight: commonStore.isMobile ? '24px' : '0px' }">
            <!-- 不常用涂鸦板和屏蔽词折叠 -->
            <n-dropdown trigger="click" :options="IconOptions" @select="dropdownSelect"
                :size="commonStore.isMobile ? 'medium' : 'large'">
                <n-icon :size="commonStore.isMobile ? 20 : 24" style="cursor: pointer;">
                    <Dropdown />
                </n-icon>
            </n-dropdown>
            <n-popover v-if="recordingVisible" placement="bottom-start"
                :trigger="commonStore.isMobile ? 'click' : 'hover'">
                <template #trigger>
                    <n-icon :size="commonStore.isMobile ? 28 : 32" class="recording-input-icon"
                        aria-label="录音" :aria-disabled="recordingDisabled" :tabindex="recordingDisabled ? -1 : 0"
                        @keydown.enter.prevent="openRecordingFromInput" @keydown.space.prevent="openRecordingFromInput">
                        <Audio @click="openRecordingFromInput" />
                    </n-icon>
                </template>
                录音
            </n-popover>
            <!-- 红包 -->
            <n-popover v-if="mode === 'post'" placement="bottom-start"
                :trigger="commonStore.isMobile ? 'click' : 'hover'">
                <template #trigger>
                    <n-icon :size="commonStore.isMobile ? 28 : 32">
                        <Hongbao style="cursor: pointer;" @click="HongbaoModalCom?.show()" />
                    </n-icon>
                </template>
                发红包
            </n-popover>
            <!-- 大乱斗 -->
            <n-popover v-if="mode === 'post'" placement="bottom-start"
                :trigger="commonStore.isMobile ? 'click' : 'hover'">
                <template #trigger>
                    <n-icon :size="commonStore.isMobile ? 28 : 32">
                        <Game style="cursor: pointer;" @click="BattleModalCom?.show()" />
                    </n-icon>
                </template>
                大乱斗
            </n-popover>
            <!-- roll点 -->
            <n-popover v-if="mode === 'post'" placement="bottom-start"
                :trigger="commonStore.isMobile ? 'click' : 'hover'">
                <template #trigger>
                    <n-icon :size="commonStore.isMobile ? 28 : 32">
                        <Dice style="cursor: pointer;" @click="RollModalCom?.show()" />
                    </n-icon>
                </template>
                Roll点
            </n-popover>
            <!-- 代码 -->
            <n-popover placement="bottom-start" :trigger="commonStore.isMobile ? 'click' : 'hover'">
                <template #trigger>
                    <button type="button" aria-label="快捷代码" style="all: unset; display: flex; cursor: pointer;"
                        @click="CodeModalCom?.show()">
                        <n-icon :size="commonStore.isMobile ? 28 : 32"><Code /></n-icon>
                    </button>
                </template>
                快捷代码
            </n-popover>
            <!-- 分割线 -->
            <n-divider vertical />
            <!-- 撤销 -->
            <n-popover placement="bottom-start" :trigger="commonStore.isMobile ? 'click' : 'hover'">
                <template #trigger>
                    <n-icon :size="commonStore.isMobile ? 28 : 32">
                        <Undo style="cursor: pointer;" @click="contentInputRevoke" />
                    </n-icon>
                </template>
                撤销
            </n-popover>
            <!-- 清空 -->
            <n-popover placement="bottom-start" :trigger="commonStore.isMobile ? 'click' : 'hover'">
                <template #trigger>
                    <n-icon :size="commonStore.isMobile ? 28 : 32">
                        <Earser style="cursor: pointer;" @click="clearContent" />
                    </n-icon>
                </template>
                清空
            </n-popover>
        </n-flex>
        <!-- 输入框 -->
        <n-input v-model:value="contentInput" type="textarea" :placeholder="textareaPlaceHolder" :rows="inputRows"
            ref="contentInputDom" :style="inputStyle" :input-props="{ id: 'content-input' }" :disabled="userIsLocked || disabled"
            @update:value="rememberContentSelectionAfterInput"
            @change="contentInputChange" @input="rememberContentSelection" @click="rememberContentSelection"
            @keyup="rememberContentSelection" @keyup.ctrl.enter="handleCommit($event)" @blur="handleContentBlur"
            @select="rememberContentSelection"
            @focus="handleContentFocus" />
        <!-- 提交按钮等 -->
        <n-flex justify="end" :align="'center'">
            <AndroidImageUpload v-if="isAndroidApp" :user-is-locked="userIsLocked" :forum-id="forumId"
                :thread-id="threadId" @insert-image="insertImageHandle" />
            <ImageUpload v-else :bbcode="mode === 'post'" :user-is-locked="userIsLocked" :forum-id="forumId" :thread-id="threadId"
                @insert-image="insertImageHandle" />
            <ThreadSchedulePicker v-if="mode === 'thread'" v-model="scheduledDateInput"
                :disabled="handling || userIsLocked || disabled" />
            <span v-if="recordingAttachment" class="recording-attachment-link" role="link"
                :aria-disabled="recordingDisabled" :tabindex="recordingDisabled ? -1 : 0"
                @click="openRecordingFromInput" @keydown.enter.prevent="openRecordingFromInput">
                已录音 {{ (recordingAttachment.duration_ms / 1000).toFixed(1) }} 秒
            </span>
            <n-popover placement="bottom-start" trigger="hover" :disabled="commonStore.isMobile">
                <template #trigger>
                    <f-button class="post-theme-button" type="primary" @click="handleCommit($event)" :loading="handling"
                        :disabled="handling || userIsLocked || disabled || !!recordingPending">提交</f-button>
                </template>
                可以Ctrl+Enter
            </n-popover>
        </n-flex>
        <!-- 各种modal -->
        <HongbaoModal v-if="mode === 'post'" ref="HongbaoModalCom" :thread-id="threadId" :forum-id="forumId"
            @refresh-posts-list="emit('refreshPostsList')" />
        <BattleModal v-if="mode === 'post'" ref="BattleModalCom" :thread-id="threadId" :forum-id="forumId"
            :random-heads-group="randomHeadsGroup" @refresh-posts-list="emit('refreshPostsList')" />
        <RollModal v-if="mode === 'post'" ref="RollModalCom" :thread-id="threadId" :forum-id="forumId"
            @refresh-posts-list="emit('refreshPostsList')" />
        <PingbiciModal ref="PingbiciModalCom" />
        <CodeModal :bbcode="mode === 'post'" ref="CodeModalCom" @insert-code="insertCodeHandle" />
        <DrawerModal ref="DrawerModalCom" @insert-image="insertImageHandle" :user-is-locked="userIsLocked"
            :forum-id="forumId" :thread-id="threadId" />

    </n-flex>
</template>

<script setup lang="ts">
import { useRecordingAttachment } from '@/composables/useRecordingAttachment'
import { renderIcon } from '@/js/func/renderIcon'
import showDialog from '@/js/func/showDialog'
import { useAndroidAppBridge } from '@/composables/useAndroidAppBridge'
import { useCommonStore } from '@/stores/common'
import { useUserStore } from '@/stores/user'
import RollModal from '@/vue/Components/PostInput/RollModal.vue'
import PostItem from '@/vue/Thread/PostItem/PostItem.vue'
import { FButton, FCheckbox, FInput, FInputGroupLabel } from '@custom'
import { MoneyCollectOutlined as Hongbao, StopOutlined as Mute, AudioOutlined as Audio } from '@vicons/antd'
import { Code24Regular as Code, DrawShape24Regular as Draw, Eraser24Regular as Earser } from '@vicons/fluent'
import { DiceOutline as Dice, EllipsisHorizontal as Dropdown, GameControllerOutline as Game, ArrowUndoOutline as Undo } from '@vicons/ionicons5'
import { useStorage } from '@vueuse/core'
import { getScopedLocalStorage } from '@/js/androidAuth'
import { NDivider, NDropdown, NFlex, NIcon, NInput, NInputGroup, NPopover, NCard, useThemeVars } from 'naive-ui'
import { computed, h, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue'
import ThreadSchedulePicker from './ThreadSchedulePicker.vue'
import { isThreadScheduleDateValid, threadScheduleLabel } from '@/js/func/threadSchedule'
import AndroidImageUpload from './AndroidImageUpload.vue'
import BattleModal from './BattleModal.vue'
import CodeModal from './CodeModal.vue'
import DrawerModal from './DrawerModal.vue'
import EmojiTab from './EmojiTab.vue'
import HongbaoModal from './HongbaoModal.vue'
import ImageUpload from './ImageUpload.vue'
import PingbiciModal from './PingbiciModal.vue'

//基础数据
const userStore = useUserStore()
const commonStore = useCommonStore()
const themeVars = useThemeVars()
const { isAndroidApp } = useAndroidAppBridge()

const contentInputDom = ref<HTMLInputElement | null>(null) //输入框的组件引用

//各种Modal
const HongbaoModalCom = ref<InstanceType<typeof HongbaoModal> | null>(null)
const BattleModalCom = ref<InstanceType<typeof BattleModal> | null>(null)
const RollModalCom = ref<InstanceType<typeof RollModal> | null>(null)
const PingbiciModalCom = ref<InstanceType<typeof PingbiciModal> | null>(null)
const CodeModalCom = ref<InstanceType<typeof CodeModal> | null>(null)
const DrawerModalCom = ref<InstanceType<typeof DrawerModal> | null>(null)

//组件props
interface Props {
    mode: 'post' | 'thread' | 'edit_thread',
    initialValue?: { nickname: string, title: string, content: string },
    disabled: boolean,//可否输入（有时候需要禁止输入？）
    handling: boolean,//是否正在提交的状态
    forumId?: number,
    threadId?: number,
    scheduledAt?: string | null,
    randomHeadsGroup?: number,
}
const props = withDefaults(defineProps<Props>(), {
    forumId: 0,
    threadId: 0,
    randomHeadsGroup: 1,
})

const { visible: recordingVisible, attachment: recordingAttachment, pending: recordingPending, open: openRecording, clear: clearRecording } = useRecordingAttachment(computed(() => props.threadId), computed(() => props.mode === 'post'))

//输入框style
const inputStyle = computed(() => ({
    fontSize: commonStore.userCustom.fontSizeInput + 'px',
    borderRadius: '10px',
}))
//输入框高度行数
const inputRows = computed(() => {
    const lines = (contentInput.value.match(/\r?\n|\r/g) || []).length + 2;
    if (lines < 5) return 5
    if (lines > 10) return 10
    return lines
})

//用户禁言显示
const textareaPlaceHolder = computed(() => {
    if (props.disabled) {
        return props.mode === 'edit_thread' ? '正文内容' : (props.scheduledAt
            ? `预约主题暂不能回复（${threadScheduleLabel(props.scheduledAt)}）`
            : '预约主题暂不能回复（早上8点自动发出）')
    }
    if (userStore.userData.binggan.locked_ttl > 0) {
        return `你的饼干封禁中，将于${Math.floor(userStore.userData.binggan.locked_ttl / 3600) + 1}小时后解封`
    } else {
        return '正文内容'
    }
})
const userIsLocked = computed(() => userStore.userData.binggan.locked_ttl > 0)
const recordingDisabled = computed(() => props.handling || userIsLocked.value || props.disabled || !!recordingPending.value)
function openRecordingFromInput() {
    if (!recordingDisabled.value) openRecording()
}

//用户输入内容
const nicknameInput = ref<string>(props.initialValue?.nickname ?? (userStore.userData.binggan.nickname || '= ='))
const titleInput = ref<string>(props.initialValue?.title ?? '')
const contentInput = ref<string>(props.initialValue?.content ?? '')
const scheduledDateInput = ref<string | null>(null)
const postWithAdmin = ref<boolean>(false)

//复位输入内容
function resetInput() {
    clearRecording()
    nicknameInput.value = userStore.userData.binggan.nickname || '= ='
    titleInput.value = ""
    contentInput.value = ""
    scheduledDateInput.value = null
    postWithAdmin.value = false
}

//实时预览用的虚拟postData
const postDataForPreview = computed(() => ({
    id: 0,
    created_at: '预览模式',
    is_deleted: 0,//0=正常；1=被用户删除；2=被管理员删除
    thread_id: 0,
    battle_id: null,
    hongbao_id: null,
    floor: 0,
    random_head: 1,
    created_by_admin: 0, //0=一般用户 1=管理员发布，2=系统发布
    content: contentInput.value,
    content_version: props.mode === 'post' ? 2 as const : 0 as const,
    nickname: nicknameInput.value,
    is_your_post: true,
    hongbao_data: null
}))

//nicknameInput的class式样
const nicknameInputStyle = computed(() => {
    return { class: { 'nickname-input': true, 'admin': postWithAdmin.value } }
})

//“功能”选项下拉框
const scopedStorage = getScopedLocalStorage()
const noImageMode = useStorage('no_image_mode', false, scopedStorage)
const noEmojiMode = useStorage('no_emoji_mode', false, scopedStorage)
const noCustomEmojiMode = useStorage('no_custom_emoji_mode', false, scopedStorage)
const useUrlMode = useStorage('use_url_mode', false, scopedStorage)
const showPreview = ref<boolean>(false) //实时预览
const emojiAutoHide = useStorage<boolean>('emoji_auto_hide', false, getScopedLocalStorage()) //表情包自动收起
function renderFuncOptions() {
    let options = [
        h(FCheckbox, {
            checked: showPreview.value,
            'onUpdate:checked': (value: boolean) => showPreview.value = value,
            label: "实时预览"
        }),
        h(FCheckbox, {
            checked: emojiAutoHide.value,
            'onUpdate:checked': (value: boolean) => emojiAutoHide.value = value,
            label: "表情包自动收起"
        }),
    ]

    if (props.mode !== 'edit_thread' && userStore.userData.binggan.admin !== 0 && userStore.checkAdminForums(props.forumId)) {
        options.push(
            h(FCheckbox, {
                checked: postWithAdmin.value,
                'onUpdate:checked': (value: boolean) => postWithAdmin.value = value,
                label: "管理员"
            }),
        )
    }

    return h(
        NFlex,
        {
            style: 'padding:6px 8px',
            vertical: true,
        },
        () => options
    )
}
const funcOptions = [
    {
        key: 'funcOption',
        type: 'render',
        render: renderFuncOptions,
    },
]
//部分不常用图标按钮的下拉菜单
const IconOptions = [
    { label: '涂鸦板', key: 'draw', icon: renderIcon(Draw, { size: '1.5rem' }) },
    { label: '屏蔽词', key: 'mute', icon: renderIcon(Mute, { size: '1.5rem' }) },
]
function dropdownSelect(name: 'draw' | 'mute') {
    switch (name) {
        case 'mute':
            PingbiciModalCom.value?.show()
            break;
        case 'draw':
            DrawerModalCom.value?.show()
            break;
    }
}

//监控管理员自动设置昵称
watch(postWithAdmin, (value) => nicknameInput.value = value ? '管理员' : '= =')

//在最后一次选区插入，避免异步上传期间丢失光标位置。
const lastContentSelection = shallowRef({ start: 0, end: 0 })
function rememberContentSelection(event: Event) {
    if (!(event.target instanceof HTMLTextAreaElement)) return
    lastContentSelection.value = {
        start: event.target.selectionStart ?? 0,
        end: event.target.selectionEnd ?? event.target.selectionStart ?? 0,
    }
}
function rememberContentSelectionAfterInput() {
    void nextTick(() => {
        const textarea = document.getElementById('content-input')
        if (textarea instanceof HTMLTextAreaElement) {
            lastContentSelection.value = {
                start: textarea.selectionStart ?? contentInput.value.length,
                end: textarea.selectionEnd ?? textarea.selectionStart ?? contentInput.value.length,
            }
        }
    })
}
function insertTextAtCursorAndLog(text: string) {
    const contentInputTextarea = document.getElementById('content-input') as HTMLTextAreaElement
    const currentValue = contentInput.value
    const start = Math.min(lastContentSelection.value.start, currentValue.length)
    const end = Math.min(Math.max(lastContentSelection.value.end, start), currentValue.length)
    const caretPosition = start + text.length
    contentInput.value = currentValue.substring(0, start) + text + currentValue.substring(end)
    lastContentSelection.value = { start: caretPosition, end: caretPosition }
    contentInputChange()//记录一次输入历史
    void nextTick(() => {
        contentInputTextarea.focus()//返回焦点
        contentInputTextarea.setSelectionRange(caretPosition, caretPosition)
    })
}

//清空内容
function clearContent() {
    showDialog({ title: '要清空内容吗？', onPositiveClick: () => contentInput.value = '' })
}

//内容撤销上一步的功能
const contentInputHistory = ref<string[]>([props.initialValue?.content ?? ''])
function contentInputRevoke() {
    if (contentInputHistory.value.length > 1) {
        //撤回时弹出历史记录
        contentInputHistory.value.pop()
        contentInput.value = contentInputHistory.value.slice(-1)[0]//弹出后再拿最后一个元素
    }
}
function contentInputChange() {
    contentInputHistory.value.push(contentInput.value ?? '')
    //当正文输入发生变化时，往历史记录最后插入记录
    if (contentInputHistory.value.length > 20) {
        //历史记录最多20条，超出则从前面shift
        contentInputHistory.value.shift()
    }
}

//响应子组件的emojiAppend事件
function emojiAppend(emojiSrc: string, isMyEmoji: boolean) {
    if (props.mode === 'post') {
        const tag = isMyEmoji ? 'customemoji' : 'emoji'
        insertTextAtCursorAndLog(`[${tag}]${emojiSrc}[/${tag}]`)
        return
    }
    const className = isMyEmoji ? 'custom-emoji-img' : 'emoji-img'
    insertTextAtCursorAndLog(`<img src='${emojiSrc}' class='${className}'>`)
}

//响应子组件的insertCode事件
function insertCodeHandle(code: string) {
    insertTextAtCursorAndLog(code)
}

//响应子组件的insertImage事件
function insertImageHandle(imgSrc: string) {
    insertTextAtCursorAndLog(props.mode === 'post' ? `[img]${imgSrc}[/img]` : `<img src='${imgSrc}' />`)
}

//响应来自父组件的“回复引用”事件
function quoteHandle(content: string) {
    contentInput.value = content
    contentInputChange()
    contentInputDom.value?.focus()
}


//向父组件发出contentCommit事件
export interface contentCommit {
    nicknameInput: string,
    titleInput: string,
    contentInput: string,
    postWithAdmin: boolean,
    scheduledDate: string | null,
    ist: boolean,
    recordingId?: number,
}
const emit = defineEmits<{
    contentCommit: [content: contentCommit, resolve: (value: any) => void],
    refreshPostsList: []
}>()
function handleCommit(event: MouseEvent | KeyboardEvent) {
    if (recordingPending.value || props.handling || props.disabled || userIsLocked.value) return
    if (props.mode === 'thread' && scheduledDateInput.value && !isThreadScheduleDateValid(scheduledDateInput.value)) {
        window.$message.error('预约日期已失效，请重新选择')
        return
    }
    if (!event.isTrusted) {
        const dialogArgs = {
            title: '错误',
            closable: false,
            content: '请不要用脚本回复喔，可能会被系统判断为脚本并碎饼干。',
            positiveText: '确定',
        }
        window.$dialog.warning(dialogArgs)
        return
    }
    const promise = new Promise(function (resolve, reject) {
        emit('contentCommit', {
            contentInput: contentInput.value,
            nicknameInput: nicknameInput.value,
            postWithAdmin: postWithAdmin.value,
            titleInput: titleInput.value,
            scheduledDate: scheduledDateInput.value,
            ist: event.isTrusted,
            recordingId: recordingAttachment.value?.id,
        }, resolve)
    });
    promise.then(result => { if (result === 'success') resetContent() })
}

//提交成功后，复位输入内容
function resetContent() {
    clearRecording()
    titleInput.value = ""
    contentInput.value = ""
    scheduledDateInput.value = null
}

//确认输入框是否在输入中，并且向父组件返回
const isTyping = ref<boolean>(false)
let focusedContentInput: HTMLTextAreaElement | null = null
let inputVisibilityTimeout: number | null = null

function ensureContentInputVisible() {
    if (!focusedContentInput || document.activeElement !== focusedContentInput) return
    if (inputVisibilityTimeout !== null) window.clearTimeout(inputVisibilityTimeout)

    inputVisibilityTimeout = window.setTimeout(() => {
        inputVisibilityTimeout = null
        if (!focusedContentInput || document.activeElement !== focusedContentInput) return

        const viewport = window.visualViewport
        const viewportTop = viewport?.offsetTop ?? 0
        const viewportBottom = viewportTop + (viewport?.height ?? window.innerHeight)
        const inputRect = focusedContentInput.getBoundingClientRect()
        if (inputRect.top < viewportTop || inputRect.bottom > viewportBottom) {
            focusedContentInput.scrollIntoView({ behavior: 'auto', block: 'center' })
        }
    }, 100)
}

function removeInputViewportListeners() {
    window.removeEventListener('resize', ensureContentInputVisible)
    window.visualViewport?.removeEventListener('resize', ensureContentInputVisible)
}

function handleContentFocus(event: FocusEvent) {
    isTyping.value = true
    if (!isAndroidApp.value || !(event.target instanceof HTMLTextAreaElement)) return

    focusedContentInput = event.target
    window.addEventListener('resize', ensureContentInputVisible)
    window.visualViewport?.addEventListener('resize', ensureContentInputVisible)
}

function handleContentBlur(event?: FocusEvent) {
    if (event) rememberContentSelection(event)
    isTyping.value = false
    removeInputViewportListeners()
    focusedContentInput = null
    if (inputVisibilityTimeout !== null) window.clearTimeout(inputVisibilityTimeout)
    inputVisibilityTimeout = null
}

onBeforeUnmount(handleContentBlur)

defineExpose({ quoteHandle, isTyping, resetInput })

</script>

<style scoped>
.recording-input-icon { cursor: pointer; }
.recording-input-icon[aria-disabled="true"] { opacity: 0.4; cursor: default; }
.recording-attachment-link { color: v-bind('themeVars.primaryColor'); cursor: pointer; }
.recording-attachment-link:hover:not([aria-disabled="true"]), .recording-attachment-link:focus-visible { text-decoration: underline; }
.recording-attachment-link[aria-disabled="true"] { opacity: 0.4; cursor: default; }
</style>
