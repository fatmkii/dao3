<template>
    <!-- 咒岛专用上传图片 -->
    <n-upload v-if="hostType === 0" accept="image/*" :custom-request="selfBuildImgHostRequest" :show-file-list="false"
        :max="1" ref="NUploadCom">
        <f-button style="margin-right: auto;" :disabled="userIsLocked" :loading="uploading">上传图片</f-button>
    </n-upload>
    <!-- 一般上传图片（chevereto框架的） -->
    <f-button v-if="hostType === 1" style="margin-right: auto;" :disabled="userIsLocked" data-target="#content-input"
        id="upload-button">上传图片</f-button>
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
import { onActivated, onDeactivated, onMounted, onUnmounted, ref, computed } from 'vue'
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
    bbcode: boolean
}
const props = withDefaults(defineProps<Props>(), {
})

//各种emit
const emit = defineEmits<{
    insertImage: [ImgSrc: string],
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

//免费图床配置（类型1的，使用chevereto的）
function setImguploadPlugin(station: imgHostWebType) {
    //手动载入插图插件
    var body = document.getElementsByTagName("body")[0];
    var pup = document.createElement("script");
    pup.setAttribute("id", "image-upload-js");
    var button = document.getElementById('upload-button');
    if (station == 'imgbb') {
        pup.setAttribute("async", 'true');
        pup.setAttribute("data-mode", "manual");
        pup.setAttribute("src", "https://imgbb.com/upload.js");
        pup.setAttribute("data-url", "https://imgbb.com/upload");
        pup.setAttribute("data-auto-insert", props.bbcode ? "bbcode-embed-medium" : "html-embed-medium");
        button?.setAttribute("data-imgbb-trigger", "")
    }
    if (station == 'freeimage') {
        pup.setAttribute("async", 'true');
        pup.setAttribute("data-mode", "manual");
        pup.setAttribute("src", "https://freeimage.host/sdk/pup.js");
        pup.setAttribute("data-url", "https://freeimage.host/upload");
        pup.setAttribute("data-auto-insert", props.bbcode ? "bbcode-embed-medium" : "html-embed-medium");
        button?.setAttribute("data-chevereto-pup-trigger", "")
    }
    body.appendChild(pup);
    return pup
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
            emit('insertImage', response.data.links.url)//插入链接到输入框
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

// KeepAlive 缓存的编辑器各自持有脚本，页面只保留当前输入格式的配置。
let plugin: HTMLScriptElement | undefined
onMounted(() => {
    if (imgHostList1.includes(commonStore.userCustom.imgHostWeb)) {
        plugin = setImguploadPlugin(commonStore.userCustom.imgHostWeb)
    }
})
onActivated(() => {
    if (plugin && !plugin.isConnected) document.body.appendChild(plugin)
})
onDeactivated(() => plugin?.remove())
onUnmounted(() => plugin?.remove())

</script>
