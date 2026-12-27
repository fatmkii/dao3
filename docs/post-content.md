# 帖子格式与首楼装修

## 回复

回复输入框和实时预览使用同一套 BBCode。HTML 会显示为原文。输入反斜杠可以转义方括号，例如 `\[b\]` 显示为 `[b]`。

选中文字再点编辑栏按钮可以直接套用格式。没有选区时，光标会放在成对标签之间。“图”用于插入图片地址，上传本地文件仍用“上传图片”。“色”在确认选色后插入颜色标签。

| 功能 | 示例 |
| --- | --- |
| 加粗、斜体、下划线、删除线 | `[b]粗体[/b] [i]斜体[/i] [u]下划线[/u] [s]删除[/s]` |
| 颜色、字号 | `[color=#369]文字[/color] [size=20]文字[/size]`，支持 3 或 6 位十六进制色值、12 至 32 像素整数字号 |
| 对齐 | `[align=center]居中[/align]`，可选 `left`、`center`、`right` |
| 涂黑 | `[blackout]答案[/blackout]`，点击黑块或用键盘聚焦后按回车、空格即可查看。仅用于视觉遮挡，原文公开可读 |
| 引用、折叠、代码 | `[quote]引用[/quote] [spoiler=展开]正文[/spoiler] [code]原文[/code]` |
| 链接、图片 | `[url=https://example.org]链接[/url] [img]https://example.org/photo.jpg[/img]` |
| 表情 | 表情面板会插入 `[emoji]` 或 `[customemoji]` 标签，分别遵循对应的屏蔽设置 |

## 首楼

首楼可以继续使用 HTML。页面只应用允许的标签、属性和样式。旧装修中的脚本、事件属性、表单、内嵌网页、任意定位和外部样式表都会被过滤。

| CSS 选择器 | 生效范围 |
| --- | --- |
| `body`、`#app` | 页面背景 |
| `.post-item`、`#f_3`、`.thread-title-container` | 全部楼层、指定楼层或标题卡片的背景、边框、圆角和阴影 |
| `.n-button` | 搜索、刷新、提交按钮的文字、背景和边框颜色 |
| `.post-span`、`.post-content`、自定义单个类名 | 首楼正文排版和配色。自定义类名用英文字母或下划线开头，后续可加数字和连字符 |

```html
<style>
body { background-color: #f5f7fa }
.post-item { border-radius: 12px }
.n-button { background-color: #365885; color: white }
.intro { font-size: 18px; color: #365885 }
</style>
<p class="intro">欢迎来到本帖</p>
```

背景图支持直接写入 HTTPS 地址。第三方图床能获知访问，开启无图模式后不会加载装修背景图。预览只在预览区应用装修。首楼修改历史和管理模式不应用装修。

## 发布和兼容

迁移会给已有的数字分表 `posts_N` 增加 `content_version`，保留原文。之后新建分表也要包含该列，使用 `TINYINT UNSIGNED NOT NULL DEFAULT 1`。生产发布流程会在切换版本前执行迁移。

| 值 | 用途 |
| --- | --- |
| 0 | 服务端创建的首楼和迁移时已有的帖子。首楼在渲染前净化，历史普通回复沿用旧 HTML 逻辑。回复接口始终拒绝提交 0 |
| 1 | 过渡期内省略版本或显式提交 1 的回复，按纯文本显示 |
| 2 | 新版普通回复、红包领取回复和系统回复，按 BBCode 显示 |

北京时间 **2027 年 1 月 1 日 00:00** 起，`/api/posts/create`、`/api/hongbao/store` 和 `/api/hongbao_post/store` 只接受 `content_version=2`。已有回复的显示方式不随截止时间改变。

上线时请通知用户刷新已打开的页面，App 用户重新打开网页。旧页面仍可能用旧逻辑处理新内容。新版页面通过 CSP 限制脚本执行，历史普通回复中的 HTML 和全局样式仍有风险。不要在上线后删除版本列再重新迁移，这会把已发布的纯文本和 BBCode 回复重新标为历史 HTML。
