<?php
/**
 * 短链入口（形式二）：g.php?g=短码
 */
if (!defined('SL_ROOT')) { define('SL_ROOT', dirname(__FILE__)); }
require_once SL_ROOT . '/core/bootstrap.php';

$g = '';
if (isset($_GET['g'])) { $g = $_GET['g']; }
elseif (isset($_GET['c'])) { $g = $_GET['c']; }
elseif (isset($_GET['code'])) { $g = $_GET['code']; }
if (is_string($g) && trim($g) !== '') {
    $_GET['c'] = trim($g);
    require SL_ROOT . '/go.php';
    exit;
}

require_once SL_ROOT . '/core/ui.php';
sl_error_page('链接无效', '缺少短码参数，请确认链接是否完整。');