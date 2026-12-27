<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 视频封面解析与缓存
 *
 * 入口：?action=videoCover&src=<视频地址>
 * - H5 本地视频：检测到服务器安装 ffmpeg 时截取首帧生成 480px 封面永久缓存并直接输出
 * - Bilibili / YouTube 封面在 AuthorMedia 中直接解析为图片地址并走 ThumbCache，不再经过本接口
 *
 * @package XPro
 */
class VideoCover
{
    /** 封面边长 */
    public const COVER_SIZE = 480;

    /** @var string|null ffmpeg 可执行路径缓存 */
    private static ?string $ffmpegBin = null;

    /**
     * 生成视频封面接口地址
     *
     * @param string $videoUrl 视频地址
     * @return string
     */
    public static function endpointUrl(string $videoUrl): string
    {
        $videoUrl = trim($videoUrl);
        if ($videoUrl === '') {
            return '';
        }
        $options = self::getOptions();
        $siteUrl = rtrim((string) ($options->siteUrl ?? ''), '/');
        $base = $siteUrl !== '' ? \Typecho\Common::url('/index.php', $siteUrl) : '/index.php';
        return $base . '?action=videoCover&src=' . rawurlencode($videoUrl);
    }

    /**
     * 解析 YouTube 视频静态封面地址
     *
     * @param string $videoUrl 视频地址
     * @return string
     */
    public static function youtubeThumbUrl(string $videoUrl): string
    {
        $id = self::extractYoutubeId($videoUrl);
        if ($id === '') {
            return '';
        }
        return 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg';
    }

    /**
     * 判断是否为本站上传目录的视频地址
     *
     * @param string $url 地址
     * @return bool
     */
    public static function isLocalUploadUrl(string $url): bool
    {
        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            return false;
        }
        $host = strtolower((string) ($parsed['host'] ?? ''));
        $siteHost = strtolower((string) parse_url((string) (self::getOptions()->siteUrl ?? ''), PHP_URL_HOST));
        if ($host !== '' && $siteHost !== '' && $host !== $siteHost) {
            return false;
        }
        $path = (string) ($parsed['path'] ?? '');
        return strpos($path, '/usr/uploads/') !== false;
    }

    /**
     * 检测服务器是否可用 ffmpeg
     *
     * @return bool
     */
    public static function hasFfmpeg(): bool
    {
        return self::ffmpegBin() !== '';
    }

    /**
     * 输出视频封面（?action=videoCover）
     *
     * @param \Widget\Archive $archive 文章归档对象
     * @return void
     */
    public static function output($archive): void
    {
        $src = (string) $archive->request->get('src', '');
        $url = trim(html_entity_decode($src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || !preg_match('#^https?://#i', $url)) {
            self::notFound($archive);
            return;
        }
        // H5 本地视频：ffmpeg 截取首帧
        if (self::hasFfmpeg() && self::isLocalUploadUrl($url)) {
            $local = self::resolveLocalVideoPath($url);
            if ($local !== '') {
                $file = self::ensureFfmpegCover($local, $url);
                if ($file !== '') {
                    ThumbCache::serveCached($file, $url);
                    return;
                }
            }
        }
        self::notFound($archive);
    }

    /**
     * 从 YouTube 地址提取视频 ID
     *
     * @param string $url 视频地址
     * @return string
     */
    private static function extractYoutubeId(string $url): string
    {
        $parsed = parse_url($url);
        if (!is_array($parsed)) {
            return '';
        }
        $host = strtolower((string) ($parsed['host'] ?? ''));
        if ($host === '') {
            return '';
        }
        if (strpos($host, 'youtu.be') !== false) {
            $id = trim((string) ($parsed['path'] ?? ''), '/');
            return preg_match('/^[A-Za-z0-9_-]{6,}$/', $id) ? $id : '';
        }
        if (strpos($host, 'youtube.com') !== false || strpos($host, 'youtube-nocookie.com') !== false) {
            parse_str((string) ($parsed['query'] ?? ''), $query);
            $v = trim((string) ($query['v'] ?? ''));
            if ($v !== '' && preg_match('/^[A-Za-z0-9_-]{6,}$/', $v)) {
                return $v;
            }
            $path = (string) ($parsed['path'] ?? '');
            if (preg_match('#/(?:embed|shorts|live|v)/([A-Za-z0-9_-]{6,})#', $path, $match)) {
                return $match[1];
            }
        }
        return '';
    }

    /**
     * 解析本地上传视频绝对路径
     *
     * @param string $url 视频地址
     * @return string
     */
    private static function resolveLocalVideoPath(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $pos = strpos($path, '/usr/uploads/');
        if ($pos === false) {
            return '';
        }
        $relative = substr($path, $pos);
        $uploadRoot = defined('__TYPECHO_UPLOAD_ROOT_DIR__') ? (string) __TYPECHO_UPLOAD_ROOT_DIR__ : (string) __TYPECHO_ROOT_DIR__;
        $uploadsBase = realpath($uploadRoot . '/usr/uploads');
        $source = realpath($uploadRoot . $relative);
        if ($uploadsBase === false || $source === false || !is_file($source)) {
            return '';
        }
        if (strpos($source, $uploadsBase . DIRECTORY_SEPARATOR) !== 0) {
            return '';
        }
        return $source;
    }

    /**
     * 使用 ffmpeg 截取视频首帧并永久缓存
     *
     * @param string $source   本地视频文件
     * @param string $videoUrl 视频地址（缓存 key）
     * @return string 封面文件路径，失败返回空字符串
     */
    private static function ensureFfmpegCover(string $source, string $videoUrl): string
    {
        $bin = self::ffmpegBin();
        if ($bin === '') {
            return '';
        }
        $uploadRoot = defined('__TYPECHO_UPLOAD_ROOT_DIR__') ? (string) __TYPECHO_UPLOAD_ROOT_DIR__ : (string) __TYPECHO_ROOT_DIR__;
        $cacheDir = rtrim($uploadRoot, '/\\') . '/usr/uploads/.xpro-thumbs';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        if (!is_dir($cacheDir) || !is_writable($cacheDir)) {
            return '';
        }
        $target = $cacheDir . '/ffmpeg-' . md5($videoUrl) . '-' . self::COVER_SIZE . '.jpg';
        if (is_file($target) && @filesize($target) > 0) {
            return $target;
        }
        $tmp = $target . '.' . getmypid() . '.' . mt_rand(1000, 9999) . '.tmp.jpg';
        $vf = 'scale=' . self::COVER_SIZE . ':' . self::COVER_SIZE . ':force_original_aspect_ratio=increase,crop=' . self::COVER_SIZE . ':' . self::COVER_SIZE;
        $cmd = escapeshellarg($bin)
            . ' -y -ss 0.1 -i ' . escapeshellarg($source)
            . ' -frames:v 1 -vf ' . escapeshellarg($vf)
            . ' -q:v 3 ' . escapeshellarg($tmp) . ' 2>&1';
        $output = [];
        $code = 1;
        @exec($cmd, $output, $code);
        if ($code !== 0 || !is_file($tmp) || @filesize($tmp) <= 0) {
            @unlink($tmp);
            return '';
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            return is_file($target) ? $target : '';
        }
        @chmod($target, 0644);
        return $target;
    }

    /**
     * 查找 ffmpeg 可执行文件路径
     *
     * @return string
     */
    private static function ffmpegBin(): string
    {
        if (self::$ffmpegBin !== null) {
            return self::$ffmpegBin;
        }
        self::$ffmpegBin = '';
        if (!function_exists('exec')) {
            return self::$ffmpegBin;
        }
        $output = [];
        $code = 1;
        if (stripos(PHP_OS_FAMILY, 'Windows') !== false) {
            @exec('where ffmpeg 2>NUL', $output, $code);
        } else {
            @exec('command -v ffmpeg 2>/dev/null', $output, $code);
        }
        if ($code === 0 && !empty($output[0])) {
            $bin = trim((string) $output[0]);
            if ($bin !== '' && is_file($bin)) {
                self::$ffmpegBin = $bin;
            }
        }
        return self::$ffmpegBin;
    }

    /**
     * 获取主题选项单例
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
     * 输出 404
     *
     * @param \Widget\Archive|null $archive 文章归档对象
     * @return void
     */
    private static function notFound($archive = null): void
    {
        if (is_object($archive) && isset($archive->response) && method_exists($archive->response, 'setStatus')) {
            $archive->response->setStatus(404);
        }
        http_response_code(404);
        header('Content-Type: text/plain; charset=UTF-8');
        echo 'Not Found';
    }
}
