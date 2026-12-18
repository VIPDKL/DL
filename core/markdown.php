<?php
/**
 * 轻量 Markdown 解析（无第三方依赖，PHP 5.3 - 8.x 兼容）
 * 支持：标题、粗体、斜体、删除线、行内代码、围栏代码、链接、图片、
 *       自动链接、有序/无序列表、引用、分隔线、段落与换行。
 * 输入一律先转义，不放行原始 HTML，避免 XSS。
 */
if (!defined('SL_ROOT')) { exit; }

function sl_md_url($url) {
    $url = trim((string)$url);
    $url = str_replace('&amp;', '&', $url);
    if ($url === '') { return ''; }
    $lower = strtolower(preg_replace('/[\s\x00-\x1F]+/', '', $url));
    if (strpos($lower, 'javascript:') === 0 || strpos($lower, 'vbscript:') === 0 || strpos($lower, 'data:text/html') === 0) { return ''; }
    if (preg_match('#^(https?://|/|\#|\?|mailto:)#i', $url)) { return $url; }
    if (strpos($url, ':') === false) { return $url; }
    return '';
}

function sl_md_inline($text, &$codeStore) {
    $text = (string)$text;

    $text = preg_replace_callback('/`([^`]+)`/', function ($m) use (&$codeStore) {
        $i = count($codeStore);
        $codeStore[$i] = $m[1];
        return "\x01C" . $i . "\x01";
    }, $text);

    $text = preg_replace_callback('/!\[([^\]]*)\]\(([^\s\)]+)(?:\s+&quot;([^&]*)&quot;)?\)/', function ($m) {
        $u = sl_md_url($m[2]);
        if ($u === '') { return $m[0]; }
        $t = (isset($m[3]) && $m[3] !== '') ? ' title="' . $m[3] . '"' : '';
        return '<img src="' . $u . '" alt="' . $m[1] . '"' . $t . ' class="md-img" />';
    }, $text);

    $text = preg_replace_callback('/\[([^\]]+)\]\(([^\s\)]+)(?:\s+&quot;([^&]*)&quot;)?\)/', function ($m) {
        $u = sl_md_url($m[2]);
        if ($u === '') { return $m[0]; }
        $t = (isset($m[3]) && $m[3] !== '') ? ' title="' . $m[3] . '"' : '';
        $ext = preg_match('#^https?://#i', $u) ? ' target="_blank" rel="noopener nofollow"' : '';
        return '<a href="' . $u . '"' . $t . $ext . '>' . $m[1] . '</a>';
    }, $text);

    $text = preg_replace_callback('/(^|[\s>])(https?:\/\/[^\s<>"\']+[^\s<>"\'.,;:!?)\]])/', function ($m) {
        $u = sl_md_url($m[2]);
        if ($u === '') { return $m[0]; }
        return $m[1] . '<a href="' . $u . '" target="_blank" rel="noopener nofollow">' . $u . '</a>';
    }, $text);

    $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);
    $text = preg_replace('/__([^_]+)__/', '<strong>$1</strong>', $text);
    $text = preg_replace('/(^|[^*])\*([^*\n]+)\*/', '$1<em>$2</em>', $text);
    $text = preg_replace('/~~([^~]+)~~/', '<del>$1</del>', $text);

    $text = preg_replace_callback('/\x01C(\d+)\x01/', function ($m) use (&$codeStore) {
        $i = (int)$m[1];
        $v = isset($codeStore[$i]) ? $codeStore[$i] : '';
        return '<code>' . $v . '</code>';
    }, $text);

    return $text;
}

function sl_md($source) {
    $src = (string)$source;
    if (trim($src) === '') { return ''; }
    $src = str_replace(array("\r\n", "\r"), "\n", $src);
    $src = htmlspecialchars($src, ENT_QUOTES, 'UTF-8');
    $lines = explode("\n", $src);

    $codeStore = array();
    $out = '';
    $inCode = false;
    $codeBuf = '';
    $listType = '';
    $para = array();
    $inQuote = false;
    $quoteBuf = array();

    $flushPara = function () use (&$para, &$out, &$codeStore) {
        if (count($para)) {
            $out .= '<p>' . sl_md_inline(implode('<br />', $para), $codeStore) . '</p>' . "\n";
            $para = array();
        }
    };
    $closeList = function () use (&$listType, &$out) {
        if ($listType !== '') { $out .= ($listType === 'ol' ? '</ol>' : '</ul>') . "\n"; $listType = ''; }
    };
    $closeQuote = function () use (&$inQuote, &$quoteBuf, &$out, &$codeStore) {
        if ($inQuote) {
            $out .= '<blockquote>' . sl_md_inline(implode('<br />', $quoteBuf), $codeStore) . '</blockquote>' . "\n";
            $inQuote = false; $quoteBuf = array();
        }
    };

    $total = count($lines);
    for ($i = 0; $i < $total; $i++) {
        $line = $lines[$i];
        $trim = trim($line);

        if (preg_match('/^```/', $trim)) {
            if ($inCode) {
                $out .= '<pre class="md-pre"><code>' . $codeBuf . '</code></pre>' . "\n";
                $codeBuf = ''; $inCode = false;
            } else {
                $flushPara(); $closeList(); $closeQuote();
                $inCode = true;
            }
            continue;
        }
        if ($inCode) { $codeBuf .= ($codeBuf === '' ? '' : "\n") . $line; continue; }

        if ($trim === '') { $flushPara(); $closeList(); $closeQuote(); continue; }

        if (preg_match('/^(\-{3,}|\*{3,}|_{3,})$/', $trim)) {
            $flushPara(); $closeList(); $closeQuote();
            $out .= '<hr class="md-hr" />' . "\n";
            continue;
        }

        if (preg_match('/^(#{1,6})\s+(.*)$/', $trim, $m)) {
            $flushPara(); $closeList(); $closeQuote();
            $lv = strlen($m[1]);
            $out .= '<h' . $lv . ' class="md-h">' . sl_md_inline($m[2], $codeStore) . '</h' . $lv . '>' . "\n";
            continue;
        }

        if (preg_match('/^&gt;\s?(.*)$/', $trim, $m)) {
            $flushPara(); $closeList();
            $inQuote = true; $quoteBuf[] = $m[1];
            continue;
        }
        $closeQuote();

        // 表格：| 表头 | 表头 | 下一行 |---|---|
        if (strpos($trim, '|') === 0 && $i + 1 < $total) {
            $next = trim($lines[$i + 1]);
            if (preg_match('/^\|[\s\|:\-]+\|$/', $next) && strpos($next, '-') !== false) {
                $flushPara(); $closeList(); $closeQuote();
                $cells = explode('|', trim($trim, '|'));
                $out .= '<table class="md-table"><thead><tr>';
                foreach ($cells as $c) { $out .= '<th>' . sl_md_inline(trim($c), $codeStore) . '</th>'; }
                $out .= '</tr></thead><tbody>' . "\n";
                $i += 2;
                for (; $i < $total; $i++) {
                    $row = trim($lines[$i]);
                    if ($row === '' || strpos($row, '|') !== 0) { $i--; break; }
                    $rc = explode('|', trim($row, '|'));
                    $out .= '<tr>';
                    foreach ($rc as $c) { $out .= '<td>' . sl_md_inline(trim($c), $codeStore) . '</td>'; }
                    $out .= '</tr>' . "\n";
                }
                $out .= '</tbody></table>' . "\n";
                continue;
            }
        }

        if (preg_match('/^[\-\*\+]\s+(.*)$/', $trim, $m)) {
            $flushPara();
            if ($listType !== 'ul') { $closeList(); $out .= '<ul class="md-ul">' . "\n"; $listType = 'ul'; }
            $out .= '<li>' . sl_md_inline($m[1], $codeStore) . '</li>' . "\n";
            continue;
        }
        if (preg_match('/^\d+[\.\)]\s+(.*)$/', $trim, $m)) {
            $flushPara();
            if ($listType !== 'ol') { $closeList(); $out .= '<ol class="md-ol">' . "\n"; $listType = 'ol'; }
            $out .= '<li>' . sl_md_inline($m[1], $codeStore) . '</li>' . "\n";
            continue;
        }
        $closeList();

        $para[] = $trim;
    }

    if ($inCode) { $out .= '<pre class="md-pre"><code>' . $codeBuf . '</code></pre>' . "\n"; }
    $flushPara(); $closeList(); $closeQuote();

    return '<div class="md-body">' . $out . '</div>';
}