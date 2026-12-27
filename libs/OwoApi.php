<?php
declare(strict_types=1);

/**
 * owo 表情数据接口
 *
 * 输出按后台「默认启用表情」「自定义表情」「CDN 源」处理后的 owo JSON，
 * 供评论表情选择器与编辑器表情选择器加载。
 *
 * @package XPro
 */

if (!defined('__TYPECHO_ROOT_DIR__')) {
    $configFile = dirname(__DIR__, 4) . '/config.inc.php';
    if (is_file($configFile)) {
        require_once $configFile;
    }
}

if (defined('__TYPECHO_ROOT_DIR__')) {
    try {
        \Widget\Init::alloc();
    } catch (\Throwable) {
        /* 初始化失败时仍尝试使用已有上下文输出 */
    }
}

require_once __DIR__ . '/OwoHelper.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Content-Type-Options: nosniff');

$data = [];
try {
    $data = OwoHelper::getResolvedData(true);
} catch (\Throwable) {
    $data = [];
}

echo json_encode((object) $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
