<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 作者媒体（照片 / 视频）数据与渲染
 *
 * 数据来源：对应用户已发布文章（含独立页面）正文中实际使用的图片与视频：
 * - 包含上传到本站的附件媒体与第三方远程图片 / 视频
 * - 排除代码块 / 行内代码中的演示图片、[reply] 隐藏内容、未插入文章的上传附件
 * - 按文章发布时间倒序、文章内出现顺序排列并去重
 * - 结果写入文件缓存（按文章统计指纹自动失效），重复访问无需重新解析正文
 *
 * @package XPro
 */
class AuthorMedia
{
    /** 每页媒体数量 */
    public const PER_PAGE = 24;

    /** 提取逻辑缓存版本（修改提取逻辑时递增以失效旧缓存） */
    private const CACHE_VERSION = 8;

    /** 视频直链可播放扩展名 */
    private const VIDEO_EXTENSIONS = ['mp4', 'webm', 'mov', 'm4v', 'ogv', 'ogg'];

    /** Live Photo 徽标图标（与 ContentFilter 保持一致） */
    private const LIVEPHOTO_BADGE_ICON = '<span class="livephoto-badge-icon" aria-hidden="true"><svg viewBox="0 0 20 20" aria-hidden="true"><circle class="livephoto-badge-track" cx="10" cy="10" r="8.5"/><circle class="livephoto-badge-progress" cx="10" cy="10" r="8.5" pathLength="100" transform="rotate(-90 10 10)"/><path class="livephoto-badge-play" d="M8.1 6.3L14.1 10L8.1 13.7Z"/></svg></span>';

    /** @var array<int,array<int,array>> 单请求内按用户缓存 */
    private static array $authorCache = [];

    /**
     * 获取用户各类媒体数量
     *
     * @param int $uid 用户 ID
     * @return array{all: int, image: int, video: int}
     */
    public static function getCounts(int $uid): array
    {
        $all = self::getAll($uid);
        $image = 0;
        $video = 0;
        foreach ($all as $item) {
            if (($item['type'] ?? '') === 'video') {
                $video++;
            } else {
                $image++;
            }
        }
        return ['all' => $image + $video, 'image' => $image, 'video' => $video];
    }

    /**
     * 获取用户指定类型媒体数量
     *
     * @param int    $uid  用户 ID
     * @param string $kind image | video | ''（全部）
     * @return int
     */
    public static function getCount(int $uid, string $kind = ''): int
    {
        $counts = self::getCounts($uid);
        if ($kind === 'image' || $kind === 'video') {
            return $counts[$kind];
        }
        return $counts['all'];
    }

    /**
     * 获取用户媒体分页数据
     *
     * @param int    $uid     用户 ID
     * @param int    $page    页码（从 1 开始）
     * @param int    $perPage 每页数量
     * @param string $kind    image | video
     * @return array{items: array<int,array>, total: int, pages: int, page: int, perPage: int, kind: string}
     */
    public static function getList(int $uid, int $page = 1, int $perPage = self::PER_PAGE, string $kind = 'image'): array
    {
        $kind = $kind === 'video' ? 'video' : 'image';
        $perPage = max(1, min(60, $perPage));
        $all = self::getAll($uid);
        $filtered = [];
        foreach ($all as $item) {
            if (($item['type'] ?? '') === $kind) {
                $filtered[] = $item;
            }
        }
        $total = count($filtered);
        $pages = $total > 0 ? (int) ceil($total / $perPage) : 0;
        $page = max(1, $page);
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $perPage;
        return [
            'items'   => array_slice($filtered, $offset, $perPage),
            'total'   => $total,
            'pages'   => $pages,
            'page'    => $page,
            'perPage' => $perPage,
            'kind'    => $kind,
        ];
    }

    /**
     * 获取用户全部媒体（带文件缓存）
     *
     * @param int $uid 用户 ID
     * @return array<int,array>
     */
    public static function getAll(int $uid): array
    {
        if (isset(self::$authorCache[$uid])) {
            return self::$authorCache[$uid];
        }
        $options = self::getOptions();
        $fingerprint = self::buildFingerprint($uid, $options);
        $cacheFile = self::cacheFile($uid);
        if ($cacheFile !== '' && is_file($cacheFile)) {
            $cached = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($cached)
                && ($cached['fingerprint'] ?? '') === $fingerprint
                && isset($cached['items'])
                && is_array($cached['items'])
            ) {
                self::$authorCache[$uid] = $cached['items'];
                return $cached['items'];
            }
        }
        $items = self::extractAll($uid, $options);
        self::$authorCache[$uid] = $items;
        self::writeCache($cacheFile, $fingerprint, $items);
        return $items;
    }

    /**
     * 渲染媒体网格项 HTML
     *
     * @param array<int,array> $items 媒体项列表
     * @return string
     */
    public static function renderItems(array $items): string
    {
        $html = '';
        foreach ($items as $item) {
            $isVideo = ($item['type'] ?? '') === 'video';
            $name = (string) (($item['name'] ?? '') !== '' ? $item['name'] : ($isVideo ? '视频' : '图片'));
            $nameEsc = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
            $postTitle = (string) ($item['postTitle'] ?? '');
            $postTitleEsc = htmlspecialchars($postTitle, ENT_QUOTES, 'UTF-8');
            $postUrl = htmlspecialchars((string) ($item['postUrl'] ?? ''), ENT_QUOTES, 'UTF-8');
            $thumb = (string) ($item['thumb'] ?? '');
            $thumbEsc = htmlspecialchars($thumb, ENT_QUOTES, 'UTF-8');
            $caption = $postTitle !== '' ? $name . ' · ' . $postTitle : $name;
            $captionEsc = htmlspecialchars($caption, ENT_QUOTES, 'UTF-8');
            $description = trim((string) ($item['description'] ?? ''));
            $barTitle = $description !== '' ? $description : $postTitle;
            $barTitleEsc = htmlspecialchars($barTitle, ENT_QUOTES, 'UTF-8');

            $attrs = ' data-fancybox="' . ($isVideo ? 'author-media-video' : 'author-media-image') . '"';
            $attrs .= ' data-caption="' . $captionEsc . '"';
            if ($thumb !== '') {
                $attrs .= ' data-thumb="' . $thumbEsc . '"';
            }

            if ($isVideo) {
                $kind = (string) ($item['kind'] ?? 'file');
                $href = (string) ($item['url'] ?? '');
                if ($kind === 'iframe') {
                    $attrs .= ' data-type="iframe" data-width="1280" data-height="720"';
                } elseif ($kind === 'youtube') {
                    $attrs .= ' data-type="youtube" data-width="1280" data-height="720"';
                } elseif ($kind === 'hls') {
                    $attrs .= ' data-type="html5video" data-hls="1"';
                } else {
                    $attrs .= ' data-type="html5video"';
                }
                if (!empty($item['poster'])) {
                    $attrs .= ' data-poster="' . htmlspecialchars((string) $item['poster'], ENT_QUOTES, 'UTF-8') . '"';
                }
            } else {
                $kind = 'image';
                $href = (string) (($item['fullUrl'] ?? '') !== '' ? $item['fullUrl'] : ($item['url'] ?? ''));
                $attrs .= ' data-type="image"';
            }
            $isLive = !$isVideo && ($item['isLive'] ?? false) === true;
            if ($isLive) {
                $liveType = ($item['liveType'] ?? '') === 'apple' ? 'apple' : 'motion';
                $attrs .= ' data-livephoto-type="' . $liveType . '"';
                $attrs .= ' data-livephoto-photo="' . htmlspecialchars((string) ($item['fullUrl'] ?? $item['url'] ?? ''), ENT_QUOTES, 'UTF-8') . '"';
                if ($liveType === 'apple' && !empty($item['liveVideo'])) {
                    $attrs .= ' data-livephoto-video="' . htmlspecialchars((string) $item['liveVideo'], ENT_QUOTES, 'UTF-8') . '"';
                }
            }
            $hrefEsc = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
            $articleClass = $isVideo ? 'is-video' : ($isLive ? 'is-image is-livephoto' : 'is-image');
            $thumbClass = $isLive ? 'author-media-thumb author-media-livephoto' : 'author-media-thumb';
            $ariaLabel = $isVideo ? '播放视频' : ($isLive ? '播放实况照片' : '查看大图');

            $html .= '<article class="author-media-item ' . $articleClass . '">';
            $html .= '<a class="' . $thumbClass . '" href="' . $hrefEsc . '"' . $attrs . ' aria-label="' . $ariaLabel . '：' . $nameEsc . '">';
            if ($isVideo) {
                if ($thumb !== '') {
                    $html .= '<img src="' . $thumbEsc . '" alt="' . $nameEsc . '" width="480" height="480" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
                } elseif (!empty($item['clientFrame'])) {
                    $frameSrc = htmlspecialchars((string) ($item['url'] ?? '') . '#t=0.1', ENT_QUOTES, 'UTF-8');
                    $html .= '<video class="author-media-video-frame" muted playsinline preload="metadata" data-src="' . $frameSrc . '" aria-hidden="true" tabindex="-1"></video>';
                }
                $html .= '<span class="author-media-play" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"></path></svg></span>';
            } else {
                $imgSrc = $thumb !== '' ? $thumb : (string) ($item['url'] ?? '');
                $html .= '<img src="' . htmlspecialchars($imgSrc, ENT_QUOTES, 'UTF-8') . '" alt="' . $nameEsc . '" width="480" height="480" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
                if ($isLive) {
                    $html .= '<span class="author-media-live-tools"><span class="livephoto-badge" aria-hidden="true">' . self::LIVEPHOTO_BADGE_ICON . '<span class="livephoto-badge-text">LIVE</span></span></span>';
                }
            }
            $html .= '</a>';
            if ($postUrl !== '') {
                $html .= '<div class="author-media-bar">';
                $html .= '<span class="author-media-title">' . ($barTitleEsc !== '' ? $barTitleEsc : '查看原文') . '</span>';
                $html .= '<a class="author-media-source" href="' . $postUrl . '" title="查看原文：' . $postTitleEsc . '">查看原文</a>';
                $html .= '</div>';
            }
            $html .= '</article>';
        }
        return $html;
    }

    /**
     * 从用户已发布文章内容中提取全部媒体
     *
     * @param int                  $uid     用户 ID
     * @param \Widget\Options|null $options 站点配置
     * @return array<int,array>
     */
    private static function extractAll(int $uid, $options): array
    {
        try {
            $db = \Typecho\Db::get();
            $rows = $db->fetchAll(
                $db->select('cid', 'title', 'slug', 'type', 'created', 'password', 'text')
                    ->from('table.contents')
                    ->where('type IN ?', ['post', 'page'])
                    ->where('authorId = ?', $uid)
                    ->where('status = ?', 'publish')
                    ->where('created <= ?', time())
                    ->order('created', \Typecho\Db::SORT_DESC)
                    ->order('cid', \Typecho\Db::SORT_DESC)
            );
        } catch (\Throwable $e) {
            return [];
        }
        $items = [];
        $seen = [];
        foreach ($rows as $row) {
            if ((string) ($row['password'] ?? '') !== '') {
                continue;
            }
            $raw = (string) ($row['text'] ?? '');
            if (strpos($raw, '<!--markdown-->') === 0) {
                $raw = substr($raw, 15);
            }
            $postUrl = self::buildPostUrl($row, $options);
            $entries = self::extractFromText(
                $raw,
                (string) ($row['title'] ?? ''),
                $postUrl,
                (int) ($row['created'] ?? 0)
            );
            foreach ($entries as $entry) {
                $key = ($entry['type'] ?? '') . '|' . strtolower((string) ($entry['url'] ?? ''));
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $items[] = $entry;
            }
        }
        return $items;
    }

    /**
     * 从单篇文章原始文本提取媒体
     *
     * @param string $raw        原始 Markdown/HTML 文本
     * @param string $postTitle  文章标题
     * @param string $postUrl    文章链接
     * @param int    $postCreated 文章发布时间
     * @return array<int,array>
     */
    private static function extractFromText(string $raw, string $postTitle, string $postUrl, int $postCreated): array
    {
        if ($raw === '') {
            return [];
        }
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $text = ReplyVisible::stripShortcodes($raw);
        $text = self::stripCodeBlocks($text);
        $candidates = [];

        // [livephoto] 实况照片：保留 photo / video 供灯箱复用实况播放能力
        if (preg_match_all('/\[livephoto\b([^\]]*)\]/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => $match) {
                $attrs = self::parseAttributes((string) $matches[1][$i][0]);
                $photo = trim((string) ($attrs['photo'] ?? ($attrs['src'] ?? '')));
                if ($photo === '') {
                    continue;
                }
                $video = trim((string) ($attrs['video'] ?? ''));
                $alt = trim((string) ($attrs['alt'] ?? ''));
                $candidates[] = [
                    'offset'    => (int) $match[1],
                    'type'      => 'livephoto',
                    'url'       => $photo,
                    'name'      => $alt !== '' ? $alt : 'Live Photo',
                    'desc'      => $alt,
                    'poster'    => '',
                    'liveType'  => $video !== '' ? 'apple' : 'motion',
                    'liveVideo' => $video,
                ];
            }
        }

        // [video] 短代码（含 [episode] 多集 / [route] 多线路）
        if (preg_match_all('/\[video\b([^\]]*)\](?:((?:(?!\[video\b)[\s\S])*?)\[\/video\])?/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => $match) {
                $offset = (int) $match[1];
                $attrs = self::parseAttributes((string) $matches[1][$i][0]);
                $title = trim((string) ($attrs['title'] ?? ''));
                $basePoster = trim((string) ($attrs['poster'] ?? ''));
                $content = isset($matches[2][$i]) ? (string) $matches[2][$i][0] : '';
                $directSrc = trim((string) ($attrs['src'] ?? ''));
                if ($directSrc !== '') {
                    $candidates[] = [
                        'offset' => $offset,
                        'type'   => 'video',
                        'url'    => $directSrc,
                        'name'   => $title !== '' ? $title : self::basenameFromUrl($directSrc, '视频'),
                        'desc'   => $title,
                        'poster' => $basePoster,
                    ];
                    continue;
                }
                if ($content === '') {
                    continue;
                }
                if (preg_match_all('/\[episode\b([^\]]*)\]/i', $content, $epMatches)) {
                    foreach ($epMatches[1] as $epAttrsRaw) {
                        $epAttrs = self::parseAttributes((string) $epAttrsRaw);
                        $epSrc = trim((string) ($epAttrs['src'] ?? ''));
                        if ($epSrc === '') {
                            continue;
                        }
                        $label = trim((string) ($epAttrs['label'] ?? ''));
                        $poster = trim((string) ($epAttrs['poster'] ?? ''));
                        if ($poster === '') {
                            $poster = $basePoster;
                        }
                        $desc = $title;
                        if ($label !== '') {
                            $desc = $desc !== '' ? $desc . ' - ' . $label : $label;
                        }
                        $name = $desc !== '' ? $desc : self::basenameFromUrl($epSrc, '视频');
                        $candidates[] = [
                            'offset' => $offset,
                            'type'   => 'video',
                            'url'    => $epSrc,
                            'name'   => $name,
                            'desc'   => $desc,
                            'poster' => $poster,
                        ];
                    }
                }
            }
        }

        // HTML <video> 标签
        if (preg_match_all('/<video\b[^>]*>[\s\S]*?<\/video>|<video\b[^>]*\/?>/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                $block = (string) $match[0];
                $offset = (int) $match[1];
                $openTag = $block;
                if (preg_match('/^<video\b[^>]*>/i', $block, $openMatch)) {
                    $openTag = $openMatch[0];
                }
                $attrs = self::extractTagAttributes($openTag);
                $src = trim((string) ($attrs['src'] ?? ''));
                if ($src === '' && preg_match('/<source\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\']/i', $block, $srcMatch)) {
                    $src = trim((string) $srcMatch[1]);
                }
                if ($src === '') {
                    continue;
                }
                $candidates[] = [
                    'offset' => $offset,
                    'type'   => 'video',
                    'url'    => $src,
                    'name'   => self::basenameFromUrl($src, '视频'),
                    'desc'   => trim((string) ($attrs['title'] ?? '')),
                    'poster' => trim((string) ($attrs['poster'] ?? '')),
                ];
            }
        }

        // HTML <img> 标签（排除 no-fancybox / 表情等）
        if (preg_match_all('/<img\b[^>]*>/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $match) {
                $tag = (string) $match[0];
                if (preg_match('/\bclass\s*=\s*["\'][^"\']*\b(?:no-fancybox|comment-owo)\b/i', $tag)) {
                    continue;
                }
                $attrs = self::extractTagAttributes($tag);
                $src = trim((string) ($attrs['data-src'] ?? ''));
                if ($src === '') {
                    $src = trim((string) ($attrs['src'] ?? ''));
                }
                if ($src === '') {
                    continue;
                }
                $alt = trim((string) ($attrs['alt'] ?? ''));
                $candidates[] = [
                    'offset' => (int) $match[1],
                    'type'   => 'image',
                    'url'    => $src,
                    'name'   => $alt,
                    'desc'   => $alt,
                    'poster' => '',
                ];
            }
        }

        // Markdown 内联图片 ![alt](url "title")
        if (preg_match_all('/!\[([^\]]*)\]\(\s*(?:<([^>]+)>|((?:[^()\s]|\([^()]*\))+))(?:\s+(?:"[^"]*"|\'[^\']*\'|\([^)]*\)))?\s*\)/u', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => $match) {
                $url = isset($matches[2][$i]) && $matches[2][$i][0] !== '' ? (string) $matches[2][$i][0] : (string) ($matches[3][$i][0] ?? '');
                if ($url === '') {
                    continue;
                }
                $alt = trim((string) $matches[1][$i][0]);
                $candidates[] = [
                    'offset' => (int) $match[1],
                    'type'   => 'image',
                    'url'    => $url,
                    'name'   => $alt,
                    'desc'   => $alt,
                    'poster' => '',
                ];
            }
        }

        // Markdown 引用式图片 ![alt][ref] / ![alt][]
        $definitions = [];
        if (preg_match_all('/^[ \t]{0,3}\[([^\]]+)\]:[ \t]*(?:<([^>\s]+)>|(\S+))(?:\s+["\'(].*)?$/m', $text, $defMatches, PREG_SET_ORDER)) {
            foreach ($defMatches as $def) {
                $ref = (string) $def[1];
                $url = isset($def[2]) && $def[2] !== '' ? (string) $def[2] : (string) ($def[3] ?? '');
                if ($url !== '' && !isset($definitions[$ref])) {
                    $definitions[$ref] = $url;
                }
            }
        }
        if (!empty($definitions) && preg_match_all('/!\[([^\]]*)\]\[([^\]]*)\]/u', $text, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => $match) {
                $alt = (string) $matches[1][$i][0];
                $ref = trim((string) $matches[2][$i][0]);
                if ($ref === '') {
                    $ref = $alt;
                }
                if (!isset($definitions[$ref])) {
                    continue;
                }
                $candidates[] = [
                    'offset' => (int) $match[1],
                    'type'   => 'image',
                    'url'    => $definitions[$ref],
                    'name'   => trim($alt),
                    'desc'   => trim($alt),
                    'poster' => '',
                ];
            }
        }

        usort($candidates, static function (array $a, array $b): int {
            return $a['offset'] <=> $b['offset'];
        });

        $items = [];
        foreach ($candidates as $candidate) {
            $rawUrl = trim((string) ($candidate['url'] ?? ''));
            // B 站视频允许直接填写 BV / av 号（与正文视频卡片识别保持一致）
            if (($candidate['type'] ?? '') === 'video' && preg_match('#^(?:BV[0-9A-Za-z]{10}|av\d+)$#i', $rawUrl)) {
                $rawUrl = 'https://www.bilibili.com/video/' . $rawUrl;
            }
            $url = ThumbCache::normalizeUrl($rawUrl);
            if ($url === '' || self::isBlockedUrl($url)) {
                continue;
            }
            $name = trim((string) ($candidate['name'] ?? ''));
            $description = trim((string) ($candidate['desc'] ?? ''));
            if ($candidate['type'] === 'video') {
                $videoKind = self::resolveVideoKind($url);
                if ($videoKind === '') {
                    continue;
                }
                $finalUrl = $url;
                if ($videoKind === 'bilibili') {
                    $embed = self::buildBilibiliEmbedUrl($url);
                    if ($embed === '') {
                        continue;
                    }
                    $finalUrl = $embed;
                }
                $posterRaw = trim((string) ($candidate['poster'] ?? ''));
                $posterUrl = $posterRaw !== '' ? ThumbCache::normalizeUrl($posterRaw) : '';
                if ($posterUrl !== '' && self::isBlockedUrl($posterUrl)) {
                    $posterUrl = '';
                }
                if ($name === '') {
                    $name = self::basenameFromUrl($url, '视频');
                }
                $posterFull = '';
                $posterThumb = '';
                $clientFrame = false;
                if ($posterUrl !== '') {
                    // 短代码 poster 优先级最高
                    $posterFull = ThumbCache::fullUrl($posterUrl);
                    $posterThumb = ThumbCache::thumbUrl($posterUrl, ThumbCache::DEFAULT_SIZE);
                } elseif ($videoKind === 'youtube') {
                    // YouTube 静态封面（i.ytimg.com/vi/{id}/hqdefault.jpg），经 ThumbCache 永久缓存
                    $ytThumb = VideoCover::youtubeThumbUrl($url);
                    if ($ytThumb !== '') {
                        $posterFull = ThumbCache::fullUrl($ytThumb);
                        $posterThumb = ThumbCache::thumbUrl($ytThumb, ThumbCache::DEFAULT_SIZE);
                    }
                } elseif ($videoKind === 'bilibili') {
                    // Bilibili 封面：直接读取 BiliBili.php 缓存 json 的 pic 字段，无缓存时请求 BiliBili.php 获取
                    $biliPic = self::resolveBilibiliCover($url);
                    if ($biliPic !== '') {
                        $posterFull = ThumbCache::fullUrl($biliPic);
                        $posterThumb = ThumbCache::thumbUrl($biliPic, ThumbCache::DEFAULT_SIZE);
                    }
                } elseif ($videoKind === 'file') {
                    if (VideoCover::hasFfmpeg() && VideoCover::isLocalUploadUrl($url)) {
                        // 本地 H5 视频：ffmpeg 截首帧
                        $coverEndpoint = VideoCover::endpointUrl($url);
                        if ($coverEndpoint !== '') {
                            $posterFull = $coverEndpoint;
                            $posterThumb = $coverEndpoint;
                        }
                    } else {
                        // 无 ffmpeg / 远程 H5：前端 <video> 首帧兜底
                        $clientFrame = true;
                    }
                }
                $items[] = [
                    'type'      => 'video',
                    'kind'      => $videoKind === 'bilibili' ? 'iframe' : $videoKind,
                    'url'       => $finalUrl,
                    'name'      => $name,
                    'description' => $description,
                    'poster'    => $posterFull,
                    'thumb'     => $posterThumb,
                    'clientFrame' => $clientFrame,
                    'remote'    => ThumbCache::isRemoteUrl($url),
                    'created'   => $postCreated,
                    'postTitle' => $postTitle,
                    'postUrl'   => $postUrl,
                ];
                continue;
            }
            $remote = ThumbCache::isRemoteUrl($url);
            if ($name === '') {
                $name = $description !== '' ? $description : self::basenameFromUrl($url, $candidate['type'] === 'livephoto' ? 'Live Photo' : '图片');
            }
            $isLive = $candidate['type'] === 'livephoto';
            $liveType = 'motion';
            $liveVideo = '';
            if ($isLive) {
                $liveType = ($candidate['liveType'] ?? '') === 'apple' ? 'apple' : 'motion';
                if ($liveType === 'apple') {
                    $liveVideo = ThumbCache::normalizeUrl((string) ($candidate['liveVideo'] ?? ''));
                    if ($liveVideo === '') {
                        $liveType = 'motion';
                    }
                }
            }
            $items[] = [
                'type'      => 'image',
                'isLive'    => $isLive,
                'liveType'  => $isLive ? $liveType : '',
                'liveVideo' => $isLive ? $liveVideo : '',
                'url'       => $url,
                'fullUrl'   => ThumbCache::fullUrl($url),
                'thumb'     => ThumbCache::thumbUrl($url, ThumbCache::DEFAULT_SIZE),
                'name'      => $name,
                'description' => $description,
                'poster'    => '',
                'remote'    => $remote,
                'created'   => $postCreated,
                'postTitle' => $postTitle,
                'postUrl'   => $postUrl,
            ];
        }
        return $items;
    }

    /**
     * 构建文章链接（兼容伪静态关闭 / 开启）
     *
     * @param array                $row     文章行数据
     * @param \Widget\Options|null $options 站点配置
     * @return string
     */
    private static function buildPostUrl(array $row, $options): string
    {
        $type = (string) ($row['type'] ?? 'post');
        $created = (int) ($row['created'] ?? 0);
        $path = \Typecho\Router::url($type, [
            'cid'     => (int) ($row['cid'] ?? 0),
            'slug'    => (string) ($row['slug'] ?? ''),
            'created' => $created,
            'type'    => $type,
            'year'    => date('Y', $created),
            'month'   => date('m', $created),
            'day'     => date('d', $created),
        ]);
        return \Typecho\Common::url($path, (string) ($options->index ?? ''));
    }

    /**
     * 判断视频地址类型
     *
     * @param string $url 视频地址
     * @return string file | hls | youtube | bilibili | ''
     */
    private static function resolveVideoKind(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($host !== '' && (strpos($host, 'youtube.com') !== false || strpos($host, 'youtu.be') !== false || strpos($host, 'youtube-nocookie.com') !== false)) {
            return 'youtube';
        }
        if ($host !== '' && strpos($host, 'bilibili.com') !== false) {
            return 'bilibili';
        }
        if (preg_match('#\.m3u8(?:[?\#]|$)#i', $url)) {
            return 'hls';
        }
        $path = strtolower((string) parse_url($url, PHP_URL_PATH));
        $ext = strtolower((string) pathinfo($path, PATHINFO_EXTENSION));
        if (in_array($ext, self::VIDEO_EXTENSIONS, true)) {
            return 'file';
        }
        return '';
    }

    /**
     * 转换 B 站视频地址为播放器嵌入地址
     *
     * @param string $url 原始地址
     * @return string
     */
    private static function buildBilibiliEmbedUrl(string $url): string
    {
        if (preg_match('#bilibili\.com/video/(BV[0-9A-Za-z]+)#i', $url, $match)) {
            return 'https://player.bilibili.com/player.html?bvid=' . $match[1] . '&page=1&autoplay=0';
        }
        if (preg_match('#bilibili\.com/video/av(\d+)#i', $url, $match)) {
            return 'https://player.bilibili.com/player.html?aid=' . $match[1] . '&page=1&autoplay=0';
        }
        if (stripos($url, 'player.bilibili.com') !== false) {
            return $url;
        }
        return '';
    }

    /**
     * 解析 B 站视频封面地址
     *
     * 优先直接读取 BiliBili.php 写入的静态缓存 json 中的 pic 字段；
     * 无缓存或缓存过期时请求 BiliBili.php 获取（由其回写缓存）。
     *
     * @param string $url B 站视频地址
     * @return string 封面地址，失败返回空字符串
     */
    private static function resolveBilibiliCover(string $url): string
    {
        $bvid = '';
        $aid = 0;
        if (preg_match('#bilibili\.com/video/(BV[0-9A-Za-z]+)#i', $url, $match)) {
            $bvid = $match[1];
        } elseif (preg_match('#bilibili\.com/video/av(\d+)#i', $url, $match)) {
            $aid = (int) $match[1];
        } elseif (preg_match('#player\.bilibili\.com/player\.html\?[^#]*\bbvid=(BV[0-9A-Za-z]+)#i', $url, $match)) {
            $bvid = $match[1];
        } elseif (preg_match('#player\.bilibili\.com/player\.html\?[^#]*\baid=(\d+)#i', $url, $match)) {
            $aid = (int) $match[1];
        }
        if ($bvid === '' && $aid <= 0) {
            return '';
        }
        // 1. 直接读取 BiliBili.php 的静态缓存 json 中的 pic 字段
        $cacheDir = __DIR__ . '/cache/bilibili';
        $keys = [];
        if ($bvid !== '') {
            $keys[] = 'bili_static_bv_' . $bvid;
        }
        if ($aid > 0) {
            $keys[] = 'bili_static_av_' . $aid;
        }
        foreach ($keys as $key) {
            $jsonFile = $cacheDir . '/' . md5($key) . '.json';
            $metaFile = $cacheDir . '/' . md5($key) . '.meta';
            if (!is_file($jsonFile) || !is_file($metaFile)) {
                continue;
            }
            $meta = json_decode((string) @file_get_contents($metaFile), true);
            if (!is_array($meta) || ($meta['expires_at'] ?? 0) <= time()) {
                continue;
            }
            $data = json_decode((string) @file_get_contents($jsonFile), true);
            if (is_array($data) && !empty($data['pic'])) {
                return str_replace('http://', 'https://', (string) $data['pic']);
            }
        }
        // 2. 无缓存或已过期：请求 BiliBili.php 获取（与文章 B 站卡片一致）
        $options = self::getOptions();
        if ($options === null) {
            return '';
        }
        $themeBase = rtrim((string) ($options->themeUrl ?? ''), '/');
        if ($themeBase === '') {
            return '';
        }
        $endpoint = $themeBase . '/libs/BiliBili.php';
        $endpoint .= $bvid !== '' ? '?bv=' . rawurlencode($bvid) : '?av=' . $aid;
        $body = self::httpGet($endpoint, 6);
        if ($body === '') {
            return '';
        }
        $json = json_decode($body, true);
        if (!is_array($json) || empty($json['data']['pic'])) {
            return '';
        }
        return str_replace('http://', 'https://', (string) $json['data']['pic']);
    }

    /**
     * 简单 HTTP GET（返回响应体）
     *
     * @param string $url     地址
     * @param int    $timeout 超时秒数
     * @return string
     */
    private static function httpGet(string $url, int $timeout = 6): string
    {
        if (!function_exists('curl_init')) {
            $context = stream_context_create([
                'http' => ['method' => 'GET', 'timeout' => $timeout],
                'ssl'  => ['verify_peer' => false, 'verify_peer_name' => false],
            ]);
            $body = @file_get_contents($url, false, $context);
            return $body !== false ? (string) $body : '';
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 2,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_USERAGENT      => 'XPro-Theme/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $status !== 200) {
            return '';
        }
        return (string) $body;
    }

    /**
     * 过滤不应展示的图片地址
     *
     * @param string $url 地址
     * @return bool
     */
    private static function isBlockedUrl(string $url): bool
    {
        if (strpos($url, __TYPECHO_PLUGIN_DIR__ . '/TePass') !== false) {
            return true;
        }
        if (stripos($url, 'data:image') === 0) {
            return true;
        }
        return false;
    }

    /**
     * 从 URL 取文件名
     *
     * @param string $url      地址
     * @param string $fallback 兜底名称
     * @return string
     */
    private static function basenameFromUrl(string $url, string $fallback): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $name = rawurldecode((string) pathinfo($path, PATHINFO_BASENAME));
        if ($name === '' || strpos($name, '.') === false) {
            return $fallback;
        }
        return $name;
    }

    /**
     * 解析短代码属性
     *
     * @param string $attrStr 属性字符串
     * @return array<string,string>
     */
    private static function parseAttributes(string $attrStr): array
    {
        $attrs = [];
        if (preg_match_all('/([a-zA-Z_][\w-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\']+))/', $attrStr, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $value = $match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : ($match[4] ?? ''));
                $attrs[strtolower($match[1])] = $value;
            }
        }
        return $attrs;
    }

    /**
     * 解析 HTML 标签属性
     *
     * @param string $tag 标签字符串
     * @return array<string,string>
     */
    private static function extractTagAttributes(string $tag): array
    {
        $attrs = [];
        if (preg_match_all('/\b([a-zA-Z_:][-a-zA-Z0-9_:.]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/', $tag, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $value = $match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : ($match[4] ?? ''));
                $attrs[strtolower($match[1])] = $value;
            }
        }
        return $attrs;
    }

    /**
     * 移除代码块与行内代码，避免演示图片被提取
     *
     * @param string $content 原始内容
     * @return string
     */
    private static function stripCodeBlocks(string $content): string
    {
        if ($content === '') {
            return '';
        }
        $content = preg_replace('/^[ \t]*(`{3,}|~{3,})[^\n]*\n[\s\S]*?\n[ \t]*\1[ \t]*(?=\n|$)/m', ' ', $content) ?? $content;
        $content = preg_replace('/`{3,}[\s\S]*?`{3,}/', ' ', $content) ?? $content;
        $content = preg_replace('/~{3,}[\s\S]*?~{3,}/', ' ', $content) ?? $content;
        $content = preg_replace('#<(pre|code)\b[^>]*>[\s\S]*?</\1>#i', ' ', $content) ?? $content;
        $content = preg_replace('/`[^`\n]*`/', ' ', $content) ?? $content;
        return $content;
    }

    /**
     * 构建内容统计指纹（用于文件缓存失效）
     *
     * @param int                  $uid     用户 ID
     * @param \Widget\Options|null $options 站点配置
     * @return string
     */
    private static function buildFingerprint(int $uid, $options): string
    {
        try {
            $db = \Typecho\Db::get();
            $stats = $db->fetchRow(
                $db->select(['COUNT(cid)' => 'cnt', 'MAX(modified)' => 'maxModified', 'MAX(created)' => 'maxCreated'])
                    ->from('table.contents')
                    ->where('type IN ?', ['post', 'page'])
                    ->where('authorId = ?', $uid)
                    ->where('status = ?', 'publish')
            );
            return md5(json_encode([
                'version' => self::CACHE_VERSION,
                'stats'   => $stats,
                'siteUrl' => (string) ($options->siteUrl ?? ''),
                'index'   => (string) ($options->index ?? ''),
                'rewrite' => (string) ($options->rewrite ?? ''),
            ]));
        } catch (\Throwable $e) {
            return md5('fallback:' . $uid . ':' . time());
        }
    }

    /**
     * 获取用户媒体缓存文件路径
     *
     * @param int $uid 用户 ID
     * @return string
     */
    private static function cacheFile(int $uid): string
    {
        $dir = __DIR__ . '/cache/author-media';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        return is_dir($dir) && is_writable($dir) ? $dir . '/' . $uid . '.json' : '';
    }

    /**
     * 写入媒体缓存
     *
     * @param string $file        缓存文件
     * @param string $fingerprint 指纹
     * @param array  $items       媒体项
     * @return void
     */
    private static function writeCache(string $file, string $fingerprint, array $items): void
    {
        if ($file === '') {
            return;
        }
        $payload = json_encode(['fingerprint' => $fingerprint, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($payload === false) {
            return;
        }
        $tmp = $file . '.' . getmypid() . '.tmp';
        if (@file_put_contents($tmp, $payload) !== false) {
            @rename($tmp, $file);
        } else {
            @unlink($tmp);
        }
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
}
