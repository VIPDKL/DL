<?php
if (!defined('SL_ROOT')) { exit; }

if (sl_auth_user()) {
    sl_redirect(sl_admin_url('index.php?p=dashboard'));
    exit;
}

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_login'])) {
    $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
    $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
    if (!sl_auth_csrf_ok()) {
        $error = '页面校验失败，请刷新页面后重试';
    } elseif ($username === '' || $password === '') {
        $error = '请输入用户名和密码';
    } else {
        $res = sl_auth_login($username, $password);
        if (!empty($res['ok'])) {
            sl_redirect(sl_admin_url('index.php?p=dashboard'));
            exit;
        }
        $error = isset($res['error']) ? $res['error'] : '登录失败';
    }
}

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
echo '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">' . "\n";
echo '<html xmlns="http://www.w3.org/1999/xhtml" lang="zh-CN">' . "\n<head>\n";
echo '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . "\n";
echo '<meta name="viewport" content="width=device-width, initial-scale=1.0" />' . "\n";
echo '<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1" />' . "\n";
echo '<title>管理登录 - ' . sl_h(sl_site_name()) . '</title>' . "\n";
echo '<link rel="stylesheet" type="text/css" href="' . sl_h(sl_url('assets/admin.css?v=' . SL_VERSION)) . '" />' . "\n";
echo '</head>' . "\n<body class=\"login-body\">\n";
echo '<div class="login-wrap"><div class="login-card">';
echo '<div class="login-brand"><span class="adm-logo">链</span></div>';
echo '<div class="login-title">' . sl_h(sl_site_name()) . '</div>';
echo '<div class="login-sub">管理后台登录</div>';
if ($error !== '') {
    echo '<div class="adm-alert adm-alert-err">' . sl_h($error) . '</div>';
} elseif (isset($_GET['ok']) && $_GET['ok'] === 'logout') {
    echo '<div class="adm-alert adm-alert-ok">已安全退出</div>';
}
echo '<form method="post" action="' . sl_h(sl_admin_url('index.php?p=login')) . '">';
echo '<input type="hidden" name="do_login" value="1" />';
echo '<input type="hidden" name="_token" value="' . sl_h(sl_csrf_token()) . '" />';
echo '<div class="login-field"><label for="username">用户名</label><input type="text" id="username" name="username" value="' . sl_h($username) . '" maxlength="64" autocomplete="username" /></div>';
echo '<div class="login-field"><label for="password">密码</label><input type="password" id="password" name="password" maxlength="128" autocomplete="current-password" /></div>';
echo '<div class="login-field"><input type="submit" class="login-btn" value="登 录" /></div>';
echo '</form>';
echo '<div class="login-foot"><a href="' . sl_h(sl_url('')) . '">返回网站首页</a></div>';
echo '</div></div>';
echo "\n</body>\n</html>";

