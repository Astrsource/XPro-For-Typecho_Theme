<?php
/**
 * 文章归档
 *
 * @package custom
 */
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

$this->need('header.php');

$db      = Typecho\Db::get();
$options = $this->options;
$baseUrl = (string) $options->index;

if (!class_exists('AdjacentPostRouter')) {
    require_once __DIR__ . '/libs/AdjacentPosts.php';
}

$pageTitle = trim((string) $this->title) !== '' ? (string) $this->title : '文章归档';

/* 全部已发布文章（按发布时间倒序） */
$postRows = $db->fetchAll(
    $db->select('cid', 'title', 'created', 'slug', 'type')
        ->from('table.contents')
        ->where('table.contents.type = ?', 'post')
        ->where('table.contents.status = ?', 'publish')
        ->where('table.contents.created <= ?', time())
        ->order('table.contents.created', Typecho\Db::SORT_DESC)
);

/* 文章分类映射（cid => 分类名） */
$categoryMap  = [];
$categoryRows = $db->fetchAll(
    $db->select('table.relationships.cid', 'table.metas.name')
        ->from('table.relationships')
        ->join('table.metas', 'table.metas.mid = table.relationships.mid')
        ->where('table.metas.type = ?', 'category')
        ->order('table.metas.order', Typecho\Db::SORT_ASC)
);
foreach ($categoryRows as $categoryRow) {
    $categoryCid = (int) $categoryRow['cid'];
    if (!isset($categoryMap[$categoryCid])) {
        $categoryMap[$categoryCid] = (string) $categoryRow['name'];
    }
}

/* 按年份、月份分组 */
$yearGroups = [];
$totalPosts = 0;
foreach ($postRows as $postRow) {
    $created = (int) $postRow['created'];
    $cid     = (int) $postRow['cid'];
    $year    = date('Y', $created);
    $month   = date('n', $created);

    $yearGroups[$year][$month][] = [
        'title'    => (string) $postRow['title'],
        'url'      => AdjacentPostRouter::build($postRow, $baseUrl),
        'date'     => date('m-d', $created),
        'datetime' => date('Y-m-d', $created),
        'cat'      => $categoryMap[$cid] ?? '',
    ];
    $totalPosts++;
}

/* 各年份文章数 */
$yearCounts = [];
foreach ($yearGroups as $year => $months) {
    $yearCount = 0;
    foreach ($months as $monthPosts) {
        $yearCount += count($monthPosts);
    }
    $yearCounts[$year] = $yearCount;
}
$yearList  = array_keys($yearGroups);
$yearTotal = count($yearList);

/* 统计分类 / 标签数（仅统计已发布文章实际用到的） */
$countMeta = static function (string $type) use ($db): int {
    $row = $db->fetchObject(
        $db->select(['COUNT(DISTINCT table.metas.mid)' => 'num'])
            ->from('table.relationships')
            ->join('table.metas', 'table.metas.mid = table.relationships.mid')
            ->join('table.contents', 'table.contents.cid = table.relationships.cid')
            ->where('table.metas.type = ?', $type)
            ->where('table.contents.type = ?', 'post')
            ->where('table.contents.status = ?', 'publish')
            ->where('table.contents.created <= ?', time())
    );
    return (int) ($row->num ?? 0);
};
$categoryTotal = $countMeta('category');
$tagTotal      = $countMeta('tag');

/* 头部描述文案 */
if ($totalPosts === 0) {
    $heroDesc = '这里还没有文章，敬请期待第一篇内容的到来。';
} else {
    $oldestYear = min($yearList);
    $newestYear = max($yearList);
    if ($oldestYear === $newestYear) {
        $heroDesc = '这里收录了 ' . $totalPosts . ' 篇文章，记录着 ' . $oldestYear . ' 年的点点滴滴。';
    } else {
        $heroDesc = '这里收录了 ' . $totalPosts . ' 篇文章，记录着从 ' . $oldestYear . ' 到 ' . $newestYear . ' 的点点滴滴。';
    }
}
?>
<!-- ==================== 中间主内容 ==================== -->
<main id="main-content" class="main-content archives-page">
    <!-- ==================== 面包屑导航 ==================== -->
    <nav class="post-breadcrumb" aria-label="面包屑导航">
        <a href="<?php $this->options->siteUrl(); ?>">首页</a>
        <span class="post-breadcrumb-current"><?php XPro::esc($pageTitle); ?></span>
    </nav>

    <!-- ==================== 归档页头部 ==================== -->
    <header class="archives-hero">
        <p class="archives-eyebrow">ARCHIVE</p>
        <h1 class="archives-title"><?php XPro::esc($pageTitle); ?></h1>
        <p class="archives-desc"><?php XPro::esc($heroDesc).$this->content();?></p>
        <div class="archives-stats">
            <div class="archives-stat">
                <span class="archives-stat-num"><?= $totalPosts; ?></span>
                <span class="archives-stat-label">篇文章</span>
            </div>
            <div class="archives-stat">
                <span class="archives-stat-num"><?= $categoryTotal; ?></span>
                <span class="archives-stat-label">个分类</span>
            </div>
            <div class="archives-stat">
                <span class="archives-stat-num"><?= $tagTotal; ?></span>
                <span class="archives-stat-label">个标签</span>
            </div>
            <div class="archives-stat">
                <span class="archives-stat-num"><?= $yearTotal; ?></span>
                <span class="archives-stat-label">个年份</span>
            </div>
        </div>
    </header>

    <?php if ($totalPosts > 0) { ?>
    <!-- ==================== 年份快捷导航 ==================== -->
    <nav class="archives-year-nav" aria-label="年份导航">
        <?php $firstChip = true; ?>
        <?php foreach ($yearCounts as $year => $yearCount) { ?>
        <a href="#year-<?= (int) $year; ?>" class="archives-year-chip<?= $firstChip ? ' is-active' : ''; ?>"><?= (int) $year; ?><span class="archives-year-chip-count"><?= $yearCount; ?></span></a>
        <?php $firstChip = false; ?>
        <?php } ?>
    </nav>

    <!-- ==================== 归档时间线 ==================== -->
    <div class="archives-body">
        <?php foreach ($yearGroups as $year => $months) { ?>
        <section class="archives-year" id="year-<?= (int) $year; ?>" aria-label="<?= (int) $year; ?> 年归档">
            <div class="archives-year-head">
                <h2 class="archives-year-num"><?= (int) $year; ?></h2>
                <span class="archives-year-count"><?= $yearCounts[$year]; ?> 篇</span>
                <span class="archives-year-line" aria-hidden="true"></span>
            </div>
            <div class="archives-year-body">
                <?php foreach ($months as $month => $monthPosts) { ?>
                <div class="archives-month">
                    <h3 class="archives-month-title"><?= (int) $month; ?> 月</h3>
                    <ul class="archives-list">
                        <?php foreach ($monthPosts as $item) { ?>
                        <li class="archives-item">
                            <a class="archives-link" href="<?php XPro::esc($item['url']); ?>">
                                <time class="archives-date" datetime="<?php XPro::esc($item['datetime']); ?>"><?php XPro::esc($item['date']); ?></time>
                                <span class="archives-item-title"><?php XPro::esc($item['title']); ?></span>
                                <span class="archives-cat"><?php XPro::esc($item['cat'] !== '' ? $item['cat'] : '未分类'); ?></span>
                            </a>
                        </li>
                        <?php } ?>
                    </ul>
                </div>
                <?php } ?>
            </div>
        </section>
        <?php } ?>

        <p class="archives-end">已经到底啦</p>
    </div>
    <?php } else { ?>
    <div class="list-empty" role="status">
        <svg class="icon" aria-hidden="true" viewBox="0 0 24 24">
            <path d="M12 2a7 7 0 0 1 7 7c0 2.4-1.2 4.5-3 5.7V17H8v-2.3C6.2 13.5 5 11.4 5 9a7 7 0 0 1 7-7ZM9 20h6v2H9v-2Z"></path>
        </svg>
        <p class="list-empty-title">暂无文章</p>
        <p class="list-empty-desc">这里还没有内容，稍后再来看看吧。</p>
        <a class="list-empty-btn" href="<?= rtrim((string) $this->options->siteUrl, '/'); ?>">返回首页</a>
    </div>
    <?php } ?>
</main>
<!-- ==================== 侧边栏 ==================== -->
<?php $this->need('includes/aside.php'); ?>
<!-- ==================== 页脚 ==================== -->
<?php $this->need('footer.php'); ?>
