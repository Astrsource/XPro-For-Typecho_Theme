<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 主题内容处理类 — 短代码解析器
 *
 * @package XPro
 */


/**
 * 内容过滤与短代码解析器
 */
class ContentFilter
{
    private static int $counter = 0;
    private static array $alertIcons = [
        'info'    => '<path d="M12 22C6.47715 22 2 17.5228 2 12 2 6.47715 6.47715 2 12 2 17.5228 2 22 6.47715 22 12 22 17.5228 17.5228 22 12 22ZM12 20C16.4183 20 20 16.4183 20 12 20 7.58172 16.4183 4 12 4 7.58172 4 4 7.58172 4 12 4 16.4183 7.58172 20 12 20ZM13 10.5V15H14V17H10V15H11V12.5H10V10.5H13ZM13.5 8C13.5 8.82843 12.8284 9.5 12 9.5 11.1716 9.5 10.5 8.82843 10.5 8 10.5 7.17157 11.1716 6.5 12 6.5 12.8284 6.5 13.5 7.17157 13.5 8Z"/>',
        'success' => '<path d="M10 15.172L19.192 5.979L20.607 7.393L10 18L3.393 11.393L4.807 9.979L10 15.172Z"/>',
        'warning' => '<path d="M12.866 3L21.392 18H4.359L12.866 3ZM12.866 5.5L6.428 16H19.179L12.866 5.5ZM11 10H13V14H11V10ZM11 15H13V17H11V15Z"/>',
        'danger'  => '<path d="M12 22C6.47715 22 2 17.5228 2 12C2 6.47715 6.47715 2 12 2C17.5228 2 22 6.47715 22 12C22 17.5228 17.5228 22 12 22ZM12 20C16.4183 20 20 16.4183 20 12 20 7.58172 16.4183 4 12 4 7.58172 4 4 7.58172 4 12 4 16.4183 7.58172 20 12 20ZM11 15H13V17H11V15ZM11 7H13V13H11V7Z"/>',
    ];
    /** @var array<string, array> 文章/页面引用卡片静态缓存 */
    private static array $contentCache = [];
    /** @var array<string,string> 代码块内容保护缓存（防止其中短代码被解析） */
    private static array $protectedCode = [];
    /** @var bool 音乐解析器是否已初始化 */
    private static bool $musicParserReady = false;
    /** @var array<string,string> 站点 URL 缓存（siteUrl / themeUrl） */
    private static array $musicUrlCache = [];
    private const CONTENT_PLACEHOLDER_ICON = '<path d="M5 8V20H19V8H5ZM5 6H19V4H5V6ZM20 22H4C3.44772 22 3 21.5523 3 21V3C3 2.44772 3.44772 2 4 2H20C20.5523 2 21 2.44772 21 3V21C21 21.5523 20.5523 22 20 22H4ZM7 10H11V14H7V10ZM7 16H17V18H7V16ZM13 11H17V13H13V11Z"></path>';

    /** 主解析入口：修复HyperDown、处理短代码、添加标题ID、包裹图片 */
    public static function parseContent($content, $widget, $lastResult = null): string
    {
        $html = empty($lastResult) ? $content : $lastResult;
        $html = preg_replace_callback(
            '/<img\b([^>]*?)\balt="\s*title="([^"]*)""\s+title="\s*title="([^"]*)""/i',
            function ($m) { $title = $m[2] !== '' ? $m[2] : $m[3]; return '<img' . $m[1] . 'alt="' . $title . '" title="' . $title . '"'; },
            $html
        );
        $html = self::handleShortcodes($html, $widget);
        $html = self::addHeadingIds($html);
        $html = self::renderToc($html, $widget);
        $html = self::wrapTables($html);
        $html = self::wrapImages($html);
        $html = ExternalLink::processContentLinks($html);
        return $html;
    }

    private static function handleShortcodes($html, $widget = null)
    {
        // 记录本次调用前的保护条目数：恢复时只处理本次插入的条目，
        // 避免 [post]/[page] 等短代码触发嵌套解析（静态数组跨调用共享）时误清外层占位符
        $protectedStart = count(self::$protectedCode);

        $html = self::parseCodeBlock($html); $html = self::parseInlineCode($html); $html = self::parseReply($html, $widget); $html = self::parseButton($html);
        $html = self::parseProgress($html); $html = self::parseDownload($html);
        $html = self::parseGallery($html); $html = self::parseGithub($html);
        $html = self::parseBilibili($html);
        $html = self::parseMusic($html);
        $html = self::parseVideo($html);
        $html = self::parseLivePhoto($html);
        $html = self::parsePostCard($html); $html = self::parsePageCard($html);
        $html = self::parseTabs($html); $html = self::parseCollapse($html);
        $html = self::parseTimeline($html); $html = self::parseAlert($html);
        $html = self::parseToc($html);
        $html = self::parseOwo($html);
        // 恢复本次调用插入的代码块/行内代码占位符（其中的短代码不应被解析）
        if (count(self::$protectedCode) > $protectedStart) {
            // 倒序恢复：占位符可能嵌套（行内代码包裹代码块），外层后插入需先恢复
            $current = array_slice(self::$protectedCode, $protectedStart, null, true);
            foreach (array_reverse($current, true) as $codeId => $codeContent) {
                $html = str_replace('<!--' . $codeId . '-->', $codeContent, $html);
            }
            // 仅移除本次插入的条目；嵌套调用（如 [post]/[page] 卡片）时外层条目保留，由外层调用恢复
            self::$protectedCode = array_slice(self::$protectedCode, 0, $protectedStart, true);
        }
        return $html;
    }

    /** 代码块增强：为<pre><code>添加语言标签和复制按钮，并保护内容防止短代码被解析 */
    private static function parseCodeBlock(string $html): string
    {
        if (stripos($html, '<pre>') === false) return $html;
        return preg_replace_callback('#<pre><code([^>]*)>(.*?)</code></pre>#is', function ($matches) {
            $attrs = $matches[1]; $code = $matches[2]; $lang = '';
            if (preg_match('/\bclass=["\'](?:lang-)?([a-z0-9+#._-]+)["\']/i', $attrs, $langMatch)) $lang = strtolower($langMatch[1]);
            $langLabel = $lang !== '' ? htmlspecialchars($lang, ENT_QUOTES, 'UTF-8') : 'text';
            // 用占位符替换代码内容，防止其中的短代码被后续解析器误处理
            $codeId = 'CODE_PROTECTED_' . (self::$counter++);
            self::$protectedCode[$codeId] = $code;
            return '<div class="code-block"><div class="code-block-header"><span class="code-block-lang">' . $langLabel . '</span>'
                . '<button class="code-block-copy" type="button" aria-label="复制代码">'
                . '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M7 6V3C7 2.44772 7.44772 2 8 2H20C20.5523 2 21 2.44772 21 3V17C21 17.5523 20.5523 18 20 18H17V21C17 21.5523 16.5523 22 16 22H4C3.44772 22 3 21.5523 3 21V7C3 6.44772 3.44772 6 4 6H7ZM5 8V20H15V8H5ZM17 16H19V4H9V6H16C16.5523 6 17 6.44772 17 7V16Z"></path></svg>'
                . '<span>复制</span></button></div><pre><code' . $attrs . '><!--' . $codeId . '--></code></pre></div>';
        }, $html);
    }

    /** 行内代码保护：防止 `<code>` 中的短代码被解析 */
    private static function parseInlineCode(string $html): string
    {
        if (stripos($html, '<code') === false) return $html;
        return preg_replace_callback('#<code([^>]*)>(.*?)</code>#is', function ($matches) {
            $codeId = 'INLINE_PROTECTED_' . (self::$counter++);
            self::$protectedCode[$codeId] = $matches[2];
            return '<code' . $matches[1] . '><!--' . $codeId . '--></code>';
        }, $html);
    }

    /** [reply] 回复可见：未满足条件时输出锁定占位，满足条件时输出正常内容 */
    private static function parseReply(string $html, $widget): string
    {
        if (stripos($html, '[reply') === false) {
            return $html;
        }
        $guard = 100;
        while ($guard-- > 0 && preg_match('#(<p>)?\[reply\b([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/reply\](<\/p>)?#i', $html, $matches)) {
            $inner = self::trimBr($matches[4]);
            // 短代码独占多段内容时，内部会残留外层段落的 </p><p>，清理后保持 DOM 配对
            if (!empty($matches[1]) && !empty($matches[6])) {
                $inner = preg_replace('#</p>#i', '', $inner, 1) ?? $inner;
                $lastP = strripos($inner, '<p>');
                if ($lastP !== false) {
                    $inner = substr($inner, 0, $lastP) . substr($inner, $lastP + 3);
                }
                $inner = trim($inner);
            }
            if (ReplyVisible::isLockedForContext($widget)) {
                $replacement = ReplyVisible::renderLocked($widget);
            } else {
                $replacement = '<div class="reply-visible" data-reply-visible>' . $inner . '</div>';
            }
            $html = self::replaceOnce($html, $matches[0], self::keepParagraph($matches, 1, 6, $replacement));
        }
        return $html;
    }

    /** [abutton]/[button] 短代码 */
    private static function parseButton($html): string
    {
        $html = preg_replace_callback('#(<p>)?\[abutton\b([^\]]*)\](.*?)\[/abutton\](</p>)?#is', function ($matches) {
            $attrs = self::parseAttributes($matches[2]); $inner = self::trimBr($matches[3]);
            $cls = self::buildButtonClass($attrs); $url = isset($attrs['url']) ? trim($attrs['url'], '`') : '#';
            return self::keepParagraph($matches, 1, 4, '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" class="' . $cls . '" role="button">' . $inner . '</a>');
        }, $html);
        $html = preg_replace_callback('#(<p>)?\[button\b([^\]]*)\](.*?)\[/button\](</p>)?#is', function ($matches) {
            $attrs = self::parseAttributes($matches[2]); $inner = self::trimBr($matches[3]);
            $cls = self::buildButtonClass($attrs);
            $onclick = isset($attrs['onclick']) ? htmlspecialchars($attrs['onclick'], ENT_QUOTES, 'UTF-8') : '';
            $onclickAttr = $onclick !== '' ? ' onclick="' . $onclick . '"' : '';
            return self::keepParagraph($matches, 1, 4, '<button type="button" class="' . $cls . '"' . $onclickAttr . '>' . $inner . '</button>');
        }, $html);
        return $html;
    }

    private static function buildButtonClass(array $attrs): string
    {
        $theme = in_array($attrs['theme'] ?? '', ['primary', 'secondary', 'ghost', 'danger'], true) ? $attrs['theme'] : 'primary';
        $cls = 'btn btn-' . $theme;
        if (isset($attrs['size']) && in_array($attrs['size'], ['sm', 'lg'], true)) $cls .= ' btn-' . $attrs['size'];
        return $cls;
    }

    /** [collapse] 折叠框 */
    private static function parseCollapse(string $html): string
    {
        while (true) {
            if (!preg_match('#(<p>)?\[collapse\b([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/collapse\](<\/p>)?#i', $html, $matches)) break;
            $attrs = self::parseAttributes($matches[2]); $inner = self::trimBr($matches[4]);
            $title = htmlspecialchars($attrs['title'] ?? '折叠', ENT_QUOTES, 'UTF-8');
            $isOpen = isset($attrs['open']); $openClass = $isOpen ? ' is-open' : ''; $expanded = $isOpen ? 'true' : 'false';
            $replacement = '<div class="collapse' . $openClass . '" data-collapse><div class="collapse-header" role="button" tabindex="0" aria-expanded="' . $expanded . '"><span class="collapse-title">' . $title . '</span><span class="collapse-chevron" aria-hidden="true"></span></div><div class="collapse-body">' . $inner . '</div></div>';
            $html = self::replaceOnce($html, $matches[0], self::keepParagraph($matches, 1, 6, $replacement));
        }
        return $html;
    }

    /** [tabs] 选项卡 */
    private static function parseTabs(string $html): string
    {
        while (true) {
            // 仅匹配最内层 [tabs]（内容中不含 [tabs]），从内向外替换以正确支持嵌套
            if (!preg_match('#(<p>)?\[tabs\b([^\]]*)\](<br\s*/?>)?((?:(?!\[tabs\b)[\s\S])*?)(<br\s*/?>)?\[\/tabs\](<\/p>)?#i', $html, $matches)) {
                break;
            }
            $inner = $matches[4]; $id = 'tabs-' . (self::$counter++);
            preg_match_all('#(<p>)?\[tab\s+([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/tab\](<\/p>)?#i', $inner, $tabMatches, PREG_SET_ORDER);
            if (empty($tabMatches)) { $html = self::replaceOnce($html, $matches[0], ''); continue; }
            // 先收集所有 tab，确定激活项：无显式 active 时默认激活第一个
            $tabsData = [];
            foreach ($tabMatches as $tab) {
                $tAttrs = self::parseAttributes($tab[2]);
                $tabsData[] = [
                    'title'   => htmlspecialchars($tAttrs['title'] ?? 'Tab', ENT_QUOTES, 'UTF-8'),
                    'content' => self::trimBr($tab[4]),
                    'active'  => isset($tAttrs['active']),
                ];
            }
            $activeIndex = -1;
            foreach ($tabsData as $i => $t) {
                if ($t['active']) { $activeIndex = $i; break; }
            }
            if ($activeIndex < 0) {
                $activeIndex = 0;
            }
            $navItems = []; $panels = [];
            foreach ($tabsData as $index => $t) {
                $active = ($index === $activeIndex); $tabId = $id . '-tab' . $index;
                $navClass = $active ? 'tab is-active' : 'tab'; $ariaSel = $active ? 'true' : 'false'; $tabIdx = $active ? '0' : '-1';
                $navItems[] = '<button type="button" role="tab" class="' . $navClass . '" data-tab="' . $tabId . '" aria-selected="' . $ariaSel . '" tabindex="' . $tabIdx . '" aria-controls="panel-' . $tabId . '">' . $t['title'] . '</button>';
                $panelClass = $active ? 'tabs-panel is-active' : 'tabs-panel';
                $panels[] = '<div class="' . $panelClass . '" data-panel="' . $tabId . '" id="panel-' . $tabId . '" role="tabpanel" aria-labelledby="tab-' . $tabId . '">' . $t['content'] . '</div>';
            }
            $replacement = '<div class="tabs" data-tabs><div class="tabs-nav" role="tablist" aria-label="选项卡">' . implode('', $navItems) . '</div>' . implode('', $panels) . '</div>';
            $html = self::replaceOnce($html, $matches[0], self::keepParagraph($matches, 1, 6, $replacement));
        }
        return $html;
    }

    /** [timeline] 时间线 */
    private static function parseTimeline(string $html): string
    {
        while (true) {
            if (!preg_match('#(<p>)?\[timeline\b([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/timeline\](<\/p>)?#i', $html, $matches)) break;
            $inner = $matches[4];
            preg_match_all('#(<p>)?\[event\s+([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/event\](<\/p>)?#i', $inner, $evMatches, PREG_SET_ORDER);
            if (empty($evMatches)) { $html = self::replaceOnce($html, $matches[0], ''); continue; }
            $items = [];
            foreach ($evMatches as $ev) {
                $eAttrs = self::parseAttributes($ev[2]); $eContent = self::trimBr($ev[4]);
                $date = htmlspecialchars($eAttrs['date'] ?? '', ENT_QUOTES, 'UTF-8');
                $title = htmlspecialchars($eAttrs['title'] ?? '', ENT_QUOTES, 'UTF-8');
                $items[] = '<li class="timeline-item"><span class="timeline-dot" aria-hidden="true"></span><div class="timeline-content">'
                    . ($date ? '<time class="timeline-time" datetime="' . $date . '">' . $date . '</time>' : '')
                    . ($title ? '<h4 class="timeline-title">' . $title . '</h4>' : '') . $eContent . '</div></li>';
            }
            $replacement = '<ol class="timeline">' . implode('', $items) . '</ol>';
            $html = self::replaceOnce($html, $matches[0], self::keepParagraph($matches, 1, 6, $replacement));
        }
        return $html;
    }

    /** [alert] 提示框 */
    private static function parseAlert(string $html): string
    {
        while (true) {
            if (!preg_match('#(<p>)?\[alert\b([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/alert\](<\/p>)?#i', $html, $matches)) break;
            $attrs = self::parseAttributes($matches[2]); $content = self::trimBr($matches[4]);
            $type = in_array($attrs['type'] ?? '', ['info', 'success', 'warning', 'danger'], true) ? $attrs['type'] : 'info';
            $title = htmlspecialchars($attrs['title'] ?? '', ENT_QUOTES, 'UTF-8');
            $icon = self::$alertIcons[$type]; $role = ($type === 'warning' || $type === 'danger') ? 'alert' : 'status';
            $titleHtml = $title !== '' ? '<p class="alert-title">' . $title . '</p>' : '';
            $replacement = '<div class="alert alert-' . $type . '" role="' . $role . '"><div class="alert-icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24">' . $icon . '</svg></div><div class="alert-body">' . $titleHtml . '<p class="alert-text">' . $content . '</p></div></div>';
            $html = self::replaceOnce($html, $matches[0], self::keepParagraph($matches, 1, 6, $replacement));
        }
        return $html;
    }

    /** [toc] 文章目录：仅输出占位，待标题 ID 生成后由 renderToc 填充 */
    private static function parseToc(string $html): string
    {
        if (stripos($html, '[toc]') === false) {
            return $html;
        }
        return preg_replace_callback('#(<p>)?\s*\[toc\]\s*(</p>)?#i', function ($matches) {
            return self::keepParagraph($matches, 1, 2, '<div class="post-toc-mount" data-xpro-toc-mount></div>');
        }, $html);
    }

    /** 将 [toc] 占位渲染为默认折叠的目录树 */
    private static function renderToc(string $html, $widget = null): string
    {
        $marker = '<div class="post-toc-mount" data-xpro-toc-mount></div>';
        if (strpos($html, $marker) === false) {
            return $html;
        }
        $isSingle = true;
        if (is_object($widget) && method_exists($widget, 'is')) {
            $isSingle = (bool) $widget->is('single') || (bool) $widget->is('post') || (bool) $widget->is('page');
        }
        if (!$isSingle) {
            return str_replace($marker, '', $html);
        }

        $headings = [];
        $scanHtml = preg_replace('#<ol class="timeline">.*?</ol>#is', '', $html) ?? $html;
        $scanHtml = str_replace($marker, '', $scanHtml);
        if (preg_match_all('/<h([1-6])([^>]*)>(.*?)<\/h\1>/is', $scanHtml, $headingMatches, PREG_SET_ORDER)) {
            foreach ($headingMatches as $heading) {
                if (preg_match('/\b(?:bili-card-title|timeline-title)\b/', $heading[2])) {
                    continue;
                }
                $text = trim(strip_tags($heading[3]));
                if ($text === '') {
                    continue;
                }
                if (preg_match('/\bid\s*=\s*["\']([^"\']+)["\']/i', $heading[2], $idMatch)) {
                    $id = $idMatch[1];
                } else {
                    $id = self::slugify($text);
                }
                if ($id === '') {
                    continue;
                }
                /* 目录最多三级：h1/h2 为第一级，h3 为第二级，h4~h6 统一归为最后一级 */
                $level = (int) $heading[1];
                $level = $level <= 2 ? 2 : min($level, 4);
                $headings[] = ['level' => $level, 'id' => $id, 'text' => $text];
            }
        }
        if (empty($headings)) {
            return str_replace($marker, '', $html);
        }

        $root = new \stdClass();
        $root->level = 0;
        $root->children = [];
        $stack = [$root];
        foreach ($headings as $heading) {
            while (count($stack) > 1 && end($stack)->level >= $heading['level']) {
                array_pop($stack);
            }
            $node = new \stdClass();
            $node->level = $heading['level'];
            $node->id = $heading['id'];
            $node->text = $heading['text'];
            $node->children = [];
            $parent = end($stack);
            $parent->children[] = $node;
            $stack[] = $node;
        }

        $renderList = null;
        $renderList = static function (array $nodes) use (&$renderList): string {
            $out = '<ol class="post-toc-list">';
            foreach ($nodes as $node) {
                $out .= '<li class="post-toc-item post-toc-level-' . (int) $node->level . '">';
                $out .= '<a class="post-toc-link" href="#' . htmlspecialchars($node->id, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($node->text, ENT_QUOTES, 'UTF-8') . '</a>';
                if (!empty($node->children)) {
                    $out .= $renderList($node->children);
                }
                $out .= '</li>';
            }
            return $out . '</ol>';
        };

        $tocHtml = '<details class="post-toc" data-post-toc>'
            . '<summary class="post-toc-head">'
            . '<span class="post-toc-title"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M8 4H21V6H8V4ZM4.5 6.5C3.67157 6.5 3 5.82843 3 5C3 4.17157 3.67157 3.5 4.5 3.5C5.32843 3.5 6 4.17157 6 5C6 5.82843 5.32843 6.5 4.5 6.5ZM4.5 13.5C3.67157 13.5 3 12.8284 3 12C3 11.1716 3.67157 10.5 4.5 10.5C5.32843 10.5 6 11.1716 6 12C6 12.8284 5.32843 13.5 4.5 13.5ZM4.5 20.5C3.67157 20.5 3 19.8284 3 19C3 18.1716 3.67157 17.5 4.5 17.5C5.32843 17.5 6 18.1716 6 19C6 19.8284 5.32843 20.5 4.5 20.5ZM8 11H21V13H8V11ZM8 18H21V20H8V18Z"></path></svg>文章目录</span>'
            . '<span class="post-toc-toggle" aria-hidden="true"><span class="post-toc-toggle-show">[显示]</span><span class="post-toc-toggle-hide">[收起]</span></span>'
            . '</summary>'
            . '<nav class="post-toc-body" aria-label="文章目录">' . $renderList($root->children) . '</nav>'
            . '</details>';

        return str_replace($marker, $tocHtml, $html);
    }

    /** owo 表情短代码：::(系列:名称) 输出内联表情图片，不参与图片灯箱 */
    private static function parseOwo(string $html): string
    {
        if (strpos($html, '::(') === false) {
            return $html;
        }
        return AjaxComment::parseOwoShortcodes($html, 'comment-owo no-fancybox');
    }

    /** [progress] 进度条 */
    private static function parseProgress(string $html): string
    {
        return preg_replace_callback('#(<p>)?\[progress\s+([^\]]*)\](<\/p>)?#i', function ($matches) {
            $attrs = self::parseAttributes($matches[2]); $label = htmlspecialchars($attrs['label'] ?? '', ENT_QUOTES, 'UTF-8');
            $value = (int) ($attrs['value'] ?? 0); $value = max(0, min(100, $value));
            $color = in_array($attrs['color'] ?? '', ['success', 'warning', 'danger'], true) ? ' is-' . $attrs['color'] : '';
            return self::keepParagraph($matches, 1, 3, '<div class="progress-row"><span class="progress-row-label">' . $label . '</span><progress class="progress' . $color . '" value="' . $value . '" max="100"></progress><span class="progress-row-value">' . $value . '%</span></div>');
        }, $html);
    }

    /** Live Photo 音量按钮图标（有声 / 静音） */
    private const LIVEPHOTO_VOLUME_ON_ICON = '<path d="M3 9v6h4l5 5V4L7 9H3zm13.5 3c0-1.77-1.02-3.29-2.5-4.03v8.05c1.48-.73 2.5-2.25 2.5-4.02zM14 3.23v2.06c2.89.86 5 3.54 5 6.71s-2.11 5.85-5 6.71v2.06c4.01-.91 7-4.49 7-8.77s-2.99-7.86-7-8.77z"/>';
    private const LIVEPHOTO_VOLUME_OFF_ICON = '<path d="M16.5 12c0-1.77-1.02-3.29-2.5-4.03v2.21l2.45 2.45c.03-.2.05-.41.05-.63zm2.5 0c0 .94-.2 1.82-.54 2.64l1.51 1.51C20.63 14.91 21 13.5 21 12c0-4.28-2.99-7.86-7-8.77v2.06c2.89.86 5 3.54 5 6.71zM4.27 3L3 4.27 7.73 9H3v6h4l5 5v-6.73l4.25 4.25c-.67.52-1.42.93-2.25 1.18v2.06c1.38-.31 2.63-.95 3.69-1.81L19.73 21 21 19.73l-9-9L4.27 3zM12 4L9.91 6.09 12 8.18V4z"/>';
    /** Live Photo 徽章图标（与 Apple LivePhotosKit 原生徽章保持一致：点状圆环 + 播放三角 + 播放进度环） */
    private const LIVEPHOTO_BADGE_ICON = '<span class="livephoto-badge-icon" aria-hidden="true"><svg viewBox="0 0 20 20" aria-hidden="true"><circle class="livephoto-badge-track" cx="10" cy="10" r="8.5"/><circle class="livephoto-badge-progress" cx="10" cy="10" r="8.5" pathLength="100" transform="rotate(-90 10 10)"/><path class="livephoto-badge-play" d="M8.1 6.3L14.1 10L8.1 13.7Z"/></svg></span>';

    /** [livephoto] Live Photo 短代码（Apple Live Photo / Android Motion Photo） */
    private static function parseLivePhoto(string $html): string
    {
        if (stripos($html, '[livephoto') === false) {
            return $html;
        }
        return preg_replace_callback('#(<p>)?\[livephoto\b([^\]]*)\](?:\[/livephoto\])?(</p>)?#i', function ($matches) {
            $attrs = self::parseAttributes($matches[2]);
            $item = self::buildLivePhotoHtml($attrs);
            if ($item === '') {
                return $matches[0];
            }
            return self::keepParagraph($matches, 1, 3, $item);
        }, $html);
    }

    /**
     * 构建单个 Live Photo 容器 HTML
     * - 同时提供 photo 与 video：Apple Live Photo，由 LivePhotosKit 增强为播放器
     * - 仅提供 photo：Android Motion Photo，由前端从图片字节中提取内嵌视频播放
     */
    private static function buildLivePhotoHtml(array $attrs): string
    {
        $decode = static function (string $value): string {
            return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        };
        $photo = $decode((string) ($attrs['photo'] ?? ($attrs['src'] ?? '')));
        if ($photo === '') {
            return '';
        }
        $video = $decode((string) ($attrs['video'] ?? ''));
        $ratio = $decode((string) ($attrs['ratio'] ?? ($attrs['ar'] ?? '')));
        $ratioCss = '';
        if ($ratio !== '' && preg_match('#^\s*(\d+(?:\.\d+)?)\s*/\s*(\d+(?:\.\d+)?)\s*$#', $ratio, $ratioMatch)) {
            $ratioCss = $ratioMatch[1] . ' / ' . $ratioMatch[2];
        }
        $alt = $decode((string) ($attrs['alt'] ?? ''));
        if ($alt === '') {
            $alt = 'Live Photo';
        }
        $photoEsc = htmlspecialchars($photo, ENT_QUOTES, 'UTF-8');
        $altEsc = htmlspecialchars($alt, ENT_QUOTES, 'UTF-8');
        if ($video !== '') {
            $videoEsc = htmlspecialchars($video, ENT_QUOTES, 'UTF-8');
            $ratioStyle = ' style="aspect-ratio:' . ($ratioCss !== '' ? $ratioCss : '4 / 3') . ';"';
            return '<div class="livephoto-player"' . $ratioStyle . ' data-live-photo data-livephoto-type="apple" data-photo-src="' . $photoEsc . '" data-video-src="' . $videoEsc . '" data-caption="' . $altEsc . '">'
                . '<img class="livephoto-fallback no-fancybox" src="' . $photoEsc . '" alt="' . $altEsc . '" loading="lazy">'
                . '</div>';
        }
        $ratioStyle = $ratioCss !== '' ? ' style="aspect-ratio:' . $ratioCss . ';"' : '';
        $lockedClass = $ratioCss !== '' ? ' has-ratio' : '';
        return '<div class="livephoto-motion' . $lockedClass . '" data-live-photo-motion data-livephoto-type="motion" data-src="' . $photoEsc . '" data-caption="' . $altEsc . '"' . $ratioStyle . '>'
            . '<img class="livephoto-photo no-fancybox" src="' . $photoEsc . '" alt="' . $altEsc . '" loading="lazy">'
            . '<video class="livephoto-video no-fancybox" muted playsinline preload="none"></video>'
            . '<span class="livephoto-tools">'
            . '<span class="livephoto-badge" aria-hidden="true">' . self::LIVEPHOTO_BADGE_ICON . '<span class="livephoto-badge-text">LIVE</span></span>'
            . '<button type="button" class="livephoto-mute is-muted" aria-label="切换声音" aria-pressed="true" title="切换声音">'
            . '<svg class="icon icon-volume-on" aria-hidden="true" viewBox="0 0 24 24">' . self::LIVEPHOTO_VOLUME_ON_ICON . '</svg>'
            . '<svg class="icon icon-volume-off" aria-hidden="true" viewBox="0 0 24 24">' . self::LIVEPHOTO_VOLUME_OFF_ICON . '</svg>'
            . '</button></span></div>';
    }

    /** [gallery] 图片网格/相册（支持内嵌 [livephoto] 短代码） */
    private static function parseGallery(string $html): string
    {
        return preg_replace_callback('#(<p>)?\[gallery\b([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/gallery\](<\/p>)?#i', function ($matches) {
            $attrs = self::parseAttributes($matches[2]); $content = $matches[4];
            $colsRaw = $attrs['cols'] ?? '3';
            $cols = in_array($colsRaw, ['2', '3', '4'], true) ? $colsRaw : '3';
            $visible = isset($attrs['visible']) ? (int) $attrs['visible'] : null; $gid = 'gallery-' . (self::$counter++);
            $arStyle = '';
            if (isset($attrs['ar']) && preg_match('#^\s*(\d+(?:\.\d+)?)\s*/\s*(\d+(?:\.\d+)?)\s*$#', (string) $attrs['ar'], $arM))
                $arStyle = ' style="aspect-ratio:' . $arM[1] . ' / ' . $arM[2] . ';"';
            $images = [];
            // 按出现顺序收集图片与 Live Photo 短代码，使二者在同一网格/相册中混排
            if (preg_match_all('#\[livephoto\b([^\]]*)\](?:\[/livephoto\])?|<img\b[^>]*>#i', $content, $tokens, PREG_SET_ORDER)) {
                foreach ($tokens as $token) {
                    $raw = $token[0];
                    if (stripos($raw, '[livephoto') === 0) {
                        $itemAttrs = self::parseAttributes($token[1] ?? '');
                        $itemHtml = self::buildLivePhotoHtml($itemAttrs);
                        if ($itemHtml === '') {
                            continue;
                        }
                        $images[] = ['type' => 'live', 'html' => $itemHtml, 'src' => '', 'alt' => ''];
                        continue;
                    }
                    if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $raw, $srcMatch)) {
                        continue;
                    }
                    $alt = '';
                    if (preg_match('/\balt=["\']([^"\']*)["\']/i', $raw, $altMatch)) {
                        $alt = $altMatch[1];
                    }
                    if ($alt === '' && preg_match('/\btitle=["\']([^"\']*)["\']/i', $raw, $titleMatch)) {
                        $alt = $titleMatch[1];
                    }
                    $images[] = ['type' => 'image', 'src' => $srcMatch[1], 'alt' => $alt];
                }
            }
            $total = count($images); if ($total === 0) return '';
            $isAlbum = ($visible !== null && $visible > 0 && $visible < $total); $items = []; $remaining = $isAlbum ? ($total - $visible) : 0;
            foreach ($images as $i => $img) {
                $isOverlay = $isAlbum && $i === $visible - 1;
                $isHidden = $isAlbum && $i >= $visible;
                if ($img['type'] === 'live') {
                    $cls = 'gallery-live' . ($isOverlay ? ' is-overlay' : '') . ($isHidden ? ' is-hidden' : '');
                    $liveAttrs = $isOverlay ? ' data-count="+' . $remaining . '" aria-label="共 ' . $total . ' 张图片，点击查看全部"' : ($isHidden ? ' aria-hidden="true"' : '');
                    $items[] = '<div class="' . $cls . '"' . $liveAttrs . $arStyle . '>' . $img['html'] . '</div>';
                    continue;
                }
                $escUrl = htmlspecialchars($img['src'], ENT_QUOTES, 'UTF-8');
                $caption = $img['alt'] !== '' ? $img['alt'] : ('图片 ' . ($i + 1));
                $escCap = htmlspecialchars($caption, ENT_QUOTES, 'UTF-8'); $extraAttrs = '';
                if ($isAlbum) {
                    if ($i < $visible - 1) { } elseif ($i === $visible - 1) {
                        $extraAttrs = ' class="is-overlay" data-count="+' . $remaining . '" aria-label="共 ' . $total . ' 张图片，点击查看全部"';
                    } else { $extraAttrs = ' class="is-hidden" aria-hidden="true"'; }
                }
                $items[] = '<a href="' . $escUrl . '" data-fancybox="' . $gid . '" data-type="image" data-caption="' . $escCap . '"' . $extraAttrs . $arStyle . '><figure><img src="' . $escUrl . '" alt="' . $escCap . '" loading="lazy"><figcaption>' . $escCap . '</figcaption></figure></a>';
            }
            $label = $isAlbum ? ' aria-label="相册，共 ' . $total . ' 张"' : ''; $visibleAttr = ($isAlbum) ? ' data-visible="' . $visible . '"' : '';
            return self::keepParagraph($matches, 1, 6, '<div class="gallery cols-' . $cols . '"' . $visibleAttr . $label . '>' . implode('', $items) . '</div>');
        }, $html);
    }

    /** [download] 下载卡片 */
    private static function parseDownload(string $html): string
    {
        return preg_replace_callback('#(<p>)?\[download\s+([^\]]*)\](<\/p>)?#i', function ($matches) {
            $attrs = self::parseAttributes($matches[2]);
            $name = htmlspecialchars($attrs['name'] ?? '文件', ENT_QUOTES, 'UTF-8');
            $size = htmlspecialchars($attrs['size'] ?? '', ENT_QUOTES, 'UTF-8');
            $url = htmlspecialchars($attrs['url'] ?? '#', ENT_QUOTES, 'UTF-8');
            $code = htmlspecialchars($attrs['code'] ?? '', ENT_QUOTES, 'UTF-8');
            $source = htmlspecialchars($attrs['source'] ?? '网盘', ENT_QUOTES, 'UTF-8');
            $codeHtml = $code !== '' ? '<span class="download-card-tag">提取码: ' . $code . '</span>' : '';
            $copyBtnHtml = $code !== '' ? '<button class="download-card-btn copy-btn" type="button" data-copy="' . $code . '" aria-label="复制提取码 ' . $code . '"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M7 6V3C7 2.44772 7.44772 2 8 2H20C20.5523 2 21 2.44772 21 3V17C21 17.5523 20.5523 18 20 18H17V21C17 21.5523 16.5523 22 16 22H4C3.44772 22 3 21.5523 3 21V7C3 6.44772 3.44772 6 4 6H7ZM5 8V20H15V8H5ZM17 16H19V4H9V6H16C16.5523 6 17 6.44772 17 7V16Z"/></svg></button>' : '';
            return self::keepParagraph($matches, 1, 3, '<div class="download-card"><div class="download-card-icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24"><path d="M3 19H21V21H3V19ZM13 13.1716L17.9497 8.22168L19.3639 9.63589L12 17L4.63614 9.63589L6.05025 8.22168L11 13.1716V1H13V13.1716Z"/></svg></div>'
                . '<div class="download-card-body"><div class="download-card-meta"><span class="download-card-name">' . $name . '</span>'
                . ($size !== '' ? '<span class="download-card-size">' . $size . '</span>' : '') . '</div>'
                . '<div class="download-card-source"><span class="download-card-tag">' . $source . '</span>' . $codeHtml . '</div></div>'
                . '<div class="download-card-actions">' . $copyBtnHtml
                . '<a href="' . $url . '" class="download-card-btn primary" target="_blank" rel="noopener noreferrer" aria-label="下载">'
                . '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M3 19H21V21H3V19ZM13 13.1716L17.9497 8.22168L19.3639 9.63589L12 17L4.63614 9.63589L6.05025 8.22168L11 13.1716V1H13V13.1716Z"/></svg></a></div></div>');
        }, $html);
    }

    /** [github] 项目卡片 */
    private static function parseGithub(string $html): string
    {
        return preg_replace_callback('#(<p>)?\[github\s+repo\s*=\s*"([^"]+)"\](<\/p>)?#i', function ($matches) {
            $repo = htmlspecialchars(trim($matches[2]), ENT_QUOTES, 'UTF-8');
            if (!str_contains($repo, '/')) return self::keepParagraph($matches, 1, 3, '<div class="github-card" style="border-color:var(--error);"><p class="github-card-desc">GitHub 仓库格式错误，应为 owner/repo</p></div>');
            $cacheData = self::getGithubCache($repo);
            if ($cacheData !== null) return self::keepParagraph($matches, 1, 3, self::buildGithubCardHtml($repo, $cacheData, true));
            return self::keepParagraph($matches, 1, 3, self::buildGithubCardSkeleton($repo));
        }, $html);
    }

    /** 读取 GitHub 缓存 */
    private static function getGithubCache(string $repo): ?array
    {
        $cacheDir = __DIR__ . '/cache/github'; $key = 'github_repo_' . $repo;
        $file = $cacheDir . '/' . md5($key) . '.json'; $metaFile = $cacheDir . '/' . md5($key) . '.meta';
        if (!is_dir($cacheDir) || !is_file($file) || !is_file($metaFile)) return null;
        $meta = json_decode(file_get_contents($metaFile), true);
        if (!is_array($meta) || ($meta['expires_at'] ?? 0) <= time()) return null;
        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    /** 构建 GitHub 完整卡片 */
    private static function buildGithubCardHtml(string $repo, array $data, bool $cached): string
    {
        $url = 'https://github.com/' . $repo;
        $name = htmlspecialchars($data['name'] ?? '', ENT_QUOTES, 'UTF-8');
        $owner = htmlspecialchars($data['owner'] ?? '', ENT_QUOTES, 'UTF-8');
        $desc = htmlspecialchars($data['description'] ?? '', ENT_QUOTES, 'UTF-8');
        $stars = self::formatGithubNumber((int) ($data['stargazers_count'] ?? 0));
        $forks = self::formatGithubNumber((int) ($data['forks_count'] ?? 0));
        $lang = htmlspecialchars($data['language'] ?? '', ENT_QUOTES, 'UTF-8');
        $langColor = self::getLangColor($data['language'] ?? '');
        $cachedAttr = $cached ? ' data-cached="true"' : '';
        $langHtml = $lang !== '' ? '<div class="github-card-lang"><span class="github-card-lang-dot" style="--lang-color:' . $langColor . '"></span><span class="github-card-lang-name">' . $lang . '</span></div>' : '';
        // 使用 div 而非 a：卡片内含块级元素，<a> 包裹 <div> 会被浏览器强制拆开导致 DOM 错乱
        return '<div class="github-card"' . $cachedAttr . ' data-repo="' . $repo . '" data-href="' . $url . '" role="link" tabindex="0">'
            . '<div class="github-card-header"><svg class="github-card-logo" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 2C6.477 2 2 6.477 2 12c0 4.42 2.87 8.17 6.84 9.5.5.08.66-.23.66-.5v-1.69c-2.77.6-3.36-1.34-3.36-1.34-.46-1.16-1.11-1.47-1.11-1.47-.91-.62.07-.6.07-.6 1 .07 1.53 1.03 1.53 1.03.87 1.52 2.34 1.07 2.91.83.09-.65.35-1.09.63-1.34-2.22-.25-4.55-1.11-4.55-4.92 0-1.11.38-2 1.03-2.71-.1-.25-.45-1.29.1-2.64 0 0 .84-.27 2.75 1.02.79-.22 1.65-.33 2.5-.33.85 0 1.71.11 2.5.33 1.91-1.29 2.75-1.02 2.75-1.02.55 1.35.2 2.39.1 2.64.65.71 1.03 1.6 1.03 2.71 0 3.82-2.34 4.66-4.57 4.91.36.31.69.92.69 1.85V21c0 .27.16.59.67.5C19.14 20.16 22 16.42 22 12A10 10 0 0012 2z"/></svg>'
            . '<div class="github-card-repo"><span class="github-card-owner">' . $owner . '</span><span class="github-card-sep">/</span><span class="github-card-name">' . $name . '</span></div></div>'
            . ($desc !== '' ? '<p class="github-card-desc">' . $desc . '</p>' : '<p class="github-card-desc"></p>') . $langHtml
            . '<div class="github-card-stats">'
            . '<span class="github-card-stat" aria-label="Stars"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg><span class="github-card-stat-num" data-stat="stars">' . $stars . '</span></span>'
            . '<span class="github-card-stat" aria-label="Forks"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M9 6C9 7.30622 8.16519 8.41746 7 8.82929V9C7 10.1046 7.89543 11 9 11H15C16.1046 11 17 10.1046 17 9V8.82929C15.8348 8.41746 15 7.30622 15 6C15 4.34315 16.3431 3 18 3C19.6569 3 21 4.34315 21 6C21 7.30622 20.1652 8.41746 19 8.82929V9C19 11.2091 17.2091 13 15 13H13V15.1707C14.1652 15.5825 15 16.6938 15 18C15 19.6569 13.6569 21 12 21C10.3431 21 9 19.6569 9 18C9 16.6938 9.83481 15.5825 11 15.1707V13H9C6.79086 13 5 11.2091 5 9V8.82929C3.83481 8.41746 3 7.30622 3 6C3 4.34315 4.34315 3 6 3C7.65685 3 9 4.34315 9 6Z"/></svg><span class="github-card-stat-num" data-stat="forks">' . $forks . '</span></span></div></div>';
    }

    /** 构建 GitHub 骨架卡片 */
    private static function buildGithubCardSkeleton(string $repo): string
    {
        $url = 'https://github.com/' . $repo;
        return '<div class="github-card" data-repo="' . $repo . '" data-href="' . $url . '" role="link" tabindex="0">'
            . '<div class="github-card-header"><svg class="github-card-logo" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 2C6.477 2 2 6.477 2 12c0 4.42 2.87 8.17 6.84 9.5.5.08.66-.23.66-.5v-1.69c-2.77.6-3.36-1.34-3.36-1.34-.46-1.16-1.11-1.47-1.11-1.47-.91-.62.07-.6.07-.6 1 .07 1.53 1.03 1.53 1.03.87 1.52 2.34 1.07 2.91.83.09-.65.35-1.09.63-1.34-2.22-.25-4.55-1.11-4.55-4.92 0-1.11.38-2 1.03-2.71-.1-.25-.45-1.29.1-2.64 0 0 .84-.27 2.75 1.02.79-.22 1.65-.33 2.5-.33.85 0 1.71.11 2.5.33 1.91-1.29 2.75-1.02 2.75-1.02.55 1.35.2 2.39.1 2.64.65.71 1.03 1.6 1.03 2.71 0 3.82-2.34 4.66-4.57 4.91.36.31.69.92.69 1.85V21c0 .27.16.59.67.5C19.14 20.16 22 16.42 22 12A10 10 0 0012 2z"/></svg>'
            . '<div class="github-card-repo"><span class="github-card-owner"></span><span class="github-card-sep">/</span><span class="github-card-name"></span></div></div>'
            . '<p class="github-card-desc"></p>'
            . '<div class="github-card-lang"><span class="github-card-lang-dot" style="--lang-color:#4F5D95;"></span><span class="github-card-lang-name"></span></div>'
            . '<div class="github-card-stats">'
            . '<span class="github-card-stat" aria-label="Stars"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/></svg><span class="github-card-stat-num" data-stat="stars">--</span></span>'
            . '<span class="github-card-stat" aria-label="Forks"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M9 6C9 7.30622 8.16519 8.41746 7 8.82929V9C7 10.1046 7.89543 11 9 11H15C16.1046 11 17 10.1046 17 9V8.82929C15.8348 8.41746 15 7.30622 15 6C15 4.34315 16.3431 3 18 3C19.6569 3 21 4.34315 21 6C21 7.30622 20.1652 8.41746 19 8.82929V9C19 11.2091 17.2091 13 15 13H13V15.1707C14.1652 15.5825 15 16.6938 15 18C15 19.6569 13.6569 21 12 21C10.3431 21 9 19.6569 9 18C9 16.6938 9.83481 15.5825 11 15.1707V13H9C6.79086 13 5 11.2091 5 9V8.82929C3.83481 8.41746 3 7.30622 3 6C3 4.34315 4.34315 3 6 3C7.65685 3 9 4.34315 9 6Z"/></svg><span class="github-card-stat-num" data-stat="forks">--</span></span></div></div>';
    }

    /** 格式化 GitHub 数字 */
    private static function formatGithubNumber(int $n): string { if ($n >= 1000) return round($n / 1000, 1) . 'k'; return (string) $n; }

    /** 语言颜色映射 */
    private static function getLangColor(string $lang): string
    {
        $map = ['JavaScript'=>'#f1e05a','TypeScript'=>'#3178c6','HTML'=>'#e34c26','CSS'=>'#563d7c','PHP'=>'#4F5D95','Python'=>'#3572A5','Java'=>'#b07219','Go'=>'#00ADD8','Rust'=>'#dea584','Ruby'=>'#701516','C'=>'#555555','C++'=>'#f34b7d','C#'=>'#178600','Swift'=>'#ffac45','Kotlin'=>'#A97BFF','Vue'=>'#41b883','Shell'=>'#89e051'];
        return $map[$lang] ?? '#4F5D95';
    }

    /** [bilibili] 卡片 */
    private static function parseBilibili(string $html): string
    {
        return preg_replace_callback('#(<p>)?\[bilibili\s+([^\]]*)\](<\/p>)?#i', function ($matches) {
            $attrs = self::parseAttributes($matches[2]);
            if (!empty($attrs['bv'])) {
                $bvid = htmlspecialchars(trim($attrs['bv']), ENT_QUOTES, 'UTF-8');
                $href = 'https://www.bilibili.com/video/' . $bvid; $attrStr = ' data-bvid="' . $bvid . '"';
                $cacheData = self::getBiliCache('bili_video_bv_' . $bvid);
                if ($cacheData !== null) return self::keepParagraph($matches, 1, 3, self::buildBiliCardHtml($bvid, $href, $attrStr, $cacheData, true));
                return self::keepParagraph($matches, 1, 3, self::buildBiliCardSkeleton($bvid, $href, $attrStr));
            } elseif (!empty($attrs['aid'])) {
                $aid = htmlspecialchars(trim($attrs['aid']), ENT_QUOTES, 'UTF-8');
                $href = 'https://www.bilibili.com/video/av' . $aid; $attrStr = ' data-aid="' . $aid . '"';
                $cacheData = self::getBiliCache('bili_video_av_' . $aid);
                if ($cacheData !== null) return self::keepParagraph($matches, 1, 3, self::buildBiliCardHtml('', $href, $attrStr, $cacheData, true));
                return self::keepParagraph($matches, 1, 3, self::buildBiliCardSkeleton('', $href, $attrStr));
            }
            return self::keepParagraph($matches, 1, 3, '<div class="bili-card" style="border-color:var(--error);"><p class="bili-card-desc">B站卡片需要指定 bv 或 aid 参数</p></div>');
        }, $html);
    }

    /** B站缓存 */
    private static function getBiliCache(string $cacheKey): ?array
    {
        $cacheDir = __DIR__ . '/cache/bilibili';
        $file = $cacheDir . '/' . md5($cacheKey) . '.json'; $metaFile = $cacheDir . '/' . md5($cacheKey) . '.meta';
        if (!is_dir($cacheDir) || !is_file($file) || !is_file($metaFile)) return null;
        $meta = json_decode(file_get_contents($metaFile), true);
        if (!is_array($meta) || ($meta['expires_at'] ?? 0) <= time()) return null;
        $data = json_decode(file_get_contents($file), true);
        return is_array($data) ? $data : null;
    }

    /** B站完整卡片 */
    private static function buildBiliCardHtml(string $bvid, string $href, string $attrStr, array $data, bool $cached): string
    {
        $cachedAttr = $cached ? ' data-cached="true"' : '';
        $title = htmlspecialchars($data['title'] ?? '', ENT_QUOTES, 'UTF-8');
        $desc = htmlspecialchars($data['desc'] ?? '', ENT_QUOTES, 'UTF-8');
        $pic = htmlspecialchars(str_replace('http://', 'https://', $data['pic'] ?? ''), ENT_QUOTES, 'UTF-8');
        $duration = isset($data['duration']) ? self::formatBiliDuration((int) $data['duration']) : '';
        $upName = htmlspecialchars($data['up_name'] ?? '', ENT_QUOTES, 'UTF-8');
        $upFace = htmlspecialchars(str_replace('http://', 'https://', $data['up_face'] ?? ''), ENT_QUOTES, 'UTF-8');
        $pubdate = isset($data['pubdate']) ? self::formatBiliDate((int) $data['pubdate']) : '';
        $view = self::formatBiliCount((int) ($data['view'] ?? 0)); $danmaku = self::formatBiliCount((int) ($data['danmaku'] ?? 0));
        $like = self::formatBiliCount((int) ($data['like'] ?? 0)); $coin = self::formatBiliCount((int) ($data['coin'] ?? 0));
        $coverImg = $pic ? '<img class="no-fancybox" alt="' . $title . '" loading="lazy" referrerpolicy="no-referrer" src="' . $pic . '">' : '<img alt="" loading="lazy" referrerpolicy="no-referrer">';
        $upAvatar = $upFace ? '<img class="no-fancybox" alt="' . $upName . '" loading="lazy" referrerpolicy="no-referrer" src="' . $upFace . '">' : '<img alt="" loading="lazy" referrerpolicy="no-referrer">';
        $bs = '<svg class="icon" viewBox="0 0 24 24"><path d="M7.17157 2.75737L10.414 5.99948H13.585L16.8284 2.75737C17.219 2.36685 17.8521 2.36685 18.2426 2.75737C18.6332 3.1479 18.6332 3.78106 18.2426 4.17158L16.414 5.99948L18.5 6.00001C20.433 6.00001 22 7.56701 22 9.50001V17.5C22 19.433 20.433 21 18.5 21H5.5C3.567 21 2 19.433 2 17.5V9.50001C2 7.56701 3.567 6.00001 5.5 6.00001L7.585 5.99948L5.75736 4.17158C5.36684 3.78106 5.36684 3.1479 5.75736 2.75737C6.14788 2.36685 6.78105 2.36685 7.17157 2.75737ZM18.5 8.00001H5.5C4.7203 8.00001 4.07955 8.5949 4.00687 9.35555L4 9.50001V17.5C4 18.2797 4.59489 18.9205 5.35554 18.9931L5.5 19H18.5C19.2797 19 19.9204 18.4051 19.9931 17.6445L20 17.5V9.50001C20 8.67158 19.3284 8.00001 18.5 8.00001ZM8 11C8.55228 11 9 11.4477 9 12V14C9 14.5523 8.55228 15 8 15C7.44772 15 7 14.5523 7 14V12C7 11.4477 7.44772 11 8 11ZM16 11C16.5523 11 17 11.4477 17 12V14C17 14.5523 16.5523 15 16 15C15.4477 15 15 14.5523 15 14V12C15 11.4477 15.4477 11 16 11Z" /></svg>';
        // 使用 div 而非 a：卡片内含块级元素，<a> 包裹 <div> 会被浏览器强制拆开导致 DOM 错乱
        return '<div class="bili-card"' . $cachedAttr . $attrStr . ' data-href="' . $href . '" role="link" tabindex="0" aria-label="哔哩哔哩视频：' . $title . '">'
            . '<div class="bili-card-cover">' . $coverImg
            . '<span class="bili-card-cover-play" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24"><path d="M12 22C6.477 22 2 17.523 2 12S6.477 2 12 2s10 4.477 10 10-4.477 10-10 10zm0-2a8 8 0 100-16 8 8 0 000 16zM10 8L16 12L10 16V8z"/></svg></span>'
            . '<span class="bili-card-source" aria-hidden="true">' . $bs . '哔哩哔哩</span>'
            . '<span class="bili-card-duration">' . $duration . '</span></div>'
            . '<div class="bili-card-body"><h4 class="bili-card-title">' . $title . '</h4>'
            . ($desc ? '<p class="bili-card-desc">' . $desc . '</p>' : '<p class="bili-card-desc"></p>')
            . '<div class="bili-card-up"><span class="bili-card-up-avatar">' . $upAvatar . '</span>'
            . '<span class="bili-card-up-name">' . $upName . '</span><span class="bili-card-up-time">' . $pubdate . '</span></div>'
            . '<div class="bili-card-stats">'
            . '<span class="bili-card-stat" aria-label="播放量"><svg class="icon" viewBox="0 0 24 24"><path d="M12 22C6.47715 22 2 17.5228 2 12C2 6.47715 6.47715 2 12 2C17.5228 2 22 6.47715 22 12C22 17.5228 17.5228 22 12 22ZM12 20C16.4183 20 20 16.4183 20 12C20 7.58172 16.4183 4 12 4C7.58172 4 4 7.58172 4 12C4 16.4183 7.58172 20 12 20ZM10.6219 8.41459L15.5008 11.6672C15.6846 11.7897 15.7343 12.0381 15.6117 12.2219C15.5824 12.2658 15.5447 12.3035 15.5008 12.3328L10.6219 15.5854C10.4381 15.708 10.1897 15.6583 10.0672 15.4745C10.0234 15.4088 10 15.3316 10 15.2526V8.74741C10 8.52649 10.1791 8.34741 10.4 8.34741C10.479 8.34741 10.5562 8.37078 10.6219 8.41459Z" /></svg><span class="bili-card-stat-num">' . $view . '</span></span>'
            . '<span class="bili-card-stat" aria-label="弹幕数"><svg class="icon" viewBox="0 0 24 24"><path d="M2 4h20v12H2V4zm2 2v8h16V6H4zm2 2h4v2H6V8zm6 0h4v2h-4V8zm-6 4h8v2H6v-2zm10 0h2v2h-2v-2zM2 18h20v2H2v-2z"/></svg><span class="bili-card-stat-num">' . $danmaku . '</span></span>'
            . '<span class="bili-card-stat" aria-label="点赞数"><svg class="icon" viewBox="0 0 24 24"><path d="M2 8.99997H5V21H2C1.44772 21 1 20.5523 1 20V9.99997C1 9.44769 1.44772 8.99997 2 8.99997ZM7.29289 7.70708L13.6934 1.30661C13.8693 1.13066 14.1479 1.11087 14.3469 1.26016L15.1995 1.8996C15.6842 2.26312 15.9026 2.88253 15.7531 3.46966L14.5998 7.99997H21C22.1046 7.99997 23 8.8954 23 9.99997V12.1043C23 12.3656 22.9488 12.6243 22.8494 12.8658L19.755 20.3807C19.6007 20.7554 19.2355 21 18.8303 21H8C7.44772 21 7 20.5523 7 20V8.41419C7 8.14897 7.10536 7.89462 7.29289 7.70708Z"/></svg><span class="bili-card-stat-num">' . $like . '</span></span>'
            . '<span class="bili-card-stat" aria-label="投币数"><svg class="icon" viewBox="0 0 26 26"><path fill-rule="evenodd" clip-rule="evenodd" d="M14.045 25.5454C7.69377 25.5454 2.54504 20.3967 2.54504 14.0454C2.54504 7.69413 7.69377 2.54541 14.045 2.54541C20.3963 2.54541 25.545 7.69413 25.545 14.0454C25.545 17.0954 24.3334 20.0205 22.1768 22.1771C20.0201 24.3338 17.095 25.5454 14.045 25.5454ZM9.66202 6.81624H18.2761C18.825 6.81624 19.27 7.22183 19.27 7.72216C19.27 8.22248 18.825 8.62807 18.2761 8.62807H14.95V10.2903C17.989 10.4444 20.3766 12.9487 20.3855 15.9916V17.1995C20.3854 17.6997 19.9799 18.1052 19.4796 18.1052C18.9793 18.1052 18.5738 17.6997 18.5737 17.1995V15.9916C18.5667 13.9478 16.9882 12.2535 14.95 12.1022V20.5574C14.95 21.0577 14.5444 21.4633 14.0441 21.4633C13.5437 21.4633 13.1382 21.0577 13.1382 20.5574V12.1022C11.1 12.2535 9.52148 13.9478 9.51448 15.9916V17.1995C9.5144 17.6997 9.10883 18.1052 8.60856 18.1052C8.1083 18.1052 7.70273 17.6997 7.70265 17.1995V15.9916C7.71158 12.9487 10.0992 10.4444 13.1382 10.2903V8.62807H9.66202C9.11309 8.62807 8.66809 8.22248 8.66809 7.72216C8.66809 7.22183 9.11309 6.81624 9.66202 6.81624Z" fill="currentColor"/></svg><span class="bili-card-stat-num">' . $coin . '</span></span>'
            . '</div></div></div>';
    }

    /** B站骨架卡片 */
    private static function buildBiliCardSkeleton(string $bvid, string $href, string $attrStr): string
    {
        $bs = '<svg class="icon" viewBox="0 0 24 24"><path d="M7.17157 2.75737L10.414 5.99948H13.585L16.8284 2.75737C17.219 2.36685 17.8521 2.36685 18.2426 2.75737C18.6332 3.1479 18.6332 3.78106 18.2426 4.17158L16.414 5.99948L18.5 6.00001C20.433 6.00001 22 7.56701 22 9.50001V17.5C22 19.433 20.433 21 18.5 21H5.5C3.567 21 2 19.433 2 17.5V9.50001C2 7.56701 3.567 6.00001 5.5 6.00001L7.585 5.99948L5.75736 4.17158C5.36684 3.78106 5.36684 3.1479 5.75736 2.75737C6.14788 2.36685 6.78105 2.36685 7.17157 2.75737ZM18.5 8.00001H5.5C4.7203 8.00001 4.07955 8.5949 4.00687 9.35555L4 9.50001V17.5C4 18.2797 4.59489 18.9205 5.35554 18.9931L5.5 19H18.5C19.2797 19 19.9204 18.4051 19.9931 17.6445L20 17.5V9.50001C20 8.67158 19.3284 8.00001 18.5 8.00001ZM8 11C8.55228 11 9 11.4477 9 12V14C9 14.5523 8.55228 15 8 15C7.44772 15 7 14.5523 7 14V12C7 11.4477 7.44772 11 8 11ZM16 11C16.5523 11 17 11.4477 17 12V14C17 14.5523 16.5523 15 16 15C15.4477 15 15 14.5523 15 14V12C15 11.4477 15.4477 11 16 11Z" /></svg>';
        return '<div class="bili-card"' . $attrStr . ' data-href="' . $href . '" role="link" tabindex="0" aria-label="哔哩哔哩视频">'
            . '<div class="bili-card-cover"><img class="no-fancybox" alt="" loading="lazy" referrerpolicy="no-referrer">'
            . '<span class="bili-card-cover-play" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24"><path d="M12 22C6.477 22 2 17.523 2 12S6.477 2 12 2s10 4.477 10 10-4.477 10-10 10zm0-2a8 8 0 100-16 8 8 0 000 16zM10 8L16 12L10 16V8z"/></svg></span>'
            . '<span class="bili-card-source" aria-hidden="true">' . $bs . '哔哩哔哩</span>'
            . '<span class="bili-card-duration"></span></div>'
            . '<div class="bili-card-body"><h4 class="bili-card-title"></h4><p class="bili-card-desc"></p>'
            . '<div class="bili-card-up"><span class="bili-card-up-avatar"><img class="no-fancybox" alt="" loading="lazy" referrerpolicy="no-referrer"></span>'
            . '<span class="bili-card-up-name"></span><span class="bili-card-up-time"></span></div>'
            . '<div class="bili-card-stats">'
            . '<span class="bili-card-stat" aria-label="播放量"><svg class="icon" viewBox="0 0 24 24"><path d="M12 22C6.47715 22 2 17.5228 2 12C2 6.47715 6.47715 2 12 2C17.5228 2 22 6.47715 22 12C22 17.5228 17.5228 22 12 22ZM12 20C16.4183 20 20 16.4183 20 12C20 7.58172 16.4183 4 12 4C7.58172 4 4 7.58172 4 12C4 16.4183 7.58172 20 12 20ZM10.6219 8.41459L15.5008 11.6672C15.6846 11.7897 15.7343 12.0381 15.6117 12.2219C15.5824 12.2658 15.5447 12.3035 15.5008 12.3328L10.6219 15.5854C10.4381 15.708 10.1897 15.6583 10.0672 15.4745C10.0234 15.4088 10 15.3316 10 15.2526V8.74741C10 8.52649 10.1791 8.34741 10.4 8.34741C10.479 8.34741 10.5562 8.37078 10.6219 8.41459Z" /></svg><span class="bili-card-stat-num"></span></span>'
            . '<span class="bili-card-stat" aria-label="弹幕数"><svg class="icon" viewBox="0 0 24 24"><path d="M2 4h20v12H2V4zm2 2v8h16V6H4zm2 2h4v2H6V8zm6 0h4v2h-4V8zm-6 4h8v2H6v-2zm10 0h2v2h-2v-2zM2 18h20v2H2v-2z"/></svg><span class="bili-card-stat-num"></span></span>'
            . '<span class="bili-card-stat" aria-label="点赞数"><svg class="icon" viewBox="0 0 24 24"><path d="M2 8.99997H5V21H2C1.44772 21 1 20.5523 1 20V9.99997C1 9.44769 1.44772 8.99997 2 8.99997ZM7.29289 7.70708L13.6934 1.30661C13.8693 1.13066 14.1479 1.11087 14.3469 1.26016L15.1995 1.8996C15.6842 2.26312 15.9026 2.88253 15.7531 3.46966L14.5998 7.99997H21C22.1046 7.99997 23 8.8954 23 9.99997V12.1043C23 12.3656 22.9488 12.6243 22.8494 12.8658L19.755 20.3807C19.6007 20.7554 19.2355 21 18.8303 21H8C7.44772 21 7 20.5523 7 20V8.41419C7 8.14897 7.10536 7.89462 7.29289 7.70708Z"/></svg><span class="bili-card-stat-num"></span></span>'
            . '<span class="bili-card-stat" aria-label="投币数"><svg class="icon" viewBox="0 0 26 26"><path fill-rule="evenodd" clip-rule="evenodd" d="M14.045 25.5454C7.69377 25.5454 2.54504 20.3967 2.54504 14.0454C2.54504 7.69413 7.69377 2.54541 14.045 2.54541C20.3963 2.54541 25.545 7.69413 25.545 14.0454C25.545 17.0954 24.3334 20.0205 22.1768 22.1771C20.0201 24.3338 17.095 25.5454 14.045 25.5454ZM9.66202 6.81624H18.2761C18.825 6.81624 19.27 7.22183 19.27 7.72216C19.27 8.22248 18.825 8.62807 18.2761 8.62807H14.95V10.2903C17.989 10.4444 20.3766 12.9487 20.3855 15.9916V17.1995C20.3854 17.6997 19.9799 18.1052 19.4796 18.1052C18.9793 18.1052 18.5738 17.6997 18.5737 17.1995V15.9916C18.5667 13.9478 16.9882 12.2535 14.95 12.1022V20.5574C14.95 21.0577 14.5444 21.4633 14.0441 21.4633C13.5437 21.4633 13.1382 21.0577 13.1382 20.5574V12.1022C11.1 12.2535 9.52148 13.9478 9.51448 15.9916V17.1995C9.5144 17.6997 9.10883 18.1052 8.60856 18.1052C8.1083 18.1052 7.70273 17.6997 7.70265 17.1995V15.9916C7.71158 12.9487 10.0992 10.4444 13.1382 10.2903V8.62807H9.66202C9.11309 8.62807 8.66809 8.22248 8.66809 7.72216C8.66809 7.22183 9.11309 6.81624 9.66202 6.81624Z" fill="currentColor"/></svg><span class="bili-card-stat-num"></span></span>'
            . '</div></div></div>';
    }

    private static function formatBiliDuration(int $seconds): string { $m = floor($seconds / 60); $s = $seconds % 60; return $m . ':' . str_pad((string) $s, 2, '0', STR_PAD_LEFT); }
    private static function formatBiliDate(int $timestamp): string { return date('Y-m-d', $timestamp); }
    private static function formatBiliCount(int $n): string { if ($n >= 10000) return round($n / 10000, 1) . '万'; return (string) $n; }

    /**
     * [music] 音乐卡片短代码
     *
     * 支持两种写法：
     *   1. 平台歌曲：[music wy="歌曲ID"] / [music tx="歌曲ID"] / [music kg="歌曲ID"]
     *   2. 手动音频：[music title="歌名" artist="歌手" url="/歌曲.mp3" pic="封面图.png"]
     */
    private static function parseMusic(string $html): string
    {
        if (stripos($html, '[music') === false) {
            return $html;
        }
        if (!preg_match_all('#(<p>)?\[music\b([^\]]*)\](<br\s*/?>)?(</p>)?#i', $html, $matches, PREG_SET_ORDER)) {
            return $html;
        }

        $lines = [];
        $lineIdx = [];
        foreach ($matches as $idx => $match) {
            $line = self::buildMusicLine(self::parseAttributes($match[2]));
            if ($line === null) {
                $lineIdx[$idx] = null;
                continue;
            }
            $lineIdx[$idx] = count($lines);
            $lines[] = $line;
        }

        $byKey = [];
        $manualItems = [];
        if (!empty($lines)) {
            self::ensureMusicParser();
            try {
                $parsed = MusicParserFactory::batchParseFromText($lines);
            } catch (\Throwable $e) {
                $parsed = [];
            }
            foreach ($parsed as $item) {
                if (($item['source'] ?? '') === 'manual') {
                    $manualItems[] = $item;
                } else {
                    $byKey[($item['source'] ?? '') . ':' . ($item['raw_id'] ?? '')] = $item;
                }
            }
        }

        $manualIdx = 0;
        foreach ($matches as $idx => $match) {
            $item = null;
            $li = $lineIdx[$idx] ?? null;
            if ($li !== null) {
                $info = MusicParserFactory::parseLine($lines[$li]);
                if ($info !== null && ($info['source'] ?? '') === 'manual') {
                    $item = $manualItems[$manualIdx++] ?? null;
                } elseif ($info !== null) {
                    $item = $byKey[($info['source'] ?? '') . ':' . ($info['raw_id'] ?? '')] ?? null;
                }
            }

            $card = ($item !== null && !empty($item['name']) && !empty($item['url']))
                ? self::buildMusicCard($item)
                : '<div class="music-card" style="border-color:var(--error);"><p class="music-card-desc">音乐卡片解析失败，请检查短代码参数或稍后重试</p></div>';
            $html = self::replaceOnce($html, $match[0], self::keepParagraph($match, 1, 4, $card));
        }
        return $html;
    }

    /** 根据属性构建 MusicParserFactory::parseLine 可识别的单行指令 */
    private static function buildMusicLine(array $attrs): ?string
    {
        $clean = static function ($value): string {
            return str_replace(['"', "'"], '', trim((string) $value));
        };

        if (isset($attrs['wy']) && $attrs['wy'] !== '') {
            return '[wy="' . $clean($attrs['wy']) . '"]';
        }
        if (isset($attrs['tx']) && $attrs['tx'] !== '') {
            return '[tx="' . $clean($attrs['tx']) . '"]';
        }
        if (isset($attrs['kg']) && $attrs['kg'] !== '') {
            return '[kg="' . $clean($attrs['kg']) . '"]';
        }

        $title = $clean($attrs['title'] ?? '');
        $url   = $clean($attrs['url'] ?? '');
        if ($title === '' || $url === '') {
            return null;
        }

        $parts = ['[title="' . $title . '"', 'url="' . $url . '"'];
        if (($attrs['artist'] ?? '') !== '') {
            $parts[] = 'artist="' . $clean($attrs['artist']) . '"';
        }
        if (($attrs['pic'] ?? '') !== '') {
            $parts[] = 'pic="' . $clean($attrs['pic']) . '"';
        }
        return implode(' ', $parts) . ']';
    }

    /** 加载并初始化音乐解析器（懒加载，仅当正文出现 [music] 时执行） */
    private static function ensureMusicParser(): void
    {
        if (self::$musicParserReady) {
            return;
        }
        if (!function_exists('curl_init')) {
            return;
        }
        require_once __DIR__ . '/MusicParser.php';
        if (!class_exists('MusicParserFactory', false)) {
            return;
        }
        MusicParserFactory::init(new FileCache(), new HttpClient());
        self::$musicParserReady = true;
    }

    /** 构建音乐卡片 */
    private static function buildMusicCard(array $item): string
    {
        $title  = htmlspecialchars((string) ($item['name'] ?? '未知歌曲'), ENT_QUOTES, 'UTF-8');
        $artist = htmlspecialchars((string) ($item['artist'] ?? '未知歌手'), ENT_QUOTES, 'UTF-8');
        $audio  = htmlspecialchars(self::resolveMusicUrl((string) ($item['url'] ?? '')), ENT_QUOTES, 'UTF-8');
        $pic    = htmlspecialchars(self::resolveMusicUrl((string) ($item['pic'] ?? '')), ENT_QUOTES, 'UTF-8');
        if ($pic === '') {
            $pic = htmlspecialchars(self::musicFallbackPic(), ENT_QUOTES, 'UTF-8');
        }
        // 平台歌曲记录来源与 ID，供前端链接过期时重新获取
        $source = (string) ($item['source'] ?? '');
        $rawId  = (string) ($item['raw_id'] ?? '');
        $refreshAttrs = ($source !== '' && $source !== 'manual' && $rawId !== '')
            ? ' data-source="' . htmlspecialchars($source, ENT_QUOTES, 'UTF-8') . '" data-id="' . htmlspecialchars($rawId, ENT_QUOTES, 'UTF-8') . '"'
            : '';

        return '<div class="music-card"' . $refreshAttrs . ' data-music-player data-audio="' . $audio . '">'
            . '<div class="music-card-cover">'
            . '<img class="no-fancybox" src="' . $pic . '" alt="' . $title . ' - ' . $artist . '" loading="lazy">'
            . '</div>'
            . '<div class="music-card-info">'
            . '<div class="music-card-head">'
            . '<div class="music-card-meta">'
            . '<p class="music-card-title">' . $title . '</p>'
            . '<p class="music-card-artist">' . $artist . '</p>'
            . '</div>'
            . '<button class="music-card-play" type="button" aria-label="播放">'
            . '<svg class="music-card-icon icon-play" aria-hidden="true" viewBox="0 0 24 24"><path d="M8 5.5V18.5L19 12L8 5.5ZM6 3.5V20.5L21 12L6 3.5Z"></path></svg>'
            . '<svg class="music-card-icon icon-pause" aria-hidden="true" viewBox="0 0 24 24"><path d="M6 4H10V20H6V4ZM14 4H18V20H14V4Z"></path></svg>'
            . '</button>'
            . '</div>'
            . '<div class="music-card-progress">'
            . '<span class="music-card-time music-card-current">00:00</span>'
            . '<div class="music-card-track" role="slider" aria-label="播放进度" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" tabindex="0">'
            . '<div class="music-card-fill"></div>'
            . '<div class="music-card-thumb" aria-hidden="true"></div>'
            . '</div>'
            . '<span class="music-card-time music-card-duration">0:00</span>'
            . '</div>'
            . '</div>'
            . '<audio preload="none" crossorigin="anonymous"></audio>'
            . '</div>';
    }

    /** 手动音频相对路径补全为站点绝对地址 */
    private static function resolveMusicUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || preg_match('#^(?:[a-z][a-z0-9+.\-]*:)?//#i', $url)) {
            return $url;
        }
        $siteUrl = self::musicSiteUrl();
        return $siteUrl !== '' ? rtrim($siteUrl, '/') . '/' . ltrim($url, '/') : $url;
    }

    /** 站点地址（懒获取并缓存） */
    private static function musicSiteUrl(): string
    {
        if (!array_key_exists('site', self::$musicUrlCache)) {
            $site = '';
            try {
                $options = \Typecho\Widget::widget('Widget_Options');
                $site = (string) ($options->siteUrl ?? '');
            } catch (\Throwable $e) {
                $site = '';
            }
            self::$musicUrlCache['site'] = $site;
        }
        return self::$musicUrlCache['site'];
    }

    /** 封面缺省图（默认占位图，未配置时使用主题 noscreen.png） */
    private static function musicFallbackPic(): string
    {
        return XPro::defaultPlaceholder();
    }

    /** 视频卡片图标 */
    private const VIDEO_ICON = '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M18 4l2 4h-3l-2-4h-2l2 4h-3l-2-4H8l2 4H7L5 4H4c-1.1 0-1.99.9-1.99 2L2 18c0 1.1.9 2 2 2h16c1.1 0 2-.9 2-2V4h-4z"></path></svg>';

    /** [video] H5 / iframe 视频卡片（多集、线路切换，资源按需加载，不自动播放） */
    private static function parseVideo(string $html): string
    {
        // 单标签写法：[video title="..." src="..." poster="..."]（先处理，避免与后续块的 [/video] 跨段落误匹配）
        $html = preg_replace_callback(
            '#(<p>)?\[video\b([^\]]*)\](<\/p>)?#i',
            function ($matches) {
                if (strpos($matches[2], '=') === false) {
                    return $matches[0];
                }
                $attrs = self::parseAttributes($matches[2]);
                if (trim($attrs['src'] ?? ($attrs['url'] ?? '')) === '') {
                    return $matches[0];
                }
                return self::keepParagraph($matches, 1, 3, self::buildVideoCard($attrs, ''));
            },
            $html
        );

        // 块级写法：[video ...]...[/video]，内部可嵌套 [route] 与 [episode]
        return preg_replace_callback(
            '#(<p>)?\[video\b([^\]]*)\](<br\s*/?>)?([\s\S]*?)(<br\s*/?>)?\[\/video\](<\/p>)?#i',
            function ($matches) {
                $attrs = self::parseAttributes($matches[2]);
                $inner = self::trimBr($matches[4]);
                $card = self::buildVideoCard($attrs, $inner);
                return $card !== '' ? self::keepParagraph($matches, 1, 6, $card) : $matches[0];
            },
            $html
        );
    }

    /** 解析线路内的 [episode] 列表（自闭合写法） */
    private static function parseVideoEpisodes(string $inner): array
    {
        $episodes = [];
        // [episode label="..." src="..." poster="..."]（自闭合，避免被 Markdown 当作引用链接吞掉括号）
        if (preg_match_all('#\[episode\b([^\]]*)\](?!\[/episode\])#i', $inner, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $ep = self::parseVideoEpisodeAttrs($match[1]);
                if ($ep !== null) {
                    $episodes[] = $ep;
                }
            }
        }
        return $episodes;
    }

    /** 解析单集属性 */
    private static function parseVideoEpisodeAttrs(string $attrStr): ?array
    {
        $attrs = self::parseAttributes($attrStr);
        $decode = static function (string $value): string {
            return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        };
        $src = $decode($attrs['src'] ?? ($attrs['url'] ?? ''));
        if ($src === '') {
            return null;
        }
        return [
            'label'  => $decode($attrs['label'] ?? ''),
            'src'    => $src,
            'poster' => $decode($attrs['poster'] ?? ''),
        ];
    }

    /** 识别视频链接平台（哔哩哔哩 / YouTube） */
    private static function detectVideoProvider(string $url): ?string
    {
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^(?:BV[0-9A-Za-z]{10}|av\d+)$#i', $url)) {
            return 'bilibili';
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = (string) preg_replace('#^(?:www|m)\.#', '', $host);
        if ($host === 'bilibili.com' || $host === 'player.bilibili.com') {
            return 'bilibili';
        }
        if ($host === 'youtu.be' || $host === 'youtube.com' || $host === 'youtube-nocookie.com') {
            return 'youtube';
        }
        return null;
    }

    /** 构建视频卡片 HTML */
    private static function buildVideoCard(array $attrs, string $inner): string
    {
        $decode = static function (string $value): string {
            return trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        };

        $routes = [];
        if (preg_match_all('#\[route\b([^\]]*)\]([\s\S]*?)\[/route\]#i', $inner, $routeMatches, PREG_SET_ORDER)) {
            foreach ($routeMatches as $idx => $routeMatch) {
                $routeAttrs = self::parseAttributes($routeMatch[1]);
                $label = $decode($routeAttrs['label'] ?? '');
                if ($label === '') {
                    $label = '线路 ' . ($idx + 1);
                }
                $episodes = self::parseVideoEpisodes($routeMatch[2]);
                if (!empty($episodes)) {
                    $routes[] = ['label' => $label, 'episodes' => $episodes];
                }
            }
        } else {
            $episodes = self::parseVideoEpisodes($inner);
            if (!empty($episodes)) {
                $routes[] = ['label' => '', 'episodes' => $episodes];
            }
        }

        $defaultPoster = $decode($attrs['poster'] ?? '');
        $title = $decode($attrs['title'] ?? '');
        if ($title === '') {
            $title = '视频';
        }

        if (empty($routes)) {
            $singleSrc = $decode($attrs['src'] ?? ($attrs['url'] ?? ''));
            if ($singleSrc === '') {
                return '';
            }
            $singleLabel = $decode($attrs['label'] ?? '');
            $routes[] = ['label' => '', 'episodes' => [[
                'label'  => $singleLabel !== '' ? $singleLabel : '第 1 集',
                'src'    => $singleSrc,
                'poster' => $defaultPoster,
            ]]];
        }

        $routeCount = count($routes);
        $episodeCount = 0;
        foreach ($routes as $route) {
            $episodeCount = max($episodeCount, count($route['episodes']));
        }
        if ($episodeCount === 0) {
            return '';
        }

        // 按地址识别卡片类型：纯平台 iframe / 纯 H5 / 混合合集（本地、平台、直链混合）
        $hasPlatform = false;
        $hasH5 = false;
        $hasHls = false;
        $firstUrl = '';
        foreach ($routes as $route) {
            foreach ($route['episodes'] as $ep) {
                if ($firstUrl === '') {
                    $firstUrl = $ep['src'];
                }
                if (self::detectVideoProvider($ep['src']) !== null) {
                    $hasPlatform = true;
                } else {
                    $hasH5 = true;
                    if (preg_match('#\.m3u8(?:[?\#]|$)#i', $ep['src'])) {
                        $hasHls = true;
                    }
                }
            }
        }
        $isMixed = $hasPlatform && $hasH5;
        $isIframe = $hasPlatform && !$hasH5;
        $firstProvider = self::detectVideoProvider($firstUrl);
        $badge = $firstProvider === 'bilibili' ? '哔哩哔哩' : ($firstProvider === 'youtube' ? 'YouTube' : '视频');

        // 初始集与初始封面（取第一条有集的线路）
        $initialSrc = '';
        $initialPoster = '';
        foreach ($routes as $route) {
            if (!empty($route['episodes'])) {
                $initialSrc = $route['episodes'][0]['src'];
                $initialPoster = $route['episodes'][0]['poster'] !== '' ? $route['episodes'][0]['poster'] : $defaultPoster;
                break;
            }
        }
        $initialIsIframe = self::detectVideoProvider($initialSrc) !== null;

        $hasRoutes = $routeCount > 1;
        $optionsHtml = '';
        if ($hasRoutes || $episodeCount > 1) {
            $rows = '';
            if ($hasRoutes) {
                $pills = '';
                foreach ($routes as $rIdx => $route) {
                    $active = $rIdx === 0;
                    $cls = 'video-card-pill video-card-route' . ($active ? ' is-active' : '');
                    $pills .= '<button type="button" class="' . $cls . '" data-route="' . $rIdx . '" aria-pressed="' . ($active ? 'true' : 'false') . '">'
                        . htmlspecialchars($route['label'], ENT_QUOTES, 'UTF-8') . '</button>';
                }
                $rows .= '<div class="video-card-row video-card-routes" role="group" aria-label="播放线路"><span class="video-card-row-label">线路</span><div class="video-card-row-list">' . $pills . '</div></div>';
            }
            $episodeFallbackPosters = [];
            for ($j = 0; $j < $episodeCount; $j++) {
                $fallbackPoster = $defaultPoster;
                foreach ($routes as $route) {
                    if (isset($route['episodes'][$j]) && $route['episodes'][$j]['poster'] !== '') {
                        $fallbackPoster = $route['episodes'][$j]['poster'];
                        break;
                    }
                }
                $episodeFallbackPosters[$j] = $fallbackPoster;
            }
            $pills = '';
            for ($j = 0; $j < $episodeCount; $j++) {
                $label = '';
                foreach ($routes as $route) {
                    if (isset($route['episodes'][$j]) && trim($route['episodes'][$j]['label']) !== '') {
                        $label = $route['episodes'][$j]['label'];
                        break;
                    }
                }
                if ($label === '') {
                    $label = '第 ' . ($j + 1) . ' 集';
                }
                $active = $j === 0;
                $cls = 'video-card-pill video-card-episode' . ($active ? ' is-active' : '');
                $btnAttrs = '';
                if ($hasRoutes) {
                    foreach ($routes as $rIdx => $route) {
                        if (!isset($route['episodes'][$j])) {
                            continue;
                        }
                        $ep = $route['episodes'][$j];
                        $btnAttrs .= ' data-src-' . $rIdx . '="' . htmlspecialchars($ep['src'], ENT_QUOTES, 'UTF-8') . '"';
                        $poster = $ep['poster'] !== '' ? $ep['poster'] : $episodeFallbackPosters[$j];
                        if ($poster !== '') {
                            $btnAttrs .= ' data-poster-' . $rIdx . '="' . htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') . '"';
                        }
                    }
                } else {
                    $ep = $routes[0]['episodes'][$j];
                    $btnAttrs .= ' data-src="' . htmlspecialchars($ep['src'], ENT_QUOTES, 'UTF-8') . '"';
                    $poster = $ep['poster'] !== '' ? $ep['poster'] : $episodeFallbackPosters[$j];
                    if ($poster !== '') {
                        $btnAttrs .= ' data-poster="' . htmlspecialchars($poster, ENT_QUOTES, 'UTF-8') . '"';
                    }
                }
                $pills .= '<button type="button" class="' . $cls . '" role="tab" aria-selected="' . ($active ? 'true' : 'false') . '"' . $btnAttrs . '>'
                    . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</button>';
            }
            $rows .= '<div class="video-card-row video-card-episodes" role="tablist" aria-label="选集"><span class="video-card-row-label">选集</span><div class="video-card-row-list">' . $pills . '</div></div>';
            $optionsHtml = '<div class="video-card-options">' . $rows . '</div>';
        }

        $titleEsc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $headHtml = '<div class="video-card-head"><span class="video-card-title">' . self::VIDEO_ICON
            . '<span class="video-card-name">' . $titleEsc . '</span></span><span class="video-card-badge">'
            . htmlspecialchars($badge, ENT_QUOTES, 'UTF-8') . '</span></div>';

        $posterAttr = $initialPoster !== '' ? ' data-poster="' . htmlspecialchars($initialPoster, ENT_QUOTES, 'UTF-8') . '"' : '';
        $mediaTag = $hasHls ? 'hlsjs-video' : 'video';
        $iframeTag = '<iframe class="video-card-frame-el" title="' . $titleEsc
            . '" loading="lazy" allowfullscreen allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
        if ($isIframe) {
            $stageHtml = '<div class="video-card-stage video-card-stage-iframe">'
                . '<iframe class="video-card-frame-el" title="' . $titleEsc
                . '" data-src="' . htmlspecialchars($initialSrc, ENT_QUOTES, 'UTF-8')
                . '" loading="lazy" allowfullscreen allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin"></iframe></div>';
            $type = 'iframe';
        } elseif ($isMixed) {
            $initialH5Src = $initialIsIframe ? '' : $initialSrc;
            $stageHtml = '<div class="video-card-stage video-card-stage-h5"' . ($initialIsIframe ? ' hidden' : '') . '>'
                . '<video-player' . $posterAttr . '><video-skin>'
                . '<' . $mediaTag . ' class="video-card-el" data-src="' . htmlspecialchars($initialH5Src, ENT_QUOTES, 'UTF-8') . '" playsinline preload="metadata"></' . $mediaTag . '>'
                . '</video-skin></video-player></div>'
                . '<div class="video-card-stage video-card-stage-iframe"' . ($initialIsIframe ? '' : ' hidden') . '>' . $iframeTag . '</div>';
            $type = 'mixed';
        } else {
            $stageHtml = '<div class="video-card-stage video-card-stage-h5"><video-player' . $posterAttr . '><video-skin>'
                . '<' . $mediaTag . ' class="video-card-el" data-src="' . htmlspecialchars($initialSrc, ENT_QUOTES, 'UTF-8') . '" playsinline preload="metadata"></' . $mediaTag . '>'
                . '</video-skin></video-player></div>';
            $type = 'h5';
        }

        return '<div class="video-card" data-video-card data-video-type="' . $type . '">' . $headHtml . $stageHtml . $optionsHtml . '</div>';
    }

    /** [post] 文章引用卡片 */
    private static function parsePostCard(string $html): string
    {
        return preg_replace_callback('#(<p>)?\[post\s+cid=["\']?(\d+)["\']?\s*\](</p>)?#i', function ($matches) {
            return self::keepParagraph($matches, 1, 3, self::buildContentCard((int) $matches[2], 'post'));
        }, $html);
    }

    /** [page] 页面引用卡片 */
    private static function parsePageCard(string $html): string
    {
        return preg_replace_callback('#(<p>)?\[page\s+cid=["\']?(\d+)["\']?\s*\](</p>)?#i', function ($matches) {
            return self::keepParagraph($matches, 1, 3, self::buildContentCard((int) $matches[2], 'page'));
        }, $html);
    }

    /** 构建文章/页面引用卡片 */
    private static function buildContentCard(int $cid, string $type): string
    {
        $cacheKey = $type . ':' . $cid;
        if (isset(self::$contentCache[$cacheKey])) return self::buildQuoteCardHtml(self::$contentCache[$cacheKey]);
        try {
            $widget = \Helper::widgetById('Contents', $cid);
            if (!$widget || empty($widget->title)) throw new \Exception('Content not found');
            if ($widget->type !== $type) throw new \Exception('Type mismatch');
            $cfg = ThumbnailHelper::getCardImageConfig($widget);
            $thumb = $cfg['displayImages'][0] ?? '';
            $time = date('Y-m-d', (int) $widget->created);
            $excerpt = XPro::excerptFromRaw((string) $widget->text, 120);
            $data = ['title' => (string) $widget->title, 'url' => (string) $widget->permalink, 'thumb' => $thumb, 'type' => $type, 'excerpt' => $excerpt, 'time' => $time];
            self::$contentCache[$cacheKey] = $data;
            return self::buildQuoteCardHtml($data);
        } catch (\Throwable $e) {
            return '<div class="quote-card" style="border-color:var(--error);"><div class="quote-cover"><svg viewBox="0 0 24 24" aria-hidden="true">' . self::CONTENT_PLACEHOLDER_ICON . '</svg></div><div class="quote-body"><p class="quote-date" style="color:var(--error);">' . "\u{26A0}\u{FE0F}" . ' 引用失败</p><a class="quote-title" href="#">' . ($type === 'post' ? '文章' : '页面') . '不存在或已被删除</a><p class="quote-desc">CID: ' . $cid . '</p></div></div>';
        }
    }

    /** 引用卡片 HTML */
    private static function buildQuoteCardHtml(array $data): string
    {
        $title = htmlspecialchars($data['title'] ?? '', ENT_QUOTES, 'UTF-8');
        $url = htmlspecialchars($data['url'] ?? '#', ENT_QUOTES, 'UTF-8');
        $thumb = htmlspecialchars($data['thumb'] ?? '', ENT_QUOTES, 'UTF-8');
        $time = htmlspecialchars($data['time'] ?? '', ENT_QUOTES, 'UTF-8');
        $excerpt = htmlspecialchars($data['excerpt'] ?? '', ENT_QUOTES, 'UTF-8');
        $type = $data['type'] ?? 'post'; $dateText = $type === 'page' ? '独立页面' : $time;
        $cover = $thumb !== '' ? '<img class="no-fancybox" src="' . $thumb . '" alt="' . $title . '" loading="lazy">' : '<svg viewBox="0 0 24 24" aria-hidden="true">' . self::CONTENT_PLACEHOLDER_ICON . '</svg>';
        return '<div class="quote-card"><div class="quote-cover">' . $cover . '</div><div class="quote-body"><p class="quote-date">' . $dateText . '</p><a class="quote-title" href="' . $url . '">' . $title . '</a><p class="quote-desc">' . $excerpt . '</p></div></div>';
    }

    /** 单次字符串替换 */
    private static function replaceOnce(string $html, string $search, string $replace): string
    { $pos = strpos($html, $search); if ($pos === false) return $html; return substr_replace($html, $replace, $pos, strlen($search)); }

    /**
     * 维护段落结构：短代码只匹配到段落一半时补回缺失的开/闭标签，
     * 避免 <p> 标签失去配对导致 DOM 结构错乱
     *
     * - 匹配了段落开头的 <p> 但段落内还有其他内容（未匹配 </p>）：补回 <p>
     * - 短代码位于段落中间（未匹配 <p> 但吞掉了 </p>）：补回 </p>
     * - 独占整段（<p> 与 </p> 均匹配）：去掉 p 包裹，直接返回替换产物
     *
     * @param array $matches 正则匹配结果
     * @param int $openIdx (<p>)? 捕获组索引
     * @param int $closeIdx (</p>)? 捕获组索引
     * @param string $replacement 短代码替换产物
     * @return string
     */
    private static function keepParagraph(array $matches, int $openIdx, int $closeIdx, string $replacement): string
    {
        if (!empty($matches[$openIdx]) && empty($matches[$closeIdx])) {
            return $matches[$openIdx] . $replacement;
        }
        if (empty($matches[$openIdx]) && !empty($matches[$closeIdx])) {
            return $replacement . '</p>';
        }
        return $replacement;
    }

    /** 解析短代码属性 */
    private static function parseAttributes(string $attrStr): array
    {
        $attrs = [];
        if (preg_match_all('/(\w+)\s*=\s*(["\'])(.*?)\2/s', $attrStr, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) $attrs[$m[1]] = $m[3];
        }
        $cleaned = preg_replace('/\w+\s*=\s*["\'][^"\']*["\']/s', '', $attrStr);
        if ($cleaned !== null && $cleaned !== '') {
            if (preg_match_all('/(\w+)/s', $cleaned, $flagMatches)) {
                foreach ($flagMatches[1] as $flag) { if (!isset($attrs[$flag])) $attrs[$flag] = ''; }
            }
        }
        return $attrs;
    }

    /** 去除首尾 <br> */
    private static function trimBr(string $content): string
    { return preg_replace('#^(\s*<br\s*/?>\s*)+|(\s*<br\s*/?>\s*)+$#i', '', trim($content)); }

    /**
     * 段落去包裹：去掉含图片或块级短代码产物（div）的 <p> 包裹，
     * 避免 <div> 嵌入 <p> 造成 DOM 结构错乱。
     *
     * 通过标签深度扫描定位段落真正的结束 </p>，防止误匹配段落内
     * 嵌套的 <p>/<div>/<a> 等块级结构（如引用卡片内部的标签）导致闭合标签丢失。
     *
     * @param string $html 正文内容
     * @return string
     */
    private static function unwrapParagraphs(string $html): string
    {
        $offset = 0;
        $guard  = 500;

        while ($guard-- > 0 && preg_match('#<p\b[^>]*>#i', $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $pStart  = $m[0][1];
            $tagLen  = strlen($m[0][0]);
            $scanPos = $pStart + $tagLen;
            $len     = strlen($html);
            $depth   = 0;
            $endPos  = -1;

            // 自段落标签后扫描，按嵌套深度定位段落真正的 </p>
            // 每个 < 位置截取到最近的 >（自适应长度），避免长标签（如卡片开标签）被固定截断导致识别失败
            while ($scanPos < $len) {
                $lt = strpos($html, '<', $scanPos);
                if ($lt === false) {
                    break;
                }
                $gt = strpos($html, '>', $lt);
                $tag = $gt === false ? substr($html, $lt) : substr($html, $lt, $gt - $lt + 1);
                if (preg_match('#^</(div|a|p|table|ul|ol|blockquote|pre|h[1-6])\b#i', $tag, $tm)) {
                    if (strtolower($tm[1]) === 'p' && $depth === 0) {
                        $endPos = $lt;
                        break;
                    }
                    $depth--;
                } elseif (preg_match('#^<(div|a|p|table|ul|ol|blockquote|pre|h[1-6])\b[^>]*>#i', $tag, $tm)) {
                    $depth++;
                }
                $scanPos = $lt + 1;
            }

            if ($endPos < 0) {
                // 异常段落（结构不完整）跳过，不中断后续段落的处理
                $offset = $pStart + $tagLen;
                continue;
            }

            $inner = substr($html, $pStart + $tagLen, $endPos - $pStart - $tagLen);
            $hasBlockImage = preg_match('#<img\b(?![^>]*\bclass=["\'][^"\']*no-fancybox)[^>]*>#i', $inner) === 1;
            if ($hasBlockImage || stripos($inner, '<div') !== false) {
                // 清理块级短代码产物（div）前后的冗余 <br>（段落内换行标记），div 为块级元素无需 br 分隔
                $inner = preg_replace('#<br\s*/?>(?=\s*<div\b)#i', '', $inner);
                $inner = preg_replace('#(</div>)\s*<br\s*/?>#i', '$1', $inner);
                $html   = substr($html, 0, $pStart) . $inner . substr($html, $endPos + 4);
                $offset = $pStart;
            } else {
                $offset = $endPos + 4;
            }
        }

        return $html;
    }

    /** 为正文表格包裹 .table-wrapper，内容过宽时支持横向滚动 */
    private static function wrapTables($html)
    {
        if (stripos($html, '<table') === false) {
            return $html;
        }
        $protected = [];
        // 保护代码块内容，避免其中出现的表格文本被误包裹
        $html = preg_replace_callback('#<pre\b[^>]*>.*?</pre>#is', function ($m) use (&$protected) {
            $id = count($protected);
            $protected[$id] = $m[0];
            return '<!--TABLE_PRE_PROTECTED_' . $id . '-->';
        }, $html);
        // 保护已手动包裹的表格，避免重复包裹
        $html = preg_replace_callback('#<div class="table-wrapper"[^>]*>.*?</div>#is', function ($m) use (&$protected) {
            $id = count($protected);
            $protected[$id] = $m[0];
            return '<!--TABLE_WRAPPED_PROTECTED_' . $id . '-->';
        }, $html);
        $html = preg_replace_callback('#<table\b[^>]*>.*?</table>#is', function ($matches) {
            return '<div class="table-wrapper">' . $matches[0] . '</div>';
        }, $html);
        foreach ($protected as $id => $block) {
            $html = str_replace('<!--TABLE_PRE_PROTECTED_' . $id . '-->', $block, $html);
            $html = str_replace('<!--TABLE_WRAPPED_PROTECTED_' . $id . '-->', $block, $html);
        }
        return $html;
    }

    /** 为正文图片包裹 <a data-fancybox> */
    private static function wrapImages($html)
    {
        if (empty($html) || (stripos($html, '<img') === false && stripos($html, '<div') === false)) {
            return $html;
        }
        $protected = [];
        $html = preg_replace_callback('#<div class="gallery\b[^>]*>.*?</div>\s*#is', function ($m) use (&$protected) {
            $id = count($protected); $protected[$id] = $m[0]; return '<!--GALLERY_PROTECTED_' . $id . '-->';
        }, $html);
        // 段落含图片或块级短代码产物（div）时去掉 <p> 包裹，避免非法嵌套破坏 DOM 结构
        $html = self::unwrapParagraphs($html);
        $html = preg_replace_callback('#<a\b[^>]*>.*?</a>|<img\b[^>]*>#is', function ($matches) {
            $tag = $matches[0]; if (stripos($tag, '<img') !== 0) return $tag;
            if (preg_match('/\bclass=["\'][^"\']*no-fancybox/i', $tag)) return $tag;
            if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $srcMatch)) return $tag;
            $src = $srcMatch[1]; $alt = '';
            if (preg_match('/\balt=["\']([^"\']*)["\']/i', $tag, $altMatch)) $alt = $altMatch[1];
            if ($alt === '' && preg_match('/\btitle=["\']([^"\']*)["\']/i', $tag, $titleMatch)) $alt = $titleMatch[1];
            $href = htmlspecialchars($src, ENT_QUOTES, 'UTF-8'); $caption = htmlspecialchars($alt, ENT_QUOTES, 'UTF-8');
            return '<a href="' . $href . '" data-fancybox="post-gallery" data-type="image" data-caption="' . $caption . '"><figure>' . $tag . '<figcaption>' . $caption . '</figcaption></figure></a>';
        }, $html);
        foreach ($protected as $id => $block) $html = str_replace('<!--GALLERY_PROTECTED_' . $id . '-->', $block, $html);
        return $html;
    }

    /** 为 h1-h6 添加 id（短代码卡片内部的标题除外） */
    private static function addHeadingIds($html)
    {
        $protected = [];
        /* 保护时间线卡片：事件标题 h4 不应参与标题锚点 */
        $html = preg_replace_callback('#<ol class="timeline">.*?</ol>#is', function ($m) use (&$protected) {
            $id = count($protected);
            $protected[$id] = $m[0];
            return '<!--XPRO_PROTECT_' . $id . '-->';
        }, $html);
        $html = preg_replace_callback('/<h([1-6])([^>]*)>(.*?)<\/h\1>/is', function ($matches) {
            $level = $matches[1]; $attrs = $matches[2]; $inner = $matches[3];
            /* 卡片内部标题（B站卡片/时间线）不参与标题锚点 */
            if (preg_match('/\b(?:bili-card-title|timeline-title)\b/', $attrs)) {
                return "<h{$level}{$attrs}>{$inner}</h{$level}>";
            }
            $text = strip_tags($inner);
            $id = empty($text) ? 'heading-' . uniqid() : self::slugify($text);
            if (preg_match('/\bid\s*=\s*(["\'])/i', $attrs)) return "<h{$level}{$attrs}>{$inner}</h{$level}>";
            return "<h{$level} id=\"{$id}\"{$attrs}>{$inner}</h{$level}>";
        }, $html);
        foreach ($protected as $id => $block) {
            $html = str_replace('<!--XPRO_PROTECT_' . $id . '-->', $block, $html);
        }
        return $html;
    }

    private static function slugify($text)
    { if (empty($text)) return 'heading-' . uniqid(); return Typecho_Common::slugName($text); }
}
