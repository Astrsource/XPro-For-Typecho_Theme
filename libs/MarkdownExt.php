<?php
declare(strict_types=1);
if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

/**
 * XPro 主题 Markdown 扩展解析
 *
 * 在 Typecho 默认 HyperDown 解析基础上扩展以下语法：
 * - 上标：^文本^ → <sup>文本</sup>
 * - 下标：~文本~ → <sub>文本</sub>
 * - 任务列表（GFM）：- [ ] / - [x] → 复选框
 * - 脚注（GFM）：[^1] 引用与 [^1]: 定义（HyperDown 原生支持）
 * - 定义列表：术语行 + ": 定义" → <dl>/<dt>/<dd>
 *
 * @package XPro
 */
class MarkdownExt
{
    /** @var \Utils\HyperDown|null HyperDown 解析器实例 */
    private static ?\Utils\HyperDown $parser = null;

    /**
     * 解析 Markdown 文本（挂载于 Widget_Abstract_Contents->markdown 钩子）
     *
     * @param string|null $text Markdown 原文
     * @return string|null 解析后的 HTML
     */
    public static function parse(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }
        $text = self::normalizeFootnotes($text);
        $html = self::getParser()->makeHtml($text);
        return str_replace('<p><!--more--></p>', '<!--more-->', $html);
    }

    /**
     * 脚注定义多行归一化（GFM 标准）
     *
     * HyperDown 仅支持单行脚注定义，此处将缩进续行与缩进段落合并到定义行，
     * 使 `[^1]: 第一段` 与后续 4 空格/Tab 缩进内容可被正确解析。
     *
     * @param string $text Markdown 原文
     * @return string
     */
    private static function normalizeFootnotes(string $text): string
    {
        if (strpos($text, '[^') === false) {
            return $text;
        }
        $lines = preg_split('/\r\n|\r|\n/', $text);
        if ($lines === false) {
            return $text;
        }
        $result = [];
        $count = count($lines);
        $fenceChar = '';
        $fenceLen = 0;
        for ($i = 0; $i < $count; $i++) {
            $line = $lines[$i];
            if ($fenceChar !== '') {
                $result[] = $line;
                if (preg_match('/^\s*' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}\s*$/', $line)) {
                    $fenceChar = '';
                    $fenceLen = 0;
                }
                continue;
            }
            if (preg_match('/^\s*(`{3,}|~{3,})/', $line, $fenceMatch)) {
                $fenceChar = $fenceMatch[1][0];
                $fenceLen = strlen($fenceMatch[1]);
                $result[] = $line;
                continue;
            }
            if (!preg_match('/^[ \t]{0,3}\[\^([^\]\s]+)\]:[ \t]*(.*)$/', $line, $matches)) {
                $result[] = $line;
                continue;
            }
            $paragraphs = [];
            $currentLines = [];
            if ($matches[2] !== '') {
                $currentLines[] = $matches[2];
            }
            $j = $i + 1;
            $sawBlank = false;
            while ($j < $count) {
                $next = $lines[$j];
                if (preg_match('/^(?: {4}|\t)(.*)$/', $next, $continuation)) {
                    if ($sawBlank && !empty($currentLines)) {
                        $paragraphs[] = implode('<br>', $currentLines);
                        $currentLines = [];
                    }
                    $sawBlank = false;
                    $currentLines[] = $continuation[1];
                    $j++;
                    continue;
                }
                if (trim($next) === '') {
                    $k = $j + 1;
                    while ($k < $count && trim($lines[$k]) === '') {
                        $k++;
                    }
                    if ($k < $count && preg_match('/^(?: {4}|\t)/', $lines[$k])) {
                        $sawBlank = true;
                        $j++;
                        continue;
                    }
                    break;
                }
                break;
            }
            if (!empty($currentLines)) {
                $paragraphs[] = implode('<br>', $currentLines);
            }
            $content = implode('<br><br>', $paragraphs);
            $result[] = '[^' . $matches[1] . ']:' . ($content !== '' ? ' ' . $content : '');
            $i = $j - 1;
        }
        return implode("\n", $result);
    }

    /**
     * 获取解析器实例（与 Utils\Markdown::convert 配置保持一致，额外注册扩展语法钩子）
     *
     * @return \Utils\HyperDown
     */
    private static function getParser(): \Utils\HyperDown
    {
        if (self::$parser === null) {
            $parser = new \Utils\HyperDown();
            $parser->hook('afterParseCode', function ($html) {
                return preg_replace('/<code class="([_a-z0-9-]+)">/i', '<code class="lang-\1">', $html);
            });
            $parser->hook('afterParseInlineBeforeRelease', [self::class, 'parseSupSub']);
            $parser->hook('afterParseNormal', [self::class, 'parseDefinitionList']);
            self::registerTaskListHooks($parser);
            $parser->enableHtml(true);
            self::$parser = $parser;
        }
        return self::$parser;
    }

    /**
     * 注册 GFM 任务列表钩子
     *
     * 列表解析前将列表项开头的 [ ] / [x] 标记替换为复选框，解析后为所属列表与列表项
     * 追加 contains-task-list / task-list-item 类名。
     *
     * @param \Utils\HyperDown $parser 解析器实例
     * @return void
     */
    private static function registerTaskListHooks(\Utils\HyperDown $parser): void
    {
        $taskListStack = [];
        $parser->hook('beforeParseList', static function (array $lines, $value) use (&$taskListStack): array {
            $space = (int) ($value[0] ?? 0);
            $hasTask = false;
            $pattern = '/^(\s{' . $space . '})((?:[0-9]+\.?)|\-|\+|\*)(\s+)\[([ xX])\](?:[ \t]+(.*))?$/';
            foreach ($lines as $index => $line) {
                if (!preg_match($pattern, $line, $matches)) {
                    continue;
                }
                $hasTask = true;
                $checked = strtolower($matches[4]) === 'x' ? ' checked' : '';
                $content = isset($matches[5]) ? $matches[5] : '';
                $lines[$index] = $matches[1] . $matches[2] . $matches[3]
                    . '<input type="checkbox" class="task-list-item-checkbox"' . $checked . ' disabled>'
                    . ($content !== '' ? ' ' . $content : '');
            }
            $taskListStack[] = $hasTask;
            return $lines;
        });
        $parser->hook('afterParseList', static function (string $html, $value) use (&$taskListStack): string {
            $hasTask = (bool) array_pop($taskListStack);
            if (!$hasTask) {
                return $html;
            }
            $html = preg_replace('/^<(ul|ol)(\s[^>]*)?>/', '<$1 class="contains-task-list"$2>', $html, 1) ?? $html;
            return preg_replace(
                '/<li>(<p>)?(<input type="checkbox" class="task-list-item-checkbox")/',
                '<li class="task-list-item">$1$2',
                $html
            ) ?? $html;
        });
    }

    /**
     * 行内上标/下标解析：^上标^ → <sup>，~下标~ → <sub>
     *
     * 在 HyperDown 释放占位符前执行，此时代码块、行内代码、转义字符、
     * 链接、图片、脚注与 HTML 标签均已被替换为占位符，不会被误解析。
     *
     * @param string $text 行内文本
     * @return string
     */
    public static function parseSupSub(string $text): string
    {
        if (strpos($text, '^') === false && strpos($text, '~') === false) {
            return $text;
        }
        // 按 HTML 标签拆分，仅处理标签之外的文本节点；自动链接生成的 <a> 整体跳过，避免 URL 中的 ~ 被误解析
        $parts = preg_split('/(<a\b[^>]*>.*?<\/a>|<[^>]*>)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $text;
        }
        foreach ($parts as $index => $part) {
            if ($index % 2 === 1) {
                continue;
            }
            if (strpos($part, '^') !== false) {
                $part = preg_replace('/\^([^\s^<>]+)\^/u', '<sup>$1</sup>', $part) ?? $part;
            }
            if (strpos($part, '~') !== false) {
                $part = preg_replace('/(?<!~)~([^\s~<>]+)~(?!~)/u', '<sub>$1</sub>', $part) ?? $part;
            }
            $parts[$index] = $part;
        }
        return implode('', $parts);
    }

    /**
     * 定义列表解析：术语行 + ": 定义" 段落转换为 <dl>/<dt>/<dd>
     *
     * 支持多术语、多定义与缩进续行，如：
     *   术语
     *   : 定义内容
     *
     * @param string $html  HyperDown 段落输出
     * @param mixed  $value 块附加信息
     * @return string
     */
    public static function parseDefinitionList(string $html, $value = null): string
    {
        if (strpos($html, '<p>') !== 0 || substr($html, -4) !== '</p>') {
            return $html;
        }
        $inner = substr($html, 3, -4);
        $lines = preg_split('/<br\s*\/?>/i', $inner);
        if ($lines === false || count($lines) < 2) {
            return $html;
        }
        $definitionPattern = '/^[ \t]{0,3}[:~][ \t]+(.*)$/u';
        $firstDefinition = -1;
        foreach ($lines as $index => $line) {
            if (preg_match($definitionPattern, $line)) {
                $firstDefinition = $index;
                break;
            }
        }
        if ($firstDefinition <= 0) {
            return $html;
        }
        for ($i = 0; $i < $firstDefinition; $i++) {
            if (trim($lines[$i]) === '') {
                return $html;
            }
        }
        $result = '<dl>';
        for ($i = 0; $i < $firstDefinition; $i++) {
            $result .= '<dt>' . trim($lines[$i]) . '</dt>';
        }
        $hasDefinition = false;
        for ($i = $firstDefinition, $count = count($lines); $i < $count; $i++) {
            $line = $lines[$i];
            if (preg_match($definitionPattern, $line, $matches)) {
                if ($hasDefinition) {
                    $result .= '</dd>';
                }
                $result .= '<dd>' . trim($matches[1]);
                $hasDefinition = true;
            } else {
                // 续行并入当前定义
                $result .= '<br>' . trim($line);
            }
        }
        if ($hasDefinition) {
            $result .= '</dd>';
        }
        return $result . '</dl>';
    }
}
