<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$act = isset($_GET['act']) ? (string)$_GET['act'] : 'list';
$errMsg = '';
$form = array(
    'url' => '', 'code' => '', 'password' => '', 'max_visits' => '',
    'expire_days' => '', 'redirect_mode' => (int)sl_config('default_redirect', 301) === 302 ? 0 : 0,
    'redirect_content' => '', 'note' => ''
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
    if (!sl_csrf_check()) {
        sl_redirect(sl_admin_url_p('links', 'err=csrf'));
        exit;
    }
    if ($do === 'create') {
        $form['url'] = isset($_POST['url']) ? trim((string)$_POST['url']) : '';
        $form['code'] = isset($_POST['code']) ? trim((string)$_POST['code']) : '';
        $form['password'] = isset($_POST['password']) ? (string)$_POST['password'] : '';
        $form['max_visits'] = isset($_POST['max_visits']) ? (int)$_POST['max_visits'] : 0;
        $form['expire_days'] = isset($_POST['expire_days']) ? (int)$_POST['expire_days'] : 0;
        $form['redirect_mode'] = isset($_POST['redirect_mode']) ? (int)$_POST['redirect_mode'] : 0;
        $form['redirect_content'] = isset($_POST['redirect_content']) ? (string)$_POST['redirect_content'] : '';
        $form['note'] = isset($_POST['note']) ? (string)$_POST['note'] : '';
        $input = array(
            'url' => $form['url'],
            'code' => $form['code'],
            'password' => $form['password'],
            'max_visits' => $form['max_visits'],
            'expire_days' => $form['expire_days'],
            'redirect_mode' => $form['redirect_mode'],
            'redirect_content' => $form['redirect_content'],
            'note' => $form['note']
        );
        $row = sl_create_link($input, $errMsg);
        if ($row) {
            sl_redirect(sl_admin_url_p('link_edit', 'id=' . (int)$row['id'] . '&ok=created'));
            exit;
        }
        $act = 'new';
    } elseif ($do === 'delete') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $row = $store->get('short_links', $id);
        if (!$row) { sl_redirect(sl_admin_url_p('links', 'err=notfound')); exit; }
        if (!sl_delete_link($id)) { sl_redirect(sl_admin_url_p('links', 'err=dbfail')); exit; }
        sl_redirect(sl_admin_url_p('links', 'ok=deleted'));
        exit;
    } elseif ($do === 'toggle') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $row = $store->get('short_links', $id);
        if (!$row) { sl_redirect(sl_admin_url_p('links', 'err=notfound')); exit; }
        $newStatus = empty($row['status']) ? 1 : 0;
        $store->update('short_links', $id, array('status' => $newStatus, 'updated_at' => sl_now()));
        sl_redirect(sl_admin_url_p('links', 'ok=toggled'));
        exit;
    }
}

$q = isset($_GET['q']) ? trim((string)$_GET['q']) : '';
$filter = isset($_GET['state']) ? (string)$_GET['state'] : 'all';
$pg = isset($_GET['pg']) ? (int)$_GET['pg'] : 1;
if ($pg < 1) { $pg = 1; }
$perPage = 20;

$all = $store->all('short_links', array(), 'id DESC', 0, 0);
$rows = array();
foreach ($all as $r) {
    $st = sl_link_state($r);
    $r['_state'] = $st['state'];
    if ($q !== '') {
        $hay = strtolower($r['short_code'] . ' ' . $r['long_url'] . ' ' . (isset($r['note']) ? $r['note'] : ''));
        if (strpos($hay, strtolower($q)) === false) { continue; }
    }
    if ($filter !== 'all' && $r['_state'] !== $filter) { continue; }
    $rows[] = $r;
}
$total = count($rows);
$pages = $total > 0 ? (int)ceil($total / $perPage) : 1;
if ($pg > $pages) { $pg = $pages; }
$slice = array_slice($rows, ($pg - 1) * $perPage, $perPage);

function sl_links_pager($pg, $pages, $q, $filter, $total) {
    if ($pages <= 1) { return; }
    $base = sl_admin_url('index.php?p=links');
    $extra = '&q=' . rawurlencode($q) . '&state=' . rawurlencode($filter);
    echo '<div class="adm-pager">';
    if ($pg > 1) { echo '<a href="' . sl_h($base . '&pg=' . ($pg - 1) . $extra) . '">上一页</a>'; }
    $start = $pg - 3 > 1 ? $pg - 3 : 1;
    $end = $start + 6 < $pages ? $start + 6 : $pages;
    if ($start > 1) { echo '<a href="' . sl_h($base . '&pg=1' . $extra) . '">1</a><span class="total">…</span>'; }
    for ($i = $start; $i <= $end; $i++) {
        if ($i == $pg) { echo '<span class="cur">' . $i . '</span>'; }
        else { echo '<a href="' . sl_h($base . '&pg=' . $i . $extra) . '">' . $i . '</a>'; }
    }
    if ($end < $pages) { echo '<span class="total">…</span><a href="' . sl_h($base . '&pg=' . $pages . $extra) . '">' . $pages . '</a>'; }
    if ($pg < $pages) { echo '<a href="' . sl_h($base . '&pg=' . ($pg + 1) . $extra) . '">下一页</a>'; }
    echo '<span class="total">共 ' . $total . ' 条</span>';
    echo '</div>';
}

$needForm = ($act === 'new' || $errMsg !== '');
sl_admin_head($needForm ? '新建短链接' : '短链接管理', 'links');
if ($needForm) {
    sl_admin_page_title('新建短链接', '手动创建一条短链接，可设置密码、有效期与跳转方式', '<a class="adm-btn" href="' . sl_h(sl_admin_url_p('links')) . '">返回列表</a>');
    if ($errMsg !== '') { echo '<div class="adm-alert adm-alert-err">' . sl_h($errMsg) . '</div>'; }
?>
<div class="adm-card">
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('links')); ?>">
        <input type="hidden" name="do" value="create" />
        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row">
            <label for="url">目标地址 *</label>
            <div class="adm-form-ctl">
                <input type="text" id="url" name="url" value="<?php echo sl_h($form['url']); ?>" placeholder="https://example.com/very/long/url" />
                <span class="hint">必须以 http:// 或 https:// 开头；默认禁止本机与内网地址。</span>
            </div>
        </div>
        <div class="adm-form-row">
            <label for="code">自定义短码</label>
            <div class="adm-form-ctl">
                <input type="text" id="code" name="code" value="<?php echo sl_h($form['code']); ?>" placeholder="留空则自动生成" />
                <span class="hint">可用字母、数字、下划线、短横线，长度受系统设置限制；留空自动生成。</span>
            </div>
        </div>
        <div class="adm-form-row">
            <label for="password">访问密码</label>
            <div class="adm-form-ctl">
                <input type="password" id="password" name="password" value="<?php echo sl_h($form['password']); ?>" placeholder="留空表示不需要密码" />
                <span class="hint">设置后访问者需先输入密码才能跳转。</span>
            </div>
        </div>
        <div class="adm-form-row">
            <label for="max_visits">最大访问次数</label>
            <div class="adm-form-ctl">
                <input type="text" id="max_visits" name="max_visits" value="<?php echo (int)$form['max_visits'] > 0 ? (int)$form['max_visits'] : ''; ?>" placeholder="0 或留空表示不限" />
            </div>
        </div>
        <div class="adm-form-row">
            <label for="expire_days">有效期（天）</label>
            <div class="adm-form-ctl">
                <input type="text" id="expire_days" name="expire_days" value="<?php echo (int)$form['expire_days'] > 0 ? (int)$form['expire_days'] : ''; ?>" placeholder="0 或留空表示永久" />
            </div>
        </div>
        <div class="adm-form-row">
            <label for="redirect_mode">跳转方式</label>
            <div class="adm-form-ctl">
                <select id="redirect_mode" name="redirect_mode">
                    <option value="0"<?php echo $form['redirect_mode'] == 0 ? ' selected="selected"' : ''; ?>>直接跳转（HTTP 301/302）</option>
                    <option value="1"<?php echo $form['redirect_mode'] == 1 ? ' selected="selected"' : ''; ?>>自定义 HTML 页面</option>
                    <option value="2"<?php echo $form['redirect_mode'] == 2 ? ' selected="selected"' : ''; ?>>执行 JS 跳转</option>
                    <option value="3"<?php echo $form['redirect_mode'] == 3 ? ' selected="selected"' : ''; ?>>弹窗提示后跳转</option>
                    <option value="4"<?php echo $form['redirect_mode'] == 4 ? ' selected="selected"' : ''; ?>>倒计时页面后跳转</option>
                </select>
            </div>
        </div>
        <div class="adm-form-row">
            <label for="redirect_content">模式内容</label>
            <div class="adm-form-ctl">
                <textarea id="redirect_content" name="redirect_content" placeholder="模式 1 填写 HTML；模式 2 填写 JS 代码；模式 3/4 可留空使用默认模板"><?php echo sl_h($form['redirect_content']); ?></textarea>
                <span class="hint">仅模式 1、2 必须填写；支持 {url} 占位符。</span>
            </div>
        </div>
        <div class="adm-form-row">
            <label for="note">备注</label>
            <div class="adm-form-ctl">
                <input type="text" id="note" name="note" value="<?php echo sl_h($form['note']); ?>" maxlength="255" placeholder="仅后台可见，可不填" />
            </div>
        </div>
        <div class="adm-form-actions">
            <button type="submit" class="adm-btn adm-btn-primary">创建短链接</button>
            <a class="adm-btn" href="<?php echo sl_h(sl_admin_url_p('links')); ?>">取消</a>
        </div>
    </form>
</div>
<?php
} else {
    sl_admin_page_title('短链接管理', '共 ' . $total . ' 条记录' . ($q !== '' ? '，搜索“' . $q . '”' : ''), '<a class="adm-btn adm-btn-primary" href="' . sl_h(sl_admin_url_p('links', 'act=new')) . '">+ 新建短链接</a>');
?>
<div class="adm-card">
    <form method="get" action="<?php echo sl_h(sl_admin_url('index.php')); ?>" class="adm-filter">
        <input type="hidden" name="p" value="links" />
        <input type="text" name="q" value="<?php echo sl_h($q); ?>" placeholder="搜索短码 / 目标地址 / 备注" />
        <select name="state">
            <option value="all"<?php echo $filter === 'all' ? ' selected="selected"' : ''; ?>>全部状态</option>
            <option value="ok"<?php echo $filter === 'ok' ? ' selected="selected"' : ''; ?>>正常</option>
            <option value="disabled"<?php echo $filter === 'disabled' ? ' selected="selected"' : ''; ?>>已停用</option>
            <option value="banned"<?php echo $filter === 'banned' ? ' selected="selected"' : ''; ?>>已封禁</option>
            <option value="expired"<?php echo $filter === 'expired' ? ' selected="selected"' : ''; ?>>已过期</option>
            <option value="limit"<?php echo $filter === 'limit' ? ' selected="selected"' : ''; ?>>达上限</option>
        </select>
        <button type="submit" class="adm-btn">筛选</button>
        <?php if ($q !== '' || $filter !== 'all'): ?><a class="adm-btn adm-btn-sm" href="<?php echo sl_h(sl_admin_url_p('links')); ?>">清除</a><?php endif; ?>
    </form>
</div>

<div class="adm-card">
    <?php if (empty($slice)): ?>
        <div class="adm-empty">没有符合条件的短链接</div>
    <?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>ID</th><th>短码</th><th>目标地址</th><th>访问</th><th>状态</th><th>创建时间</th><th>操作</th></tr>
            <?php foreach ($slice as $r): ?>
            <tr>
                <td><?php echo (int)$r['id']; ?></td>
                <td class="code"><?php echo sl_h($r['short_code']); ?></td>
                <td class="url"><?php echo sl_h(sl_strim($r['long_url'], 60, '...')); ?><?php if (!empty($r['password'])): ?> <span class="adm-badge">密码</span><?php endif; ?></td>
                <td><?php echo (int)$r['visits']; ?><?php echo (int)$r['max_visits'] > 0 ? ' / ' . (int)$r['max_visits'] : ''; ?></td>
                <td><?php echo sl_status_badge($r['_state']); ?></td>
                <td class="nowrap"><?php echo sl_h($r['created_at']); ?></td>
                <td class="ops">
                    <a href="<?php echo sl_h(sl_short_url($r['short_code'])); ?>" target="_blank">打开</a>
                    <?php echo sl_admin_copy_button(sl_short_url($r['short_code'])); ?>
                    <a href="<?php echo sl_h(sl_admin_url_p('link_edit', 'id=' . (int)$r['id'])); ?>">编辑</a>
                    <form method="post" action="<?php echo sl_h(sl_admin_url_p('links')); ?>" onsubmit="return slConfirm('确定要切换该短链的启用状态吗？', this);">
                        <input type="hidden" name="do" value="toggle" />
                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>" />
                        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
                        <button type="submit" class="adm-btn adm-btn-sm"><?php echo empty($r['status']) ? '启用' : '停用'; ?></button>
                    </form>
                    <form method="post" action="<?php echo sl_h(sl_admin_url_p('links')); ?>" onsubmit="return slConfirm('删除后无法恢复，确定删除该短链吗？', this);">
                        <input type="hidden" name="do" value="delete" />
                        <input type="hidden" name="id" value="<?php echo (int)$r['id']; ?>" />
                        <input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
                        <button type="submit" class="adm-btn adm-btn-sm adm-btn-danger">删除</button>
                    </form>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php sl_links_pager($pg, $pages, $q, $filter, $total); ?>
    <?php endif; ?>
</div>
<?php } ?>
<?php sl_admin_foot(); ?>

