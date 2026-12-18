<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$id = isset($_GET['id']) ? (int)$_GET['id'] : (isset($_POST['id']) ? (int)$_POST['id'] : 0);
$link = $id > 0 ? $store->get('short_links', $id) : null;
if (!$link) {
    sl_redirect(sl_admin_url_p('links', 'err=notfound'));
    exit;
}

$errMsg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    if (!sl_csrf_check()) {
        sl_redirect(sl_admin_url_p('link_edit', 'id=' . $id . '&err=csrf'));
        exit;
    }
    if ($do === 'save') {
        $url = isset($_POST['url']) ? trim((string)$_POST['url']) : '';
        $code = isset($_POST['short_code']) ? trim((string)$_POST['short_code']) : '';
        $maxVisits = isset($_POST['max_visits']) ? (int)$_POST['max_visits'] : 0;
        $expireAt = isset($_POST['expire_at']) ? trim((string)$_POST['expire_at']) : '';
        $mode = isset($_POST['redirect_mode']) ? (int)$_POST['redirect_mode'] : 0;
        $content = isset($_POST['redirect_content']) ? (string)$_POST['redirect_content'] : '';
        $note = isset($_POST['note']) ? sl_strim((string)$_POST['note'], 255, '') : '';
        $status = isset($_POST['status']) ? (int)$_POST['status'] : 1;

        if (!sl_valid_url($url)) {
            $errMsg = '目标地址必须是有效的 http:// 或 https:// 链接';
        } elseif (sl_target_blocked($url)) {
            $errMsg = '该目标地址不允许使用（本机或内网地址）';
        } elseif ($code === '' || !sl_valid_code($code)) {
            $errMsg = '短码只能包含字母、数字、下划线和中划线，长度 1-190';
        } elseif (sl_is_reserved_code($code) && $code !== $link['short_code']) {
            $errMsg = '该短码为系统保留词，请更换';
        } else {
            $other = $store->findOne('short_links', array('short_code' => $code));
            if ($other && (int)$other['id'] !== $id) {
                $errMsg = '短码“' . $code . '”已被其它链接占用';
            } elseif ($mode == 1 && trim($content) === '') {
                $errMsg = '自定义 HTML 模式需要填写页面内容';
            } elseif ($mode == 2 && trim($content) === '') {
                $errMsg = '执行 JS 模式需要填写 JS 代码';
            } elseif ($expireAt !== '' && !sl_is_datetime($expireAt)) {
                $errMsg = '有效期格式应为 YYYY-MM-DD HH:MM:SS';
            }
        }

        if ($errMsg === '') {
            $data = array(
                'long_url' => $url,
                'short_code' => $code,
                'max_visits' => $maxVisits > 0 ? $maxVisits : 0,
                'redirect_mode' => $mode,
                'redirect_content' => $content,
                'status' => $status ? 1 : 0,
                'expire_at' => $expireAt !== '' ? date('Y-m-d H:i:s', strtotime($expireAt)) : null,
                'note' => $note,
                'updated_at' => sl_now()
            );
            if (!empty($_POST['pwd_clear'])) {
                $data['password'] = null;
            } elseif (isset($_POST['password']) && $_POST['password'] !== '') {
                $pwd = (string)$_POST['password'];
                $minPwd = (int)sl_config('password_min', 4);
                if (sl_strlen($pwd) < $minPwd) {
                    $errMsg = '访问密码至少 ' . $minPwd . ' 位';
                } else {
                    $data['password'] = sl_pw_hash($pwd);
                }
            }
            if ($errMsg === '') {
                $store->update('short_links', $id, $data);
                sl_redirect(sl_admin_url_p('link_edit', 'id=' . $id . '&ok=saved'));
                exit;
            }
        }
        if ($errMsg !== '') {
            $link = array_merge($link, array(
                'long_url' => $url, 'short_code' => $code, 'max_visits' => $maxVisits,
                'expire_at' => $expireAt, 'redirect_mode' => $mode, 'redirect_content' => $content,
                'note' => $note, 'status' => $status
            ));
        }
    } elseif ($do === 'ban') {
        $minutes = isset($_POST['ban_minutes']) ? (int)$_POST['ban_minutes'] : 0;
        $reason = isset($_POST['ban_reason']) ? sl_strim((string)$_POST['ban_reason'], 120, '') : '';
        $perm = isset($_POST['ban_perm']) && $_POST['ban_perm'] === '1';
        if ($perm) {
            $store->update('short_links', $id, array('status' => 0, 'is_permanent_ban' => 1, 'ban_expire' => null, 'ban_reason' => $reason !== '' ? $reason : '管理员永久封禁', 'updated_at' => sl_now()));
        } elseif ($minutes > 0) {
            if ($minutes > 525600) { $minutes = 525600; }
            $store->update('short_links', $id, array('status' => 0, 'is_permanent_ban' => 0, 'ban_expire' => date('Y-m-d H:i:s', time() + $minutes * 60), 'ban_reason' => $reason !== '' ? $reason : '管理员临时封禁', 'updated_at' => sl_now()));
        } else {
            sl_redirect(sl_admin_url_p('link_edit', 'id=' . $id . '&err=invalid'));
            exit;
        }
        sl_redirect(sl_admin_url_p('link_edit', 'id=' . $id . '&ok=banned'));
        exit;
    } elseif ($do === 'unban') {
        $store->update('short_links', $id, array('status' => 1, 'is_permanent_ban' => 0, 'ban_expire' => null, 'ban_reason' => null, 'updated_at' => sl_now()));
        sl_redirect(sl_admin_url_p('link_edit', 'id=' . $id . '&ok=unbanned'));
        exit;
    } elseif ($do === 'delete') {
        sl_delete_link($id);
        sl_redirect(sl_admin_url_p('links', 'ok=deleted'));
        exit;
    }
}

$link2 = $store->get('short_links', $id);
if ($link2) { $link = $link2; }
$st = sl_link_state($link, false);
$shortUrl = sl_short_url($link['short_code']);
$stateText = $st['state'];

sl_admin_head('编辑短链接', 'link_edit');
sl_admin_page_title('编辑短链接 #' . $id, '短码 ' . $link['short_code'], '<a class="adm-btn" href="' . sl_h(sl_admin_url_p('links')) . '">返回列表</a> <a class="adm-btn" href="' . sl_h($shortUrl) . '" target="_blank">打开短链</a> <a class="adm-btn" href="' . sl_h(sl_url('stats.php?c=' . rawurlencode($link['short_code']))) . '" target="_blank">查看统计</a>');
if ($errMsg !== '') { echo '<div class="adm-alert adm-alert-err">' . sl_h($errMsg) . '</div>'; }
?>
<div class="adm-card">
    <div class="adm-card-title">短链接信息</div>
    <div class="adm-card-sub">创建于 <?php echo sl_h($link['created_at']); ?>，累计访问 <?php echo (int)$link['visits']; ?> 次<?php if (!empty($link['last_visit_at'])): ?>，最近访问 <?php echo sl_h($link['last_visit_at']); ?><?php endif; ?></div>
    <table class="adm-kv">
        <tr><td class="k">短链接地址</td><td><span class="adm-code"><?php echo sl_h($shortUrl); ?></span> <?php echo sl_admin_copy_button($shortUrl); ?></td></tr>
        <?php foreach (sl_short_url_variants($link['short_code']) as $vk => $vv): if ($vv === $shortUrl) { continue; } ?>
        <tr><td class="k">形式 <?php echo sl_h($vk); ?></td><td><span class="adm-code"><?php echo sl_h($vv); ?></span> <?php echo sl_admin_copy_button($vv); ?></td></tr>
        <?php endforeach; ?>
        <tr><td class="k">当前状态</td><td><?php echo sl_status_badge($stateText); ?> <?php if ($st['message'] !== ''): ?><span class="muted small"><?php echo sl_h($st['message']); ?></span><?php endif; ?></td></tr>
        <?php if (!empty($link['last_ip'])): ?><tr><td class="k">最近访问 IP</td><td><?php echo sl_h($link['last_ip']); ?></td></tr><?php endif; ?>
        <?php if (!empty($link['created_by_key_id'])): ?><tr><td class="k">来源密钥 ID</td><td><?php echo (int)$link['created_by_key_id']; ?></td></tr><?php endif; ?>
    </table>
</div>

<div class="adm-card">
    <div class="adm-card-title">修改短链接</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('link_edit', 'id=' . $id)); ?>">
        <input type="hidden" name="do" value="save" />
        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row">
            <label for="url">目标地址 *</label>
            <div class="adm-form-ctl"><input type="text" id="url" name="url" value="<?php echo sl_h($link['long_url']); ?>" /></div>
        </div>
        <div class="adm-form-row">
            <label for="short_code">短码 *</label>
            <div class="adm-form-ctl"><input type="text" id="short_code" name="short_code" value="<?php echo sl_h($link['short_code']); ?>" /><span class="hint">修改短码后旧地址立即失效，请谨慎操作。</span></div>
        </div>
        <div class="adm-form-row">
            <label for="password">重置访问密码</label>
            <div class="adm-form-ctl">
                <input type="password" id="password" name="password" value="" placeholder="留空表示不修改" />
                <label class="inline"><input type="checkbox" name="pwd_clear" value="1" /> 清除现有密码</label>
                <span class="hint">当前<?php echo empty($link['password']) ? '未设置密码' : '已设置密码（已加密保存）'; ?>。</span>
            </div>
        </div>
        <div class="adm-form-row">
            <label for="max_visits">最大访问次数</label>
            <div class="adm-form-ctl"><input type="text" id="max_visits" name="max_visits" value="<?php echo (int)$link['max_visits'] > 0 ? (int)$link['max_visits'] : ''; ?>" placeholder="0 或留空不限" /></div>
        </div>
        <div class="adm-form-row">
            <label for="expire_at">失效时间</label>
            <div class="adm-form-ctl"><input type="text" id="expire_at" name="expire_at" value="<?php echo sl_h($link['expire_at']); ?>" placeholder="YYYY-MM-DD HH:MM:SS，留空永久有效" /><span class="hint">到点后自动失效，访客会看到“已失效”提示。</span></div>
        </div>
        <div class="adm-form-row">
            <label for="redirect_mode">跳转方式</label>
            <div class="adm-form-ctl">
                <select id="redirect_mode" name="redirect_mode">
                    <?php foreach (array(0 => '直接跳转（HTTP 301/302）', 1 => '自定义 HTML 页面', 2 => '执行 JS 跳转', 3 => '弹窗提示后跳转', 4 => '倒计时页面后跳转') as $k => $v): ?>
                    <option value="<?php echo $k; ?>"<?php echo (int)$link['redirect_mode'] === $k ? ' selected="selected"' : ''; ?>><?php echo sl_h($v); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="adm-form-row">
            <label for="redirect_content">模式内容</label>
            <div class="adm-form-ctl"><textarea id="redirect_content" name="redirect_content"><?php echo sl_h($link['redirect_content']); ?></textarea><span class="hint">模式 1 / 2 必填；支持 {url} 占位符。</span></div>
        </div>
        <div class="adm-form-row">
            <label for="note">备注</label>
            <div class="adm-form-ctl"><input type="text" id="note" name="note" value="<?php echo sl_h(isset($link['note']) ? $link['note'] : ''); ?>" maxlength="255" /></div>
        </div>
        <div class="adm-form-row">
            <label for="status">启用状态</label>
            <div class="adm-form-ctl"><select id="status" name="status"><option value="1"<?php echo !empty($link['status']) ? ' selected="selected"' : ''; ?>>启用</option><option value="0"<?php echo empty($link['status']) ? ' selected="selected"' : ''; ?>>停用</option></select></div>
        </div>
        <div class="adm-form-actions">
            <button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存修改</button>
            <a class="adm-btn" href="<?php echo sl_h(sl_admin_url_p('links')); ?>">返回</a>
        </div>
    </form>
</div>

<div class="adm-card">
    <div class="adm-card-title">封禁与删除</div>
    <div class="adm-card-sub">封禁后访客无法访问；临时封禁到期自动解封。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('link_edit', 'id=' . $id)); ?>" style="margin-bottom:14px;">
        <input type="hidden" name="do" value="ban" />
        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>封禁时长（分钟）</label><input type="text" name="ban_minutes" value="60" /></div>
            <div class="adm-form-item adm-form-item-last"><label>封禁原因（可选）</label><input type="text" name="ban_reason" maxlength="120" placeholder="例如：违规内容" /></div>
        </div>
        <label class="inline"><input type="checkbox" name="ban_perm" value="1" /> 永久封禁（忽略上方分钟数）</label>
        <div class="adm-form-actions">
            <button type="submit" class="adm-btn adm-btn-danger">执行封禁</button>
            <?php if ($stateText === 'banned'): ?>
            <button type="submit" name="do" value="unban" class="adm-btn">解除封禁</button>
            <?php endif; ?>
        </div>
    </form>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('link_edit', 'id=' . $id)); ?>" onsubmit="return slConfirm('删除后无法恢复，确定删除该短链吗？', this);">
        <input type="hidden" name="do" value="delete" />
        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn adm-btn-danger">删除该短链接</button>
    </form>
</div>
<?php sl_admin_foot(); ?>

