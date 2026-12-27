<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 主题函数文件
 *
 * 注册自动加载器、主题钩子、归档排序、短代码等功能。
 *
 * @package XPro
 */


spl_autoload_register(function ($className) {
    $map = [
        'XPro'              => __DIR__ . '/libs/XPro.php',
        'Backup'            => __DIR__ . '/libs/Backup.php',
        'SeoHelper'         => __DIR__ . '/libs/SeoHelper.php',
        'ThumbnailHelper'   => __DIR__ . '/libs/ThumbnailHelper.php',
        'ContentFilter'     => __DIR__ . '/libs/ContentFilter.php',
        'MarkdownExt'       => __DIR__ . '/libs/MarkdownExt.php',
        'HotSearch'         => __DIR__ . '/libs/HotSearch.php',
        'AjaxComment'       => __DIR__ . '/libs/AjaxComment.php',
        'ReplyVisible'      => __DIR__ . '/libs/ReplyVisible.php',
        'PrivateComment'    => __DIR__ . '/libs/PrivateComment.php',
        'OwoHelper'         => __DIR__ . '/libs/OwoHelper.php',
        'ExternalLink'      => __DIR__ . '/libs/ExternalLink.php',
        'AuthorMedia'       => __DIR__ . '/libs/AuthorMedia.php',
        'ThumbCache'        => __DIR__ . '/libs/ThumbCache.php',
        'VideoCover'        => __DIR__ . '/libs/VideoCover.php',
    ];

    if (isset($map[$className])) {
        require_once $map[$className];
        return;
    }

    $file = __DIR__ . '/libs/' . str_replace('\\', '/', $className) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

require_once __DIR__ . '/libs/FunctionsConfig.php';

Typecho_Plugin::factory('Widget_Abstract_Contents')->contentEx = ['ContentFilter', 'parseContent'];
Typecho_Plugin::factory('Widget_Abstract_Contents')->excerptEx = ['ContentFilter', 'parseContent'];
Typecho_Plugin::factory('Widget_Abstract_Contents')->markdown = ['MarkdownExt', 'parse'];
Typecho_Plugin::factory('Widget_Abstract_Comments')->markdown = ['MarkdownExt', 'parse'];
Typecho_Plugin::factory('Widget_Archive')->callHead = ['Add_Config', 'header'];
Typecho_Plugin::factory('Widget_Archive')->footer = ['Add_Config', 'footer'];  
Typecho_Plugin::factory('admin/write-post.php')->bottom = ['Add_Config', 'Button'];  
Typecho_Plugin::factory('admin/write-page.php')->bottom = ['Add_Config', 'Button'];  

//Typecho_Plugin::factory('Widget_Abstract_Contents')->markdown = ['Markdown', 'parse'];
//Typecho_Plugin::factory('Widget_Abstract_Comments')->markdown = ['Markdown', 'parse'];

// class Markdown {
//     private static $parser = null;

//     /**
//      * 获取单例解析器（避免重复加载文件）
//      */
//     private static function getParser()
//     {
//         if (self::$parser === null) {
//             // 加载 ParsedownExtra 类
//             require_once __DIR__ . '/libs/Parsedown.php';
//             require_once __DIR__ . '/libs/ParsedownExtra.php';
//             require_once __DIR__ . '/libs/Parser.php';

//             self::$parser = new Parser();

//             // ---------- 可选配置 ----------
//             // 1. 将普通换行转为 <br>（符合 GFM 习惯）
//             self::$parser->setBreaksEnabled(true);

//             // 2. 转义 HTML 标签，防止 XSS（推荐开启）
//             //    开启后，用户输入的 HTML 会被转义为纯文本，只解析 Markdown
//             //self::$parser->setMarkupEscaped(false);

//             // 3. 安全模式，防止解析错误（推荐开启）
//             //    开启后，解析器会严格遵守 Markdown 规范，避免解析错误
//             //self::$parser->setSafeMode(false);
//         }
//         return self::$parser;
//     }

//     /**
//      * 静态回调方法，供 Typecho 调用
//      */
//     public static function parse($text)
//     {
//         $parser = self::getParser();
//         return $parser->text($text);
//     }
// }

/**
 * 主题初始化入口
 *
 * 处理点赞、作者资料更新、热搜记录、热门搜索 HTML 等请求，并修复 Typecho 1.3.0 row 缓存问题。
 *
 * @param \Widget\Archive $archive 文章归档对象
 */
function themeInit($archive) {
    if ($archive->is('single') && $archive->request->isPost() && $archive->request->get('themeAction') === 'comment') {
        AjaxComment::submit($archive);
    }

    if ($archive->is('single') && $archive->request->get('themeAction') === 'loadMoreComments') {
        AjaxComment::loadMore($archive);
    }

    if ($archive->request->get('action') === 'go') {
        ExternalLink::render($archive);
        exit;
    }

    if ($archive->request->get('action') === 'mediaThumb') {
        ThumbCache::output($archive);
        exit;
    }

    if ($archive->request->get('action') === 'videoCover') {
        VideoCover::output($archive);
        exit;
    }

    if ($archive->request->get('action') == 'like') {
        header('Content-Type: application/json; charset=utf-8');
        $cid = (int) $archive->request->get('cid', 0);
        if ($cid <= 0) {
            echo json_encode(['error' => '无效文章']);
            exit;
        }
        $result = XPro::leLike($cid);
        echo json_encode(['success' => true, 'likes' => $result['likes'], 'liked' => $result['liked']]);
        exit;
    }

    // 按当前页面 URL 重新生成登出令牌：Typecho 校验 Referer，PJAX 后侧边栏不重渲染，旧令牌会失效
    if ($archive->request->get('action') == 'logoutUrl') {
        header('Content-Type: application/json; charset=utf-8');
        $logoutUrl = '';
        $user = \Widget\User::alloc();
        if ($user->hasLogin()) {
            $pageUrl = trim((string) $archive->request->get('url', ''));
            $prefix  = rtrim((string) $archive->request->getUrlPrefix(), '/');
            if ($pageUrl !== '' && ($pageUrl === $prefix || strpos($pageUrl, $prefix . '/') === 0)) {
                $logoutUrl = Helper::security()->getTokenUrl(
                    \Typecho\Common::url('/action/logout', Helper::options()->index),
                    $pageUrl
                );
            }
        }
        echo json_encode(['url' => $logoutUrl]);
        exit;
    }

    if ($archive->is('single') && $archive->hidden) {
        $archive->response->setStatus(200);
    }

    if ($archive->is('author') && $archive->request->isPost() && $archive->request->is('xpro_profile_uid')) {
        handleXProProfileUpdate($archive);
    }

    if ($archive->request->get('action') == 'record') {
        $keyword = trim($archive->request->get('keyword', ''));
        if (!empty($keyword)) {
            HotSearch::log($keyword);
        }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true]);
        exit;
    }

    if ($archive->request->get('action') == 'hotSearchHTML') {
        header('Content-Type: text/html; charset=utf-8');
        HotSearch::render(10, [
            'wrapper' => '{items}',
            'item'    => '<span class="chip" role="button">{keyword}</span>',
            'empty'   => '<span>暂无热门搜索</span>',
        ]);
        exit;
    }

    if ($archive->request->get('action') == 'refreshMusic') {
        header('Content-Type: application/json; charset=utf-8');
        $source = (string) $archive->request->get('source', '');
        $id     = (string) $archive->request->get('id', '');
        $result = ['code' => 1, 'error' => '参数错误'];
        if (in_array($source, ['Netease', 'QQMusic', 'Kugou'], true) && $id !== '') {
            try {
                if (!class_exists('MusicParserFactory', false)) {
                    require_once __DIR__ . '/libs/MusicParser.php';
                }
                MusicParserFactory::init(new FileCache(), new HttpClient());
                // 走 refreshMusicUrl(sync=true)：开启本地下载时同步下载完成后再返回，
                // 避免前端拿到远程 URL 再次失败形成循环
                $data = MusicParserFactory::refreshMusicUrl($source, $id, true);
                if (!empty($data['url'])) {
                    $slim = MusicHelper::slim($data);
                    $result = ['code' => 0, 'data' => [
                        'url'    => $slim['url'] ?? '',
                        'name'   => $slim['name'] ?? '',
                        'artist' => $slim['artist'] ?? '',
                        'pic'    => $slim['pic'] ?? '',
                    ]];
                } else {
                    $result = ['code' => 1, 'error' => '获取失败'];
                }
            } catch (\Throwable $e) {
                $result = ['code' => 1, 'error' => '服务器错误'];
            }
        }
        echo json_encode($result);
        exit;
    }

    $ref = new \ReflectionProperty(\Typecho\Widget::class, 'row');
    //$ref->setAccessible(true); PHP8.1及以上不需要
    $row = $ref->getValue($archive);
    unset(
        $row['#content'],
        $row['#excerpt'],
        $row['#plainExcerpt'],
        $row['#summary'],
        $row['#description']
    );
    $ref->setValue($archive, $row);
}

/**
 * 处理作者资料更新提交
 *
 * @param \Widget\Archive $archive 文章归档对象
 * @return void
 */
function handleXProProfileUpdate($archive): void {
    $user = Typecho\Widget::widget('Widget_User');
    if (!$user->hasLogin()) {
        return;
    }

    Helper::security()->protect();

    $uid = (int) $archive->request->filter('int')->get('xpro_profile_uid');
    if ($uid <= 0 || $uid !== (int) $user->uid) {
        return;
    }

    $bio      = trim((string) $archive->request->get('xpro_profile_bio'));
    $cover    = trim((string) $archive->request->get('xpro_profile_cover'));
    $avatar   = trim((string) $archive->request->get('xpro_profile_avatar'));
    $nickname = trim((string) $archive->request->get('xpro_profile_nickname'));
    $homepage = trim((string) $archive->request->get('xpro_profile_homepage'));
    $email    = trim((string) $archive->request->get('xpro_profile_email'));

    XPro::updateUserProfile($uid, [
        'bio'        => $bio,
        'cover'      => $cover,
        'avatar'     => $avatar,
        'screenName' => $nickname,
        'url'        => $homepage,
        'mail'       => $email,
    ]);

    $options = Typecho\Widget::widget('Widget_Options');
    $archive->response->redirect(Typecho\Router::url('author', ['uid' => $uid], $options->index));
    exit;
}

/**
 * 允许的归档排序方式
 *
 * @return array<string, string>
 */
function getAllowedArchiveSorts(): array
{
    return [
        'newest'        => '最新发布',
        'oldest'        => '最早发布',
        'most-comments' => '最多评论',
        'most-likes'    => '最多点赞',
        'most-views'    => '最多浏览',
    ];
}

/**
 * 获取当前归档页排序参数
 *
 * @return string
 */
function getArchiveSort(): string
{
    $sort = $_GET['sort'] ?? 'newest';
    if (!is_string($sort) || !array_key_exists($sort, getAllowedArchiveSorts())) {
        return 'newest';
    }
    return $sort;
}

/**
 * 生成指定排序方式的 URL
 *
 * @param string $url 原始 URL
 * @param string $sort 排序方式
 * @return string
 */
function buildArchiveSortUrl(string $url, string $sort): string
{
    $url = preg_replace('/([?&])sort=[^&]*&?/', '$1', $url);
    $url = rtrim($url, '?&');
    if ($sort !== 'newest') {
        $separator = str_contains($url, '?') ? '&' : '?';
        $url .= $separator . 'sort=' . urlencode($sort);
    }
    return $url;
}

/**
 * 归档页排序钩子
 *
 * @param \Widget\Archive $archive 文章归档组件
 * @param \Typecho\Db\Query $select 数据库查询对象
 * @return void
 */
\Typecho\Plugin::factory('Widget_Archive')->query = function (\Widget\Archive $archive, \Typecho\Db\Query $select): void {
    $archiveTypes = [
        'category', 'category_page',
        'tag', 'tag_page',
        'author', 'author_page',
        'archive_year', 'archive_year_page',
        'archive_month', 'archive_month_page',
        'archive_day', 'archive_day_page',
        'archive', 'archive_page',
        'search', 'search_page',
    ];

    $type = $archive->parameter->type;
    if (in_array($type, $archiveTypes, true)) {
        $sort = getArchiveSort();
        $select->cleanAttribute('order');

        switch ($sort) {
            case 'oldest':
                $select->order('table.contents.created', \Typecho\Db::SORT_ASC);
                break;
            case 'most-comments':
                $select->order('table.contents.commentsNum', \Typecho\Db::SORT_DESC);
                break;
            case 'most-views':
                $select->order('table.contents.views', \Typecho\Db::SORT_DESC);
                break;
            case 'most-likes':
                $select->order('table.contents.likes', \Typecho\Db::SORT_DESC);
                break;
            case 'newest':
            default:
                $select->order('table.contents.created', \Typecho\Db::SORT_DESC);
                break;
        }
    }

    $archive->db->fetchAll($select, [$archive, 'push']);
};

/**
 * 热门文章 Widget
 *
 * 按浏览量降序排列，排除加密和未发布文章。
 *
 * @package XPro
 */
class Widget_Post_hot extends \Widget_Abstract_Contents
{
    /**
     * 执行查询并按浏览量降序输出
     *
     * @return void
     */
    public function execute(): void
    {
        $select = $this->select()
            ->where("table.contents.password IS NULL OR table.contents.password = ''")
            ->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created <= ?', time())
            ->where('table.contents.type = ?', 'post')
            ->limit((int) ($this->parameter->pageSize))
            ->order('table.contents.views', \Typecho\Db::SORT_DESC);

        $this->db->fetchAll($select, [$this, 'push']);
    }
}

class Add_Config  
{
    /**  
     * 添加额外编辑器按钮  
     *   
     */  
    public static function Button()
    {
        $themeUrl  = OwoHelper::getThemeUrl();
        $owoConfig = [
            'api'      => OwoHelper::getApiUrl(),
            'cdn'      => OwoHelper::getCdnSource(),
            'themeUrl' => $themeUrl,
        ];
        echo '<script>window.XPRO_EDITOR_OWO = ' . json_encode($owoConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . ';</script>';
        echo '<script type="text/javascript" src="' . $themeUrl . '/libs/libs.js"></script>';
    }
    
    /**  
     * 加载在头部  
     *   
     * @return Widget_Archive  
     */  
    public static function header($archive)  
    {  
        Typecho_Widget::widget('Widget_Options')->add_head();  
    }
    
    /**  
     * 加载在尾部  
     *   
     * @return Widget_Archive  
     */  
    public static function footer($archive)  
    {  
        Typecho_Widget::widget('Widget_Options')->add_body();  
    }
}

/**
 * 获取当前主题版本号（读取主题 index.php 的 @version 注释）
 *
 * @return string 版本号，失败时返回空字符串
 */
function xproGetThemeVersion(): string
{
    $indexFile = __DIR__ . '/index.php';
    if (!is_file($indexFile)) {
        return '';
    }
    $content = (string) file_get_contents($indexFile);
    if (preg_match('/@version\s+([0-9A-Za-z._-]+)/', $content, $matches)) {
        return trim($matches[1]);
    }
    return '';
}

/**
 * 规范化版本号（去掉 v 前缀并补齐三段式），便于版本比较
 *
 * @param string $version 原始版本号
 * @return string
 */
function xproNormalizeVersion(string $version): string
{
    $version = ltrim(trim($version), 'vV');
    if (preg_match('/^\d+(?:\.\d+)*/', $version, $matches)) {
        $core = $matches[0];
        $parts = explode('.', $core);
        while (count($parts) < 3) {
            $parts[] = '0';
        }
        $version = implode('.', $parts) . substr($version, strlen($core));
    }
    return $version;
}

/**
 * 请求 GitHub 最新 Release 信息
 *
 * @param string $error 请求失败时的错误信息
 * @return array|null 包含 tag_name、html_url、download_url 的数组，失败时返回 null
 */
function xproFetchLatestRelease(string &$error): ?array
{
    if (!function_exists('curl_init')) {
        $error = 'PHP 未启用 cURL 扩展';
        return null;
    }

    // 获取最新 Release 的 Tag 名（即版本号）
    $api = 'https://api.github.com/repos/Astrsource/XPro-For-Typecho_Theme/releases/latest';
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL            => $api,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_USERAGENT      => 'XPro-Theme-Version-Check',
        CURLOPT_HTTPHEADER     => ['Accept: application/vnd.github+json'],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    $resp = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($resp === false || $httpCode !== 200) {
        $error = 'GitHub API 请求失败（HTTP ' . $httpCode . '）';
        return null;
    }

    // 解析返回的 JSON，其中的 tag_name 字段就是版本号
    $data = json_decode((string) $resp, true);
    if (!is_array($data) || empty($data['tag_name']) || !is_string($data['tag_name'])) {
        $error = 'GitHub API 返回数据解析失败';
        return null;
    }

    $tagName = trim($data['tag_name']);
    $htmlUrl = isset($data['html_url']) && is_string($data['html_url']) ? $data['html_url'] : '';

    // 优先使用 Release 附件下载地址，无附件时回退到对应标签的源码压缩包
    $downloadUrl = '';
    if (!empty($data['assets']) && is_array($data['assets'])) {
        foreach ($data['assets'] as $asset) {
            if (!empty($asset['browser_download_url']) && is_string($asset['browser_download_url'])) {
                $downloadUrl = $asset['browser_download_url'];
                break;
            }
        }
    }
    if ($downloadUrl === '') {
        $downloadUrl = 'https://github.com/Astrsource/XPro-For-Typecho_Theme/archive/refs/tags/'
            . rawurlencode($tagName) . '.zip';
    }

    return [
        'tag_name'     => $tagName,
        'html_url'     => $htmlUrl,
        'download_url' => $downloadUrl,
    ];
}

/**
 * 获取最新 Release 信息（带本地文件缓存）
 *
 * @return array{tag_name: ?string, html_url: string, download_url: string, error: string}
 */
function xproGetLatestRelease(): array
{
    $cacheFile = __DIR__ . '/libs/cache/github/github_theme_release.json';

    // 手动点击「重新检测」时先清除缓存
    if (isset($_GET['xpro_refresh_version'])) {
        @unlink($cacheFile);
    }

    $cached = null;
    if (is_file($cacheFile)) {
        $data = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($data)) {
            $cached = $data;
        }
    }

    if (is_array($cached) && ($cached['expires_at'] ?? 0) > time()) {
        return [
            'tag_name'     => isset($cached['tag_name']) && is_string($cached['tag_name']) && $cached['tag_name'] !== '' ? $cached['tag_name'] : null,
            'html_url'     => isset($cached['html_url']) && is_string($cached['html_url']) ? $cached['html_url'] : '',
            'download_url' => isset($cached['download_url']) && is_string($cached['download_url']) ? $cached['download_url'] : '',
            'error'        => isset($cached['error']) && is_string($cached['error']) ? $cached['error'] : '',
        ];
    }

    $error = '';
    $release = xproFetchLatestRelease($error);

    $cacheDir = dirname($cacheFile);
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0755, true);
    }

    if ($release !== null) {
        @file_put_contents($cacheFile, json_encode([
            'tag_name'     => $release['tag_name'],
            'html_url'     => $release['html_url'],
            'download_url' => $release['download_url'],
            'error'        => '',
            'expires_at'   => time() + 36000,
        ], JSON_UNESCAPED_UNICODE));
        return [
            'tag_name'     => $release['tag_name'],
            'html_url'     => $release['html_url'],
            'download_url' => $release['download_url'],
            'error'        => '',
        ];
    }

    // 请求失败：优先沿用旧缓存数据，并短时缓存失败状态避免频繁请求
    $stale = [
        'tag_name'     => is_array($cached) && !empty($cached['tag_name']) ? (string) $cached['tag_name'] : null,
        'html_url'     => is_array($cached) && !empty($cached['html_url']) ? (string) $cached['html_url'] : '',
        'download_url' => is_array($cached) && !empty($cached['download_url']) ? (string) $cached['download_url'] : '',
    ];
    @file_put_contents($cacheFile, json_encode([
        'tag_name'     => $stale['tag_name'],
        'html_url'     => $stale['html_url'],
        'download_url' => $stale['download_url'],
        'error'        => $error,
        'expires_at'   => time() + 600,
    ], JSON_UNESCAPED_UNICODE));
    $stale['error'] = $error;
    return $stale;
}

/**
 * 输出版本更新提醒（当前版本、最新版本、GitHub 下载链接）
 *
 * @return void
 */
function xproThemeVersionNotice(): void
{
    $current = xproGetThemeVersion();
    $release = xproGetLatestRelease();
    $latest = $release['tag_name'];
    $hasUpdate = false;

    if ($current !== '' && $latest !== null) {
        $hasUpdate = version_compare(
            xproNormalizeVersion($latest),
            xproNormalizeVersion($current),
            '>'
        );
    }

    $repoUrl = 'https://github.com/Astrsource/XPro-For-Typecho_Theme';
    $actionUrl = Typecho_Common::url('options-theme.php', Helper::options()->adminUrl);
    $refreshUrl = $actionUrl . '?xpro_refresh_version=1';
    $downloadUrl = $release['download_url'] !== '' ? $release['download_url'] : $repoUrl;

    if ($latest === null) {
        $latestText  = '检测失败';
        $statusText  = '暂时无法检测最新版本：' . $release['error'];
        $statusColor = '#999';
    } elseif ($current === '') {
        $latestText  = $latest;
        $statusText  = '无法读取当前主题版本号';
        $statusColor = '#faad14';
    } elseif ($hasUpdate) {
        $latestText  = $latest;
        $statusText  = '发现新版本 ' . $latest . '，请前往 GitHub 下载更新';
        $statusColor = '#fa8c16';
    } else {
        $latestText  = $latest;
        $statusText  = '✓ 当前已是最新版本';
        $statusColor = '#52c41a';
    }

    echo '<div class="xpro-version-notice" style="margin-top:16px;padding-top:14px;border-top:1px solid #edf1f6;display:flex;gap:12px;justify-content:space-between;align-items:center;flex-wrap:wrap;">'
        . '<div style="font-size:13px;color:#4b5563;line-height:1.9;">'
        . '<div>当前版本：<strong style="color:#1f2937;">' . htmlspecialchars($current !== '' ? $current : '未知', ENT_QUOTES, 'UTF-8') . '</strong></div>'
        . '<div>最新版本：<strong style="color:#1f2937;">' . htmlspecialchars($latestText, ENT_QUOTES, 'UTF-8') . '</strong>'
        . '<a href="' . htmlspecialchars($refreshUrl, ENT_QUOTES, 'UTF-8') . '" style="margin-left:8px;font-size:12px;color:#1890ff;text-decoration:none;">重新检测</a></div>'
        . '<div style="font-size:12px;color:' . $statusColor . ';">' . htmlspecialchars($statusText, ENT_QUOTES, 'UTF-8') . '</div>'
        . '</div>'
        . '<a class="backup-btn' . ($hasUpdate ? ' primary' : '') . '" href="' . htmlspecialchars($downloadUrl, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" style="text-decoration:none;display:inline-flex;align-items:center;">GitHub 下载</a>'
        . '</div>';
}