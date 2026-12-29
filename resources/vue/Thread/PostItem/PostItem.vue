<template>
    <!-- 回复card -->
    <PostFrame :id="'f_' + postData.floor" :floor="postData.floor"
        :random-head="postData.random_head" :random-head-group-index="randomHeadGroupIndex"
        :no-head-mode="noHeadMode" :created-by-admin="postData.created_by_admin" :edit-count="postData.edit_count">
        <template #header>
            <n-button text v-if="postFoldedMessage !== undefined" @click="postIsFolded = !postIsFolded">
                {{ postFoldedMessage }}
            </n-button>
        </template>
        <template #actions>
            <!-- 右边是删除按钮和下拉菜单（预览模式时无需加载） -->
            <template v-if="!previewMode">
                <div style="margin-left: auto;"></div>
                <!-- 删除按钮 -->
                <n-icon :size="24" v-if="postData.is_your_post && postData.is_deleted === 0" style="cursor: pointer;"
                    @click="deletePostHandle">
                    <Delete />
                </n-icon>
                <!-- 恢复按钮 -->
                <n-icon :size="24" v-if="postData.is_your_post && postData.is_deleted === 1" style="cursor: pointer;"
                    @click="recoverPostHandle">
                    <Recover />
                </n-icon>
                <!-- 举报按钮 -->
                <n-icon :size="24" v-if="!postData.is_your_post" class="post-accuse-icon" @click="accuseHandle">
                    <Flag />
                </n-icon>
                <!-- 打赏按钮 -->
                <n-icon :size="24" v-if="!postData.is_your_post" style="cursor: pointer;" @click="rewardHandle">
                    <Gift />
                </n-icon>
                <!-- 回复按钮 -->
                <n-icon :size="24" style="cursor: pointer;" @click="quoteClick">
                    <Quote />
                </n-icon>
                <!-- 下拉菜单，这里做了延后加载 -->
                <n-icon v-if="!renderDropdown && userStore.checkAdminForums(props.forumId)" :size="24"
                    style="cursor: pointer;" @click="renderDropdown = true">
                    <Dropdown />
                </n-icon>
                <n-dropdown v-if="renderDropdown && userStore.checkAdminForums(props.forumId)" trigger="click"
                    :options="funcOptions" @select="dropdownSelect" :show="renderDropdown"
                    :size="commonStore.isMobile ? 'medium' : 'large'" @clickoutside="renderDropdown = false">
                    <n-icon :size="24" style="cursor: pointer;">
                        <Dropdown />
                    </n-icon>
                </n-dropdown>
            </template>
            <template v-else>
                <div style="margin-left: auto;"></div>
                <!-- 打赏按钮 -->
                <n-icon :size="24" style="cursor: pointer;">
                    <Gift />
                </n-icon>
                <!-- 回复按钮 -->
                <n-icon :size="24" style="cursor: pointer;">
                    <Quote />
                </n-icon>
            </template>
        </template>

        <!-- 隐藏时候需要被折叠的内容 -->
        <template v-if="!postIsFolded">
            <!-- 正文内容 -->
            <div class="post-content" ref="postContentContainerDom" :style="postContentContainerStyle">
                <div v-if="isAdminDeletedPost" :style="{ marginBottom: deletedPostExpanded ? '8px' : undefined }">
                    <n-button text :aria-expanded="deletedPostExpanded"
                        @click="deletedPostExpanded = !deletedPostExpanded">
                        {{ deletedPostMessage }}
                    </n-button>
                </div>
                <PostContent v-if="!isAdminDeletedPost || deletedPostExpanded" :content="postContent"
                    :format="contentFormat" :options="displayOptions" :parsed="parsedContent"
                    :style="postContentStyle" @element-change="postContentDom = $event" @image-click="handleImageClick" />
            </div>

            <!-- 红包组件 -->
            <RecordingPost v-if="postData.is_deleted === 0 && postData.recording_data" :recording="postData.recording_data" />
            <HongbaoPost v-if="postData.hongbao_data !== null" :hongbao-data="postData.hongbao_data" :forum-id="forumId"
                :thread-id="postData.thread_id" :no-hongbao-pic-mode="noHongbaoPicMode"
                @refresh-posts-list="emit('refreshPostsList')" @refresh-hongbao="emit('refreshHongbao', postData.id)" />
            <!-- 大乱斗组件 -->
            <Battle v-if="postData.battle_id !== null" :battle-id="postData.battle_id" ref="BattleCom" />

        </template>
        <template v-if="!postIsFolded" #footer>
                <span :depth="3" class="post-footer-text" @click="quoteClick" style="cursor: pointer;">
                    {{ '№' + postData.floor }}
                </span>
                <span class="post-nick-name" @click="quoteClick" style="cursor: pointer;">
                    {{ postData.nickname }} {{ commonStore.isOctober ? "🇨🇳" : "" }}
                </span>
                <span class="post-created-at">{{ postData.created_at }}</span>
                <span v-if="antiJingfen" class="post-anti-jingfen">
                    →{{ postData.created_binggan_hash?.slice(0, 5) }}
                </span>
                <span v-if="superAdminMode">
                    {{ postData.created_binggan }}
                </span>
                <f-button v-if="isHeightLimited" size="tiny" @click="unfoldContent">展开限高</f-button>
        </template>
    </PostFrame>
</template>

<script setup lang="ts">
import type { AccuseCreatePayload } from '@/api/methods/accuse'
import type { deletePostParams, postData, recoverPostParams } from '@/api/methods/posts'
import { deletePostDeleter, recoverPostPutter } from '@/api/methods/posts'
import { myEmojisAddPoster, type myEmojisAddParams } from '@/api/methods/user'
import PostFrame from '@/vue/Components/Post/PostFrame.vue'
import PostContent from '@/vue/Components/Post/PostContent.vue'
import { formatPostContent, linkPostUrls } from '@/vue/Components/Post/formatPostContent'
import { escapeBBCode, renderBBCode } from '@/vue/Components/Post/bbcode'
import { firstPost } from '@/vue/Components/Post/firstPost'
import { renderIcon } from '@/js/func/renderIcon'
import showDialog from '@/js/func/showDialog'
import { useCommonStore } from '@/stores/common'
import { useUserStore } from '@/stores/user'
import { FButton } from '@/vue/Custom'
import type { rewardModalPayload } from '@/vue/Thread/PostItem/RewardModal.vue'
import { Delete } from '@vicons/carbon'
import { Question as Hint } from '@vicons/fa'
import { LockClosed12Regular as Lock } from '@vicons/fluent'
import { CardGiftcardFilled as Gift, FlagOutlined as Flag } from '@vicons/material'
import { Ban, EllipsisHorizontal as Dropdown, ChatbubbleEllipsesOutline as Quote, ReloadOutline as Recover } from '@vicons/ionicons5'
import type { MessageRenderMessage } from 'naive-ui'
import { NAlert, NButton, NDropdown, NIcon, type DropdownOption } from 'naive-ui'
import { computed, h, nextTick, ref, watch } from 'vue'
import RecordingPost from './RecordingPost.vue'
import Battle from './Battle.vue'
import HongbaoPost from './HongbaoPost.vue'

//延后加载Dropdown，提高显示速度（200个PostItem大约能改善120ms）
const renderDropdown = ref<boolean>(false)

//基础数据
const userStore = useUserStore()
const commonStore = useCommonStore()
const postContentDom = ref<HTMLSpanElement | null>(null)//回复内容组件的ref
const postContentContainerDom = ref<HTMLSpanElement | null>(null)//回复内容的外层包裹容器的ref
const BattleCom = ref<InstanceType<typeof Battle> | null>(null)

//组件props
interface Props {
    forumId: number,
    postData: postData,
    yourPostsList?: number[],
    randomHeadGroupIndex?: number,
    antiJingfen?: boolean,
    noDecoration?: boolean,
    noImageMode?: boolean,
    noEmojiMode?: boolean,
    noCustomEmojiMode?: boolean,
    noHeadMode?: boolean,
    noVideoMode?: boolean,
    noMentionMode?: boolean,
    useUrlMode?: boolean,
    previewMode?: boolean,
    superAdminMode?: boolean,
    adminMode?: boolean,
    noHongbaoPicMode?: boolean,
}
const props = withDefaults(defineProps<Props>(), {
    yourPostsList: () => [],
    randomHeadGroupIndex: 1,
    antiJingfen: false,
    noImageMode: false,
    noEmojiMode: false,
    noCustomEmojiMode: false,
    noHeadMode: false,
    noVideoMode: false,
    noMentionMode: false,
    useUrlMode: false,
    previewMode: false,
    superAdminMode: false,
    adminMode: false,
})

//回复内容的style，用来折叠高度、自定义式样等
const postContentContainerStyle = computed(() => {
    // 这是给侧边栏的padding,避免阻挡文字内容。
    let paddingLeft = 0
    let paddingRight = 0
    if (commonStore.isMobile) { //电脑版不需要padding
        if (commonStore.userCustom.sidebarLeft) {
            //传统模式要比卡片模式要多padding一些
            paddingLeft = commonStore.userCustom.postLegacyMode ? 20 : 20 - commonStore.userCustom.postCardPadding
        } else {
            paddingRight = commonStore.userCustom.postLegacyMode ? 20 : 20 - commonStore.userCustom.postCardPadding
        }
    }
    return {
        maxHeight: postContentContainerMaxHeight.value === undefined ? undefined : postContentContainerMaxHeight.value + 'px',
        marginTop: commonStore.userCustom.postInnerMargin + 'px',
        lineHeight: commonStore.userCustom.lineHeightPost + 'px',
        paddingLeft: paddingLeft + 'px',
        paddingRight: paddingRight + 'px',
    }
})
const postContentStyle = computed(() => ({
    top: postContentTopOffset.value === undefined ? undefined : postContentTopOffset.value + 'px',
    fontSize: commonStore.userCustom.fontSizePost + 'px'
}))

//注册事件
const emit = defineEmits<{
    showRewardModal: [payload: rewardModalPayload],
    showAccuseModal: [payload: AccuseCreatePayload],
    quoteClick: [content: string],
    refreshPostsList: [],
    refreshHongbao: [postId: number],
    adminHandle: [{ action: 'hint' | 'ban' | 'lock' | 'deleteAll' | 'delete' | 'recovery', postId: number }],
}>()

//管理员选项的下拉菜单
const funcOptions = computed(() => {
    const options: DropdownOption[] = [
        { label: '提示', key: 'hint', icon: renderIcon(Hint, { size: '1.5rem' }) },
        { label: '碎饼', key: 'ban', icon: renderIcon(Ban, { size: '1.5rem' }) },
        { label: '封禁', key: 'lock', icon: renderIcon(Lock, { size: '1.5rem' }) },
        { label: '删全', key: 'deleteAll', icon: renderIcon(Delete, { size: '1.5rem' }) },
    ]
    if (props.postData.is_deleted === 0) {
        options.push({ label: '删帖', key: 'delete', icon: renderIcon(Delete, { size: '1.5rem' }) })
    } else {
        options.push({ label: '恢复', key: 'recovery', icon: renderIcon(Recover, { size: '1.5rem' }) })
    }
    return options
})

//打赏功能
function rewardHandle() {
    emit('showRewardModal', {
        floor: props.postData.floor,
        forumId: props.forumId,
        threadId: props.postData.thread_id,
        postId: props.postData.id,
        postFloorMessage: postFooterText.value,
    })
}

function accuseHandle() {
    emit('showAccuseModal', {
        thread_id: props.postData.thread_id,
        post_id: props.postData.id,
        floor: props.postData.floor,
    })
}

//用户删除回复的功能
function deletePostHandle() {
    function handle() {
        const params: deletePostParams = {
            binggan: userStore.binggan!,
            thread_id: props.postData.thread_id,
            post_id: props.postData.id,
        }
        deletePostDeleter(params).then(() => emit('refreshPostsList'))
    }
    showDialog({
        title: "要删除这个回复吗？",
        content: "会消费300olo喔",
        onPositiveClick: () => {
            if (props.postData.hongbao_id !== null) {
                showDialog({
                    title: "注意",
                    content: "这个回帖有红包。删除后红包将消失，并且olo不退回。是否确认？",
                    onPositiveClick: () => {
                        handle()
                    }
                })
            } else {
                handle()
            }
        }
    })
}

//用户恢复已删除的功能
function recoverPostHandle() {
    function handle() {
        const params: recoverPostParams = {
            binggan: userStore.binggan!,
            thread_id: props.postData.thread_id,
            post_id: props.postData.id,
        }
        recoverPostPutter(params).then(() => emit('refreshPostsList'))
    }
    showDialog({
        title: "要恢复这个已删除的回复吗？",
        content: "会消费300olo喔",
        onPositiveClick: () => {
            handle()
        }
    })
}

//下拉菜单的统一入口
type dropdownNames = 'hint' | 'ban' | 'lock' | 'deleteAll' | 'delete' | 'recovery'
function dropdownSelect(name: dropdownNames) {
    emit('adminHandle', { action: name, postId: props.postData.id })
}

//回复数据处理（各种屏蔽等）
const postIsFolded = ref<boolean>(false)//是否被折叠的状态
const postFoldedMessage = ref<string>()//折叠回复后的提示词
const isAdminDeletedPost = computed(() => props.postData.is_deleted === 2
    && (props.postData.is_your_post || userStore.admin.isNormalAdmin))
const deletedPostExpanded = ref(false)
const deletedPostMessage = computed(() => {
    const action = deletedPostExpanded.value ? '收起' : '展开'
    const viewer = props.postData.is_your_post ? '发帖者' : '管理员'
    return `此贴已被管理员删除（${viewer}可点击${action}）`
})
//对于发帖者或管理员的已被管理员删除的帖子，使用 v-if 标签折叠，包裹原始内容
watch([() => props.postData.id, () => props.postData.is_deleted, isAdminDeletedPost], () => {
    deletedPostExpanded.value = false
})
const contentFormat = computed(() => {
    if (props.postData.content_version === 3 && props.postData.floor === 0) return 'mixed'
    if (props.postData.content_version === 2) return 'bbcode'
    if (props.postData.content_version !== 0) return 'text'
    if (props.noDecoration || props.previewMode) return 'first'
    if (props.postData.floor === 0 && (props.adminMode || props.superAdminMode)) return 'first'
    return 'legacy'
})
const displayOptions = computed(() => ({
    noImageMode: props.noImageMode,
    noEmojiMode: props.noEmojiMode,
    noCustomEmojiMode: props.noCustomEmojiMode,
    useUrlMode: props.useUrlMode,
    disableStyles: props.noDecoration || props.superAdminMode || props.adminMode,
    mentions: props.noMentionMode ? [] : props.yourPostsList,
    preview: props.previewMode,
}))
const postContent = computed(() => {//数据处理
    const legacy = contentFormat.value === 'legacy'
    let postContent = legacy ? formatPostContent(props.postData.content, {
        ...displayOptions.value, useUrlMode: false,
    }) : props.postData.content

    //第三种屏蔽类型：不变更postData，仅进行折叠
    if (userStore.userData?.binggan.use_pingbici) {
        const regMode = commonStore.userCustom.pingbiciIngnoreCase ? "gi" : "g"
        if (!commonStore.userCustom.hidePingbiciFloor) {//如果选择了“完全隐藏楼层”，则ThreadPage已经过滤过数据，这里就不用处理了
            //处理内容屏蔽词
            const pingbiciContent = userStore.userData.pingbici.content_pingbici
            pingbiciContent?.forEach(pingbici => {
                const reg = new RegExp(pingbici, regMode)
                if (reg.test(postContent)) {
                    postIsFolded.value = true
                    postFoldedMessage.value = '屏蔽词折叠（点击展开）'
                }
            })

        }
        if (props.antiJingfen && !commonStore.userCustom.hidePingbiciFloor) {//如果选择了“完全隐藏楼层”，则ThreadPage已经过滤过数据，这里就不用处理了
            //处理fjf屏蔽词
            const pingbiciFjf = userStore.userData.pingbici.fjf_pingbici
            pingbiciFjf?.forEach(pingbici => {
                const reg = new RegExp(pingbici, 'g') //这里不能用regMode（一定要区分大小写）
                if (reg.test(props.postData.created_binggan_hash!.slice(0, 5)!)) {
                    postIsFolded.value = true
                    postFoldedMessage.value = '小尾巴黑名单（点击展开）'
                }
            })
        }

        if (!commonStore.userCustom.hidePingbiciFloor) {//如果选择了“完全隐藏楼层”，则ThreadPage已经过滤过数据，这里就不用处理了
            //处理固马屏蔽词（复用了FJF屏蔽词）
            const pingbiciFjf = userStore.userData.pingbici.fjf_pingbici
            pingbiciFjf?.forEach(pingbici => {
                const reg = new RegExp(pingbici, regMode)
                if (reg.test(props.postData.nickname)) {
                    postIsFolded.value = true
                    postFoldedMessage.value = '固马黑名单（点击展开）'
                }
            })
        }
    }

    //处理折叠音视频模式
    if (props.noVideoMode && (legacy || contentFormat.value === 'first')) {
        const reg = new RegExp(/<video|<audio|<embed|<iframe/, "g");
        if (reg.test(postContent)) {
            postIsFolded.value = true
            postFoldedMessage.value = '音视频折叠（点击展开）'
        }

    }

    if (!legacy) return postContent
    //根据yourPostsList标注自己被引用的回复
    if (props.yourPostsList.length > 0 && !props.noMentionMode) {
        postContent = postContent.replace(/@№[0-9]+/g, (match) => {
            const floorNum = Number(match.slice(2))
            if (props.yourPostsList.includes(floorNum)) {
                return `<span class="highlight">${match}</span>`
            } else {
                return match
            }
        })
    }

    if (props.useUrlMode) postContent = linkPostUrls(postContent)

    return postContent
})

const parsedContent = computed(() => {
    if (contentFormat.value === 'bbcode') return renderBBCode(postContent.value, displayOptions.value)
    if (contentFormat.value === 'mixed') {
        const mixed = firstPost(postContent.value, displayOptions.value, true)
        if (mixed?.nodes) return mixed
    }
})
const mediaFoldMessage = '音视频折叠（点击展开）'
watch(() => props.noVideoMode && !isAdminDeletedPost.value && parsedContent.value?.hasMedia, hasMedia => {
    if (contentFormat.value !== 'bbcode' && contentFormat.value !== 'mixed') return
    if (hasMedia && !postFoldedMessage.value) {
        postIsFolded.value = true
        postFoldedMessage.value = mediaFoldMessage
    } else if (hasMedia === false && postFoldedMessage.value === mediaFoldMessage) {
        postIsFolded.value = false
        postFoldedMessage.value = undefined
    }
}, { immediate: true })

//点击引用的处理
const postFooterText = computed<string>(() => {
    if (props.antiJingfen) {
        return `№${props.postData.floor} ${props.postData.nickname} ${props.postData.created_at} →${props.postData.created_binggan_hash?.slice(0, 5)}`
    } else {
        return `№${props.postData.floor} ${props.postData.nickname} ${props.postData.created_at}`
    }
})
// 临时标记涂黑边界，让 innerText 继续处理换行和折叠内容。截取引用后再恢复标签。
function markedQuoteText(root: HTMLElement, open: string, close: string) {
    const boundaries: Text[] = []
    try {
        for (const mask of root.querySelectorAll('.blackout')) {
            const start = document.createTextNode(open)
            const end = document.createTextNode(close)
            boundaries.push(start, end)
            mask.prepend(start)
            mask.append(end)
        }
        return root.innerText
    } finally {
        boundaries.forEach(node => node.remove())
    }
}

function quoteClick() {
    const maxQuote = commonStore.userCustom.quoteMax; //最大可引用的层数
    if (isAdminDeletedPost.value) {
        deletedPostExpanded.value = false
    }

    // 折叠details标签的内容避免被引用;
    let elements_details = postContentDom.value?.getElementsByTagName("details") ?? [];
    for (let dom of elements_details) {
        dom.open = false;
    }

    const root = postContentDom.value
    const marker = crypto.getRandomValues(new Uint32Array(4)).join('-')
    const open = marker + '+'
    const close = marker + '-'
    let text = root?.innerText ?? ''
    if (isAdminDeletedPost.value) text = deletedPostMessage.value
    else if (root && (contentFormat.value === 'bbcode' || contentFormat.value === 'mixed')) {
        text = markedQuoteText(root, open, close)
    }
    let postLines = text.split("\n");
    let indexArray: number[] = [];

    //搜索引用的层数
    postLines.forEach((postLine, index) => {
        if (postLine.indexOf("@№") > -1) {
            indexArray.push(index);
        }
    });

    //如果层数过多，只截取部分回复引用
    if (indexArray.length >= maxQuote) {
        postLines = postLines.slice(
            indexArray[indexArray.length - maxQuote] + 1,
            postLines.length
        );
    }
    const quoted = escapeBBCode(postLines.join('\n'))
    // 截断位置可能在涂黑区域内，补齐被截掉的起始标签。
    const missing = quoted.split(close).length - quoted.split(open).length
    const body = '[blackout]'.repeat(Math.max(0, missing)) +
        quoted.replaceAll(open, '[blackout]').replaceAll(close, '[/blackout]')
    const quoteContent = '[quote]' + body + '\n@' + escapeBBCode(postFooterText.value) + '[/quote]\n'

    emit("quoteClick", quoteContent);
}

//点击图片添加到表情包功能
const emojiSelected = ref<HTMLImageElement>()
function handleImageClick(element: HTMLImageElement) {
    emojiSelected.value = element
    window.$message.success('要添加至自定义表情包吗？', { render: renderMessage, closable: true })
}
const renderMessage: MessageRenderMessage = (props) => {
    const { type } = props
    return h(
        NAlert,
        {
            closable: false,
            type: type === 'loading' ? 'default' : type,
            showIcon: false,
            style: {
                boxShadow: 'var(--n-box-shadow)',
                maxWidth: 'calc(100vw - 64px)',
                width: '250px'
            }
        },
        () => [
            h('span', { innerText: props.content }),
            h(
                FButton,
                {
                    size: 'tiny',
                    type: 'success',
                    onClick: emojiAddHandle
                },
                {
                    default: () => '确定'
                }

            )
        ]
    )
}
function emojiAddHandle() {
    const myEmojis = userStore.userData.my_emoji
    const newEmojiSrc = emojiSelected.value?.getAttribute('src')
    if (myEmojis !== null && myEmojis.includes(newEmojiSrc!)) {
        window.$message.error('已经添加过该表情包了')
    } else {
        const params: myEmojisAddParams = {
            binggan: userStore.binggan!,
            my_emoji: newEmojiSrc!,
        }
        myEmojisAddPoster(params).then(() => userStore.refreshUserData())
    }

}

//确认post总行数，如果超过特定行数，则折叠（包括图片等高度）
const isHeightLimited = ref<boolean>(false)
const postContentContainerMaxHeight = ref<number>()
const postContentTopOffset = ref<number>()
function setMaxHeight() {
    const styles = window.getComputedStyle(postContentContainerDom.value!);
    const lineHeight = parseInt(styles.lineHeight);
    const height = parseInt(styles.height);
    const maxHeight = lineHeight * 16; //默认16行，后面增加自定义功能

    if (height > maxHeight) {
        isHeightLimited.value = true;
        postContentTopOffset.value = maxHeight - height;
        postContentContainerMaxHeight.value = maxHeight;
    }
}
function unfoldContent() {
    isHeightLimited.value = false;
    postContentTopOffset.value = undefined;
    postContentContainerMaxHeight.value = undefined;
}
watch(postContentDom, async (element) => {
    unfoldContent()
    if (!element) return
    if (props.noVideoMode && !postFoldedMessage.value && (contentFormat.value === 'legacy' || contentFormat.value === 'first')
        && element.querySelector('audio')) {
        postIsFolded.value = true
        postFoldedMessage.value = mediaFoldMessage
        return
    }
    await nextTick()
    if (postContentDom.value === element && props.postData.floor !== 0 && !isAdminDeletedPost.value) {//首楼和管理员删除帖不折叠高度
        setMaxHeight()
    }
}, { flush: 'post' })

//刷新大乱斗数据
function refreshBattleData() {
    BattleCom.value?.refreshBattleDataHandle()
}
defineExpose({ refreshBattleData })

</script>

<style scoped>
.post-accuse-icon {
    cursor: pointer;
    opacity: 0.55;
}

.post-accuse-icon:hover {
    opacity: 0.9;
}
</style>
