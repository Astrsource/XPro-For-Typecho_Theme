<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * 页脚模板
 *
 * @package XPro
 */

$options   = $this->options;
$siteUrl   = rtrim((string) $options->siteUrl, '/');
$videojsMode = isset($options->videojsSource) ? (string) $options->videojsSource : 'local';
$videojsVersion = '10.10.0';
$videojsCdnBases = [
    'cdn'       => 'https://cdn.jsdelivr.net/npm/@videojs/cdn@' . $videojsVersion . '/',
    'jsdmirror' => 'https://cdn.jsdmirror.com/npm/@videojs/cdn@' . $videojsVersion . '/',
];
if (isset($videojsCdnBases[$videojsMode])) {
    $videojsBase = $videojsCdnBases[$videojsMode];
} else {
    $videojsMode = 'local';
    $videojsBase = rtrim((string) $options->themeUrl, '/') . '/assets/js/videojs/';
}
$livePhotoKitMode = isset($options->livePhotoKitSource) ? (string) $options->livePhotoKitSource : 'local';
if ($livePhotoKitMode === 'cdn') {
    $livePhotoKitSrc = 'https://cdn.apple-livephotoskit.com/lpk/1/livephotoskit.js';
} else {
    $livePhotoKitSrc = rtrim((string) $options->themeUrl, '/') . '/assets/js/livephotoskit/livephotoskit.js';
}
$livePhotoMuted = !isset($options->livePhotoMuted) || (string) $options->livePhotoMuted !== '0';
?>
</div><!-- .page-layout -->
<!-- ==================== 回到顶部 ==================== -->
<button id="back-to-top" class="back-to-top visible" aria-label="返回页面顶部">
    <svg class="icon" aria-hidden="true" viewBox="0 0 24 24">
        <path d="M13.0001 7.82843V20H11.0001V7.82843L5.63614 13.1924L4.22192 11.7782L12.0001 4L19.7783 11.7782L18.3641 13.1924L13.0001 7.82843Z"></path>
    </svg>
</button>
<!-- ==================== 页脚 ==================== -->
<footer id="footer" class="site-footer">
    <?php $this->options->sitefooter(); ?>
    <p>© <?= date('Y'); ?> <?php $this->options->title(); ?></p>
    <p>RSS订阅：<a href="<?php $this->options->feedUrl(); ?>" target="_blank" title="全站订阅">全站订阅</a> | <a href="<?php $this->options->commentsFeedUrl(); ?>" target="_blank" title="评论订阅">评论订阅</a></p>
    <p>使用 <a href="https://github.com/astrsource/XPro-For-Typecho_Theme" target="_blank" title="XPro_Theme">XPro</a> 主题</p>
    <p>由 <a href="https://typecho.org/" target="_blank" title="Typecho">Typecho</a> 强力驱动</p>
</footer>
<!-- ==================== Snackbar 提示容器 ==================== -->
<div class="snackbar-container" aria-live="polite" aria-atomic="true"></div>
<!-- ==================== JavaScript 脚本 ==================== -->
<script>window.XPRO_LIKE_URL = "<?php $this->options->siteUrl(); ?>?action=like";window.XPRO_LOGOUT_URL = "<?php $this->options->siteUrl(); ?>?action=logoutUrl";window.BILI_CARD_API = "<?php $this->options->themeUrl('libs/BiliBili.php'); ?>";window.GITHUB_CARD_API = "<?php $this->options->themeUrl('libs/Github.php'); ?>";window.VIDEO_PROXY_API = "<?php $this->options->themeUrl('libs/VideoProxy.php'); ?>";window.VIDEOJS_BASE = <?= json_encode($videojsBase); ?>;window.LIVEPHOTOSKIT_SRC = <?= json_encode($livePhotoKitSrc); ?>;window.LIVEPHOTO_MUTED = <?= $livePhotoMuted ? 'true' : 'false'; ?>;window.__searchUrlTpl = '<?= rtrim((string)($this->options->index ?? ''), '/'); ?>' + '/search/{keyword}/';</script>
<script defer src="<?php $this->options->themeUrl('assets/js/swup/Swup.umd.js'); ?>"></script>
<script defer src="<?php $this->options->themeUrl('assets/js/swup/scroll.umd.js'); ?>"></script>
<script defer src="<?php $this->options->themeUrl('assets/js/swup/head.umd.js'); ?>"></script>
<script defer src="<?php $this->options->themeUrl('assets/js/swup/preload.umd.js'); ?>"></script>
<script defer src="<?php $this->options->themeUrl('assets/js/fancybox.umd.js'); ?>"></script>
<script defer src="<?php $this->options->themeUrl('assets/js/script.min.js'); ?>?v=<?= filemtime(__DIR__ . '/assets/js/script.js'); ?>"></script>
<!-- ==================== footer函数 ==================== -->
<?php $this->footer(); ?>
</body>
</html>
