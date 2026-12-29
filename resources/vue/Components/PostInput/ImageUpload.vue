<template>
    <!-- 咒岛专用上传图片 -->
    <n-upload v-if="hostType === 0" accept="image/*" :custom-request="selfBuildImgHostRequest" :show-file-list="false"
        :max="1" ref="NUploadCom">
        <f-button style="margin-right: auto;" :disabled="userIsLocked" :loading="uploading">上传图片</f-button>
    </n-upload>
    <!-- 一般上传图片（chevereto框架的） -->
    <f-button v-if="hostType === 1" style="margin-right: auto;" :disabled="userIsLocked" @click="openUploadPopup">上传图片</f-button>
    <!-- 一般上传图片（另一个框架的） -->
    <n-upload v-if="hostType === 2" accept="image/*" :custom-request="imgHostType2Request" :show-file-list="false"
        :max="1" ref="NUploadCom">
        <f-button style="margin-right: auto;" :disabled="userIsLocked" :loading="uploading">上传图片</f-button>
    </n-upload>
</template>

<script setup lang="ts">
import { useCommonStore, type imgHostWebType } from '@/stores/common'
import { FButton } from '@custom'
import { NUpload, type UploadCustomRequestOptions } from 'naive-ui'
import { onDeactivated, onUnmounted, ref, computed } from 'vue'
import { uploadImagePoster, type uploadImageParams, type uploadImageToPublicParams, uploadImageToPublicPoster, URUSAI_MAX_FILE_SIZE, uploadImageToUrusaiPoster } from '@/api/methods/common'
import { useUserStore } from '@/stores/user'

//基础数据
const commonStore = useCommonStore()
const userStore = useUserStore()
const NUploadCom = ref<InstanceType<typeof NUpload> | null>(null)

//组件props
interface Props {
    userIsLocked: boolean,
    forumId: number,
    threadId: number,
}
const props = withDefaults(defineProps<Props>(), {
})

//各种emit
const emit = defineEmits<{
    insertImage: [src: string | string[]],
}>()

//根据不同图床选择不同的配置方法
const imgHostList1: imgHostWebType[] = ['imgbb', 'freeimage']
const imgHostList2: imgHostWebType[] = ['imgimg', 'picui', 'urusai']
const hostType = computed<number>(() => {
    if (props.forumId === 419) {
        return 0
    }
    if (imgHostList1.includes(commonStore.userCustom.imgHostWeb)) {
        return 1
    }
    if (imgHostList2.includes(commonStore.userCustom.imgHostWeb)) {
        return 2
    }
    return 1
})


//自建图床上传配置
const uploading = ref<boolean>(false)
const selfBuildImgHostRequest = ({
    file,
    data,
    headers,
    withCredentials,
    action,
    onFinish,
    onError,
    onProgress
}: UploadCustomRequestOptions) => {
    if (file.file !== null) {
        if (file.file.size > 1024000) {
            window.$message.error('图片大小不能超过10M喔')
            NUploadCom.value?.clear() //清空已选择的图片
            return
        }
        const params: uploadImageParams = {
            binggan: userStore.binggan!,
            file: file.file,
            mode: 'img',
            thread_id: props.threadId,
            forum_id: props.forumId
        }
        uploading.value = true
        uploadImagePoster(params)
            .then((response) => {
                emit('insertImage', response.file_url)//插入链接到输入框
                NUploadCom.value?.clear() //清空已选择的图片
                uploading.value = false
            })
            .catch(() => {
                NUploadCom.value?.clear() //清空已选择的图片
                uploading.value = false
            });
    }
}

// 使用两家 Chevereto 弹窗的消息协议，由编辑器统一处理选区和插入格式。
let uploadPopup: { window: Window, origin: string, id: string } | undefined

function detachPopup() {
    window.removeEventListener('message', receiveUpload)
    uploadPopup = undefined
}
onDeactivated(detachPopup)
onUnmounted(detachPopup)

function openUploadPopup() {
    const origin = commonStore.userCustom.imgHostWeb === 'freeimage' ? 'https://freeimage.host' : 'https://imgbb.com'
    if (uploadPopup?.origin === origin && !uploadPopup.window.closed) {
        uploadPopup.window.focus()
        return
    }
    detachPopup()
    const id = crypto.getRandomValues(new Uint32Array(4)).join('-')
    const popup = window.open(origin + '/upload', id, 'width=720,height=690')
    if (!popup) {
        window.$message.error('请允许浏览器打开图片上传弹窗')
        return
    }
    uploadPopup = { window: popup, origin, id }
    window.addEventListener('message', receiveUpload)
}

function receiveUpload(event: MessageEvent) {
    if (!uploadPopup || event.source !== uploadPopup.window || event.origin !== uploadPopup.origin ||
        event.data?.id !== uploadPopup.id) return
    if (event.data.requestAction === 'postSettings') {
        uploadPopup.window.postMessage({
            id: uploadPopup.id, settings: { autoInsert: 'bbcode-embed-medium' },
        }, uploadPopup.origin)
        return
    }
    const message = event.data.message
    if (typeof message !== 'string') return
    detachPopup()
    if (props.userIsLocked || hostType.value !== 1) return
    const urls = Array.from(message.matchAll(/\[img\](https:\/\/[^\s<>"'\[\]]+)\[\/img\]/gi), match => match[1])
    emit('insertImage', urls)
}

//免费图床配置（类型2的，使用不知道什么框架的）
const imgHostType2Url = computed<string>(() => {
    const urlMap: { [key: string]: string } = {
        'imgimg': 'https://imgimg.cc/api/v1/upload',
        'picui': 'https://picui.cn/api/v1/upload',
    }
    return urlMap[commonStore.userCustom.imgHostWeb] || ""

})
const imgHostType2Request = async ({ file }: UploadCustomRequestOptions) => {
    if (file.file === null) return
    const isUrusai = commonStore.userCustom.imgHostWeb === 'urusai'
    if (isUrusai && file.file.size > URUSAI_MAX_FILE_SIZE) {
        window.$message.error('图片大小不能超过50MB喔')
        NUploadCom.value?.clear()
        return
    }

    uploading.value = true
    try {
        if (isUrusai) {
            const response = await uploadImageToUrusaiPoster(file.file)
            if (response.status === 'success' && response.data?.url_direct) {
                emit('insertImage', response.data.url_direct)
            } else {
                window.$message.error(response.status === 'success'
                    ? '图片上传失败，请重试'
                    : response.message || '图片上传失败，请重试')
            }
            return
        }

        const params: uploadImageToPublicParams = {
            file: file.file,
            url: imgHostType2Url.value,
        }
        const response = await uploadImageToPublicPoster(params)
        console.log(response.data)
        if (response.status === true) {
            emit('insertImage', response.data?.links?.url)//插入链接到输入框
        } else {
            window.$message.error(response.message)
        }
    } catch {
        //请求错误由externalAlova提示
    } finally {
        NUploadCom.value?.clear() //清空已选择的图片
        uploading.value = false
    }
}
</script>
