<?php
if (!defined('SL_ROOT')) { exit; }

function sl_admin_url_p($p, $extra = '') {
    $u = sl_admin_url('index.php?p=' . rawurlencode($p));
    if ($extra !== '') { $u .= '&' . $extra; }
    return $u;
}

function sl_admin_flash() {
    $okMap = array(
        'created' => '创建成功',
        'saved' => '保存成功',
        'deleted' => '删除成功',
        'toggled' => '状态已更新',
        'banned' => '封禁已生效',
        'unbanned' => '已解除封禁',
        'password' => '密码已修改，请使用新密码登录',
        'cleared' => '已清理',
        'sent' => '邮件已发送',
        'updated' => '已更新',
        'copied' => '已复制'
    );
    $errMap = array(
        'csrf' => '页面校验失败，请刷新后重试',
        'invalid' => '提交的数据不正确，请检查后重试',
        'notfound' => '记录不存在或已被删除',
        'dbfail' => '数据保存失败，请检查目录/数据库权限',
        'rate' => '操作过于频繁，请稍后再试',
        'user' => '用户名格式不正确',
        'pwd' => '密码不符合要求',
        'pwd2' => '两次输入的密码不一致',
        'current' => '当前密码不正确',
        'url' => '站点地址格式不正确',
        'email' => '邮箱格式不正确',
        'smtp' => 'SMTP 配置不完整',
        'self' => '不能操作当前登录账号',
        'system' => '系统创建的第一个管理员不能停用或删除',
        'exists' => '用户名已存在'
    );
    $out = '';
    if (isset($_GET['ok']) && isset($okMap[$_GET['ok']])) {
        $out .= '<div class="adm-alert adm-alert-ok">' . sl_h($okMap[$_GET['ok']]) . '</div>';
    }
    if (isset($_GET['err']) && isset($errMap[$_GET['err']])) {
        $out .= '<div class="adm-alert adm-alert-err">' . sl_h($errMap[$_GET['err']]) . '</div>';
    }
    if (isset($_GET['msg']) && $_GET['msg'] !== '') {
        $type = (isset($_GET['mtype']) && $_GET['mtype'] === 'err') ? 'adm-alert-err' : 'adm-alert-ok';
        $out .= '<div class="adm-alert ' . $type . '">' . sl_h(sl_strim((string)$_GET['msg'], 200, '')) . '</div>';
    }
    return $out;
}

function sl_admin_head($title, $active = '') {
    $user = sl_auth_user();
    $nav = array(
        'dashboard' => '仪表盘',
        'links' => '短链接',
        'keys' => 'API 密钥',
        'stats' => '访问统计',
        'settings' => '系统设置',
        'tools' => '工具与环境',
        'admins' => '管理员',
        'account' => '账号'
    );
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex, nofollow');
    echo '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">' . "\n";
    echo '<html xmlns="http://www.w3.org/1999/xhtml" lang="zh-CN">' . "\n<head>\n";
    echo '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0" />' . "\n";
    echo '<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1" />' . "\n";
    echo '<title>' . sl_h($title) . ' - 管理后台</title>' . "\n";
    echo '<link rel="stylesheet" type="text/css" href="' . sl_h(sl_url('assets/admin.css?v=' . SL_VERSION)) . '" />' . "\n";
    echo '<script type="text/javascript" src="' . sl_h(sl_url('assets/admin.js?v=' . SL_VERSION)) . '"></script>' . "\n";
    echo '</head>' . "\n<body>\n";
    echo '<div class="adm-top"><div class="adm-wrap adm-top-inner">';
    echo '<div class="adm-brand"><a href="' . sl_h(sl_admin_url_p('dashboard')) . '"><span class="adm-logo">L</span>Linklet 后台</a></div>';
    echo '<div class="adm-nav">';
    foreach ($nav as $k => $label) {
        $cap = $k === 'account' ? 'account' : $k;
        if (!sl_auth_can($cap, $user)) { continue; }
        $cls = ($active === $k || ($active === 'link_edit' && $k === 'links') || ($active === 'key_edit' && $k === 'keys') || ($active === 'admin_edit' && $k === 'admins')) ? ' class="on"' : '';
        echo '<a href="' . sl_h(sl_admin_url_p($k)) . '"' . $cls . '>' . sl_h($label) . '</a>';
    }
    echo '</div>';
    echo '<div class="adm-user"><span class="adm-uname">' . sl_h(isset($user['username']) ? $user['username'] : '') . '</span><a href="' . sl_h(sl_admin_url_p('logout')) . '" class="adm-logout">退出</a></div>';
    echo '</div></div>';
    echo '<div class="adm-wrap adm-main">';
    echo sl_admin_flash();
}

function sl_admin_foot() {
    echo '</div><div class="adm-foot">Linklet ' . SL_VERSION . ' · <a href="' . sl_h(sl_url('')) . '" target="_blank">访问首页</a> · <a href="' . sl_h(sl_url('docs.php')) . '" target="_blank">API 文档</a></div>';
    echo "\n</body>\n</html>";
}

function sl_admin_page_title($title, $desc = '', $actions = '') {
    echo '<div class="adm-page-head"><div class="adm-page-title">' . sl_h($title) . '</div>';
    if ($desc !== '') { echo '<div class="adm-page-desc">' . sl_h($desc) . '</div>'; }
    if ($actions !== '') { echo '<div class="adm-page-actions">' . $actions . '</div>'; }
    echo '</div>';
}

function sl_admin_copy_button($text, $label = '复制') {
    $json = sl_json((string)$text);
    return '<button type="button" class="adm-btn adm-btn-sm" onclick="slCopy(' . sl_h($json) . ', this);return false;">' . sl_h($label) . '</button>';
}

function sl_status_badge($state) {
    if ($state === 'ok') { return '<span class="adm-badge adm-badge-ok">正常</span>'; }
    if ($state === 'expired') { return '<span class="adm-badge adm-badge-warn">已过期</span>'; }
    if ($state === 'limit') { return '<span class="adm-badge adm-badge-warn">已达上限</span>'; }
    if ($state === 'disabled') { return '<span class="adm-badge adm-badge-off">已停用</span>'; }
    if ($state === 'banned') { return '<span class="adm-badge adm-badge-err">已封禁</span>'; }
    return '<span class="adm-badge">' . sl_h($state) . '</span>';
}
