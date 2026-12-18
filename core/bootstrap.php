<?php
/**
 * 引导文件：所有前台/后台/API 页面入口统一引入
 */
if (!defined('SL_ROOT')) {
    define('SL_ROOT', dirname(dirname(__FILE__)));
}
if (!defined('SL_VERSION')) { define('SL_VERSION', '2.2.0'); }
define('SL_CORE', SL_ROOT . '/core');

if (version_compare(PHP_VERSION, '5.3.0', '<')) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h1>PHP 版本过低</h1><p>本程序要求 PHP 5.3.0 及以上，当前版本：' . htmlspecialchars(PHP_VERSION) . '</p>';
    exit;
}

require_once SL_CORE . '/util.php';
require_once SL_CORE . '/schema.php';
require_once SL_CORE . '/markdown.php';
require_once SL_CORE . '/store.php';
require_once SL_CORE . '/store_mysql.php';
require_once SL_CORE . '/store_file.php';

if (function_exists('mt_srand') && version_compare(PHP_VERSION, '7.1.0', '<')) {
    @mt_srand((int)(microtime(true) * 1000000));
}

$slConfigFile = SL_ROOT . '/config.php';
if (!file_exists($slConfigFile)) {
    $isInstall = (strpos(isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '', '/install/') !== false);
    if (!$isInstall) {
        $base = sl_detect_base_path();
        sl_redirect(sl_current_origin() . $base . '/install/');
    }
    return;
}

$SL_CFG = include $slConfigFile;
if (!is_array($SL_CFG) || empty($SL_CFG['driver'])) {
    header('Content-Type: text/html; charset=utf-8');
    echo '<h1>配置文件损坏</h1><p>config.php 内容不完整，请删除后重新安装，或上传备份的 config.php。</p>';
    exit;
}

if (!defined('SL_DEBUG')) { define('SL_DEBUG', !empty($SL_CFG['debug'])); }
ini_set('display_errors', SL_DEBUG ? '1' : '0');
error_reporting(E_ALL);

$slDataDir = SL_ROOT . '/data';
if ($SL_CFG['driver'] === 'file' && !empty($SL_CFG['file']['path'])) {
    $p = $SL_CFG['file']['path'];
    if (strpos($p, '/') === 0 || preg_match('/^[A-Za-z]:/', $p)) { $slDataDir = rtrim($p, '/'); }
    else { $slDataDir = SL_ROOT . '/' . ltrim($p, '/'); }
}
$GLOBALS['SL_DATA_DIR'] = $slDataDir;
$GLOBALS['SL_CFG'] = $SL_CFG;

function sl_error_handler($errno, $errstr, $errfile, $errline) {
    if (!(error_reporting() & $errno)) { return false; }
    $msg = $errstr . ' @ ' . $errfile . ':' . $errline;
    if (function_exists('sl_log_file')) { @sl_log_file('php', $msg); }
    if (defined('SL_DEBUG') && SL_DEBUG) {
        echo '<div style="background:#fff3cd;border:1px solid #ffe08a;padding:8px;font:12px monospace;margin:4px">' . sl_h($msg) . '</div>';
    }
    return true;
}
set_error_handler('sl_error_handler');

register_shutdown_function('sl_shutdown_handler');
function sl_shutdown_handler() {
    $e = error_get_last();
    if (!$e) { return; }
    if (!in_array($e['type'], array(E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR))) { return; }
    @sl_log_file('php', 'FATAL ' . $e['message'] . ' @ ' . $e['file'] . ':' . $e['line']);
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        sl_status_header(500);
    }
    echo '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><title>系统错误</title></head><body style="font-family:Arial;background:#f5f7fa;padding:40px"><div style="max-width:640px;margin:0 auto;background:#fff;border:1px solid #e3e8ef;padding:24px"><h2 style="color:#d93026">系统出现错误</h2><p>请稍后重试。如持续出现，请检查 data/logs 下的日志，或联系空间商确认 PHP 环境。</p>';
    if (defined('SL_DEBUG') && SL_DEBUG) {
        echo '<pre style="white-space:pre-wrap;background:#f7f8fa;padding:10px">' . sl_h($e['message'] . "\n" . $e['file'] . ':' . $e['line']) . '</pre>';
    }
    echo '</div></body></html>';
}

try {
    if ($SL_CFG['driver'] === 'mysql') {
        $store = new SL_Store_MySQL($SL_CFG['db']);
    } else {
        $store = new SL_Store_File($slDataDir);
    }
} catch (Exception $e) {
    @sl_log_file('db', $e->getMessage());
    if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); sl_status_header(500); }
    echo '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><title>数据库连接失败</title></head><body style="font-family:Arial;background:#f5f7fa;padding:40px"><div style="max-width:640px;margin:0 auto;background:#fff;border:1px solid #e3e8ef;padding:24px"><h2 style="color:#d93026">数据库连接失败</h2><p>' . sl_h($e->getMessage()) . '</p><p>请检查 config.php 中的数据库信息，或联系空间商确认数据库地址、用户名与权限。</p></div></body></html>';
    exit;
}
$GLOBALS['SL_STORE'] = $store;

function sl_store() {
    return $GLOBALS['SL_STORE'];
}

function sl_config($key, $default = null) {
    return sl_store()->getConfig($key, $default);
}

require_once SL_CORE . '/auth.php';

sl_upgrade_run();
sl_timezone_init();
sl_header_security();

if (sl_store()->getConfig('force_https', '0') === '1' && !sl_is_https()) {
    $url = 'https://' . sl_host() . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/');
    sl_redirect($url, 301);
}
