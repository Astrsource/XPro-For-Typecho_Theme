<?php
declare(strict_types=1);

/**
 * 外链视频流代理
 *
 * 用于解决抖音、快手视频等直链的防盗链 Referer 校验问题：
 * 服务端请求上游时不携带 Referer，并将视频流（支持 Range 分段）透传给浏览器。
 *
 * 调用方式：
 *   /libs/VideoProxy.php?url=编码后的视频地址
 *
 * @package XPro
 */

$url = isset($_GET['url']) ? trim((string) $_GET['url']) : '';
if ($url === '') {
    http_response_code(400);
    exit('missing url');
}

/* ========== 地址安全校验（仅 http/https，禁止内网地址） ========== */

$parts = parse_url($url);
if (!$parts || !isset($parts['scheme'], $parts['host'])) {
    http_response_code(400);
    exit('invalid url');
}
$scheme = strtolower((string) $parts['scheme']);
if ($scheme !== 'http' && $scheme !== 'https') {
    http_response_code(400);
    exit('invalid scheme');
}
$host = strtolower(trim((string) $parts['host'], '[]'));
if ($host === '' || $host === 'localhost' || substr($host, -10) === '.localhost' || preg_match('/\.(?:local|internal)$/i', $host)) {
    http_response_code(400);
    exit('invalid host');
}
$ip = filter_var($host, FILTER_VALIDATE_IP);
if ($ip !== false && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
    http_response_code(400);
    exit('invalid host');
}
$port = isset($parts['port']) ? (int) $parts['port'] : 0;
if ($port !== 0 && $port !== 80 && $port !== 443) {
    http_response_code(400);
    exit('invalid port');
}

if (!function_exists('curl_init')) {
    http_response_code(500);
    exit('curl unavailable');
}

@set_time_limit(0);
while (ob_get_level() > 0) {
    ob_end_clean();
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$method = isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'HEAD' ? 'HEAD' : 'GET';
$range = isset($_SERVER['HTTP_RANGE']) ? trim((string) $_SERVER['HTTP_RANGE']) : '';

$upstreamStatus = 0;
$upHeaders = [];
$headersSent = false;

$sendHeaders = static function () use (&$upstreamStatus, &$upHeaders, &$headersSent): void {
    if ($headersSent) {
        return;
    }
    $headersSent = true;
    http_response_code($upstreamStatus ?: 200);
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Expose-Headers: Content-Length, Content-Range, Accept-Ranges, Content-Type');
    header('Content-Type: ' . ($upHeaders['content-type'] ?? 'video/mp4'));
    if (isset($upHeaders['content-length'])) {
        header('Content-Length: ' . $upHeaders['content-length']);
    }
    if (isset($upHeaders['content-range'])) {
        header('Content-Range: ' . $upHeaders['content-range']);
    }
    header('Accept-Ranges: bytes');
    if (isset($upHeaders['last-modified'])) {
        header('Last-Modified: ' . $upHeaders['last-modified']);
    }
    if (isset($upHeaders['etag'])) {
        header('ETag: ' . $upHeaders['etag']);
    }
    header('Cache-Control: private, max-age=300');
};

$requestHeaders = [
    'Accept: */*',
    'Accept-Encoding: identity',
    'Connection: close',
    'User-Agent: ' . ($_SERVER['HTTP_USER_AGENT'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'),
];
if ($range !== '') {
    $requestHeaders[] = 'Range: ' . $range;
}

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_MAXREDIRS => 5,
    CURLOPT_CONNECTTIMEOUT => 15,
    CURLOPT_TIMEOUT => 0,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_HTTPHEADER => $requestHeaders,
    CURLOPT_NOBODY => $method === 'HEAD',
    CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$upstreamStatus, &$upHeaders): int {
        $length = strlen($line);
        $trimmed = trim($line);
        if ($trimmed === '') {
            return $length;
        }
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $trimmed, $match)) {
            $upstreamStatus = (int) $match[1];
            $upHeaders = [];
            return $length;
        }
        $pos = strpos($trimmed, ':');
        if ($pos !== false) {
            $upHeaders[strtolower(trim(substr($trimmed, 0, $pos)))] = trim(substr($trimmed, $pos + 1));
        }
        return $length;
    },
    CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$headersSent, $sendHeaders): int {
        if (!$headersSent) {
            $sendHeaders();
        }
        echo $chunk;
        flush();
        return strlen($chunk);
    },
]);

$ok = curl_exec($ch);
$upstreamStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);

if (!$headersSent) {
    if ($ok === false || $upstreamStatus === 0) {
        http_response_code(502);
        exit('upstream error');
    }
    $sendHeaders();
}
