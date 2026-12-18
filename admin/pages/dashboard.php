<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$linkTotal = (int)$store->count('short_links');
$keyTotal = (int)$store->count('api_keys');
$keyActive = (int)$store->count('api_keys', array('is_active' => 1));
$todayRow = $store->findOne('stats_daily', array('day' => date('Y-m-d')));
$todayVisits = $todayRow ? (int)$todayRow['visits'] : 0;

$allDays = $store->all('stats_daily', array(), 'day ASC', 400, 0);
$visitTotal = 0;
$dayMap = array();
foreach ($allDays as $d) {
    $visitTotal += (int)$d['visits'];
    $dayMap[$d['day']] = $d;
}

$chart = array();
$chartMax = 1;
for ($i = 13; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime('-' . $i . ' day'));
    $v = isset($dayMap[$day]) ? (int)$dayMap[$day]['visits'] : 0;
    if ($v > $chartMax) { $chartMax = $v; }
    $chart[] = array('day' => $day, 'visits' => $v);
}

$recent = $store->all('short_links', array(), 'id DESC', 8, 0);
$top = $store->all('short_links', array(), 'visits DESC', 5, 0);

$driverName = isset($GLOBALS['SL_CFG']['driver']) && $GLOBALS['SL_CFG']['driver'] === 'mysql' ? 'MySQL 数据库' : '文件存储';
$urlMode = sl_config('url_mode', 'auto');
$modeName = $urlMode === 'rewrite' ? '伪静态' : ($urlMode === 'query' ? '查询参数' : '自动');

sl_admin_head('仪表盘', 'dashboard');
sl_admin_page_title('仪表盘', '站点运行概览与最近动态', '<a class="adm-btn adm-btn-primary" href="' . sl_h(sl_admin_url_p('links', 'act=new')) . '">+ 新建短链接</a>');
?>

<div class="adm-stats">
    <div class="adm-stat"><span class="adm-stat-num"><?php echo $linkTotal; ?></span><span class="adm-stat-label">短链接总数</span><span class="adm-stat-extra">今日新增 <?php echo $todayRow ? (int)$todayRow['links'] : 0; ?> 条</span></div>
    <div class="adm-stat"><span class="adm-stat-num"><?php echo $visitTotal; ?></span><span class="adm-stat-label">累计访问量</span><span class="adm-stat-extra">全部短链点击合计</span></div>
    <div class="adm-stat"><span class="adm-stat-num"><?php echo $todayVisits; ?></span><span class="adm-stat-label">今日访问量</span><span class="adm-stat-extra"><?php echo date('Y-m-d'); ?></span></div>
    <div class="adm-stat adm-stat-last"><span class="adm-stat-num"><?php echo $keyActive; ?></span><span class="adm-stat-label">API 密钥</span><span class="adm-stat-extra">共 <?php echo $keyTotal; ?> 个，启用 <?php echo $keyActive; ?> 个</span></div>
</div>

<div class="adm-card">
    <div class="adm-card-title">最近 14 天访问趋势</div>
    <div class="adm-card-sub">柱状图按天统计短链点击量，最高 <?php echo $chartMax; ?> 次/天</div>
    <div class="adm-chart">
        <?php foreach ($chart as $c):
            $h = $chartMax > 0 ? (int)round($c['visits'] / $chartMax * 120) : 0;
            if ($c['visits'] > 0 && $h < 3) { $h = 3; }
        ?>
        <div class="adm-chart-bar">
            <div class="adm-chart-fill<?php echo $c['visits'] > 0 ? ' adm-chart-fill-top' : ''; ?>" style="height:<?php echo $h; ?>px;"></div>
            <div class="adm-chart-val" style="bottom:<?php echo 24 + $h; ?>px;"><?php echo $c['visits'] > 0 ? $c['visits'] : ''; ?></div>
            <div class="adm-chart-day"><?php echo sl_h(date('m-d', strtotime($c['day']))); ?></div>
        </div>
        <?php endforeach; ?>
        <div class="clear"></div>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-title">最近创建的短链接</div>
    <div class="adm-card-sub">按创建时间倒序显示最近 8 条</div>
    <?php if (empty($recent)): ?>
        <div class="adm-empty">还没有短链接，<a href="<?php echo sl_h(sl_admin_url_p('links', 'act=new')); ?>">立即创建第一条</a></div>
    <?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>短码</th><th>目标地址</th><th>访问</th><th>创建时间</th><th>操作</th></tr>
            <?php foreach ($recent as $r): ?>
            <tr>
                <td class="code"><?php echo sl_h($r['short_code']); ?></td>
                <td class="url"><?php echo sl_h(sl_strim($r['long_url'], 70, '...')); ?></td>
                <td><?php echo (int)$r['visits']; ?><?php echo (int)$r['max_visits'] > 0 ? ' / ' . (int)$r['max_visits'] : ''; ?></td>
                <td class="nowrap"><?php echo sl_h($r['created_at']); ?></td>
                <td class="ops"><a href="<?php echo sl_h(sl_short_url($r['short_code'])); ?>" target="_blank">打开</a><a href="<?php echo sl_h(sl_admin_url_p('link_edit', 'id=' . (int)$r['id'])); ?>">编辑</a></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="adm-card">
    <div class="adm-card-title">热门短链接 TOP 5</div>
    <?php if (empty($top)): ?>
        <div class="adm-empty">暂无访问数据</div>
    <?php else: ?>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>#</th><th>短码</th><th>访问次数</th><th>目标地址</th></tr>
            <?php $i = 1; foreach ($top as $t): ?>
            <tr>
                <td><?php echo $i++; ?></td>
                <td class="code"><a href="<?php echo sl_h(sl_short_url($t['short_code'])); ?>" target="_blank"><?php echo sl_h($t['short_code']); ?></a></td>
                <td><?php echo (int)$t['visits']; ?></td>
                <td class="url"><?php echo sl_h(sl_strim($t['long_url'], 70, '...')); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="adm-card">
    <div class="adm-card-title">运行环境</div>
    <table class="adm-kv">
        <tr><td class="k">存储方式</td><td><?php echo sl_h($driverName); ?></td></tr>
        <tr><td class="k">PHP 版本</td><td><?php echo sl_h(PHP_VERSION); ?></td></tr>
        <tr><td class="k">短链形式</td><td><?php echo sl_h($modeName); ?>（当前地址 <?php echo sl_h(sl_url('')); ?>）</td></tr>
        <tr><td class="k">站点时区</td><td><?php echo sl_h(sl_config('timezone', 'Asia/Shanghai')); ?></td></tr>
        <tr><td class="k">安装时间</td><td><?php echo sl_h(isset($GLOBALS['SL_CFG']['installed_at']) ? $GLOBALS['SL_CFG']['installed_at'] : '-'); ?></td></tr>
        <tr><td class="k">访问日志</td><td><?php echo sl_config('log_visits') ? '已开启' : '已关闭'; ?></td></tr>
    </table>
</div>

<?php sl_admin_foot(); ?>

