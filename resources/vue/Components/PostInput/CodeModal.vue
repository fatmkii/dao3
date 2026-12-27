<template>
    <n-modal v-model:show="showThis" display-directive="if">
        <n-card :style="{ maxWidth: commonStore.modalMaxWidth }" title="快捷代码" closable @close="showThis = false"
            size="small">
            <n-flex vertical>
                <n-text>代码预览：</n-text>
                <n-text>{{ codeTypeMap[codeTypeSelected].insertText }}</n-text>
                <n-input-group>
                    <f-input-group-label style="width: 5.2rem;">代码内容</f-input-group-label>
                    <n-select v-model:value="codeTypeSelected" :options="codeTypeOptions" />
                </n-input-group>
                <n-input-group>
                    <f-input-group-label style="width: 5.2rem;">
                        {{ codeTypeMap[codeTypeSelected].prepend_1 }}
                    </f-input-group-label>
                    <f-input v-model:value="textInput1" @keyup.enter="insertHandle" />
                </n-input-group>
                <n-input-group v-show="codeTypeMap[codeTypeSelected].prepend_2">
                    <f-input-group-label style="width: 5.2rem;">
                        {{ codeTypeMap[codeTypeSelected].prepend_2 }}
                    </f-input-group-label>
                    <f-input v-model:value="textInput2" @keyup.enter="insertHandle" />
                </n-input-group>
            </n-flex>
            <template #action>
                <n-flex justify="end">
                    <f-button type="primary" @click="insertHandle">插入</f-button>
                    <f-button @click="showThis = false">关闭</f-button>
                </n-flex>
            </template>
        </n-card>
    </n-modal>
</template>


<script setup lang="ts">
import { FButton, FInput, FInputGroupLabel } from '@custom';
import { NCard, NFlex, NInputGroup, NModal, NSelect, NText } from 'naive-ui';
import { computed, ref, watch } from 'vue';
import { useCommonStore } from '@/stores/common';

//基础数据
const commonStore = useCommonStore()

//输入数据
const codeTypeSelected = ref<number>(0)
const textInput1 = ref<string>()
const textInput2 = ref<string>()

const props = defineProps<{ bbcode: boolean }>()
const extra = [
    { label: '加粗', tag: 'b' },
    { label: '斜体', tag: 'i' },
    { label: '下划线', tag: 'u' },
    { label: '颜色', tag: 'color', param: '#ff6699' },
    { label: '字号', tag: 'size', param: '20' },
    { label: '对齐', tag: 'align', param: 'center' },
    { label: '引用', tag: 'quote' },
    { label: '代码', tag: 'code' },
]
const codeTypeMap = computed(() => {
    const a = textInput1.value ?? ''
    const b = textInput2.value ?? ''
    const options = [
        {
            label: '折叠内容', prepend_1: '显示内容', prepend_2: '隐藏内容',
            inputDefault_1: '显示内容', inputDefault_2: '隐藏内容',
            insertText: props.bbcode ? `[spoiler=${a}]${b}[/spoiler]` : `<details><summary>${a}</summary>${b}</details>`,
        },
        {
            label: '超链接', prepend_1: '显示文字', prepend_2: '链接网址',
            inputDefault_1: '点我跳转', inputDefault_2: '',
            insertText: props.bbcode ? `[url=${b}]${a}[/url]` : `<a href="${b}">${a}</a>`,
        },
        {
            label: '图片', prepend_1: '图片链接', prepend_2: '',
            inputDefault_1: '', inputDefault_2: '',
            insertText: props.bbcode ? `[img]${a}[/img]` : `<img src="${a}">`,
        },
        {
            label: '删除线', prepend_1: '删除文字', prepend_2: '',
            inputDefault_1: '', inputDefault_2: '',
            insertText: props.bbcode ? `[s]${a}[/s]` : `<del>${a}</del>`,
        },
    ]
    if (props.bbcode) {
        for (const { label, tag, param } of extra) {
            options.push({
                label, prepend_1: '文字', prepend_2: param ? label : '',
                inputDefault_1: '', inputDefault_2: param ?? '',
                insertText: `[${tag}${param ? '=' + b : ''}]${a}[/${tag}]`,
            })
        }
    }
    return options
})
const codeTypeOptions = computed(() => codeTypeMap.value.map(({ label }, value) => ({ label, value })))

//选项变动时，设置默认值
watch(codeTypeSelected, () => {
    textInput1.value = codeTypeMap.value[codeTypeSelected.value].inputDefault_1
    textInput2.value = codeTypeMap.value[codeTypeSelected.value].inputDefault_2
}, { immediate: true })

// 插入代码
function insertHandle() {
    emit('insertCode', codeTypeMap.value[codeTypeSelected.value].insertText)
    // 恢复默认内容
    textInput1.value = codeTypeMap.value[codeTypeSelected.value].inputDefault_1
    textInput2.value = codeTypeMap.value[codeTypeSelected.value].inputDefault_2
    showThis.value = false
}

//来自父组件的唤醒emit
const showThis = ref<boolean>(false)
function show() {
    showThis.value = true
}
defineExpose({ show })

//各种emit
const emit = defineEmits<{
    insertCode: [code: string],
}>()


</script>
