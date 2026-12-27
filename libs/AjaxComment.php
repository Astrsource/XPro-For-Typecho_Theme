<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * Ajax 评论后端处理（扁平化嵌套）
 *
 * @package XPro
 */
class AjaxComment
{
    /**
     * 提交 / 回复评论
     *
     * @param \Widget\Archive $archive
     * @return void
     */
    public static function submit($archive): void
    {
        $options = \Typecho\Widget::widget('Widget_Options');
        $user    = \Typecho\Widget::widget('Widget_User');
        $db      = \Typecho\Db::get();

        header('Content-Type: application/json; charset=utf-8');

        if (!$archive->allow('comment')) {
            echo json_encode(['status' => 0, 'msg' => '评论已关闭'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        /* 以当前 URL 解析出的文章为准（PJAX 下前端全局 cid 可能是旧页面的残留值） */
        $cid = (int) ($archive->cid ?? 0);
        if ($cid <= 0) {
            $cid = (int) $archive->request->get('cid', 0);
        }
        if ($cid <= 0) {
            echo json_encode(['status' => 0, 'msg' => '无效的文章'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $post = $db->fetchRow(
            $db->select('cid', 'type', 'status', 'authorId', 'text')
                ->from('table.contents')
                ->where('cid = ?', $cid)
        );
        if (!$post || (string) $post['status'] !== 'publish') {
            echo json_encode(['status' => 0, 'msg' => '文章不存在'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ((bool) $options->commentsPostIntervalEnable && !$user->pass('editor', true)) {
            $latest = $db->fetchRow(
                $db->select('created')->from('table.comments')
                    ->where('cid = ?', $cid)
                    ->where('ip = ?', $archive->request->getIp())
                    ->order('created', \Typecho\Db::SORT_DESC)
                    ->limit(1)
            );
            if ($latest && (time() - (int) $latest['created']) < (int) $options->commentsPostInterval) {
                echo json_encode(['status' => 0, 'msg' => '您的发言过于频繁，请稍后再试'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }

        $author    = trim((string) $archive->request->get('author', ''));
        $mail      = trim((string) $archive->request->get('mail', ''));
        $url       = trim((string) $archive->request->get('url', ''));
        $text      = (string) $archive->request->get('text', '');
        $parent    = (int) $archive->request->get('parent', 0);
        $isPrivate = (int) $archive->request->get('isPrivate', 0) === 1;

        $errors = [];
        if (!$user->hasLogin()) {
            if ($author === '') {
                $errors[] = '必须填写用户名';
            } elseif (mb_strlen($author) > 200) {
                $errors[] = '用户名最多 200 字符';
            }
        }
        if ((bool) $options->commentsRequireMail && !$user->hasLogin() && $mail === '') {
            $errors[] = '必须填写邮箱';
        }
        if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = '邮箱格式错误';
        }
        if ((bool) ($options->commentsRequireURL ?? $options->commentsRequireUrl) && !$user->hasLogin() && $url === '') {
            $errors[] = '必须填写网站';
        }
        if ($url !== '' && !filter_var($url, FILTER_VALIDATE_URL)) {
            $errors[] = '网站格式错误';
        }
        if ($text === '') {
            $errors[] = '必须填写评论内容';
        }
        if (!empty($errors)) {
            echo json_encode(['status' => 0, 'msg' => implode('；', $errors)], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($url !== '' && !preg_match('#^https?://#i', $url)) {
            $url = 'http://' . $url;
        }

        if ($isPrivate && !PrivateComment::ensureColumn()) {
            echo json_encode(['status' => 0, 'msg' => '私密评论功能暂不可用'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $comment = [
            'cid'     => $cid,
            'created' => (int) $options->gmtTime,
            'agent'   => (string) $archive->request->getAgent(),
            'ip'      => (string) $archive->request->getIp(),
            'ownerId' => (int) $post['authorId'],
            'type'    => 'comment',
            'text'    => $text,
            'status'  => (bool) $options->commentsRequireModeration ? 'waiting' : 'approved',
        ];

        if ($parent > 0) {
            if (!(bool) $options->commentsThreaded) {
                echo json_encode(['status' => 0, 'msg' => '不支持嵌套回复'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $parentRow = $db->fetchRow(
                $db->select('coid', 'cid')->from('table.comments')->where('coid = ?', $parent)
            );
            if (!$parentRow || (int) $parentRow['cid'] !== $cid) {
                echo json_encode(['status' => 0, 'msg' => '父级评论不存在'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $comment['parent'] = $parent;
        }

        if ((bool) $options->commentsWhitelist && !(bool) $options->commentsRequireModeration) {
            $approved = $db->fetchObject(
                $db->select(['COUNT(coid)' => 'c'])->from('table.comments')
                    ->where('author = ?', $author)
                    ->where('mail = ?', $mail)
                    ->where('status = ?', 'approved')
            );
            $comment['status'] = ((int) ($approved->c ?? 0) > 0) ? 'approved' : 'waiting';
        }

        if ($user->hasLogin()) {
            $comment['author']   = (string) $user->screenName;
            $comment['mail']     = (string) $user->mail;
            $comment['url']      = (string) $user->url;
            $comment['authorId'] = (int) $user->uid;
        } else {
            $comment['author']   = $author;
            $comment['mail']     = $mail;
            $comment['url']      = $url;
            $comment['authorId'] = 0;

            $expire = (int) $options->gmtTime + (int) $options->timezone + 30 * 24 * 3600;
            \Typecho\Cookie::set('__typecho_remember_author', $author, $expire);
            \Typecho\Cookie::set('__typecho_remember_mail', $mail, $expire);
            \Typecho\Cookie::set('__typecho_remember_url', $url, $expire);
        }

        $feedback = \Typecho\Widget::widget('Widget_Feedback');
        ob_start();
        try {
            $comment = $feedback->pluginHandle()->comment($comment, $feedback->_content) ?? $comment;
        } catch (\Typecho\Exception $e) {
            ob_end_clean();
            \Typecho\Cookie::set('__typecho_remember_text', $text);
            echo json_encode(['status' => 0, 'msg' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        ob_end_clean();

        try {
            $insertId = $feedback->insert($comment);
        } catch (\Throwable $e) {
            echo json_encode(['status' => 0, 'msg' => '评论提交失败：' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if ($isPrivate) {
            try {
                $db->query($db->update('table.comments')->rows(['isPrivate' => 1])->where('coid = ?', $insertId));
            } catch (\Throwable) {
                try {
                    $db->query($db->delete('table.comments')->where('coid = ?', $insertId));
                    $num = $db->fetchObject(
                        $db->select(['COUNT(coid)' => 'num'])->from('table.comments')
                            ->where('status = ? AND cid = ?', 'approved', $cid)
                    )->num;
                    $db->query($db->update('table.contents')->rows(['commentsNum' => (int) $num])->where('cid = ?', $cid));
                } catch (\Throwable) {
                    // 忽略回滚失败
                }
                echo json_encode(['status' => 0, 'msg' => '私密评论提交失败，请稍后重试'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        $comment['isPrivate'] = $isPrivate ? 1 : 0;

        /* 补全邮件通知类插件需要的数据（评论表行中没有文章标题/链接） */
        $article = $db->fetchRow(
            $db->select('cid', 'title', 'slug', 'type', 'created')
                ->from('table.contents')
                ->where('cid = ?', $cid)
                ->limit(1)
        );
        $feedbackRow = $comment;
        $feedbackRow['coid'] = $insertId;
        $feedbackRow['title'] = (string) ($article['title'] ?? '');
        $feedbackRow['permalink'] = $article
            ? (string) \Typecho\Router::url((string) ($article['type'] ?? 'post'), $article, $options->index)
            : '';
        $feedback->push($feedbackRow);

        ob_start();
        try {
            $feedback->pluginHandle()->finishComment($feedback);
        } catch (\Throwable) {
            // 忽略
        }
        ob_end_clean();

        \Typecho\Cookie::delete('__typecho_remember_text');

        $newRow = $db->fetchRow($feedback->select()->where('coid = ?', $insertId)->limit(1));
        $feedback->push($newRow);

        $ownerId  = (int) $post['authorId'];
        $isAuthor = (int) ($comment['authorId'] ?? 0) === $ownerId;

        $parentAuthor = '';
        $parentText   = '';
        $parentLocked = false;
        $parentCoid   = (int) ($comment['parent'] ?? 0);
        if ($parentCoid > 0) {
            $pRow = $db->fetchRow(
                $db->select()->from('table.comments')
                    ->where('coid = ?', $parentCoid)->limit(1)
            );
            if ($pRow) {
                $parentAuthor = (string) ($pRow['author'] ?? '');
                $parentLocked = PrivateComment::isPrivate($pRow)
                    && !PrivateComment::canView($pRow, $ownerId);
                $parentText = $parentLocked
                    ? PrivateComment::LOCKED_TEXT
                    : self::parseCommentText((string) ($pRow['text'] ?? ''));
            }
        }

        $status = (string) ($comment['status'] ?? 'approved');
        $msg    = $status === 'waiting' ? '您的评论需管理员审核后才能显示' : '';
        if ($isPrivate && $status === 'approved') {
            $msg = '私密评论已发布，仅文章作者与评论发起者可见';
        }

        /* 回复可见：评论已通过时返回解锁后的正文 HTML，供前端即时替换 */
        $hasReplyShortcode = stripos((string) ($post['text'] ?? ''), '[reply') !== false;
        $replyUnlocked     = false;
        $unlockedContent   = '';
        if ($hasReplyShortcode) {
            if ($status === 'approved') {
                ReplyVisible::markForceUnlock((int) $cid);
                try {
                    $contentWidget = \Widget\Contents\From::allocWithAlias('replyVisible:' . $cid, ['cid' => $cid]);
                    if ($contentWidget->have()) {
                        $contentWidget->next();
                        $unlockedContent = (string) $contentWidget->content;
                        // 仅当正文确实渲染出可见块时才返回解锁结果（排除 [reply] 仅出现在代码块中的情况）
                        $replyUnlocked   = $unlockedContent !== '' && strpos($unlockedContent, 'data-reply-visible') !== false;
                    }
                } catch (\Throwable $e) {
                    $replyUnlocked = false;
                }
            } else {
                $msg = $msg !== '' ? $msg . '，审核通过后即可查看隐藏内容' : '评论审核通过后即可查看隐藏内容';
            }
        }

        $commentItem = [
            'coid'         => (int) $insertId,
            'cid'          => (int) $cid,
            'parent'       => $parentCoid,
            'parentAuthor' => $parentAuthor,
            'parentText'   => $parentText,
            'parentLocked' => $parentLocked,
            'author'       => (string) $comment['author'],
            'mail'         => (string) $comment['mail'],
            'url'          => (string) $comment['url'],
            'avatar'       => XPro::avatar((string) $comment['mail'], 80, true, (int) $comment['authorId']),
            'content'      => self::parseCommentText((string) $comment['text']),
            'datetime'     => date('Y-m-d H:i:s', (int) $comment['created']),
            'status'       => $status,
            'isAuthor'     => $isAuthor,
            'isPrivate'    => $isPrivate,
            'locked'       => false,
        ];

        echo json_encode([
            'status'        => 1,
            'msg'           => $msg,
            'comment'       => $commentItem,
            'replyUnlocked' => $replyUnlocked,
            'postContent'   => $replyUnlocked ? $unlockedContent : '',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        /* 通过 Typecho Response 结束请求（内部会 exit）：
           触发已注册的响应结束回调，兼容依赖异步服务的邮件通知类插件（如 CommentNotifier） */
        \Typecho\Response::getInstance()->respond();
    }

    /**
     * 加载更多评论（扁平化版本）
     *
     * @param \Widget\Archive $archive
     * @return void
     */
    public static function loadMore($archive): void
    {
        header('Content-Type: application/json; charset=utf-8');

        $options  = \Typecho\Widget::widget('Widget_Options');
        $cid      = (int) $archive->request->get('cid', 0);
        $page     = max(1, (int) $archive->request->get('page', 1));
        $pageSize = max(1, min(50, (int) $archive->request->get('pageSize', max(1, (int) ($options->commentsPageSize ?? 10)))));
        $order    = ((string) $archive->request->get('order', (string) ($options->commentsOrder ?? 'ASC')) === 'DESC')
                     ? 'DESC' : 'ASC';

        if ($cid <= 0) {
            echo json_encode(['status' => 0, 'msg' => '无效参数'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $db = \Typecho\Db::get();

        $totalTop = (int) $db->fetchObject(
            $db->select(['COUNT(coid)' => 'c'])->from('table.comments')
                ->where('cid = ?', $cid)
                ->where('status = ?', 'approved')
                ->where('parent = ?', 0)
        )->c;

        $topRows = $db->fetchAll(
            $db->select()->from('table.comments')
                ->where('cid = ?', $cid)
                ->where('status = ?', 'approved')
                ->where('parent = ?', 0)
                ->order('created', $order === 'DESC' ? \Typecho\Db::SORT_DESC : \Typecho\Db::SORT_ASC)
                ->offset(($page - 1) * $pageSize)
                ->limit($pageSize)
        );

        $hasMore = $totalTop > $page * $pageSize;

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

        $ownerId = 0;
        $ownerRow = $db->fetchRow(
            $db->select('authorId')->from('table.contents')->where('cid = ?', $cid)->limit(1)
        );
        if ($ownerRow) {
            $ownerId = (int) $ownerRow['authorId'];
        }

        $commentMap = PrivateComment::mapComments($allApproved);
        $context    = PrivateComment::viewerContext($ownerId);

        $list = [];
        foreach ($topRows as $top) {
            $topItem = self::buildCommentItem($top, $ownerId, $db, $allApproved, $commentMap, $context);
            $descendants = self::getFlatDescendants((int) $top['coid'], $childrenMap);
            $topItem['descendants'] = array_map(function ($child) use ($ownerId, $db, $allApproved, $commentMap, $context) {
                return self::buildCommentItem($child, $ownerId, $db, $allApproved, $commentMap, $context);
            }, $descendants);
            $list[] = $topItem;
        }

        echo json_encode([
            'status'   => 1,
            'comments' => $list,
            'hasMore'  => $hasMore,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * 渲染单条评论的 HTML
     *
     * @param array      $comment     评论数据行
     * @param int        $ownerId     文章作者 ID
     * @param array      $allComments 该文章所有已通过评论
     * @param array|null $commentMap  评论映射（coid => row）
     * @return string
     */
    public static function renderCommentItem(array $comment, int $ownerId, array $allComments = [], ?array $commentMap = null): string
    {
        $coid      = (int) $comment['coid'];
        $author    = htmlspecialchars((string) $comment['author'], ENT_QUOTES, 'UTF-8');
        $mail      = (string) ($comment['mail'] ?? '');
        $url       = (string) ($comment['url'] ?? '');
        $created   = (int) $comment['created'];
        $parent    = (int) ($comment['parent'] ?? 0);
        $status    = (string) ($comment['status'] ?? 'approved');
        $text      = (string) ($comment['text'] ?? '');
        $isAuthor  = ((int) ($comment['authorId'] ?? 0) === $ownerId);
        $isReply   = ($parent > 0);
        $isPrivate = PrivateComment::isPrivate($comment);

        if ($commentMap === null && !empty($allComments)) {
            $commentMap = PrivateComment::mapComments($allComments);
        }
        $context = PrivateComment::viewerContext($ownerId);
        $locked  = $isPrivate && !PrivateComment::canView($comment, $ownerId, $context, $commentMap);

        $avatar    = XPro::avatar($mail, 80, true, (int) ($comment['authorId'] ?? 0));
        $datetime  = date('Y-m-d H:i:s', $created);
        $authorUrl = $url !== '' ? htmlspecialchars($url, ENT_QUOTES, 'UTF-8') : '';

        $badgeHtml = '';
        if ($isAuthor) {
            $badgeHtml = '<span class="comment-item-badge">作者</span>';
        }
        if ($isPrivate) {
            $badgeHtml .= PrivateComment::renderBadge();
        }

        $class = $isReply ? 'comment-item is-reply' : 'comment-item';
        if ($isPrivate) {
            $class .= $locked ? ' is-private is-private-locked' : ' is-private';
        }
        $html  = '<article class="' . $class . '" id="comment-' . $coid . '">';
        $html .= '<img src="' . $avatar . '" alt="' . $author . '的头像" class="avatar" loading="lazy">';
        $html .= '<div class="comment-item-body">';
        $html .= '<div class="comment-item-meta">';

        if ($authorUrl !== '') {
            $html .= '<a href="' . $authorUrl . '" class="comment-item-author" rel="external nofollow" target="_blank">' . $author . '</a>';
        } else {
            $html .= '<span class="comment-item-author">' . $author . '</span>';
        }

        if ($badgeHtml !== '') {
            $html .= $badgeHtml;
        }

        $html .= '<time class="comment-item-date" datetime="' . $datetime . '">' . $datetime . '</time>';
        $html .= '</div>';

        if ($isReply && $parent > 0) {
            $parentAuthor  = '';
            $parentRawText = '';
            $parentLocked  = false;
            $parentRow     = isset($commentMap[$parent]) ? $commentMap[$parent] : null;
            if ($parentRow === null) {
                foreach ($allComments as $c) {
                    if ((int) $c['coid'] === $parent) {
                        $parentRow = $c;
                        break;
                    }
                }
            }
            if (is_array($parentRow)) {
                $parentAuthor  = (string) ($parentRow['author'] ?? '');
                $parentRawText = (string) ($parentRow['text'] ?? '');
                $parentLocked  = PrivateComment::isPrivate($parentRow)
                    && !PrivateComment::canView($parentRow, $ownerId, $context, $commentMap);
            }
            $quoteClass = $parentLocked ? 'comment-quote is-locked' : 'comment-quote';
            $html .= '<blockquote class="' . $quoteClass . '">';
            $html .= '<a href="#comment-' . $parent . '" class="comment-reply-mention">@' . htmlspecialchars($parentAuthor, ENT_QUOTES, 'UTF-8') . '</a>';
            if ($parentLocked) {
                $html .= '<p class="comment-quote-text">' . PrivateComment::LOCKED_TEXT . '</p>';
            } else {
                $html .= '<p class="comment-quote-text">' . self::parseCommentText($parentRawText) . '</p>';
            }
            $html .= '</blockquote>';
        }

        if ($status === 'waiting') {
            $html .= '<p class="comment-item-pending">您的评论正在审核中...</p>';
        } elseif ($locked) {
            $html .= '<div class="comment-item-text is-locked">' . PrivateComment::renderLocked() . '</div>';
        } else {
            $html .= '<div class="comment-item-text">' . self::parseCommentText($text) . '</div>';
        }

        $html .= '<div class="comment-item-actions">';
        $html .= '<button class="comment-item-action" aria-label="回复这条评论">';
        $html .= '<svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M10 3H14C18.4183 3 22 6.58172 22 11C22 15.4183 18.4183 19 14 19V22.5C9 20.5 2 17.5 2 11C2 6.58172 5.58172 3 10 3ZM12 17H14C17.3137 17 20 14.3137 20 11C20 7.68629 17.3137 5 14 5H10C6.68629 5 4 7.68629 4 11C4 14.61 6.46208 16.9656 12 19.4798V17Z"></path></svg>';
        $html .= '回复';
        $html .= '</button>';
        $html .= '</div>';
        $html .= '</div>';
        $html .= '</article>';

        return $html;
    }

    /**
     * 渲染评论内容（供作者页等复用，保留颜文字与 owo 表情）
     *
     * @param string $text
     * @return string
     */
    public static function renderCommentText(string $text): string
    {
        return self::parseCommentText($text);
    }

    /**
     * 解析评论文本（过滤 HTML 标签，保留换行）
     *
     * @param string $text
     * @return string
     */
    private static function parseCommentText(string $text): string
    {
        /* 避免颜文字等文本中的孤立 < 被 strip_tags 误判为标签而截断 */
        $text = (string) preg_replace('/<(?![a-zA-Z\/!?][^>]*>)/', '&lt;', $text);
        $text = strip_tags($text, '<a><strong><em><code><pre><blockquote><img><br><p>');
        $text = self::parseOwoShortcodes($text);
        $text = nl2br($text);
        return $text;
    }

    /**
     * 解析 owo 表情短代码（如 ::(2233娘:卖萌)），按后台设置的 CDN 源输出图片
     *
     * @param string $text
     * @param string $class 输出图片的 class 属性
     * @return string
     */
    public static function parseOwoShortcodes(string $text, string $class = 'comment-owo'): string
    {
        if (strpos($text, '::(') === false) {
            return $text;
        }
        $map = OwoHelper::getShortcodeMap();
        if (empty($map)) {
            return $text;
        }
        $result = preg_replace_callback('/::\(([^()]+)\)/u', function (array $matches) use ($map, $class): string {
            $code = $matches[0];
            if (!isset($map[$code])) {
                /* 名称大小写兜底，如 ::(蛆音娘:ok) 匹配 ::(蛆音娘:OK) */
                $lowerCode = mb_strtolower($code, 'UTF-8');
                $resolved  = '';
                foreach (array_keys($map) as $key) {
                    if (mb_strtolower((string) $key, 'UTF-8') === $lowerCode) {
                        $resolved = (string) $key;
                        break;
                    }
                }
                if ($resolved === '') {
                    return $matches[0];
                }
                $code = $resolved;
            }
            $src = (string) ($map[$code]['icon'] ?? '');
            if ($src === '') {
                return $matches[0];
            }
            $alt = htmlspecialchars((string) ($map[$code]['text'] ?? ''), ENT_QUOTES, 'UTF-8');
            return '<img class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '" src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="' . $alt . '" loading="lazy" referrerpolicy="no-referrer">';
        }, $text);
        return $result === null ? $text : $result;
    }

    /**
     * 构建评论数据项（用于 JSON 响应）
     *
     * @param array      $c           评论行数据
     * @param int        $ownerId     文章作者 ID
     * @param \Typecho\Db $db
     * @param array      $allComments 该文章所有已通过评论
     * @param array|null $commentMap  评论映射（coid => row）
     * @param array|null $context     访客上下文
     * @return array
     */
    private static function buildCommentItem(
        array $c,
        int $ownerId,
        \Typecho\Db $db,
        array $allComments,
        ?array $commentMap = null,
        ?array $context = null
    ): array {
        $coid      = (int) $c['coid'];
        $isAuthor  = (int) ($c['authorId'] ?? 0) === $ownerId;
        $isPrivate = PrivateComment::isPrivate($c);
        if ($commentMap === null && !empty($allComments)) {
            $commentMap = PrivateComment::mapComments($allComments);
        }
        $context = $context ?? PrivateComment::viewerContext($ownerId);
        $locked  = $isPrivate && !PrivateComment::canView($c, $ownerId, $context, $commentMap);

        $parentCoid   = (int) $c['parent'];
        $parentAuthor = '';
        $parentText   = '';
        $parentLocked = false;
        if ($parentCoid > 0) {
            $parentRow = isset($commentMap[$parentCoid]) ? $commentMap[$parentCoid] : null;
            if ($parentRow === null) {
                foreach ($allComments as $row) {
                    if ((int) $row['coid'] === $parentCoid) {
                        $parentRow = $row;
                        break;
                    }
                }
            }
            if (is_array($parentRow)) {
                $parentAuthor = (string) ($parentRow['author'] ?? '');
                $parentLocked = PrivateComment::isPrivate($parentRow)
                    && !PrivateComment::canView($parentRow, $ownerId, $context, $commentMap);
                $parentText = $parentLocked
                    ? PrivateComment::LOCKED_TEXT
                    : self::parseCommentText((string) ($parentRow['text'] ?? ''));
            }
        }
        return [
            'coid'         => $coid,
            'cid'          => (int) $c['cid'],
            'parent'       => $parentCoid,
            'parentAuthor' => $parentAuthor,
            'parentText'   => $parentText,
            'parentLocked' => $parentLocked,
            'author'       => (string) $c['author'],
            'mail'         => (string) $c['mail'],
            'url'          => (string) $c['url'],
            'avatar'       => XPro::avatar((string) $c['mail'], 80, true, (int) ($c['authorId'] ?? 0)),
            'content'      => $locked ? '' : self::parseCommentText((string) $c['text']),
            'datetime'     => date('Y-m-d H:i:s', (int) $c['created']),
            'status'       => (string) $c['status'],
            'isAuthor'     => $isAuthor,
            'isPrivate'    => $isPrivate,
            'locked'       => $locked,
        ];
    }

    /**
     * 获取顶级评论的所有后代（平铺，按 created 升序）
     *
     * @param int   $topCoid      顶级评论 coid
     * @param array $childrenMap  父子映射
     * @return array
     */
    private static function getFlatDescendants(int $topCoid, array $childrenMap): array
    {
        $descendants = [];
        $queue = $childrenMap[$topCoid] ?? [];
        while (!empty($queue)) {
            $current = array_shift($queue);
            $descendants[] = $current;
            $coid = (int) $current['coid'];
            if (!empty($childrenMap[$coid])) {
                $queue = array_merge($queue, $childrenMap[$coid]);
            }
        }
        usort($descendants, function ($a, $b) {
            return ($a['created'] ?? 0) - ($b['created'] ?? 0);
        });
        return $descendants;
    }
}
