<?php
/**
 * 短链入口（形式三）：/s/短码
 * 需要服务器重写规则把 /s/xxx 指向本文件；也兼容 /s/?c=xxx 直接访问。
 */
if (!defined('SL_ROOT')) { define('SL_ROOT', dirname(dirname(__FILE__))); }
require_once SL_ROOT . '/core/bootstrap.php';

$code = '';
if (isset($_GET['c'])) { $code = $_GET['c']; }
elseif (isset($_GET['code'])) { $code = $_GET['code']; }
if (!is_string($code)) { $code = ''; }
$code = trim($code);

if ($code === '' && isset($_SERVER['PATH_INFO'])) {
    $code = trim((string)$_SERVER['PATH_INFO'], '/');
}
if ($code === '' && isset($_SERVER['REQUEST_URI'])) {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($path && preg_match('#/s/([A-Za-z0-9_-]{1,190})/?$#', $path, $m)) { $code = $m[1]; }
}

if ($code !== '') {
    $_GET['c'] = $code;
    require SL_ROOT . '/go.php';
    exit;
}

require_once SL_ROOT . '/core/ui.php';
sl_error_page('链接无效', '缺少短码，请确认链接是否完整。');