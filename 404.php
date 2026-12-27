<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 404 错误页模板
 *
 * @package XPro
 */

$this->need('header.php');

$siteUrl    = rtrim((string) $this->options->siteUrl, '/');
?>
<!-- ==================== 中间主内容：404 ==================== -->
<main id="main-content" class="main-content">
    <nav class="post-breadcrumb error-breadcrumb" aria-label="面包屑导航">
        <a href="<?= $siteUrl; ?>">首页</a>
        <span class="post-breadcrumb-current" aria-current="page">404 · 页面未找到</span>
    </nav>

    <article class="page-404" aria-label="404 错误页">
        <!-- 背景大字 -->
        <div class="page-404-code" aria-hidden="true">404</div>

        <!-- 幽灵图标 -->
        <div class="page-404-icon" aria-hidden="true">
            <svg class="icon" viewBox="0 0 24 24" fill="currentColor">
                <path d="M12 2C7.58172 2 4 5.58172 4 10V22H20V10C20 5.58172 16.4183 2 12 2ZM12 4C15.3137 4 18 6.68629 18 10V20H6V10C6 6.68629 8.68629 4 12 4ZM9 9C9.55228 9 10 9.44772 10 10C10 10.5523 9.55228 11 9 11C8.44772 11 8 10.5523 8 10C8 9.44772 8.44772 9 9 9ZM15 9C15.5523 9 16 9.44772 16 10C16 10.5523 15.5523 11 15 11C14.4477 11 14 10.5523 14 10C14 9.44772 14.4477 9 15 9ZM12 14C10.8954 14 10 14.8954 10 16H14C14 14.8954 13.1046 14 12 14Z"/>
            </svg>
        </div>

        <h1 class="page-404-title">这里什么都没有</h1>
        <p class="page-404-desc">你访问的页面可能已经搬家、被删除，或者从未存在过。<br>别担心，你可以搜索一下，或者去其他地方看看。</p>

        <!-- 搜索框 -->
        <div class="page-404-search">
            <svg class="icon" aria-hidden="true" viewBox="0 0 24 24">
                <path d="M18.031 16.6168L22.3137 20.8995L20.8995 22.3137L16.6168 18.031C15.0769 19.263 13.124 20 11 20C6.032 20 2 15.968 2 11C2 6.032 6.032 2 11 2C15.968 2 20 6.032 20 11C20 13.124 19.263 15.0769 18.031 16.6168ZM16.0247 15.8748C17.2475 14.6146 18 12.8956 18 11C18 7.1325 14.8675 4 11 4C7.1325 4 4 7.1325 4 11C4 14.8675 7.1325 18 11 18C12.8956 18 14.6146 17.2475 15.8748 16.0247L16.0247 15.8748Z"></path>
            </svg>
            <input type="search" class="page-404-search-input" placeholder="搜索文章..." aria-label="搜索文章" id="search-404-input">
        </div>

        <!-- 操作按钮 -->
        <div class="page-404-actions">
            <a href="<?= $siteUrl; ?>" class="page-404-btn primary">
                <svg class="icon" aria-hidden="true" viewBox="0 0 24 24"><path d="M13 19H19V9.97815L12 4.53371L5 9.97815V19H11V13H13V19ZM21 20C21 20.5523 20.5523 21 20 21H4C3.44772 21 3 20.5523 3 20V9.48907C3 9.18048 3.14247 8.88917 3.38606 8.69972L11.3861 2.47749C11.7472 2.19663 12.2528 2.19663 12.6139 2.47749L20.6139 8.69972C20.8575 8.88917 21 9.18048 21 9.48907V20Z"/></svg>
                回到首页
            </a>
        </div>

        <!-- 推荐链接 -->
        <div class="page-404-suggest">
            <p class="page-404-suggest-title">热搜标签</p>
            <div class="tag-flow">
                <?php HotSearch::render(6, [
                    'wrapper' => '{items}',
                    'item'    => '<a href="{url}" class="tag-pill">{keyword}</a>',
                    'empty'   => '<span>暂无热搜标签</span>',
                ]); ?>
            </div>
        </div>
    </article>

</main>
<!-- ==================== 侧边栏 ==================== -->
<?php $this->need('includes/aside.php'); ?>
<!-- ==================== 页脚 ==================== -->
<?php $this->need('footer.php'); ?>
