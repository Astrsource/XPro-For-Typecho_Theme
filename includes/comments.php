<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 评论组件
 *
 * @package XPro
 */

$db       = \Typecho\Db::get();
$cid      = (int) $this->cid;
$commentsCount = (int) $this->commentsNum;

$user = \Typecho\Widget::widget('Widget_User');
$options = \Typecho\Widget::widget('Widget_Options');

/* 评论表情选择器：owo 表情数据（按后台配置过滤、合并并解析 CDN 源） */
$themeUrl  = rtrim((string) $options->themeUrl, '/');
$owoApiUrl = OwoHelper::getApiUrl();
$owoCdn    = OwoHelper::getCdnSource();

$hasLogin     = $user->hasLogin();
$commentAllowed = $this->allow('comment');

/* 评论提交接口：始终使用带 index.php 的绝对文章地址，避免伪静态 URL 下相对路径 404 */
$commentPostUrl = \Typecho\Router::url(
    (string) ($this->type ?? 'post'),
    [
        'cid'     => (int) $this->cid,
        'slug'    => (string) ($this->slug ?? ''),
        'created' => (int) ($this->created ?? 0),
        'type'    => (string) ($this->type ?? 'post'),
        'year'    => date('Y', (int) ($this->created ?? time())),
        'month'   => date('m', (int) ($this->created ?? time())),
        'day'     => date('d', (int) ($this->created ?? time())),
    ],
    $options->index
);

$pageSize  = max(1, (int) ($options->commentsPageSize ?? 10));
$order     = ((string) ($options->commentsOrder ?? 'ASC') === 'DESC') ? 'DESC' : 'ASC';
$threaded  = (bool) $options->commentsThreaded;

$ownerId = 0;
$ownerRow = $db->fetchRow(
    $db->select('authorId')->from('table.contents')->where('cid = ?', $cid)->limit(1)
);
if ($ownerRow) {
    $ownerId = (int) $ownerRow['authorId'];
}

$allApproved = $db->fetchAll(
    $db->select()->from('table.comments')
        ->where('cid = ?', $cid)
        ->where('status = ?', 'approved')
        ->order('created', \Typecho\Db::SORT_ASC)
);

$childrenMap = [];
foreach ($allApproved as $row) {
    $parentCoid = (int) $row['parent'];
    if ($parentCoid !== 0) {
        $childrenMap[$parentCoid][] = $row;
    }
}

$topRows = [];
foreach ($allApproved as $row) {
    if ((int) $row['parent'] === 0) {
        $topRows[] = $row;
    }
}

if ($order === 'DESC') {
    $topRows = array_reverse($topRows);
}

$totalTop = count($topRows);
$hasMore  = $totalTop > $pageSize;
if ($hasMore) {
    $topRows = array_slice($topRows, 0, $pageSize);
}

$rememberAuthor = \Typecho\Cookie::get('__typecho_remember_author');
$rememberMail   = \Typecho\Cookie::get('__typecho_remember_mail');
$rememberUrl    = \Typecho\Cookie::get('__typecho_remember_url');

$formAvatar = XPro::avatar($hasLogin ? (string) $user->mail : '', 80, true, $hasLogin ? (int) $user->uid : null);
$formAuthor = $hasLogin
    ? htmlspecialchars((string) $user->screenName, ENT_QUOTES, 'UTF-8')
    : htmlspecialchars((string) $rememberAuthor, ENT_QUOTES, 'UTF-8');
$formMail   = $hasLogin
    ? htmlspecialchars((string) $user->mail, ENT_QUOTES, 'UTF-8')
    : htmlspecialchars((string) $rememberMail, ENT_QUOTES, 'UTF-8');
$formUrl    = $hasLogin
    ? htmlspecialchars((string) $user->url, ENT_QUOTES, 'UTF-8')
    : htmlspecialchars((string) $rememberUrl, ENT_QUOTES, 'UTF-8');
?>

<script>window.XPRO_COMMENT_CID = "<?= $cid; ?>";</script>

<section class="post-comments" id="comments" aria-label="评论区">
    <h2 class="post-comments-title">评论（<?= $commentsCount; ?>）</h2>

    <?php if ($commentAllowed) { ?>
    <form class="comment-form" id="comment-form" aria-label="发表评论" data-cid="<?= $cid; ?>" data-comment-url="<?php XPro::esc($commentPostUrl); ?>">
        <img src="<?= $formAvatar; ?>" alt="当前用户头像" class="avatar" loading="lazy">
        <div class="comment-form-body">
            <?php if (!$hasLogin) { ?>
            <div class="comment-form-fields">
                <input type="text" class="comment-form-input text" name="author" value="<?= $formAuthor; ?>" placeholder="称呼" aria-label="评论者名称">
                <input type="email" class="comment-form-input text" name="mail" value="<?= $formMail; ?>" placeholder="邮箱" aria-label="评论者邮箱">
                <input type="url" class="comment-form-input text" name="url" value="<?= $formUrl; ?>" placeholder="网址（选填）" aria-label="评论者网址">
            </div>
            <?php } ?>
            <textarea class="comment-form-input" id="comment-form-textarea" name="text" placeholder="写下你的想法..." aria-label="评论内容"></textarea>
            <div class="comment-form-actions">
                <div class="comment-form-actions-left">
                    <label class="comment-form-private">
                        <input type="checkbox" class="comment-form-private-input" id="comment-form-private" aria-label="私密评论">
                        <span class="comment-form-private-switch" aria-hidden="true"></span>
                        <span class="comment-form-private-label">私密评论</span>
                    </label>
                    <div class="comment-emoji-picker">
                        <button type="button" class="comment-form-btn ghost icon-only comment-emoji-trigger" id="comment-emoji-trigger" aria-label="插入表情" title="插入表情" aria-haspopup="dialog" aria-expanded="false" aria-controls="comment-emoji-panel">
                            <svg class="icon" aria-hidden="true" viewBox="0 0 24 24">
                                <path d="M12 22C6.47715 22 2 17.5228 2 12C2 6.47715 6.47715 2 12 2C17.5228 2 22 6.47715 22 12C22 17.5228 17.5228 22 12 22ZM12 20C16.4183 20 20 16.4183 20 12C20 7.58172 16.4183 4 12 4C7.58172 4 4 7.58172 4 12C4 16.4183 7.58172 20 12 20ZM8.5 12.5C9.32843 12.5 10 11.8284 10 11C10 10.1716 9.32843 9.5 8.5 9.5C7.67157 9.5 7 10.1716 7 11C7 11.8284 7.67157 12.5 8.5 12.5ZM15.5 12.5C16.3284 12.5 17 11.8284 17 11C17 10.1716 16.3284 9.5 15.5 9.5C14.6716 9.5 14 10.1716 14 11C14 11.8284 14.6716 12.5 15.5 12.5ZM12 17C9.79086 17 8 15.2091 8 13H10C10 14.1046 10.8954 15 12 15C13.1046 15 14 14.1046 14 13H16C16 15.2091 14.2091 17 12 17Z"></path>
                            </svg>
                        </button>
                        <div class="comment-emoji-panel" id="comment-emoji-panel" role="dialog" aria-label="表情选择器" data-owo-api="<?php XPro::esc($owoApiUrl); ?>" data-owo-cdn="<?php XPro::esc($owoCdn); ?>" data-theme-url="<?php XPro::esc($themeUrl); ?>" hidden>
                            <div class="comment-emoji-tabs" role="tablist" aria-label="表情类型">
                                <button type="button" class="comment-emoji-tab active" data-tab="emoji" role="tab" aria-selected="true">表情</button>
                                <button type="button" class="comment-emoji-tab" data-tab="kaomoji" role="tab" aria-selected="false">颜文字</button>
                                <button type="button" class="comment-emoji-tab" data-tab="owo" role="tab" aria-selected="false">owo</button>
                            </div>
                            <div class="comment-emoji-body">
                                <div class="comment-emoji-pane" data-pane="emoji" role="tabpanel">
                                    <div class="comment-emoji-cats" role="tablist" aria-label="表情分类"></div>
                                    <div class="comment-emoji-grid"></div>
                                </div>
                                <div class="comment-emoji-pane" data-pane="kaomoji" role="tabpanel" hidden>
                                    <div class="comment-kaomoji-list"></div>
                                </div>
                                <div class="comment-emoji-pane" data-pane="owo" role="tabpanel" hidden>
                                    <div class="comment-owo-folders" role="tablist" aria-label="owo 表情分组"></div>
                                    <div class="comment-owo-grid"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="comment-form-actions-right">
                    <button type="button" class="comment-form-btn ghost icon-only" id="comment-form-cancel" hidden aria-label="取消回复">
                        <svg class="icon" aria-hidden="true" viewBox="0 0 24 24">
                            <path d="M11.9997 10.5865L16.9495 5.63672L18.3637 7.05093L13.4139 12.0007L18.3637 16.9504L16.9495 18.3646L11.9997 13.4149L7.04996 18.3646L5.63574 16.9504L10.5855 12.0007L5.63574 7.05093L7.04996 5.63672L11.9997 10.5865Z"></path>
                        </svg>
                    </button>
                    <button type="submit" class="comment-form-btn primary">发送</button>
                </div>
            </div>
        </div>
    </form>
    <?php } else { ?>
    <div class="comment-closed">
        <p>评论已关闭</p>
    </div>
    <?php } ?>

    <div class="comment-list">
        <?php $commentMap = PrivateComment::mapComments($allApproved); ?>
        <?php foreach ($topRows as $row) { ?>
            <?= AjaxComment::renderCommentItem($row, $ownerId, $allApproved, $commentMap); ?>
            <?php if ($threaded) {
                $descendants = [];
                $queue = $childrenMap[(int) $row['coid']] ?? [];
                while (!empty($queue)) {
                    $current = array_shift($queue);
                    $descendants[] = $current;
                    $childCoid = (int) $current['coid'];
                    if (!empty($childrenMap[$childCoid])) {
                        $queue = array_merge($queue, $childrenMap[$childCoid]);
                    }
                }
                usort($descendants, function ($a, $b) {
                    return ($a['created'] ?? 0) - ($b['created'] ?? 0);
                });
                foreach ($descendants as $desc) {
                    echo AjaxComment::renderCommentItem($desc, $ownerId, $allApproved, $commentMap);
                }
            } ?>
        <?php } ?>
    </div>

    <?php if ($hasMore) { ?>
    <button type="button" class="author-comments-more"
            data-cid="<?= $cid; ?>"
            data-next-page="2"
            data-page-size="<?= $pageSize; ?>"
            data-order="<?= $order; ?>"
            aria-label="加载更多评论">
        <span class="load-more-text">加载更多评论</span>
        <span class="load-more-spinner" aria-hidden="true"></span>
    </button>
    <?php } ?>
</section>
