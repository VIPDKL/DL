<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('stats', 'err=csrf')); exit; }
    if (isset($_POST['do']) && $_POST['do'] === 'clear_logs') {
        $store->deleteWhere('visit_logs', array());
        $store->deleteWhere('login_logs', array());
        sl_redirect(sl_admin_url_p('stats', 'ok=cleared'));
        exit;
    }
}

$days = 30;
$dayMap = array();
$rows = $store->all('stats_daily', array(), 'day ASC', 400, 0);
foreach ($rows as $r) { $dayMap[$r['day']] = $r; }

$chart = array();
$maxV = 1;
$sumV = 0;
for ($i = $days - 1; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime('-' . $i . ' day'));
    $v = isset($dayMap[$day]) ? (int)$dayMap[$day]['visits'] : 0;
    $sumV += $v;
    if ($v > $maxV) { $maxV = $v; }
    $chart[] = array('day' => $day, 'visits' => $v, 'links' => isset($dayMap[$day]) ? (int)$dayMap[$day]['links'] : 0);
}
$top = $store->all('short_links', array(), 'visits DESC', 20, 0);
$visitLogs = array();
if (sl_config('log_visits')) {
    $visitLogs = $store->all('visit_logs', array(), 'id DESC', 100, 0);
}
$loginLogs = $store->all('login_logs', array(), 'id DESC', 20, 0);

sl_admin_head('访问统计', 'stats');
sl_admin_page_title('访问统计', '最近 30 天共 ' . $sumV . ' 次访问');
?>
<div class="adm-card">
    <div class="adm-card-title">最近 30 天访问趋势</div>
    <div class="adm-chart" style="height:150px;">
        <?php foreach ($chart as $i => $c):
            $h = $maxV > 0 ? (int)round($c['visits'] / $maxV * 100) : 0;
            if ($c['visits'] > 0 && $h < 2) { $h = 2; }
        ?>
        <div class="adm-chart-bar" style="width:2.6%;margin-right:0.6%;">
            <div class="adm-chart-fill<?php echo $c['visits'] > 0 ? ' adm-chart-fill-top' : ''; ?>" style="height:<?php echo $h; ?>px;"></div>
            <?php if ($i % 3 === 0): ?><div class="adm-chart-day"><?php echo sl_h(date('m-d', strtotime($c['day']))); ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
        <div class="clear"></div>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-title">每日明细</div>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>日期</th><th>访问量</th><th>新建短链</th><th>API 调用</th></tr>
            <?php for ($i = 0; $i < count($chart); $i++): $c = $chart[$i]; ?>
            <tr><td><?php echo sl_h($c['day']); ?></td><td><?php echo $c['visits']; ?></td><td><?php echo $c['links']; ?></td><td><?php echo isset($dayMap[$c['day']]) ? (int)$dayMap[$c['day']]['api_calls'] : 0; ?></td></tr>
            <?php endfor; ?>
        </table>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-title">短链接访问排行 TOP 20</div>
    <?php if (empty($top)): ?><div class="adm-empty">暂无数据</div><?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>#</th><th>短码</th><th>访问</th><th>状态</th><th>目标地址</th></tr>
            <?php $n = 1; foreach ($top as $t): $st = sl_link_state($t, false); ?>
            <tr><td><?php echo $n++; ?></td><td class="code"><a href="<?php echo sl_h(sl_short_url($t['short_code'])); ?>" target="_blank"><?php echo sl_h($t['short_code']); ?></a></td><td><?php echo (int)$t['visits']; ?></td><td><?php echo sl_status_badge($st['state']); ?></td><td class="url"><?php echo sl_h(sl_strim($t['long_url'], 60, '...')); ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="adm-card">
    <div class="adm-card-title">访问日志</div>
    <div class="adm-card-sub"><?php echo sl_config('log_visits') ? '显示最近 100 条（在系统设置中可关闭日志）' : '访问日志已在系统设置中关闭'; ?></div>
    <?php if (!sl_config('log_visits')): ?>
        <div class="adm-empty">未开启访问日志</div>
    <?php elseif (empty($visitLogs)): ?>
        <div class="adm-empty">暂无访问记录</div>
    <?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>时间</th><th>短码</th><th>IP</th><th>来源</th><th>UA</th></tr>
            <?php foreach ($visitLogs as $l): ?>
            <tr><td class="nowrap"><?php echo sl_h($l['created_at']); ?></td><td class="code"><?php echo sl_h($l['short_code']); ?></td><td class="nowrap"><?php echo sl_h($l['ip']); ?></td><td class="small"><?php echo sl_h(sl_strim($l['referer'], 40, '...')); ?></td><td class="small"><?php echo sl_h(sl_strim($l['ua'], 60, '...')); ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="adm-card">
    <div class="adm-card-title">登录记录</div>
    <div class="adm-card-sub">最近 20 次后台登录尝试</div>
    <?php if (empty($loginLogs)): ?><div class="adm-empty">暂无登录记录</div><?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>时间</th><th>用户名</th><th>IP</th><th>结果</th></tr>
            <?php foreach ($loginLogs as $l): ?>
            <tr><td class="nowrap"><?php echo sl_h($l['created_at']); ?></td><td><?php echo sl_h($l['username']); ?></td><td><?php echo sl_h($l['ip']); ?></td><td><?php echo !empty($l['success']) ? '<span class="adm-badge adm-badge-ok">成功</span>' : '<span class="adm-badge adm-badge-err">失败</span>'; ?></td></tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('stats')); ?>" onsubmit="return slConfirm('将清空全部访问日志与登录记录，确定继续吗？', this);" style="margin-top:12px;">
        <input type="hidden" name="do" value="clear_logs" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn adm-btn-danger">清空全部日志</button>
    </form>
</div>
<?php sl_admin_foot(); ?>

