<?php
define('SL_ROOT', dirname(dirname(__FILE__)));
require_once SL_ROOT . '/core/bootstrap.php';
require_once SL_ROOT . '/core/ui.php';
require_once SL_ROOT . '/core/links.php';
require_once SL_ROOT . '/admin/inc/layout.php';

$p = isset($_GET['p']) ? (string)$_GET['p'] : 'dashboard';
if (!preg_match('/^[a-z_]{1,32}$/', $p)) { $p = 'dashboard'; }

if ($p === 'logout') {
    sl_auth_clear();
    sl_redirect(sl_admin_url('index.php?p=login&ok=logout'));
    exit;
}

if ($p === 'login') {
    require SL_ROOT . '/admin/pages/login.php';
    exit;
}

$user = sl_auth_require();

$pages = array('dashboard', 'links', 'link_edit', 'keys', 'key_edit', 'stats', 'settings', 'account', 'tools', 'admins', 'admin_edit');
if (!in_array($p, $pages, true)) { $p = 'dashboard'; }

$cap = sl_admin_page_cap($p);
if ($p === 'dashboard' && !sl_auth_can($cap)) {
    sl_redirect(sl_admin_url_p(sl_admin_default_page()));
    exit;
}
if ($cap === '' || !sl_auth_can($cap)) {
    sl_status_header(403);
    sl_admin_head('无权访问', '');
    echo '<div class="adm-card"><div class="adm-card-title">没有访问权限</div><p class="muted">当前账号没有访问此页面的权限，请联系系统管理员分配权限。</p><p><a class="adm-btn" href="' . sl_h(sl_admin_url_p(sl_admin_default_page())) . '">返回可用页面</a></p></div>';
    sl_admin_foot();
    exit;
}
if (($p === 'admins' || $p === 'admin_edit') && !sl_auth_is_super($user)) {
    sl_status_header(403);
    sl_admin_head('无权访问', '');
    echo '<div class="adm-card"><div class="adm-card-title">仅系统管理员可操作</div><p class="muted">多管理员与权限设置只能由系统创建的第一个管理员操作。</p><p><a class="adm-btn" href="' . sl_h(sl_admin_url_p(sl_admin_default_page())) . '">返回</a></p></div>';
    sl_admin_foot();
    exit;
}

require SL_ROOT . '/admin/pages/' . $p . '.php';

