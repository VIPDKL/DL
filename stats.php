<?php
define('SL_ROOT', dirname(__FILE__));
require_once SL_ROOT . '/core/bootstrap.php';
require_once SL_ROOT . '/core/ui.php';
require_once SL_ROOT . '/core/links.php';

if (!sl_auth_user() && (sl_store()->getConfig('show_stats_page', '0') !== '1' || sl_store()->getConfig('stats_public', '1') !== '1')) {
    sl_error_page('统计未开放', '管理员已关闭公开统计页面。');
    exit;
}

if (sl_store()->getConfig('maintenance', '0') === '1' && !sl_auth_user()) {
    sl_status_header(503);
    sl_page_head('站点维护中');
    sl_page_header('');
    $mmsg = (string)sl_store()->getConfig('maintenance_msg', '');
    if (trim($mmsg) === '') { $mmsg = '## 站点维护中'; }
    echo '<div class="wrap main"><div class="card maintenance-card">' . sl_md($mmsg) . '</div></div>';
    sl_page_footer();
    exit;
}

$code = isset($_GET['c']) ? trim((string)$_GET['c']) : '';
$link = $code !== '' ? sl_get_link_by_code($code) : null;

if ($code !== '' && !$link) {
    sl_error_page('链接不存在', '没有找到该短链接的统计信息。');
    exit;
}

sl_page_head($link ? '链接统计' : '数据统计');
sl_page_header('stats.php');
?>
<div class="wrap main">
<?php if ($link): ?>
    <?php $state = sl_link_state($link); ?>
    <div class="card">
        <div class="card-title">短链接统计</div>
        <div class="card-sub">短码 <strong><?php echo sl_h($link['short_code']); ?></strong></div>
        <div class="stat-strip" style="margin-bottom:0">
            <div class="stat-item"><span class="stat-num"><?php echo number_format((int)$link['visits']); ?></span><span class="stat-label">累计访问</span></div>
            <div class="stat-item"><span class="stat-num"><?php echo (int)$link['max_visits'] > 0 ? number_format((int)$link['max_visits']) : '不限'; ?></span><span class="stat-label">最大访问</span></div>
            <div class="stat-item stat-item-last"><span class="stat-num" style="font-size:15px;padding-top:6px"><?php echo sl_h(sl_fmt_time($link['created_at'])); ?></span><span class="stat-label">创建时间</span></div>
        </div>
        <div class="result-meta" style="margin-top:14px">
            状态：<?php echo $state['state'] === 'ok' ? '正常' : sl_h($state['message']); ?><br />
            最近访问：<?php echo sl_h(sl_fmt_time($link['last_visit_at'])); ?><br />
            <?php if (!empty($link['expire_at'])): ?>有效期至：<?php echo sl_h($link['expire_at']); ?><br /><?php endif; ?>
            <a href="<?php echo sl_h(sl_short_url($link['short_code'])); ?>" target="_blank" rel="nofollow">打开短链接</a>
        </div>
    </div>
<?php else: ?>
    <?php
    $totalLinks = sl_store()->count('short_links');
    $totalVisits = sl_store()->sum('short_links', 'visits');
    $today = sl_store()->todayStat();
    $days = sl_store()->all('stats_daily', array(), 'day DESC', 14, 0);
    $top = sl_store()->all('short_links', array('status' => 1), 'visits DESC', 10, 0);
    ?>
    <h2 style="font-size:20px;margin-bottom:14px">站点数据统计</h2>
    <div class="stat-strip">
        <div class="stat-item"><span class="stat-num"><?php echo number_format($totalLinks); ?></span><span class="stat-label">累计短链接</span></div>
        <div class="stat-item"><span class="stat-num"><?php echo number_format($totalVisits); ?></span><span class="stat-label">累计访问</span></div>
        <div class="stat-item stat-item-last"><span class="stat-num"><?php echo number_format((int)$today['visits']); ?></span><span class="stat-label">今日访问</span></div>
    </div>

    <div class="card">
        <div class="card-title">最近 14 天访问</div>
        <div class="table-wrap">
            <table class="data">
                <tr><th>日期</th><th>访问次数</th><th>新增短链</th></tr>
                <?php if (count($days) === 0): ?>
                <tr><td colspan="3" class="muted">暂无数据</td></tr>
                <?php else: foreach ($days as $d): ?>
                <tr><td><?php echo sl_h($d['day']); ?></td><td><?php echo number_format((int)$d['visits']); ?></td><td><?php echo number_format((int)$d['links']); ?></td></tr>
                <?php endforeach; endif; ?>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-title">访问量最高的短链接</div>
        <div class="table-wrap">
            <table class="data">
                <tr><th>短码</th><th>访问次数</th><th>创建时间</th></tr>
                <?php if (count($top) === 0): ?>
                <tr><td colspan="3" class="muted">暂无数据</td></tr>
                <?php else: foreach ($top as $t): ?>
                <tr>
                    <td><a href="<?php echo sl_h(sl_short_url($t['short_code'])); ?>" target="_blank" rel="nofollow"><?php echo sl_h($t['short_code']); ?></a></td>
                    <td><?php echo number_format((int)$t['visits']); ?></td>
                    <td><?php echo sl_h(sl_fmt_time($t['created_at'])); ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </table>
        </div>
    </div>
<?php endif; ?>
</div>
<?php
sl_page_footer();
