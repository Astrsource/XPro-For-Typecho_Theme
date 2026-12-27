<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 回复可见短代码逻辑
 *
 * 评论过当前文章（评论已审核通过）的访客、文章作者及编辑可见隐藏内容；
 * Feed 输出始终隐藏，避免聚合渠道泄露。
 *
 * @package XPro
 */
class ReplyVisible
{
    /** @var array<string,string> 评论状态缓存（cid:authorId => approved|waiting|none） */
    private static array $stateCache = [];

    /** @var array<int,bool> 当前请求强制解锁的文章 CID（AJAX 评论成功后即时解锁） */
    private static array $forceUnlock = [];

    /**
     * 标记当前请求中指定文章强制解锁
     *
     * @param int $cid 文章 CID
     * @return void
     */
    public static function markForceUnlock(int $cid): void
    {
        if ($cid > 0) {
            self::$forceUnlock[$cid] = true;
        }
    }

    /**
     * 判断当前渲染上下文是否为 Feed
     *
     * @param mixed $widget 内容组件
     * @return bool
     */
    public static function isFeedContext($widget): bool
    {
        if (!is_object($widget) || !method_exists($widget, 'is')) {
            return false;
        }
        try {
            return (bool) $widget->is('feed');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * 判断当前访客在指定上下文中是否应看到锁定占位
     *
     * @param mixed $widget 内容组件
     * @return bool
     */
    public static function isLockedForContext($widget): bool
    {
        if (self::isFeedContext($widget)) {
            return true;
        }
        return self::getCommentState($widget) !== 'approved';
    }

    /**
     * 获取当前访客对指定文章的评论状态
     *
     * @param mixed $widget 内容组件
     * @return string approved|waiting|none
     */
    public static function getCommentState($widget): string
    {
        if (!is_object($widget)) {
            return 'none';
        }

        try {
            $cid      = (int) ($widget->cid ?? 0);
            $authorId = (int) ($widget->authorId ?? 0);
        } catch (\Throwable $e) {
            return 'none';
        }

        if ($cid <= 0) {
            return 'none';
        }

        if (isset(self::$forceUnlock[$cid])) {
            return 'approved';
        }

        $cacheKey = $cid . ':' . $authorId;
        if (isset(self::$stateCache[$cacheKey])) {
            return self::$stateCache[$cacheKey];
        }

        try {
            $user        = \Typecho\Widget::widget('Widget_User');
            $conditions  = [];
            $params      = [];

            if ($user->hasLogin()) {
                $uid = (int) $user->uid;
                if ($uid === $authorId || $user->pass('editor', true)) {
                    return self::$stateCache[$cacheKey] = 'approved';
                }
                $conditions[] = 'authorId = ?';
                $params[]     = $uid;
                $userMail     = trim((string) $user->mail);
                if ($userMail !== '') {
                    $conditions[] = 'mail = ?';
                    $params[]     = $userMail;
                }
            } else {
                // 游客仅按邮箱（或未填邮箱时的昵称）匹配当前文章的评论；
                // 不再使用 IP 兜底，避免同 IP / NAT / 本地测试环境串篇解锁
                $mail   = trim((string) \Typecho\Cookie::get('__typecho_remember_mail'));
                $author = trim((string) \Typecho\Cookie::get('__typecho_remember_author'));
                if ($mail !== '') {
                    $conditions[] = 'mail = ?';
                    $params[]     = $mail;
                } elseif ($author !== '') {
                    $conditions[] = "author = ? AND (mail = '' OR mail IS NULL)";
                    $params[]     = $author;
                }
            }

            if (empty($conditions)) {
                return self::$stateCache[$cacheKey] = 'none';
            }

            $db   = \Typecho\Db::get();
            $rows = $db->fetchAll(
                $db->select('status')->from('table.comments')
                    ->where('cid = ?', $cid)
                    ->where('type = ?', 'comment')
                    ->where(implode(' OR ', $conditions), ...$params)
            );

            $state = 'none';
            foreach ($rows as $row) {
                $status = (string) ($row['status'] ?? '');
                if ($status === 'approved') {
                    $state = 'approved';
                    break;
                }
                if ($status === 'waiting') {
                    $state = 'waiting';
                }
            }
            return self::$stateCache[$cacheKey] = $state;
        } catch (\Throwable $e) {
            return self::$stateCache[$cacheKey] = 'none';
        }
    }

    /**
     * 渲染锁定占位 HTML
     *
     * @param mixed $widget 内容组件
     * @return string
     */
    public static function renderLocked($widget): string
    {
        if (self::isFeedContext($widget)) {
            $href = '';
            if (is_object($widget)) {
                try {
                    $href = (string) ($widget->permalink ?? '');
                } catch (\Throwable $e) {
                    $href = '';
                }
            }
            $link = $href !== ''
                ? '<a href="' . htmlspecialchars($href . '#comments', ENT_QUOTES, 'UTF-8') . '">发表评论</a>'
                : '发表评论';
            return '<div class="reply-lock"><p class="reply-lock-text">此处内容需要评论文章后可见，请前往原文' . $link . '。</p></div>';
        }

        $state = self::getCommentState($widget);
        if ($state === 'waiting') {
            $title = '评论审核中';
            $text  = '您的评论正在审核中，审核通过后即可查看此处内容。';
        } else {
            $title = '回复可见';
            $text  = '此处内容已隐藏，请先<a class="reply-lock-link" href="#comments">发表评论</a>后即可查看。';
        }

        return '<div class="reply-lock" role="note">'
            . '<span class="reply-lock-icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24"><path d="M19 10H20C20.5523 10 21 10.4477 21 11V21C21 21.5523 20.5523 22 20 22H4C3.44772 22 3 21.5523 3 21V11C3 10.4477 3.44772 10 4 10H5V9C5 5.13401 8.13401 2 12 2C15.866 2 19 5.13401 19 9V10ZM17 10V9C17 6.23858 14.7614 4 12 4C9.23858 4 7 6.23858 7 9V10H17ZM11 14V18H13V14H11Z"></path></svg></span>'
            . '<div class="reply-lock-body">'
            . '<p class="reply-lock-title">' . $title . '</p>'
            . '<p class="reply-lock-text">' . $text . '</p>'
            . '</div></div>';
    }

    /**
     * 移除原始文本中的 [reply]...[/reply] 短代码块
     *
     * @param string $text 原始 Markdown/HTML 文本
     * @return string
     */
    public static function stripShortcodes(string $text): string
    {
        if ($text === '' || stripos($text, '[reply') === false) {
            return $text;
        }

        // 收集隐藏块内引用的 Markdown 图片引用名，避免移除隐藏块后文末引用定义泄露图片地址
        $hiddenRefs = [];
        if (preg_match_all('#\[reply\b[^\]]*\]([\s\S]*?)\[/reply\]#i', $text, $blockMatches)) {
            foreach ($blockMatches[1] as $block) {
                self::collectImageRefs((string) $block, $hiddenRefs);
            }
        }

        $pattern = '#\[reply\b[^\]]*\][\s\S]*?\[/reply\]#i';
        $guard   = 20;
        while ($guard-- > 0) {
            $next = preg_replace($pattern, '', $text);
            if ($next === null || $next === $text) {
                break;
            }
            $text = $next;
            if (stripos($text, '[reply') === false) {
                break;
            }
        }

        if (!empty($hiddenRefs)) {
            $visibleRefs = [];
            self::collectImageRefs($text, $visibleRefs);
            $removeRefs = array_diff_key($hiddenRefs, $visibleRefs);
            if (!empty($removeRefs)) {
                $text = preg_replace_callback(
                    '/^[ \t]{0,3}\[([^\]]+)\]:[^\n]*(?:\n|$)/m',
                    static function (array $match) use ($removeRefs): string {
                        return isset($removeRefs[trim($match[1])]) ? '' : $match[0];
                    },
                    $text
                ) ?? $text;
            }
        }

        return $text;
    }

    /**
     * 收集文本中 Markdown 图片语法使用的引用名
     *
     * @param string              $text 文本内容
     * @param array<string,bool>  $refs 引用名集合（引用传递）
     * @return void
     */
    private static function collectImageRefs(string $text, array &$refs): void
    {
        if (preg_match_all('/!\[[^\]]*\]\[([^\]]*)\]/', $text, $matches)) {
            foreach ($matches[1] as $ref) {
                $ref = trim((string) $ref);
                if ($ref !== '') {
                    $refs[$ref] = true;
                }
            }
        }
        if (preg_match_all('/!\[([^\]]+)\]\[\s*\]/', $text, $matches)) {
            foreach ($matches[1] as $alt) {
                $refs[(string) $alt] = true;
            }
        }
    }

    /**
     * 移除已渲染 HTML 中的回复可见块（用于缩略图/摘要等避免泄露）
     *
     * @param string $html          已渲染 HTML
     * @param bool   $includeLocked 是否一并移除锁定占位
     * @return string
     */
    public static function stripRenderedBlocks(string $html, bool $includeLocked = true): string
    {
        if ($html === '') {
            return '';
        }
        if (stripos($html, 'reply-visible') === false && (!$includeLocked || stripos($html, 'reply-lock') === false)) {
            return $html;
        }

        $patterns = $includeLocked
            ? '#<div\b[^>]*\bclass=(["\'])[^"\']*\breply-(?:visible|lock)(?=[\s"\'])[^"\']*\1[^>]*>#i'
            : '#<div\b[^>]*\bclass=(["\'])[^"\']*\breply-visible(?=[\s"\'])[^"\']*\1[^>]*>#i';

        $offset = 0;
        $guard  = 200;
        while ($guard-- > 0 && preg_match($patterns, $html, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $start  = $match[0][1];
            $tagLen = strlen($match[0][0]);
            $pos    = $start + $tagLen;
            $len    = strlen($html);
            $depth  = 1;
            $end    = $len;

            while ($pos < $len) {
                $lt = strpos($html, '<', $pos);
                if ($lt === false) {
                    break;
                }
                $gt = strpos($html, '>', $lt);
                if ($gt === false) {
                    break;
                }
                $tag = substr($html, $lt, $gt - $lt + 1);
                if (preg_match('#^<div\b#i', $tag)) {
                    $depth++;
                } elseif (preg_match('#^</div\s*>$#i', $tag)) {
                    $depth--;
                    if ($depth === 0) {
                        $end = $gt + 1;
                        break;
                    }
                }
                $pos = $gt + 1;
            }

            if ($end <= $start) {
                break;
            }
            $html   = substr($html, 0, $start) . substr($html, $end);
            $offset = $start;
        }

        return $html;
    }
}
