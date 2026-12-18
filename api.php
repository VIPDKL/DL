<?php
/**
 * Linklet API
 * 所有响应均为 JSON；任何 PHP 提示/警告都不会混入输出。
 */
define('SL_ROOT', dirname(__FILE__));
define('SL_DEBUG', false);
require_once SL_ROOT . '/core/bootstrap.php';
require_once SL_ROOT . '/core/links.php';

@ini_set('display_errors', '0');
while (ob_get_level() > 0) { @ob_end_clean(); }
ob_start();

sl_json_header();
if (!headers_sent()) {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Cache-Control: no-store');
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    ob_end_clean();
    sl_status_header(204);
    exit;
}

function sl_api_out($data, $status = 200) {
    while (ob_get_level() > 0) { @ob_end_clean(); }
    sl_status_header($status);
    if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }
    echo sl_json($data);
    exit;
}

function sl_api_error($message, $status = 400, $code = '') {
    $out = array('ok' => false, 'error' => $message);
    if ($code !== '') { $out['code'] = $code; }
    $out['server_time'] = sl_now();
    $out['timestamp'] = time();
    sl_api_out($out, $status);
}

/** 支持 GET / POST / JSON body，方便各语言客户端 */
function sl_api_param($name, $default = null) {
    if (isset($_POST[$name])) { return $_POST[$name]; }
    if (isset($_GET[$name])) { return $_GET[$name]; }
    static $json = null;
    if ($json === null) {
        $json = array();
        $ctype = isset($_SERVER['CONTENT_TYPE']) ? strtolower($_SERVER['CONTENT_TYPE']) : '';
        if (strpos($ctype, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            if ($raw) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) { $json = $decoded; }
            }
        }
    }
    return array_key_exists($name, $json) ? $json[$name] : $default;
}

function sl_api_code_from_request() {
    foreach (array('code', 'short_url', 'url') as $k) {
        $v = sl_api_param($k, '');
        if (!is_string($v)) { continue; }
        $v = trim($v);
        if ($v === '') { continue; }
        if ($k === 'url' && (strpos($v, '://') !== false || strpos($v, '?') !== false)) { continue; }
        $got = sl_code_from_any($v);
        if ($got !== '') { return $got; }
    }
    return '';
}

/* ---------------- 返回字段自选 ---------------- */

function sl_api_field_catalog() {
    return array(
        'code', 'short_url', 'style', 'urls', 'long_url',
        'visits', 'visit_count', 'visited', 'max_visits', 'status',
        'expire_at', 'created_at', 'last_visit_at', 'updated_at',
        'has_password', 'redirect_mode', 'note', 'last_ip'
    );
}

function sl_api_requested_fields($keyRow) {
    if (sl_store()->getConfig('api_allow_fields', '1') !== '1') { return null; }
    if (isset($keyRow['allow_fields']) && (string)$keyRow['allow_fields'] === '0') { return null; }
    $raw = trim((string)sl_api_param('fields', ''));
    if ($raw === '') { $raw = trim((string)sl_store()->getConfig('api_fields_default', '')); }
    if ($raw === '' || strtolower($raw) === 'all' || $raw === '*') { return null; }
    $catalog = sl_api_field_catalog();
    $out = array();
    foreach (preg_split('/[,\s|]+/', $raw) as $f) {
        $f = strtolower(trim($f));
        if ($f !== '' && in_array($f, $catalog, true) && !in_array($f, $out, true)) { $out[] = $f; }
    }
    return count($out) ? $out : null;
}

function sl_api_shape($payload, $fields) {
    if ($fields === null) { return $payload; }
    $out = array();
    foreach ($fields as $f) { if (array_key_exists($f, $payload)) { $out[$f] = $payload[$f]; } }
    return $out;
}

function sl_api_link_payload($link, $keyRow = null, $style = '') {
    $state = sl_link_state($link, false);
    if ($style === '' || !sl_link_style_valid($style)) { $style = sl_link_style_default(); }
    $variants = array();
    foreach (sl_link_styles_allowed() as $st) { $variants[$st] = sl_short_url($link['short_code'], $st); }
    return array(
        'code' => $link['short_code'],
        'short_url' => sl_short_url($link['short_code'], $style),
        'style' => $style,
        'urls' => $variants,
        'long_url' => isset($link['long_url']) ? $link['long_url'] : '',
        'visits' => isset($link['visits']) ? (int)$link['visits'] : 0,
        'visit_count' => isset($link['visits']) ? (int)$link['visits'] : 0,
        'visited' => (isset($link['visits']) && (int)$link['visits'] > 0),
        'max_visits' => isset($link['max_visits']) ? (int)$link['max_visits'] : 0,
        'status' => $state['state'],
        'expire_at' => isset($link['expire_at']) ? $link['expire_at'] : null,
        'created_at' => isset($link['created_at']) ? $link['created_at'] : null,
        'last_visit_at' => isset($link['last_visit_at']) ? $link['last_visit_at'] : null,
        'updated_at' => isset($link['updated_at']) ? $link['updated_at'] : null,
        'has_password' => !empty($link['password']),
        'redirect_mode' => isset($link['redirect_mode']) ? (int)$link['redirect_mode'] : 0,
        'note' => isset($link['note']) ? $link['note'] : '',
        'last_ip' => isset($link['last_ip']) ? $link['last_ip'] : ''
    );
}

function sl_api_basic_keys() {
    return array('code', 'short_url', 'style', 'visits', 'visit_count', 'visited', 'max_visits', 'status', 'expire_at', 'created_at', 'last_visit_at');
}

function sl_api_link_out($link, $keyRow, $extra = array(), $style = '') {
    $full = sl_api_link_payload($link, $keyRow, $style);
    $fields = sl_api_requested_fields($keyRow);
    if ($fields === null) {
        $keep = sl_api_basic_keys();
        foreach ($extra as $e) { $keep[] = $e; }
        $fields = $keep;
    }
    return sl_api_shape($full, $fields);
}

function sl_api_owned($link, $keyRow) {
    if (!$link) { return false; }
    if (isset($link['created_by_key_id']) && (string)$link['created_by_key_id'] !== '') {
        return ((int)$link['created_by_key_id'] === (int)$keyRow['id']);
    }
    return false;
}

function sl_api_key_styles($keyRow) {
    $global = sl_link_styles_allowed();
    $raw = isset($keyRow['allowed_styles']) ? trim((string)$keyRow['allowed_styles']) : '';
    if ($raw === '') { return $global; }
    $out = array();
    foreach (explode(',', $raw) as $v) {
        $v = trim($v);
        if (sl_link_style_valid($v) && in_array($v, $global, true) && !in_array($v, $out, true)) { $out[] = $v; }
    }
    return count($out) ? $out : $global;
}

/* ---------------- 免签名：服务器对时 ---------------- */

$action = trim((string)sl_api_param('action', 'create'));
if ($action === '') { $action = 'create'; }

if ($action === 'time' || $action === 'ping') {
    if (sl_store()->getConfig('api_allow_time', '1') !== '1') { sl_api_error('Time API disabled', 403, 'time_disabled'); }
    sl_api_out(array(
        'ok' => true,
        'timestamp' => time(),
        'timestamp_ms' => (int)round(microtime(true) * 1000),
        'server_time' => sl_now(),
        'timezone' => (string)sl_store()->getConfig('timezone', 'Asia/Shanghai'),
        'tolerance' => (int)sl_store()->getConfig('api_sign_tolerance', 300),
        'sign_formula' => 'md5(api_key + timestamp + secret_key + api_salt)'
    ));
}

$apiKey = trim((string)sl_api_param('api_key', ''));
$tsRaw = trim((string)sl_api_param('timestamp', ''));
$sign = strtolower(trim((string)sl_api_param('sign', '')));

if ($apiKey === '' || $tsRaw === '' || $sign === '') {
    sl_api_error('Missing required parameters: api_key, timestamp, sign', 400, 'missing_params');
}
if (!preg_match('/^\d{1,16}$/', $tsRaw)) {
    sl_api_error('timestamp must be a numeric Unix timestamp', 400, 'timestamp_format');
}

// 秒级 / 毫秒级都接受，签名按客户端原样字符串计算
$timestamp = (int)$tsRaw;
$tsSeconds = (strlen($tsRaw) >= 13) ? (int)floor($timestamp / 1000) : $timestamp;
if ($tsSeconds <= 0) { sl_api_error('Invalid timestamp', 400, 'timestamp_format'); }

$keyRow = sl_store()->findOne('api_keys', array('api_key' => $apiKey));
if (!$keyRow) { sl_api_error('Invalid API key', 403, 'invalid_key'); }

if (sl_store()->getConfig('api_enabled', '1') !== '1') {
    sl_api_error('API is disabled', 403, 'api_disabled');
}

if (empty($keyRow['is_active'])) {
    $banExpire = !empty($keyRow['ban_expire']) ? strtotime($keyRow['ban_expire']) : 0;
    if ($banExpire && $banExpire > time()) {
        sl_api_error('API key banned until ' . $keyRow['ban_expire'] . '. Reason: ' . $keyRow['ban_reason'], 403, 'key_banned');
    } elseif ($banExpire && $banExpire <= time()) {
        sl_store()->update('api_keys', $keyRow['id'], array('is_active' => 1, 'ban_reason' => null, 'ban_expire' => null));
        $keyRow['is_active'] = 1;
    } else {
        sl_api_error('API key is disabled. Reason: ' . $keyRow['ban_reason'], 403, 'key_disabled');
    }
}

if (!empty($keyRow['expire_at']) && strtotime($keyRow['expire_at']) < time()) {
    sl_api_error('API key expired at ' . $keyRow['expire_at'], 403, 'key_expired');
}

$salt = isset($GLOBALS['SL_CFG']['api_salt']) ? $GLOBALS['SL_CFG']['api_salt'] : '';
$expected = md5($apiKey . $tsRaw . $keyRow['secret_key'] . $salt);
if (!sl_hash_equals($expected, $sign)) {
    sl_api_error('Invalid signature', 403, 'invalid_sign');
}

// 容差按秒计算（旧版误按分钟，已修正）
$tolerance = (int)sl_store()->getConfig('api_sign_tolerance', 300);
if ($tolerance < 0) { $tolerance = 300; }
$diff = abs(time() - $tsSeconds);
if ($tolerance > 0 && $diff > $tolerance) {
    sl_api_out(array(
        'ok' => false,
        'error' => 'Timestamp out of allowed range (+/-' . $tolerance . 's)',
        'code' => 'timestamp_invalid',
        'server_time' => sl_now(),
        'timestamp' => time(),
        'client_timestamp' => $tsSeconds,
        'diff_seconds' => $diff,
        'tolerance' => $tolerance,
        'hint' => 'Call action=time to sync your clock, then retry.'
    ), 403);
}

// 来源域名白名单
if (!empty($keyRow['domain_whitelist'])) {
    $origin = '';
    $d = sl_api_param('domain', '');
    if (!empty($d)) {
        $origin = strtolower(trim((string)$d));
    } elseif (!empty($_SERVER['HTTP_REFERER'])) {
        $p = @parse_url($_SERVER['HTTP_REFERER']);
        $origin = isset($p['host']) ? strtolower($p['host']) : '';
    }
    if ($origin === '') { sl_api_error('Unable to determine request origin domain', 403, 'origin_unknown'); }
    if (!sl_domain_list_match($origin, $keyRow['domain_whitelist'])) { sl_api_error('Request domain not allowed', 403, 'origin_denied'); }
}

/* ---------------- check ---------------- */
if ($action === 'check') {
    $code = sl_api_code_from_request();
    if ($code === '' || !sl_valid_code($code)) {
        sl_api_out(array('ok' => false, 'available' => false, 'exists' => false, 'reason' => 'Invalid format', 'client_ip' => sl_client_ip(), 'server_time' => sl_now()), 400);
    }
    if (sl_is_reserved_code($code)) {
        sl_api_out(array('ok' => true, 'available' => false, 'exists' => false, 'reason' => 'Reserved code', 'code' => $code, 'client_ip' => sl_client_ip(), 'server_time' => sl_now()), 409);
    }
    $existing = sl_store()->findOne('short_links', array('short_code' => $code));
    $available = $existing ? false : true;
    $httpCode = null;
    $pingMs = null;
    $probe = (string)sl_api_param('url', '');
    if ($probe !== '' && sl_valid_url($probe) && sl_store()->getConfig('api_allow_ping', '0') === '1') {
        if (!sl_target_blocked($probe) && function_exists('curl_init')) {
            $ch = curl_init($probe);
            curl_setopt($ch, CURLOPT_NOBODY, true);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 8);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
            $start = microtime(true);
            @curl_exec($ch);
            $pingMs = round((microtime(true) - $start) * 1000, 2);
            $httpCode = (int)@curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }
    }
    $out = array(
        'ok' => true,
        'available' => $available,
        'exists' => $existing ? true : false,
        'reason' => $available ? null : 'Code already in use',
        'code' => $code,
        'visit_count' => $existing ? (int)$existing['visits'] : null,
        'visited' => $existing ? ((int)$existing['visits'] > 0) : null,
        'client_ip' => sl_client_ip(),
        'server_time' => sl_now(),
        'http_code' => $httpCode,
        'ping_ms' => $pingMs
    );
    $fields = sl_api_requested_fields($keyRow);
    if ($fields !== null) {
        $keep = array('ok', 'available', 'exists', 'reason');
        foreach ($fields as $f) { $keep[] = $f; }
        $filtered = array();
        foreach ($keep as $k) { if (array_key_exists($k, $out)) { $filtered[$k] = $out[$k]; } }
        $out = $filtered;
    }
    sl_api_out($out, $available ? 200 : 409);
}

/* ---------------- stats / visits / info ---------------- */
if ($action === 'stats' || $action === 'visits' || $action === 'info') {
    if (sl_store()->getConfig('api_allow_stats', '1') !== '1') { sl_api_error('Stats API disabled', 403, 'stats_disabled'); }
    $code = sl_api_code_from_request();
    if ($code === '') { sl_api_error('code or short_url required', 400, 'code_required'); }
    $link = sl_get_link_by_code($code);
    if (!$link || !sl_api_owned($link, $keyRow)) { sl_api_error('Link not found', 404, 'not_found'); }
    $extra = array();
    if ($action === 'info') { $extra = array('long_url', 'has_password', 'redirect_mode', 'note', 'last_ip', 'urls', 'updated_at'); }
    sl_api_out(sl_api_link_out($link, $keyRow, $extra));
}

/* ---------------- list ---------------- */
if ($action === 'list') {
    if (sl_store()->getConfig('api_allow_list', '1') !== '1') { sl_api_error('List API disabled', 403, 'list_disabled'); }
    $limit = (int)sl_api_param('limit', (int)sl_store()->getConfig('api_list_limit', 50));
    if ($limit < 1) { $limit = 20; }
    if ($limit > 200) { $limit = 200; }
    $offset = max(0, (int)sl_api_param('offset', 0));
    $rows = sl_store()->all('short_links', array('created_by_key_id' => (int)$keyRow['id']), 'id DESC', $limit, $offset);
    $out = array();
    foreach ($rows as $r) { $out[] = sl_api_link_out($r, $keyRow, array('long_url')); }
    sl_api_out(array('ok' => true, 'count' => count($out), 'limit' => $limit, 'offset' => $offset, 'links' => $out));
}

/* ---------------- update ---------------- */
if ($action === 'update') {
    if (sl_store()->getConfig('api_allow_update', '1') !== '1') { sl_api_error('Update API disabled', 403, 'update_disabled'); }
    $code = sl_api_code_from_request();
    if ($code === '') { sl_api_error('code or short_url required', 400, 'code_required'); }
    $link = sl_get_link_by_code($code);
    if (!$link || !sl_api_owned($link, $keyRow)) { sl_api_error('Link not found', 404, 'not_found'); }
    $data = array();

    $newUrl = sl_api_param('url', null);
    if ($newUrl !== null && trim((string)$newUrl) !== '') {
        $newUrl = trim((string)$newUrl);
        if (!sl_valid_url($newUrl)) { sl_api_error('Invalid URL', 400, 'invalid_url'); }
        if (sl_target_blocked($newUrl)) { sl_api_error('Target URL is not allowed', 400, 'target_denied'); }
        $data['long_url'] = $newUrl;
    }
    $mv = sl_api_param('max_visits', null);
    if ($mv !== null) { $data['max_visits'] = max(0, (int)$mv); }

    $em = sl_api_param('expire_min', null);
    $ea = sl_api_param('expire_at', null);
    if ($em !== null) {
        $m = max(0, (int)$em);
        $data['expire_at'] = $m > 0 ? date('Y-m-d H:i:s', time() + $m * 60) : null;
    } elseif ($ea !== null) {
        $ea = trim((string)$ea);
        if ($ea !== '' && strtotime($ea) === false) { sl_api_error('Invalid expire_at', 400, 'expire_invalid'); }
        $data['expire_at'] = $ea !== '' ? date('Y-m-d H:i:s', strtotime($ea)) : null;
    }
    $pwd = sl_api_param('password', null);
    if ($pwd !== null) {
        $pwd = (string)$pwd;
        if ($pwd !== '' && empty($keyRow['allow_set_pwd'])) { sl_api_error('Password not allowed for this key', 403, 'password_denied'); }
        $data['password'] = $pwd !== '' ? sl_pw_hash($pwd) : '';
    }
    $note = sl_api_param('note', null);
    if ($note !== null) { $data['note'] = sl_strim((string)$note, 255, ''); }
    $status = sl_api_param('status', null);
    if ($status !== null) { $data['status'] = ((int)$status === 1 || $status === '1' || $status === true) ? 1 : 0; }

    $rm = sl_api_param('redirect_mode', null);
    if ($rm !== null) {
        $m = (int)$rm;
        if ($m < 0 || $m > 4) { sl_api_error('Invalid redirect mode', 400, 'redirect_mode_invalid'); }
        if ($m !== 0) {
            $allowed = array();
            foreach (explode(',', (string)$keyRow['allowed_redirect_modes']) as $v) { if (preg_match('/^[0-9]$/', trim($v))) { $allowed[] = (int)trim($v); } }
            if (!in_array($m, $allowed, true)) { sl_api_error('Redirect mode not allowed for this key', 403, 'redirect_mode_denied'); }
        }
        $data['redirect_mode'] = $m;
        $rc = sl_api_param('redirect_content', null);
        if ($rc !== null) { $data['redirect_content'] = (string)$rc; }
    }
    if (count($data) === 0) { sl_api_error('No fields to update', 400, 'nothing_to_update'); }
    $data['updated_at'] = sl_now();
    sl_store()->update('short_links', $link['id'], $data);
    $fresh = sl_store()->get('short_links', $link['id']);
    sl_api_out(sl_api_link_out($fresh, $keyRow, array('long_url', 'note', 'updated_at')));
}

/* ---------------- delete ---------------- */
if ($action === 'delete') {
    if (sl_store()->getConfig('api_allow_delete', '1') !== '1') { sl_api_error('Delete API disabled', 403, 'delete_disabled'); }
    $code = sl_api_code_from_request();
    if ($code === '') { sl_api_error('code or short_url required', 400, 'code_required'); }
    $link = sl_get_link_by_code($code);
    if (!$link || !sl_api_owned($link, $keyRow)) { sl_api_error('Link not found', 404, 'not_found'); }
    sl_store()->delete('short_links', $link['id']);
    sl_api_out(array('ok' => true, 'deleted' => true, 'code' => $code));
}

/* ---------------- styles：查询本密钥可用形式 ---------------- */
if ($action === 'styles') {
    $list = array();
    foreach (sl_api_key_styles($keyRow) as $st) { $list[] = array('style' => $st, 'pattern' => sl_short_url('CODE', $st)); }
    sl_api_out(array('ok' => true, 'default' => sl_link_style_default(), 'styles' => $list));
}

if ($action !== 'create') { sl_api_error('Unknown action', 400, 'unknown_action'); }

/* ---------------- create ---------------- */
$rate = (int)sl_store()->getConfig('api_create_rate', 120);
if ($rate > 0) {
    $rl = sl_rate_limit('api_' . md5($apiKey), $rate, 3600);
    if (!$rl['ok']) { sl_api_error('Rate limit exceeded, retry later', 429, 'rate_limit'); }
}

$url = trim((string)sl_api_param('url', ''));
if (!sl_valid_url($url)) { sl_api_error('Invalid URL', 400, 'invalid_url'); }
if (sl_target_blocked($url)) { sl_api_error('Target URL is not allowed', 400, 'target_denied'); }
if (!empty($keyRow['blacklist_domains'])) {
    $p = @parse_url($url);
    $host = isset($p['host']) ? strtolower($p['host']) : '';
    if (sl_domain_list_match($host, $keyRow['blacklist_domains'])) { sl_api_error('Target domain is blacklisted', 400, 'target_blacklisted'); }
}

// 短链形式
$keyStyles = sl_api_key_styles($keyRow);
$style = trim((string)sl_api_param('style', ''));
if ($style === '') {
    $style = isset($keyRow['default_style']) ? trim((string)$keyRow['default_style']) : '';
}
if ($style === '' || !sl_link_style_valid($style)) { $style = sl_link_style_default(); }
if (!in_array($style, $keyStyles, true)) {
    if (!sl_link_style_valid($style)) { sl_api_error('Invalid style', 400, 'style_invalid'); }
    sl_api_error('Style not allowed for this key. Allowed: ' . implode(',', $keyStyles), 403, 'style_denied');
}

$custom = trim((string)sl_api_param('code', ''));
if ($custom !== '') {
    if (empty($keyRow['allow_custom_code'])) { sl_api_error('Custom code not allowed', 403, 'custom_code_denied'); }
    if (!sl_valid_code($custom)) { sl_api_error('Invalid custom code format', 400, 'custom_code_invalid'); }
    if (!sl_code_length_allowed($custom, $keyRow['length_mode'])) { sl_api_error('Custom code length not in allowed range', 403, 'custom_code_length'); }
    if (sl_is_reserved_code($custom)) { sl_api_error('Custom code is reserved', 409, 'custom_code_reserved'); }
    if (sl_store()->findOne('short_links', array('short_code' => $custom))) { sl_api_error('Custom code already exists', 409, 'custom_code_exists'); }
}

$password = (string)sl_api_param('password', '');
if ($password !== '' && empty($keyRow['allow_set_pwd'])) { sl_api_error('Password not allowed for this key', 403, 'password_denied'); }

$maxVisits = (int)sl_api_param('max_visits', (int)sl_store()->getConfig('api_default_max_visits', 0));
if ($maxVisits < 0) { $maxVisits = 0; }

$expireMin = (int)sl_api_param('expire_min', 0);
if ($expireMin < 0) { $expireMin = 0; }
$expireAt = trim((string)sl_api_param('expire_at', ''));
if ($expireAt !== '' && strtotime($expireAt) === false) { sl_api_error('Invalid expire_at', 400, 'expire_invalid'); }
if ($expireAt === '' && $expireMin === 0) {
    $defDays = (int)sl_store()->getConfig('api_default_expire_days', 0);
    if ($defDays > 0) { $expireAt = date('Y-m-d H:i:s', time() + $defDays * 86400); }
}

$exclude = (string)sl_api_param('exclude', '');

$redirectMode = (int)sl_api_param('redirect_mode', 0);
if ($redirectMode < 0 || $redirectMode > 4) { sl_api_error('Invalid redirect mode', 400, 'redirect_mode_invalid'); }
if ($redirectMode !== 0) {
    $allowed = array();
    foreach (explode(',', (string)$keyRow['allowed_redirect_modes']) as $m) {
        if (preg_match('/^[0-9]$/', trim($m))) { $allowed[] = (int)trim($m); }
    }
    if (!in_array($redirectMode, $allowed, true)) { sl_api_error('Redirect mode not allowed for this key', 403, 'redirect_mode_denied'); }
}
$redirectContent = (string)sl_api_param('redirect_content', '');
if (($redirectMode === 1 || $redirectMode === 2) && trim($redirectContent) === '') {
    sl_api_error('redirect_content is required for this mode', 400, 'content_required');
}

if ($custom === '') {
    $ranges = sl_parse_length_modes($keyRow['length_mode']);
    if (count($ranges) === 0) { sl_api_error('No length permission for this key', 403, 'length_denied'); }
    $range = $ranges[array_rand($ranges)];
    $code = sl_generate_code($range[0], $range[1], 'mix', $exclude);
    if ($code === false) { sl_api_error('Failed to generate a unique code', 500, 'code_generate_failed'); }
} else {
    $code = $custom;
}

$input = array(
    'url' => $url,
    'code' => $code,
    'password' => $password,
    'max_visits' => $maxVisits,
    'expire_min' => $expireMin,
    'redirect_mode' => $redirectMode,
    'redirect_content' => $redirectContent,
    'created_by_key_id' => $keyRow['id'],
    'note' => (string)sl_api_param('note', '')
);
if ($expireMin > 0) { $input['expire_at'] = date('Y-m-d H:i:s', time() + $expireMin * 60); }
elseif ($expireAt !== '') { $input['expire_at'] = date('Y-m-d H:i:s', strtotime($expireAt)); }

$link = sl_create_link($input, $error);
if ($link === false) { sl_api_error($error !== '' ? $error : 'Create failed', 400, 'create_failed'); }

sl_store()->bumpStat('api_calls', 1);
sl_api_out(sl_api_link_out($link, $keyRow, array('long_url'), $style));