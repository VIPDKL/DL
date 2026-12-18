<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
$key = $id > 0 ? $store->get('api_keys', $id) : null;
if (!$key) {
    sl_redirect(sl_admin_url_p('keys', 'err=notfound'));
    exit;
}

$notice = '';
$noticeType = 'ok';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&err=csrf')); exit; }
    if ($do === 'save') {
        $name = isset($_POST['name']) ? sl_strim(trim((string)$_POST['name']), 128, '') : '';
        if ($name === '') { $name = $key['name']; }
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        if ($email !== '' && !sl_valid_email($email)) {
            sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&err=email'));
            exit;
        }
        $expireAt = isset($_POST['expire_at']) && trim($_POST['expire_at']) !== '' ? trim($_POST['expire_at']) : null;
        if ($expireAt !== null && !sl_is_datetime($expireAt)) {
            sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&err=invalid'));
            exit;
        }
        $lengthModes = isset($_POST['length_modes']) && is_array($_POST['length_modes']) ? array_map('intval', $_POST['length_modes']) : array();
        $modes = isset($_POST['modes']) && is_array($_POST['modes']) ? array_map('intval', $_POST['modes']) : array();
        $styles = isset($_POST['styles']) && is_array($_POST['styles']) ? $_POST['styles'] : array();
        $styleOk = array();
        foreach ($styles as $sv) { $sv = trim((string)$sv); if (sl_link_style_valid($sv) && sl_link_style_allowed($sv)) { $styleOk[] = $sv; } }
        $styleStr = count($styleOk) ? implode(',', $styleOk) : 'go';
        $defStyle = isset($_POST['default_style']) ? trim((string)$_POST['default_style']) : '';
        if (!sl_link_style_valid($defStyle) || !in_array($defStyle, $styleOk, true)) { $defStyle = ''; }
        $data = array(
            'name' => $name,
            'email' => $email !== '' ? $email : null,
            'domain_whitelist' => isset($_POST['domain_whitelist']) ? trim((string)$_POST['domain_whitelist']) : '',
            'blacklist_domains' => isset($_POST['blacklist_domains']) ? trim((string)$_POST['blacklist_domains']) : '',
            'length_mode' => !empty($lengthModes) ? implode(',', $lengthModes) : '1',
            'allowed_redirect_modes' => !empty($modes) ? implode(',', $modes) : '0',
            'allow_custom_code' => !empty($_POST['allow_custom_code']) ? 1 : 0,
            'allow_fields' => !empty($_POST['allow_fields']) ? 1 : 0,
            'allowed_styles' => $styleStr,
            'default_style' => $defStyle,
            'allow_set_pwd' => !empty($_POST['allow_set_pwd']) ? 1 : 0,
            'expire_at' => $expireAt !== null ? date('Y-m-d H:i:s', strtotime($expireAt)) : null,
            'notes' => isset($_POST['notes']) ? sl_strim((string)$_POST['notes'], 1000, '') : ''
        );
        $store->update('api_keys', $id, $data);
        sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&ok=saved'));
        exit;
    } elseif ($do === 'regen') {
        $store->update('api_keys', $id, array('secret_key' => sl_random_str(44, 'abcdefghijklmnopqrstuvwxyz0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ')));
        sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&ok=updated&msg=' . rawurlencode('Secret Key 已重新生成，请同步更新调用方配置')));
        exit;
    } elseif ($do === 'ban') {
        $minutes = isset($_POST['ban_minutes']) ? (int)$_POST['ban_minutes'] : 0;
        $reason = isset($_POST['ban_reason']) ? sl_strim((string)$_POST['ban_reason'], 200, '') : '';
        $perm = isset($_POST['ban_perm']) && $_POST['ban_perm'] === '1';
        if (!$perm && $minutes <= 0) {
            sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&err=invalid'));
            exit;
        }
        $store->update('api_keys', $id, array(
            'is_active' => 0,
            'ban_reason' => $reason !== '' ? $reason : ($perm ? '管理员永久封禁' : '管理员临时封禁'),
            'ban_expire' => $perm ? null : date('Y-m-d H:i:s', time() + $minutes * 60)
        ));
        sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&ok=banned'));
        exit;
    } elseif ($do === 'unban') {
        $store->update('api_keys', $id, array('is_active' => 1, 'ban_reason' => null, 'ban_expire' => null));
        sl_redirect(sl_admin_url_p('key_edit', 'id=' . $id . '&ok=unbanned'));
        exit;
    } elseif ($do === 'delete') {
        $store->delete('api_keys', $id);
        sl_redirect(sl_admin_url_p('keys', 'ok=deleted'));
        exit;
    } elseif ($do === 'sendmail') {
        if (count(sl_smtp_pool()) === 0) {
            $notice = '没有可用的发信邮箱，请先在系统设置 → 邮件服务中配置';
            $noticeType = 'err';
        } elseif (empty($key['email'])) {
            $notice = '该密钥没有填写通知邮箱';
            $noticeType = 'err';
        } else {
            $tpl = (string)sl_config('email_template_new_key', '');
            $body = str_replace(
                array('{name}', '{api_key}', '{secret_key}', '{expire}', '{site}', '{domain}'),
                array($key['name'], $key['api_key'], $key['secret_key'], !empty($key['expire_at']) ? $key['expire_at'] : '永久', sl_site_url(), sl_host()),
                $tpl
            );
            $err = '';
            $from = '';
            if (sl_mail_send($key['email'], '您的 ' . sl_site_name() . ' API 密钥信息', $body, $err, $from)) {
                $notice = '凭证邮件已由 ' . $from . ' 发送至 ' . $key['email'];
            } else {
                $notice = '发送失败：' . $err;
                $noticeType = 'err';
            }
        }
    }
}

$key2 = $store->get('api_keys', $id);
if ($key2) { $key = $key2; }
$state = 'ok';
if (empty($key['is_active'])) { $state = 'disabled'; }
if (!empty($key['ban_reason'])) { $state = 'banned'; }
if (!empty($key['expire_at']) && strtotime($key['expire_at']) <= time()) { $state = 'expired'; }

$salt = isset($GLOBALS['SL_CFG']['api_salt']) ? $GLOBALS['SL_CFG']['api_salt'] : '';
$styleArr = array();
foreach (explode(',', isset($key['allowed_styles']) ? (string)$key['allowed_styles'] : 'go,g,s') as $sv) { $sv = trim($sv); if ($sv !== '') { $styleArr[] = $sv; } }
$lengthModeArr = explode(',', (string)$key['length_mode']);
$modeArr = explode(',', (string)$key['allowed_redirect_modes']);

sl_admin_head('密钥详情', 'key_edit');
sl_admin_page_title('密钥详情 #' . $id, $key['name'], '<a class="adm-btn" href="' . sl_h(sl_admin_url_p('keys')) . '">返回列表</a>');
if ($notice !== '') { echo '<div class="adm-alert adm-alert-' . ($noticeType === 'err' ? 'err' : 'ok') . '">' . sl_h($notice) . '</div>'; }
?>
<div class="adm-card">
    <div class="adm-card-title">调用凭证</div>
    <div class="adm-card-sub">Secret Key 等同于密码，请勿提交到公开代码仓库或前端页面。当前状态：<?php echo sl_status_badge($state); ?></div>
    <table class="adm-kv">
        <tr><td class="k">API Key</td><td><span class="adm-code" id="apikey"><?php echo sl_h($key['api_key']); ?></span> <?php echo sl_admin_copy_button($key['api_key']); ?></td></tr>
        <tr><td class="k">Secret Key</td><td><span class="adm-code" id="secret"><?php echo sl_h($key['secret_key']); ?></span> <?php echo sl_admin_copy_button($key['secret_key']); ?></td></tr>
        <tr><td class="k">签名盐（api_salt）</td><td><span class="adm-code"><?php echo sl_h($salt); ?></span> <?php echo sl_admin_copy_button($salt); ?></td></tr>
        <tr><td class="k">状态</td><td><?php echo sl_status_badge($state); ?><?php if (!empty($key['ban_reason'])): ?> <span class="muted small"><?php echo sl_h($key['ban_reason']); ?><?php if (!empty($key['ban_expire'])): ?>（至 <?php echo sl_h($key['ban_expire']); ?>）<?php endif; ?></span><?php endif; ?></td></tr>
        <tr><td class="k">创建时间</td><td><?php echo sl_h($key['created_at']); ?></td></tr>
        <tr><td class="k">到期时间</td><td><?php echo !empty($key['expire_at']) ? sl_h($key['expire_at']) : '永久有效'; ?></td></tr>
    </table>
    <div class="adm-form-actions">
        <form method="post" action="<?php echo sl_h(sl_admin_url_p('key_edit', 'id=' . $id)); ?>" style="display:inline;" onsubmit="return slConfirm('重新生成后旧 Secret 立即失效，确定继续吗？', this);">
            <input type="hidden" name="do" value="regen" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
            <button type="submit" class="adm-btn">重新生成 Secret</button>
        </form>
        <form method="post" action="<?php echo sl_h(sl_admin_url_p('key_edit', 'id=' . $id)); ?>" style="display:inline;">
            <input type="hidden" name="do" value="sendmail" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
            <button type="submit" class="adm-btn">发送凭证邮件</button>
        </form>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-title">编辑密钥配置</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('key_edit', 'id=' . $id)); ?>">
        <input type="hidden" name="do" value="save" />
        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row"><label for="name">密钥名称</label><div class="adm-form-ctl"><input type="text" id="name" name="name" value="<?php echo sl_h($key['name']); ?>" maxlength="128" /></div></div>
        <div class="adm-form-row"><label for="email">通知邮箱</label><div class="adm-form-ctl"><input type="text" id="email" name="email" value="<?php echo sl_h($key['email']); ?>" /></div></div>
        <div class="adm-form-row"><label for="domain_whitelist">来源域名白名单</label><div class="adm-form-ctl"><textarea id="domain_whitelist" name="domain_whitelist"><?php echo sl_h($key['domain_whitelist']); ?></textarea><span class="hint">每行一个，支持 *.example.com。</span></div></div>
        <div class="adm-form-row"><label for="blacklist_domains">目标域名黑名单</label><div class="adm-form-ctl"><textarea id="blacklist_domains" name="blacklist_domains"><?php echo sl_h($key['blacklist_domains']); ?></textarea></div></div>
        <div class="adm-form-row"><label>允许的短码长度</label><div class="adm-form-ctl">
            <?php foreach (sl_length_modes() as $k => $rg): ?>
            <label class="inline"><input type="checkbox" name="length_modes[]" value="<?php echo $k; ?>"<?php echo in_array((string)$k, $lengthModeArr, true) ? ' checked="checked"' : ''; ?> /><?php echo $rg[0] . '-' . $rg[1]; ?> 位</label>&nbsp;
            <?php endforeach; ?>
        </div></div>
        <div class="adm-form-row"><label>允许的跳转方式</label><div class="adm-form-ctl">
            <?php foreach (array(0 => '直接跳转', 1 => '自定义 HTML', 2 => 'JS', 3 => '弹窗', 4 => '倒计时') as $k => $v): ?>
            <label class="inline"><input type="checkbox" name="modes[]" value="<?php echo $k; ?>"<?php echo in_array((string)$k, $modeArr, true) ? ' checked="checked"' : ''; ?> /><?php echo sl_h($v); ?></label>&nbsp;
            <?php endforeach; ?>
        </div></div>
        <div class="adm-form-row"><label>允许的短链形式</label><div class="adm-form-ctl">
            <?php foreach (sl_link_styles() as $sk => $sv): ?>
            <label class="inline"><input type="checkbox" name="styles[]" value="<?php echo $sk; ?>"<?php echo in_array($sk, $styleArr, true) ? ' checked="checked"' : ''; ?><?php echo sl_link_style_allowed($sk) ? '' : ' disabled="disabled"'; ?> /><?php echo sl_h($sv); ?></label>&nbsp;
            <?php endforeach; ?>
            <span class="hint">可多选；灰色项表示站点已停用该形式。</span>
        </div></div>
        <div class="adm-form-row"><label for="default_style">默认短链形式</label><div class="adm-form-ctl"><select id="default_style" name="default_style"><option value="">跟随站点默认</option><?php foreach (sl_link_styles() as $sk => $sv): ?><option value="<?php echo $sk; ?>"<?php echo (isset($key['default_style']) ? $key['default_style'] : '') === $sk ? ' selected="selected"' : ''; ?>><?php echo sl_h($sv); ?></option><?php endforeach; ?></select></div></div>
        <div class="adm-form-row"><label>权限</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="allow_custom_code" value="1"<?php echo !empty($key['allow_custom_code']) ? ' checked="checked"' : ''; ?> /> 允许自定义短码</label>&nbsp;
            <label class="inline"><input type="checkbox" name="allow_set_pwd" value="1"<?php echo !empty($key['allow_set_pwd']) ? ' checked="checked"' : ''; ?> /> 允许设置密码</label>&nbsp;
            <label class="inline"><input type="checkbox" name="allow_fields" value="1"<?php echo (!isset($key['allow_fields']) || !empty($key['allow_fields'])) ? ' checked="checked"' : ''; ?> /> 允许 fields 自选返回字段</label>
        </div></div>
        <div class="adm-form-row"><label for="expire_at">到期时间</label><div class="adm-form-ctl"><input type="text" id="expire_at" name="expire_at" value="<?php echo sl_h($key['expire_at']); ?>" placeholder="YYYY-MM-DD HH:MM:SS，留空永久" /></div></div>
        <div class="adm-form-row"><label for="notes">备注</label><div class="adm-form-ctl"><textarea id="notes" name="notes"><?php echo sl_h($key['notes']); ?></textarea></div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存配置</button></div>
    </form>
</div>

<div class="adm-card">
    <div class="adm-card-title">封禁与删除</div>
    <div class="adm-card-sub">封禁后该密钥调用 API 将返回 403，到期后自动恢复（临时封禁）。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('key_edit', 'id=' . $id)); ?>" style="margin-bottom:12px;">
        <input type="hidden" name="do" value="ban" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>封禁时长（分钟）</label><input type="text" name="ban_minutes" value="60" /></div>
            <div class="adm-form-item adm-form-item-last"><label>原因</label><input type="text" name="ban_reason" maxlength="200" /></div>
        </div>
        <label class="inline"><input type="checkbox" name="ban_perm" value="1" /> 永久封禁</label>
        <div class="adm-form-actions">
            <button type="submit" class="adm-btn adm-btn-danger">执行封禁</button>
            <?php if ($state === 'banned'): ?><button type="submit" name="do" value="unban" class="adm-btn">解除封禁</button><?php endif; ?>
        </div>
    </form>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('key_edit', 'id=' . $id)); ?>" onsubmit="return slConfirm('删除后使用该密钥的程序将无法调用 API，确定删除吗？', this);">
        <input type="hidden" name="do" value="delete" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn adm-btn-danger">删除该密钥</button>
    </form>
</div>
<?php sl_admin_foot(); ?>

