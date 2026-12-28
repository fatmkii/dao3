# 0 楼 HTML 与装修指南

## 发主题时怎样开启装修？

在新主题页，找到正文框下方的 **上传图片**。同一行右侧、**预约发送** 和 **提交** 上方就是 **我要装修**。勾选后，旁边的灰字会随之变化。

| 我要装修 | 旁边的灰字 | 正文效果 |
| --- | --- | --- |
| 未勾选（默认） | 当前仅BBcode代码 | 只解析 [BBCode](post-content.md#回复)，直接粘贴 HTML 和 CSS 会显示源码 |
| 已勾选 | 支持部分HTML代码 | 可以混用 BBCode、下方列出的 HTML 标签和 CSS 样式 |

两种模式都能使用 BBCode 编辑栏。只想加粗、改字色、插图或折叠内容时，保持默认即可。想给页面换背景、给楼层加圆角或[替换侧栏图标](#怎样把侧栏按钮换成图片)，请勾选 **我要装修**。

**发布前可以切换，发布后格式固定。** 建议先打开 **功能 → 实时预览** 检查正文，再确认灰字和预期一致。修改首楼时沿用发布时的格式。新版普通回复只解析 BBCode。

**旧版 HTML 首楼**和旧回复在主题页默认沿用原来的 HTML 显示方式，BBCode 保留原文。旧首楼的编辑预览、修改历史和管理模式仍会过滤 HTML，效果可能与主题页不同。北京时间 **2027 年 1 月 1 日 00:00** 起，旧版 HTML 首楼停止编辑，仍可阅读。下方的装修规则适用于新版首楼。

## 阅读时怎样关闭装修？

在主题页顶部打开 **屏蔽 → 关闭装修**。这个选项只影响自己的阅读效果，系统会记住选择并应用到其他主题。取消勾选即可恢复。

关闭装修后，页面和正文里的自定义 CSS 都会停用，基础 HTML 排版和 BBCode 仍会显示。旧 HTML 回复也会经过过滤，部分旧标签可能不再显示。如果只想屏蔽图片、保留配色，请在 **屏蔽** 菜单中勾选 **图片**。

## 先试试这段

勾选 **我要装修** 后，把下面的片段直接粘贴到正文框。预览里应该出现一张浅色圆角卡片，点击“参加方式”可以展开规则。旧版 HTML 首楼也能使用这段代码。

```html
<style>
.notice {
    background-color: #f0f7ff;
    color: #234366;
    border: 1px solid #b8d7fa;
    border-radius: 12px;
    padding: 12px;
    line-height: 1.6;
}
.heading { font-size: 20px; font-weight: bold; text-align: center; }
</style>
<div class="notice">
<div class="heading">周末读书会</div>
本周六晚 8 点，欢迎来分享最近读完的一本书。
<details><summary>参加方式</summary>在楼下回复书名和一句推荐语即可。</details>
</div>
```

只改一小段文字时，也可以直接写 `<span style="color: #BF3F53; font-weight: bold">重要提醒</span>`。

## 完整 HTML 标签表

| 用途 | 可用标签 |
| --- | --- |
| 分段、换行、分隔线 | `p`、`br`、`hr` |
| 分组和居中 | `div`、`span`、`center` |
| 内容区域 | `section`、`article`、`header`、`footer`、`main`、`aside` |
| 各级标题 | `h1`、`h2`、`h3`、`h4`、`h5`、`h6` |
| 加粗、强调、斜体 | `strong`、`b`、`em`、`i` |
| 下划线、删除线、小字、高亮 | `u`、`del`、`s`、`small`、`mark` |
| 上下标、注音 | `sup`、`sub`、`ruby`、`rt` |
| 引用、保留排版、代码 | `blockquote`、`pre`、`code` |
| 有序和无序列表 | `ol`、`ul`、`li` |
| 表格 | `table`、`thead`、`tbody`、`tfoot`、`tr`、`th`、`td` |
| 折叠内容 | `details`、`summary` |
| 链接、图片 | `a`、`img` |
| 音视频 | `audio`、`video`、`source` |
| 装修样式 | `style`，仅在允许装修时生效 |

### 可用属性

| 属性 | 写法和限制 |
| --- | --- |
| `class` | 自定义类名，如 `class="notice"`。以英文字母或下划线开头，后面可用英文字母、数字、下划线和连字符 |
| `style` | 行内样式，只支持下方「正文」范围内的 CSS 属性 |
| `title` | 提示文字，手机上可能看不到，重要信息请写进正文 |
| `href` | 仅用于 `a`，允许 HTTP、HTTPS 和站内相对地址 |
| `src` | 用于 `img`、`audio`、`video`、`source`。外站资源请用 HTTPS，站内可用相对地址 |
| `alt` | 图片替代文字，如 `alt="活动海报"` |
| `open` | `<details open>` 默认展开。想默认折叠就去掉整个属性，写 `open="false"` 也会展开 |
| `colspan`、`rowspan` | 表格单元格跨列、跨行，例如 `<td colspan="2">` |

地址不能包含用户名和密码。图片缺少有效地址时会被移除。播放器会自动显示控制条，并设置为不预加载。不能指定自动播放。

### 常用片段

下方的 `example.org` 是示例域名，请替换成实际链接。图片和音视频需要直接指向资源文件。

```html
<a href="https://example.org/">查看活动详情</a>
<img src="https://example.org/poster.jpg" alt="活动海报">
<audio src="https://example.org/music.mp3"></audio>
<video><source src="https://example.org/movie.mp4"></video>
```

```html
<ruby>岛<rt>dǎo</rt></ruby> · H<sub>2</sub>O · 2<sup>3</sup>
<blockquote>摘录一段喜欢的话。</blockquote>
<ol><li>报名</li><li>参加活动</li></ol>
<table>
<thead><tr><th>时间</th><th>安排</th></tr></thead>
<tbody><tr><td>20:00</td><td>开场</td></tr>
<tr><td colspan="2">结束时间另行通知</td></tr></tbody>
</table>
```

## CSS 装修范围

把 CSS 写进 `<style>…</style>`。浏览主题时，样式可以覆盖 `#app` 内的页面组件，包括顶栏、分页、输入框和侧栏。所有组件共用一套外观规则。挂载在 `#app` 外的弹窗、菜单等不在范围内。离开主题后样式随页面移除。

### 怎样选择要改的地方

| 写法 | 改动位置 |
| --- | --- |
| `body`、`#app` | 整页背景，单独使用时只允许背景属性 |
| `.top-bar`、`.n-pagination` | 顶部导航栏、分页 |
| `.post-item`、`.thread-title-container` | 楼层卡片、主题标题卡片 |
| `#f_0`、`#f_3` | 指定楼层，数字换成楼层号 |
| `.post-item .post-footer-text` | 卡片内的楼层信息 |
| `.bbcode-toolbar > button` | 编辑栏的直接子按钮 |
| `.n-button`、`.post-theme-button` | 前者匹配页面内所有使用该类的按钮，后者只匹配搜索、刷新、提交按钮 |
| `.sidebar-button` | 展开或收起侧栏的按钮 |
| `.notice` | 页面中使用该类的组件和首楼中自定义的同名元素 |

可以在浏览器开发者工具中查找组件的 class。上表只列举部分写法。自定义类名建议加上自己的前缀，避免误改同名组件。

- 支持标签名、类名、楼层 ID、空格和 `>`，可用逗号并列多条选择器。最多 4 层、12 个组成部分，空格和 `>` 也计入。
- 末尾可加 `:hover`，仅能改 `color`、`background-color` 和 `border-color`。
- 不支持属性选择器、通配符、其他伪类、伪元素、兄弟选择器和任意 ID。不要给组件选择器添加 `body` 或 `#app` 前缀，系统会自动限定范围。

### 哪些属性可以用

组件外观可使用以下属性。

- **背景**包括 `background`、`background-image`、`background-color`、`background-repeat`、`background-size`、`background-position`、`background-attachment`。
- **边框和阴影**包括 `border`、`border-color`、`border-width`、`border-style`、`border-radius`、`box-shadow`。
- **文字**包括 `color`、`font-weight`、`font-size`、`font-style`、`text-decoration`、`letter-spacing`、`text-shadow`。
- **首楼正文**的行内样式、自定义类以及 `.post-span`、`.post-content` 对应的首楼正文区域还支持 `text-align`、`line-height`、`margin` 和 `padding`。

组件不能使用 `position`、`display`、`opacity`、`visibility`、`width`、`height`、`transform`、`pointer-events`、`z-index` 等属性改变布局和交互。字号和边框仍可能造成换行，请检查手机预览。

### 怎样把侧栏按钮换成图片

使用普通的 `background-image` 即可，无需手动隐藏图标。把示例地址换成一张可直接访问的 HTTPS 图片。**实时预览里没有侧栏，请到发布后的主题页查看效果。**

```html
<style>
.sidebar-button {
    background-image: url("https://example.org/cat.png");
    background-size: contain;
    background-position: center;
    background-repeat: no-repeat;
}
</style>
```

侧栏初始按钮使用单张背景图时，图片加载成功后会自动隐藏原图标。加载失败或开启无图模式时保留原图标。按钮大小和点击行为不变。建议选用内容清晰、四周留白少的方形图片。其他组件上的背景图仍画在文字、图标后面。

### 整帖换肤示例

```html
<style>
body { background-color: #f3f7fc; }
.post-item, .thread-title-container { border-radius: 12px; }
#f_0 { border: 2px solid #5896F5; }
.n-button { background-color: #365885; color: white; border-color: #365885; }
</style>
```

想加背景图，可以再加下面这段。建议把底色和图片分开写，这样开启无图模式后仍能保留底色。外部图床会收到读者浏览器发出的图片请求，可能据此判断某个组件是否出现。请勿把图片当作可信的系统提示。

```html
<style>
body {
    background-color: #f3f7fc;
    background-image: url("https://example.org/background.jpg");
    background-position: center;
    background-size: cover;
    background-repeat: no-repeat;
}
</style>
```

### 样式值有哪些限制？

| 项目 | 支持范围 |
| --- | --- |
| 字号 | 页面组件的 `font-size` 接受 12 至 24 的整数像素值，首楼正文的局部样式可到 48，例如 `18px`。BBCode 的 `[size]` 范围为 12 至 32 |
| 组件边框与阴影 | 边宽和字间距的长度值最多 4px，阴影各长度值的绝对值最多 16px，只能写一层阴影 |
| 行高 | `normal` 或 1 至 3 的无单位数字，例如 `1.6` |
| 长度 | 单个长度值的绝对值最多为 `128px`、`8em` 或 `8rem`。角度可用 `deg` |
| 间距和边宽 | `margin`、`padding`、`letter-spacing`、`border-width` 不接受负数或百分比。单独改上边距可写 `margin: 12px 0 0 0` |
| 颜色与渐变 | 可用十六进制、标准颜色名、`rgb()`、`rgba()`、`hsl()`、`hsla()`、`linear-gradient()` 和 `radial-gradient()` |
| 背景图 | 只有 `background` 和 `background-image` 可使用 `url()`，必须写完整的 `https://` 地址 |

浏览器还需要支持对应写法。不要依赖 `!important`，它会被去掉。CSS 变量、`calc()`、`@import`、`@media` 和动画规则也不会生效。

## 常见问题

**为什么 BBCode 有时原样显示？** 开启装修的新版首楼会先处理 HTML，再在每段文字内解析 BBCode。请把成对的 BBCode 放在同一个 HTML 元素内，中间不要穿插 HTML 标签。

| 写法 | 结果 |
| --- | --- |
| `<p>[b]欢迎[/b]</p>` | 正常加粗 |
| `[b]<span>欢迎</span>[/b]` | 两端的 BBCode 无法跨元素配对 |
| `<code>[b]欢迎[/b]</code>` | 保留 BBCode 原文 |

HTML 属性、样式以及 `a`、`pre`、`code` 内的文字都不解析 BBCode。想把 HTML 代码原样展示，请把 `&`、`<`、`>` 分别写成 `&amp;`、`&lt;`、`&gt;`。例如 `<pre>&lt;b&gt;欢迎&lt;/b&gt;</pre>` 会显示 `<b>欢迎</b>`。

**为什么一些旧装修失效了？** 未列出的标签、属性和样式可能被移除。常见的有 `script`、`iframe`、`svg`、`form`、`button`、`font`，以及 `onclick`、`onerror`、`id`、`target`、`width`、`height` 等属性。不能通过 CSS 自由定位、隐藏或覆盖页面控件。旧的 `<font color="red">` 可以改成 `<span style="color: red">`。

**为什么预览和别人看到的不一样？** 实时预览只在预览区应用装修，无法完整展示整页按钮和其他楼层。首楼修改历史和管理模式不应用装修。无图模式下，普通图片显示占位图，点击后才加载，装修背景图不会加载。表情和自定义表情分别受各自的屏蔽设置控制。
