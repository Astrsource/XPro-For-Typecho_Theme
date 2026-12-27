<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 私密评论逻辑
 *
 * 可见规则：
 * - 文章作者、管理员或编辑可见全部私密评论
 * - 评论发起者可见自己的私密评论，以及自己评论链下的私密子评论
 * - 未登录游客以浏览器记录的评论邮箱作为身份，且仅匹配游客发出的评论，
 *   避免通过填写他人邮箱查看登录用户发出的私密评论
 *
 * @package XPro
 */
class PrivateComment
{
    /** 锁定占位文案 */
    public const LOCKED_TEXT = '该评论为私密评论，仅文章作者与评论发起者可见';

    /** 锁图标 SVG path */
    private const LOCK_PATH = 'M19 10H20C20.5523 10 21 10.4477 21 11V21C21 21.5523 20.5523 22 20 22H4C3.44772 22 3 21.5523 3 21V11C3 10.4477 3.44772 10 4 10H5V9C5 5.13401 8.13401 2 12 2C15.866 2 19 5.13401 19 9V10ZM17 10V9C17 6.23858 14.7614 4 12 4C9.23858 4 7 6.23858 7 9V10H17ZM11 14V18H13V14H11Z';

    /** @var bool 是否已确认评论表存在 isPrivate 字段 */
    private static bool $columnEnsured = false;

    /** @var array<string,array> 当前访客身份上下文缓存 */
    private static array $contextCache = [];

    /** @var array<int,array|null> 评论行缓存（用于回溯父级链） */
    private static array $rowCache = [];

    /**
     * 确保评论表存在 isPrivate 字段
     *
     * @return bool 字段可用时返回 true
     */
    public static function ensureColumn(): bool
    {
        if (self::$columnEnsured) {
            return true;
        }
        try {
            $db    = \Typecho\Db::get();
            $table = $db->getPrefix() . 'comments';
            $row   = $db->fetchRow($db->query("SHOW COLUMNS FROM `{$table}` LIKE 'isPrivate'"));
            if (!$row) {
                $db->query("ALTER TABLE `{$table}` ADD `isPrivate` TINYINT(1) UNSIGNED NOT NULL DEFAULT '0' COMMENT '是否为私密评论'");
            }
            self::$columnEnsured = true;
        } catch (\Throwable) {
            return false;
        }
        return true;
    }

    /**
     * 判断评论是否为私密评论
     *
     * @param array|object $comment 评论数据
     * @return bool
     */
    public static function isPrivate($comment): bool
    {
        if (is_array($comment)) {
            return !empty($comment['isPrivate']);
        }
        if (is_object($comment)) {
            try {
                return !empty($comment->isPrivate);
            } catch (\Throwable) {
                return false;
            }
        }
        return false;
    }

    /**
     * 获取当前访客的身份上下文
     *
     * @param int $ownerId 文章作者 UID
     * @return array
     */
    public static function viewerContext(int $ownerId): array
    {
        $key = (string) $ownerId;
        if (isset(self::$contextCache[$key])) {
            return self::$contextCache[$key];
        }

        $loggedIn = false;
        $uid      = 0;
        $mail     = '';
        $isEditor = false;
        try {
            $user     = \Typecho\Widget::widget('Widget_User');
            $loggedIn = (bool) $user->hasLogin();
            if ($loggedIn) {
                $uid      = (int) $user->uid;
                $mail     = trim((string) $user->mail);
                $isEditor = (bool) $user->pass('editor', true);
            }
        } catch (\Throwable) {
            $loggedIn = false;
        }

        $guestMail = '';
        if (!$loggedIn) {
            try {
                $guestMail = trim((string) \Typecho\Cookie::get('__typecho_remember_mail'));
            } catch (\Throwable) {
                $guestMail = '';
            }
        }

        return self::$contextCache[$key] = [
            'loggedIn'     => $loggedIn,
            'uid'          => $uid,
            'mail'         => $mail,
            'isEditor'     => $isEditor,
            'isPostAuthor' => $loggedIn && $uid > 0 && $ownerId > 0 && $uid === $ownerId,
            'guestMail'    => $guestMail,
        ];
    }

    /**
     * 判断访客是否为某条评论的发起者
     *
     * @param array $row     评论行
     * @param array $context 访客上下文
     * @return bool
     */
    public static function ownsComment(array $row, array $context): bool
    {
        $authorId = (int) ($row['authorId'] ?? 0);
        $mail     = trim((string) ($row['mail'] ?? ''));

        if (!empty($context['loggedIn'])) {
            if ($authorId > 0 && $authorId === (int) $context['uid']) {
                return true;
            }
            $userMail = (string) ($context['mail'] ?? '');
            return $authorId === 0 && $mail !== '' && $userMail !== '' && strcasecmp($mail, $userMail) === 0;
        }

        $guestMail = (string) ($context['guestMail'] ?? '');
        return $authorId === 0 && $mail !== '' && $guestMail !== '' && strcasecmp($mail, $guestMail) === 0;
    }

    /**
     * 判断访客能否查看指定私密评论
     *
     * @param array      $comment    评论行
     * @param int        $ownerId    文章作者 UID
     * @param array|null $context    访客上下文
     * @param array|null $commentMap 评论映射（coid => row）
     * @return bool
     */
    public static function canView(array $comment, int $ownerId, ?array $context = null, ?array $commentMap = null): bool
    {
        if (!self::isPrivate($comment)) {
            return true;
        }

        $context = $context ?? self::viewerContext($ownerId);
        if (!empty($context['isEditor']) || !empty($context['isPostAuthor'])) {
            return true;
        }

        $current = $comment;
        $visited = [];
        $guard   = 64;
        while ($guard-- > 0) {
            if (self::ownsComment($current, $context)) {
                return true;
            }
            $parentId = (int) ($current['parent'] ?? 0);
            if ($parentId <= 0 || isset($visited[$parentId])) {
                break;
            }
            $visited[$parentId] = true;
            if (is_array($commentMap) && isset($commentMap[$parentId])) {
                $parent = $commentMap[$parentId];
            } else {
                $parent = self::getCommentRow($parentId);
            }
            if (!is_array($parent)) {
                break;
            }
            $current = $parent;
        }

        return false;
    }

    /**
     * 将评论列表转换为 coid => row 映射
     *
     * @param array $comments 评论行列表
     * @return array<int,array>
     */
    public static function mapComments(array $comments): array
    {
        $map = [];
        foreach ($comments as $row) {
            if (is_array($row) && isset($row['coid'])) {
                $map[(int) $row['coid']] = $row;
            }
        }
        return $map;
    }

    /**
     * 读取单条评论行（用于父级链回溯）
     *
     * @param int $coid 评论 ID
     * @return array|null
     */
    private static function getCommentRow(int $coid): ?array
    {
        if (array_key_exists($coid, self::$rowCache)) {
            return self::$rowCache[$coid];
        }
        try {
            $db  = \Typecho\Db::get();
            $row = $db->fetchRow(
                $db->select()->from('table.comments')->where('coid = ?', $coid)->limit(1)
            );
            return self::$rowCache[$coid] = is_array($row) ? $row : null;
        } catch (\Throwable) {
            return self::$rowCache[$coid] = null;
        }
    }

    /**
     * 渲染私密评论徽标
     *
     * @param string $className 徽标类名
     * @return string
     */
    public static function renderBadge(string $className = 'comment-item-badge'): string
    {
        return '<span class="' . $className . ' private"><svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="' . self::LOCK_PATH . '"></path></svg>私密</span>';
    }

    /**
     * 渲染锁定占位块（不包含真实评论内容）
     *
     * @return string
     */
    public static function renderLocked(): string
    {
        return '<div class="comment-private-lock" role="note">'
            . '<span class="comment-private-lock-icon" aria-hidden="true"><svg class="icon" viewBox="0 0 24 24"><path d="' . self::LOCK_PATH . '"></path></svg></span>'
            . '<span class="comment-private-lock-text">' . self::LOCKED_TEXT . '</span>'
            . '</div>';
    }
}
