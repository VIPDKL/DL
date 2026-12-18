<?php
if (!defined('SL_ROOT')) { exit; }

function sl_auth_cookie_name() {
    return 'sl_admin';
}

function sl_auth_b64($s) {
    return strtr(base64_encode($s), '+/=', '-_~');
}

function sl_auth_unb64($s) {
    return base64_decode(strtr($s, '-_~', '+/='));
}

function sl_auth_secret() {
    $cfg = isset($GLOBALS['SL_CFG']) ? $GLOBALS['SL_CFG'] : array();
    return isset($cfg['secret']) ? $cfg['secret'] : 'sl-default-secret';
}

function sl_auth_hours() {
    $h = (int)sl_store()->getConfig('admin_session_hours', 12);
    if ($h < 1) { $h = 12; }
    if ($h > 720) { $h = 720; }
    return $h;
}

function sl_auth_make_token($uid, $ver) {
    $exp = time() + sl_auth_hours() * 3600;
    $payload = (int)$uid . '|' . $exp . '|' . sl_random_hex(8) . '|' . (int)$ver;
    $sig = hash_hmac('sha256', $payload, sl_auth_secret());
    return sl_auth_b64($payload) . '.' . $sig;
}

function sl_auth_parse_token($token) {
    if (!is_string($token) || strpos($token, '.') === false) { return null; }
    $parts = explode('.', $token, 2);
    $payload = sl_auth_unb64($parts[0]);
    $sig = $parts[1];
    if ($payload === false || $payload === '') { return null; }
    $calc = hash_hmac('sha256', $payload, sl_auth_secret());
    if (!sl_hash_equals($calc, $sig)) { return null; }
    $p = explode('|', $payload);
    if (count($p) != 4) { return null; }
    if ((int)$p[1] < time()) { return null; }
    return array('uid' => (int)$p[0], 'exp' => (int)$p[1], 'ver' => (int)$p[3]);
}

function sl_auth_set($uid, $ver) {
    $token = sl_auth_make_token($uid, $ver);
    sl_setcookie(sl_auth_cookie_name(), $token, time() + sl_auth_hours() * 3600, true);
}

function sl_auth_clear() {
    sl_delcookie(sl_auth_cookie_name());
}

function sl_auth_user() {
    static $user = false;
    if ($user !== false) { return $user; }
    $token = sl_getcookie(sl_auth_cookie_name());
    $info = sl_auth_parse_token($token);
    if (!$info) { $user = null; return null; }
    $row = sl_store()->get('admin_users', $info['uid']);
    if (!$row || empty($row['status'])) { $user = null; return null; }
    if ((int)$row['token_version'] !== (int)$info['ver']) { $user = null; return null; }
    if (!isset($row['role']) || $row['role'] === '') { $row['role'] = !empty($row['is_system']) ? 'super' : 'admin'; }
    if (!isset($row['permissions'])) { $row['permissions'] = ''; }
    $user = $row;
    return $user;
}

function sl_auth_require() {
    $u = sl_auth_user();
    if (!$u) {
        sl_redirect(sl_admin_url('index.php?p=login'));
    }
    return $u;
}

function sl_auth_is_login_request() {
    return isset($_GET['p']) && $_GET['p'] === 'login';
}

function sl_auth_log($username, $success) {
    sl_store()->insert('login_logs', array(
        'username' => sl_strim($username, 64, ''),
        'ip' => sl_client_ip(),
        'ua' => sl_user_agent(),
        'success' => $success ? 1 : 0,
        'created_at' => sl_now()
    ));
    // 只保留最近 2000 条
    $n = sl_store()->count('login_logs');
    if ($n > 2000) {
        $rows = sl_store()->all('login_logs', array(), 'id ASC', $n - 2000, 0);
        foreach ($rows as $r) { sl_store()->delete('login_logs', $r['id']); }
    }
}

function sl_auth_login($username, $password) {
    $username = trim((string)$username);
    $ip = sl_client_ip();
    $max = (int)sl_store()->getConfig('login_max_fail', 5);
    $lockMin = (int)sl_store()->getConfig('login_lock_minutes', 15);
    if ($max > 0 && $lockMin > 0) {
        $r = sl_rate_limit('login_ip_' . $ip, $max, $lockMin * 60);
        if (!$r['ok']) {
            return array('ok' => false, 'error' => '尝试次数过多，请 ' . ceil($r['reset'] / 60) . ' 分钟后再试');
        }
        $r2 = sl_rate_limit('login_user_' . md5(strtolower($username)), $max, $lockMin * 60);
        if (!$r2['ok']) {
            return array('ok' => false, 'error' => '该账号已被临时锁定，请 ' . ceil($r2['reset'] / 60) . ' 分钟后再试');
        }
    }
    $row = sl_store()->findOne('admin_users', array('username' => $username));
    if (!$row) {
        sl_auth_log($username, false);
        return array('ok' => false, 'error' => '用户名或密码错误');
    }
    if (empty($row['status'])) {
        sl_auth_log($username, false);
        return array('ok' => false, 'error' => '该账号已被停用');
    }
    if (!sl_pw_verify($row['password'], $password)) {
        sl_auth_log($username, false);
        return array('ok' => false, 'error' => '用户名或密码错误');
    }
    sl_auth_set($row['id'], $row['token_version']);
    sl_store()->update('admin_users', $row['id'], array(
        'last_login_at' => sl_now(),
        'last_login_ip' => $ip
    ));
    sl_auth_log($username, true);
    sl_rate_clear('login_ip_' . $ip);
    sl_rate_clear('login_user_' . md5(strtolower($username)));
    return array('ok' => true, 'user' => $row);
}

function sl_auth_change_password($user, $newPwd) {
    $ver = (int)$user['token_version'] + 1;
    sl_store()->update('admin_users', $user['id'], array(
        'password' => sl_pw_hash($newPwd),
        'token_version' => $ver
    ));
    sl_auth_set($user['id'], $ver);
}

function sl_auth_owner() {
    $u = sl_auth_user();
    return $u ? $u : null;
}

function sl_auth_csrf_ok() {
    return sl_csrf_check();
}

/* ---------------- 管理员权限 ---------------- */
function sl_admin_permissions() {
    return array(
        'dashboard' => '仪表盘',
        'links' => '短链接管理',
        'keys' => 'API 密钥',
        'stats' => '访问统计',
        'settings' => '系统设置',
        'tools' => '工具与环境',
        'admins' => '管理员管理'
    );
}

function sl_auth_permission_list($permissions) {
    $out = array();
    $all = sl_admin_permissions();
    foreach (explode(',', (string)$permissions) as $p) {
        $p = trim($p);
        if ($p !== '' && isset($all[$p])) { $out[] = $p; }
    }
    return $out;
}

function sl_auth_is_super($user = null) {
    if ($user === null) { $user = sl_auth_user(); }
    if (!$user) { return false; }
    if (!empty($user['is_system']) || (isset($user['role']) && $user['role'] === 'super')) { return true; }
    return false;
}

function sl_auth_can($cap, $user = null) {
    if ($cap === 'account') { return true; }
    if ($user === null) { $user = sl_auth_user(); }
    if (!$user) { return false; }
    if (sl_auth_is_super($user)) { return true; }
    if ($cap === 'admins') { return false; }
    $list = sl_auth_permission_list(isset($user['permissions']) ? $user['permissions'] : '');
    return in_array($cap, $list, true);
}

function sl_admin_page_cap($p) {
    $map = array(
        'dashboard' => 'dashboard',
        'links' => 'links',
        'link_edit' => 'links',
        'keys' => 'keys',
        'key_edit' => 'keys',
        'stats' => 'stats',
        'settings' => 'settings',
        'tools' => 'tools',
        'account' => 'account',
        'admins' => 'admins',
        'admin_edit' => 'admins'
    );
    return isset($map[$p]) ? $map[$p] : '';
}

function sl_admin_default_page() {
    $pages = array('dashboard' => 'dashboard', 'links' => 'links', 'keys' => 'keys', 'stats' => 'stats', 'settings' => 'settings', 'tools' => 'tools', 'account' => 'account');
    foreach ($pages as $p => $cap) {
        if (sl_auth_can($cap)) { return $p; }
    }
    return 'account';
}
