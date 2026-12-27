<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 作者页模板
 *
 * @package XPro
 */

$uid = (int) $this->request->filter('int')->get('uid');
if ($uid <= 0) {
    $uid = (int) $this->getArchiveSlug();
}
$author = \Widget\Users\Author::allocWithAlias('xpro-author-page:' . $uid, ['uid' => $uid]);
if (!$author->have()) {
    $author = $this->author;
}
$uid           = (int) $author->uid;
$name          = (string) $author->screenName;
$mail          = (string) $author->mail;
$url           = (string) $author->url;
$permalink     = (string) $author->permalink;
$currentSort      = getArchiveSort();
$allowedSorts     = getAllowedArchiveSorts();
$currentSortLabel = $allowedSorts[$currentSort] ?? $allowedSorts['newest'];
$customAvatar  = XPro::getUserAvatar($uid);
$avatar        = XPro::avatar($mail, 100, true, $uid);
$cover         = XPro::getUserCover($uid);
$bio           = XPro::getUserBio($uid);
$isAdmin       = XPro::getUserInfo($uid, 'group') === 'administrator';

$currentUser = $this->user;
$isSelf      = $currentUser->hasLogin() && (int) $currentUser->uid === $uid;

$defaultCover = XPro::defaultPlaceholder();
$displayCover = $cover !== '' ? $cover : $defaultCover;

$postsCount = $this->getTotal();

$db = Typecho\Db::get();

$commentsPerPage = max(1, (int) $this->options->commentsPageSize);
$commentPage     = max(1, (int) $this->request->get('cpage', 1));

$commentsTotal = (int) $db->fetchObject(
    $db->select(['COUNT(coid)' => 'num'])
        ->from('table.comments')
        ->where('authorId = ?', $uid)
        ->where('status = ?', 'approved')
)->num;

$commentPages = (int) ceil($commentsTotal / $commentsPerPage);
if ($commentPage > $commentPages && $commentPages > 0) {
    $commentPage = $commentPages;
}

$mediaKind        = $this->request->get('mtype') === 'video' ? 'video' : 'image';
$isMediaActive    = $this->request->get('tab') === 'media' || $this->request->get('mpage') !== null || $this->request->get('mtype') !== null;
$isCommentsActive = !$isMediaActive && $this->request->get('cpage') !== null;
$isPostsActive    = !$isMediaActive && !$isCommentsActive;

$mediaPerPage = AuthorMedia::PER_PAGE;
$mediaCounts  = AuthorMedia::getCounts($uid);
$mediaTotal   = $mediaCounts['all'];
$mediaPagesByKind = [
    'image' => $mediaCounts['image'] > 0 ? (int) ceil($mediaCounts['image'] / $mediaPerPage) : 0,
    'video' => $mediaCounts['video'] > 0 ? (int) ceil($mediaCounts['video'] / $mediaPerPage) : 0,
];
$mediaFirstByKind = [];
foreach (['image', 'video'] as $mediaTypeKey) {
    if ($mediaTypeKey === $mediaKind && $mediaCounts[$mediaTypeKey] > 0) {
        $mediaFirstByKind[$mediaTypeKey] = AuthorMedia::getList($uid, 1, $mediaPerPage, $mediaTypeKey);
    } else {
        $mediaFirstByKind[$mediaTypeKey] = [
            'items'   => [],
            'total'   => $mediaCounts[$mediaTypeKey],
            'pages'   => $mediaPagesByKind[$mediaTypeKey],
            'page'    => 1,
            'perPage' => $mediaPerPage,
            'kind'    => $mediaTypeKey,
        ];
    }
}

$authorComments = $db->fetchAll(
    $db->select(
        'table.comments.*',
        'table.contents.title',
        'table.contents.slug',
        'table.contents.type as contentType',
        'table.contents.created as contentCreated'
    )
        ->from('table.comments')
        ->join('table.contents', 'table.contents.cid = table.comments.cid')
        ->where('table.comments.authorId = ?', $uid)
        ->where('table.comments.status = ?', 'approved')
        ->order('table.comments.created', Typecho\Db::SORT_DESC)
        ->limit($commentsPerPage)
        ->offset(($commentPage - 1) * $commentsPerPage)
);

$buildCommentPageUrl = static function (int $page) use ($permalink): string {
    $query = $_GET;
    unset($query['xpro_ajax']);
    if ($page >= 1) {
        $query['cpage'] = $page;
    } else {
        unset($query['cpage']);
    }
    $queryString = http_build_query($query);
    return $queryString !== '' ? $permalink . '?' . $queryString : $permalink;
};

$renderCommentItem = function (array $comment) use ($avatar, $name): void {
    $coid        = (int) $comment['coid'];
    $ownerId     = (int) ($comment['ownerId'] ?? 0);
    $isPrivate   = PrivateComment::isPrivate($comment);
    $locked      = $isPrivate && !PrivateComment::canView($comment, $ownerId);
    $commentText = $locked ? '' : AjaxComment::renderCommentText((string) $comment['text']);
    $commentTime = (int) $comment['created'];
    $postTitle   = (string) $comment['title'];
    $contentType = (string) ($comment['contentType'] ?? 'post');
    $postPermalink = '';
    if ($contentType !== '') {
        $postPermalink = Typecho\Common::url(
            Typecho\Router::url($contentType, $comment),
            $this->options->index
        );
    }
    $commentLink  = $postPermalink !== '' ? $postPermalink . '#comment-' . $coid : '#';
    $articleClass = 'comment-item';
    if ($isPrivate) {
        $articleClass .= $locked ? ' is-private is-private-locked' : ' is-private';
    }
    ?>
    <article class="<?= $articleClass; ?>" aria-label="<?php XPro::esc($name . '的评论'); ?>">
        <img src="<?php XPro::esc($avatar); ?>" alt="<?php XPro::esc($name . '的头像'); ?>" class="avatar" loading="lazy">
        <div class="comment-item-body">
            <div class="comment-item-meta">
                <span class="comment-item-author"><?php XPro::esc($name); ?></span>
                <span class="comment-item-badge">作者</span>
                <?php if ($isPrivate) { echo PrivateComment::renderBadge(); } ?>
                <time class="comment-item-date" datetime="<?php XPro::esc(XPro::formatIsoDate($commentTime)); ?>"><?php XPro::esc(XPro::relativeTime($commentTime)); ?></time>
            </div>
            <?php if ($locked) { ?>
            <div class="comment-item-text is-locked"><?= PrivateComment::renderLocked(); ?></div>
            <?php } else { ?>
            <div class="comment-item-text"><?= $commentText; ?></div>
            <?php } ?>
            <a class="comment-item-quote" href="<?php XPro::esc($commentLink); ?>"><?php XPro::esc($postTitle); ?></a>
        </div>
    </article>
    <?php
};

$isMediaAjax = (
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest' &&
    isset($_GET['xpro_ajax']) &&
    $_GET['xpro_ajax'] === 'media'
);
if ($isMediaAjax) {
    $mediaPage = max(1, (int) $this->request->get('mpage', 1));
    $mediaKindParam = (string) $this->request->get('mtype', 'image') === 'video' ? 'video' : 'image';
    $mediaData = AuthorMedia::getList($uid, $mediaPage, $mediaPerPage, $mediaKindParam);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok'      => true,
        'kind'    => $mediaData['kind'],
        'html'    => AuthorMedia::renderItems($mediaData['items']),
        'page'    => $mediaData['page'],
        'pages'   => $mediaData['pages'],
        'total'   => $mediaData['total'],
        'hasMore' => $mediaData['page'] < $mediaData['pages'],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$isAjax = (
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest' &&
    isset($_GET['xpro_ajax']) &&
    $_GET['xpro_ajax'] === 'comments'
);
if ($isAjax) {
    foreach ($authorComments as $comment) {
        $renderCommentItem($comment);
    }
    exit;
}

$this->need('header.php');

?>
<!-- ==================== 中间主内容 ==================== -->
<main id="main-content" class="main-content author-page">
    <!-- 粘性页面头部 -->
    <div class="author-page-header" role="region" aria-label="作者页面头部">
        <button class="author-back" id="author-back" type="button" aria-label="返回上一页" onclick="history.back()">
            <svg class="icon" aria-hidden="true" viewbox="0 0 24 24">
                <path d="M19 12H5"></path>
                <path d="M12 19l-7-7 7-7"></path>
            </svg>
        </button>
        <nav class="breadcrumb" aria-label="面包屑导航">
            <a href="<?php $this->options->siteUrl(); ?>" class="breadcrumb-item">首页</a>
            <span class="breadcrumb-sep" aria-hidden="true">
                <svg class="icon" aria-hidden="true" viewbox="0 0 24 24">
                    <path d="M9 6L15 12L9 18"></path>
                </svg>
            </span>
            <span class="post-breadcrumb-current" aria-current="page"><?php XPro::esc($name); ?></span>
        </nav>
    </div>

    <!-- 作者档案区 -->
    <section class="author-profile" aria-label="用户档案">
        <div class="author-cover">
            <a href="<?php XPro::esc($displayCover); ?>" data-fancybox="author-cover" data-type="image" data-caption="封面图">
                <img src="<?php XPro::esc($displayCover); ?>" alt="<?php XPro::esc($name . '的封面'); ?>" fetchpriority="high">
            </a>
        </div>
        <div class="author-identity">
            <div class="author-avatar-wrap">
                <img src="<?php XPro::esc($avatar); ?>" alt="<?php XPro::esc($name . '的头像'); ?>" class="author-avatar" fetchpriority="high">
            </div>
            <div class="author-actions">
                <?php if ($isSelf) { ?>
                <button class="btn-outline" type="button">编辑个人资料</button>
                <?php } ?>
            </div>
        </div>
        <div class="author-meta">
            <h1 class="author-name">
                <span class="author-name-text"><?php XPro::esc($name); ?></span>
                <?php if ($isAdmin) { ?>
                <span class="author-verified" title="管理员认证" aria-label="管理员认证">
                    <svg class="icon" aria-hidden="true" viewBox="0 0 24 24">
                        <path d="M22.25 12c0-1.43-.88-2.67-2.19-3.34.46-1.39.2-2.9-.81-3.91s-2.52-1.27-3.91-.81c-.66-1.31-1.91-2.19-3.34-2.19s-2.67.88-3.33 2.19c-1.4-.46-2.91-.2-3.92.81s-1.26 2.52-.8 3.91c-1.31.67-2.2 1.91-2.2 3.34s.89 2.67 2.2 3.34c-.46 1.39-.21 2.9.8 3.91s2.52 1.26 3.91.81c.67 1.31 1.91 2.19 3.34 2.19s2.68-.88 3.34-2.19c1.39.45 2.9.2 3.91-.81s1.27-2.52.81-3.91c1.31-.67 2.19-1.91 2.19-3.34zm-11.71 4.2L6.8 12.46l1.41-1.42 2.26 2.26 4.8-5.23 1.47 1.36-6.2 6.77z"></path>
                    </svg>
                </span>
                <?php } ?>
            </h1>
            <p class="author-handle"><?php XPro::esc($url !== '' ? $url : $permalink); ?></p>
        </div>
        <p class="author-bio"><?php XPro::esc($bio !== '' ? $bio : '这个人很懒，还没有填写简介。'); ?></p>
    </section>

    <!-- 文章 / 评论 / 照片视频 选项卡 -->
    <div class="author-tabs" data-tabs data-sort="<?php XPro::esc($currentSort); ?>">
        <div class="author-tabs-nav tabs-nav" role="tablist" aria-label="作者主页内容分类">
            <button class="tab<?php if ($isPostsActive) { ?> is-active<?php } ?>" role="tab" data-tab="posts" aria-selected="<?php echo $isPostsActive ? 'true' : 'false'; ?>" tabindex="<?php echo $isPostsActive ? '0' : '-1'; ?>">
                <span class="tab-label">文章 <?php if ($postsCount > 0) { ?><span class="tab-count"><?= $postsCount; ?></span><?php } ?></span>
                <span class="tab-sort-trigger" id="author-sort-btn" role="button" tabindex="0" aria-haspopup="listbox" aria-expanded="false" aria-label="文章筛选排序" title="筛选排序（当前：<?php XPro::esc($currentSortLabel); ?>）">
                    <svg class="icon" aria-hidden="true" viewbox="0 0 24 24"><path d="M11.9999 13.1714L16.9497 8.22168L18.3639 9.63589L11.9999 15.9999L5.63599 9.63589L7.0502 8.22168L11.9999 13.1714Z"></path></svg>
                </span>
            </button>
            <button class="tab<?php if ($isCommentsActive) { ?> is-active<?php } ?>" role="tab" data-tab="comments" aria-selected="<?php echo $isCommentsActive ? 'true' : 'false'; ?>" tabindex="<?php echo $isCommentsActive ? '0' : '-1'; ?>">
                评论 <?php if ($commentsTotal > 0) { ?><span class="tab-count"><?= $commentsTotal; ?></span><?php } ?>
            </button>
            <button class="tab<?php if ($isMediaActive) { ?> is-active<?php } ?>" role="tab" data-tab="media" aria-selected="<?php echo $isMediaActive ? 'true' : 'false'; ?>" tabindex="<?php echo $isMediaActive ? '0' : '-1'; ?>">
                照片/视频 <?php if ($mediaTotal > 0) { ?><span class="tab-count"><?= $mediaTotal; ?></span><?php } ?>
            </button>
            <!-- 文章筛选排序面板（复用归档页排序选项与样式） -->
            <div class="archive-sort-dropdown author-sort-dropdown" id="author-sort-panel" role="listbox" aria-label="文章筛选排序">
                <div class="author-sort-panel-title">筛选排序</div>
                <?php foreach ($allowedSorts as $sortKey => $sortLabel) {
                    $sortUrl   = buildArchiveSortUrl($permalink, $sortKey);
                    $isCurrent = $sortKey === $currentSort;
                ?>
                <a href="<?php XPro::esc($sortUrl); ?>" class="archive-sort-option<?= $isCurrent ? ' active' : ''; ?>" data-sort="<?php XPro::esc($sortKey); ?>" role="option"<?= $isCurrent ? ' aria-selected="true"' : ''; ?>><?php XPro::esc($sortLabel); ?></a>
                <?php } ?>
            </div>
        </div>

        <!-- 文章面板 -->
        <div class="author-tabs-panel tabs-panel<?php if ($isPostsActive) { ?> is-active<?php } ?>" role="tabpanel" data-panel="posts" aria-label="文章列表">
            <?php if ($this->have()) { ?>
                <?php $this->need('includes/article.php'); ?>
                <?php
                    $this->pageNav(
                        '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10.8284 12.0007L15.7782 16.9504L14.364 18.3646L8 12.0007L14.364 5.63672L15.7782 7.05093L10.8284 12.0007Z"></path></svg>',
                        '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M13.1717 12.0007L8.22192 7.05093L9.63614 5.63672L16.0001 12.0007L9.63614 18.3646L8.22192 16.9504L13.1717 12.0007Z"></path></svg>',
                        2,
                        '...',
                        [
                            'wrapTag'      => 'div',
                            'wrapClass'    => 'pagination',
                            'itemTag'      => '',
                            'currentClass' => 'page-btn active',
                            'prevClass'    => 'page-btn',
                            'nextClass'    => 'page-btn',
                            'textClass'    => 'page-btn'
                        ]
                    );
                ?>
            <?php } else { ?>
                <p class="author-empty" style="text-align: center; margin: 5rem; color: var(--text-muted);">暂无文章</p>
            <?php } ?>
        </div>

        <!-- 评论面板 -->
        <div class="author-tabs-panel tabs-panel<?php if ($isCommentsActive) { ?> is-active<?php } ?>" role="tabpanel" data-panel="comments" aria-label="评论列表">
            <?php if (!empty($authorComments)) { ?>
                <div class="author-comments-list">
                    <?php foreach ($authorComments as $comment) { $renderCommentItem($comment); } ?>
                </div>
                <?php if ($commentPage < $commentPages) { ?>
                    <button type="button" class="author-comments-more load-more-btn"
                            data-next-page="<?= $commentPage + 1; ?>"
                            data-total-pages="<?= $commentPages; ?>"
                            data-url="<?php XPro::esc($buildCommentPageUrl($commentPage + 1)); ?>"
                            aria-label="加载更多评论">
                        <span class="load-more-text">加载更多评论</span>
                        <span class="load-more-spinner" aria-hidden="true"></span>
                    </button>
                <?php } ?>
            <?php } else { ?>
                <p class="author-empty" style="text-align: center; margin: 5rem; color: var(--text-muted);">暂无评论</p>
            <?php } ?>
        </div>

        <!-- 照片/视频面板 -->
        <div class="author-tabs-panel tabs-panel<?php if ($isMediaActive) { ?> is-active<?php } ?>" role="tabpanel" data-panel="media" aria-label="照片视频列表">
            <div class="author-media" data-author-media
                 data-url="<?php XPro::esc($permalink); ?>"
                 data-kind="<?= $mediaKind; ?>"
                 data-per-page="<?= $mediaPerPage; ?>">
                <div class="author-media-subnav" role="tablist" aria-label="媒体类型">
                    <button type="button" class="author-media-subtab<?php if ($mediaKind === 'image') { ?> is-active<?php } ?>" role="tab" data-media-subtab="image" aria-selected="<?php echo $mediaKind === 'image' ? 'true' : 'false'; ?>">
                        照片 <?php if ($mediaCounts['image'] > 0) { ?><span class="tab-count"><?= $mediaCounts['image']; ?></span><?php } ?>
                    </button>
                    <button type="button" class="author-media-subtab<?php if ($mediaKind === 'video') { ?> is-active<?php } ?>" role="tab" data-media-subtab="video" aria-selected="<?php echo $mediaKind === 'video' ? 'true' : 'false'; ?>">
                        视频 <?php if ($mediaCounts['video'] > 0) { ?><span class="tab-count"><?= $mediaCounts['video']; ?></span><?php } ?>
                    </button>
                </div>
                <?php foreach (['image', 'video'] as $mediaTypeKey) {
                    $isPaneActive = $mediaTypeKey === $mediaKind;
                    $pane = $mediaFirstByKind[$mediaTypeKey];
                    $paneTotal = (int) $mediaCounts[$mediaTypeKey];
                    $panePages = (int) $mediaPagesByKind[$mediaTypeKey];
                    $paneLoaded = $isPaneActive || $paneTotal === 0 ? 1 : 0;
                    $paneLabel = $mediaTypeKey === 'image' ? '照片' : '视频';
                ?>
                <div class="author-media-pane<?php if ($isPaneActive) { ?> is-active<?php } ?>" data-media-pane="<?= $mediaTypeKey; ?>"
                     data-loaded="<?= $paneLoaded; ?>"
                     data-page="<?= $isPaneActive && $paneTotal > 0 ? 1 : 0; ?>"
                     data-pages="<?= $panePages; ?>"
                     data-total="<?= $paneTotal; ?>"<?php if (!$isPaneActive) { ?> hidden<?php } ?>>
                    <div class="author-media-grid" data-media-grid>
                        <?php if ($isPaneActive && !empty($pane['items'])) { echo AuthorMedia::renderItems($pane['items']); } ?>
                    </div>
                    <p class="author-media-empty" data-media-empty<?php if ($paneTotal > 0) { ?> hidden<?php } ?>>暂无<?= $paneLabel; ?></p>
                    <button type="button" class="author-media-more load-more-btn" data-media-more<?php if ($panePages <= 1) { ?> hidden<?php } ?>>
                        <span class="load-more-text">加载更多</span>
                        <span class="load-more-spinner" aria-hidden="true"></span>
                    </button>
                    <div class="author-media-sentinel" data-media-sentinel aria-hidden="true"></div>
                </div>
                <?php } ?>
            </div>
        </div>
    </div>
    
    <?php if ($isSelf) { ?>
    <!-- 编辑个人资料模态框 -->
    <div id="profile-modal" class="profile-modal" role="dialog" aria-modal="true" aria-labelledby="profile-modal-title" aria-hidden="true">
    <div class="profile-modal-backdrop"></div>
    <form id="profile-form" class="profile-modal-form profile-modal-panel" action="<?php echo Helper::Security()->getTokenUrl($permalink); ?>" method="post">
        <div class="profile-modal-header">
            <button class="profile-modal-close" type="button" aria-label="关闭">
                <svg class="icon" aria-hidden="true" viewbox="0 0 24 24">
                    <path d="M11.9997 10.5865L16.9495 5.63672L18.3637 7.05093L13.4139 12.0007L18.3637 16.9504L16.9495 18.3646L11.9997 13.4149L7.04996 18.3646L5.63574 16.9504L10.5855 12.0007L5.63574 7.05093L7.04996 5.63672L11.9997 10.5865Z"></path>
                </svg>
            </button>
            <h2 id="profile-modal-title" class="profile-modal-title">编辑个人资料</h2>
            <button class="profile-modal-save" type="submit">保存</button>
        </div>
        <div class="profile-modal-body">
            <div class="profile-modal-cover">
                <img src="<?php XPro::esc($displayCover); ?>" alt="封面预览">
            </div>
            <div class="profile-modal-avatar-wrap">
                <img src="<?php XPro::esc($avatar); ?>" alt="头像预览" class="profile-modal-avatar">
            </div>
            <div class="profile-modal-fields">
                <input type="hidden" name="xpro_profile_uid" value="<?= $uid; ?>">
                <div class="profile-modal-field">
                    <label for="profile-name-input">昵称</label>
                    <input type="text" id="profile-name-input" name="xpro_profile_nickname" value="<?php XPro::esc($name); ?>" maxlength="20" placeholder="你的昵称">
                </div>
                <div class="profile-modal-field">
                    <label for="profile-handle-input">个人主页</label>
                    <input type="url" id="profile-handle-input" name="xpro_profile_homepage" value="<?php XPro::esc($url); ?>" maxlength="100" placeholder="https://example.com">
                </div>
                <div class="profile-modal-field">
                    <label for="profile-mail-input">邮件地址</label>
                    <input type="email" id="profile-mail-input" name="xpro_profile_email" value="<?php XPro::esc($mail); ?>" maxlength="100" placeholder="example@example.com">
                    <span style="color: var(--text-muted);font-size: 0.75rem;">电子邮箱地址将作为此用户的主要联系方式，请不要与系统中现有的电子邮箱地址重复。</span>
                </div>
                <div class="profile-modal-field">
                    <label for="profile-bio-input">简介</label>
                    <textarea id="profile-bio-input" name="xpro_profile_bio" rows="3" maxlength="300" placeholder="写一段个人简介..."><?php XPro::esc($bio); ?></textarea>
                    <span class="profile-modal-char-count">0 / 300</span>
                </div>
                <div class="profile-modal-field">
                    <label for="profile-avatar-input">头像</label>
                    <input type="url" id="profile-avatar-input" name="xpro_profile_avatar" value="<?php XPro::esc($customAvatar); ?>" maxlength="500" placeholder="https://example.com/avatar.jpg">
                    <span style="color: var(--text-muted);font-size: 0.75rem;">留空默认使用Gravatar头像</span>
                </div>
                <div class="profile-modal-field">
                    <label for="profile-cover-input">封面</label>
                    <input type="url" id="profile-cover-input" name="xpro_profile_cover" value="<?php XPro::esc($cover); ?>" maxlength="500" placeholder="https://example.com/cover.jpg">
                </div>
            </div>
        </div>
    </form>
</div>
<?php } ?>
</main>
<!-- ==================== 右侧边栏 ==================== -->
<?php $this->need('includes/aside.php'); ?>
<!-- ==================== 页脚 ==================== -->
<?php $this->need('footer.php'); ?>
