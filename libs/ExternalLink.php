<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 主题外链处理类
 *
 * 处理文章正文外链：默认新窗口打开、外链跳转中转页地址改写及中转页渲染。
 *
 * @package XPro
 */
class ExternalLink
{
    /** 外链跳转等待秒数 */
    public const REDIRECT_SECONDS = 3;

    /**
     * 获取主题选项单例句柄
     *
     * @return \Widget\Options|null
     */
    private static function getOptions()
    {
        try {
            return \Typecho\Widget::widget('Widget_Options');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * 是否开启外链跳转中转页
     *
     * @return bool
     */
    public static function isRedirectEnabled(): bool
    {
        $options = self::getOptions();
        if ($options === null) {
            return true;
        }
        $value = $options->externalLinkRedirect ?? '1';
        return (string) $value !== '0';
    }

    /**
     * 获取站点主机名（小写，不含端口）
     *
     * @return string
     */
    public static function getSiteHost(): string
    {
        $host = '';
        $options = self::getOptions();
        if ($options !== null) {
            $parsed = parse_url((string) ($options->siteUrl ?? ''), PHP_URL_HOST);
            if (is_string($parsed)) {
                $host = $parsed;
            }
        }
        if ($host === '' && !empty($_SERVER['HTTP_HOST'])) {
            $parsed = parse_url('http://' . (string) $_SERVER['HTTP_HOST'], PHP_URL_HOST);
            if (is_string($parsed)) {
                $host = $parsed;
            }
        }
        return strtolower(rtrim($host, '.'));
    }

    /**
     * 获取站点协议（http / https）
     *
     * @return string
     */
    private static function getSiteScheme(): string
    {
        $options = self::getOptions();
        if ($options !== null) {
            $scheme = strtolower((string) parse_url((string) ($options->siteUrl ?? ''), PHP_URL_SCHEME));
            if ($scheme === 'http' || $scheme === 'https') {
                return $scheme;
            }
        }
        return 'https';
    }

    /**
     * 解析链接并判断是否为外部链接
     *
     * 仅 http/https 及协议相对链接参与判断；相对路径、锚点、mailto 等非网页链接
     * 以及同域（主机名完全相同）链接返回 null。子域名按外部链接处理。
     *
     * @param string $url 原始 href 值
     * @return array{url: string, host: string}|null
     */
    public static function resolveExternalUrl(string $url): ?array
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || $url[0] === '#') {
            return null;
        }
        if (preg_match('#^(?:mailto|tel|sms|javascript|data|magnet|blob):#i', $url)) {
            return null;
        }

        $parseUrl = $url;
        if (strpos($url, '//') === 0) {
            $parseUrl = 'https:' . $url;
        } elseif (!preg_match('#^https?://#i', $url)) {
            return null;
        }

        $parts = parse_url($parseUrl);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        $siteHost = self::getSiteHost();
        if ($siteHost !== '' && $host === $siteHost) {
            return null;
        }

        return [
            'url'  => $url,
            'host' => $host,
        ];
    }

    /**
     * 获取当前页面地址（用于中转页「返回上一页」回到跳转前所属页面）
     *
     * @return string 无法获取时返回空字符串
     */
    private static function getCurrentPageUrl(): string
    {
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        if ($host === '' || $uri === '') {
            return '';
        }
        $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443)
            || $forwardedProto === 'https';
        return ($https ? 'https' : 'http') . '://' . $host . $uri;
    }

    /**
     * 生成外链跳转中转页地址
     *
     * @param string $url 目标外链
     * @return string
     */
    public static function buildRedirectUrl(string $url): string
    {
        $options = self::getOptions();
        $base = '';
        if ($options !== null) {
            $base = (string) ($options->index ?? '');
            if ($base === '') {
                $base = (string) ($options->siteUrl ?? '');
            }
        }
        $redirectUrl = rtrim($base, '/') . '?action=go&url=' . rawurlencode($url);
        $from = self::getCurrentPageUrl();
        if ($from !== '') {
            $redirectUrl .= '&from=' . rawurlencode($from);
        }
        return $redirectUrl;
    }

    /**
     * 处理正文中的 <a> 标签
     *
     * 外链默认追加 target="_blank" 与 rel="noopener noreferrer"，开启外链跳转后
     * 将 href 改写为中转页地址；同域站内链接保持原样。
     *
     * @param string $html 正文 HTML
     * @return string
     */
    public static function processContentLinks(string $html): string
    {
        if (stripos($html, '<a') === false) {
            return $html;
        }
        $redirectEnabled = self::isRedirectEnabled();
        $result = preg_replace_callback(
            '#<a\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>#i',
            static function (array $matches) use ($redirectEnabled): string {
                return self::processAnchorTag($matches[0], $matches[1], $redirectEnabled);
            },
            $html
        );
        return $result === null ? $html : $result;
    }

    /**
     * 处理单个 <a> 标签属性
     *
     * @param string $tag             原始标签
     * @param string $attrs           属性字符串
     * @param bool   $redirectEnabled 是否改写为中转页地址
     * @return string
     */
    private static function processAnchorTag(string $tag, string $attrs, bool $redirectEnabled): string
    {
        // 图片灯箱、下载链接及手动标记的链接不处理
        if (self::hasAttribute($attrs, 'data-fancybox')
            || self::hasAttribute($attrs, 'data-no-external')
            || self::hasAttribute($attrs, 'download')
        ) {
            return $tag;
        }

        $href = self::getAttribute($attrs, 'href');
        if ($href === null) {
            return $tag;
        }
        $info = self::resolveExternalUrl($href);
        if ($info === null) {
            return $tag;
        }

        $newAttrs = $attrs;
        $target = self::getAttribute($newAttrs, 'target');
        if ($target === null) {
            $newAttrs = self::setAttribute($newAttrs, 'target', '_blank');
            $target = '_blank';
        }
        if (strtolower(trim((string) $target)) === '_blank') {
            $newAttrs = self::addRelTokens($newAttrs, ['noopener', 'noreferrer']);
        }
        if ($redirectEnabled) {
            $newAttrs = self::setAttribute($newAttrs, 'href', self::buildRedirectUrl($info['url']));
        }
        return '<a' . $newAttrs . '>';
    }

    /**
     * 判断标签属性是否存在（避免匹配 data-xxx 等带连字符的属性）
     *
     * @param string $attrs 属性字符串
     * @param string $name  属性名
     * @return bool
     */
    private static function hasAttribute(string $attrs, string $name): bool
    {
        return (bool) preg_match(
            '/(?<![-\w])' . preg_quote($name, '/') . '(?=\s*=|[\s]|$)/i',
            $attrs
        );
    }

    /**
     * 读取标签属性值
     *
     * @param string $attrs 属性字符串
     * @param string $name  属性名
     * @return string|null 属性不存在时返回 null
     */
    private static function getAttribute(string $attrs, string $name): ?string
    {
        $pattern = '/(?<![-\w])' . preg_quote($name, '/') . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i';
        if (preg_match($pattern, $attrs, $matches, PREG_UNMATCHED_AS_NULL)) {
            if (isset($matches[1])) {
                return $matches[1];
            }
            if (isset($matches[2])) {
                return $matches[2];
            }
            if (isset($matches[3])) {
                return $matches[3];
            }
            return '';
        }
        return null;
    }

    /**
     * 设置标签属性值（已存在则替换，不存在则追加）
     *
     * @param string $attrs 属性字符串
     * @param string $name  属性名
     * @param string $value 属性值
     * @return string
     */
    private static function setAttribute(string $attrs, string $name, string $value): string
    {
        $escaped = htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $pattern = '/(?<![-\w])' . preg_quote($name, '/') . '\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s"\'=<>`]+)/i';
        if (preg_match($pattern, $attrs)) {
            $result = preg_replace_callback($pattern, static function () use ($name, $escaped): string {
                return $name . '="' . $escaped . '"';
            }, $attrs, 1);
            return $result === null ? $attrs : $result;
        }
        return rtrim($attrs) . ' ' . $name . '="' . $escaped . '"';
    }

    /**
     * 向 rel 属性追加缺失的令牌
     *
     * @param string   $attrs  属性字符串
     * @param string[] $tokens 需要包含的令牌
     * @return string
     */
    private static function addRelTokens(string $attrs, array $tokens): string
    {
        $pattern = '/(?<![-\w])rel\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/i';
        if (preg_match($pattern, $attrs, $matches, PREG_UNMATCHED_AS_NULL)) {
            $current = '';
            if (isset($matches[1])) {
                $current = $matches[1];
            } elseif (isset($matches[2])) {
                $current = $matches[2];
            } elseif (isset($matches[3])) {
                $current = $matches[3];
            }
            $existing = preg_split('/\s+/', strtolower(trim($current))) ?: [];
            foreach ($tokens as $token) {
                if (!in_array($token, $existing, true)) {
                    $current = trim($current . ' ' . $token);
                    $existing[] = $token;
                }
            }
            $escaped = htmlspecialchars($current, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $result = preg_replace_callback($pattern, static function () use ($escaped): string {
                return 'rel="' . $escaped . '"';
            }, $attrs, 1);
            return $result === null ? $attrs : $result;
        }
        return rtrim($attrs) . ' rel="' . implode(' ', $tokens) . '"';
    }

    /**
     * 校验中转页目标地址（仅允许 http/https）
     *
     * @param string $url 原始 url 参数
     * @return string|null 合法时返回完整目标地址
     */
    private static function validateTargetUrl(string $url): ?string
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return null;
        }
        if (strpos($url, '//') === 0) {
            $url = self::getSiteScheme() . ':' . $url;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'http' && $scheme !== 'https') {
            return null;
        }
        return $url;
    }

    /**
     * 校验中转页来源地址（仅允许本站 http/https 地址）
     *
     * @param string $url 原始来源地址
     * @return string|null 合法时返回完整地址
     */
    private static function validateSameSiteUrl(string $url): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return null;
        }
        if (strpos($url, '//') === 0) {
            $url = self::getSiteScheme() . ':' . $url;
        }
        if (!preg_match('#^https?://#i', $url)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return null;
        }
        $host = strtolower(rtrim((string) $parts['host'], '.'));
        if ($host === '' || $host !== self::getSiteHost()) {
            return null;
        }
        return $url;
    }

    /**
     * 解析中转页「返回上一页」地址
     *
     * 优先使用跳转前页面传入的 from 参数，其次使用同站 Referer，均不可用时回退站点首页。
     *
     * @param string $rawFrom from 参数原始值
     * @return string
     */
    private static function resolveBackUrl(string $rawFrom): string
    {
        $options = self::getOptions();
        $siteUrl = '';
        if ($options !== null) {
            $siteUrl = rtrim((string) ($options->siteUrl ?? ''), '/');
        }
        $candidates = [$rawFrom];
        if (!empty($_SERVER['HTTP_REFERER'])) {
            $candidates[] = (string) $_SERVER['HTTP_REFERER'];
        }
        foreach ($candidates as $candidate) {
            $valid = self::validateSameSiteUrl($candidate);
            if ($valid !== null) {
                return $valid;
            }
        }
        return $siteUrl;
    }

    /**
     * 取字符串首字符（兼容多字节）
     *
     * @param string $text 文本
     * @return string
     */
    private static function firstChar(string $text): string
    {
        if ($text === '') {
            return '?';
        }
        $char = function_exists('mb_substr') ? mb_substr($text, 0, 1, 'UTF-8') : substr($text, 0, 1);
        return strtoupper((string) $char);
    }

    /**
     * 输出外链跳转中转页
     *
     * @param \Widget\Archive $archive 文章归档对象
     * @return void
     */
    public static function render($archive): void
    {
        $rawUrl = (string) $archive->request->get('url', '');
        $target = self::validateTargetUrl($rawUrl);
        $backUrl = self::resolveBackUrl((string) $archive->request->get('from', ''));

        $options = self::getOptions();
        $themeUrl = '';
        $siteTitle = '';
        $siteUrl = '';
        $themeColor = 'blue';
        $appearanceEnabled = false;
        $favicon = '';
        $logoUrl = '';
        $logoDarkUrl = '';
        $charset = 'UTF-8';
        if ($options !== null) {
            $themeUrl = rtrim((string) ($options->themeUrl ?? ''), '/');
            $siteTitle = (string) ($options->title ?? '');
            $siteUrl = rtrim((string) ($options->siteUrl ?? ''), '/');
            $themeColor = (string) ($options->themecolor ?? 'blue');
            $appearanceEnabled = (string) ($options->appearanceSettings ?? '0') === '1';
            $logoUrl = trim((string) ($options->logoUrl ?? ''));
            $logoDarkUrl = trim((string) ($options->logoDarkUrl ?? ''));
            $charset = (string) ($options->charset ?? 'UTF-8');
            $favicon = trim((string) ($options->favicon ?? ''));
        }
        if ($logoDarkUrl === '') {
            $logoDarkUrl = $logoUrl;
        }
        if ($themeColor === '') {
            $themeColor = 'blue';
        }
        if ($favicon === '') {
            $favicon = $themeUrl . '/assets/images/favicon180.ico';
        }
        $cssFile = __DIR__ . '/../assets/css/style.css';
        $cssVersion = is_file($cssFile) ? (string) filemtime($cssFile) : '1';

        $isValid = $target !== null;
        $targetHost = '';
        $targetBadge = '?';
        if ($isValid) {
            $parts = parse_url($target);
            $targetHost = strtolower((string) ($parts['host'] ?? ''));
            $targetBadge = self::firstChar($targetHost);
        }

        if (!headers_sent()) {
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Robots-Tag: noindex, nofollow');
        }

        $e = static function ($value): string {
            return htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        };
        $seconds = self::REDIRECT_SECONDS;
        ?><!DOCTYPE HTML>
<html lang="zh-CN" data-theme="light" theme-color="<?= $e($themeColor); ?>">
<head>
    <meta charset="<?= $e($charset); ?>">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="renderer" content="webkit">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="<?= $e($themeColor); ?>">
    <title><?= $isValid ? '即将离开本站' : '跳转链接无效'; ?> · <?= $e($siteTitle); ?></title>
    <link rel="icon" sizes="32x32" href="<?= $e($themeUrl . '/assets/images/favicon.ico'); ?>" type="image/x-icon">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $e($favicon); ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= $e($themeUrl . '/assets/css/style.min.css'); ?>?v=<?= $e($cssVersion); ?>">
    <script>
        (function () {
            var t = localStorage.getItem('theme');
            if (t === 'dark' || t === 'light') {
                document.documentElement.setAttribute('data-theme', t);
            } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
            <?php if ($appearanceEnabled) { ?>
            try {
                var c = localStorage.getItem('xpro_site_color');
                if (c && ['blue', 'pink', 'green', 'purple', 'orange', 'yellow'].indexOf(c) !== -1) {
                    document.documentElement.setAttribute('theme-color', c);
                }
            } catch (e) {}
            <?php } ?>
        })();
    </script>
    <?php if ($isValid) { ?>
    <noscript><meta http-equiv="refresh" content="<?= $seconds; ?>;url=<?= $e($target); ?>"></noscript>
    <?php } ?>
</head>
<body class="go-page-body">
<main class="go-page" role="main">
    <div class="go-brand">
        <?php if ($logoUrl !== '') { ?>
        <a href="<?= $e($siteUrl); ?>" aria-label="<?= $e($siteTitle); ?>">
            <img class="light-logo" src="<?= $e($logoUrl); ?>" alt="<?= $e($siteTitle); ?>">
            <img class="dark-logo" src="<?= $e($logoDarkUrl); ?>" alt="<?= $e($siteTitle); ?>">
        </a>
        <?php } else { ?>
        <a href="<?= $e($siteUrl); ?>"><span class="go-brand-dot" aria-hidden="true"></span><?= $e($siteTitle); ?></a>
        <?php } ?>
    </div>
    <section class="go-card" aria-labelledby="goTitle">
        <?php if ($isValid) { ?>
        <div class="go-ring" aria-hidden="true" style="--go-duration:<?= $seconds; ?>s;">
            <svg class="go-ring-svg" viewBox="0 0 96 96">
                <circle class="go-ring-track" cx="48" cy="48" r="42"></circle>
                <circle class="go-ring-progress" cx="48" cy="48" r="42"></circle>
            </svg>
            <div class="go-ring-inner">
                <span class="go-ring-count" id="goCount"><?= $seconds; ?></span>
                <span class="go-ring-unit">秒</span>
            </div>
        </div>
        <h1 class="go-title" id="goTitle">即将离开本站</h1>
        <p class="go-desc">你即将离开 <strong><?= $e($siteTitle); ?></strong>，前往以下外部网站。</p>
        <div class="go-target">
            <span class="go-target-badge" aria-hidden="true"><?= $e($targetBadge); ?></span>
            <div class="go-target-info">
                <span class="go-target-host"><?= $e($targetHost); ?></span>
                <span class="go-target-url" title="<?= $e($target); ?>"><?= $e($target); ?></span>
            </div>
            <span class="go-target-icon" aria-hidden="true">
                <svg class="icon" viewBox="0 0 24 24"><path d="M10.0002 5.99998H16.4144L7.05037 15.364L8.46458 16.7782L17.8286 7.41419V13.9999H19.8286V3.99998H10.0002V5.99998ZM19 19V13H21V21H3V3H11V5H5V19H19Z"></path></svg>
            </span>
        </div>
        <p class="go-notice">
            <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M12 1L3 5V11C3 16.55 6.84 21.74 12 23C17.16 21.74 21 16.55 21 11V5L12 1ZM12 3.18L19 6.3V11C19 15.52 16.05 19.83 12 21.05C7.95 19.83 5 15.52 5 11V6.3L12 3.18ZM11 7H13V13H11V7ZM11 15H13V17H11V15Z"></path></svg>
            <span>外部网站的内容与隐私政策不受本站控制，请注意辨别并保护个人信息。</span>
        </p>
        <div class="go-actions">
            <a href="<?= $e($target); ?>" class="go-btn primary" id="goNow" rel="noopener noreferrer nofollow" referrerpolicy="no-referrer">
                <span>立即前往</span>
                <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M13.1717 12.0007L8.22192 7.05093L9.63614 5.63672L16.0001 12.0007L9.63614 18.3646L8.22192 16.9504L13.1717 12.0007Z"></path></svg>
            </a>
            <a href="<?= $e($backUrl); ?>" class="go-btn secondary" id="goBack">
                <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10.8284 12.0007L15.7782 16.9504L14.364 18.3646L8 12.0007L14.364 5.63672L15.7782 7.05093L10.8284 12.0007Z"></path></svg>
                <span>返回上一页</span>
            </a>
        </div>
        <p class="go-countdown-tip" role="status" aria-live="polite">
            <span class="go-countdown-dot" aria-hidden="true"></span>
            <span id="goCountdownText"><?= $seconds; ?> 秒后自动跳转</span>
        </p>
        <?php } else { ?>
        <div class="go-error-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24"><path d="M12.866 3L21.392 18H4.359L12.866 3ZM12.866 5.5L6.428 16H19.179L12.866 5.5ZM11 10H13V14H11V10ZM11 15H13V17H11V15Z"></path></svg>
        </div>
        <h1 class="go-title" id="goTitle">跳转链接无效</h1>
        <p class="go-desc">目标地址缺失或格式不正确，无法完成跳转，请返回后重试。</p>
        <div class="go-actions">
            <a href="<?= $e($siteUrl); ?>" class="go-btn primary">
                <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M13 19H19V9.97815L12 4.53371L5 9.97815V19H11V13H13V19ZM21 20C21 20.5523 20.5523 21 20 21H4C3.44772 21 3 21.5523 3 20V9.48907C3 9.18048 3.14247 8.88917 3.38606 8.69972L11.3861 2.47749C11.7472 2.19663 12.2528 2.19663 12.6139 2.47749L20.6139 8.69972C20.8575 8.88917 21 9.18048 21 9.48907V20Z"></path></svg>
                <span>返回首页</span>
            </a>
        </div>
        <?php } ?>
    </section>
    <footer class="go-footer">© <?= $e(XPro::formatYear()); ?> <a href="<?= $e($siteUrl); ?>"><?= $e($siteTitle); ?></a></footer>
</main>
<?php if ($isValid) { ?>
<script>
(function () {
    var seconds = <?= $seconds; ?>;
    var target = <?= json_encode($target, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    var countEl = document.getElementById('goCount');
    var textEl = document.getElementById('goCountdownText');
    var nowEl = document.getElementById('goNow');
    var backEl = document.getElementById('goBack');
    var duration = seconds * 1000;
    var startAt = Date.now();
    var lastSecond = seconds;
    var redirected = false;

    function go() {
        if (redirected) {
            return;
        }
        redirected = true;
        window.location.replace(target);
    }

    var timer = setInterval(function () {
        var elapsed = Date.now() - startAt;
        var remaining = Math.max(0, Math.ceil((duration - elapsed) / 1000));
        if (remaining > 0 && remaining !== lastSecond) {
            lastSecond = remaining;
            if (countEl) {
                countEl.textContent = String(remaining);
            }
        }
        if (textEl) {
            textEl.textContent = remaining > 0 ? remaining + ' 秒后自动跳转' : '正在跳转…';
        }
        if (elapsed >= duration) {
            clearInterval(timer);
            go();
        }
    }, 100);

    if (nowEl) {
        nowEl.addEventListener('click', function () {
            clearInterval(timer);
        });
    }
    if (backEl) {
        backEl.addEventListener('click', function (e) {
            if (window.history.length > 1) {
                e.preventDefault();
                clearInterval(timer);
                window.history.back();
            }
        });
    }
})();
</script>
<?php } ?>
</body>
</html>
<?php
    }
}
