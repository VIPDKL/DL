<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$user = sl_auth_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('account', 'err=csrf')); exit; }
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    if ($do === 'profile') {
        $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        if (!preg_match('/^[A-Za-z0-9_\-\.]{3,64}$/', $username)) {
            sl_redirect(sl_admin_url_p('account', 'err=user'));
            exit;
        }
        if ($email !== '' && !sl_valid_email($email)) {
            sl_redirect(sl_admin_url_p('account', 'err=email'));
            exit;
        }
        $other = $store->findOne('admin_users', array('username' => $username));
        if ($other && (int)$other['id'] !== (int)$user['id']) {
            sl_redirect(sl_admin_url_p('account', 'err=user'));
            exit;
        }
        $store->update('admin_users', $user['id'], array('username' => $username, 'email' => $email !== '' ? $email : null));
        sl_redirect(sl_admin_url_p('account', 'ok=saved'));
        exit;
    } elseif ($do === 'password') {
        $current = isset($_POST['current']) ? (string)$_POST['current'] : '';
        $new = isset($_POST['new']) ? (string)$_POST['new'] : '';
        $new2 = isset($_POST['new2']) ? (string)$_POST['new2'] : '';
        if (!sl_pw_verify($user['password'], $current)) {
            sl_redirect(sl_admin_url_p('account', 'err=current'));
            exit;
        }
        if (sl_strlen($new) < 8 || !preg_match('/[A-Za-z]/', $new) || !preg_match('/[0-9]/', $new)) {
            sl_redirect(sl_admin_url_p('account', 'err=pwd'));
            exit;
        }
        if ($new !== $new2) {
            sl_redirect(sl_admin_url_p('account', 'err=pwd2'));
            exit;
        }
        sl_auth_change_password($user, $new);
        sl_redirect(sl_admin_url_p('account', 'ok=password'));
        exit;
    }
}

$user2 = sl_auth_user();
if ($user2) { $user = $user2; }

sl_admin_head('账号设置', 'account');
sl_admin_page_title('账号设置', '修改登录账号与密码');
?>
<div class="adm-card">
    <div class="adm-card-title">账号信息</div>
    <table class="adm-kv">
        <tr><td class="k">用户 ID</td><td><?php echo (int)$user['id']; ?></td></tr>
        <tr><td class="k">最近登录</td><td><?php echo sl_h($user['last_login_at']); ?><?php if (!empty($user['last_login_ip'])): ?> · <?php echo sl_h($user['last_login_ip']); ?><?php endif; ?></td></tr>
        <tr><td class="k">账号创建时间</td><td><?php echo sl_h($user['created_at']); ?></td></tr>
    </table>
</div>

<div class="adm-card">
    <div class="adm-card-title">修改资料</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('account')); ?>">
        <input type="hidden" name="do" value="profile" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row"><label for="username">用户名</label><div class="adm-form-ctl"><input type="text" id="username" name="username" value="<?php echo sl_h($user['username']); ?>" maxlength="64" /><span class="hint">3-64 位，字母、数字、下划线、点或短横线。</span></div></div>
        <div class="adm-form-row"><label for="email">邮箱</label><div class="adm-form-ctl"><input type="text" id="email" name="email" value="<?php echo sl_h($user['email']); ?>" /><span class="hint">用于接收系统通知，可不填。</span></div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存资料</button></div>
    </form>
</div>

<div class="adm-card">
    <div class="adm-card-title">修改密码</div>
    <div class="adm-card-sub">密码至少 8 位，且同时包含字母与数字。修改后其它设备的登录状态会失效。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('account')); ?>">
        <input type="hidden" name="do" value="password" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row"><label for="current">当前密码</label><div class="adm-form-ctl"><input type="password" id="current" name="current" value="" /></div></div>
        <div class="adm-form-row"><label for="new">新密码</label><div class="adm-form-ctl"><input type="password" id="new" name="new" value="" /></div></div>
        <div class="adm-form-row"><label for="new2">确认新密码</label><div class="adm-form-ctl"><input type="password" id="new2" name="new2" value="" /></div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">修改密码</button></div>
    </form>
</div>
<?php sl_admin_foot(); ?>

