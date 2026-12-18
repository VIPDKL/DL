<?php
if (!defined('SL_ROOT')) { exit; }
if (!sl_auth_is_super()) { exit; }

$store = sl_store();
$me = sl_auth_user();
$permsAll = sl_admin_permissions();
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('admins', 'err=csrf')); exit; }
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    if ($do === 'create') {
        $username = isset($_POST['username']) ? trim((string)$_POST['username']) : '';
        $password = isset($_POST['password']) ? (string)$_POST['password'] : '';
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        $status = !empty($_POST['status']) ? 1 : 0;
        $rawPerms = isset($_POST['permissions']) && is_array($_POST['permissions']) ? $_POST['permissions'] : array();
        $perms = array();
        foreach ($rawPerms as $p) { if (isset($permsAll[$p])) { $perms[] = $p; } }
        if (!preg_match('/^[A-Za-z0-9_@\.\-]{3,64}$/', $username)) {
            sl_redirect(sl_admin_url_p('admins', 'err=user')); exit;
        }
        if (sl_strlen($password) < 8 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            sl_redirect(sl_admin_url_p('admins', 'err=pwd')); exit;
        }
        if ($email !== '' && !sl_valid_email($email)) {
            sl_redirect(sl_admin_url_p('admins', 'err=email')); exit;
        }
        if ($store->findOne('admin_users', array('username' => $username))) {
            sl_redirect(sl_admin_url_p('admins', 'err=exists')); exit;
        }
        if (count($perms) === 0) { $perms = array('dashboard', 'links', 'keys', 'stats'); }
        $store->insert('admin_users', array(
            'username' => $username,
            'password' => sl_pw_hash($password),
            'email' => $email !== '' ? $email : null,
            'status' => $status,
            'role' => 'admin',
            'is_system' => 0,
            'permissions' => implode(',', $perms),
            'created_by' => (int)$me['id'],
            'token_version' => 1,
            'last_login_at' => null,
            'last_login_ip' => null,
            'created_at' => sl_now()
        ));
        sl_redirect(sl_admin_url_p('admins', 'ok=created')); exit;
    } elseif ($do === 'delete') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $row = $store->get('admin_users', $id);
        if (!$row) { sl_redirect(sl_admin_url_p('admins', 'err=notfound')); exit; }
        if (!empty($row['is_system'])) { sl_redirect(sl_admin_url_p('admins', 'err=system')); exit; }
        if ($id === (int)$me['id']) { sl_redirect(sl_admin_url_p('admins', 'err=self')); exit; }
        $store->delete('admin_users', $id);
        sl_redirect(sl_admin_url_p('admins', 'ok=deleted')); exit;
    } elseif ($do === 'toggle') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $row = $store->get('admin_users', $id);
        if (!$row) { sl_redirect(sl_admin_url_p('admins', 'err=notfound')); exit; }
        if (!empty($row['is_system'])) { sl_redirect(sl_admin_url_p('admins', 'err=system')); exit; }
        if ($id === (int)$me['id']) { sl_redirect(sl_admin_url_p('admins', 'err=self')); exit; }
        $store->update('admin_users', $id, array('status' => empty($row['status']) ? 1 : 0));
        sl_redirect(sl_admin_url_p('admins', 'ok=toggled')); exit;
    }
}

$admins = $store->all('admin_users', array(), 'id ASC', 0, 0);
sl_admin_head('管理员', 'admins');
sl_admin_page_title('管理员与权限', '系统创建的第一个管理员不可删除，并可管理其他管理员的页面权限。');
?>
<?php if ($err !== ''): ?><div class="adm-alert adm-alert-err"><?php echo sl_h($err); ?></div><?php endif; ?>
<div class="adm-card">
    <div class="adm-card-title">管理员列表</div>
    <div class="adm-card-sub">系统管理员（第一个创建）永久保留，不能停用或删除；其余管理员由系统管理员创建和删除。</div>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <thead><tr><th>ID</th><<th>用户名</th><th>邮箱</th><th>类型</th><th>权限</th><th>状态</th><th>最近登录</th><th>操作</th></tr></thead>
            <tbody>
            <?php foreach ($admins as $a): $isSys = !empty($a['is_system']); ?>
                <tr>
                    <td><?php echo (int)$a['id']; ?></td>
                    <td><strong><?php echo sl_h($a['username']); ?></strong><?php if ((int)$a['id'] === (int)$me['id']): ?><span class="adm-badge">当前</span><?php endif; ?></td>
                    <td><?php echo sl_h($a['email']); ?></td>
                    <td><?php echo $isSys ? '<span class="adm-badge adm-badge-ok">系统管理员</span>' : '<span class="adm-badge">普通管理员</span>'; ?></td>
                    <td>
                        <?php if ($isSys): ?>全部权限<?php else: $ps = sl_auth_permission_list($a['permissions']); if (count($ps) === 0): ?>无<?php else: foreach ($ps as $pk): ?><span class="adm-badge"><?php echo sl_h(isset($permsAll[$pk]) ? $permsAll[$pk] : $pk); ?></span> <?php endforeach; endif; endif; ?>
                    </td>
                    <td><?php echo !empty($a['status']) ? '<span class="adm-badge adm-badge-ok">启用</span>' : '<span class="adm-badge adm-badge-off">停用</span>'; ?></td>
                    <td><?php echo sl_h($a['last_login_at']); ?></td>
                    <td class="ops">
                        <a class="adm-btn adm-btn-sm" href="<?php echo sl_h(sl_admin_url_p('admin_edit', 'id=' . (int)$a['id'])); ?>">编辑</a>
                        <?php if (!$isSys && (int)$a['id'] !== (int)$me['id']): ?>
                        <form method="post" action="<?php echo sl_h(sl_admin_url_p('admins')); ?>" style="display:inline" onsubmit="return slConfirm('确定停用/启用该管理员？', this);">
                            <input type="hidden" name="do" value="toggle" /><input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
                            <button type="submit" class="adm-btn adm-btn-sm"><?php echo !empty($a['status']) ? '停用' : '启用'; ?></button>
                        </form>
                        <form method="post" action="<?php echo sl_h(sl_admin_url_p('admins')); ?>" style="display:inline" onsubmit="return slConfirm('确定删除该管理员？此操作不可恢复。', this);">
                            <input type="hidden" name="do" value="delete" /><input type="hidden" name="id" value="<?php echo (int)$a['id']; ?>" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
                            <button type="submit" class="adm-btn adm-btn-sm adm-btn-danger">删除</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-title">新增管理员</div>
    <div class="adm-card-sub">新管理员不是系统管理员，可被删除；权限可随时在“编辑”中调整。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('admins')); ?>">
        <input type="hidden" name="do" value="create" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-grid">
            <div class="adm-form-item"><label for="username">用户名</label><input type="text" id="username" name="username" maxlength="64" /></div>
            <div class="adm-form-item adm-form-item-last"><label for="email">邮箱（可选）</label><input type="text" id="email" name="email" maxlength="190" /></div>
            <div class="adm-form-item"><label for="password">密码</label><input type="password" id="password" name="password" /><span class="hint">至少 8 位，含字母和数字</span></div>
            <div class="adm-form-item adm-form-item-last"><label>状态</label><label class="inline"><input type="checkbox" name="status" value="1" checked="checked" /> 启用</label></div>
        </div>
        <div class="adm-form-row"><label>页面权限</label><div class="adm-form-ctl">
            <?php foreach ($permsAll as $k => $label): if ($k === 'admins') { continue; } ?>
            <label class="inline"><input type="checkbox" name="permissions[]" value="<?php echo sl_h($k); ?>"<?php echo in_array($k, array('dashboard','links','keys','stats'), true) ? ' checked="checked"' : ''; ?> /> <?php echo sl_h($label); ?></label>&nbsp;
            <?php endforeach; ?>
            <span class="hint">“账号”页面所有管理员都可访问；管理员管理仅系统管理员可见。</span>
        </div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">创建管理员</button></div>
    </form>
</div>
<?php sl_admin_foot(); ?>
