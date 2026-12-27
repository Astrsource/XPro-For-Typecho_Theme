<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 图片缩略图 / 远程图片代理缓存
 *
 * - 本地图片：GD 生成正方形缩略图并永久缓存到 usr/uploads/.xpro-thumbs
 * - 远程图片：服务端无 Referer 抓取（绕过防盗链），原图与缩略图均永久缓存到本地
 * - 入口：?action=mediaThumb&src=<url>&w=480（&full=1 输出远程原图；兼容 &cid=附件ID）
 *
 * @package XPro
 */
class ThumbCache
{
    /** 默认缩略图边长 */
    public const DEFAULT_SIZE = 480;

    /** 缩略图压缩质量 */
    private const QUALITY = 82;

    /** 远程图片最大体积（字节） */
    private const MAX_REMOTE_BYTES = 20971520;

    /** 远程请求超时（秒） */
    private const REMOTE_TIMEOUT = 10;

    /** 允许的图片扩展名 */
    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'jfif', 'png', 'gif', 'webp', 'bmp', 'avif'];

    /** 可裁剪缓存（真实后缀、内容稳定）的图片扩展名 */
    private const CACHEABLE_EXTENSIONS = ['jpg', 'jpeg', 'jfif', 'png', 'gif', 'webp', 'bmp', 'avif'];

    /**
     * 判断图片地址是否带真实图片后缀（可安全裁剪缓存）
     *
     * 无后缀的随机 API 图片（如 /?img=random、/800/400）每次返回内容都可能不同，
     * 不进行裁剪与缓存，直接使用原地址。
     *
     * @param string $url 图片地址
     * @return bool
     */
    public static function isCacheableImageUrl(string $url): bool
    {
        $url = self::normalizeUrl($url);
        if ($url === '') {
            return false;
        }
        $path = (string) parse_url($url, PHP_URL_PATH);
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, self::CACHEABLE_EXTENSIONS, true);
    }

    /**
     * 生成缩略图地址（仅真实图片后缀才走裁剪缓存，否则直接返回原地址）
     *
     * @param string $url  图片地址
     * @param int    $size 缩略图边长
     * @return string
     */
    public static function thumbUrl(string $url, int $size = self::DEFAULT_SIZE): string
    {
        $url = self::normalizeUrl($url);
        if ($url === '') {
            return '';
        }
        if (!self::isCacheableImageUrl($url)) {
            return $url;
        }
        $size = max(120, min(960, $size));
        return self::endpointBase() . '?action=mediaThumb&src=' . rawurlencode($url) . '&w=' . $size;
    }

    /**
     * 生成远程图片原图代理地址（本地图片、非真实后缀图片直接返回原地址）
     *
     * @param string $url 图片地址
     * @return string
     */
    public static function fullUrl(string $url): string
    {
        $url = self::normalizeUrl($url);
        if ($url === '' || !self::isRemoteUrl($url) || !self::isCacheableImageUrl($url)) {
            return $url;
        }
        return self::endpointBase() . '?action=mediaThumb&src=' . rawurlencode($url) . '&full=1&v=2';
    }

    /**
     * 是否为远程图片地址
     *
     * @param string $url 图片地址
     * @return bool
     */
    public static function isRemoteUrl(string $url): bool
    {
        $url = self::normalizeUrl($url);
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $siteHost = self::getSiteHost();
        return $host !== '' && $host !== $siteHost;
    }

    /**
     * 规范化图片地址（相对地址补全站点域名、协议相对补 https、过滤非法协议与占位符）
     *
     * @param string $url 原始地址
     * @return string 非法地址返回空字符串
     */
    public static function normalizeUrl(string $url): string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $url = trim($url, "\"'<> \t\r\n");
        if ($url === '' || strpos($url, '{') !== false || strpos($url, '}') !== false) {
            return '';
        }
        if (preg_match('#^(?:javascript|data|mailto|tel|blob|file):#i', $url)) {
            return '';
        }
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        }
        if (strpos($url, '/') === 0) {
            $siteUrl = rtrim((string) (self::getOptions()->siteUrl ?? ''), '/');
            if ($siteUrl !== '') {
                $url = \Typecho\Common::url($url, $siteUrl);
            }
            return $url;
        }
        if (!preg_match('#^https?://#i', $url)) {
            if (stripos($url, 'usr/uploads/') === 0) {
                $siteUrl = rtrim((string) (self::getOptions()->siteUrl ?? ''), '/');
                if ($siteUrl !== '') {
                    $url = \Typecho\Common::url('/' . $url, $siteUrl);
                }
                return $url;
            }
            return '';
        }
        return $url;
    }

    /**
     * 输出缩略图 / 远程原图（?action=mediaThumb）
     *
     * @param \Widget\Archive $archive 文章归档对象
     * @return void
     */
    public static function output($archive): void
    {
        $cid = (int) $archive->request->get('cid', 0);
        $src = (string) $archive->request->get('src', '');
        $full = (string) $archive->request->get('full', '') === '1';
        $size = (int) $archive->request->get('w', self::DEFAULT_SIZE);
        $size = max(120, min(960, $size));

        $url = '';
        if ($cid > 0) {
            $url = self::getAttachmentUrl($cid);
        } elseif ($src !== '') {
            $url = self::normalizeUrl($src);
        }
        if ($url === '') {
            self::notFound($archive);
            return;
        }
        // 仅真实有后缀、内容稳定的图片才进行裁剪缓存；随机 API 图直接回源
        if (!self::isCacheableImageUrl($url)) {
            self::redirect($url);
            return;
        }

        // 本地图片
        $localFile = self::resolveLocalPath($url);
        if ($localFile !== '') {
            $ext = strtolower((string) pathinfo($localFile, PATHINFO_EXTENSION));
            if ($full || !in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                self::redirect($url);
                return;
            }
            $thumb = self::ensureLocalThumb($localFile, $size);
            if ($thumb === '') {
                self::redirect($url);
                return;
            }
            self::serveFile($thumb, self::mimeFromFile($thumb), $url);
            return;
        }

        // 非本站上传的远程图片
        if (!self::isRemoteUrl($url) || !self::isSafeRemoteUrl($url)) {
            self::redirect($url);
            return;
        }
        $remote = self::ensureRemoteOriginal($url, $full);
        if ($remote === null) {
            self::redirect($url);
            return;
        }
        if ($full) {
            self::serveFile($remote['file'], $remote['mime'], $url);
            return;
        }
        $ext = strtolower((string) pathinfo($remote['file'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::IMAGE_EXTENSIONS, true)) {
            self::serveFile($remote['file'], $remote['mime'], $url);
            return;
        }
        $thumb = self::ensureRemoteThumb($url, $remote['file'], $size);
        if ($thumb === '') {
            self::serveFile($remote['file'], $remote['mime'], $url);
            return;
        }
        self::serveFile($thumb, self::mimeFromFile($thumb), $url);
    }

    /**
     * 获取附件对应的原始 URL
     *
     * @param int $cid 附件 CID
     * @return string
     */
    private static function getAttachmentUrl(int $cid): string
    {
        try {
            $db = \Typecho\Db::get();
            $row = $db->fetchRow(
                $db->select('text')->from('table.contents')
                    ->where('cid = ?', $cid)
                    ->where('type = ?', 'attachment')
                    ->where('status = ?', 'publish')
                    ->limit(1)
            );
            if (!$row) {
                return '';
            }
            $meta = json_decode((string) $row['text'], true);
            if (!is_array($meta)) {
                return '';
            }
            $options = self::getOptions();
            $uploadUrlPrefix = defined('__TYPECHO_UPLOAD_URL__') ? (string) __TYPECHO_UPLOAD_URL__ : (string) ($options->siteUrl ?? '');
            $url = trim((string) ($meta['url'] ?? ''));
            if ($url === '') {
                $path = (string) ($meta['path'] ?? '');
                if ($path !== '') {
                    $url = \Typecho\Common::url($path, $uploadUrlPrefix);
                }
            }
            return self::normalizeUrl($url);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 解析本地上传文件绝对路径（仅允许本站 usr/uploads 下的文件）
     *
     * @param string $url 图片地址
     * @return string 非本地文件返回空字符串
     */
    private static function resolveLocalPath(string $url): string
    {
        $options = self::getOptions();
        $siteUrl = rtrim((string) ($options->siteUrl ?? ''), '/');
        $uploadUrlPrefix = defined('__TYPECHO_UPLOAD_URL__') ? rtrim((string) __TYPECHO_UPLOAD_URL__, '/') : $siteUrl;
        $path = '';
        if ($uploadUrlPrefix !== '' && stripos($url, $uploadUrlPrefix . '/') === 0) {
            $path = substr($url, strlen($uploadUrlPrefix));
        } else {
            $urlHost = strtolower((string) parse_url($url, PHP_URL_HOST));
            $siteHost = self::getSiteHost();
            if ($urlHost !== '' && $siteHost !== '' && $urlHost !== $siteHost) {
                return '';
            }
            $parsedPath = (string) parse_url($url, PHP_URL_PATH);
            $pos = strpos($parsedPath, '/usr/uploads/');
            if ($pos !== false) {
                $path = substr($parsedPath, $pos);
            }
        }
        if ($path === '' || strpos($path, '/usr/uploads/') !== 0) {
            return '';
        }
        $uploadRoot = defined('__TYPECHO_UPLOAD_ROOT_DIR__') ? (string) __TYPECHO_UPLOAD_ROOT_DIR__ : (string) __TYPECHO_ROOT_DIR__;
        $uploadsBase = realpath($uploadRoot . '/usr/uploads');
        $source = realpath($uploadRoot . $path);
        if ($uploadsBase === false || $source === false || !is_file($source)) {
            return '';
        }
        if (strpos($source, $uploadsBase . DIRECTORY_SEPARATOR) !== 0) {
            return '';
        }
        return $source;
    }

    /**
     * 获取/生成并缓存本地图片缩略图
     *
     * @param string $source 源文件
     * @param int    $size   边长
     * @return string 缩略图文件路径，失败返回空字符串
     */
    private static function ensureLocalThumb(string $source, int $size): string
    {
        $cacheDir = self::cacheDir();
        if ($cacheDir === '') {
            return '';
        }
        $target = $cacheDir . '/local-' . md5($source) . '-' . $size . '.' . self::thumbFormat();
        $sourceMtime = (int) (@filemtime($source) ?: 0);
        $targetMtime = is_file($target) ? (int) (@filemtime($target) ?: 0) : 0;
        if ($targetMtime > 0 && $targetMtime >= $sourceMtime && @filesize($target) > 0) {
            return $target;
        }
        if (!self::generateSquareThumb($source, $target, $size)) {
            return '';
        }
        return $target;
    }

    /**
     * 获取/生成并缓存远程图片缩略图
     *
     * @param string $url    远程地址
     * @param string $source 已缓存的原图文件
     * @param int    $size   边长
     * @return string 缩略图文件路径，失败返回空字符串
     */
    private static function ensureRemoteThumb(string $url, string $source, int $size): string
    {
        $cacheDir = self::cacheDir();
        if ($cacheDir === '') {
            return '';
        }
        $target = $cacheDir . '/remote-' . md5($url) . '-' . $size . '.' . self::thumbFormat();
        if (is_file($target) && @filesize($target) > 0) {
            return $target;
        }
        if (!self::generateSquareThumb($source, $target, $size)) {
            return '';
        }
        return $target;
    }

    /**
     * 确保远程原图已缓存到本地（永久缓存）
     *
     * @param string $url  远程地址
     * @param bool   $full 是否为原图（full=1）请求
     * @return array{file: string, mime: string}|null
     */
    private static function ensureRemoteOriginal(string $url, bool $full = false): ?array
    {
        $cacheDir = self::cacheDir();
        if ($cacheDir === '') {
            return null;
        }
        $hash = md5($url);
        // 原图请求优先使用独立缓存的真实原图（避免旧缓存被 CDN 转码为 webp/avif 丢失实况视频）
        if ($full) {
            $origFiles = glob($cacheDir . '/remote-' . $hash . '-orig.*') ?: [];
            foreach ($origFiles as $file) {
                if (is_file($file) && @filesize($file) > 0) {
                    return ['file' => $file, 'mime' => self::mimeFromFile($file)];
                }
            }
        }
        $existing = glob($cacheDir . '/remote-' . $hash . '.*') ?: [];
        if (!$full && empty($existing)) {
            // 仅存在原图缓存时直接复用，避免重复下载
            $existing = glob($cacheDir . '/remote-' . $hash . '-orig.*') ?: [];
        }
        $expectedExt = self::urlExt($url);
        foreach ($existing as $file) {
            if (!is_file($file) || @filesize($file) <= 0) {
                continue;
            }
            $item = ['file' => $file, 'mime' => self::mimeFromFile($file)];
            if (!$full) {
                return $item;
            }
            $fileExt = self::normalizeExt((string) pathinfo($file, PATHINFO_EXTENSION));
            if ($expectedExt === '' || $fileExt === $expectedExt) {
                return $item;
            }
        }
        // full=1 时旧缓存可能是 CDN 转码后的 webp（已丢失内嵌视频），需重新下载真实原图
        $downloaded = self::downloadRemote($url, $cacheDir, $full ? '-orig' : '');
        if ($downloaded === null) {
            return null;
        }
        return $downloaded;
    }

    /**
     * 下载远程图片并校验为真实图片，保存到本地缓存
     *
     * @param string $url      远程地址
     * @param string $cacheDir 缓存目录
     * @return array{file: string, mime: string}|null
     */
    private static function downloadRemote(string $url, string $cacheDir, string $suffix = ''): ?array
    {
        $tmp = $cacheDir . '/remote-' . md5($url) . $suffix . '.' . getmypid() . '.' . mt_rand(1000, 9999) . '.tmp';
        $currentUrl = $url;
        $maxRedirects = 3;
        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            if (!self::isSafeRemoteUrl($currentUrl)) {
                @unlink($tmp);
                return null;
            }
            $result = self::httpGet($currentUrl, $tmp);
            if ($result === null) {
                @unlink($tmp);
                return null;
            }
            if ($result['redirect'] !== '') {
                if ($hop === $maxRedirects) {
                    @unlink($tmp);
                    return null;
                }
                $currentUrl = $result['redirect'];
                continue;
            }
            if ($result['status'] !== 200 || !is_file($tmp) || @filesize($tmp) <= 0 || @filesize($tmp) > self::MAX_REMOTE_BYTES) {
                @unlink($tmp);
                return null;
            }
            break;
        }
        $info = @getimagesize($tmp);
        if (!is_array($info) || empty($info[0]) || empty($info[1]) || empty($info[2])) {
            @unlink($tmp);
            return null;
        }
        $ext = self::extFromImageType((int) $info[2]);
        if ($ext === '') {
            @unlink($tmp);
            return null;
        }
        $mime = (string) ($info['mime'] ?? '');
        if ($mime === '' || strpos($mime, 'image/') !== 0) {
            $mime = self::mimeFromExt($ext);
        }
        $target = $cacheDir . '/remote-' . md5($url) . $suffix . '.' . $ext;
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            return null;
        }
        @chmod($target, 0644);
        return ['file' => $target, 'mime' => $mime];
    }

    /**
     * 发起无 Referer 的 HTTP GET 请求（用于绕过远程图片防盗链）
     *
     * @param string $url  地址
     * @param string $dest 下载目标临时文件
     * @return array{status: int, redirect: string}|null
     */
    private static function httpGet(string $url, string $dest): ?array
    {
        $ua = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';
        if (function_exists('curl_init')) {
            $fp = @fopen($dest, 'wb');
            if ($fp === false) {
                return null;
            }
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_FILE            => $fp,
                CURLOPT_FOLLOWLOCATION  => false,
                CURLOPT_CONNECTTIMEOUT  => 5,
                CURLOPT_TIMEOUT         => self::REMOTE_TIMEOUT,
                CURLOPT_USERAGENT       => $ua,
                CURLOPT_HTTPHEADER      => [
                    'Accept: image/jpeg,image/png,image/gif,*/*;q=0.8',
                    'Accept-Language: zh-CN,zh;q=0.9,en;q=0.8',
                ],
                CURLOPT_SSL_VERIFYPEER  => false,
                CURLOPT_SSL_VERIFYHOST  => 0,
                CURLOPT_REFERER         => '',
            ]);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            fclose($fp);
            if ($ok === false) {
                return null;
            }
            if ($status >= 300 && $status < 400) {
                return ['status' => $status, 'redirect' => $location !== '' ? $location : ''];
            }
            return ['status' => $status, 'redirect' => ''];
        }
        // 无 cURL 时的兜底实现（不跟随重定向）
        $context = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => self::REMOTE_TIMEOUT,
                'user_agent'    => $ua,
                'follow_location' => 0,
                'max_redirects' => 1,
                'header'        => "Accept: image/jpeg,image/png,image/gif,*/*;q=0.8\r\n",
            ],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false],
        ]);
        $fp = @fopen($url, 'rb', false, $context);
        if ($fp === false) {
            return null;
        }
        $meta = stream_get_meta_data($fp);
        $headers = [];
        if (!empty($meta['wrapper_data']) && is_array($meta['wrapper_data'])) {
            $headers = $meta['wrapper_data'];
        }
        $status = 200;
        if (!empty($headers[0]) && preg_match('#HTTP/\S+\s+(\d{3})#', (string) $headers[0], $m)) {
            $status = (int) $m[1];
        }
        if ($status >= 300 && $status < 400) {
            fclose($fp);
            return ['status' => $status, 'redirect' => ''];
        }
        $body = stream_get_contents($fp, self::MAX_REMOTE_BYTES + 1);
        fclose($fp);
        if ($body === false || strlen($body) > self::MAX_REMOTE_BYTES) {
            return null;
        }
        return @file_put_contents($dest, $body) !== false ? ['status' => $status, 'redirect' => ''] : null;
    }

    /**
     * 校验远程地址是否安全（仅 http/https，且解析到公网 IP，防止 SSRF）
     *
     * @param string $url 地址
     * @return bool
     */
    private static function isSafeRemoteUrl(string $url): bool
    {
        if (!preg_match('#^https?://#i', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host'])) {
            return false;
        }
        $host = strtolower((string) $parts['host']);
        if ($host === 'localhost' || substr($host, -6) === '.local') {
            return false;
        }
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $v4 = @gethostbynamel($host);
            if (is_array($v4)) {
                $ips = array_merge($ips, $v4);
            }
            if (function_exists('dns_get_record')) {
                $records = @dns_get_record($host, DNS_AAAA);
                if (is_array($records)) {
                    foreach ($records as $record) {
                        if (!empty($record['ipv6'])) {
                            $ips[] = (string) $record['ipv6'];
                        }
                    }
                }
            }
        }
        if (empty($ips)) {
            return false;
        }
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }
        return true;
    }

    /**
     * 生成正方形居中裁剪缩略图
     *
     * @param string $source 源图片
     * @param string $target 目标文件
     * @param int    $size   边长
     * @return bool
     */
    private static function generateSquareThumb(string $source, string $target, int $size): bool
    {
        if (!extension_loaded('gd')) {
            return false;
        }
        $info = @getimagesize($source);
        if (!is_array($info) || empty($info[0]) || empty($info[1])) {
            return false;
        }
        $width = (int) $info[0];
        $height = (int) $info[1];
        $imageType = (int) $info[2];
        if ($width <= 0 || $height <= 0 || $width > 12000 || $height > 12000) {
            return false;
        }
        if ((float) $width * (float) $height * 5 > 160 * 1024 * 1024) {
            return false;
        }
        $src = self::createImageFromFile($source, $imageType);
        if (!$src) {
            return false;
        }
        if (!imageistruecolor($src) && function_exists('imagepalettetotruecolor')) {
            @imagepalettetotruecolor($src);
        }
        $dst = imagecreatetruecolor($size, $size);
        if (!$dst) {
            imagedestroy($src);
            return false;
        }
        $isWebp = substr($target, -5) === '.webp';
        if ($isWebp) {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $bg = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        } else {
            $bg = imagecolorallocate($dst, 255, 255, 255);
        }
        imagefill($dst, 0, 0, $bg);
        $side = min($width, $height);
        $sx = (int) floor(($width - $side) / 2);
        $sy = (int) floor(($height - $side) / 2);
        imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $size, $size, $side, $side);
        $tmp = $target . '.' . getmypid() . '.' . mt_rand(1000, 9999) . '.tmp';
        $ok = $isWebp ? @imagewebp($dst, $tmp, self::QUALITY) : @imagejpeg($dst, $tmp, self::QUALITY);
        imagedestroy($dst);
        imagedestroy($src);
        if (!$ok || !is_file($tmp) || @filesize($tmp) === 0) {
            @unlink($tmp);
            return false;
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            return is_file($target);
        }
        @chmod($target, 0644);
        return true;
    }

    /**
     * 按图片类型创建 GD 资源
     *
     * @param string $file      图片文件
     * @param int    $imageType IMAGETYPE_* 常量
     * @return resource|\GdImage|false
     */
    private static function createImageFromFile(string $file, int $imageType)
    {
        $image = false;
        if ($imageType === IMAGETYPE_JPEG && function_exists('imagecreatefromjpeg')) {
            $image = @imagecreatefromjpeg($file);
        } elseif ($imageType === IMAGETYPE_PNG && function_exists('imagecreatefrompng')) {
            $image = @imagecreatefrompng($file);
        } elseif ($imageType === IMAGETYPE_GIF && function_exists('imagecreatefromgif')) {
            $image = @imagecreatefromgif($file);
        } elseif ($imageType === IMAGETYPE_WEBP && function_exists('imagecreatefromwebp')) {
            $image = @imagecreatefromwebp($file);
        } elseif ($imageType === IMAGETYPE_BMP && function_exists('imagecreatefrombmp')) {
            $image = @imagecreatefrombmp($file);
        } elseif (defined('IMAGETYPE_AVIF') && $imageType === IMAGETYPE_AVIF && function_exists('imagecreatefromavif')) {
            $image = @imagecreatefromavif($file);
        }
        if (!$image) {
            $data = @file_get_contents($file);
            if ($data !== false && $data !== '') {
                $image = @imagecreatefromstring($data);
            }
        }
        return $image;
    }

    /**
     * 输出已缓存的图片文件（供其他模块复用）
     *
     * @param string $file        文件路径
     * @param string $fallbackUrl 文件不存在时的回退地址
     * @return void
     */
    public static function serveCached(string $file, string $fallbackUrl = ''): void
    {
        self::serveFile($file, self::mimeFromFile($file), $fallbackUrl);
    }

    /**
     * 输出静态缓存文件
     *
     * @param string $file        文件路径
     * @param string $mime        MIME 类型
     * @param string $fallbackUrl 文件不存在时的回退地址
     * @return void
     */
    private static function serveFile(string $file, string $mime, string $fallbackUrl): void
    {
        if (!is_file($file) || @filesize($file) <= 0) {
            self::redirect($fallbackUrl);
            return;
        }
        $mtime = (int) (@filemtime($file) ?: time());
        $length = (int) @filesize($file);
        $etag = '"' . md5($file . '|' . $mtime . '|' . $length) . '"';
        if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
            header('ETag: ' . $etag);
            http_response_code(304);
            return;
        }
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . $length);
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
        header('ETag: ' . $etag);
        header('X-Content-Type-Options: nosniff');
        readfile($file);
    }

    /**
     * 获取/创建缓存目录
     *
     * @return string 失败返回空字符串
     */
    private static function cacheDir(): string
    {
        $uploadRoot = defined('__TYPECHO_UPLOAD_ROOT_DIR__') ? (string) __TYPECHO_UPLOAD_ROOT_DIR__ : (string) __TYPECHO_ROOT_DIR__;
        $dir = rtrim($uploadRoot, '/\\') . '/usr/uploads/.xpro-thumbs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return is_dir($dir) && is_writable($dir) ? $dir : '';
    }

    /**
     * 缩略图输出格式（优先 WebP）
     *
     * @return string
     */
    private static function thumbFormat(): string
    {
        return function_exists('imagewebp') ? 'webp' : 'jpg';
    }

    /**
     * 构造缩略图接口基础地址
     *
     * @return string
     */
    private static function endpointBase(): string
    {
        $siteUrl = rtrim((string) (self::getOptions()->siteUrl ?? ''), '/');
        return $siteUrl !== '' ? \Typecho\Common::url('/index.php', $siteUrl) : '/index.php';
    }

    /**
     * 获取站点主机名
     *
     * @return string
     */
    private static function getSiteHost(): string
    {
        $host = (string) parse_url((string) (self::getOptions()->siteUrl ?? ''), PHP_URL_HOST);
        if ($host === '' && !empty($_SERVER['HTTP_HOST'])) {
            $host = (string) parse_url('http://' . (string) $_SERVER['HTTP_HOST'], PHP_URL_HOST);
        }
        return strtolower(rtrim($host, '.'));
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
     * 图片类型转扩展名
     *
     * @param int $imageType IMAGETYPE_* 常量
     * @return string
     */
    private static function extFromImageType(int $imageType): string
    {
        if ($imageType === IMAGETYPE_JPEG) {
            return 'jpg';
        }
        if ($imageType === IMAGETYPE_PNG) {
            return 'png';
        }
        if ($imageType === IMAGETYPE_GIF) {
            return 'gif';
        }
        if ($imageType === IMAGETYPE_WEBP) {
            return 'webp';
        }
        if ($imageType === IMAGETYPE_BMP) {
            return 'bmp';
        }
        if (defined('IMAGETYPE_AVIF') && $imageType === IMAGETYPE_AVIF) {
            return 'avif';
        }
        return '';
    }

    /**
     * 规范化图片扩展名（jpeg/jfif 统一为 jpg）
     *
     * @param string $ext 扩展名
     * @return string
     */
    private static function normalizeExt(string $ext): string
    {
        $ext = strtolower($ext);
        if ($ext === 'jpeg' || $ext === 'jfif') {
            return 'jpg';
        }
        return $ext;
    }

    /**
     * 取 URL 路径中的图片扩展名
     *
     * @param string $url 地址
     * @return string
     */
    private static function urlExt(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        return self::normalizeExt((string) pathinfo($path, PATHINFO_EXTENSION));
    }

    /**
     * 扩展名转 MIME
     *
     * @param string $ext 扩展名
     * @return string
     */
    private static function mimeFromExt(string $ext): string
    {
        $map = [
            'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'jfif' => 'image/jpeg',
            'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
            'bmp' => 'image/bmp', 'avif' => 'image/avif', 'svg' => 'image/svg+xml',
        ];
        return $map[strtolower($ext)] ?? 'application/octet-stream';
    }

    /**
     * 根据文件扩展名获取 MIME
     *
     * @param string $file 文件路径
     * @return string
     */
    private static function mimeFromFile(string $file): string
    {
        return self::mimeFromExt((string) pathinfo($file, PATHINFO_EXTENSION));
    }

    /**
     * 302 重定向
     *
     * @param string $url 目标地址
     * @return void
     */
    private static function redirect(string $url): void
    {
        header('Cache-Control: public, max-age=3600');
        header('Location: ' . $url, true, 302);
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
