<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * Typecho 主题专用 - 音乐解析工具库
 *
 * 特性：
 * 1. 按平台批量并发解析（curl_multi），大幅减少网络等待
 * 2. 单条 parse() 自动复用 batchParse() 代码路径
 * 3. 支持批量 HEAD 检查 URL 有效性
 * 4. URL 自动刷新机制（refreshIfExpired）
 *
 * @package XPro
 */


/**
 * 音乐配置类
 *
 * @package XPro
 */
class MusicConfig
{
    /** @var string 音乐缓存目录路径（缓存数据与下载的音频统一存放于此） */
    public const CACHE_DIR = __DIR__ . '/cache/music/';
    /** @var int 缓存有效期（秒） */
    public const CACHE_TTL = 600;
    /** @var int 过期缓存清理间隔（秒） */
    public const CACHE_CLEAN_INTERVAL = 3600;
    /** @var string 异步下载队列目录 */
    public const QUEUE_DIR = __DIR__ . '/cache/music/queue/';
    /** @var int 每次请求结束后最多处理的队列任务数 */
    public const ASYNC_BATCH_SIZE = 3;

    public static function downloadLocal(): bool
    {
        if (defined('MUSIC_DOWNLOAD_LOCAL')) {
            return MUSIC_DOWNLOAD_LOCAL === true;
        }
        try {
            $options = \Helper::options();
            return isset($options->musicDownloadLocal)
                && (string) $options->musicDownloadLocal === '1';
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function downloadDir(): string
    {
        if (defined('MUSIC_DOWNLOAD_DIR')) {
            return rtrim(MUSIC_DOWNLOAD_DIR, '/\\') . '/';
        }
        // 缓存数据与下载的音频统一放在 libs/cache/music/，与 downloadUrl() 输出的 URL 前缀保持一致
        return self::CACHE_DIR;
    }

    public static function downloadUrl(): string
    {
        if (defined('MUSIC_DOWNLOAD_URL')) {
            return rtrim(MUSIC_DOWNLOAD_URL, '/') . '/';
        }
        try {
            $themeUrl = (string) \Helper::options()->themeUrl;
            if ($themeUrl !== '') {
                return rtrim($themeUrl, '/') . '/libs/cache/music/';
            }
        } catch (\Throwable $e) {
            // 忽略
        }
        $themeDir = defined('__TYPECHO_THEME_DIR__') ? __TYPECHO_THEME_DIR__ : '/usr/themes';
        return rtrim($themeDir, '/') . '/' . basename(dirname(__DIR__)) . '/libs/cache/music/';
    }
}

/**
 * 文件缓存类
 *
 * @package XPro
 */
class FileCache
{
    /**
     * 构造函数：确保目录存在，并按间隔节流清理过期缓存
     */
    public function __construct()
    {
        if (!is_dir(MusicConfig::CACHE_DIR)) {
            @mkdir(MusicConfig::CACHE_DIR, 0755, true);
        }
        $this->maybeCleanup();
    }

    /**
     * 获取缓存数据
     *
     * @param string $key 缓存键
     * @return array|null 缓存数据，过期或不存在时返回 null
     */
    public function get(string $key): ?array
    {
        $file = MusicConfig::CACHE_DIR . md5($key) . '.json';
        if (file_exists($file)) {
            if (time() - filemtime($file) > MusicConfig::CACHE_TTL) {
                @unlink($file);
                return null;
            }
            $data = json_decode(file_get_contents($file), true);
            return is_array($data) ? $data : null;
        }
        return null;
    }

    /**
     * 写入缓存数据
     */
    public function set(string $key, array $data): void
    {
        $file = MusicConfig::CACHE_DIR . md5($key) . '.json';
        file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /**
     * 删除缓存
     */
    public function delete(string $key): void
    {
        $file = MusicConfig::CACHE_DIR . md5($key) . '.json';
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    /**
     * 列出音乐缓存文件
     *
     * 音乐缓存文件为 32 位 md5 命名的 .json 且没有同名 .meta 伴随文件；
     * 不会触碰同目录下的音频文件、queue/ 队列数据以及带 .meta 的卡片缓存
     *
     * @return array<int, string>
     */
    private function musicCacheFiles(): array
    {
        $files = glob(MusicConfig::CACHE_DIR . '*.json');
        if (!is_array($files) || empty($files)) {
            return [];
        }
        $result = [];
        foreach ($files as $file) {
            if (!preg_match('/^[0-9a-f]{32}\.json$/', basename($file))) {
                continue;
            }
            if (is_file(substr($file, 0, -5) . '.meta')) {
                continue;
            }
            $result[] = $file;
        }
        return $result;
    }

    /**
     * 清理所有过期的音乐 JSON 缓存文件
     *
     * 只处理音乐缓存，不会触碰 cache/music/ 下的音频文件及热搜等其它数据文件
     *
     * @return int 被删除的文件数
     */
    public function cleanupExpired(): int
    {
        $files = $this->musicCacheFiles();
        if (empty($files)) {
            return 0;
        }
        $now = time();
        $count = 0;
        foreach ($files as $file) {
            if ($now - filemtime($file) > MusicConfig::CACHE_TTL) {
                if (@unlink($file)) {
                    $count++;
                }
            }
        }
        return $count;
    }

    /**
     * 清空全部音乐 JSON 缓存（不含音频文件与其它数据文件）
     *
     * @return int 被删除的文件数
     */
    public function clearAll(): int
    {
        $files = $this->musicCacheFiles();
        if (empty($files)) {
            return 0;
        }
        $count = 0;
        foreach ($files as $file) {
            if (@unlink($file)) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * 按间隔节流触发清理
     */
    private function maybeCleanup(): void
    {
        $stamp = MusicConfig::CACHE_DIR . '.last_cleanup';
        $last  = file_exists($stamp) ? (int) @file_get_contents($stamp) : 0;
        if (time() - $last < MusicConfig::CACHE_CLEAN_INTERVAL) {
            return;
        }
        $this->cleanupExpired();
        @file_put_contents($stamp, (string) time(), LOCK_EX);
    }
}

/**
 * 音乐异步下载队列
 *
 * 页面渲染时只入队，请求结束后由 shutdown 钩子处理。
 * 下载成功后把对应 JSON 缓存的 url 改写为本地地址，
 * 下次解析自然命中本地文件，不再入队。
 *
 * @package XPro
 */
class MusicDownloadQueue
{
    /** @var int 任务过期时间（秒） */
    private const TASK_TTL = 3600;
    /** @var int 单个任务最多下载尝试次数 */
    private const MAX_ATTEMPTS = 3;

    private FileCache $cache;
    private HttpClient $http;

    public function __construct(FileCache $cache, HttpClient $http)
    {
        $this->cache = $cache;
        $this->http  = $http;
        if (!is_dir(MusicConfig::QUEUE_DIR)) {
            @mkdir(MusicConfig::QUEUE_DIR, 0755, true);
        }
    }

    public function push(string $url, string $source, string $rawId, string $cacheKey): void
    {
        if ($url === '' || $cacheKey === '') return;

        $task = [
            'url'       => $url,
            'source'    => strtolower($source),
            'raw_id'    => $rawId,
            'cache_key' => $cacheKey,
            'created'   => time(),
        ];
        $file = MusicConfig::QUEUE_DIR . md5($cacheKey) . '.json';
        // 重复入队时保留已累计的重试次数，避免失败任务被无限重置
        $prev = @file_get_contents($file);
        if ($prev) {
            $old = json_decode($prev, true);
            if (is_array($old) && !empty($old['attempts'])) {
                $task['attempts'] = (int) $old['attempts'];
            }
        }
        @file_put_contents($file, json_encode($task, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    public function process(int $limit = 3): int
    {
        $tasks = $this->listTasks();
        if (empty($tasks)) return 0;

        $processed = 0;
        foreach ($tasks as $taskFile) {
            if ($processed >= $limit) break;

            $lockFile = $taskFile . '.lock';
            $lock = @fopen($lockFile, 'c');
            if (!$lock) continue;

            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                fclose($lock);
                continue;
            }

            try {
                if ($this->executeTask($taskFile)) {
                    $processed++;
                }
            } catch (\Throwable $e) {
                // 静默失败，避免阻塞 shutdown
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
                @unlink($lockFile);
            }
        }
        return $processed;
    }

    private function listTasks(): array
    {
        $files = glob(MusicConfig::QUEUE_DIR . '*.json');
        if (!is_array($files) || empty($files)) return [];

        $now = time();
        $tasks = [];
        foreach ($files as $file) {
            if ($now - filemtime($file) > self::TASK_TTL) {
                @unlink($file);
                continue;
            }
            $tasks[] = $file;
        }
        usort($tasks, fn($a, $b) => filemtime($a) <=> filemtime($b));
        return $tasks;
    }

    private function executeTask(string $taskFile): bool
    {
        $json = @file_get_contents($taskFile);
        $task = $json ? json_decode($json, true) : null;
        if (!is_array($task) || empty($task['url'])) {
            @unlink($taskFile);
            return false;
        }

        $url      = (string) $task['url'];
        $source   = strtolower((string) ($task['source'] ?? 'unknown'));
        $rawId    = (string) ($task['raw_id'] ?? '');
        $cacheKey = (string) ($task['cache_key'] ?? '');
        $attempts = (int) ($task['attempts'] ?? 0);

        $dir = MusicConfig::downloadDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            @unlink($taskFile);
            return false;
        }

        // 与 MusicHelper::downloadIfNeeded 使用同一套命名（source + raw_id）
        $fileName = MusicHelper::findLocalFile($source, $rawId);
        if ($fileName === null) {
            $fileName = MusicHelper::buildFileName($source, $rawId, $url);
        }
        $dest = $dir . $fileName;

        if (!is_file($dest) || filesize($dest) <= 0) {
            // 下载仍用原始 URL（http 可能才能下载），并带上平台 Referer
            if (!$this->http->download($url, $dest, MusicHelper::refererHeaders($source))) {
                $this->retryLater($taskFile, $task, $attempts);
                return false;
            }
        }

        if ($cacheKey !== '') {
            $this->updateCacheUrl($cacheKey, MusicConfig::downloadUrl() . $fileName);
        }

        @unlink($taskFile);
        return true;
    }

    /**
     * 下载失败：保留任务等待下次请求重试，超过上限才丢弃
     */
    private function retryLater(string $taskFile, array $task, int $attempts): void
    {
        $attempts++;
        if ($attempts >= self::MAX_ATTEMPTS) {
            @unlink($taskFile);
            return;
        }
        $task['attempts'] = $attempts;
        // 刷新 mtime，避免任务被 TASK_TTL 立刻清理
        @file_put_contents($taskFile, json_encode($task, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private function updateCacheUrl(string $cacheKey, string $localUrl): void
    {
        $file = MusicConfig::CACHE_DIR . md5($cacheKey) . '.json';
        if (!is_file($file)) return;
        if (time() - filemtime($file) > MusicConfig::CACHE_TTL) {
            @unlink($file);
            return;
        }
        $data = json_decode(@file_get_contents($file), true);
        if (!is_array($data)) return;
        $data['url'] = $localUrl;
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }
}

/**
 * HTTP 客户端类，封装 cURL 单次与并发请求
 *
 * @package XPro
 */
class HttpClient
{
    /**
     * 发起 GET/POST 请求
     *
     * @param string $url  请求地址
     * @param array  $opts 可选参数（post、headers）
     * @return string 响应内容
     */
    public function request(string $url, array $opts = []): string
    {
        $ch = curl_init($url);
        $cfg = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ];
        if (!empty($opts['post'])) {
            $cfg[CURLOPT_POST] = true;
            $cfg[CURLOPT_POSTFIELDS] = is_array($opts['post'])
                ? http_build_query($opts['post'])
                : $opts['post'];
        }
        if (!empty($opts['headers'])) {
            $cfg[CURLOPT_HTTPHEADER] = $opts['headers'];
        }
        curl_setopt_array($ch, $cfg);
        $result = curl_exec($ch);
        return $result === false ? '' : $result;
    }

    /**
     * 获取重定向后的最终 URL
     *
     * @param string $url     原始地址
     * @param array  $headers 额外请求头
     * @return string 最终地址
     */
    public function getFinalUrl(string $url, array $headers = []): string
    {
        $ch = curl_init($url);
        $cfg = [
            CURLOPT_NOBODY          => true,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_TIMEOUT         => 10,
            CURLOPT_SSL_VERIFYPEER  => false,
            CURLOPT_HEADER          => true,
            CURLOPT_USERAGENT       => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ];
        if (!empty($headers)) {
            $cfg[CURLOPT_HTTPHEADER] = $headers;
        }
        curl_setopt_array($ch, $cfg);
        curl_exec($ch);
        $finalUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        return $finalUrl ?: $url;
    }

    /**
     * 检查 URL 是否可访问（HEAD 请求）
     *
     * @param string $url 目标地址
     * @return bool 可访问返回 true
     */
    public function isUrlAccessible(string $url): bool
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_NOBODY          => true,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_TIMEOUT         => 5,
            CURLOPT_SSL_VERIFYPEER  => false,
            CURLOPT_RETURNTRANSFER  => true,
        ]);
        curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        return $httpCode === 200 || $httpCode === 302;
    }

    /**
     * 批量并发 GET 请求
     *
     * @param array $pool [key => ['url' => '', 'opts' => [...]]]
     * @return array 原始结构附加 'body' 字段
     */
    public function multiRequest(array $pool): array
    {
        if (count($pool) === 1) {
            $r = reset($pool);
            $k = key($pool);
            $r['body'] = $this->request($r['url'], $r['opts'] ?? []);
            return [$k => $r];
        }

        $mh = curl_multi_init();
        $handles = [];
        $defaultCfg = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_ENCODING       => '',
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
        ];

        foreach ($pool as $k => $r) {
            $ch = curl_init();
            $cfg = $defaultCfg + [CURLOPT_URL => $r['url']];

            $h = ['Accept: */*'];
            if (!empty($r['opts']['post'])) {
                $cfg[CURLOPT_POST] = true;
                $cfg[CURLOPT_POSTFIELDS] = is_array($r['opts']['post'])
                    ? http_build_query($r['opts']['post'])
                    : $r['opts']['post'];
                if (is_array($r['opts']['post'])) {
                    $h[] = 'Content-Type: application/x-www-form-urlencoded';
                }
            }
            if (!empty($r['opts']['headers'])) {
                $h = array_merge($h, $r['opts']['headers']);
            }
            $cfg[CURLOPT_HTTPHEADER] = $h;

            curl_setopt_array($ch, $cfg);
            curl_multi_add_handle($mh, $ch);
            $handles[$k] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.05);
            }
        } while ($running > 0);

        $res = [];
        foreach ($handles as $k => $ch) {
            $res[$k] = $pool[$k];
            $res[$k]['body'] = curl_multi_getcontent($ch);
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);

        return $res;
    }

    /**
     * 批量并发 HEAD 检查 URL 有效性
     *
     * @param array $urls [id => url]
     * @return array [id => bool]
     */
    public function batchHeadCheck(array $urls): array
    {
        if (empty($urls)) {
            return [];
        }
        if (count($urls) === 1) {
            $k = key($urls);
            return [$k => $this->isUrlAccessible($urls[$k])];
        }

        $mh = curl_multi_init();
        $handles = [];
        $results = [];

        foreach ($urls as $id => $url) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL            => $url,
                CURLOPT_NOBODY         => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 5,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_RETURNTRANSFER => true,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$id] = $ch;
            $results[$id] = false;
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.05);
            }
        } while ($running > 0);

        foreach ($handles as $id => $ch) {
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $results[$id] = ($httpCode === 200 || $httpCode === 302);
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);

        return $results;
    }

    /**
     * 批量并发获取最终重定向 URL
     *
     * @param array $urls    [id => url]
     * @param array $headers 额外请求头
     * @return array [id => finalUrl]
     */
    public function batchGetFinalUrl(array $urls, array $headers = []): array
    {
        if (empty($urls)) return [];
        if (count($urls) === 1) {
            $k = key($urls);
            return [$k => $this->getFinalUrl($urls[$k], $headers)];
        }

        $mh = curl_multi_init();
        $handles = [];
        $results = [];

        foreach ($urls as $id => $url) {
            $ch = curl_init();
            $cfg = [
                CURLOPT_URL            => $url,
                CURLOPT_NOBODY         => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_HEADER         => true,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ];
            if (!empty($headers)) {
                $cfg[CURLOPT_HTTPHEADER] = $headers;
            }
            curl_setopt_array($ch, $cfg);
            curl_multi_add_handle($mh, $ch);
            $handles[$id] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running > 0) {
                curl_multi_select($mh, 0.05);
            }
        } while ($running > 0);

        foreach ($handles as $id => $ch) {
            $results[$id] = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL) ?: $urls[$id];
            curl_multi_remove_handle($mh, $ch);
        }
        curl_multi_close($mh);

        return $results;
    }
    
    /**
     * 下载远程文件到本地（流式写入，避免大文件占内存）
     *
     * @param string $url     远程地址
     * @param string $dest    本地绝对路径
     * @param array  $headers 额外请求头
     * @return bool 成功返回 true
     */
    public function download(string $url, string $dest, array $headers = []): bool
    {
        $fp = @fopen($dest, 'wb');
        if (!$fp) {
            return false;
        }
        $ch = curl_init($url);
        $cfg = [
            CURLOPT_FILE           => $fp,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => 120,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_FAILONERROR    => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        ];
        if (!empty($headers)) {
            $cfg[CURLOPT_HTTPHEADER] = $headers;
        }
        curl_setopt_array($ch, $cfg);
        $ok   = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        fclose($fp);

        if ($ok === false || ($code !== 200 && $code !== 206)) {
            @unlink($dest);
            return false;
        }
        return true;
    }
}

/**
 * 音乐工具类
 *
 * @package XPro
 */
class MusicHelper
{
    public static function slim(array $data): array
    {
        $keep = ['name', 'artist', 'pic', 'url', 'source', 'raw_id'];
        $slim = array_intersect_key($data, array_flip($keep));

        foreach (['pic', 'url'] as $field) {
            if (!empty($slim[$field]) && is_string($slim[$field])) {
                $slim[$field] = preg_replace('#^http://#i', 'https://', $slim[$field]);
            }
        }
        return $slim;
    }

    /**
     * URL 规范化（http → https），与 slim() 保持一致
     * 文件名计算必须用它，否则 md5(原始URL) 与 md5(slim后URL) 不同，
     * resolveLocalCache 会找不到已下载的本地文件
     */
    public static function normalizeUrl(string $url): string
    {
        return preg_replace('#^http://#i', 'https://', $url);
    }

    /**
     * 判断 URL 是否为本地音乐文件地址
     */
    public static function isLocalUrl(string $url): bool
    {
        if ($url === '') return false;
        return str_starts_with($url, MusicConfig::downloadUrl());
    }

    /**
     * 本地文件名基准（不含扩展名）
     *
     * 平台歌曲用 source + raw_id 计算，不能用远程 URL：
     * 各平台返回的 URL 带签名/时间戳，每次解析都不同，按 URL 命名会导致
     * 已下载的文件永远匹配不上，页面只好继续回落到远程链接。
     */
    private static function fileBaseName(string $source, string $rawId): string
    {
        $rawId = trim($rawId);
        if ($rawId === '') {
            return '';
        }
        $source = strtolower($source !== '' ? $source : 'unknown');
        return $source . '_' . md5($source . ':' . $rawId);
    }

    /**
     * 生成本地文件名
     *
     * 有 raw_id 时按平台 ID 命名；手动音频（无 raw_id）退回 URL 哈希。
     */
    public static function buildFileName(string $source, string $rawId, string $url): string
    {
        $ext  = self::detectExtension($url);
        $base = self::fileBaseName($source, $rawId);
        if ($base === '') {
            $base = strtolower($source !== '' ? $source : 'unknown')
                . '_' . md5(self::normalizeUrl($url));
        }
        return $base . '.' . $ext;
    }

    /**
     * 按 raw_id 查找已下载的本地文件（忽略扩展名差异）
     *
     * @return string|null 文件名（不含目录），未找到返回 null
     */
    public static function findLocalFile(string $source, string $rawId): ?string
    {
        $base = self::fileBaseName($source, $rawId);
        if ($base === '') {
            return null;
        }
        $dir = MusicConfig::downloadDir();
        if (!is_dir($dir)) {
            return null;
        }
        $files = glob($dir . $base . '.*');
        if (!is_array($files)) {
            return null;
        }
        foreach ($files as $file) {
            if (is_file($file) && filesize($file) > 0) {
                return basename($file);
            }
        }
        return null;
    }

    /**
     * 各平台下载所需的 Referer（部分 CDN 直链校验来源）
     */
    public static function refererHeaders(string $source): array
    {
        $map = [
            'netease' => 'https://music.163.com',
            'qqmusic' => 'https://y.qq.com',
            'kugou'   => 'https://www.kugou.com',
        ];
        $referer = $map[strtolower($source)] ?? '';
        return $referer === '' ? [] : ['Referer: ' . $referer];
    }

    /**
     * 解析器统一出口：按需处理本地下载 → 精简
     */
    public static function finalize(array $data, HttpClient $http, string $cacheKey = ''): array
    {
        if (MusicConfig::downloadLocal() && !empty($data['url']) && is_string($data['url'])) {
            try {
                $data = self::downloadIfNeeded($data, $http, $cacheKey);
            } catch (\Throwable $e) {
                // 下载/入队失败时保持远程 URL
            }
        }
        return self::slim($data);
    }

    /**
     * 异步下载入口
     */
    public static function downloadIfNeeded(array $data, HttpClient $http, string $cacheKey = ''): array
    {
        $url         = (string) $data['url'];
        $localPrefix = MusicConfig::downloadUrl();
        $source      = strtolower((string) ($data['source'] ?? 'unknown'));
        $rawId       = (string) ($data['raw_id'] ?? '');

        // 已经是本地地址，无需再处理
        if (str_starts_with($url, $localPrefix)) {
            return $data;
        }

        // 已下载过 → 直接改写（平台歌曲按 raw_id 命中，不受 URL 变化影响）
        if ($rawId !== '') {
            $existing = self::findLocalFile($source, $rawId);
            if ($existing !== null) {
                $data['url'] = $localPrefix . $existing;
                return $data;
            }
        }

        $dir = MusicConfig::downloadDir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return $data;
        }

        $fileName = self::buildFileName($source, $rawId, $url);
        $dest     = $dir . $fileName;

        // 本地已有 → 直接改写
        if (is_file($dest) && filesize($dest) > 0) {
            $data['url'] = $localPrefix . $fileName;
            return $data;
        }

        // 异步入队
        if ($cacheKey !== '') {
            self::enqueueDownload($url, $source, $rawId, $cacheKey);
            return $data;
        }

        // 无 cacheKey → 同步兜底
        if ($http->download($url, $dest, self::refererHeaders($source))) {
            $data['url'] = $localPrefix . $fileName;
        }
        return $data;
    }

    /**
     * 补交一次异步下载任务（缓存命中时使用）
     */
    public static function queueDownload(array $data, string $cacheKey): void
    {
        $url = (string) ($data['url'] ?? '');
        if ($url === '' || $cacheKey === '' || self::isLocalUrl($url)) {
            return;
        }
        self::enqueueDownload(
            $url,
            strtolower((string) ($data['source'] ?? 'unknown')),
            (string) ($data['raw_id'] ?? ''),
            $cacheKey
        );
    }

    /**
     * 缓存命中后的本地文件校正
     *
     * 优先按 raw_id 找本地文件；缓存里是本地地址但文件已丢失时，
     * 把 url 置空，交由调用方删除缓存并重新解析。
     *
     * @param array $data 缓存中的数据（已 slim）
     * @return array 校正后的数据（url 可能被改写或置空）
     */
    public static function resolveLocalCache(array $data): array
    {
        if (!MusicConfig::downloadLocal()) {
            return $data;
        }
        $url = $data['url'] ?? '';
        if (!is_string($url)) {
            return $data;
        }

        $source = strtolower((string) ($data['source'] ?? 'unknown'));
        $rawId  = (string) ($data['raw_id'] ?? '');
        $prefix = MusicConfig::downloadUrl();

        // 1. 平台歌曲：按 raw_id 定位，与远程 URL 是否变化无关
        if ($rawId !== '') {
            $existing = self::findLocalFile($source, $rawId);
            if ($existing !== null) {
                $data['url'] = $prefix . $existing;
                return $data;
            }
            if ($url !== '' && str_starts_with($url, $prefix)) {
                // 缓存里记的是本地地址，但文件已不存在 → 标记失效
                $data['url'] = '';
            }
            return $data;
        }

        // 2. 手动音频：维持 URL 哈希匹配
        if ($url === '' || str_starts_with($url, $prefix)) {
            return $data;
        }
        $dir = MusicConfig::downloadDir();
        if (!is_dir($dir)) {
            return $data;
        }
        $fileName = self::buildFileName($source, '', $url);
        if (is_file($dir . $fileName) && filesize($dir . $fileName) > 0) {
            $data['url'] = $prefix . $fileName;
        }
        return $data;
    }

    /**
     * 同步下载（供 refreshMusicUrl 使用）
     */
    public static function downloadSync(array $data, HttpClient $http): array
    {
        $url = $data['url'] ?? '';
        if (!is_string($url) || $url === '') return $data;

        $source = strtolower((string) ($data['source'] ?? 'unknown'));
        $rawId  = (string) ($data['raw_id'] ?? '');
        $prefix = MusicConfig::downloadUrl();

        if ($rawId !== '') {
            $existing = self::findLocalFile($source, $rawId);
            if ($existing !== null) {
                $data['url'] = $prefix . $existing;
                return $data;
            }
        } elseif (str_starts_with($url, $prefix)) {
            return $data;
        }

        $dir = MusicConfig::downloadDir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) return $data;

        $fileName = self::buildFileName($source, $rawId, $url);
        $dest     = $dir . $fileName;

        if (!is_file($dest) || filesize($dest) <= 0) {
            if (!$http->download($url, $dest, self::refererHeaders($source))) return $data;
        }

        $data['url'] = $prefix . $fileName;
        return $data;
    }

    public static function detectExtension(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $allow = ['mp3', 'm4a', 'aac', 'flac', 'wav', 'ogg'];
        return in_array($ext, $allow, true) ? $ext : 'mp3';
    }

    private static function enqueueDownload(string $url, string $source, string $rawId, string $cacheKey): void
    {
        try {
            $cache = MusicParserFactory::getCache();
            $http  = MusicParserFactory::getHttp();
            if (!$cache || !$http) return;

            $queue = new MusicDownloadQueue($cache, $http);
            $queue->push($url, $source, $rawId, $cacheKey);
        } catch (\Throwable $e) {
            // 静默
        }
    }
}

/**
 * 抽象音乐解析器
 *
 * @package XPro
 */
abstract class AbstractMusicParser
{
    /** @var FileCache 文件缓存实例 */
    protected FileCache $cache;
    /** @var HttpClient HTTP 客户端实例 */
    protected HttpClient $http;

    /**
     * @param FileCache  $cache 缓存实例
     * @param HttpClient $http  HTTP 客户端实例
     */
    public function __construct(FileCache $cache, HttpClient $http)
    {
        $this->cache = $cache;
        $this->http  = $http;
    }

    /**
     * 单条解析（自动复用 batchParse 代码路径）
     *
     * @param string $id 歌曲原始 ID
     * @return array 歌曲数据
     */
    public function parse(string $id): array
    {
        $results = $this->batchParse([$id]);
        return $results[$id] ?? ['error' => 'not found'];
    }

    /**
     * 批量解析歌曲
     *
     * @param array $ids 原始 ID 数组
     * @return array [id => data]
     */
    abstract public function batchParse(array $ids): array;

    /**
     * 检查并刷新过期的歌曲链接
     *
     * @param string $id         歌曲 ID
     * @param array  $cachedData 已缓存的歌曲数据
     * @return array 有效或刷新后的歌曲数据
     */
    public function refreshIfExpired(string $id, array $cachedData): array
    {
        // 命中缓存时先做本地文件校正（修复缓存里仍是远程 URL 的情况）
        $cachedData = MusicHelper::resolveLocalCache($cachedData);

        $url = $cachedData['url'] ?? '';
        $valid = false;

        if (!empty($url)) {
            if (MusicHelper::isLocalUrl($url)) {
                $filePath = MusicConfig::downloadDir() . basename($url);
                $valid = is_file($filePath) && filesize($filePath) > 0;
            } else {
                $valid = $this->http->isUrlAccessible($url);
            }
        }

        if (!$valid) {
            $newData = $this->parse($id);
            if (!isset($newData['error'])) {
                $this->cache->set($this->getCacheKey($id), $newData);
                return $newData;
            }
        }
        return $cachedData;
    }

    /**
     * 获取缓存键名
     *
     * @param string $id 歌曲 ID
     * @return string 带平台前缀的缓存键
     */
    public function getCacheKey(string $id): string
    {
        return $this->getSourcePrefix() . '_' . $id;
    }

    /**
     * 处理缓存命中
     *
     * 1. 按 raw_id 校正本地文件地址（远程 URL 带签名，每次解析都不同）
     * 2. 缓存里是本地地址但文件已丢失 → 删除缓存，要求重新解析
     * 3. 仍是远程地址且开启了本地下载 → 补交一次下载任务
     *
     * @param string $id     歌曲 ID
     * @param array  $cached 缓存数据
     * @return array|null 可用数据；null 表示需要重新解析
     */
    protected function resumeFromCache(string $id, array $cached): ?array
    {
        $resolved = MusicHelper::resolveLocalCache($cached);

        if (($resolved['url'] ?? '') === '') {
            $this->cache->delete($this->getCacheKey($id));
            return null;
        }

        if (($resolved['url'] ?? '') !== ($cached['url'] ?? '')) {
            $this->cache->set($this->getCacheKey($id), $resolved);
        }

        if (MusicConfig::downloadLocal() && !MusicHelper::isLocalUrl((string) $resolved['url'])) {
            MusicHelper::queueDownload($resolved, $this->getCacheKey($id));
        }

        return $resolved;
    }

    /**
     * 获取平台前缀标识
     *
     * @return string 平台前缀
     */
    abstract protected function getSourcePrefix(): string;
}

/**
 * 网易云音乐解析器
 *
 * @package XPro
 */
class NeteaseParser extends AbstractMusicParser
{
    /**
     * @return string 平台前缀 'ne'
     */
    protected function getSourcePrefix(): string { return 'ne'; }

    /**
     * @param array $ids 网易云音乐歌曲 ID 数组
     * @return array 歌曲数据
     */
    public function batchParse(array $ids): array
    {
        $ids = array_unique($ids);
        $result = [];
        $needIds = [];

        foreach ($ids as $id) {
            $cached   = $this->cache->get($this->getCacheKey($id));
            $resolved = $cached !== null ? $this->resumeFromCache($id, $cached) : null;
            if ($resolved !== null) {
                $result[$id] = $resolved;
            } else {
                $needIds[] = $id;
            }
        }

        if (empty($needIds)) {
            return $result;
        }

        $headers = ['Referer: https://music.163.com'];
        $cBody = '[' . implode(',', array_map(fn($id) => '{"id":' . $id . ',"v":0}', $needIds)) . ']';
        $res = json_decode($this->http->request(
            'https://music.163.com/api/v3/song/detail',
            ['post' => ['c' => $cBody], 'headers' => $headers]
        ), true);

        $outerUrls = [];
        foreach ($needIds as $id) {
            $outerUrls[$id] = 'https://music.163.com/song/media/outer/url?id=' . $id;
        }
        $realUrls = $this->http->batchGetFinalUrl($outerUrls, ['Referer: https://music.163.com']);

        foreach ($res['songs'] ?? [] as $song) {
            $id = (string) $song['id'];
            $artists = array_column($song['ar'] ?? [], 'name');
            $outerUrl = $outerUrls[$id] ?? 'https://music.163.com/song/media/outer/url?id=' . $id;
            $finalUrl = !empty($realUrls[$id]) ? $realUrls[$id] : $outerUrl;

            $data = [
                'name'   => $song['name'] ?? '未知歌曲',
                'artist' => implode(' / ', $artists) ?: '未知歌手',
                'pic'    => $song['al']['picUrl'] ?? '',
                'url'    => $finalUrl,
                'source' => 'Netease',
                'raw_id' => $id,
            ];
            $slim = MusicHelper::finalize($data, $this->http, $this->getCacheKey($id));
            $this->cache->set($this->getCacheKey($id), $slim);
            $result[$id] = $slim;
        }

        return $result;
    }
}

/**
 * QQ 音乐解析器
 *
 * @package XPro
 */
class TencentParser extends AbstractMusicParser
{
    /**
     * @return string 平台前缀 'tx'
     */
    protected function getSourcePrefix(): string { return 'tx'; }

    /**
     * @param array $ids QQ 音乐歌曲 ID 数组
     * @return array 歌曲数据
     */
    public function batchParse(array $ids): array
    {
        $ids = array_unique($ids);
        $result = [];
        $needIds = [];

        foreach ($ids as $id) {
            $cached   = $this->cache->get($this->getCacheKey($id));
            $resolved = $cached !== null ? $this->resumeFromCache($id, $cached) : null;
            if ($resolved !== null) {
                $result[$id] = $resolved;
            } else {
                $needIds[] = $id;
            }
        }

        if (empty($needIds)) {
            return $result;
        }

        $pool = [];
        foreach ($needIds as $id) {
            $pool[$id] = [
                'url'  => 'https://c.y.qq.com/v8/fcg-bin/fcg_play_single_song.fcg?songmid=' . urlencode($id) . '&platform=yqq&format=json',
                'opts' => ['headers' => ['Referer: https://y.qq.com']]
            ];
        }
        $details = $this->http->multiRequest($pool);

        $guid = (string) rand(1000000000, 9999999999);
        $mids = [];
        $files = [];
        $types = [];
        $meta = [];

        foreach ($details as $id => $res) {
            $d = json_decode($res['body'], true)['data'][0] ?? [];
            if (empty($d)) {
                continue;
            }
            $artists = array_column($d['singer'] ?? [], 'name');
            $meta[$id] = [
                'name'     => $d['name'] ?? '未知歌曲',
                'artists'  => $artists,
                'albumMid' => $d['album']['mid'] ?? '',
                'mediaMid' => $d['file']['media_mid'] ?? '',
                'type'     => $d['type'] ?? 0
            ];
            if (!empty($meta[$id]['mediaMid'])) {
                $mids[] = $id;
                $files[] = 'C400' . $meta[$id]['mediaMid'] . '.m4a';
                $types[] = $d['type'] ?? 0;
            }
        }

        $urlMap = [];
        if (!empty($mids)) {
            $payload = [
                'req_0' => [
                    'module' => 'vkey.GetVkeyServer',
                    'method' => 'CgiGetVkey',
                    'param'  => [
                        'guid'      => $guid,
                        'songmid'   => $mids,
                        'filename'  => $files,
                        'songtype'  => $types,
                        'uin'       => '0',
                        'loginflag' => 1,
                        'platform'  => '20'
                    ]
                ]
            ];
            $vkeyUrl = 'https://u.y.qq.com/cgi-bin/musicu.fcg?format=json&platform=yqq.json&needNewCode=0&data=' . urlencode(json_encode($payload));
            $vRes = json_decode($this->http->request($vkeyUrl, ['headers' => ['Referer: https://y.qq.com']]), true);
            $infos = $vRes['req_0']['data']['midurlinfo'] ?? [];
            $sip = $vRes['req_0']['data']['sip'][0] ?? 'https://aqqmusic.tc.qq.com/';
            foreach ($infos as $i => $info) {
                if (!empty($info['purl'])) {
                    $urlMap[$mids[$i]] = $sip . $info['purl'];
                }
            }
        }

        foreach ($meta as $id => $m) {
            $url = $urlMap[$id] ?? '';
            if (empty($url) && !empty($m['mediaMid'])) {
                $url = 'https://isure.stream.qqmusic.qq.com/C100' . $m['mediaMid'] . '.m4a?fromtag=66';
            }
            $data = [
                'name'   => $m['name'],
                'artist' => implode(' / ', $m['artists']) ?: '未知歌手',
                'pic'    => $m['albumMid'] ? 'https://y.gtimg.cn/music/photo_new/T002R300x300M000' . $m['albumMid'] . '.jpg?max_age=2592000' : '',
                'url'    => $url,
                'source' => 'QQMusic',
                'raw_id' => $id,
            ];
            $slim = MusicHelper::finalize($data, $this->http, $this->getCacheKey($id));
            $this->cache->set($this->getCacheKey($id), $slim);
            $result[$id] = $slim;
        }

        return $result;
    }
}

/**
 * 酷狗音乐解析器
 *
 * @package XPro
 */
class KugouParser extends AbstractMusicParser
{
    /**
     * @return string 平台前缀 'kg'
     */
    protected function getSourcePrefix(): string { return 'kg'; }

    /**
     * @param array $ids 酷狗音乐歌曲 hash 数组
     * @return array 歌曲数据
     */
    public function batchParse(array $ids): array
    {
        $ids = array_unique($ids);
        $result = [];
        $needIds = [];

        foreach ($ids as $hash) {
            $cached   = $this->cache->get($this->getCacheKey($hash));
            $resolved = $cached !== null ? $this->resumeFromCache($hash, $cached) : null;
            if ($resolved !== null) {
                $result[$hash] = $resolved;
            } else {
                $needIds[] = $hash;
            }
        }

        if (empty($needIds)) {
            return $result;
        }

        $pool = [];
        foreach ($needIds as $hash) {
            $pool[$hash] = [
                /* media 接口不支持 https（https 请求返回空），音源输出仍会统一转为 https */
                'url'  => 'http://media.store.kugou.com/v1/get_res_privilege',
                'opts' => [
                    'post'    => json_encode([
                        'relate'    => 1,
                        'userid'    => '0',
                        'vip'       => 0,
                        'appid'     => 1000,
                        'token'     => '',
                        'behavior'  => 'download',
                        'area_code' => '1',
                        'clientver' => '8990',
                        'resource'  => [['id' => 0, 'type' => 'audio', 'hash' => $hash]]
                    ]),
                    'headers' => ['Content-Type: application/json']
                ]
            ];
        }
        $privs = $this->http->multiRequest($pool);

        $trackPool = [];
        $meta = [];
        foreach ($privs as $hash => $res) {
            $parsed = json_decode($res['body'], true);
            $items  = $parsed['data'][0]['relate_goods'] ?? [];
            /* 接口新行为：relate_goods 为空时，data[0] 即歌曲本身 */
            if (empty($items) && !empty($parsed['data'][0]['hash'])) {
                $items = [$parsed['data'][0]];
            }
            foreach ($items as $item) {
                if (empty($item['hash'])) {
                    continue;
                }
                $name = $item['name'] ?? '未知歌曲';
                $artists = [];
                if (!empty($item['singername'])) {
                    $artists = explode('、', $item['singername']);
                    $prefix = trim($item['singername']);
                    if (str_starts_with($name, $prefix . ' - ')) {
                        $name = trim(substr($name, strlen($prefix) + 3));
                    }
                } elseif (strpos($name, ' - ') !== false) {
                    $p = explode(' - ', $name, 2);
                    $artists = explode('、', $p[0]);
                    $name = $p[1];
                }
                $pic = !empty($item['info']['image']) ? str_replace('{size}', '400', $item['info']['image']) : '';
                $meta[$hash] = ['name' => $name, 'artists' => $artists, 'pic' => $pic];
                $trackPool[$hash] = [
                    'url' => 'https://trackercdn.kugou.com/i/v2/?hash=' . $item['hash'] . '&key=' . md5($item['hash'] . 'kgcloudv2') . '&pid=3&behavior=play&cmd=25&version=8990'
                ];
                break;
            }
        }

        $tracks = !empty($trackPool) ? $this->http->multiRequest($trackPool) : [];

        foreach ($needIds as $hash) {
            if (empty($tracks[$hash])) {
                continue;
            }
            $j = json_decode($tracks[$hash]['body'], true);
            if (empty($j['url'])) {
                continue;
            }
            $url = is_array($j['url']) ? $j['url'][0] : $j['url'];
            $url = preg_replace('#(?<!:)/{2,}#', '/', $url);
            $m = $meta[$hash] ?? ['name' => '未知歌曲', 'artists' => [], 'pic' => ''];
            $data = [
                'name'   => $m['name'],
                'artist' => implode(' / ', $m['artists']) ?: '未知歌手',
                'pic'    => $m['pic'],
                'url'    => $url,
                'source' => 'Kugou',
                'raw_id' => $hash,
            ];
            $slim = MusicHelper::finalize($data, $this->http, $this->getCacheKey($hash));
            $this->cache->set($this->getCacheKey($hash), $slim);
            $result[$hash] = $slim;
        }

        return $result;
    }
}

/**
 * 音乐解析器工厂类，负责创建解析器实例和文本行解析
 *
 * @package XPro
 */
/**
 * 音乐解析器工厂类，负责创建解析器实例和文本行解析
 *
 * @package XPro
 */
class MusicParserFactory
{
    /** @var FileCache|null 共享缓存实例 */
    private static ?FileCache $cache = null;
    /** @var HttpClient|null 共享 HTTP 客户端实例 */
    private static ?HttpClient $http = null;
    /** @var bool shutdown 钩子是否已注册，防止重复注册 */
    private static bool $shutdownRegistered = false;

    /**
     * 初始化共享依赖
     *
     * @param FileCache  $cache 缓存实例
     * @param HttpClient $http  HTTP 客户端实例
     * @return void
     */
    public static function init(FileCache $cache, HttpClient $http): void
    {
        self::$cache = $cache;
        self::$http  = $http;
    }

    /**
     * 获取共享缓存实例（供 MusicHelper 等复用）
     */
    public static function getCache(): ?FileCache
    {
        return self::$cache;
    }

    /**
     * 获取共享 HTTP 客户端实例（供 MusicHelper 等复用）
     */
    public static function getHttp(): ?HttpClient
    {
        return self::$http;
    }

    /**
     * 根据平台标识获取对应的解析器实例
     *
     * @param string $source 平台标识（Netease / QQMusic / Kugou）
     * @return AbstractMusicParser|null 解析器实例，未初始化或未知平台返回 null
     */
    public static function getParser(string $source): ?AbstractMusicParser
    {
        if (!self::$cache || !self::$http) {
            return null;
        }
        return match ($source) {
            'Netease' => new NeteaseParser(self::$cache, self::$http),
            'QQMusic' => new TencentParser(self::$cache, self::$http),
            'Kugou'   => new KugouParser(self::$cache, self::$http),
            default   => null,
        };
    }

    /**
     * 解析单行文本，返回指令数组（不触发网络请求）
     *
     * @param string $line 文本行
     * @return array|null 解析后的指令数组，无效行返回 null
     */
    public static function parseLine(string $line): ?array
    {
        $line = trim($line);
        if (empty($line) || !str_starts_with($line, '[') || !str_ends_with($line, ']')) {
            return null;
        }
        $content = trim(mb_substr($line, 1, -1));
        if (empty($content)) {
            return null;
        }

        $pattern = '/(\w+)\s*=\s*["\']([^"\']+)["\']/';
        preg_match_all($pattern, $content, $matches);
        $attrs = [];
        if (!empty($matches[1]) && !empty($matches[2])) {
            $attrs = array_combine($matches[1], $matches[2]);
        }
        if (empty($attrs)) {
            return null;
        }

        $autoplay = isset($attrs['autoplay']) && filter_var($attrs['autoplay'], FILTER_VALIDATE_BOOLEAN);

        if (isset($attrs['wy']) && !empty($attrs['wy'])) {
            return [
                'source'   => 'Netease',
                'raw_id'   => $attrs['wy'],
                'autoplay' => $autoplay
            ];
        }
        if (isset($attrs['tx']) && !empty($attrs['tx'])) {
            return [
                'source'   => 'QQMusic',
                'raw_id'   => $attrs['tx'],
                'autoplay' => $autoplay
            ];
        }
        if (isset($attrs['kg']) && !empty($attrs['kg'])) {
            return [
                'source'   => 'Kugou',
                'raw_id'   => $attrs['kg'],
                'autoplay' => $autoplay
            ];
        }

        $manual = [
            'name'     => $attrs['title'] ?? '',
            'artist'   => $attrs['artist'] ?? '未知歌手',
            'url'      => $attrs['url'] ?? '',
            'pic'      => $attrs['pic'] ?? '',
            'source'   => 'manual',
            'raw_id'   => '',
            'autoplay' => $autoplay
        ];
        return (empty($manual['url']) || empty($manual['name'])) ? null : $manual;
    }

    /**
     * 从文本行批量解析歌曲（核心批量入口）
     *
     * @param array $lines 原始文本行数组
     * @return array 按原始顺序排列的歌曲列表
     */
    public static function batchParseFromText(array $lines): array
    {
        // 开启本地下载时，注册请求结束后的异步下载处理
        if (MusicConfig::downloadLocal()) {
            self::registerAsyncDownload();
        }

        $custom = [];
        $groups = ['网易云音乐' => [], 'QQ音乐' => [], '酷狗音乐' => []];
        $order = [];
        $autoplayMap = [];
        $idx = 0;

        foreach ($lines as $line) {
            $item = self::parseLine($line);
            if ($item === null) {
                continue;
            }

            $autoplayMap[$idx] = $item['autoplay'] ?? false;

            if ($item['source'] === 'manual') {
                $custom[$idx] = $item;
                $order[$idx] = ['type' => 'manual', 'key' => $idx];
            } else {
                $rawId = $item['raw_id'] ?? '';
                if (!empty($rawId)) {
                    $groups[$item['source']][$idx] = $rawId;
                    $order[$idx] = ['type' => $item['source'], 'key' => $rawId];
                }
            }
            $idx++;
        }

        if (empty($order)) {
            return [];
        }

        $parsed = [];
        foreach ($groups as $source => $ids) {
            if (empty($ids)) {
                continue;
            }
            $parser = self::getParser($source);
            if ($parser) {
                $results = $parser->batchParse(array_values($ids));
                foreach ($results as $rawId => $data) {
                    $parsed[$source][$rawId] = $data;
                }
            }
        }

        $list = [];
        ksort($order);
        foreach ($order as $idx => $info) {
            $item = null;
            if ($info['type'] === 'manual') {
                if (!empty($custom[$idx])) {
                    $item = $custom[$idx];
                }
            } else {
                $key = $info['key'];
                if (!empty($parsed[$info['type']][$key])) {
                    $item = $parsed[$info['type']][$key];
                }
            }

            if ($item !== null) {
                $item['autoplay'] = $autoplayMap[$idx] ?? false;
                $list[] = $item;
            }
        }

        return $list;
    }

    /**
     * 强制刷新某首歌曲的链接（删除旧缓存 → 重新解析 → 写回缓存）
     *
     * 前端播放器在链接失效时调用此接口。默认 sync = true：
     * 开启本地下载时同步完成下载，保证返回的 url 立即可用，
     * 避免前端拿到远程 URL 再次播放失败形成循环。
     *
     * @param string $source 平台标识（Netease / QQMusic / Kugou）
     * @param string $rawId  歌曲原始 ID
     * @param bool   $sync   是否同步下载（默认 true）
     * @return array|null 成功返回歌曲数据，失败返回 null
     */
    public static function refreshMusicUrl(string $source, string $rawId, bool $sync = true): ?array
    {
        $parser = self::getParser($source);
        if (!$parser || !self::$cache) {
            return null;
        }

        $cacheKey = $parser->getCacheKey($rawId);
        self::$cache->delete($cacheKey);

        // parse() 内部已调用 MusicHelper::finalize()
        // 异步模式下未命中本地文件时会入队并返回远程 URL
        $data = $parser->parse($rawId);
        if (isset($data['error'])) {
            return null;
        }

        // 同步刷新：开启下载但拿到的是远程 URL，则直接下载并写回缓存
        if ($sync && MusicConfig::downloadLocal()) {
            $url = $data['url'] ?? '';
            $localPrefix = MusicConfig::downloadUrl();
            if ($url !== '' && !str_starts_with($url, $localPrefix)) {
                $data = MusicHelper::downloadSync($data, self::$http);
                self::$cache->set($cacheKey, $data);
            }
        }

        return $data;
    }

    /**
     * 注册请求结束后的异步下载处理
     *
     * 仅注册一次；通过 register_shutdown_function 在响应结束后处理队列，
     * 优先调用 fastcgi_finish_request 让客户端先收到响应。
     */
    private static function registerAsyncDownload(): void
    {
        if (self::$shutdownRegistered) {
            return;
        }
        self::$shutdownRegistered = true;

        register_shutdown_function(function () {
            // 尽早结束响应，客户端不再等待
            try {
                if (function_exists('fastcgi_finish_request')) {
                    fastcgi_finish_request();
                } elseif (function_exists('litespeed_finish_request')) {
                    litespeed_finish_request();
                } else {
                    while (ob_get_level() > 0) {
                        @ob_end_flush();
                    }
                    @flush();
                }
            } catch (\Throwable $e) {
                // 忽略
            }

            if (!self::$cache || !self::$http) {
                return;
            }

            try {
                $queue = new MusicDownloadQueue(self::$cache, self::$http);
                $queue->process(MusicConfig::ASYNC_BATCH_SIZE);
            } catch (\Throwable $e) {
                // 静默失败，避免影响请求生命周期
            }
        });
    }
}