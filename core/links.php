<?php
if (!defined('SL_ROOT')) { exit; }

/**
 * 生成唯一短码
 */
function sl_generate_code($min, $max, $charsetMode = 'mix', $customExclude = '') {
    $min = max(1, (int)$min);
    $max = max($min, (int)$max);
    if ($max > 190) { $max = 190; }
    if ($min > 190) { $min = 190; }
    $chars = sl_code_charset($charsetMode, $customExclude);
    for ($attempt = 0; $attempt < 40; $attempt++) {
        $len = sl_random_int($min, $max);
        $code = sl_random_str($len, $chars);
        if ($code === '') { continue; }
        if (sl_is_reserved_code($code)) { continue; }
        if (!sl_store()->findOne('short_links', array('short_code' => $code))) {
            return $code;
        }
    }
    return false;
}

function sl_custom_code_ok($code, &$err = '') {
    $code = (string)$code;
    if (!sl_valid_code($code)) { $err = '短码只能包含字母、数字、下划线和中划线，长度 1-190'; return false; }
    if (sl_is_reserved_code($code)) { $err = '该短码为系统保留词，请更换'; return false; }
    if (sl_store()->findOne('short_links', array('short_code' => $code))) { $err = '该短码已被使用'; return false; }
    return true;
}

function sl_target_blocked($url) {
    $p = @parse_url($url);
    if (!$p || empty($p['host'])) { return true; }
    $host = strtolower($p['host']);
    if (sl_store()->getConfig('block_localhost', '1') === '1') {
        if ($host === 'localhost' || $host === '127.0.0.1' || $host === '::1') { return true; }
    }
    if (sl_store()->getConfig('block_private_targets', '1') === '1') {
        if (strpos($host, '[') === 0) { $host = trim($host, '[]'); }
        if (sl_host_is_private($host)) { return true; }
    }
    return false;
}

/**
 * 创建短链。$input 可包含：
 * url, code, password, max_visits, expire_at, redirect_mode, redirect_content,
 * created_by_key_id, note
 */
function sl_create_link($input, &$error = '') {
    $error = '';
    $url = isset($input['url']) ? trim((string)$input['url']) : '';
    if (!sl_valid_url($url)) { $error = '请输入有效的 http:// 或 https:// 链接'; return false; }
    if (sl_target_blocked($url)) { $error = '该目标地址不允许缩短（本机或内网地址）'; return false; }

    $custom = isset($input['code']) ? trim((string)$input['code']) : '';
    if ($custom !== '') {
        if (!sl_custom_code_ok($custom, $error)) { return false; }
    } else {
        $min = (int)sl_store()->getConfig('code_min', 6);
        $max = (int)sl_store()->getConfig('code_max', 8);
        $charset = sl_store()->getConfig('code_charset', 'mix');
        $exclude = sl_store()->getConfig('code_custom_exclude', '');
        $code = sl_generate_code($min, $max, $charset, $exclude);
        if ($code === false) { $error = '短码生成失败，请稍后重试'; return false; }
        $custom = $code;
    }

    $pwd = isset($input['password']) ? (string)$input['password'] : '';
    if ($pwd !== '') {
        $minPwd = (int)sl_store()->getConfig('password_min', 4);
        if (sl_strlen($pwd) < $minPwd) { $error = '访问密码至少 ' . $minPwd . ' 位'; return false; }
    }
    $maxVisits = isset($input['max_visits']) ? (int)$input['max_visits'] : 0;
    if ($maxVisits < 0) { $maxVisits = 0; }

    $mode = isset($input['redirect_mode']) ? (int)$input['redirect_mode'] : 0;
    if ($mode < 0 || $mode > 4) { $mode = 0; }
    $content = isset($input['redirect_content']) ? (string)$input['redirect_content'] : '';
    if ($mode == 1 && trim($content) === '') { $error = '自定义 HTML 模式需要填写页面内容'; return false; }
    if ($mode == 2 && trim($content) === '') { $error = '执行 JS 模式需要填写 JS 代码'; return false; }

    $expireAt = null;
    if (!empty($input['expire_at'])) {
        if (!sl_is_datetime($input['expire_at'])) { $error = '有效期格式不正确'; return false; }
        $expireAt = date('Y-m-d H:i:s', strtotime($input['expire_at']));
        if (strtotime($expireAt) <= time()) { $error = '有效期必须晚于当前时间'; return false; }
    } elseif (!empty($input['expire_days'])) {
        $days = (int)$input['expire_days'];
        if ($days > 0) { $expireAt = date('Y-m-d H:i:s', time() + $days * 86400); }
    }

    $row = array(
        'short_code' => $custom,
        'long_url' => $url,
        'password' => $pwd !== '' ? sl_pw_hash($pwd) : null,
        'max_visits' => $maxVisits,
        'visits' => 0,
        'status' => 1,
        'is_permanent_ban' => 0,
        'ban_expire' => null,
        'ban_reason' => null,
        'redirect_mode' => $mode,
        'redirect_content' => $content,
        'created_by_key_id' => isset($input['created_by_key_id']) ? (int)$input['created_by_key_id'] : null,
        'created_at' => sl_now(),
        'updated_at' => sl_now(),
        'expire_at' => $expireAt,
        'last_visit_at' => null,
        'last_ip' => null,
        'note' => isset($input['note']) ? sl_strim($input['note'], 255, '') : ''
    );
    try {
        $id = sl_store()->insert('short_links', $row);
    } catch (Exception $e) {
        $error = '保存失败，请稍后重试';
        sl_log_file('link', 'create failed: ' . $e->getMessage());
        return false;
    }
    sl_store()->bumpStat('links', 1);
    $row['id'] = $id;
    return $row;
}

function sl_get_link_by_code($code) {
    $code = (string)$code;
    if ($code === '' || !sl_valid_code($code)) { return null; }
    return sl_store()->findOne('short_links', array('short_code' => $code));
}

/**
 * 判断链接当前状态
 * @return array state: ok|disabled|expired|limit|banned, message
 */
function sl_link_state($link, $autoFix = true) {
    if (!$link) { return array('state' => 'missing', 'message' => '链接不存在'); }
    if ((int)$link['is_permanent_ban'] === 1) {
        return array('state' => 'banned', 'message' => $link['ban_reason'] ? $link['ban_reason'] : '该链接已被封禁');
    }
    if (!empty($link['ban_expire'])) {
        $t = strtotime($link['ban_expire']);
        if ($t && $t > time()) {
            return array('state' => 'banned', 'message' => '该链接已被临时封禁，解封时间：' . $link['ban_expire']);
        }
        if ($autoFix && $t && $t <= time()) {
            sl_store()->update('short_links', $link['id'], array('status' => 1, 'ban_expire' => null, 'ban_reason' => null));
            $link['status'] = 1;
            $link['ban_expire'] = null;
            $link['ban_reason'] = null;
        }
    }
    if (empty($link['status'])) {
        return array('state' => 'disabled', 'message' => $link['ban_reason'] ? $link['ban_reason'] : '该链接已被停用');
    }
    if (!empty($link['expire_at']) && strtotime($link['expire_at']) && strtotime($link['expire_at']) <= time()) {
        return array('state' => 'expired', 'message' => '该链接已于 ' . $link['expire_at'] . ' 失效');
    }
    if ((int)$link['max_visits'] > 0 && (int)$link['visits'] >= (int)$link['max_visits']) {
        return array('state' => 'limit', 'message' => '该链接已达到最大访问次数');
    }
    return array('state' => 'ok', 'message' => '');
}

function sl_track_visit($link) {
    sl_store()->increment('short_links', $link['id'], array('visits' => 1));
    sl_store()->update('short_links', $link['id'], array(
        'last_visit_at' => sl_now(),
        'last_ip' => sl_client_ip()
    ));
    sl_store()->bumpStat('visits', 1);
    if (sl_store()->getConfig('log_visits', '0') === '1') {
        sl_store()->insert('visit_logs', array(
            'link_id' => $link['id'],
            'short_code' => $link['short_code'],
            'ip' => sl_client_ip(),
            'ua' => sl_user_agent(),
            'referer' => sl_referer(),
            'created_at' => sl_now()
        ));
        if (sl_random_int(1, 60) === 1) { sl_cleanup_logs(); }
    }
}

function sl_cleanup_logs() {
    $days = (int)sl_store()->getConfig('log_retention', 7);
    if ($days <= 0) { $days = 7; }
    $before = date('Y-m-d H:i:s', time() - $days * 86400);
    $rows = sl_store()->all('visit_logs', array(), 'id ASC', 500, 0);
    foreach ($rows as $r) {
        if (!empty($r['created_at']) && strtotime($r['created_at']) < strtotime($before)) {
            sl_store()->delete('visit_logs', $r['id']);
        } else {
            break;
        }
    }
}

function sl_link_protected($link) {
    return !empty($link['password']);
}

function sl_pw_cookie_name($code) {
    return 'sl_pw_' . substr(md5($code), 0, 12);
}

function sl_pw_set($code) {
    $exp = time() + 86400;
    $sig = hash_hmac('sha256', 'pw|' . $code . '|' . $exp, sl_auth_secret());
    sl_setcookie(sl_pw_cookie_name($code), $exp . '.' . $sig, $exp, true);
}

function sl_pw_ok($code) {
    $v = sl_getcookie(sl_pw_cookie_name($code));
    if (!$v || strpos($v, '.') === false) { return false; }
    $parts = explode('.', $v, 2);
    if ((int)$parts[0] < time()) { return false; }
    $calc = hash_hmac('sha256', 'pw|' . $code . '|' . $parts[0], sl_auth_secret());
    return sl_hash_equals($calc, $parts[1]);
}

function sl_pw_check($link, $pwd) {
    if (empty($link['password'])) { return true; }
    return sl_pw_verify($link['password'], $pwd);
}

function sl_delete_link($id) {
    $link = sl_store()->get('short_links', $id);
    if (!$link) { return false; }
    sl_store()->delete('short_links', $id);
    return true;
}

function sl_public_create_allowed() {
    return sl_store()->getConfig('public_create', '1') === '1';
}

function sl_captcha_new() {
    $a = sl_random_int(2, 9);
    $b = sl_random_int(2, 9);
    $exp = time() + 900;
    $payload = ($a + $b) . '|' . $exp;
    $token = sl_auth_b64($payload) . '.' . hash_hmac('sha256', $payload, sl_auth_secret());
    return array('question' => $a . ' + ' . $b . ' = ?', 'token' => $token);
}

function sl_captcha_check($token, $answer) {
    if (!is_string($token) || strpos($token, '.') === false) { return false; }
    $parts = explode('.', $token, 2);
    $payload = sl_auth_unb64($parts[0]);
    if ($payload === false || $payload === '') { return false; }
    if (!sl_hash_equals(hash_hmac('sha256', $payload, sl_auth_secret()), $parts[1])) { return false; }
    $p = explode('|', $payload);
    if (count($p) != 2) { return false; }
    if ((int)$p[1] < time()) { return false; }
    return (string)(int)$p[0] === (string)(int)$answer;
}

function sl_length_modes() {
    return array(
        0 => array(1, 6), 1 => array(7, 8), 2 => array(9, 16), 3 => array(17, 32),
        4 => array(33, 64), 5 => array(65, 128), 6 => array(129, 190)
    );
}

function sl_parse_length_modes($modeStr) {
    $out = array();
    $all = sl_length_modes();
    foreach (explode(',', (string)$modeStr) as $m) {
        $m = trim($m);
        if ($m === '' || !preg_match('/^[0-9]$/', $m)) { continue; }
        $m = (int)$m;
        if (isset($all[$m])) { $out[] = $all[$m]; }
    }
    return $out;
}

function sl_code_length_allowed($code, $modeStr) {
    $len = strlen((string)$code);
    foreach (sl_parse_length_modes($modeStr) as $r) {
        if ($len >= $r[0] && $len <= $r[1]) { return true; }
    }
    return false;
}

function sl_domain_match($host, $rule) {
    $host = strtolower(trim((string)$host));
    $rule = strtolower(trim((string)$rule));
    if ($host === '' || $rule === '') { return false; }
    if (strpos($rule, '*') === 0) {
        $rule = substr($rule, 1);
        if (strpos($rule, '.') === 0) { $rule = substr($rule, 1); }
        if ($host === $rule) { return true; }
        return (strlen($host) > strlen($rule) && substr($host, -strlen('.' . $rule)) === '.' . $rule);
    }
    if ($host === $rule) { return true; }
    return (strlen($host) > strlen($rule) && substr($host, -strlen('.' . $rule)) === '.' . $rule);
}

function sl_domain_list_match($host, $list) {
    $host = strtolower(trim((string)$host));
    if ($host === '' || trim((string)$list) === '') { return false; }
    foreach (explode(',', (string)$list) as $item) {
        $item = trim($item);
        if ($item !== '' && sl_domain_match($host, $item)) { return true; }
    }
    return false;
}
