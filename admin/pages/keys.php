<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$act = isset($_GET['act']) ? (string)$_GET['act'] : 'list';
$errMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('keys', 'err=csrf')); exit; }
    if ($do === 'create') {
        $name = isset($_POST['name']) ? trim((string)$_POST['name']) : '';
        if ($name === '') { $name = '密钥 ' . date('YmdHis'); }
        $email = isset($_POST['email']) ? trim((string)$_POST['email']) : '';
        if ($email !== '' && !sl_valid_email($email)) {
            sl_redirect(sl_admin_url_p('keys', 'act=new&err=email'));
            exit;
        }
        $modes = isset($_POST['modes']) && is_array($_POST['modes']) ? $_POST['modes'] : array('0');
        $modeStr = implode(',', array_map('intval', $modes));
        $lengthModes = isset($_POST['length_modes']) && is_array($_POST['length_modes']) ? $_POST['length_modes'] : array('1');
        $lengthStr = implode(',', array_map('intval', $lengthModes));
        $apiKey = 'ak_' . sl_random_str(28, 'abcdefghijklmnopqrstuvwxyz0123456789');
        while ($store->findOne('api_keys', array('api_key' => $apiKey))) {
            $apiKey = 'ak_' . sl_random_str(28, 'abcdefghijklmnopqrstuvwxyz0123456789');
        }
        $secret = sl_random_str(44, 'abcdefghijklmnopqrstuvwxyz0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ');
        $expireAt = isset($_POST['expire_at']) && trim($_POST['expire_at']) !== '' ? trim($_POST['expire_at']) : null;
        if ($expireAt !== null) {
            if (!sl_is_datetime($expireAt)) { sl_redirect(sl_admin_url_p('keys', 'act=new&err=invalid')); exit; }
            $expireAt = date('Y-m-d H:i:s', strtotime($expireAt));
        }
        $styles = isset($_POST['styles']) && is_array($_POST['styles']) ? $_POST['styles'] : array();
        $styleOk = array();
        foreach ($styles as $sv) { $sv = trim((string)$sv); if (sl_link_style_valid($sv) && sl_link_style_allowed($sv)) { $styleOk[] = $sv; } }
        $styleStr = count($styleOk) ? implode(',', $styleOk) : 'go';
        $defStyle = isset($_POST['default_style']) ? trim((string)$_POST['default_style']) : '';
        if (!sl_link_style_valid($defStyle) || !in_array($defStyle, $styleOk, true)) { $defStyle = ''; }
        $row = array(
            'api_key' => $apiKey,
            'secret_key' => $secret,
            'domain_whitelist' => isset($_POST['domain_whitelist']) ? trim((string)$_POST['domain_whitelist']) : '',
            'length_mode' => $lengthStr !== '' ? $lengthStr : '1',
            'is_active' => 1,
            'ban_reason' => null,
            'ban_expire' => null,
            'email' => $email !== '' ? $email : null,
            'expire_at' => $expireAt,
            'allow_custom_code' => !empty($_POST['allow_custom_code']) ? 1 : 0,
            'allow_set_pwd' => !empty($_POST['allow_set_pwd']) ? 1 : 0,
            'blacklist_domains' => isset($_POST['blacklist_domains']) ? trim((string)$_POST['blacklist_domains']) : '',
            'allowed_redirect_modes' => $modeStr !== '' ? $modeStr : '0',
            'allowed_styles' => $styleStr,
            'default_style' => $defStyle,
            'allow_fields' => !empty($_POST['allow_fields']) ? 1 : 0,
            'notes' => isset($_POST['notes']) ? sl_strim((string)$_POST['notes'], 1000, '') : '',
            'name' => sl_strim($name, 128, ''),
            'created_at' => sl_now()
        );
        try {
            $newId = $store->insert('api_keys', $row);
        } catch (Exception $e) {
            sl_redirect(sl_admin_url_p('keys', 'err=dbfail'));
            exit;
        }
        $msg = '';
        $mtype = 'ok';
        if (!empty($_POST['send_email']) && $email !== '') {
            if (count(sl_smtp_pool()) > 0) {
                $tpl = (string)sl_config('email_template_new_key', '');
                $body = str_replace(
                    array('{name}', '{api_key}', '{secret_key}', '{expire}', '{site}', '{domain}'),
                    array($name, $apiKey, $secret, $expireAt ? $expireAt : '永久', sl_site_url(), sl_host()),
                    $tpl
                );
                $err = '';
                $from = '';
                $sent = sl_mail_send($email, '您的 ' . sl_site_name() . ' API 密钥已创建', $body, $err, $from);
                if (!$sent) { $msg = '密钥已创建，但邮件发送失败：' . $err; $mtype = 'err'; }
                else { $msg = '密钥已创建，凭证邮件已由 ' . $from . ' 发送至 ' . $email; }
            } else {
                $msg = '密钥已创建，但没有可用的发信邮箱，邮件未发送';
                $mtype = 'err';
            }
        }
        $extra = 'id=' . (int)$newId . '&ok=created';
        if ($msg !== '') { $extra .= '&msg=' . rawurlencode($msg) . '&mtype=' . $mtype; }
        sl_redirect(sl_admin_url_p('key_edit', $extra));
        exit;
    } elseif ($do === 'toggle') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $row = $store->get('api_keys', $id);
        if (!$row) { sl_redirect(sl_admin_url_p('keys', 'err=notfound')); exit; }
        $store->update('api_keys', $id, array('is_active' => empty($row['is_active']) ? 1 : 0));
        sl_redirect(sl_admin_url_p('keys', 'ok=toggled'));
        exit;
    } elseif ($do === 'delete') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        if (!$store->get('api_keys', $id)) { sl_redirect(sl_admin_url_p('keys', 'err=notfound')); exit; }
        $store->delete('api_keys', $id);
        sl_redirect(sl_admin_url_p('keys', 'ok=deleted'));
        exit;
    }
}

if ($act === 'new') {
    sl_admin_head('新建 API 密钥', 'keys');
    sl_admin_page_title('新建 API 密钥', '为第三方程序创建调用凭证，可按密钥限制权限', '<a class="adm-btn" href="' . sl_h(sl_admin_url_p('keys')) . '">返回列表</a>');
    if (isset($_GET['err'])) {
        $m = $_GET['err'] === 'email' ? '邮箱格式不正确' : '提交的数据不正确';
        echo '<div class="adm-alert adm-alert-err">' . sl_h($m) . '</div>';
    }
?>
<div class="adm-card">
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('keys')); ?>">
        <input type="hidden" name="do" value="create" />
        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row"><label for="name">密钥名称 *</label><div class="adm-form-ctl"><input type="text" id="name" name="name" value="" maxlength="128" placeholder="例如：官网短链 / 合作方 A" /></div></div>
        <div class="adm-form-row"><label for="email">通知邮箱</label><div class="adm-form-ctl"><input type="text" id="email" name="email" value="" placeholder="用于接收密钥与到期提醒，可不填" /></div></div>
        <div class="adm-form-row"><label for="domain_whitelist">来源域名白名单</label><div class="adm-form-ctl"><textarea id="domain_whitelist" name="domain_whitelist" placeholder="每行一个域名，留空不限制；支持 *.example.com"></textarea><span class="hint">API 请求的 Origin/Referer 域名需匹配；留空表示允许所有来源。</span></div></div>
        <div class="adm-form-row"><label for="blacklist_domains">目标域名黑名单</label><div class="adm-form-ctl"><textarea id="blacklist_domains" name="blacklist_domains" placeholder="每行一个域名，命中则拒绝创建"></textarea></div></div>
        <div class="adm-form-row"><label>允许的短码长度</label><div class="adm-form-ctl">
            <?php foreach (sl_length_modes() as $k => $rg): ?>
            <label class="inline"><input type="checkbox" name="length_modes[]" value="<?php echo $k; ?>"<?php echo $k === 1 ? ' checked="checked"' : ''; ?> /><?php echo $rg[0] . '-' . $rg[1]; ?> 位</label>&nbsp;
            <?php endforeach; ?>
            <span class="hint">仅限制“自定义短码”的长度；自动生成短码使用系统默认长度。</span>
        </div></div>
        <div class="adm-form-row"><label>允许的跳转方式</label><div class="adm-form-ctl">
            <?php foreach (array(0 => '直接跳转', 1 => '自定义 HTML', 2 => 'JS 跳转', 3 => '弹窗', 4 => '倒计时') as $k => $v): ?>
            <label class="inline"><input type="checkbox" name="modes[]" value="<?php echo $k; ?>"<?php echo $k === 0 ? ' checked="checked"' : ''; ?> /><?php echo sl_h($v); ?></label>&nbsp;
            <?php endforeach; ?>
        </div></div>
        <div class="adm-form-row"><label>允许的短链形式</label><div class="adm-form-ctl">
            <?php foreach (sl_link_styles() as $sk => $sv): ?>
            <label class="inline"><input type="checkbox" name="styles[]" value="<?php echo $sk; ?>"<?php echo sl_link_style_allowed($sk) ? ' checked="checked"' : ' disabled="disabled"'; ?> /><?php echo sl_h($sv); ?></label>&nbsp;
            <?php endforeach; ?>
            <span class="hint">可多选；灰色项表示站点已在“系统设置 → 短链规则”中停用该形式。</span>
        </div></div>
        <div class="adm-form-row"><label for="default_style">默认短链形式</label><div class="adm-form-ctl"><select id="default_style" name="default_style"><option value="">跟随站点默认</option><?php foreach (sl_link_styles() as $sk => $sv): ?><option value="<?php echo $sk; ?>"><?php echo sl_h($sv); ?></option><?php endforeach; ?></select><span class="hint">调用 create 未传 style 时使用。</span></div></div>
        <div class="adm-form-row"><label>权限</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="allow_custom_code" value="1" checked="checked" /> 允许自定义短码</label>&nbsp;
            <label class="inline"><input type="checkbox" name="allow_set_pwd" value="1" checked="checked" /> 允许设置访问密码</label>&nbsp;
            <label class="inline"><input type="checkbox" name="allow_fields" value="1" checked="checked" /> 允许 fields 自选返回字段</label>
        </div></div>
        <div class="adm-form-row"><label for="expire_at">到期时间</label><div class="adm-form-ctl"><input type="text" id="expire_at" name="expire_at" value="" placeholder="YYYY-MM-DD HH:MM:SS，留空永久" /></div></div>
        <div class="adm-form-row"><label for="notes">备注</label><div class="adm-form-ctl"><textarea id="notes" name="notes"></textarea></div></div>
        <div class="adm-form-row"><label>创建后</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="send_email" value="1" /> 将 API Key / Secret 发送到通知邮箱（需先配置 SMTP）</label></div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">创建密钥</button> <a class="adm-btn" href="<?php echo sl_h(sl_admin_url_p('keys')); ?>">取消</a></div>
    </form>
</div>
<?php
    sl_admin_foot();
    exit;
}

$all = $store->all('api_keys', array(), 'id DESC', 0, 0);
sl_admin_head('API 密钥管理', 'keys');
sl_admin_page_title('API 密钥管理', '共 ' . count($all) . ' 个密钥', '<a class="adm-btn adm-btn-primary" href="' . sl_h(sl_admin_url_p('keys', 'act=new')) . '">+ 新建密钥</a>');
?>
<div class="adm-card">
    <?php if (empty($all)): ?>
        <div class="adm-empty">还没有 API 密钥，<a href="<?php echo sl_h(sl_admin_url_p('keys', 'act=new')); ?>">立即创建</a></div>
    <?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>ID</th><th>名称</th><th>API Key</th><th>状态</th><th>权限</th><th>创建时间</th><th>操作</th></tr>
            <?php foreach ($all as $k):
                $state = 'ok';
                if (!empty($k['ban_reason']) && (empty($k['ban_expire']) || strtotime($k['ban_expire']) > time())) { $state = 'banned'; }
                elseif (!empty($k['expire_at']) && strtotime($k['expire_at']) <= time()) { $state = 'expired'; }
                elseif (empty($k['is_active'])) { $state = 'disabled'; }
            ?>
            <tr>
                <td><?php echo (int)$k['id']; ?></td>
                <td><?php echo sl_h($k['name']); ?><?php if (!empty($k['email'])): ?><br /><span class="muted small"><?php echo sl_h($k['email']); ?></span><?php endif; ?></td>
                <td class="code"><?php echo sl_h($k['api_key']); ?></td>
                <td><?php echo sl_status_badge($state); ?></td>
                <td class="small"><?php echo !empty($k['allow_custom_code']) ? '自定义码 ' : ''; ?><?php echo !empty($k['allow_set_pwd']) ? '密码 ' : ''; ?>模式 <?php echo sl_h($k['allowed_redirect_modes']); ?></td>
                <td class="nowrap"><?php echo sl_h($k['created_at']); ?></td>
                <td class="ops">
                    <a href="<?php echo sl_h(sl_admin_url_p('key_edit', 'id=' . (int)$k['id'])); ?>">详情</a>
                    <form method="post" action="<?php echo sl_h(sl_admin_url_p('keys')); ?>">
                        <input type="hidden" name="do" value="toggle" /><input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
                        <button type="submit" class="adm-btn adm-btn-sm"><?php echo empty($k['is_active']) ? '启用' : '停用'; ?></button>
                    </form>
                    <form method="post" action="<?php echo sl_h(sl_admin_url_p('keys')); ?>" onsubmit="return slConfirm('删除密钥后，使用该密钥的程序将无法调用 API，确定删除吗？', this);">
                        <input type="hidden" name="do" value="delete" /><input type="hidden" name="id" value="<?php echo (int)$k['id']; ?>" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
                        <button type="submit" class="adm-btn adm-btn-sm adm-btn-danger">删除</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>
<div class="adm-card">
    <div class="adm-card-title">签名算法</div>
    <div class="adm-card-code">
        <span class="adm-code">sign = md5(api_key + timestamp + secret_key + api_salt)</span>
    </div>
    <p class="muted small" style="margin-top:8px;">api_salt 可在“系统设置 → 安全与 API”中查看；timestamp 为 Unix 秒级时间戳，允许误差由系统设置控制。详细说明见 <a href="<?php echo sl_h(sl_url('docs.php')); ?>" target="_blank">API 文档</a>。</p>
</div>
<?php sl_admin_foot(); ?>

