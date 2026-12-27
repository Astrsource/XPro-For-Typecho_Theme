<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * owo 表情辅助类
 *
 * 统一处理内置/自定义表情数据、默认启用系列过滤与 CDN 源地址解析。
 *
 * @package XPro
 */
class OwoHelper
{
    /** 本地表情目录（相对主题根目录） */
    public const LOCAL_DIR = '/assets/owo';

    /** 自定义 CDN 默认前缀 */
    public const DEFAULT_CUSTOM_CDN = 'https://example.com';

    /** 名称需要追加（动态）的表情系列 */
    private const DYNAMIC_FOLDERS = ['avemujica', 'mygo2', '孤独摇滚', '轻音少女3'];

    /** @var array<string,array>|null 内置表情数据缓存 */
    private static ?array $builtinCache = null;

    /** @var array<string,array>|null 自定义表情数据缓存 */
    private static ?array $customCache = null;

    /** @var array<string,array{icon:string,text:string}>|null 短代码映射缓存 */
    private static ?array $shortcodeMapCache = null;

    /** @var \Widget\Options|null 主题选项对象缓存 */
    private static ?\Widget\Options $optionsCache = null;

    /** @var string|null 主题地址缓存 */
    private static ?string $themeUrlCache = null;

    /** @var string|null CDN 源缓存 */
    private static ?string $cdnSourceCache = null;

    /** @var string|null 自定义 CDN 前缀缓存 */
    private static ?string $cdnPrefixCache = null;

    /**
     * 获取主题选项对象
     *
     * @return \Widget\Options|null
     */
    private static function getOptions(): ?\Widget\Options
    {
        if (self::$optionsCache !== null) {
            return self::$optionsCache;
        }
        try {
            self::$optionsCache = \Typecho\Widget::widget('Widget_Options');
        } catch (\Throwable) {
            self::$optionsCache = null;
        }
        return self::$optionsCache;
    }

    /**
     * 读取单个主题选项
     *
     * @param string $name 选项名
     * @return mixed
     */
    private static function getOption(string $name)
    {
        $options = self::getOptions();
        if ($options === null) {
            return null;
        }
        return isset($options->{$name}) ? $options->{$name} : null;
    }

    /**
     * 获取自定义表情 JSON 的文件路径
     *
     * @return string
     */
    public static function getCustomJsonFile(): string
    {
        return __DIR__ . '/cache/owo/custom.json';
    }

    /**
     * 读取自定义表情 JSON 原文（主题 custom.json）
     *
     * @return string
     */
    public static function getCustomJsonRaw(): string
    {
        $file = self::getCustomJsonFile();
        if (is_file($file)) {
            $raw = @file_get_contents($file);
            if ($raw !== false) {
                return trim((string) $raw);
            }
        }
        return '';
    }

    /**
     * 保存自定义表情 JSON 到主题缓存文件
     *
     * @param string $raw JSON 原文
     * @return bool
     */
    public static function saveCustomJson(string $raw): bool
    {
        $raw = trim($raw);
        $file = self::getCustomJsonFile();
        self::$customCache = null;
        self::$shortcodeMapCache = null;
        if ($raw === '') {
            if (is_file($file)) {
                @unlink($file);
            }
            return true;
        }
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return @file_put_contents($file, $raw, LOCK_EX) !== false;
    }

    /**
     * 获取主题地址
     *
     * @return string
     */
    public static function getThemeUrl(): string
    {
        if (self::$themeUrlCache !== null) {
            return self::$themeUrlCache;
        }
        $options = self::getOptions();
        self::$themeUrlCache = $options ? rtrim((string) $options->themeUrl, '/') : '';
        return self::$themeUrlCache;
    }

    /**
     * 获取后台设置的 CDN 源
     *
     * @return string bilibili|local|custom
     */
    public static function getCdnSource(): string
    {
        if (self::$cdnSourceCache !== null) {
            return self::$cdnSourceCache;
        }
        $value = self::getOption('owoCdnSource');
        $source = 'bilibili';
        if ($value === 'local') {
            $source = 'local';
        } elseif ($value === 'custom' || $value === 'upyun') {
            $source = 'custom';
        }
        self::$cdnSourceCache = $source;
        return $source;
    }

    /**
     * 获取自定义 CDN 链接前缀
     *
     * @return string
     */
    public static function getCdnPrefix(): string
    {
        if (self::$cdnPrefixCache !== null) {
            return self::$cdnPrefixCache;
        }
        $prefix = trim((string) self::getOption('owoCdnCustom'));
        if ($prefix === '') {
            $prefix = self::DEFAULT_CUSTOM_CDN;
        }
        self::$cdnPrefixCache = rtrim($prefix, '/');
        return self::$cdnPrefixCache;
    }

    /**
     * 加载内置表情数据（assets/OwO.json）
     *
     * @return array<string,array{type:string,container:array<int,array>}>
     */
    public static function getBuiltinData(): array
    {
        if (self::$builtinCache !== null) {
            return self::$builtinCache;
        }
        self::$builtinCache = [];
        $file = dirname(__DIR__) . '/assets/OwO.json';
        if (!is_file($file)) {
            return self::$builtinCache;
        }
        $raw = file_get_contents($file);
        if ($raw === false) {
            return self::$builtinCache;
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return self::$builtinCache;
        }
        foreach ($data as $folder => $package) {
            $folderName = (string) $folder;
            if ($folderName === '' || !is_array($package)) {
                continue;
            }
            if (!isset($package['container']) || !is_array($package['container'])) {
                continue;
            }
            $type = isset($package['type']) ? (string) $package['type'] : 'image';
            $items = [];
            foreach ($package['container'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $items[] = self::normalizeItem($item, $folderName, $type);
            }
            self::$builtinCache[$folderName] = [
                'type'      => $type,
                'container' => $items,
            ];
        }
        return self::$builtinCache;
    }

    /**
     * 获取全部内置系列名称
     *
     * @return array<int,string>
     */
    public static function getBuiltinFolders(): array
    {
        return array_keys(self::getBuiltinData());
    }

    /**
     * 获取后台默认启用系列（未配置时默认启用全部内置系列）
     *
     * @return array<int,string>
     */
    public static function getEnabledFolders(): array
    {
        $all = self::getBuiltinFolders();
        $value = self::getOption('owoDefaultEnabled');
        if (is_string($value)) {
            $value = [$value];
        }
        if (!is_array($value)) {
            return $all;
        }
        $enabled = [];
        foreach ($all as $folder) {
            if (in_array($folder, $value, true)) {
                $enabled[] = $folder;
            }
        }
        return $enabled;
    }

    /**
     * 解析并规范化单个 owo 表情项
     *
     * 仅图片表情生成 owo 短代码；颜文字、原生 emoji 等文字表情直接插入原文，不走短代码。
     *
     * @param array  $item   原始表情项
     * @param string $folder 所属系列名称
     * @param string $type   系列类型（image 为图片表情，其他为文字/字符表情）
     * @return array{icon:string,upyun:string,path:string,data:string,text:string}
     */
    private static function normalizeItem(array $item, string $folder, string $type = 'image'): array
    {
        $text  = isset($item['text']) ? trim((string) $item['text']) : '';
        $data  = isset($item['data']) ? trim((string) $item['data']) : '';
        $icon  = isset($item['icon']) ? trim((string) $item['icon']) : '';
        $upyun = isset($item['upyun']) ? trim((string) $item['upyun']) : '';
        $path  = isset($item['path']) ? trim((string) $item['path']) : '';

        if ($icon !== '' && stripos($icon, '<img') !== false) {
            $icon = self::extractImgSrc($icon);
        }

        if ($type === 'image') {
            if ($data === '' && $text !== '' && $folder !== '') {
                $data = '::(' . $folder . ':' . $text . ')';
            }
        } else {
            $data = '';
        }

        if ($path === '') {
            if ($upyun !== '') {
                $path = self::extractPath($upyun);
            } elseif ($icon !== '' && !self::isAbsoluteOrRoot($icon)) {
                $path = $icon;
            }
        }

        return [
            'icon'  => $icon,
            'upyun' => $upyun,
            'path'  => $path,
            'data'  => $data,
            'text'  => $text,
        ];
    }

    /**
     * 加载自定义表情数据（主题 custom.json）
     *
     * @return array<string,array{type:string,container:array<int,array>}>
     */
    public static function getCustomData(): array
    {
        if (self::$customCache !== null) {
            return self::$customCache;
        }
        self::$customCache = [];
        $raw = self::getCustomJsonRaw();
        if ($raw === '') {
            return self::$customCache;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            return self::$customCache;
        }
        foreach ($decoded as $folder => $package) {
            $folderName = trim((string) $folder);
            if ($folderName === '' || !is_array($package)) {
                continue;
            }
            if (!isset($package['container']) || !is_array($package['container'])) {
                continue;
            }
            $type = isset($package['type']) ? (string) $package['type'] : 'image';
            $items = [];
            foreach ($package['container'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $normalized = self::normalizeItem($item, $folderName, $type);
                if (
                    $normalized['icon'] === ''
                    && $normalized['upyun'] === ''
                    && $normalized['data'] === ''
                    && $normalized['text'] === ''
                ) {
                    continue;
                }
                $items[] = $normalized;
            }
            if (empty($items)) {
                continue;
            }
            self::$customCache[$folderName] = [
                'type'      => $type,
                'container' => $items,
            ];
        }
        return self::$customCache;
    }

    /**
     * 合并内置与自定义表情包
     *
     * @param bool $filterEnabled 是否按后台「默认启用表情」过滤内置系列
     * @return array<string,array{type:string,container:array<int,array>}>
     */
    public static function mergeData(bool $filterEnabled = true): array
    {
        $builtin = self::getBuiltinData();
        $folders = $filterEnabled ? self::getEnabledFolders() : array_keys($builtin);
        $result  = [];
        foreach ($folders as $folder) {
            if (isset($builtin[$folder])) {
                $result[$folder] = $builtin[$folder];
            }
        }
        foreach (self::getCustomData() as $folder => $package) {
            if (isset($result[$folder])) {
                $result[$folder]['container'] = array_merge($result[$folder]['container'], $package['container']);
            } else {
                $result[$folder] = $package;
            }
        }
        return $result;
    }

    /**
     * 判断链接是否为绝对地址或根路径
     *
     * @param string $url 链接
     * @return bool
     */
    private static function isAbsoluteOrRoot(string $url): bool
    {
        if ($url === '') {
            return false;
        }
        if (preg_match('#^(?:https?:)?//#i', $url) === 1) {
            return true;
        }
        return $url[0] === '/';
    }

    /**
     * 从 img 标签字符串中提取 src
     *
     * @param string $html img 标签
     * @return string
     */
    private static function extractImgSrc(string $html): string
    {
        if (preg_match('/\bsrc\s*=\s*(?:"([^"]+)"|\'([^\']+)\'|([^\s>]+))/i', $html, $matches) === 1) {
            $src = '';
            if (isset($matches[1]) && $matches[1] !== '') {
                $src = $matches[1];
            } elseif (isset($matches[2]) && $matches[2] !== '') {
                $src = $matches[2];
            } elseif (isset($matches[3])) {
                $src = $matches[3];
            }
            return trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }
        return '';
    }

    /**
     * 从链接中提取相对路径
     *
     * @param string $url 链接
     * @return string
     */
    private static function extractPath(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $clean = preg_replace('/[?#].*$/', '', $url);
        if ($clean === null) {
            $clean = $url;
        }
        if (preg_match('#^(?:https?:)?//#i', $clean) === 1) {
            $parsed = parse_url($clean);
            if (is_array($parsed) && isset($parsed['path'])) {
                return ltrim((string) $parsed['path'], '/');
            }
            return '';
        }
        return ltrim($clean, '/');
    }

    /**
     * 规范化相对路径并逐段编码
     *
     * @param string $path 相对路径
     * @return string
     */
    private static function encodeRelativePath(string $path): string
    {
        $decoded  = rawurldecode(ltrim($path, '/'));
        $segments = explode('/', $decoded);
        $encoded  = [];
        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                continue;
            }
            $encoded[] = rawurlencode($segment);
        }
        return implode('/', $encoded);
    }

    /**
     * 按 CDN 源解析单个表情项图片地址
     *
     * @param array       $item   表情项
     * @param string|null $cdn    指定 CDN 源（默认读取后台配置）
     * @param string|null $prefix 指定自定义 CDN 前缀
     * @return string
     */
    public static function resolveItemUrl(array $item, ?string $cdn = null, ?string $prefix = null): string
    {
        $cdn   = $cdn ?? self::getCdnSource();
        $icon  = isset($item['icon']) ? trim((string) $item['icon']) : '';
        $upyun = isset($item['upyun']) ? trim((string) $item['upyun']) : '';
        $path  = isset($item['path']) ? trim((string) $item['path']) : '';

        if ($path === '') {
            if ($upyun !== '') {
                $path = self::extractPath($upyun);
            } elseif ($icon !== '' && !self::isAbsoluteOrRoot($icon)) {
                $path = $icon;
            }
        }

        if ($cdn === 'local') {
            if ($path !== '') {
                $encoded = self::encodeRelativePath($path);
                if ($encoded !== '') {
                    return self::getThemeUrl() . self::LOCAL_DIR . '/' . $encoded;
                }
            }
            if ($icon !== '') {
                if (self::isAbsoluteOrRoot($icon)) {
                    return $icon;
                }
                $encoded = self::encodeRelativePath($icon);
                if ($encoded !== '') {
                    return self::getThemeUrl() . '/' . $encoded;
                }
            }
            return $upyun;
        }

        if ($cdn === 'custom') {
            $base = $prefix !== null ? trim($prefix) : self::getCdnPrefix();
            $base = rtrim($base, '/');
            if ($base === '') {
                $base = self::DEFAULT_CUSTOM_CDN;
            }
            if ($path !== '') {
                $encoded = self::encodeRelativePath($path);
                if ($encoded !== '') {
                    return $base . '/' . $encoded;
                }
            }
            if ($icon !== '') {
                if (self::isAbsoluteOrRoot($icon)) {
                    return $icon;
                }
                $encoded = self::encodeRelativePath($icon);
                if ($encoded !== '') {
                    return $base . '/' . $encoded;
                }
            }
            return $upyun;
        }

        /* bilibili */
        if ($icon !== '') {
            if (self::isAbsoluteOrRoot($icon)) {
                return $icon;
            }
            $encoded = self::encodeRelativePath($icon);
            if ($encoded !== '') {
                return self::getThemeUrl() . self::LOCAL_DIR . '/' . $encoded;
            }
        }
        if ($upyun !== '') {
            if (self::isAbsoluteOrRoot($upyun)) {
                return $upyun;
            }
            $encoded = self::encodeRelativePath($upyun);
            if ($encoded !== '') {
                return self::getThemeUrl() . self::LOCAL_DIR . '/' . $encoded;
            }
        }
        return '';
    }

    /**
     * 输出给前端的表情数据（已按 CDN 源解析图片地址）
     *
     * @param bool $filterEnabled 是否按后台默认启用系列过滤
     * @return array<string,array{type:string,container:array<int,array>}>
     */
    public static function getResolvedData(bool $filterEnabled = true): array
    {
        $data   = self::mergeData($filterEnabled);
        $result = [];
        foreach ($data as $folder => $package) {
            $type    = isset($package['type']) ? (string) $package['type'] : 'image';
            $isImage = $type === 'image';
            $items   = [];
            foreach ($package['container'] as $item) {
                $out = [
                    'data' => isset($item['data']) ? (string) $item['data'] : '',
                    'text' => isset($item['text']) ? (string) $item['text'] : '',
                ];
                if ($isImage) {
                    $src = self::resolveItemUrl($item);
                    if ($src === '') {
                        continue;
                    }
                    $out['icon'] = $src;
                } else {
                    $out['icon'] = isset($item['icon']) ? (string) $item['icon'] : '';
                }
                $items[] = $out;
            }
            $result[$folder] = [
                'type'      => $type,
                'container' => $items,
            ];
        }
        return $result;
    }

    /**
     * 生成 owo 短代码 => 表情映射（包含全部内置系列与自定义表情）
     *
     * @return array<string,array{icon:string,text:string}>
     */
    public static function getShortcodeMap(): array
    {
        if (self::$shortcodeMapCache !== null) {
            return self::$shortcodeMapCache;
        }
        self::$shortcodeMapCache = [];
        $data = self::mergeData(false);
        foreach ($data as $package) {
            $type    = isset($package['type']) ? (string) $package['type'] : 'image';
            $isImage = $type === 'image';
            if (!$isImage) {
                /* 颜文字、原生 emoji 等文字表情直接输出原文，不参与短代码解析 */
                continue;
            }
            foreach ($package['container'] as $item) {
                $code = isset($item['data']) ? (string) $item['data'] : '';
                if ($code === '' || isset(self::$shortcodeMapCache[$code])) {
                    continue;
                }
                $src = $isImage ? self::resolveItemUrl($item) : (isset($item['icon']) ? (string) $item['icon'] : '');
                if ($src === '') {
                    continue;
                }
                self::$shortcodeMapCache[$code] = [
                    'icon' => $src,
                    'text' => isset($item['text']) ? (string) $item['text'] : '',
                ];
            }
        }
        return self::$shortcodeMapCache;
    }

    /**
     * 获取后台「默认启用表情」选项数据（含首行表情预览地址）
     *
     * @return array<string,array{label:string,bilibili:string,local:string,path:string,src:string,text:string}>
     */
    public static function getFolderPreviews(): array
    {
        $data    = self::getBuiltinData();
        $cdn     = self::getCdnSource();
        $prefix  = self::getCdnPrefix();
        $previews = [];
        foreach ($data as $folder => $package) {
            $first = null;
            foreach ($package['container'] as $item) {
                if (
                    (isset($item['icon']) && (string) $item['icon'] !== '')
                    || (isset($item['upyun']) && (string) $item['upyun'] !== '')
                    || (isset($item['path']) && (string) $item['path'] !== '')
                ) {
                    $first = $item;
                    break;
                }
            }
            if ($first === null) {
                continue;
            }
            $path = isset($first['path']) ? (string) $first['path'] : '';
            $label = in_array($folder, self::DYNAMIC_FOLDERS, true) ? $folder . '（动态）' : $folder;
            $previews[$folder] = [
                'label'    => $label,
                'bilibili' => self::resolveItemUrl($first, 'bilibili', ''),
                'local'    => self::resolveItemUrl($first, 'local', ''),
                'path'     => $path !== '' ? self::encodeRelativePath($path) : '',
                'src'      => self::resolveItemUrl($first, $cdn, $prefix),
                'text'     => isset($first['text']) ? (string) $first['text'] : '',
            ];
        }
        return $previews;
    }

    /**
     * 获取带配置指纹的 owo 数据接口地址
     *
     * @return string
     */
    public static function getApiUrl(): string
    {
        $jsonFile = dirname(__DIR__) . '/assets/OwO.json';
        $version  = is_file($jsonFile) ? (string) filemtime($jsonFile) : '0';
        $fingerprint = md5(implode('|', [
            self::getCdnSource(),
            self::getCdnPrefix(),
            implode(',', self::getEnabledFolders()),
            md5(self::getCustomJsonRaw()),
            $version,
        ]));
        return self::getThemeUrl() . '/libs/OwoApi.php?v=' . substr($fingerprint, 0, 12);
    }
}
