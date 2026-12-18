<?php
if (!defined('SL_ROOT')) { exit; }
if (!sl_auth_is_super()) { exit; }

$store = sl_store();
$me = sl_auth_user();
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (isset($_POST['id'])) { $id = (int)$_POST['id']; }
$row = $id > 0 ? $store->get('admin_users', $id) : null;
if (!$row) {
    sl_redirect(sl_admin_url_p('admins', 'err=notfound'));
    exit;
}
$isSys = !empty($row['is_system']);
$isMe = ((int)$row['id'] === (int)$me['id']);
$permsAll = sl_admin_permissions();
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('admin_edit', 'id=' . $id . '&err=csrf')); exit; }
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    if ($do === 'delete') {
        if ($isSys) { sl_redirect(sl_admin_url_p('admins', 'err=system')); exit; }
        if ($isMe) { sl_redirect(sl_admin_url_p('admins', 'err=self')); exit; }
        $store->delete('admin_users', $id);
        sl_redirect(sl_admin_url_p('admins', 'ok=deleted'));
        exit;
    }
    if ($do === 'save') {
        $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        if (!preg_match('/^[A-Za-z0-9_@\.\-]{3,64}$/', $username)) {
            $err = '用户名格式不正确';
        } elseif ($email !== '' && !sl_valid_email($email)) {
            $err = '邮箱格式不正确';
        } else {
            $other = $store->findOne('admin_users', array('username' => $username));
            if ($other && (int)$other['id'] !== $id) { $err = '用户名已被使用'; }
        }
        $data = array('username' => $username, 'email' => $email !== '' ? $email : null);
        if (!$isSys) {
            $status = !empty($_POST['status']) ? 1 : 0;
            if ($isMe) { $status = 1; }
            $raw = isset($_POST['permissions']) && is_array($_POST['permissions']) ? $_POST['permissions'] : array();
            $perms = array();
            foreach ($raw as $p) { if (isset($permsAll[$p]) && $p !== 'admins') { $perms[] = $p; } }
            if (count($perms) === 0) { $perms = array('dashboard'); }
            $data['status'] = $status;
            $data['permissions'] = implode(',', $perms);
        }
        if (!$isMe) {
            $pwd = isset($_POST['password']) ? (string)$_POST['password'] : '';
            if ($pwd !== '') {
                if (sl_strlen($pwd) < 8 || !preg_match('/[A-Za-z]/', $pwd) || !preg_match('/[0-9]/', $pwd)) {
                    $err = '密码至少 8 位，且同时包含字母与数字';
                } else {
                    $data['password'] = sl_pw_hash($pwd);
                    $data['token_version'] = (int)$row['token_version'] + 1;
                }
            }
        }
        if ($err === '') {
            $store->update('admin_users', $id, $data);
            if ($isMe) {
                sl_redirect(sl_admin_url_p('account', 'ok=saved'));
            } else {
                sl_redirect(sl_admin_url_p('admins', 'ok=saved'));
            }
            exit;
        }
    }
}

$ps = sl_auth_permission_list($row['permissions']);
sl_admin_head('编辑管理员', 'admins');
sl_admin_page_title('编辑管理员：' . $row['username'], $isSys ? '系统创建的第一个管理员，拥有全部权限，且不可删除。' : '调整账号资料与可访问的后台页面。');
?>
<?php if ($err !== ''): ?><div class="adm-alert adm-alert-err"><?php echo sl_h($err); ?></div><?php endif; ?>
<div class="adm-card">
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('admin_edit', 'id=' . $id)); ?>">
        <input type="hidden" name="do" value="save" /><input type="hidden" name="id" value="<?php echo (int)$id; ?>" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-grid">
            <div class="adm-form-item"><label for="username">用户名</label><input type="text" id="username" name="username" value="<?php echo sl_h($row['username']); ?>" maxlength="64" /></div>
            <div class="adm-form-item adm-form-item-last"><label for="email">邮箱</label><input type="text" id="email" name="email" value="<?php echo sl_h($row['email']); ?>" maxlength="190" /></div>
            <?php if (!$isMe): ?>
            <div class="adm-form-item"><label for="password">新密码（留空不改）</label><input type="password" id="password" name="password" /><span class="hint">至少 8 位，含字母和数字；修改后该管理员需重新登录。</span></div>
            <?php endif; ?>
            <?php if (!$isSys): ?>
            <div class="adm-form-item adm-form-item-last"><label>状态</label><label class="inline"><input type="checkbox" name="status" value="1"<?php echo !empty($row['status']) ? ' checked="checked"' : ''; ?> /> 启用</label></div>
            <?php endif; ?>
        </div>
        <?php if (!$isSys): ?>
        <div class="adm-form-row"><label>页面权限</label><div class="adm-form-ctl">
            <?php foreach ($permsAll as $k => $label): if ($k === 'admins') { continue; } ?>
            <label class="inline"><input type="checkbox" name="permissions[]" value="<?php echo sl_h($k); ?>"<?php echo in_array($k, $ps, true) ? ' checked="checked"' : ''; ?> /> <?php echo sl_h($label); ?></label>&nbsp;
            <?php endforeach; ?>
            <span class="hint">“账号”页面始终可访问；管理员管理仅系统管理员可见。</span>
        </div></div>
        <?php endif; ?>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存修改</button> <a class="adm-btn" href="<?php echo sl_h(sl_admin_url_p('admins')); ?>">返回列表</a></div>
    </form>
</div>
<?php if (!$isSys && !$isMe): ?>
<div class="adm-card">
    <div class="adm-card-title">删除管理员</div>
    <div class="adm-card-sub">删除后该账号立即失效，无法恢复。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('admin_edit', 'id=' . $id)); ?>" onsubmit="return slConfirm('确定删除该管理员？', this);">
        <input type="hidden" name="do" value="delete" /><input type="hidden" name="id" value="<?php echo (int)$id; ?>" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn adm-btn-danger">删除此管理员</button>
    </form>
</div>
<?php endif; ?>
<?php sl_admin_foot(); ?>
