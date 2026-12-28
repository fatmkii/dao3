<template>
    <n-flex vertical class="thread-page">
        <template v-if="showThis">
            <!-- 顶部功能按钮就及分页导航 -->
            <n-flex :align="'center'" style="margin-top: 8px;">
                <n-icon :size="commonStore.isMobile ? 28 : 34">
                    <SearchIcon style="cursor: pointer;" @click="showSearchInput = !showSearchInput" />
                </n-icon>
                <Pagination v-model:page="pageSelected" @update:page="pageUpdate"
                    :last-page="postsListLoading ? 1 : postsListData.posts_data.lastPage" style="margin-left: auto;" />
            </n-flex>
            <!-- 搜索输入（弹出） -->
            <n-flex v-if="showSearchInput" :wrap="false">
                <f-input v-model:value="searchContentInput" :maxlength="100" style="max-width: 400px;"
                    placeholder="搜索回复内容" auto-size @keyup.enter="handleSearch" />
                <f-button class="post-theme-button" type="primary" @click="handleSearch">搜索</f-button>
                <f-button type="default" @click="handleSearchClear">清空</f-button>
            </n-flex>
            <!-- 大喇叭（top） -->
            <LoudspeakerComponent v-if="commonStore.userCustom.loudspeakerPosition === 'top'" />
            <!-- 浏览进度弹出提示 -->
            <BrowseLogger :page="page" :thread-id="threadId" :posts-list-loading="postsListLoading"
                :metadata="browseMetadata" :is-search="Boolean(search)" />
        </template>
        <template v-if="!postsListLoading && showThis">
            <!-- 标题 -->
            <n-card class="thread-title-container" size="small" key="title-card">
                <span class="thread-title" :style="{ fontSize: commonStore.userCustom.fontSizeThreadList + 'px' }">
                    {{ threadData?.title }} [{{ threadData?.posts_num }}]
                </span>
                <n-dropdown v-if="userStore.checkAdminForums(forumData?.id)" trigger="click" :options="adminOptions"
                    @select="dropdownSelect" :size="commonStore.isMobile ? 'medium' : 'large'">
                    <n-icon :size="commonStore.isMobile ? 20 : 24"
                        style="cursor: pointer;float: right; margin-left: 0.5rem;">
                        <Dropdown />
                    </n-icon>
                </n-dropdown>
                <ThreadEditActions :thread-id="threadId" :can-edit="threadData?.can_edit_first_post"
                    :can-view-history="threadData?.can_view_first_post_history" />
                <f-button size="small" type="primary" v-if="threadData?.is_your_thread"
                    style="float: right; margin-left: 0.5rem;" @click="ChangeColorModalCom?.show()">
                    变色
                </f-button>
            </n-card>
            <!-- 循环渲染各个回复 -->
            <n-flex vertical :size="2">
                <!-- 这是第0楼 -->
                <PostItem :post-data="postsData[0]" :your-posts-list="yourPostsList"
                    :anti-jingfen="threadData?.anti_jingfen" :forum-id="forumData.id"
                    :no-custom-emoji-mode="noCustomEmojiMode" :no-emoji-mode="noEmojiMode" :no-head-mode="noHeadMode"
                    :no-decoration="noDecoration" :no-image-mode="noImageMode" :no-video-mode="noVideoMode" :use-url-mode="useUrlMode"
                    :random-head-group-index="threadData.random_heads_group" :super-admin-mode="superAdminMode"
                    :admin-mode="adminMode" :no-mention-mode="noMentionMode" @show-reward-modal="RewardModalCom?.show"
                    @show-accuse-modal="AccuseCreateModalCom?.show" :no-hongbao-pic-mode="noHongbaoPicMode"
                    @quote-click="postInputCom?.quoteHandle" @refresh-posts-list="handleFetchPostsList(false)"
                    @refresh-hongbao="refreshHongbaoPost" @admin-handle="AdminActionModalCom?.show" />
                <!-- 投票、菠菜、红包、众筹等组件（插在中间） -->
                <VoteComponent ref="VoteComponentCom" v-if="threadData.vote_question_id !== null"
                    :vote-id="threadData.vote_question_id" />
                <GambleComponent ref="GambleComponentCom" v-if="threadData.gamble_question_id !== null"
                    :gamble-id="threadData.gamble_question_id" :forum-id="forumData?.id" />
                <CrowdComponent ref="CrowdComponentCom" v-if="threadData.crowd_id !== null"
                    :crowd-id="threadData.crowd_id" :forum-id="forumData?.id" />
                <HongbaoComponent ref="HongbaoComponentCom" v-if="threadData.hongbao_id !== null"
                    :hongbao-id="threadData.hongbao_id" :thread-id="threadId" :forum-id="forumData?.id"
                    :no-hongbao-pic-mode="noHongbaoPicMode" @refresh-posts-list="handleFetchPostsList(false)" />
                <!-- TODO 这里每次活动要改threadID -->
                <PoolComponent ref="PoolComponentCom" v-if="threadId === 202486" :thread-id="threadId"
                    :forum-id="forumData?.id" @refresh-posts-list="handleFetchPostsList(false)" />
                <!-- 这是第1楼及之后 -->
                <PostItem v-for="postData in postsData.slice(1)" :key="postData.id" :post-data="postData"
                    :your-posts-list="yourPostsList" :anti-jingfen="threadData?.anti_jingfen" :forum-id="forumData.id"
                    :no-custom-emoji-mode="noCustomEmojiMode" :no-emoji-mode="noEmojiMode" :no-head-mode="noHeadMode"
                    :no-decoration="noDecoration" :no-image-mode="noImageMode" :no-video-mode="noVideoMode" :use-url-mode="useUrlMode"
                    :random-head-group-index="threadData.random_heads_group" :super-admin-mode="superAdminMode"
                    :admin-mode="adminMode" :no-mention-mode="noMentionMode" @show-reward-modal="RewardModalCom?.show"
                    @show-accuse-modal="AccuseCreateModalCom?.show" :no-hongbao-pic-mode="noHongbaoPicMode"
                    @quote-click="postInputCom?.quoteHandle" @refresh-posts-list="handleFetchPostsList(false)"
                    @refresh-hongbao="refreshHongbaoPost" @admin-handle="AdminActionModalCom?.show" ref="PostItemComs" />
            </n-flex>

            <!-- 自动涮锅和分页导航 -->
            <n-flex :align="'center'" style="margin-top: 8px;">
                <f-button class="post-theme-button" type="primary" :loading="postsListFetching" :disabled="postsListFetching"
                    @click="handleFetchPostsList(true)">刷新</f-button>
                <n-switch :value="postListeningReady" :loading="postListeningStarting"
                    :disabled="!isLastPage || postListenShowNextPage" @update:value="handlePostListeningToggle">
                    <template #checked>
                        涮锅中
                    </template>

                    <template #unchecked>
                        自动涮锅
                    </template>
                </n-switch>
                <router-link :to="{ name: 'thread', params: { threadId: threadId, page: page + 1 } }"
                    v-if="postListenShowNextPage">回帖已经翻页、点击前往
                </router-link>
                <n-text v-if="!isLastPage">在最新一页才能自动涮锅</n-text>
            </n-flex>

            <!-- 分页导航 -->
            <n-flex :align="'center'" style="margin-top: 8px;"
                :style="{ paddingRight: commonStore.isMobile ? '24px' : '0px' }">
                <n-popover placement="bottom-start" trigger="hover">
                    <template #trigger>
                        <n-icon :size="34">
                            <Back @click="router.push({ name: 'forum', params: { forumId: forumData?.id } })"
                                style="cursor: pointer;" />
                        </n-icon>
                    </template>
                    <n-text>返回小岛</n-text>
                </n-popover>

                <Pagination v-model:page="pageSelected" @update:page="pageUpdate"
                    :last-page="postsListLoading ? 1 : postsListData.posts_data.lastPage" style="margin-left: auto;" />
            </n-flex>
            <!-- 大喇叭（center） -->
            <LoudspeakerComponent v-if="commonStore.userCustom.loudspeakerPosition === 'center'" />
        </template>
        <n-flex vertical :size="2" v-else>
            <div :bordered="true" class="post-item-skeleton" v-for="n in 200" />
        </n-flex>

        <!-- 输入框（只有输入框用v-show避免重复加载） -->
        <PostInput v-show="!postsListLoading && showThis" ref="postInputCom" mode="post" :forum-id="forumData?.id"
            :thread-id="threadId" :scheduled-at="threadData?.scheduled_at" :disabled="threadData?.is_delay == true" :handling="newPostHandling"
            :random-heads-group="threadData?.random_heads_group" @content-commit="newPostHandle"
            @refresh-posts-list="handleFetchPostsList" />

        <template v-if="!postsListLoading && showThis">
            <!-- 底部提示 -->
            <n-flex justify="end">
                <n-text v-if="forumData.is_nissin === 2 && threadData.sub_id === 0">
                    本贴将于
                    <n-text type="error">
                        {{ nissinTTL }}
                    </n-text>
                    日清，请及时更换帖子喔
                </n-text>
                <n-text v-if="forumData.is_nissin === 1 && threadData.sub_id === 0">
                    本小岛
                    <n-text type="error">
                        每日早上8:00
                    </n-text>
                    日清，请及时更换帖子喔
                </n-text>
            </n-flex>

            <!-- 返回小岛按钮 -->
            <n-flex>
                <f-button type="primary"
                    @click="router.push({ name: 'forum', params: { forumId: forumData?.id } })">返回小岛</f-button>
            </n-flex>

            <!-- 大喇叭（bottom） -->
            <LoudspeakerComponent v-if="commonStore.userCustom.loudspeakerPosition === 'bottom'" />

            <!-- 页面底部留空白 -->
            <div style="height: 50px;"></div>

            <!-- 发送到TopBar的版面标题 -->
            <template v-if="isActive">
                <Teleport to="#topbar-nav">
                    <router-link :to="{ name: 'forum', params: { forumId: forumData?.id } }" class="flex-item-center">
                        <n-ellipsis :tooltip="false">
                            {{ forumData?.name }}
                        </n-ellipsis>
                        <n-tag round class="forum-tag" :size="commonStore.isMobile ? 'small' : 'medium'">
                            {{ forumData?.id }}
                        </n-tag>
                    </router-link>
                </Teleport>
                <Teleport to="#topbar-func">
                    <!-- 屏蔽按钮 -->
                    <n-dropdown :trigger="commonStore.isMobile ? 'click' : 'hover'" :options="funcOptions"
                        placement="bottom-start">
                        <f-button>屏蔽</f-button>
                    </n-dropdown>
                </Teleport>
            </template>

            <!-- 各种弹出modal -->
            <ChangeColorModal ref="ChangeColorModalCom" :thread-id="threadId" />
            <CaptchaModal ref="CaptchaModalCom" @water-unlock-on-success="newPostHandleAgain" type="new_post" />
            <JumpModal ref="JumpModalCom" :thread-id="threadId" :posts-num="threadData.posts_num" :page="page" />
            <RewardModal ref="RewardModalCom" @refresh-posts-list="handleFetchPostsList" />
        </template>
        <AccuseCreateModal ref="AccuseCreateModalCom" @submit="handleCreateAccuse" />
        <!-- 侧边栏 -->
        <Sidebar :mode="'thread'" @refresh="handleFetchPostsList(true)" @show-jump-modal="JumpModalCom!.show()" />
    </n-flex>

    <!-- 加载时候的转圈圈 -->
    <n-spin v-show="postsListLoading" size="large" class="spin" />
    <!-- 禁止访问的时候的弹出图片 -->
    <ForbiddenModal ref="ForbiddenModalCom" />
    <!-- 管理员操作的弹出modal -->
    <AdminActionModal ref="AdminActionModalCom" v-if="userStore.checkAdminForums(forumData?.id)"
        @refresh-posts-list="handleFetchPostsList" :thread-id="threadId" :forum-id="forumData?.id" />
    <!-- 水印遮罩 -->
    <div :style="watermarkStyle"></div>
</template>

<script setup lang="ts">
import { accuseCreatePoster, type AccuseCreateParams } from '@/api/methods/accuse'
import { newPostPoster, postGetter, postsBatchGetter, type newPostParams, type postData } from '@/api/methods/posts'
import { postsListGetter, type getPostsListParams, type postsListData } from '@/api/methods/threads'
import { useEcho } from '@/js/echo.js'
import { useBrowseLogger, type BrowseMetadata } from '@/js/func/browseLogger'
import getNewPostKey from '@/js/func/getNewPostKey'
import { renderIcon } from '@/js/func/renderIcon'
import { useCommonStore } from '@/stores/common'
import { useUserStore } from '@/stores/user'
import ForbiddenModal from '@/vue/Components/ForbiddenModal.vue'
import Pagination from '@/vue/Components/Pagination.vue'
import AccuseCreateModal from '@/vue/Accuse/AccuseCreateModal.vue'
import type { contentCommit } from '@/vue/Components/PostInput/PostInput.vue'
import PostInput from '@/vue/Components/PostInput/PostInput.vue'
import Sidebar from '@/vue/Components/Sidebar.vue'
import LoudspeakerComponent from '@/vue/Loudspeaker/LoudspeakerComponent.vue'
import JumpModal from '@/vue/Thread/JumpModal.vue'
import AdminActionModal from '@/vue/Thread/PostItem/AdminActionModal.vue'
import PostItem from '@/vue/Thread/PostItem/PostItem.vue'
import RewardModal from '@/vue/Thread/PostItem/RewardModal.vue'
import { FButton, FCheckbox, FInput } from '@custom'
import { Delete } from '@vicons/carbon'
import { ArrowDown as Down, ArrowUp as Up } from '@vicons/fa'
import { ArrowCircleLeft48Regular as Back } from '@vicons/fluent'
import { EllipsisHorizontal as Dropdown, SearchOutline as SearchIcon } from '@vicons/ionicons5'
import { useStorage } from '@vueuse/core'
import { getScopedLocalStorage } from '@/js/androidAuth'
import { useRequest } from 'alova'
import dayjs from 'dayjs'
import { NCard, NDropdown, NEllipsis, NFlex, NIcon, NPopover, NSpin, NSwitch, NTag, NText, NTooltip, type DropdownOption } from 'naive-ui'
import { computed, h, nextTick, onActivated, onDeactivated, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import BrowseLogger from './BrowseLogger.vue'
import CaptchaModal from './CaptchaModal.vue'
import ChangeColorModal from './ChangeColorModal.vue'
import ThreadEditActions from '@/vue/EditThread/ThreadEditActions.vue'
import CrowdComponent from './CrowdComponent.vue'
import GambleComponent from './GambleComponent.vue'
import HongbaoComponent from './HongbaoComponent.vue'
import VoteComponent from './VoteComponent.vue'
import PoolComponent from './PoolComponent.vue'

//基础数据
const userStore = useUserStore()
const commonStore = useCommonStore()
const route = useRoute()
const router = useRouter()
const scopedStorage = getScopedLocalStorage()
const noFoolday2026 = useStorage<boolean>('no_foolday_2026', false, scopedStorage) //愚人节彩蛋开关
const postInputCom = ref<InstanceType<typeof PostInput> | null>(null)//输入框组件的ref
const PostItemComs = ref<InstanceType<typeof PostItem>[]>([]) //回复内容的组件，但注意这里ref不包括第0楼
const VoteComponentCom = ref<InstanceType<typeof VoteComponent> | null>(null)//输入框组件的ref
const GambleComponentCom = ref<InstanceType<typeof GambleComponent> | null>(null)//输入框组件的ref
const CrowdComponentCom = ref<InstanceType<typeof CrowdComponent> | null>(null)//输入框组件的ref
const HongbaoComponentCom = ref<InstanceType<typeof HongbaoComponent> | null>(null)//输入框组件的ref
const PoolComponentCom = ref<InstanceType<typeof PoolComponent> | null>(null)//输入框组件的ref

//用teleport组件替代掉topbar的“小火锅”
onActivated(() => {
    commonStore.showTopbarNav = false//使Topbar的“小火锅”隐藏
})
onDeactivated(() => {
    commonStore.showTopbarNav = true//使Topbar的“小火锅”显示
})

//组件props
interface Props {
    threadId: number //来自路由
    page: getPostsListParams['page'] //来自路由
    search?: string//来自路由
}
const props = withDefaults(defineProps<Props>(), {

})

//各种Modal
const ChangeColorModalCom = ref<InstanceType<typeof ChangeColorModal> | null>(null)
const CaptchaModalCom = ref<InstanceType<typeof CaptchaModal> | null>(null)
const JumpModalCom = ref<InstanceType<typeof JumpModal> | null>(null)
const ForbiddenModalCom = ref<InstanceType<typeof ForbiddenModal> | null>(null)//禁止访问的时候的弹出图片
const RewardModalCom = ref<InstanceType<typeof RewardModal> | null>(null)
const AccuseCreateModalCom = ref<InstanceType<typeof AccuseCreateModal> | null>(null)
const AdminActionModalCom = ref<InstanceType<typeof AdminActionModal> | null>(null)

//整体显示的开关。当遇到禁止进入等提示的时候关闭
const showThis = ref<boolean>(true)

//因为这个组件用了KeepAlive，这个flag用来判断自身是否处于激活状态
const isActive = ref<boolean>(false)
onActivated(() => { isActive.value = true })
onDeactivated(() => { isActive.value = false })

//显示TTL用的
const nissinTTL = computed(() => {
    const nissinDate = dayjs.tz(threadData.value.nissin_date)
    const now = dayjs()
    const hoursDiff = nissinDate.diff(now, 'hour')
    const minutesDiff = nissinDate.diff(now, 'minute') - 60 * hoursDiff
    return `${hoursDiff}小时${minutesDiff}分钟后`
})

//屏蔽选项下拉框
const superAdminMode = ref<boolean>(false) //超级管理员模式
const adminMode = ref<boolean>(false) //管理员模式（暂时只有屏蔽代码功能）
const noDecoration = useStorage('no_decoration', false, scopedStorage)
const noVideoMode = useStorage<boolean>('no_video_mode', false, scopedStorage) //音频视频
const noImageMode = useStorage<boolean>('no_image_mode', false, scopedStorage)//图片
const noEmojiMode = useStorage<boolean>('no_emoji_mode', false, scopedStorage)//一般表情包
const noCustomEmojiMode = useStorage<boolean>('no_custom_emoji_mode', false, scopedStorage) //自定义表情包
const noHeadMode = useStorage<boolean>('no_head_mode', false, scopedStorage) //头像
const noBattleMode = useStorage<boolean>('no_battle_mode', false, scopedStorage) //大乱斗
const noRollMode = useStorage<boolean>('no_roll_mode', false, scopedStorage) //roll点
const noRewardMode = useStorage<boolean>('no_reward_mode', false, scopedStorage) //打赏
const noHongbaoMode = useStorage<boolean>('no_hongbao_mode', false, scopedStorage) //红包结果
const noHongbaoPicMode = useStorage<boolean>('no_hongbao_pic_mode', false, scopedStorage) //红包封面
const noMentionMode = useStorage<boolean>('no_mention_mode', false, scopedStorage) //@提醒功能
const useUrlMode = useStorage<boolean>('use_url_mode', false, scopedStorage) //自动转换超链接（实验性）
const noPailouMode = useStorage<boolean>('no_pailou_mode', false, scopedStorage) //无内容排楼

const refList = computed(() => {
    const checkboxArray = [//用于批量生成checkbox
        { ref: noDecoration, label: '关闭装修' },
        { ref: noVideoMode, label: '音频视频' },
        { ref: noImageMode, label: '图片' },
        { ref: noEmojiMode, label: '一般表情包' },
        { ref: noCustomEmojiMode, label: '自定义表情包' },
        { ref: noHeadMode, label: '头像' },
        { ref: noBattleMode, label: '大乱斗' },
        { ref: noRollMode, label: 'roll点' },
        { ref: noRewardMode, label: '打赏' },
        { ref: noHongbaoMode, label: '红包结果' },
        { ref: noHongbaoPicMode, label: '红包封面' },
        { ref: noMentionMode, label: '关闭@标注' },
        { ref: noPailouMode, label: '无内容排楼' },
    ]
    if (userStore.admin.isSuperAdmin) {
        checkboxArray.unshift({ ref: superAdminMode, label: '超管模式启动！' })
    } else if (userStore.admin.isNormalAdmin) {
        checkboxArray.unshift({ ref: adminMode, label: '让代码失效' })
    }
    return checkboxArray
})
function renderFuncOptions() {
    return h(
        NFlex,
        {
            style: 'padding:6px 8px',
            vertical: true,
        },
        () => [
            Array.from(refList.value).map((item) => {
                return h(FCheckbox, {
                    checked: item.ref.value,
                    'onUpdate:checked': (value: boolean) => item.ref.value = value,
                    label: item.label
                })
            }),
            h(
                NTooltip,
                { keepAliveOnHover: false, placement: "bottom", style: { width: 'max-content' } },
                {
                    trigger: () => h(
                        FCheckbox,
                        {
                            checked: useUrlMode.value,
                            'onUpdate:checked': (value: boolean) => useUrlMode.value = value,
                            label: "自动转换超链接"
                        }
                    ),
                    default: () => "实验性功能，可能会导致回复显示出错"
                }
            )
        ]
    )
}
const funcOptions = [
    {
        type: 'group',
        key: 'header',
        label: '屏蔽',
    },
    {
        key: 'header-divider',
        type: 'divider'
    },
    {
        key: 'funcOption',
        type: 'render',
        render: renderFuncOptions,
    },
]
const adminOptions = computed<DropdownOption[]>(() => {
    const options = [
        { label: '删除主题', key: 'deleteThread', icon: renderIcon(Delete, { size: '1.5rem' }) }
    ]
    if (threadData.value.sub_id === 0) {
        options.push({ label: '设为置顶', key: 'setTop', icon: renderIcon(Up, { size: '1.5rem' }) })
    } else {
        options.push({ label: '取消置顶', key: 'cancelTop', icon: renderIcon(Down, { size: '1.5rem' }) })
    }
    return options
})

const { send: createAccuse } = useRequest((params: AccuseCreateParams) => accuseCreatePoster(params), { immediate: false })

async function handleCreateAccuse(params: AccuseCreateParams) {
    await createAccuse(params)
    router.push({ name: 'accuse' })
}

function dropdownSelect(key: 'deleteThread' | 'setTop' | 'cancelTop') {
    AdminActionModalCom.value?.show({ action: key })
}

//侦听分页器跳转路由
const page = computed(() => props.page === 'latest' ? 1 : props.page)
const pageSelected = ref(page.value)
function pageUpdate(toPage: number | undefined) {
    router.push({ name: "thread", params: { threadId: props.threadId, page: toPage }, query: { search: props.search } })
}
watch(page,
    //其他代码router.push的时候，也需要同时变更pageSelected
    (page) => pageSelected.value = page
)

const postsListParams = computed(() => ({
    threadId: props.threadId,
    binggan: userStore.binggan!,
    page: page.value,
    searchContent: props.search,
    noMentionMode: noMentionMode.value,
}))

const browseLogger = useBrowseLogger()
const browseVisit = shallowRef<{
    threadId: number
    page: number
    search?: string
    metadata: BrowseMetadata
}>()
const browseMetadata = computed(() => {
    const visit = browseVisit.value
    if (visit?.threadId === props.threadId && visit.page === page.value && visit.search === props.search) {
        return visit.metadata
    }
})

function recordBrowseVisit(data: postsListData) {
    const thread = data.thread_data
    if (thread.id !== props.threadId) return

    const metadata = { title: thread.title }
    browseLogger.recordVisit(thread.id, metadata)
    browseVisit.value = { threadId: thread.id, page: page.value, search: props.search, metadata }
}

const postsListData = ref<postsListData>({} as postsListData)
const postsListLoading = ref(true)
const postsListFetching = ref(false)
let postsLoadGeneration = 0
let resolvedLatestPath: string | undefined

function isCurrentPostsRequest(params: getPostsListParams) {
    const requestedPage = route.params.page === 'latest' ? 'latest' : parseInt(String(route.params.page || '1'))
    const search = requestedPage === 'latest' ? undefined : route.query.search
    return isActive.value && route.name === 'thread' && parseInt(String(route.params.threadId)) === params.threadId &&
        requestedPage === params.page && search === params.searchContent
}

function showPostsError(error: unknown) {
    showThis.value = false
    if (error instanceof Error && error.cause) {
        const { code } = error.cause as { code: number }
        if (code !== 401) {
            ForbiddenModalCom.value?.show({ errorCode: code, message: error.message })
        }
    }
}

async function loadPosts() {
    const params = { ...postsListParams.value, page: props.page }
    if (route.fullPath === resolvedLatestPath || !isCurrentPostsRequest(params)) return

    const generation = ++postsLoadGeneration
    postsListLoading.value = true
    postsListFetching.value = false
    showThis.value = true

    let data: postsListData
    try {
        data = await postsListGetter(params).send()
    } catch (error) {
        if (generation === postsLoadGeneration && isCurrentPostsRequest(params)) {
            showPostsError(error)
            postsListLoading.value = false
        }
        return
    }

    if (generation !== postsLoadGeneration || !isCurrentPostsRequest(params)) return
    if (params.page === 'latest') {
        const target = {
            name: 'thread',
            params: { threadId: params.threadId, page: data.posts_data.currentPage },
            query: { ...route.query, search: undefined },
            hash: route.hash,
        }
        const path = router.resolve(target).fullPath
        // 这次路由替换复用末页响应。
        resolvedLatestPath = path
        try {
            await router.replace(target)
            await nextTick()
        } finally {
            if (resolvedLatestPath === path) resolvedLatestPath = undefined
        }
        if (generation !== postsLoadGeneration || route.fullPath !== path) return
    }

    postsListData.value = data
    recordBrowseVisit(data)
    document.title = data.thread_data.title
    postsListLoading.value = false
    await nextTick()
    if (generation !== postsLoadGeneration || !isActive.value) return

    //如果地址有#hash，则滚动到对应hash并高亮显示
    if (route.hash) {
        const floorTarget = document.querySelector(route.hash)
        floorTarget?.scrollIntoView({ block: "center", behavior: "auto" })
        floorTarget?.classList.add('on-focus')
    }

    // 愚人节彩蛋弹出
    if (route.query.foolday === '1' && !noFoolday2026.value) {
        const query = { ...route.query }
        delete query.foolday
        router.replace({ query })

        window.$dialog.warning({
            title: '锅底混乱了！',
            content: '群星回到了它应有的位置，小火锅的时空出现了混乱……似乎跳转到别的地方了',
            positiveText: '确定',
            negativeText: '咒姐别闹了',
            onPositiveClick: () => { },
            onNegativeClick: () => {
                noFoolday2026.value = true
            }
        })
    }
}

watch([isActive, () => props.threadId, () => props.page, () => props.search], ([active]) => {
    if (active) void loadPosts()
})
onDeactivated(() => {
    postsLoadGeneration += 1
    resolvedLatestPath = undefined
    postsListLoading.value = true
    postInputCom.value?.resetInput()
})

//刷新回复列表数据
async function handleFetchPostsList(remind = false) {
    if (postsListLoading.value || postsListFetching.value) return
    if (props.page === 'latest') {
        await loadPosts()
        return
    }

    const params = postsListParams.value
    const generation = postsLoadGeneration
    const isCurrent = () => generation === postsLoadGeneration && isCurrentPostsRequest(params)
    postsListFetching.value = true
    try {
        const data = await postsListGetter(params).send(true)
        if (!isCurrent()) return
        postsListData.value = data
        recordBrowseVisit(data)
        showThis.value = true
        await nextTick()
        if (!isCurrent()) return
        PostItemComs.value.forEach(element => element.refreshBattleData())
        if (remind && !commonStore.userCustom.lessToast) {
            window.$message.success('已刷新数据')
        }
    } catch (error) {
        if (isCurrent()) showPostsError(error)
    } finally {
        if (generation === postsLoadGeneration) postsListFetching.value = false
    }
}

//从postsListData抽离出threadData和forumData方便使用
const postsDataRaw = computed(() => postsListData.value.posts_data.data)
const threadData = computed(() => postsListData.value.thread_data)
const forumData = computed(() => postsListData.value.forum_data)
const yourPostsList = computed(() => postsListData.value.your_post_floors)

async function refreshHongbaoPost(postId: number) {
    const posts = postsDataRaw.value
    const threadId = props.threadId
    const activePage = page.value
    const search = props.search
    try {
        const post = await postGetter({
            binggan: userStore.binggan!,
            thread_id: threadId,
            post_id: postId,
        }).send(true)
        if (props.threadId !== threadId || page.value !== activePage || props.search !== search || postsDataRaw.value !== posts) return

        const index = posts.findIndex((item) => item.id === postId)
        if (index >= 0) posts.splice(index, 1, post)
    } catch {
        // 详情已被移除等情况下，通过列表同步当前页。
        if (props.threadId === threadId && page.value === activePage && props.search === search && postsDataRaw.value === posts) {
            handleFetchPostsList()
        }
    }
}

//回复数据处理（第一种屏蔽等）
const postsData = computed(() => {
    let postsData: postData[]
    //第一种屏蔽类型：直接过滤掉整个postData元素的（大乱斗/roll点等）
    postsData = postsDataRaw.value.filter((post) => {
        if (noBattleMode.value === true && post.battle_id !== null) { return false }
        if (noRollMode.value === true && post.created_by_admin === 2 && post.nickname === 'Roll点系统') { return false }
        if (noRewardMode.value === true && post.created_by_admin === 2 && post.nickname === '奥利奥打赏系统' && !post.is_your_post) {
            if (yourPostsList.value.length > 0) {
                //如果有yourPostList数据，则检查是否打赏给自己的。
                const matchStr = post.content.match(/@№[0-9]+/g)
                if (matchStr === null) {
                    return false
                }
                const floorNum = Number(matchStr[0].slice(2))
                if (yourPostsList.value.includes(floorNum)) {
                    return true
                }
            }
            return false
        }
        if (noHongbaoMode.value === true) {
            //红包结果屏蔽条件
            const condition1 =
                post.created_by_admin == 2 &&
                post.nickname == "红包结果" &&
                !post.is_your_post;
            //抢红包的口令屏蔽条件
            const condition2 = /^--红包口令: /.test(post.content) && !post.is_your_post;
            if (condition1 || condition2) {
                return false;
            }
        }
        if (noPailouMode.value === true && post.floor !== 0 && !post.is_your_post) {
            //无内容排楼的屏蔽条件
            if (post.content_version === 0 && /^<span(.*?)<\/span>$/s.test(post.content)) return false
            if (post.content_version === 2 && /^\[quote\](?:(?!\[\/quote\]).)*\[\/quote\]$/is.test(post.content.trim())) return false
        }
        if (userStore.userData?.binggan.use_pingbici
            && commonStore.userCustom.hidePingbiciFloor //如果选择了“完全隐藏楼层”，则这里直接过滤回复数据
        ) {
            const regMode = commonStore.userCustom.pingbiciIngnoreCase ? "gi" : "g"
            //处理内容屏蔽词
            for (let pingbici of userStore.userData.pingbici.content_pingbici) {
                const reg = new RegExp(pingbici, regMode);
                if (reg.test(post.content)) return false
            }
            //处理FJF屏蔽词
            if (threadData.value.anti_jingfen) {
                for (let pingbici of userStore.userData.pingbici.fjf_pingbici) {
                    const reg = new RegExp(pingbici, 'g');//这里不能用regMode（一定要区分大小写）
                    if (reg.test(post.created_binggan_hash!.slice(0, 5))) return false
                }
            }
            for (let pingbici of userStore.userData.pingbici.fjf_pingbici) {
                const reg = new RegExp(pingbici, regMode);
                if (reg.test(post.nickname)) return false
            }
        }
        return true
    })
    return postsData
})

//搜索功能
const searchContentInput = ref<string | undefined>(props.search)
const showSearchInput = ref<boolean>(props.search ? true : false)
//取消掉输入即刻搜索功能
// watch(searchContentInput, (searchContent) => {
//     //设置防抖，searchContentInput变更超过500ms后才改变路由
//     const pushRoute = useDebounce(
//         () => router.push({
//             name: "thread", params: { threadId: props.threadId, page: 1 },
//             query: { search: searchContent || undefined }//如果是空字符串''，则返回undefined避免请求中发送一个空的searchTitle
//         })
//     )
//     pushRoute()
// })
function handleSearch() {
    router.push({
        name: "thread", params: { threadId: props.threadId, page: 1 },
        query: { search: searchContentInput.value || undefined }//如果是空字符串''，则返回undefined避免请求中发送一个空的searchTitle
    })
}
function handleSearchClear() {
    searchContentInput.value = undefined
    showSearchInput.value = false
    router.push({ name: "thread", params: { threadId: props.threadId, page: 1 } })
}


//自动涮锅功能（广播系统）
// requested 表示用户仍希望运行；ready 只有在 WS 已连接、频道已订阅且当前页已补拉后才为 true。
const postListeningRequested = shallowRef(false)
const postListeningReady = shallowRef(false)
const postListeningStarting = computed(() => postListeningRequested.value && !postListeningReady.value)
const postListenShowNextPage = shallowRef(false)
const isLastPage = computed(() => postsListLoading.value || page.value === postsListData.value.posts_data.lastPage)
const echo = useEcho()
let postChannelSubscribed = false
let postBroadcastDuringReconcile = false
let postReconcilePromise: Promise<boolean> | null = null
let postListeningFailureShown = false
// 每次启停都会推进代数，用来丢弃上一轮异步请求的迟到响应。
let postListeningGeneration = 0
let postConnectionStateHandler: ((states: { previous: string, current: string }) => void) | null = null
const pendingPostIds = new Set<number>()
let postBatchTimer: ReturnType<typeof setTimeout> | undefined
let postBatchRequest: number[] | null = null

function clearPostBatch() {
    clearTimeout(postBatchTimer)
    postBatchTimer = undefined
    pendingPostIds.clear()
    postBatchRequest = null
}

interface broadcastNewPost {
    post_id: number,
    thread_id: number,
    post_floor: number,
}
type postListeningDiagnosticStage =
    'WS_STATE' |
    'BROADCAST_RX' |
    'POST_FETCH_START' |
    'POST_FETCH_OK' |
    'POST_FETCH_ERROR' |
    'PAGE_RECONCILE_START' |
    'PAGE_RECONCILE_OK' |
    'PAGE_RECONCILE_ERROR'

function logPostListening(stage: postListeningDiagnosticStage, details: Record<string, unknown> = {}) {
    console.debug('[auto-refresh]', stage, details)
}

function postListeningErrorMessage(error: unknown) {
    return error instanceof Error ? error.message : 'unknown error'
}

function stopPostListening() {
    postListeningGeneration += 1
    clearPostBatch()
    postListeningRequested.value = false
    postListeningReady.value = false
    postChannelSubscribed = false
    postBroadcastDuringReconcile = false
    postReconcilePromise = null

    const connection = echo.pusher?.connection
    if (connection && postConnectionStateHandler) {
        connection.unbind('state_change', postConnectionStateHandler)
    }
    postConnectionStateHandler = null

    if (echo.hasConnector) {
        echo.disconnect()
    }
}

function failPostListening() {
    stopPostListening()
    if (!postListeningFailureShown) {
        postListeningFailureShown = true
        window.$message.error('嗷……服务器的自动涮锅服务好像出问题了，暂时不能使用')
    }
}

async function fetchCurrentPageForReconcile(reason: string): Promise<boolean> {
    // 恢复时只复用当前页接口，不追赶后续页，避免一次补拉数千条回复。
    const requestParams = { ...postsListParams.value }
    const requestGeneration = postListeningGeneration
    logPostListening('PAGE_RECONCILE_START', {
        reason,
        thread_id: requestParams.threadId,
        page: requestParams.page,
    })

    try {
        const refreshedData = await postsListGetter(requestParams).send(true)
        // 请求期间如果用户关闭涮锅或路由发生变化，不再把旧数据写回页面。
        if (!postListeningRequested.value ||
            postListeningGeneration !== requestGeneration ||
            props.threadId !== requestParams.threadId ||
            page.value !== requestParams.page ||
            props.search !== requestParams.searchContent
        ) {
            return false
        }

        postsListData.value = refreshedData
        await nextTick()
        PostItemComs.value.forEach((element: InstanceType<typeof PostItem>) => {
            element.refreshBattleData()
        })
        logPostListening('PAGE_RECONCILE_OK', {
            reason,
            thread_id: requestParams.threadId,
            page: requestParams.page,
            last_page: refreshedData.posts_data.lastPage,
        })

        if (refreshedData.posts_data.lastPage > requestParams.page) {
            // 新回复已经进入下一页：保留当前页边界，交给用户主动翻页。
            postListenShowNextPage.value = true
            stopPostListening()
            return false
        }

        postListeningReady.value = echo.isSocketConnected && postChannelSubscribed
        return true
    } catch (error) {
        logPostListening('PAGE_RECONCILE_ERROR', {
            reason,
            thread_id: requestParams.threadId,
            page: requestParams.page,
            error: postListeningErrorMessage(error),
        })
        failPostListening()
        return false
    }
}

function reconcileCurrentPage(reason: string): Promise<boolean> {
    if (!postListeningRequested.value) return Promise.resolve(false)
    // 所有恢复来源共享同一个补拉任务，防止重连和前台事件造成并发请求。
    if (postReconcilePromise) return postReconcilePromise
    clearPostBatch()

    const reconcile = async () => {
        let success: boolean
        do {
            postBroadcastDuringReconcile = false
            success = await fetchCurrentPageForReconcile(reason)
            // 补拉过程中收到广播时，当前响应可能恰好未包含它，成功后再校准一次。
        } while (success && postBroadcastDuringReconcile && postListeningRequested.value)
        return success
    }
    const promise = reconcile().finally(() => {
        if (postReconcilePromise === promise) postReconcilePromise = null
    })
    postReconcilePromise = promise
    return promise
}

function listenNewPost(response: broadcastNewPost) {
    logPostListening('BROADCAST_RX', {
        thread_id: response.thread_id,
        post_id: response.post_id,
        post_floor: response.post_floor,
    })
    if (!postListeningRequested.value || response.thread_id !== props.threadId) return
    if (postReconcilePromise) {
        postBroadcastDuringReconcile = true
        return
    }
    if (response.post_floor >= page.value * 200) {
        // 补齐本页后由补拉流程显示翻页提示。
        void reconcileCurrentPage('page-boundary')
        return
    }
    if (postBatchRequest?.includes(response.post_id) || postsDataRaw.value.some((post) => post.id === response.post_id)) return

    pendingPostIds.add(response.post_id)
    postBatchTimer ??= setTimeout(() => {
        postBatchTimer = undefined
        void fetchPostBatch()
    }, 200)
}

async function fetchPostBatch() {
    if (postBatchRequest || pendingPostIds.size === 0) return

    const threadId = props.threadId
    const postIds = [...pendingPostIds].slice(0, 50)
    postIds.forEach((id) => pendingPostIds.delete(id))
    postBatchRequest = postIds
    logPostListening('POST_FETCH_START', { thread_id: threadId, post_ids: postIds })
    try {
        const received = await postsBatchGetter(threadId, postIds, userStore.binggan!).send(true)
        if (postBatchRequest !== postIds) return
        if (received.length !== postIds.length) {
            await reconcileCurrentPage('incomplete-post-batch')
            return
        }

        logPostListening('POST_FETCH_OK', { thread_id: threadId, post_ids: postIds })
        const posts = postsDataRaw.value
        const existing = new Set(posts.map((post) => post.id))
        const scrollTopNow = document.body.clientHeight - document.documentElement.scrollTop
        for (const post of received) {
            if (existing.has(post.id)) continue
            posts.push(post)
            if (commonStore.userCustom.hongbaoThenStop && post.hongbao_id !== null) {
                window.$message.info('有红包！停止涮锅！（个人中心开启了红包自动停止涮锅）')
                stopPostListening()
                break
            }
        }
        posts.sort((left, right) => left.floor - right.floor || left.id - right.id)
        nextTick(() => {
            if (postInputCom.value?.isTyping || commonStore.userCustom.holdPageWhenListening) {
                document.documentElement.scrollTop = document.body.clientHeight - scrollTopNow
            }
        })
    } catch (error) {
        if (postBatchRequest !== postIds) return
        logPostListening('POST_FETCH_ERROR', {
            thread_id: threadId,
            post_ids: postIds,
            error: postListeningErrorMessage(error),
        })
        await reconcileCurrentPage('post-fetch-error')
    } finally {
        if (postBatchRequest === postIds) {
            postBatchRequest = null
            if (postBatchTimer === undefined) void fetchPostBatch()
        }
    }
}

function startPostListening() {
    if (postListeningRequested.value) return
    postListeningGeneration += 1
    postListeningRequested.value = true
    postListeningReady.value = false
    postListenShowNextPage.value = false
    postListeningFailureShown = false

    try {
        echo.connect()
        const channel = echo.channel("thread_" + props.threadId)
        channel
            .listen("NewPost", (response: broadcastNewPost) => listenNewPost(response))
            .subscribed(() => {
                if (!postListeningRequested.value) return
                postChannelSubscribed = true
                // 首次订阅和断线重订阅都会经过这里，用补拉弥补连接空窗期。
                void reconcileCurrentPage('subscribed')
            })
            .error(() => failPostListening())

        postConnectionStateHandler = (states: { previous: string, current: string }) => {
            logPostListening('WS_STATE', states)
            if (states.current !== 'connected') {
                // 短暂断线只进入加载态，仍保留用户的开启意图并等待自动重连。
                postListeningReady.value = false
                postChannelSubscribed = false
            }
            if (states.current === 'unavailable' || states.current === 'failed') {
                failPostListening()
            }
        }
        echo.pusher?.connection.bind('state_change', postConnectionStateHandler)
    } catch (error) {
        logPostListening('WS_STATE', {
            previous: 'initializing',
            current: 'failed',
            error: postListeningErrorMessage(error),
        })
        failPostListening()
    }
}

function handlePostListeningToggle(value: boolean) {
    if (value) startPostListening()
    else stopPostListening()
}

function handleAndroidForeground() {
    if (!postListeningRequested.value) return
    postListeningReady.value = false
    // 仅 Android 原生容器发送此事件；普通网页的 visibilitychange 不触发补拉。
    void reconcileCurrentPage('android-foreground')
}

onMounted(() => window.addEventListener('cpttmm:foreground', handleAndroidForeground))
onUnmounted(() => {
    window.removeEventListener('cpttmm:foreground', handleAndroidForeground)
    stopPostListening()
})
onDeactivated(() => {
    stopPostListening()
})
watch([() => props.threadId, () => props.page, () => props.search],//路由变化时停止自动涮锅
    () => {
        stopPostListening()
        postListenShowNextPage.value = false
    }
)

//发送新回复
let contentCommitLastTime: contentCommit
let resolveLastTime: (value: any) => void
function newPostHandle(content: contentCommit, resolve: (value: any) => void) {
    const { timestamp, newPostKey } = getNewPostKey(content.ist, threadData.value.id, userStore.binggan!)
    const params: newPostParams = {
        binggan: userStore.binggan!,
        forum_id: forumData.value.id,
        thread_id: threadData.value.id,
        content: content.contentInput,
        content_version: 2,
        recording_id: content.recordingId,
        nickname: content.nicknameInput,
        post_with_admin: content.postWithAdmin,
        new_post_key: newPostKey,
        timestamp: timestamp,
    }
    resolveLastTime = resolve
    contentCommitLastTime = content
    sendNewPostHandle(params).catch(() => undefined)
}
function newPostHandleAgain() {
    newPostHandle(contentCommitLastTime, resolveLastTime)
}

const { loading: newPostHandling, send: sendNewPostHandle, onSuccess: newPostOnSuccess, onError: newPostOnError } = useRequest(
    (params: newPostParams) => newPostPoster(params), { immediate: false }
)
newPostOnSuccess(() => {
    resolveLastTime('success') //来自PostInput的Promise回调，让PostInput复位
    handleFetchPostsList(false)
})
newPostOnError((event) => {
    if (event.error.cause !== undefined &&
        event.error.cause.code === 244291) {
        CaptchaModalCom.value?.show()
    }
})

//Ctrl+X刷新功能
function keyupListener(event: KeyboardEvent) {
    if (event.ctrlKey && event.key === "x") {
        handleFetchPostsList(true)
    }
}
onActivated(() => {
    window.addEventListener("keyup", keyupListener);
})
onDeactivated(() => {
    window.removeEventListener("keyup", keyupListener);
})

// 水印相关配置
const wmFontSize = ref<string>('1rem') // 水印字体大小
const wmColor = ref<string>('rgb(150,150,150)') // 水印颜色
const wmOpacity = ref<number>(0.01) // 水印不透明度
const wmDensity = ref<number>(150) // 水印单元格大小（密度）
const wmText = computed(() => { return postsListData.value.watermark_string ?? "loading" })

// 生成水印背景样式的计算属性
const watermarkStyle = computed(() => {
    // 构造 SVG 背景图
    const svgContent = `
        <svg xmlns="http://www.w3.org/2000/svg" width="${wmDensity.value}" height="${wmDensity.value}">
            <text x="50%" y="50%" dy=".3em" text-anchor="middle"
                font-family="Arial, sans-serif"
                font-size="${wmFontSize.value}"
                fill="${wmColor.value}"
                opacity="${wmOpacity.value}"
                transform="rotate(-45, ${wmDensity.value / 2}, ${wmDensity.value / 2})">
                ${wmText.value}
            </text>
        </svg>
    `.trim().replace(/\s+/g, ' ');

    // 对 SVG 进行 URI 编码
    const encodedSvg = encodeURIComponent(svgContent);
    return {
        backgroundImage: `url("data:image/svg+xml;charset=utf-8,${encodedSvg}")`,
        backgroundRepeat: 'repeat',
        pointerEvents: 'none' as const, // 确保水印层不遮挡页面点击事件
        position: 'fixed' as const,
        top: 0,
        left: 0,
        width: '100%',
        height: '100%',
        zIndex: 0, // 确保水印位于最顶层
    }
})

</script>

<style scoped lang="scss">
.spin {
    position: fixed;
    left: calc(50% - 10px);
    top: 40%;
}

.post-item-skeleton {
    border-radius: 10px;
    height: 115px;
    width: 100%;
}
</style>
