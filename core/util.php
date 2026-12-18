<?php
/**
 * Linklet - 公共函数库
 * 兼容 PHP 5.3 - 8.x，不依赖 mbstring / openssl / curl（有则增强）
 */
if (!defined('SL_ROOT')) { exit; }

/* ---------------- 基础输出 ---------------- */

function sl_h($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function sl_json($v) {
    if (function_exists('json_encode')) {
        if (defined('JSON_UNESCAPED_UNICODE') && defined('JSON_UNESCAPED_SLASHES')) {
            return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        return json_encode($v);
    }
    return 'null';
}

function sl_json_header() {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
    }
}

/* ---------------- 字符串 ---------------- */

function sl_strlen($s) {
    $s = (string)$s;
    if (function_exists('mb_strlen')) { return mb_strlen($s, 'UTF-8'); }
    return strlen($s);
}

function sl_substr($s, $start, $len = null) {
    $s = (string)$s;
    if (function_exists('mb_substr')) {
        if ($len === null) { return mb_substr($s, $start, sl_strlen($s), 'UTF-8'); }
        return mb_substr($s, $start, $len, 'UTF-8');
    }
    if ($len === null) { return substr($s, $start); }
    return substr($s, $start, $len);
}

function sl_strim($s, $len, $suffix = '...') {
    $s = (string)$s;
    if (sl_strlen($s) <= $len) { return $s; }
    return sl_substr($s, 0, $len) . $suffix;
}

function sl_lower($s) {
    $s = (string)$s;
    if (function_exists('mb_strtolower')) { return mb_strtolower($s, 'UTF-8'); }
    return strtolower($s);
}

/* ---------------- 随机与哈希 ---------------- */

function sl_random_int($min, $max) {
    $min = (int)$min; $max = (int)$max;
    if ($max <= $min) { return $min; }
    if (function_exists('random_int')) {
        try { return random_int($min, $max); } catch (Exception $e) { }
    }
    return mt_rand($min, $max);
}

function sl_random_str($len, $chars = '') {
    $len = (int)$len;
    if ($len < 1) { return ''; }
    if ($chars === '') {
        $chars = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    }
    $chars = (string)$chars;
    $max = strlen($chars) - 1;
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= substr($chars, sl_random_int(0, $max), 1);
    }
    return $out;
}

function sl_random_hex($bytes) {
    $bytes = (int)$bytes;
    if ($bytes < 1) { $bytes = 16; }
    $s = '';
    for ($i = 0; $i < $bytes; $i++) {
        $s .= sprintf('%02x', sl_random_int(0, 255));
    }
    return $s;
}

function sl_hash_equals($a, $b) {
    $a = (string)$a; $b = (string)$b;
    if (function_exists('hash_equals')) { return hash_equals($a, $b); }
    if (strlen($a) !== strlen($b)) { return false; }
    $r = 0;
    for ($i = 0; $i < strlen($a); $i++) {
        $r |= (ord($a[$i]) ^ ord($b[$i]));
    }
    return $r === 0;
}

/**
 * 密码哈希：优先 password_hash(bcrypt)，其次 crypt，最后自研 HMAC-SHA256。
 * 三种格式均可校验，便于虚拟主机迁移。
 */
function sl_pw_hash($pwd) {
    $pwd = (string)$pwd;
    if (function_exists('password_hash')) {
        $h = @password_hash($pwd, PASSWORD_BCRYPT);
        if ($h) { return $h; }
    }
    if (defined('CRYPT_BLOWFISH') && CRYPT_BLOWFISH == 1) {
        $salt = '$2y$10$' . sl_random_str(22, './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz');
        $h = @crypt($pwd, $salt);
        if ($h && strlen($h) == 60) { return $h; }
    }
    $salt = sl_random_str(16);
    return 's1$' . $salt . '$' . hash_hmac('sha256', $pwd, $salt . '|sl');
}

function sl_pw_verify($hash, $pwd) {
    $hash = (string)$hash; $pwd = (string)$pwd;
    if ($hash === '') { return false; }
    if (strpos($hash, 's1$') === 0) {
        $parts = explode('$', $hash);
        if (count($parts) != 3) { return false; }
        $calc = hash_hmac('sha256', $pwd, $parts[1] . '|sl');
        return sl_hash_equals($calc, $parts[2]);
    }
    if (function_exists('password_verify')) {
        if (@password_verify($pwd, $hash)) { return true; }
    }
    if (defined('CRYPT_BLOWFISH') && CRYPT_BLOWFISH == 1 && strlen($hash) == 60) {
        return sl_hash_equals(@crypt($pwd, $hash), $hash);
    }
    return false;
}

/* ---------------- 时间 ---------------- */

function sl_now() {
    return date('Y-m-d H:i:s');
}

function sl_timezone_init() {
    $tz = isset($GLOBALS['SL_CFG']['timezone']) ? $GLOBALS['SL_CFG']['timezone'] : '';
    if ($tz === '' && function_exists('sl_store')) {
        $tz = sl_store()->getConfig('timezone', 'Asia/Shanghai');
    }
    if ($tz && in_array($tz, timezone_identifiers_list())) {
        @date_default_timezone_set($tz);
    } else {
        @date_default_timezone_set('Asia/Shanghai');
    }
}

function sl_fmt_time($t) {
    if (!$t || $t == '0000-00-00 00:00:00') { return '-'; }
    $ts = strtotime($t);
    if (!$ts) { return '-'; }
    return date('Y-m-d H:i', $ts);
}

function sl_is_datetime($s) {
    $s = (string)$s;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $s)) { return false; }
    $ts = strtotime($s);
    return $ts !== false;
}

function sl_days_between($a, $b) {
    $ta = strtotime($a); $tb = strtotime($b);
    if (!$ta || !$tb) { return 0; }
    return (int)floor(($tb - $ta) / 86400);
}

/* ---------------- 请求与 URL ---------------- */

function sl_is_https() {
    if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off') { return true; }
    if (!empty($_SERVER['SERVER_PORT']) && (string)$_SERVER['SERVER_PORT'] === '443') { return true; }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $p = strtolower(trim($_SERVER['HTTP_X_FORWARDED_PROTO']));
        if ($p === 'https' || strpos($p, 'https') === 0) { return true; }
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_SSL']) && strtolower($_SERVER['HTTP_X_FORWARDED_SSL']) === 'on') { return true; }
    if (!empty($_SERVER['HTTP_CF_VISITOR']) && strpos($_SERVER['HTTP_CF_VISITOR'], 'https') !== false) { return true; }
    return false;
}

function sl_host() {
    $h = '';
    if (isset($_SERVER['HTTP_HOST'])) { $h = $_SERVER['HTTP_HOST']; }
    elseif (isset($_SERVER['SERVER_NAME'])) { $h = $_SERVER['SERVER_NAME']; }
    $h = trim((string)$h);
    if ($h === '' || !preg_match('/^[A-Za-z0-9\.\-_:\[\]]{1,255}$/', $h)) {
        $cfg = isset($GLOBALS['SL_CFG']) ? $GLOBALS['SL_CFG'] : array();
        $fixed = isset($cfg['site_url']) ? trim((string)$cfg['site_url']) : '';
        $h = '';
        if ($fixed !== '' && strtolower($fixed) !== 'auto') {
            $ph = @parse_url($fixed, PHP_URL_HOST);
            if (is_string($ph) && $ph !== '') { $h = $ph; }
        }
        if ($h === '' || !preg_match('/^[A-Za-z0-9\.\-_:\[\]]{1,255}$/', $h)) { $h = 'localhost'; }
    }
    return $h;
}

function sl_detect_base_path() {
    $script = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', $_SERVER['SCRIPT_NAME']) : '/';
    $script = preg_replace('#/[^/]*$#', '', $script);
    if ($script === null) { $script = ''; }
    $script = preg_replace('#/(admin|install)$#i', '', $script);
    if ($script === null) { $script = ''; }
    $script = rtrim($script, '/');
    if ($script === '/') { $script = ''; }
    return $script;
}

function sl_scheme() {
    return sl_is_https() ? 'https' : 'http';
}

function sl_current_origin() {
    return sl_scheme() . '://' . sl_host();
}

function sl_site_url() {
    $cfg = isset($GLOBALS['SL_CFG']) ? $GLOBALS['SL_CFG'] : array();
    $fixed = isset($cfg['site_url']) ? trim((string)$cfg['site_url']) : '';
    if ($fixed !== '' && strtolower($fixed) !== 'auto') {
        return rtrim($fixed, '/');
    }
    $base = sl_detect_base_path();
    return sl_current_origin() . $base;
}

function sl_url($path = '') {
    $path = (string)$path;
    $base = sl_site_url();
    if ($path === '') { return $base . '/'; }
    if (strpos($path, 'http://') === 0 || strpos($path, 'https://') === 0) { return $path; }
    return $base . '/' . ltrim($path, '/');
}

function sl_admin_url($path = '') {
    $u = sl_url('admin/');
    if ($path === '') { return $u; }
    return $u . ltrim($path, '/');
}

/* ---------------- 短链形式（三种可选） ---------------- */

function sl_link_styles() {
    return array(
        'go' => 'go.php?c=短码',
        'g' => 'g.php?g=短码',
        's' => '/s/短码'
    );
}

function sl_link_style_valid($style) {
    $styles = sl_link_styles();
    return isset($styles[$style]);
}

function sl_link_style_default() {
    $style = (string)sl_store()->getConfig('link_style', 'go');
    if (!sl_link_style_valid($style)) { $style = 'go'; }
    return $style;
}

function sl_link_styles_allowed() {
    $raw = (string)sl_store()->getConfig('link_styles_allowed', 'go,g,s');
    $out = array();
    foreach (explode(',', $raw) as $v) {
        $v = trim($v);
        if (sl_link_style_valid($v) && !in_array($v, $out, true)) { $out[] = $v; }
    }
    if (count($out) === 0) { $out[] = 'go'; }
    return $out;
}

function sl_link_style_allowed($style) {
    return in_array($style, sl_link_styles_allowed(), true);
}

function sl_short_url($code, $style = '') {
    $code = (string)$code;
    $base = sl_site_url();
    if ($style === '' || !sl_link_style_valid($style)) { $style = sl_link_style_default(); }
    if ($style === 'g') { return $base . '/g.php?g=' . rawurlencode($code); }
    if ($style === 's') { return $base . '/s/' . rawurlencode($code); }
    return $base . '/go.php?c=' . rawurlencode($code);
}

function sl_short_url_variants($code) {
    $out = array();
    foreach (sl_link_styles_allowed() as $st) { $out[$st] = sl_short_url($code, $st); }
    return $out;
}

/** 从任意形式的短链或纯短码中提取短码 */
function sl_code_from_any($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') { return ''; }
    if (strpos($raw, '://') === false && strpos($raw, '/') === false && strpos($raw, '?') === false) {
        return sl_valid_code($raw) ? $raw : '';
    }
    $p = @parse_url($raw);
    if (!$p) { return ''; }
    if (!empty($p['query'])) {
        $q = array();
        parse_str($p['query'], $q);
        foreach (array('c', 'g', 'code') as $k) {
            if (isset($q[$k]) && sl_valid_code($q[$k])) { return $q[$k]; }
        }
    }
    if (!empty($p['path'])) {
        $base = basename($p['path']);
        if (sl_valid_code($base)) { return $base; }
    }
    return '';
}

function sl_redirect($url, $code = 302) {
    if (!headers_sent()) {
        header('Location: ' . $url, true, (int)$code);
    } else {
        echo '<script type="text/javascript">window.location.href=' . sl_json($url) . ';</script>';
        echo '<noscript><meta http-equiv="refresh" content="0;url=' . sl_h($url) . '" /></noscript>';
    }
    exit;
}

function sl_status_header($code) {
    $texts = array(
        200 => 'OK', 204 => 'No Content', 301 => 'Moved Permanently', 302 => 'Found',
        400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found',
        405 => 'Method Not Allowed', 409 => 'Conflict', 410 => 'Gone', 429 => 'Too Many Requests',
        500 => 'Internal Server Error', 503 => 'Service Unavailable'
    );
    if (!headers_sent()) {
        $text = isset($texts[$code]) ? $texts[$code] : 'OK';
        $proto = isset($_SERVER['SERVER_PROTOCOL']) ? $_SERVER['SERVER_PROTOCOL'] : 'HTTP/1.1';
        header($proto . ' ' . (int)$code . ' ' . $text, true, (int)$code);
    }
}

function sl_client_ip() {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? trim((string)$_SERVER['REMOTE_ADDR']) : '';
    if ($ip === '' || !preg_match('/^[0-9a-fA-F\.\:]{3,64}$/', $ip)) { return '0.0.0.0'; }
    return $ip;
}

function sl_user_agent() {
    return isset($_SERVER['HTTP_USER_AGENT']) ? sl_strim((string)$_SERVER['HTTP_USER_AGENT'], 255, '') : '';
}

function sl_referer() {
    return isset($_SERVER['HTTP_REFERER']) ? sl_strim((string)$_SERVER['HTTP_REFERER'], 255, '') : '';
}

/* ---------------- Cookie ---------------- */

function sl_cookie_path() {
    $base = sl_detect_base_path();
    return $base === '' ? '/' : $base . '/';
}

function sl_setcookie($name, $value, $expire = 0, $httponly = true) {
    if (headers_sent()) { return false; }
    $secure = sl_is_https();
    return setcookie($name, $value, $expire, sl_cookie_path(), '', $secure, $httponly);
}

function sl_getcookie($name) {
    return isset($_COOKIE[$name]) ? $_COOKIE[$name] : null;
}

function sl_delcookie($name) {
    return sl_setcookie($name, '', time() - 3600);
}

/* ---------------- CSRF ---------------- */

function sl_csrf_token() {
    $t = sl_getcookie('sl_csrf');
    if (!$t || !preg_match('/^[a-f0-9]{32}$/', $t)) {
        $t = sl_random_hex(16);
        sl_setcookie('sl_csrf', $t, 0);
    }
    return $t;
}

function sl_csrf_check() {
    $posted = isset($_POST['_token']) ? (string)$_POST['_token'] : '';
    $cookie = sl_getcookie('sl_csrf');
    if (!$cookie || $posted === '') { return false; }
    return sl_hash_equals($cookie, $posted);
}

function sl_csrf_field() {
    return '<input type="hidden" name="_token" value="' . sl_h(sl_csrf_token()) . '" />';
}

/* ---------------- 输入校验 ---------------- */

function sl_valid_url($url) {
    $url = trim((string)$url);
    if ($url === '' || strlen($url) > 2048) { return false; }
    if (preg_match('/[\x00-\x1F\x7F]/', $url)) { return false; }
    if (strpos($url, '//') === 0) { return false; }
    $p = @parse_url($url);
    if (!$p || empty($p['scheme']) || empty($p['host'])) { return false; }
    $scheme = strtolower($p['scheme']);
    if ($scheme !== 'http' && $scheme !== 'https') { return false; }
    if (!empty($p['user']) || !empty($p['pass'])) { return false; }
    if (isset($p['port']) && ($p['port'] < 1 || $p['port'] > 65535)) { return false; }
    if (!preg_match('/^[A-Za-z0-9\-\.\_\~\:\/\%\#\?\[\]\@\!\$\&\'\(\)\*\+\,\;\=]+$/', $url)) {
        // 允许中文等已编码字符；此处仅拦截明显非法控制字符，故放行常见 URL 字符
    }
    $host = $p['host'];
    if (!preg_match('/^[A-Za-z0-9\.\-]{1,253}$/', $host)) { return false; }
    return true;
}

function sl_valid_code($code) {
    return (bool)preg_match('/^[A-Za-z0-9_-]{1,190}$/', (string)$code);
}

function sl_valid_email($email) {
    $email = trim((string)$email);
    if ($email === '') { return true; }
    return (bool)filter_var($email, FILTER_VALIDATE_EMAIL);
}

function sl_ip_is_private($ip) {
    $ip = (string)$ip;
    if (strpos($ip, ':') !== false) {
        if (preg_match('/^::1$/', $ip)) { return true; }
        if (preg_match('/^(fc|fd)[0-9a-f]{2}:/i', $ip)) { return true; }
        if (preg_match('/^fe[89ab][0-9a-f]:/i', $ip)) { return true; }
        return false;
    }
    $parts = explode('.', $ip);
    if (count($parts) != 4) { return true; }
    $a = (int)$parts[0]; $b = (int)$parts[1];
    if ($a === 10 || $a === 127 || $a === 0) { return true; }
    if ($a === 169 && $b === 254) { return true; }
    if ($a === 172 && $b >= 16 && $b <= 31) { return true; }
    if ($a === 192 && $b === 168) { return true; }
    if ($a === 100 && $b >= 64 && $b <= 127) { return true; }
    if ($a === 192 && $b === 0) { return true; }
    if ($a === 198 && ($b === 18 || $b === 19)) { return true; }
    return false;
}

function sl_host_is_private($host) {
    $host = strtolower((string)$host);
    if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') { return true; }
    if (preg_match('/^[0-9\.]+$/', $host)) { return sl_ip_is_private($host); }
    return false;
}

/* ---------------- 目录与文件 ---------------- */

function sl_mkdir($path) {
    if (is_dir($path)) { return true; }
    if (@mkdir($path, 0755, true)) { return true; }
    if (@mkdir($path, 0777)) { return true; }
    return is_dir($path);
}

function sl_rmdir_recursive($path) {
    if (!is_dir($path)) { return @unlink($path); }
    $dh = @opendir($path);
    if (!$dh) { return false; }
    while (($f = readdir($dh)) !== false) {
        if ($f === '.' || $f === '..') { continue; }
        $p = $path . '/' . $f;
        if (is_dir($p)) { sl_rmdir_recursive($p); } else { @unlink($p); }
    }
    closedir($dh);
    return @rmdir($path);
}

function sl_write_file($file, $content) {
    $tmp = $file . '.tmp' . sl_random_str(6);
    if (@file_put_contents($tmp, $content) === false) { return false; }
    if (@rename($tmp, $file)) { return true; }
    // Windows 下 rename 覆盖可能失败
    if (@file_exists($file)) { @unlink($file); }
    if (@rename($tmp, $file)) { return true; }
    @unlink($tmp);
    return @file_put_contents($file, $content) !== false;
}

function sl_format_size($bytes) {
    $bytes = (float)$bytes;
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    $i = 0;
    while ($bytes >= 1024 && $i < 4) { $bytes /= 1024; $i++; }
    return round($bytes, 2) . ' ' . $units[$i];
}

function sl_dir_writable($path) {
    if (!file_exists($path)) {
        $parent = dirname($path);
        return is_dir($parent) && is_writable($parent);
    }
    return is_dir($path) ? is_writable($path) : is_writable($path);
}

/* ---------------- 限流（文件实现，独立于存储模式） ---------------- */

function sl_data_dir() {
    if (isset($GLOBALS['SL_DATA_DIR']) && $GLOBALS['SL_DATA_DIR']) {
        return $GLOBALS['SL_DATA_DIR'];
    }
    return SL_ROOT . '/data';
}

function sl_rate_file($name) {
    $dir = sl_data_dir() . '/rl';
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    return $dir . '/' . md5($name) . '.php';
}

function sl_rate_read($name) {
    $file = sl_rate_file($name);
    if (!file_exists($file)) { return array(); }
    $raw = @file_get_contents($file);
    if ($raw === false) { return array(); }
    $raw = preg_replace('/^<\?php exit; \?>\s*/', '', $raw);
    $data = json_decode($raw, true);
    if (!is_array($data)) { return array(); }
    return $data;
}

function sl_rate_write($name, $data) {
    $file = sl_rate_file($name);
    @file_put_contents($file, "<?php exit; ?>\n" . json_encode($data), LOCK_EX);
}

/**
 * 限流检查
 * @return array ok / remaining / reset
 */
function sl_rate_limit($name, $max, $window) {
    $max = (int)$max; $window = (int)$window;
    if ($max <= 0 || $window <= 0) { return array('ok' => true, 'remaining' => 9999, 'reset' => 0); }
    $now = time();
    $data = sl_rate_read($name);
    $keep = array();
    $count = 0;
    foreach ($data as $t) {
        $t = (int)$t;
        if ($t > $now - $window) { $keep[] = $t; $count++; }
    }
    if ($count >= $max) {
        $oldest = $count ? min($keep) : $now;
        return array('ok' => false, 'remaining' => 0, 'reset' => $oldest + $window - $now);
    }
    $keep[] = $now;
    sl_rate_write($name, $keep);
    return array('ok' => true, 'remaining' => $max - $count - 1, 'reset' => $window);
}

function sl_rate_clear($name) {
    $file = sl_rate_file($name);
    if (file_exists($file)) { @unlink($file); }
}

function sl_rate_count($name, $window) {
    $now = time();
    $data = sl_rate_read($name);
    $count = 0;
    foreach ($data as $t) { if ((int)$t > $now - $window) { $count++; } }
    return $count;
}

/* ---------------- 邮件（轻量 SMTP，无需扩展） ---------------- */

function sl_mail_encode($s) {
    $s = (string)$s;
    if (function_exists('mb_encode_mimeheader')) {
        return mb_encode_mimeheader($s, 'UTF-8', 'B', "\r\n");
    }
    return '=?UTF-8?B?' . base64_encode($s) . '?=';
}

function sl_smtp_send($cfg, $to, $subject, $body, &$error = '') {
    $host = isset($cfg['host']) ? trim($cfg['host']) : '';
    $port = isset($cfg['port']) ? (int)$cfg['port'] : 587;
    $user = isset($cfg['username']) ? $cfg['username'] : '';
    $pass = isset($cfg['password']) ? $cfg['password'] : '';
    $enc = isset($cfg['encryption']) ? strtolower($cfg['encryption']) : 'tls';
    $from = isset($cfg['from_address']) ? $cfg['from_address'] : '';
    $fromName = isset($cfg['from_name']) ? $cfg['from_name'] : '';

    if ($host === '' || $from === '') { $error = 'SMTP 未配置'; return false; }
    if (!sl_valid_email($to)) { $error = '收件邮箱格式错误'; return false; }
    if (!function_exists('fsockopen')) { $error = '主机禁用了 fsockopen，无法发信'; return false; }

    $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $ctx = stream_context_create(array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true)));
    $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        $fp = @fsockopen(($enc === 'ssl' ? 'ssl://' : '') . $host, $port, $errno, $errstr, 15);
    }
    if (!$fp) { $error = '连接 SMTP 失败：' . $errstr . ' (' . $errno . ')'; return false; }

    $read = function() use ($fp) {
        $data = '';
        while ($line = fgets($fp, 515)) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') { break; }
        }
        return $data;
    };
    // PHP 5.3 支持闭包，但避免依赖 $this
    $cmd = function($c) use ($fp, $read, &$error) {
        fwrite($fp, $c . "\r\n");
        $resp = $read();
        $code = (int)substr($resp, 0, 3);
        if ($code >= 400) { $error = 'SMTP 错误：' . trim($resp); return false; }
        return $resp;
    };

    $banner = $read();
    if ((int)substr($banner, 0, 3) !== 220) { $error = 'SMTP 未就绪：' . trim($banner); fclose($fp); return false; }
    $ehloHost = sl_host();
    if (!$cmd('EHLO ' . $ehloHost)) { $cmd('HELO ' . $ehloHost); }

    if ($enc === 'tls') {
        if (!$cmd('STARTTLS')) { fclose($fp); return false; }
        if (!function_exists('stream_socket_enable_crypto') || !@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $error = 'STARTTLS 加密失败'; fclose($fp); return false;
        }
        if (!$cmd('EHLO ' . $ehloHost)) { fclose($fp); return false; }
    }

    if ($user !== '') {
        if (!$cmd('AUTH LOGIN')) { fclose($fp); return false; }
        if (!$cmd(base64_encode($user))) { fclose($fp); return false; }
        if (!$cmd(base64_encode($pass))) { fclose($fp); return false; }
    }
    if (!$cmd('MAIL FROM:<' . $from . '>')) { fclose($fp); return false; }
    if (!$cmd('RCPT TO:<' . $to . '>')) { fclose($fp); return false; }
    if (!$cmd('DATA')) { fclose($fp); return false; }

    $headers = 'From: ' . sl_mail_encode($fromName) . ' <' . $from . ">\r\n"
        . 'To: <' . $to . ">\r\n"
        . 'Subject: ' . sl_mail_encode($subject) . "\r\n"
        . "MIME-Version: 1.0\r\n"
        . "Content-Type: text/html; charset=UTF-8\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . 'Date: ' . date('r') . "\r\n"
        . 'Message-ID: <' . sl_random_hex(8) . '@' . sl_host() . ">\r\n";

    $data = $headers . "\r\n" . chunk_split(base64_encode($body), 76, "\r\n");
    fwrite($fp, $data . ".\r\n");
    $resp = $read();
    if ((int)substr($resp, 0, 3) !== 250) { $error = '发送失败：' . trim($resp); fclose($fp); return false; }
    $cmd('QUIT');
    fclose($fp);
    return true;
}

/* ---------------- 多邮箱轮询发信 ---------------- */

/**
 * 汇总所有可用发信账号：主账号（smtp_config 表）+ 备用账号（smtp_accounts JSON）
 */
function sl_smtp_pool() {
    $pool = array();
    $primary = sl_store()->get('smtp_config', 1);
    if ($primary && !empty($primary['enabled']) && !empty($primary['host']) && !empty($primary['from_address'])) {
        $pool[] = $primary;
    }
    $raw = (string)sl_store()->getConfig('smtp_accounts', '');
    if (trim($raw) !== '') {
        $list = json_decode($raw, true);
        if (is_array($list)) {
            foreach ($list as $a) {
                if (!is_array($a)) { continue; }
                if (empty($a['enabled'])) { continue; }
                if (empty($a['host']) || empty($a['from_address'])) { continue; }
                $pool[] = $a;
            }
        }
    }
    return $pool;
}

/**
 * 邮件正文强制附带当前站点域名
 */
function sl_mail_body($body) {
    $body = (string)$body;
    if (sl_store()->getConfig('email_force_domain', '1') !== '1') { return $body; }
    $site = sl_site_url();
    $host = sl_host();
    $name = sl_store()->getConfig('site_name', 'Linklet');
    $footer = '<hr style="border:0;border-top:1px solid #e3e8ef;margin:18px 0 10px" />'
        . '<p style="color:#6b7280;font-size:12px;line-height:1.8">'
        . '本邮件由 <strong>' . sl_h($name) . '</strong> 自动发送<br />'
        . '站点域名：' . sl_h($host) . '<br />'
        . '站点地址：<a href="' . sl_h($site) . '">' . sl_h($site) . '</a><br />'
        . '发送时间：' . sl_h(sl_now())
        . '</p>';
    return $body . $footer;
}

/**
 * 轮询发信：逐个账号尝试，超限或失败自动切换下一个
 */
function sl_mail_send($to, $subject, $body, &$error = '', &$usedFrom = '') {
    $error = '';
    $usedFrom = '';
    $pool = sl_smtp_pool();
    if (count($pool) === 0) { $error = '未配置可用的发信邮箱'; return false; }
    if (!sl_valid_email($to)) { $error = '收件邮箱格式错误'; return false; }

    $daily = (int)sl_store()->getConfig('smtp_daily_limit', 0);
    $rotate = sl_store()->getConfig('smtp_rotate', '1') === '1';
    $body = sl_mail_body($body);

    // 轮询起点：按已发送次数偏移，避免总是用第一个
    $start = 0;
    if ($rotate && count($pool) > 1) {
        $seq = (int)sl_store()->getConfig('smtp_cursor', 0);
        $start = $seq % count($pool);
        sl_store()->setConfig('smtp_cursor', (string)(($seq + 1) % 1000000));
    }

    $tried = 0;
    $errors = array();
    for ($i = 0; $i < count($pool); $i++) {
        $idx = ($start + $i) % count($pool);
        $acct = $pool[$idx];
        $tag = 'smtp_' . md5((isset($acct['host']) ? $acct['host'] : '') . '|' . (isset($acct['from_address']) ? $acct['from_address'] : ''));
        if ($daily > 0) {
            $rl = sl_rate_limit($tag, $daily, 86400);
            if (!$rl['ok']) { $errors[] = $acct['from_address'] . '：今日额度已用完'; continue; }
        }
        $err = '';
        $tried++;
        if (sl_smtp_send($acct, $to, $subject, $body, $err)) {
            $usedFrom = isset($acct['from_address']) ? $acct['from_address'] : '';
            return true;
        }
        $errors[] = (isset($acct['from_address']) ? $acct['from_address'] : '账号' . ($idx + 1)) . '：' . $err;
        if (!$rotate) { break; }
    }
    if ($tried === 0) { $error = '所有发信邮箱今日额度均已用完'; }
    else { $error = implode('；', $errors); }
    return false;
}

/* ---------------- 其他 ---------------- */

function sl_money_none($v) { return $v; }

function sl_array_get($arr, $key, $default = null) {
    return (is_array($arr) && array_key_exists($key, $arr)) ? $arr[$key] : $default;
}

function sl_post($key, $default = '') {
    return isset($_POST[$key]) ? $_POST[$key] : $default;
}

function sl_get($key, $default = '') {
    return isset($_GET[$key]) ? $_GET[$key] : $default;
}

function sl_int($v) {
    return (int)$v;
}

function sl_bool($v) {
    if ($v === true || $v === 1 || $v === '1' || $v === 'on' || $v === 'true' || $v === 'yes') { return 1; }
    return 0;
}

function sl_header_security() {
    if (headers_sent()) { return; }
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: no-referrer-when-downgrade');
    header('X-XSS-Protection: 1; mode=block');
}

function sl_log_file($name, $line) {
    $dir = sl_data_dir() . '/logs';
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    $file = $dir . '/' . preg_replace('/[^a-z0-9_\-]/i', '', $name) . '.log';
    if (file_exists($file) && filesize($file) > 1048576) { @rename($file, $file . '.1'); }
    @file_put_contents($file, '[' . sl_now() . '] ' . $line . "\n", FILE_APPEND);
}

function sl_parse_bool($v) { return $v ? 1 : 0; }

function sl_current_script() {
    return isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '';
}

function sl_self_url() {
    return sl_current_origin() . (isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/');
}
