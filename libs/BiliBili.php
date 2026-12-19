<?php
declare(strict_types=1);

/**
 * Bilibili 视频信息 API (WBI 签名 + 设备指纹 + 会话 Cookie Jar + 分层缓存)
 *
 * 输出 JSON，供前端 BiliCardManager fetch。
 *
 * 调用方式：
 *   /libs/BiliBili.php?bv=BV1xx411c7mD
 *   /libs/BiliBili.php?av=170001
 *
 * 分层缓存策略：
 *   - 基本信息（title/desc/pic/duration/pubdate/up_name/up_face）：7 天
 *   - 统计数据（view/danmaku/like/coin）：4 小时
 *   两层缓存独立过期，任一层过期都会触发一次 API 请求，但只回写过期/缺失的那层。
 *
 * @package XPro
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: public, max-age=300');

/* ========== 可配置项 ========== */

// 建议填入一个有效的浏览器 Cookie（至少包含 SESSDATA、buvid3），可大幅降低风控概率
$BILI_COOKIE = ''; // 例：'SESSDATA=xxxxxx; buvid3=xxxxxx;'

$WBI_KEY_TTL = 3600;   // WBI 密钥缓存 1 小时
$BUVID_TTL   = 86400;  // 设备指纹缓存 1 天
$STATIC_TTL  = 604800; // 基本信息缓存 7 天
$STAT_TTL    = 14400;  // 统计数据缓存 4 小时

/* ========== 参数校验 ========== */

$bvid = isset($_GET['bv']) ? trim($_GET['bv']) : '';
$aid  = isset($_GET['av']) ? (int) $_GET['av'] : 0;

if (empty($bvid) && empty($aid)) {
    http_response_code(400);
    echo json_encode(['code' => 400, 'message' => '请提供 bv 或 av 参数'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($bvid && !preg_match('/^BV[a-zA-Z0-9]{10}$/', $bvid)) {
    http_response_code(400);
    echo json_encode(['code' => 400, 'message' => 'BV 号格式错误'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($aid && $aid <= 0) {
    http_response_code(400);
    echo json_encode(['code' => 400, 'message' => 'AV 号格式错误'], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ========== 缓存目录 ========== */

$cacheDir = __DIR__ . '/cache/';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0755, true);
}

// cURL 会话 Cookie Jar（Netscape 格式）
$cookieJar = $cacheDir . 'bili_session.jar';

/* ========== 分层缓存字段定义 ========== */

$staticFields = ['bvid', 'aid', 'title', 'desc', 'pic', 'duration', 'pubdate', 'up_name', 'up_face'];
$statFields   = ['view', 'danmaku', 'like', 'coin'];

/* ========== 通用 HTTP 请求（支持 Cookie Jar） ========== */

function biliHttpGet(string $url, string $cookie = '', ?string $cookieJar = null): ?array
{
    $ch = curl_init();
    $headers = [
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        'Referer: https://www.bilibili.com/',
        'Origin: https://www.bilibili.com',
        'Accept: application/json, text/plain, */*',
        'Accept-Language: zh-CN,zh;q=0.9',
        'Sec-Fetch-Dest: empty',
        'Sec-Fetch-Mode: cors',
        'Sec-Fetch-Site: same-site',
    ];

    $opts = [
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
        CURLOPT_PROXY          => '',
        CURLOPT_NOPROXY        => '*',
    ];

    if ($cookie !== '') {
        $opts[CURLOPT_COOKIE] = $cookie;
    }

    if ($cookieJar !== null) {
        $opts[CURLOPT_COOKIEFILE] = $cookieJar;
        $opts[CURLOPT_COOKIEJAR]  = $cookieJar;
    }

    curl_setopt_array($ch, $opts);
    $body     = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errno    = curl_errno($ch);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($body === false || $errno !== 0) {
        error_log("BiliBili cURL Error ({$errno}): {$error} URL: {$url}");
        return null;
    }

    return ['body' => (string) $body, 'httpCode' => $httpCode];
}

function isHtmlBody(string $body): bool
{
    $trim = ltrim($body);
    return isset($trim[0]) && $trim[0] === '<';
}

function mergeCookies(string ...$cookies): string
{
    $parts = [];
    foreach ($cookies as $c) {
        $c = trim($c, " \t\n\r\0\x0B;");
        if ($c !== '') {
            $parts[] = $c;
        }
    }
    return implode('; ', $parts);
}

/* ========== 预热主站 ========== */

function warmUpBilibili(string $cookieJar): void
{
    if (is_file($cookieJar) && filesize($cookieJar) > 0) {
        return;
    }
    biliHttpGet('https://www.bilibili.com/', '', $cookieJar);
}

/* ========== 设备指纹 ========== */

function buildBuvidCookie(string $buvid3, string $buvid4 = ''): string
{
    $parts = ['buvid3=' . $buvid3];
    if ($buvid4 !== '') {
        $parts[] = 'buvid4=' . $buvid4;
    }
    return implode('; ', $parts);
}

function getBuvidCookie(string $cacheDir, int $ttl, string $userCookie, string $cookieJar): string
{
    $cacheFile = $cacheDir . 'buvid.json';

    if (is_file($cacheFile)) {
        $raw = @file_get_contents($cacheFile);
        $cached = json_decode((string) $raw, true);
        if (
            is_array($cached)
            && !empty($cached['buvid3'])
            && ($cached['expires_at'] ?? 0) > time()
        ) {
            return buildBuvidCookie($cached['buvid3'], (string) ($cached['buvid4'] ?? ''));
        }
    }

    $resp = biliHttpGet('https://api.bilibili.com/x/frontend/finger/spi', $userCookie, $cookieJar);
    if ($resp === null || $resp['httpCode'] !== 200) {
        error_log('BiliBili finger/spi 请求失败, HTTP: ' . ($resp['httpCode'] ?? 'null'));
        return '';
    }
    if (isHtmlBody($resp['body'])) {
        error_log('BiliBili finger/spi 返回 HTML，可能被风控拦截');
        return '';
    }

    $data = json_decode($resp['body'], true);
    $buvid3 = $data['data']['b_3'] ?? '';
    $buvid4 = $data['data']['b_4'] ?? '';

    if (!is_string($buvid3) || $buvid3 === '') {
        error_log('BiliBili finger/spi 未返回 b_3. Body: ' . substr($resp['body'], 0, 300));
        return '';
    }

    @file_put_contents($cacheFile, json_encode([
        'buvid3'     => $buvid3,
        'buvid4'     => $buvid4,
        'expires_at' => time() + $ttl,
    ], JSON_UNESCAPED_UNICODE));

    return buildBuvidCookie($buvid3, (string) $buvid4);
}

/* ========== WBI 签名 ========== */

function getWbiKeys(string $cacheDir, int $ttl, string $cookie, string $cookieJar): ?array
{
    $cacheFile = $cacheDir . 'wbi_keys.json';

    if (is_file($cacheFile)) {
        $raw = @file_get_contents($cacheFile);
        $cached = json_decode((string) $raw, true);
        if (
            is_array($cached)
            && !empty($cached['img_key'])
            && !empty($cached['sub_key'])
            && ($cached['expires_at'] ?? 0) > time()
        ) {
            return ['img_key' => $cached['img_key'], 'sub_key' => $cached['sub_key']];
        }
    }

    $resp = biliHttpGet('https://api.bilibili.com/x/web-interface/nav', $cookie, $cookieJar);
    if ($resp === null || $resp['httpCode'] !== 200) {
        error_log('BiliBili nav 请求失败, HTTP: ' . ($resp['httpCode'] ?? 'null'));
        return null;
    }
    if (isHtmlBody($resp['body'])) {
        error_log('BiliBili nav 接口返回 HTML，可能被风控拦截');
        return null;
    }

    $data = json_decode($resp['body'], true);
    if (!is_array($data)) {
        error_log('BiliBili nav 返回非 JSON: ' . substr($resp['body'], 0, 300));
        return null;
    }

    // 宽松读取：不强制 code === 0
    $wbiImg = $data['data']['wbi_img'] ?? null;
    if (!is_array($wbiImg)) {
        $wbiImg = isset($data['wbi_img']) && is_array($data['wbi_img']) ? $data['wbi_img'] : [];
    }

    $imgUrl = $wbiImg['img_url'] ?? '';
    $subUrl = $wbiImg['sub_url'] ?? '';

    if ($imgUrl === '' || $subUrl === '') {
        error_log(
            'BiliBili nav 接口未返回 wbi_img. code=' . ($data['code'] ?? '?') .
            ' msg=' . ($data['message'] ?? '') .
            ' Body: ' . substr($resp['body'], 0, 300)
        );
        return null;
    }

    $imgKey = basename((string) parse_url($imgUrl, PHP_URL_PATH), '.png');
    $subKey = basename((string) parse_url($subUrl, PHP_URL_PATH), '.png');

    if ($imgKey === '' || $subKey === '') {
        error_log('BiliBili wbi_img URL 解析失败: ' . $imgUrl . ' / ' . $subUrl);
        return null;
    }

    @file_put_contents($cacheFile, json_encode([
        'img_key'    => $imgKey,
        'sub_key'    => $subKey,
        'expires_at' => time() + $ttl,
    ], JSON_UNESCAPED_UNICODE));

    return ['img_key' => $imgKey, 'sub_key' => $subKey];
}

function getMixinKey(string $imgKey, string $subKey): string
{
    static $tab = [
        46, 47, 18, 2, 53, 8, 23, 32, 15, 50, 10, 31, 58, 3, 45, 35,
        27, 43, 5, 49, 33, 9, 42, 19, 29, 28, 14, 39, 12, 38, 41, 13,
        37, 48, 7, 16, 24, 55, 40, 61, 26, 17, 0, 1, 60, 51, 30, 4,
        22, 25, 54, 21, 56, 59, 6, 63, 57, 62, 11, 36, 20, 34, 44, 52,
    ];

    $origKey = $imgKey . $subKey;
    $mixin   = '';
    foreach ($tab as $i) {
        if (isset($origKey[$i])) {
            $mixin .= $origKey[$i];
        }
    }

    return substr($mixin, 0, 32);
}

function encWbi(array $params, string $imgKey, string $subKey): array
{
    $mixinKey = getMixinKey($imgKey, $subKey);
    $params['wts'] = time();
    ksort($params);
    $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $query = preg_replace("/[!'()*]/", '', (string) $query);
    $params['w_rid'] = md5($query . $mixinKey);
    return $params;
}

/* ========== 分层缓存：读写 ========== */

/**
 * 读取缓存。meta 中的 expires_at 决定是否过期，本函数只负责读取和校验。
 */
$readCache = function (string $key) use ($cacheDir): ?array {
    $cacheFile = $cacheDir . md5($key) . '.json';
    $cacheMeta = $cacheDir . md5($key) . '.meta';
    if (!is_file($cacheFile) || !is_file($cacheMeta)) {
        return null;
    }
    $meta = json_decode((string) @file_get_contents($cacheMeta), true);
    if (($meta['expires_at'] ?? 0) <= time()) {
        return null;
    }
    $data = json_decode((string) @file_get_contents($cacheFile), true);
    return is_array($data) ? $data : null;
};

/**
 * 写入缓存。ttl 由调用方指定。
 */
$writeCache = function (string $key, array $data, int $ttl) use ($cacheDir): void {
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }
    $cacheFile = $cacheDir . md5($key) . '.json';
    $cacheMeta = $cacheDir . md5($key) . '.meta';
    @file_put_contents($cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE));
    @file_put_contents($cacheMeta, json_encode([
        'created_at' => time(),
        'expires_at' => time() + $ttl,
    ], JSON_UNESCAPED_UNICODE));
};

/**
 * 统一对输出中的图片 URL 做 https 替换（兼容历史 http 缓存）
 */
$normalizeUrls = function (array $data): array {
    if (!empty($data['pic'])) {
        $data['pic'] = str_replace('http://', 'https://', $data['pic']);
    }
    if (!empty($data['up_face'])) {
        $data['up_face'] = str_replace('http://', 'https://', $data['up_face']);
    }
    return $data;
};

/* ========== 先查分层缓存 ========== */

$inputKeyStatic = $bvid ? 'bili_static_bv_' . $bvid : 'bili_static_av_' . $aid;
$inputKeyStat   = $bvid ? 'bili_stat_bv_' . $bvid   : 'bili_stat_av_' . $aid;

$staticCache = $readCache($inputKeyStatic);
$statCache   = $readCache($inputKeyStat);

// 两层都命中：合并返回
if ($staticCache && $statCache) {
    $merged = $normalizeUrls(array_merge($staticCache, $statCache));
    echo json_encode([
        'code'    => 0,
        'message' => 'ok',
        'data'    => $merged,
        'cached'  => true,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ========== 预热主站（仅首次） ========== */

warmUpBilibili($cookieJar);

/* ========== 获取设备指纹并合并 Cookie ========== */

$buvidCookie = getBuvidCookie($cacheDir, $BUVID_TTL, $BILI_COOKIE, $cookieJar);
$finalCookie = mergeCookies($BILI_COOKIE, $buvidCookie);

if ($buvidCookie === '') {
    error_log('BiliBili 未能获取设备指纹 Cookie，将依赖 Cookie Jar 与预热会话继续尝试');
}

/* ========== 获取 WBI 密钥 ========== */

$wbiKeys = getWbiKeys($cacheDir, $WBI_KEY_TTL, $finalCookie, $cookieJar);
if ($wbiKeys === null) {
    http_response_code(502);
    echo json_encode([
        'code'    => 502,
        'message' => '获取 WBI 密钥失败，无法完成签名',
        'hint'    => '若日志显示 nav 返回 HTML 或 code 异常且无 wbi_img，说明服务器出口 IP 已被 B 站深度风控。请更换服务器 IP，或在配置区填入有效 Cookie（含 SESSDATA）',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ========== 构造签名请求 ========== */

$params = $bvid ? ['bvid' => $bvid] : ['aid' => $aid];
$signedParams = encWbi($params, $wbiKeys['img_key'], $wbiKeys['sub_key']);

$api = 'https://api.bilibili.com/x/web-interface/wbi/view?' .
       http_build_query($signedParams, '', '&', PHP_QUERY_RFC3986);

$resp = biliHttpGet($api, $finalCookie, $cookieJar);

if ($resp === null) {
    http_response_code(502);
    echo json_encode(['code' => 502, 'message' => 'B 站 API 连接失败'], JSON_UNESCAPED_UNICODE);
    exit;
}
if ($resp['httpCode'] !== 200) {
    http_response_code(502);
    echo json_encode([
        'code'    => 502,
        'message' => 'B 站 API 返回 HTTP 状态码: ' . $resp['httpCode'],
    ], JSON_UNESCAPED_UNICODE);
    exit;
}
if (isHtmlBody($resp['body'])) {
    http_response_code(502);
    echo json_encode([
        'code'    => 502,
        'message' => 'B 站 API 返回 HTML 页面，可能被风控拦截',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$biliData = json_decode($resp['body'], true);

if (!is_array($biliData)) {
    http_response_code(502);
    echo json_encode(['code' => 502, 'message' => 'B 站 API 返回非 JSON 内容'], JSON_UNESCAPED_UNICODE);
    exit;
}

if (($biliData['code'] ?? -1) !== 0) {
    http_response_code(502);
    echo json_encode([
        'code'      => 502,
        'message'   => 'B 站 API 错误: ' . ($biliData['message'] ?? '未知错误'),
        'bili_code' => $biliData['code'] ?? null,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/* ========== 整理视频数据 ========== */

$video = [
    'bvid'     => $biliData['data']['bvid'] ?? $bvid,
    'aid'      => $biliData['data']['aid'] ?? ($aid ?: null),
    'title'    => $biliData['data']['title'] ?? '',
    'desc'     => $biliData['data']['desc'] ?? '',
    'pic'      => !empty($biliData['data']['pic']) ? str_replace('http://', 'https://', $biliData['data']['pic']) : '',
    'duration' => $biliData['data']['duration'] ?? 0,
    'pubdate'  => $biliData['data']['pubdate'] ?? 0,
    'view'     => $biliData['data']['stat']['view'] ?? 0,
    'danmaku'  => $biliData['data']['stat']['danmaku'] ?? 0,
    'like'     => $biliData['data']['stat']['like'] ?? 0,
    'coin'     => $biliData['data']['stat']['coin'] ?? 0,
    'up_name'  => $biliData['data']['owner']['name'] ?? '',
    'up_face'  => !empty($biliData['data']['owner']['face']) ? str_replace('http://', 'https://', $biliData['data']['owner']['face']) : '',
];

/* ========== 回写分层缓存（仅补写过期/缺失的层） ========== */

$targetBvid = $video['bvid'] ?? '';
$targetAid  = $video['aid'] ?? 0;

if ($staticCache === null) {
    $staticData = array_intersect_key($video, array_flip($staticFields));
    if ($targetBvid) {
        $writeCache('bili_static_bv_' . $targetBvid, $staticData, $STATIC_TTL);
    }
    if ($targetAid) {
        $writeCache('bili_static_av_' . $targetAid, $staticData, $STATIC_TTL);
    }
}

if ($statCache === null) {
    $statData = array_intersect_key($video, array_flip($statFields));
    if ($targetBvid) {
        $writeCache('bili_stat_bv_' . $targetBvid, $statData, $STAT_TTL);
    }
    if ($targetAid) {
        $writeCache('bili_stat_av_' . $targetAid, $statData, $STAT_TTL);
    }
}

/* ========== 输出 ========== */

echo json_encode([
    'code'    => 0,
    'message' => 'ok',
    'data'    => $normalizeUrls($video),
    'cached'  => false,
], JSON_UNESCAPED_UNICODE);