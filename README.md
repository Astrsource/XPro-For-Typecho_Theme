# XPro For Typecho

仿 Twitter/X 布局的三栏多彩 Typecho 主题，支持亮色 / 暗色模式、PJAX 无刷新导航、丰富的短代码组件，并内置 Live Photo 实况照片、视频卡片、音乐解析、B 站与 GitHub 卡片等能力。

![XPro 主题预览](screenshot.jpg)

## 功能特性

### 界面与交互

- 仿 Twitter/X 的三栏布局（导航菜单 / 主内容 / 侧边栏），响应式适配桌面端与移动端
- 亮色 / 暗色模式，支持跟随系统与手动切换，本地记忆偏好
- 前台外观设置（可选）：游客可在前台自由切换站点颜色（6 种）与站点布局（盒子 / 浮动 / 全宽），选择结果仅保存在各自浏览器
- 基于 Swup 的 PJAX 无刷新页面切换，配合加载进度条
- 首页支持站点公告、轮播图（可设置全站常驻或仅在首页第一页显示）、置顶文章与卡片式文章列表
- 文章卡片支持多种图片展示风格：无图、单图、多图网格、相册折叠（可自动推断）
- 可选文章缩略图：自动生成 480px 正方形缩略图并永久缓存到 `usr/uploads/.xpro-thumbs/`，远程图片由服务端无 Referer 抓取并缓存到本地，避免防盗链导致图片无法显示
- 文章页支持面包屑、阅读时间、阅读量、点赞、标题锚点、文章目录（侧边栏目录可单独开关，也可使用 `[toc]` 短代码在正文插入目录）、标签、上下篇导航、相关文章
- 过期文章提醒：最后修改超过 90 天的文章会在正文顶部显示警告提示，并弹出 Snackbar 提醒
- 代码块显示语言标签与一键复制；图片支持 Fancybox 灯箱预览；过宽表格自动横向滚动
- 外链处理：正文外链默认在新窗口打开，可选先进入 3 秒中转提示页再跳转
- 文章底部可展示版权声明、分享与复制链接
- 评论支持 AJAX 提交、加载更多、嵌套回复与 Markdown 渲染
- 私密评论：评论时可勾选「私密评论」，仅文章作者、管理员与评论发起者可见
- 评论表情选择器：内置表情、颜文字与 owo 表情
- `[reply]` 回复可见短代码：访客评论审核通过后自动解锁隐藏内容（AJAX 评论成功即时解锁）
- 搜索弹窗内置热门搜索与最近搜索记录
- 作者页支持个人封面、头像、简介与管理员认证标识，提供「文章（可排序）/ 评论 / 照片视频」三个标签页；照片与视频从作者已发布文章正文自动提取并分页加载；作者本人可编辑资料
- 归档页支持多种排序方式：最新发布、最早发布、最多评论、最多点赞、最多浏览
- 独立「文章归档」页面模板：按年份 / 月份分组展示时间线、年份快捷导航与文章 / 分类 / 标签 / 年份统计
- 自定义 404 页面

### 内容与扩展

- Markdown 扩展：上标 `^文本^`、下标 `~文本~`、GFM 任务列表、脚注、定义列表
- 内置短代码助手：后台文章 / 页面编辑器提供可视化「插入短代码」面板
- 支持按钮、折叠框、选项卡、时间线、提示框、回复可见、进度条、图片网格、Live Photo、下载卡片等短代码
- 支持文章 / 页面引用卡片、B 站视频卡片、GitHub 仓库卡片、视频卡片、音乐卡片
- `[video]` 视频卡片：支持单视频、多集视频与多线路视频；H5 支持 mp4 / webm / m3u8（基于 Video.js 10），B 站 / YouTube 链接自动生成 iframe 卡片，资源按需加载、不自动播放
- Live Photo 实况照片：支持 Apple Live Photo（图片 + 视频，基于 LivePhotosKit）与 Android Motion Photo（单张内嵌视频图片），可在 `[gallery]` 图片网格中与普通图片混排
- 外链视频流代理：解决抖音、快手等视频直链的防盗链 Referer 校验问题
- B 站卡片接口支持 WBI 签名、设备指纹、Cookie Jar 与分层缓存
- GitHub 仓库信息本地缓存
- 音乐卡片支持网易云、QQ 音乐、酷狗等平台解析，可选本地下载音频并支持异步下载队列
- owo 表情：支持后台配置 CDN 源（哔哩哔哩原生 CDN / 本地源 / 自定义 CDN）、默认启用的表情系列与自定义表情 JSON
- 文章阅读量、点赞统计（首次使用时自动为文章表补充字段，带防刷机制）
- SEO 输出：标题、关键词、描述、Robots、Canonical、Open Graph、Twitter Card
- 主题设置面板按「基础设置 / 首页设置 / 功能设置 / owo表情设置 / 侧边栏设置」分栏管理
- 主题设置支持一键备份、还原与删除（自定义表情文件会一并备份）
- 后台自动检测主题最新版本并提示更新

## 环境要求

- Typecho 1.3.0（当前在 Typecho 1.3.0 下开发与测试）
- PHP 8.1 及以上
- PHP 需启用 `curl` 扩展（用于 B 站、GitHub、音乐、视频封面与远程图片的数据获取）
- 开启「文章缩略图功能」需要 PHP `gd` 扩展
- 可选安装 `ffmpeg`：用于为本地 H5 视频截取首帧封面；未安装时前端自动以视频首帧兜底
- 主题目录对 PHP 可写，运行时会在 `libs/cache/` 下生成缓存文件；开启文章缩略图后需确保 `usr/uploads/` 可写（缩略图缓存目录 `usr/uploads/.xpro-thumbs/` 会自动创建）

## 安装

### 方式一：Git 克隆

将仓库克隆到 Typecho 的 `usr/themes/` 目录下，目录名建议使用 `XPro`：

```bash
cd /path/to/typecho/usr/themes
git clone https://github.com/Astrsource/XPro-For-Typecho_Theme.git XPro
```

### 方式二：下载压缩包

前往 [Releases](https://github.com/Astrsource/XPro-For-Typecho_Theme/releases) 下载最新版本，解压后放到 `usr/themes/XPro/` 目录。

### 启用主题

1. 登录 Typecho 后台，进入「外观」页面
2. 找到「XPro」主题并点击启用
3. 进入「外观 → 设置主题」按需配置主题选项

> 若 `libs/cache/` 目录不存在或无法写入，请手动创建并赋予 PHP 写权限。开启「音乐本地下载」后，音频文件会保存到 `libs/cache/music/`。

### 使用文章归档页面

新建独立页面时，在「自定义模板」中选择「文章归档」并发布，即可生成按年份 / 月份分组的归档时间线页面。

## 主题设置

### 基础设置

| 设置项 | 说明 |
| --- | --- |
| 站点 LOGO 地址 | 亮色模式下的站点 Logo 图片 URL |
| 站点 LOGO 地址（暗色模式） | 暗色模式下的站点 Logo 图片 URL |
| 默认占位图 | 轮播图未指定图片、侧边栏文章无封面、作者无封面、音乐卡片无封面等场景使用的占位图 URL，留空使用主题自带 `noscreen.png` |
| 主题颜色 | 可选蓝色、粉色、绿色、紫色、橙色、黄色 |
| 主题布局 | 可选盒子布局、盒子布局（浮动）、全宽布局 |
| 外观设置 | 开启后游客可在前台选择站点颜色与站点布局，结果仅对其本人生效 |

### 首页设置

| 设置项 | 说明 |
| --- | --- |
| 站点公告 | 首页顶部公告内容，可被访客关闭 |
| 置顶文章 | 多个文章 CID 用英文逗号分隔，例如 `1,2,3` |
| 首页轮播解析 | 每行一条轮播配置，支持直接定义或引用文章 / 页面 |
| 轮播图常驻 | 开启后所有页面均显示轮播图；关闭后仅首页第一页显示 |

轮播配置示例：

```text
[title="轮播标题" excerpt="轮播摘要" url="https://example.com" pic="banner.png" badge="广告"]
[post="文章cid" pic="banner.png"]
[page="独立页面cid"]
```

### 功能设置

| 设置项 | 说明 |
| --- | --- |
| gravatar 头像源 | 替换 Gravatar 默认地址，可选多个镜像源 |
| 热门搜索统计范围（天） | 仅统计最近 N 天的搜索记录，`0` 表示不限 |
| 音乐本地下载 | 开启后将音频下载到 `libs/cache/music/` 并改写为本地地址 |
| Video.js 加载方式 | 视频卡片播放器的资源来源：本地 `assets/js/videojs/`、jsDelivr CDN 或 jsdmirror 镜像 |
| Live Photo 脚本来源 | LivePhotosKit.js 的加载来源：本地 `assets/js/livephotoskit/` 或 Apple 官方 CDN，仅当文章包含 Apple Live Photo 时按需加载 |
| Live Photo 默认静音 | 控制 Live Photo 播放时的默认声音状态，Android Motion Photo 可通过卡片音量按钮随时切换 |
| 外链跳转 | 开启后正文外链先进入中转提示页，3 秒后自动跳转并在新窗口打开；单个链接可添加 `data-no-external` 属性跳过处理 |
| 文章缩略图功能 | 开启后文章卡片图片使用本地生成的 480px 正方形缩略图，永久缓存于 `usr/uploads/.xpro-thumbs/` |
| 版权信息 | 是否在文章底部展示 CC BY-NC-SA 4.0 版权信息 |
| 过期文章提醒 | 开启后，最后修改于 90 天之前的文章会在正文顶部显示提示框并弹出 Snackbar |
| 页脚内容 | 页脚展示内容，支持 HTML |
| head() 函数挂载 | 挂载到 `head()` 的内容，支持 HTML |
| footer() 函数挂载 | 挂载到 `footer()` 的内容，支持 HTML |

### owo 表情设置

| 设置项 | 说明 |
| --- | --- |
| owo 表情 CDN 源 | 可选哔哩哔哩原生 CDN、本地源、自定义 CDN |
| 自定义 CDN 链接前缀 | 仅当 CDN 源选择「自定义 CDN」时生效，按 `前缀/系列名/表情名.扩展名` 拼接 |
| 默认启用表情 | 多选评论与编辑器表情选择器中默认启用的 owo 表情系列 |
| 自定义表情 | 使用 owo 的 JSON 格式手动添加图片 / 文字 / emoji 表情，保存后写入 `libs/cache/owo/custom.json` |

> 主题不自带表情包：使用「本地源」时需自行下载表情包并解压到主题 `assets/owo/` 目录；使用「自定义 CDN」时需保证目录结构与本地源一致。

### 侧边栏设置

| 设置项 | 说明 |
| --- | --- |
| 侧边栏图标 | 每行一个 SVG 图标，`name` 需与侧边栏菜单中的 `icon` 对应 |
| 侧边栏菜单 | 标准 JSON 格式，支持多级菜单、图标与占位符 |

侧边栏图标示例：

```text
<path name="home" d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"></path>
```

侧边栏菜单示例：

```json
[
    {"name": "首页", "url": "{siteurl}/", "icon": "home"},
    {"name": "{catname=1}", "url": "{caturl=1}", "icon": "code"},
    {"name": "{pagename=2}", "url": "{pageurl=2}", "icon": "file"},
    {"name": "技术博客", "icon": "code", "sub": [
        {"name": "前端开发", "url": "{siteurl}/category/frontend/", "icon": "code"},
        {"name": "后端架构", "url": "{siteurl}/category/backend/", "icon": "server"}
    ]},
    {"name": "友链", "url": "{siteurl}/links/", "icon": "links"},
    {"name": "关于", "url": "{siteurl}/about.html"}
]
```

支持的占位符：

| 占位符 | 说明 |
| --- | --- |
| `{siteurl}` | 站点地址 |
| `{caturl=N}` | `mid=N` 的分类链接 |
| `{catname=N}` | `mid=N` 的分类名称 |
| `{pageurl=N}` | `cid=N` 的独立页面链接 |
| `{pagename=N}` | `cid=N` 的独立页面标题 |

> 注意：多级菜单中的父菜单为 `SPAN` 标签；JSON 末尾不允许保留多余逗号。

### 文章自定义字段

| 字段 | 说明 |
| --- | --- |
| 侧边栏文章目录 | 是否在文章页右侧边栏显示文章目录树，默认开启 |
| 自定义关键词 | 文章 SEO 关键词，多个关键词用英文逗号分隔 |
| 自定义描述 | 文章 SEO 描述 |
| 卡片风格 | 自动推断、无图、单图、多图网格、相册折叠 |
| 自定义缩略图 URL | 一行一个图片 URL，支持换行或逗号分隔，留空则自动从正文提取 |
| 自定义网格 / 相册可见张数 | 网格与相册折叠风格下默认可见的图片数量，留空自动推断 |

## 短代码

主题内置 `libs/ContentFilter.php` 短代码解析器，并在后台文章 / 页面编辑页通过 `libs/libs.js` 提供可视化的短代码插入面板，同时也支持编辑器内的 owo 表情选择器。

### 按钮

```text
[button theme="primary" size="lg" onclick="alert('Hello')"]按钮文字[/button]
[abutton url="https://example.com" theme="secondary"]前往查看[/abutton]
```

- `theme`：`primary`、`secondary`、`ghost`、`danger`
- `size`：`sm`、`lg`（可选）

### 折叠框

```text
[collapse title="展开查看" open]
折叠内容
[/collapse]
```

`open` 为可选标记，表示默认展开。

### 选项卡

```text
[tabs]
[tab title="标签一" active]内容一[/tab]
[tab title="标签二"]内容二[/tab]
[/tabs]
```

`active` 为可选标记，表示默认激活的标签页。

### 时间线

```text
[timeline]
[event date="2026-01-01" title="事件标题"]事件描述[/event]
[event date="2026-06-01" title="事件标题二"]事件描述[/event]
[/timeline]
```

### 提示框

```text
[alert type="info" title="提示"]提示内容[/alert]
```

- `type`：`info`、`success`、`warning`、`danger`

### 回复可见

```text
[reply]
这里是评论后可见的隐藏内容
[/reply]
```

评论过当前文章（评论已审核通过）的访客、文章作者及编辑可见；Feed 输出中始终隐藏。

### 文章目录

```text
[toc]
```

在正文中插入可折叠的文章目录树，仅在文章 / 页面等单页中渲染。

### 进度条

```text
[progress label="完成度" value="60" color="success"]
```

- `value`：0 - 100
- `color`：`success`、`warning`、`danger`（可选）

### 图片网格 / 相册

```text
[gallery cols="3" visible="4"]
<img src="a.jpg" alt="图片一">
<img src="b.jpg" alt="图片二">
<img src="c.jpg" alt="图片三">
<img src="d.jpg" alt="图片四">
<img src="e.jpg" alt="图片五">
[/gallery]
```

- `cols`：`2`、`3`、`4`
- `visible`：可见张数，小于图片总数时自动折叠为相册
- `ar`：可选，自定义宽高比，例如 `ar="16/9"`
- 网格内可与 `[livephoto]` 短代码混排

### Live Photo 实况照片

Apple Live Photo（图片 + 视频）：

```text
[livephoto photo="https://example.com/photo.jpg" video="https://example.com/photo.mov" ratio="4/3"]
```

Android Motion Photo（内嵌视频的单张图片）：

```text
[livephoto photo="https://example.com/motion.jpg"]
```

- `ratio`：可选，自定义宽高比，Apple 默认 `4/3`

### 视频卡片

单视频（mp4 / webm / m3u8，或 B 站 / YouTube 链接）：

```text
[video title="视频标题" src="https://example.com/video.mp4" poster="https://example.com/poster.jpg"]
```

多集视频（单线路）：

```text
[video title="多集视频"]
[episode label="第 1 集" src="https://example.com/1.mp4"]
[episode label="第 2 集" src="https://example.com/2.mp4" poster="https://example.com/2.jpg"]
[/video]
```

多线路视频（可多线路多集）：

```text
[video title="多线路视频" poster="https://example.com/poster.jpg"]
[route label="哔哩哔哩"]
[episode label="第 1 集" src="https://www.bilibili.com/video/BV1xx411c7mD"]
[/route]
[route label="MP4"]
[episode label="第 1 集" src="https://example.com/1.mp4"]
[/route]
[/video]
```

- `src` 填写 B 站 / YouTube 链接时自动生成 iframe 卡片
- 本地、平台、直链可混合使用，资源按需加载、不自动播放

### 下载卡片

```text
[download name="主题安装包" size="1.2MB" url="https://example.com/file.zip" code="abcd" source="网盘"]
```

- `name`：文件名
- `size`：文件大小
- `url`：下载地址
- `code`：提取码（可选，支持一键复制）
- `source`：来源标签，默认「网盘」

### GitHub 仓库卡片

```text
[github repo="Astrsource/XPro-For-Typecho_Theme"]
```

### B 站视频卡片

```text
[bilibili bv="BV1xx411c7mD"]
[bilibili av="170001"]
```

`bv` 与 `av` 二选一即可。

### 音乐卡片

平台歌曲：

```text
[music wy="歌曲ID"]
[music tx="歌曲ID"]
[music kg="歌曲Hash"]
```

手动音频：

```text
[music title="歌名" artist="歌手" url="/song.mp3" pic="cover.png"]
```

### 文章 / 页面引用卡片

```text
[post cid="123"]
[page cid="456"]
```

### owo 表情

在正文、评论与页面中直接使用 owo 表情语法：

```text
::(系列名:表情名)
```

例如 `::(2233娘:卖萌)`，渲染为内联表情图片且不参与图片灯箱。

## 目录结构

```text
XPro-For-Typecho_Theme/
├── assets/                     静态资源
│   ├── css/                    样式文件（style.css 源码 / style.min.css 实际加载）
│   ├── images/                 图片与图标
│   ├── js/                     前端脚本
│   │   ├── livephotoskit/      Apple LivePhotosKit 播放器
│   │   ├── swup/               Swup PJAX 相关脚本
│   │   ├── videojs/            Video.js 10 播放器资源
│   │   ├── fancybox.umd.js     图片灯箱
│   │   ├── script.js           主题脚本源码
│   │   └── script.min.js       主题脚本压缩版（实际加载）
│   └── OwO.json                内置 owo 表情数据
├── includes/                   页面组件模板
│   ├── article.php             文章卡片
│   ├── aside.php               侧边栏小部件（目录、最近评论、相关文章等）
│   ├── comments.php            评论区（私密评论、表情选择器）
│   ├── search.php              搜索弹窗
│   └── sidebar.php             主导航菜单（含外观设置入口）
├── libs/                       核心功能库
│   ├── XPro.php                主题工具类（置顶、轮播、点赞、阅读量、用户资料等）
│   ├── ContentFilter.php       内容过滤与短代码解析
│   ├── FunctionsConfig.php     主题设置面板与文章自定义字段
│   ├── MarkdownExt.php         Markdown 扩展解析
│   ├── ExternalLink.php        外链新窗口打开与中转跳转页
│   ├── SeoHelper.php           SEO 元信息输出
│   ├── ThumbnailHelper.php     文章缩略图与卡片图片风格
│   ├── ThumbCache.php          图片缩略图生成与远程图片代理缓存
│   ├── VideoCover.php          视频封面解析与缓存
│   ├── VideoProxy.php          外链视频流代理
│   ├── AuthorMedia.php         作者照片 / 视频提取与渲染
│   ├── AdjacentPosts.php       上一篇 / 下一篇
│   ├── AjaxComment.php         AJAX 评论提交与加载更多
│   ├── PrivateComment.php      私密评论可见性逻辑
│   ├── ReplyVisible.php        回复可见短代码逻辑
│   ├── HotSearch.php           热门搜索统计与渲染
│   ├── OwoHelper.php           owo 表情数据与 CDN 解析
│   ├── OwoApi.php              owo 表情数据接口
│   ├── Backup.php              主题设置备份与还原
│   ├── BiliBili.php            B 站卡片数据接口
│   ├── Github.php              GitHub 仓库信息接口
│   ├── MusicParser.php         音乐外链解析与本地下载队列
│   ├── libs.js                 后台短代码插入助手
│   └── cache/                  运行时缓存目录（自动生成，需可写）
├── 404.php                     404 页面
├── archive.php                 归档 / 分类 / 标签 / 搜索列表页
├── archives.php                文章归档自定义页面模板
├── author.php                  作者页
├── footer.php                  页脚模板
├── functions.php               主题函数与钩子
├── header.php                  页头模板
├── index.php                   首页模板
├── page.php                    独立页面模板
├── post.php                    文章页模板
├── screenshot.jpg              主题预览图
├── README.md                   项目说明
└── LICENSE                     MIT 开源协议
```

> 主题实际加载的是压缩后的 `assets/css/style.min.css` 与 `assets/js/script.min.js`，修改源码 `style.css` / `script.js` 后请同步重新生成对应的 `.min` 文件。

## 常见问题

### 音乐卡片提示解析失败

音乐解析依赖第三方平台接口，可能受平台风控、版权限制或网络环境影响：

- 稍后重试，或使用手动音频写法：`[music title="歌名" artist="歌手" url="/song.mp3" pic="cover.png"]`
- 确保服务器可正常访问对应音乐平台
- 确保 `libs/cache/` 目录可写

### B 站卡片数据获取失败

B 站接口存在风控，若日志提示返回 HTML 或接口异常：

- 在 `libs/BiliBili.php` 顶部配置区的 `$BILI_COOKIE` 中填入有效的浏览器 Cookie（至少包含 `SESSDATA`、`buvid3`）
- 或更换服务器出口 IP 后重试

### 卡片信息没有更新

- 确认 `libs/cache/` 目录对 PHP 可写
- B 站基本信息缓存 7 天、统计数据缓存 4 小时；GitHub 仓库信息同样带缓存，过期后会自动重新获取

### 侧边栏菜单没有显示

- 在「主题设置 → 侧边栏设置 → 侧边栏菜单」中填入合法的 JSON
- 检查是否存在多余的末尾逗号，以及括号是否成对闭合

### 修改样式或脚本后前台没有变化

- 主题加载的是 `assets/css/style.min.css` 与 `assets/js/script.min.js`
- 修改 `style.css` / `script.js` 后需要重新压缩生成对应的 `.min` 文件，并强制刷新浏览器缓存

### 文章缩略图或远程图片不显示

- 确认已开启「功能设置 → 文章缩略图功能」，且 PHP 已启用 `gd` 扩展
- 确认 `usr/uploads/` 目录对 PHP 可写（缩略图缓存于 `usr/uploads/.xpro-thumbs/`）
- 远程图片抓取依赖 `curl` 扩展与服务器网络环境

### 视频封面没有生成

- 本地 H5 视频首帧封面依赖服务器已安装 `ffmpeg` 并加入 PATH
- 未安装时页面会自动使用前端视频首帧兜底显示

### owo 表情不显示

- 默认使用哔哩哔哩原生 CDN；切换为「本地源」时需将表情包解压到主题 `assets/owo/` 目录
- 使用「自定义 CDN」时检查前缀地址与目录结构是否一致

### `[reply]` 回复可见内容不显示

- 访客需发表评论且评论审核通过后才会解锁，文章作者、管理员与编辑可直接查看
- Feed 输出中始终隐藏该部分内容

## 更新与反馈

- 当前版本：v1.2.0（可在后台「外观 → 设置主题」中查看版本检测提示）
- 问题反馈与功能建议：<https://github.com/Astrsource/XPro-For-Typecho_Theme/issues>
- 项目主页：<https://github.com/Astrsource/XPro-For-Typecho_Theme>
- 作者站点：<https://astrsource.com>

欢迎提交 Issue 或 Pull Request 参与改进。

## 开源协议

本项目基于 [MIT License](LICENSE) 开源，Copyright (c) 2026 Astrsource。
