<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 主题配置面板
 *
 * 提供主题外观设置（基础设置、首页设置、侧边栏）和文章自定义字段。
 *
 * @package XPro
 */

/**
 * owo 表情系列多选框（选项前带首行表情预览）
 */
class XProOwoCheckbox extends \Typecho\Widget\Helper\Form\Element
{
    /** @var array<string,\Typecho\Widget\Helper\Layout> 选项输入框映射 */
    private array $options = [];

    /**
     * 初始化当前输入项
     *
     * @param string|null $name 表单元素名称
     * @param array|null  $options 选项数据（系列名 => 预览信息）
     * @return \Typecho\Widget\Helper\Layout|null
     */
    public function input(?string $name = null, ?array $options = null): ?\Typecho\Widget\Helper\Layout
    {
        $wrap = new \Typecho\Widget\Helper\Layout('div', ['class' => 'xpro-owo-checks']);
        foreach ($options as $value => $info) {
            $value = (string) $value;
            $id    = $this->name . '-' . substr(md5($value), 0, 8);

            $item = new \Typecho\Widget\Helper\Layout('label', [
                'class' => 'xpro-owo-check',
                'for'   => $id,
            ]);

            $input = new \Typecho\Widget\Helper\Layout('input');
            $input->setAttribute('type', 'checkbox')
                ->setAttribute('name', $this->name . '[]')
                ->setAttribute('value', $value)
                ->setAttribute('id', $id);
            $this->inputs[]       = $input;
            $this->options[$value] = $input;
            $item->addItem($input);

            $preview = new \Typecho\Widget\Helper\Layout('img', [
                'class'             => 'xpro-owo-check-icon',
                'src'               => (string) ($info['src'] ?? ''),
                'alt'               => (string) ($info['label'] ?? $value),
                'loading'           => 'lazy',
                'referrerpolicy'    => 'no-referrer',
                'data-owo-bilibili' => (string) ($info['bilibili'] ?? ''),
                'data-owo-local'    => (string) ($info['local'] ?? ''),
                'data-owo-path'     => (string) ($info['path'] ?? ''),
            ]);
            $item->addItem($preview);

            $label = new \Typecho\Widget\Helper\Layout('span');
            $label->html(htmlspecialchars((string) ($info['label'] ?? $value), ENT_QUOTES, 'UTF-8'));
            $item->addItem($label);

            $wrap->addItem($item);
        }

        $this->container($wrap);
        return $this->inputs[0] ?? null;
    }

    /**
     * 设置表单元素值
     *
     * @param mixed $value 表单元素值
     */
    protected function inputValue($value)
    {
        $values = isset($value) ? (is_array($value) ? $value : [$value]) : [];
        foreach ($this->options as $option) {
            $option->removeAttribute('checked');
        }
        foreach ($values as $value) {
            $key = (string) $value;
            if (isset($this->options[$key])) {
                $this->options[$key]->setAttribute('checked', 'true');
            }
        }
    }
}


/**
 * 主题外观配置面板
 *
 * 输出备份面板、Tab导航、CSS样式和表单字段。
 *
 * @param \Typecho\Widget\Helper\Form $form 表单对象
 * @return void
 */
function themeConfig($form) {
    echo '<div class="xpro-admin-card">';
    \Backup::echoBackup();
    xproThemeVersionNotice();
    echo '</div>';

    echo <<<'XPRO_CSS'
<style>
        /* ============ 面板整体 ============ */
        .xpro-admin-card {
            background: #fff;
            border-radius: 8px;
            padding: 20px 22px;
            margin-bottom: 18px;
            border: 1px solid #e8edf3;
        }

        /* ============ Tab 导航 ============ */
        .xpro-tabs-nav-outer {
            display: flex;
            gap: 6px;
            padding: 10px 12px 0;
            flex-wrap: wrap;
            background: #fff;
            border: 1px solid #e8edf3;
            border-bottom: none;
            border-radius: 8px 8px 0 0;
        }
        .xpro-tab-btn {
            padding: 8px 18px;
            border: none;
            background: transparent;
            color: #5b6472;
            font-size: 14px;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            transition: color 0.2s, background 0.2s;
            font-weight: 500;
            font-family: inherit;
        }
        .xpro-tab-btn:hover { color: #1890ff; background: rgba(24, 144, 255, 0.06); }
        .xpro-tab-btn:focus-visible { outline: 2px solid rgba(24, 144, 255, 0.45); outline-offset: -2px; }
        .xpro-tab-btn.active {
            color: #1890ff;
            border-bottom-color: #1890ff;
            font-weight: 600;
        }

        /* ============ Tab 面板 ============ */
        .xpro-tabs-content {
            background: #fff;
            border: 1px solid #e8edf3;
            border-top: none;
            border-radius: 0 0 8px 8px;
            padding: 16px 18px 24px;
        }
        .xpro-tab-panel { display: none; }
        .xpro-tab-panel.active { display: block; animation: xproFadeIn 0.28s ease; }
        @keyframes xproFadeIn { from { opacity: 0; transform: translateY(5px); } to { opacity: 1; transform: none; } }

        /* ============ 字段卡片 ============ */
        .xpro-tab-panel .typecho-option {
            margin: 0 0 14px;
            background: #fafbfc;
            padding: 14px 16px;
            border: 1px solid #edf1f6;
            border-radius: 8px;
            transition: border-color 0.2s;
        }
        .xpro-tab-panel .typecho-option:hover { border-color: #d0d9e6; }
        .xpro-tab-panel .typecho-option label.typecho-label {
            display: block;
            font-size: 13.5px;
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 8px;
        }
        .xpro-tab-panel .typecho-option-content { font-size: 13px; color: #4b5563; }

        /* ============ 输入控件 ============ */
        .xpro-tab-panel .typecho-option-content input[type="text"],
        .xpro-tab-panel .typecho-option-content textarea,
        .xpro-tab-panel .typecho-option-content select {
            width: 100%;
            max-width: 520px;
            box-sizing: border-box;
            padding: 9px 12px;
            border: 1px solid #d8dee8;
            border-radius: 8px;
            font-size: 13px;
            color: #1f2937;
            background: #fff;
            transition: border-color 0.2s, box-shadow 0.2s;
            font-family: inherit;
        }
        .xpro-tab-panel .typecho-option-content textarea { min-height: 96px; line-height: 1.7; resize: vertical; }
        .xpro-tab-panel .typecho-option-content input[type="text"]:focus,
        .xpro-tab-panel .typecho-option-content textarea:focus,
        .xpro-tab-panel .typecho-option-content select:focus {
            outline: none;
            border-color: #1890ff;
            box-shadow: 0 0 0 3px rgba(24, 144, 255, 0.14);
        }
        .xpro-tab-panel .typecho-option-content .description {
            color: #8a94a6;
            font-size: 12px;
            margin-top: 7px;
            line-height: 1.7;
        }
        .xpro-tab-panel .typecho-option-content pre {
            background: #f6f8fa;
            color: #4b5563;
            border: 1px solid #e8edf3;
            border-radius: 6px;
            padding: 12px 14px;
            overflow: auto;
            font-size: 12px;
            line-height: 1.6;
        }
        .xpro-tab-panel .typecho-option-content code {
            font-family: SFMono-Regular, Consolas, "Liberation Mono", Menlo, monospace;
            font-size: 12px;
            color: #c7254e;
        }
        .xpro-tab-panel .typecho-option-content pre code { color: inherit; }

        /* ============ 单选按钮（胶囊） ============ */
        .xpro-tab-panel .typecho-option-content input[type="radio"] { display: none; }
        .xpro-tab-panel .typecho-option-content input[type="radio"] + label {
            display: inline-flex;
            align-items: center;
            padding: 6px 16px;
            margin: 2px 8px 2px 0;
            border: 1px solid #d8dee8;
            border-radius: 999px;
            background: #fff;
            color: #4b5563;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
        }
        .xpro-tab-panel .typecho-option-content input[type="radio"] + label:hover {
            border-color: #1890ff;
            color: #1890ff;
        }
        .xpro-tab-panel .typecho-option-content input[type="radio"]:checked + label {
            background: #e8f3ff;
            border-color: #1890ff;
            color: #1890ff;
            font-weight: 600;
            box-shadow: 0 0 0 3px rgba(24, 144, 255, 0.1);
        }

        /* ============ 保存按钮 ============ */
        .typecho-option-submit .btn.primary {
            background: #1890ff;
            border: 1px solid #1890ff;
            color: #fff;
            padding: 8px 24px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: background 0.2s;
        }
        .typecho-option-submit .btn.primary:hover { background: #40a9ff; border-color: #40a9ff; }

        /* ============ owo 表情设置 ============ */
        .xpro-owo-checks {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(190px, 1fr));
            gap: 8px;
            margin-top: 8px;
        }
        .xpro-owo-check {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 6px 10px;
            border: 1px solid #d8dee8;
            border-radius: 8px;
            background: #fff;
            color: #4b5563;
            font-size: 13px;
            cursor: pointer;
            transition: border-color 0.2s, box-shadow 0.2s, color 0.2s;
        }
        .xpro-owo-check:hover {
            border-color: #1890ff;
            color: #1890ff;
        }
        .xpro-owo-check input[type="checkbox"] {
            margin: 0;
            accent-color: #1890ff;
            flex-shrink: 0;
        }
        .xpro-owo-check-icon {
            width: 24px;
            height: 24px;
            object-fit: contain;
            flex-shrink: 0;
            display: block;
        }
        .xpro-owo-check span {
            line-height: 1.4;
            word-break: break-all;
        }
        .xpro-tab-panel .typecho-option .description {
            max-width: 100%;
            overflow-wrap: anywhere;
            color: #8a94a6;
            font-size: 12px;
            margin-top: 7px;
            line-height: 1.7;
        }
        .xpro-tab-panel .typecho-option pre {
            max-width: 100%;
            box-sizing: border-box;
            overflow-x: auto;
            margin: 8px 0;
            padding: 10px 12px;
            background: #f6f8fa;
            border: 1px solid #e8edf3;
            border-radius: 6px;
            color: #4b5563;
            font-size: 12px;
            line-height: 1.6;
            white-space: pre;
        }
        .xpro-tab-panel .typecho-option pre code {
            display: block;
            min-width: 0;
            color: inherit;
            overflow-wrap: normal;
        }

        /* ============ 移动端适配 ============ */
        @media (max-width: 720px) {
            .xpro-tabs-content { padding: 12px 10px 18px; }
            .xpro-tab-btn { padding: 8px 12px; font-size: 13px; }
        }
</style>
XPRO_CSS;

    echo <<<'XPRO_TABS'
<div class="xpro-tabs-nav-outer" role="tablist" aria-label="主题设置分类">
    <button type="button" class="xpro-tab-btn active" data-target="xpro-tab-basic" role="tab" aria-selected="true" tabindex="0">基础设置</button>
    <button type="button" class="xpro-tab-btn" data-target="xpro-tab-home" role="tab" aria-selected="false" tabindex="-1">首页设置</button>
    <button type="button" class="xpro-tab-btn" data-target="xpro-tab-func" role="tab" aria-selected="false" tabindex="-1">功能设置</button>
    <button type="button" class="xpro-tab-btn" data-target="xpro-tab-comment" role="tab" aria-selected="false" tabindex="-1">owo表情设置</button>
    <button type="button" class="xpro-tab-btn" data-target="xpro-tab-sidebar" role="tab" aria-selected="false" tabindex="-1">侧边栏设置</button>
</div>
XPRO_TABS;

    echo <<<'XPRO_JS'
<script>
    document.addEventListener("DOMContentLoaded", function () {
        var form = document.querySelector('form[action*="themes-edit"]');
        if (!form) {
            var firstOption = document.querySelector(".typecho-option");
            if (firstOption) form = firstOption.closest("form");
        }
        if (!form) {
            console.error("Theme config form not found");
            return;
        }

        var content = document.createElement("div");
        content.className = "xpro-tabs-content";

        var panelIds = ["xpro-tab-basic", "xpro-tab-home", "xpro-tab-func", "xpro-tab-comment", "xpro-tab-sidebar"];
        var panels = {};
        panelIds.forEach(function (id) {
            var div = document.createElement("div");
            div.id = id;
            div.className = "xpro-tab-panel";
            content.appendChild(div);
            panels[id] = div;
        });

        var firstOption = form.querySelector(".typecho-option");
        if (firstOption) {
            form.insertBefore(content, firstOption);
        } else {
            form.appendChild(content);
        }

        function moveField(name, tabId) {
            var input = document.querySelector('input[name="' + name + '"], input[name="' + name + '[]"], select[name="' + name + '"], textarea[name="' + name + '"]');
            if (input) {
                var option = input.closest(".typecho-option");
                if (option && panels[tabId]) {
                    panels[tabId].appendChild(option);
                }
            }
        }

        var map = {
            "xpro-tab-basic": ["logoUrl", "logoDarkUrl", "defaultPlaceholder", "themecolor", "themelayout", "appearanceSettings"],
            "xpro-tab-home": ["notice", "sticky", "carouselBanner", "carouselPersist"],
            "xpro-tab-func": ["gravatars", "hotSearchTimeRange", "musicDownloadLocal", "videojsSource", "livePhotoKitSource", "livePhotoMuted", "externalLinkRedirect", "articleThumbnail", "showCopyright", "expiredNotice", "sitefooter", "add_head", "add_body"],
            "xpro-tab-comment": ["owoCdnSource", "owoCdnCustom", "owoDefaultEnabled", "owoCustom"],
            "xpro-tab-sidebar": ["sidebarIcons", "sidebarMenu"]
        };

        for (var tabId in map) {
            map[tabId].forEach(function (name) {
                moveField(name, tabId);
            });
        }

        var OWO_DEFAULT_CDN = "https://example.com";

        function getOwoCdnSource() {
            var checked = form.querySelector('input[name="owoCdnSource"]:checked');
            return checked ? checked.value : "bilibili";
        }

        function getOwoCustomPrefix() {
            var input = form.querySelector('input[name="owoCdnCustom"]');
            var value = input ? input.value.trim() : "";
            if (!value) value = OWO_DEFAULT_CDN;
            return value.replace(/\/+$/, "");
        }

        function syncOwoCdnUi() {
            var source = getOwoCdnSource();
            var customInput = form.querySelector('input[name="owoCdnCustom"]');
            var customOption = customInput ? customInput.closest(".typecho-option") : null;
            if (customOption) {
                customOption.style.display = source === "custom" ? "" : "none";
            }
            var prefix = getOwoCustomPrefix();
            var previews = form.querySelectorAll("img.xpro-owo-check-icon");
            previews.forEach(function (img) {
                var src = "";
                if (source === "local") {
                    src = img.getAttribute("data-owo-local") || "";
                } else if (source === "custom") {
                    var path = img.getAttribute("data-owo-path") || "";
                    src = path ? prefix + "/" + path : (img.getAttribute("data-owo-bilibili") || "");
                } else {
                    src = img.getAttribute("data-owo-bilibili") || "";
                }
                if (src) {
                    img.src = src;
                }
            });
        }

        form.addEventListener("change", function (e) {
            if (e.target && e.target.name === "owoCdnSource") {
                syncOwoCdnUi();
            }
        });
        form.addEventListener("input", function (e) {
            if (e.target && e.target.name === "owoCdnCustom") {
                syncOwoCdnUi();
            }
        });
        syncOwoCdnUi();

        var buttons = Array.prototype.slice.call(document.querySelectorAll(".xpro-tab-btn"));
        var STORAGE_KEY = "xpro_theme_active_tab";

        function switchTab(target) {
            if (!panels[target]) return;
            buttons.forEach(function (b) {
                var active = b.getAttribute("data-target") === target;
                b.classList.toggle("active", active);
                b.setAttribute("aria-selected", active ? "true" : "false");
                b.setAttribute("tabindex", active ? "0" : "-1");
            });
            panelIds.forEach(function (id) {
                panels[id].classList.toggle("active", id === target);
            });
            try {
                localStorage.setItem(STORAGE_KEY, target);
            } catch (e) { /* 隐私模式下忽略 */ }
        }

        buttons.forEach(function (btn, idx) {
            btn.addEventListener("click", function () {
                switchTab(this.getAttribute("data-target"));
            });
            btn.addEventListener("keydown", function (e) {
                if (e.key !== "ArrowRight" && e.key !== "ArrowLeft") return;
                e.preventDefault();
                var next = e.key === "ArrowRight"
                    ? (idx + 1) % buttons.length
                    : (idx - 1 + buttons.length) % buttons.length;
                buttons[next].focus();
                switchTab(buttons[next].getAttribute("data-target"));
            });
        });

        var saved = null;
        try {
            saved = localStorage.getItem(STORAGE_KEY);
        } catch (e) { /* 忽略 */ }
        switchTab(saved && panels[saved] ? saved : "xpro-tab-basic");
    });
</script>
XPRO_JS;

    $logoUrl = new \Typecho\Widget\Helper\Form\Element\Text('logoUrl', null, null, _t('站点 LOGO 地址'), _t('填入图片 URL'));
    $form->addInput($logoUrl->addRule('url', _t('请填写合法 URL')));

    $logoDarkUrl = new \Typecho\Widget\Helper\Form\Element\Text('logoDarkUrl', null, null, _t('站点 LOGO 地址（暗色模式）'), _t('填入图片 URL'));
    $form->addInput($logoDarkUrl->addRule('url', _t('请填写合法 URL')));

    $defaultPlaceholder = new \Typecho\Widget\Helper\Form\Element\Text(
        'defaultPlaceholder',
        null,
        null,
        _t('默认占位图'),
        _t('填入图片 URL，用于轮播图未指定图片、侧边栏文章无封面、作者无封面、音乐卡片无封面等场景；留空则使用主题 <code>assets/images/noscreen.png</code> 图片。')
    );
    $form->addInput($defaultPlaceholder);

    $notice = new \Typecho\Widget\Helper\Form\Element\Textarea('notice', null, null, _t('站点公告'), _t('填入公告内容'));
    $form->addInput($notice);

    $themecolor = new \Typecho\Widget\Helper\Form\Element\Select('themecolor', [
        'blue' => _t('蓝色'),
        'pink' => _t('粉色'),
        'green' => _t('绿色'),
        'purple' => _t('紫色'),
        'orange' => _t('橙色'),
        'yellow' => _t('黄色'),
    ], 'blue', _t('主题颜色'), _t('选择主题颜色'));
    $form->addInput($themecolor);

    $themelayout = new \Typecho\Widget\Helper\Form\Element\Select('themelayout', [
        'boxed' => _t('盒子布局'),
        'boxed-float' => _t('盒子布局（浮动）'),
        'full' => _t('全宽布局'),
    ], 'boxed', _t('主题布局'), _t('选择主题布局'));
    $form->addInput($themelayout);

    $appearanceSettings = new \Typecho\Widget\Helper\Form\Element\Radio(
        'appearanceSettings',
        [
            '0' => _t('关闭'),
            '1' => _t('开启'),
        ],
        '1',
        _t('外观设置'),
        _t('开启后，游客可以在前台自由选择站点颜色与站点布局，选择结果保存在各自浏览器中，仅对其本人生效。')
    );
    $form->addInput($appearanceSettings);

    $gravatars = new \Typecho\Widget\Helper\Form\Element\Select('gravatars', [
        'https://www.gravatar.com/avatar/' => _t('gravatar的www源'),
        'https://cn.gravatar.com/avatar/' => _t('gravatar的cn源'),
        'https://secure.gravatar.com/avatar/' => _t('gravatar的secure源'),
        'https://cravatar.cn/avatar/' => _t('Cravatar'),
        'https://gravatar.helingqi.com/wavatar/' => _t('禾令奇源[建议]'),
        'https://gravatar.loli.net/avatar/' => _t('loli.net源[建议]'),
    ], 'https://gravatar.loli.net/avatar/',_t('gravatar头像源'), _t('替换Gravatar头像的默认地址。替换后可提升加载速度，默认使用<b>loli.net源[建议]</b>。'));
    $form->addInput($gravatars->multiMode());

    $sticky = new \Typecho\Widget\Helper\Form\Element\Text(
        'sticky', null, '',
        _t('置顶文章'),
        _t('多个cid用 , 分隔，如：1,2,3')
    );
    $form->addInput($sticky);

    $carouselBanner = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'carouselBanner',
        null,
        null,
        _t('首页轮播解析'),
        _t('每行一个，格式：<br>[title="轮播标题" excerpt="这是轮播图的摘要" url="site.com" pic="banner.png" badge="广告"] <br> [post="文章cid" pic="banner.png"] <br> [page="独立页面cid"]')
    );
    $form->addInput($carouselBanner);

    $carouselPersist = new \Typecho\Widget\Helper\Form\Element\Radio(
        'carouselPersist',
        ['1' => _t('开启'), '0' => _t('关闭')],
        '1',
        _t('轮播图常驻'),
        _t('开启后所有页面均显示首页轮播图；关闭后仅首页第一页显示轮播图，第二页开始不再显示。')
    );
    $form->addInput($carouselPersist);

    $hotSearchTimeRange = new \Typecho\Widget\Helper\Form\Element\Text(
        'hotSearchTimeRange',
        null,
        '0',
        _t('热门搜索统计范围（天）'),
        _t('只统计最近 N 天内的搜索记录。填写 0 表示不限。例如：7 = 最近7天，30 = 最近30天。')
    );
    $form->addInput($hotSearchTimeRange);

    $musicDownloadLocal = new \Typecho\Widget\Helper\Form\Element\Radio(
        'musicDownloadLocal',
        array(
            '0' => _t('关闭（使用平台远程链接）'),
            '1' => _t('开启（下载到本地 libs/cache/music/ 目录）'),
        ),
        '0',
        _t('音乐本地下载'),
        _t('开启后，解析歌曲时会把音频文件下载到主题 <code>libs/cache/music/</code> 目录，'
         . '并把播放地址改写为本地 URL。请确保该目录对 PHP 可写。'
         . '关闭时直接使用各平台的远程链接。')
    );
    $form->addInput($musicDownloadLocal);

    $videojsSource = new \Typecho\Widget\Helper\Form\Element\Radio(
        'videojsSource',
        array(
            'local' => _t('本地（assets/js/videojs）'),
            'cdn' => _t('CDN（jsDelivr）'),
            'jsdmirror' => _t('CDN（jsdmirror 镜像）'),
        ),
        'local',
        _t('Video.js 加载方式'),
        _t('视频卡片播放器 Video.js 10 的资源来源。选择本地时从主题 <code>assets/js/videojs/</code> 目录加载，选择 CDN 时从 jsDelivr 或 jsdmirror 镜像加载。')
    );
    $form->addInput($videojsSource);

    $livePhotoKitSource = new \Typecho\Widget\Helper\Form\Element\Radio(
        'livePhotoKitSource',
        array(
            'local' => _t('本地（assets/js/livephotoskit）'),
            'cdn' => _t('官方 CDN（cdn.apple-livephotoskit.com）'),
        ),
        'local',
        _t('Live Photo 脚本来源'),
        _t('Apple Live Photo 播放器 LivePhotosKit.js 的加载来源。选择本地时从主题 <code>assets/js/livephotoskit/livephotoskit.js</code> 加载；选择官方 CDN 时从 <code>https://cdn.apple-livephotoskit.com/lpk/1/livephotoskit.js</code> 加载。仅当文章包含 Apple Live Photo 时才会按需加载该脚本。')
    );
    $form->addInput($livePhotoKitSource);

    $livePhotoMuted = new \Typecho\Widget\Helper\Form\Element\Radio(
        'livePhotoMuted',
        array(
            '1' => _t('静音'),
            '0' => _t('播放声音'),
        ),
        '1',
        _t('Live Photo 默认静音'),
        _t('控制 Live Photo 播放时的默认声音状态。Android Motion Photo 可通过卡片左上角的音量按钮随时切换；Apple Live Photo 由 LivePhotosKit 渲染，选择「播放声音」时会同步播放视频中的声音（受浏览器自动播放策略限制时仍会静音播放）。')
    );
    $form->addInput($livePhotoMuted);

    $externalLinkRedirect = new \Typecho\Widget\Helper\Form\Element\Radio(
        'externalLinkRedirect',
        ['1' => _t('开启'), '0' => _t('关闭')],
        '1',
        _t('外链跳转'),
        _t('开启后，文章正文中的外部链接会先进入中转提示页，3 秒后自动跳转到目标地址，并在新窗口打开。本站同域链接不处理，子域名视为外部链接；关闭后外部链接仍会在新窗口打开，但不再经过中转提示页。如需让单个链接跳过处理，可在链接标签上添加 <code>data-no-external</code> 属性。')
    );
    $form->addInput($externalLinkRedirect);

    $articleThumbnail = new \Typecho\Widget\Helper\Form\Element\Radio(
        'articleThumbnail',
        ['1' => _t('开启'), '0' => _t('关闭')],
        '0',
        _t('文章缩略图功能'),
        _t('开启后，首页、分类、标签、作者页等调用 article.php 的文章卡片图片将使用本地生成的缩略图（480px 正方形裁剪），生成的缩略图永久缓存到 <code>usr/uploads/.xpro-thumbs/</code> 目录并重复使用；远程图片会由服务端无 Referer 抓取并缓存到本地，避免防盗链导致图片无法显示。')
    );
    $form->addInput($articleThumbnail);

    $owoCdnSource = new \Typecho\Widget\Helper\Form\Element\Radio(
        'owoCdnSource',
        array(
            'bilibili' => _t('哔哩哔哩原生 CDN'),
            'local'    => _t('本地源'),
            'custom'   => _t('自定义CDN'),
        ),
        'bilibili',
        _t('owo 表情 CDN 源'),
        _t('评论与编辑器 owo 表情图片的加载源。哔哩哔哩原生 CDN 使用各表情系列的原生链接；本地源从主题 <code>assets/owo/系列名/表情名.扩展名</code> 加载；自定义CDN 按下方填写的前缀拼接 <code>系列名/表情名.扩展名</code>，目录结构与本地源一致。'
         . '<br><strong>本地源说明：</strong>主题不自带表情包，需要自行从以下链接下载，并解压放进主题 <code>assets/owo/</code> 文件夹里：'
         .'<br>蓝奏云：<a href="https://wwauz.lanzouw.com/ilRCf4khuv6j" target="_blank" rel="noopener noreferrer">https://wwauz.lanzouw.com/ilRCf4khuv6j</a> 密码:adqk</a>'
         . '<br>123云盘：<a href="https://1857327812.share.123pan.cn/123pan/mcEuvd-8FjXv" target="_blank" rel="noopener noreferrer">https://1857327812.share.123pan.cn/123pan/mcEuvd-8FjXv</a>'
         . '<br>百度网盘：<a href="https://pan.baidu.com/s/14XiHtX_lr3hXiBa6H74aIA?pwd=1234" target="_blank" rel="noopener noreferrer">https://pan.baidu.com/s/14XiHtX_lr3hXiBa6H74aIA?pwd=1234</a> 提取码: 1234')
    );
    $form->addInput($owoCdnSource);

    $owoCdnCustom = new \Typecho\Widget\Helper\Form\Element\Text(
        'owoCdnCustom',
        null,
        OwoHelper::DEFAULT_CUSTOM_CDN,
        _t('自定义 CDN 链接前缀'),
        _t('仅当 CDN 源选择「自定义CDN」时生效。填写 CDN 链接前缀，例如 <code>https://example.com</code>；图片按 <code>前缀/系列名/表情名.扩展名</code> 拼接，系列名、表情名及扩展名需与本地源一致。')
    );
    $owoCdnCustom->input->setAttribute('placeholder', OwoHelper::DEFAULT_CUSTOM_CDN);
    $form->addInput($owoCdnCustom);

    $owoPreviews = OwoHelper::getFolderPreviews();
    $owoFolders  = array_keys($owoPreviews);
    $owoDefaultEnabled = new XProOwoCheckbox(
        'owoDefaultEnabled',
        $owoPreviews,
        $owoFolders,
        _t('默认启用表情'),
        _t('评论与编辑器表情选择器中默认启用的 owo 表情系列（可多选）。默认启用全部表情系列；取消勾选后对应系列不会显示在表情选择器中。')
    );
    $form->addInput($owoDefaultEnabled);

    $owoCustom = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'owoCustom',
        null,
        OwoHelper::getCustomJsonRaw(),
        _t('自定义表情'),
        _t('手动添加自定义表情包，使用 owo 的 JSON 格式（顶级键为系列名称，每个系列包含 <code>type</code> 与 <code>container</code>）。<code>type</code> 为 <code>image</code> 时表示图片表情，<code>icon</code> 可填写完整图片链接、<code>&lt;img src="..."&gt;</code> 标签（自动提取 src）或 <code>系列名/表情名.扩展名</code> 形式的相对路径（按当前 CDN 源拼接）；<code>type</code> 为 <code>emoticon</code> 或其他值时表示文字/字符表情，<code>icon</code> 或 <code>text</code> 作为显示与插入内容。留空则不使用自定义表情。<br><pre><code>{
  "我的表情": {
    "type": "image",
    "container": [
      {"icon": "https://emoji.com/happy.png","data": "::(我的表情:开心)","text": "开心"},
      {"icon": "&lt;img src=\'https://emoji.com/sad.png\'&gt;","data": "::(我的表情:悲伤)","text": "悲伤"}
    ]
  },
  "颜文字": {
    "type": "emoticon",
    "container": [
      {"icon": "OωO","text": "哇哦"},
      {"icon": "|´・ω・)ノ","text": "Hi"}
    ]
  },
  "emoji":{
    "type": "emoji",
    "container": [
      {"icon": "😀","text": ""}
    ]
  }
 }</code></pre>保存后会写入主题 <code>libs/cache/owo/custom.json</code>，请确保 JSON 格式正确。使用「主题数据备份」时，若自定义表情不为空，该文件会一并复制备份，并在还原时恢复。可自行搜索owo表情添加，如：<a href="https://owo.liuqingming.com" target="_blank" rel="noopener noreferrer">https://owo.liuqingming.com</a>')
    );
    $form->addInput($owoCustom);

    $showCopyright = new \Typecho\Widget\Helper\Form\Element\Radio(
        'showCopyright',
        ['1' => _t('开启'), '0' => _t('关闭')],
        '1',
        _t('版权信息'),
        _t('是否在文章底部展示 CC BY-NC-SA 4.0 版权信息')
    );
    $form->addInput($showCopyright);

    $expiredNotice = new \Typecho\Widget\Helper\Form\Element\Radio(
        'expiredNotice',
        ['1' => _t('开启'), '0' => _t('关闭')],
        '1',
        _t('过期文章提醒'),
        _t('开启后，最后修改于 90 天之前的文章会在正文顶部显示 alert-warning 提示框，并弹出 Snackbar 提醒。')
    );
    $form->addInput($expiredNotice);

    $sidebarIcons = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'sidebarIcons',
        null,
        null,
        _t('侧边栏图标'),
        _t('每行一个 SVG 图标，name 需与侧边栏菜单 JSON 中的 icon 字段对应：<br><pre><code>&lt;path name="home" d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z"&gt;&lt;/path&gt;
&lt;path name="home" d="M10 20v-6h4v6h5v-8h3L12 3 2 12h3v8z" /&gt;</code></pre>')
    );
    $form->addInput($sidebarIcons);

    $sidebarMenu = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'sidebarMenu',
        null,
        null,
        _t('侧边栏菜单'),
        _t('<p style="color:red;">注意：多级菜单中的父菜单为SPAN标签。对象或数组末尾不允许保留逗号。</p>填写标准 JSON 格式，icon 为可选字段，需与「侧边栏图标」中的 name 对应。<br>url 支持 <code>{siteurl}</code> 占位符，会被替换为站点地址；<code>{caturl=N}</code> 会被替换为 mid=N 的分类链接，<code>{catname=N}</code> 会被替换为分类名称；<code>{pageurl=N}</code> 会被替换为 cid=N 的独立页面链接，<code>{pagename=N}</code> 会被替换为页面标题，页面/分类不存在时输出空：<br><pre><code>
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
        </code></pre>')
    );
    $form->addInput($sidebarMenu);

    $sitefooter = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'sitefooter',
        null,
        null,
        _t('页脚内容'),
        _t('在页脚展示的内容，支持 HTML 格式。')
    );
    $form->addInput($sitefooter);

    $add_head = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'add_head',
        null,
        null,
        _t('head() 函数挂载'),
        _t('head() 函数挂载的内容，支持 HTML 格式。建议添加link、style等标签。')
    );
    $form->addInput($add_head);

    $add_body = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'add_body',
        null,
        null,
        _t('footer() 函数挂载'),
        _t('footer() 函数挂载的内容，支持 HTML 格式。建议添加script等标签。')
    );
    $form->addInput($add_body);
}

/**
 * 保存主题配置
 *
 * 自定义表情 JSON 体积较大，单独保存到主题缓存文件，避免 options 表 value 字段溢出；
 * 其余配置仍按 Typecho 默认格式保存到 theme:<主题名> 选项行。
 *
 * @param array $settings 表单提交的配置
 * @param bool  $isInit   是否为启用主题时的初始化保存
 * @return bool
 */
function themeConfigHandle(array $settings, bool $isInit): bool
{
    $owoCustom = isset($settings['owoCustom']) ? (string) $settings['owoCustom'] : '';
    unset($settings['owoCustom']);
    OwoHelper::saveCustomJson($owoCustom);

    $theme = basename(dirname(__DIR__));
    $name  = 'theme:' . $theme;
    $db    = \Typecho\Db::get();
    $row   = $db->fetchRow(
        $db->select('name')->from('table.options')->where('name = ?', $name)->limit(1)
    );
    $value = json_encode($settings, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($row) {
        $db->query(
            $db->update('table.options')->rows(['value' => $value])->where('name = ?', $name)
        );
    } else {
        $db->query(
            $db->insert('table.options')->rows([
                'name'  => $name,
                'value' => $value,
                'user'  => 0,
            ])
        );
    }
    return true;
}

/**
 * 文章自定义字段面板
 *
 * 输出自定义字段区域的CSS样式和表单控件。
 *
 * @param \Typecho\Widget\Helper\Layout $layout 布局对象
 * @return void
 */
function themeFields($layout) {
    echo '<style>
        #custom-field {
            background: #fff;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            border: 1px solid #f0f0f0;
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }
        #custom-field > summary {
            font-size: 16px;
            font-weight: 600;
            color: #262626;
            margin: -20px -20px 16px;
            padding: 16px 20px;
            border-bottom: 1px solid #f0f0f0;
            cursor: pointer;
            list-style: none;
        }
        #custom-field > summary::-webkit-details-marker { display: none; }
        #custom-field > .fields {
            margin: 0;
            padding: 0;
            list-style: none;
        }
        #custom-field > .fields > .field {
            margin-bottom: 16px;
            background: #fafafa;
            padding: 12px 14px;
            border-radius: 6px;
            border: 1px solid #f0f0f0;
            transition: box-shadow 0.2s;
        }
        #custom-field > .fields > .field:hover {
            box-shadow: 0 2px 8px rgba(0,0,0,0.04);
        }
        #custom-field > .fields > .field:last-child {
            margin-bottom: 0;
        }
        #custom-field .field-name label.typecho-label {
            font-weight: 600;
            color: #262626;
            margin-bottom: 8px;
            display: block;
        }
        #custom-field .field-value input.text,
        #custom-field .field-value textarea,
        #custom-field .field-value select {
            width: 100%;
            max-width: 480px;
            padding: 8px 12px;
            border: 1px solid #d9d9d9;
            border-radius: 6px;
            font-size: 13px;
            color: #262626;
            background: #fff;
            transition: border-color 0.2s, box-shadow 0.2s;
            box-sizing: border-box;
        }
        #custom-field .field-value input.text:focus,
        #custom-field .field-value textarea:focus,
        #custom-field .field-value select:focus {
            outline: none;
            border-color: #1890ff;
            box-shadow: 0 0 0 3px rgba(24,144,255,0.15);
        }
        #custom-field .field-value .description {
            color: #8c8c8c;
            font-size: 12px;
            margin-top: 6px;
            line-height: 1.6;
        }
        #custom-field .field-value input[type="radio"] {
            display: none;
        }
        #custom-field .field-value input[type="radio"] + label {
            display: inline-flex;
            align-items: center;
            padding: 5px 14px;
            margin: 0 8px 0 0;
            border: 1px solid #d9d9d9;
            border-radius: 999px;
            background: #fff;
            color: #4b5563;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.2s;
            box-sizing: border-box;
        }
        #custom-field .field-value input[type="radio"] + label:hover {
            border-color: #1890ff;
            color: #1890ff;
        }
        #custom-field .field-value input[type="radio"]:checked + label {
            background: #e8f3ff;
            border-color: #1890ff;
            color: #1890ff;
            font-weight: 600;
            box-shadow: 0 0 0 3px rgba(24, 144, 255, 0.1);
        }
        #custom-field > .add {
            margin-top: 14px;
            padding-top: 14px;
            border-top: 1px solid #f0f0f0;
        }
    </style>';

    $sidebarToc = new \Typecho\Widget\Helper\Form\Element\Radio(
        'sidebarToc',
        [
            '1' => _t('开启'),
            '0' => _t('关闭'),
        ],
        '1',
        _t('侧边栏文章目录'),
        _t('是否在文章页右侧边栏显示文章目录树，默认开启；关闭后侧边栏不再显示文章目录。')
    );
    $layout->addItem($sidebarToc);

    $k = new \Typecho\Widget\Helper\Form\Element\Text('keyword', null, null, _t('自定义关键词'), _t('在这里填入关键词，请以半角逗号 "," 分割多个关键字。'));
    $layout->addItem($k);

    $d = new \Typecho\Widget\Helper\Form\Element\Text('description', null, null, _t('自定义描述'), _t('在这里填入描述'));
    $layout->addItem($d);

    $cardStyle = new \Typecho\Widget\Helper\Form\Element\Select(
        'cardStyle',
        [
            'auto' => _t('自动推断'),
            'none' => _t('无图'),
            'single' => _t('单图'),
            'multi' => _t('多图网格'),
            'album' => _t('相册折叠'),
        ],
        'auto',
        _t('卡片风格'),
        _t('选择文章在列表中的图片展示风格，多图网格最多显示9张图片。')
    );
    $layout->addItem($cardStyle);

    $thumb = new \Typecho\Widget\Helper\Form\Element\Textarea(
        'thumb',
        null,
        null,
        _t('自定义缩略图 URL'),
        _t('一行一个图片 URL，支持 \n 或 , 分隔。留空则自动从正文提取。')
    );
    $layout->addItem($thumb);

    $albumVisible = new \Typecho\Widget\Helper\Form\Element\Text(
        'albumVisible',
        null,
        null,
        _t('自定义网格/相册可见张数'),
        _t('网格和相册折叠风格下默认可见的图片数量，建议填写 2、3、4、6、9，留空则由系统根据图片数自动推断。自动推断为相册折叠时，可见张数会小于图片总数。')
    );
    $albumVisible->addRule('isInteger', _t('请填写整数'));
    $layout->addItem($albumVisible);
}
