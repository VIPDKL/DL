<?php
define('SL_ROOT', dirname(__FILE__));
require_once SL_ROOT . '/core/bootstrap.php';
require_once SL_ROOT . '/core/ui.php';
require_once SL_ROOT . '/core/links.php';

if (isset($_GET['c'])) {
    require SL_ROOT . '/go.php';
    exit;
}

if (isset($_GET['g']) && !isset($_GET['c'])) {
    require SL_ROOT . '/g.php';
    exit;
}

if (sl_store()->getConfig('maintenance', '0') === '1' && !sl_auth_user()) {
    sl_status_header(503);
    if (!headers_sent()) { header('Retry-After: 3600'); }
    sl_page_head('站点维护中');
    sl_page_header('');
    $mmsg = (string)sl_store()->getConfig('maintenance_msg', '');
    if (trim($mmsg) === '') { $mmsg = '## 站点维护中\n\n我们正在升级服务，请稍后再访问。'; }
    echo '<div class="wrap main"><div class="card maintenance-card">' . sl_md($mmsg) . '</div></div>';
    sl_page_footer();
    exit;
}

$error = '';
$result = null;
$old = array('url' => '', 'code' => '', 'max_visits' => '0', 'expire_days' => '0', 'redirect_mode' => '0');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_create'])) {
    $perHour = (int)sl_store()->getConfig('public_rate', 20);
    $window = (int)sl_store()->getConfig('public_rate_window', 3600);
    if ($perHour > 0) {
        $rl = sl_rate_limit('create_' . sl_client_ip(), $perHour, $window);
        if (!$rl['ok']) {
            $error = '创建过于频繁，请 ' . ceil($rl['reset'] / 60) . ' 分钟后再试';
        }
    }
    if ($error === '' && sl_store()->getConfig('public_create', '1') !== '1') {
        $error = '本站已关闭公开创建功能，请使用 API 密钥调用接口';
    }
    if ($error === '' && !empty($_POST['hp'])) {
        $error = '提交失败，请重试';
    }
    if ($error === '' && sl_store()->getConfig('public_captcha', '0') === '1') {
        $token = isset($_POST['captcha_token']) ? $_POST['captcha_token'] : '';
        $ans = isset($_POST['captcha_answer']) ? $_POST['captcha_answer'] : '';
        if (!sl_captcha_check($token, $ans)) { $error = '验证码错误，请重新计算'; }
    }

    if ($error === '') {
        $old['url'] = isset($_POST['url']) ? trim($_POST['url']) : '';
        $old['code'] = isset($_POST['code']) ? trim($_POST['code']) : '';
        $old['max_visits'] = isset($_POST['max_visits']) ? (int)$_POST['max_visits'] : 0;
        $old['expire_days'] = isset($_POST['expire_days']) ? (int)$_POST['expire_days'] : 0;
        $old['redirect_mode'] = isset($_POST['redirect_mode']) ? (int)$_POST['redirect_mode'] : 0;

        $input = array(
            'url' => $old['url'],
            'code' => sl_store()->getConfig('allow_custom_code', '1') === '1' ? $old['code'] : '',
            'password' => sl_store()->getConfig('allow_password', '1') === '1' && isset($_POST['password']) ? $_POST['password'] : '',
            'max_visits' => sl_store()->getConfig('allow_max_visits', '1') === '1' ? $old['max_visits'] : 0,
            'expire_days' => sl_store()->getConfig('allow_expire', '1') === '1' ? $old['expire_days'] : 0,
            'redirect_mode' => sl_store()->getConfig('allow_redirect_mode', '0') === '1' ? $old['redirect_mode'] : 0,
            'redirect_content' => isset($_POST['redirect_content']) ? $_POST['redirect_content'] : ''
        );
        $link = sl_create_link($input, $error);
        if ($link !== false && $error === '') {
            if (!isset($_COOKIE['sl_created'])) {
                sl_setcookie('sl_created', '1', time() + 3600, false);
            }
            $result = $link;
            $old = array('url' => '', 'code' => '', 'max_visits' => '0', 'expire_days' => '0', 'redirect_mode' => '0');
        }
    }
}

$totalLinks = sl_store()->count('short_links');
$totalVisits = sl_store()->sum('short_links', 'visits');
$today = sl_store()->todayStat();

sl_page_head('');
sl_page_header('');
?>
<div class="wrap main">
    <?php
    $homeTitle = trim((string)sl_store()->getConfig('home_title', '把长链接，变成好记的短链接'));
    if ($homeTitle === '') { $homeTitle = '把长链接，变成好记的短链接'; }
    $homeIntro = trim((string)sl_store()->getConfig('home_intro', '一条链接，一个短码。支持自定义短码、访问密码、访问上限、有效期与多种跳转方式。'));
    $noticeOn = sl_store()->getConfig('notice_enabled', '0') === '1';
    $homeNotice = $noticeOn ? trim((string)sl_store()->getConfig('notice_md', '')) : '';
    $badgeRaw = (string)sl_store()->getConfig('home_badges', '无需登录即可使用,支持 API 调用,数据实时统计');
    $badges = array();
    foreach (preg_split('/[,，\n]+/', $badgeRaw) as $b) { $b = trim($b); if ($b !== '') { $badges[] = $b; } }
    ?>
    <div class="hero">
        <h1><?php echo sl_h($homeTitle); ?></h1>
        <p><?php echo sl_h($homeIntro); ?></p>
        <?php if (count($badges) > 0): ?><div class="hero-badges"><?php foreach ($badges as $b): ?><span><?php echo sl_h($b); ?></span><?php endforeach; ?></div><?php endif; ?>
    </div>
    <?php if ($homeNotice !== ''): ?><div class="card home-notice"><?php echo sl_md($homeNotice); ?></div><?php endif; ?>

    <?php if ($error !== ''): ?>
        <?php sl_alert('err', sl_h($error)); ?>
    <?php endif; ?>

    <?php if ($result): ?>
        <div class="card result-card">
            <div class="result-label">短链接已生成</div>
            <div class="result-url"><a href="<?php echo sl_h(sl_short_url($result['short_code'])); ?>" target="_blank" rel="nofollow"><?php echo sl_h(sl_short_url($result['short_code'])); ?></a></div>
            <div class="result-actions">
                <input type="text" id="shortUrlText" class="txt" readonly="readonly" value="<?php echo sl_h(sl_short_url($result['short_code'])); ?>" style="width:60%;padding:8px;border:1px solid #cfd8e3;background:#fff;margin-right:6px" onclick="this.select();" />
                <button type="button" class="btn" id="copyBtn">复制</button>
                <span id="copyTip" class="copy-tip"></span>
            </div>
            <div class="result-meta">
                短码：<strong><?php echo sl_h($result['short_code']); ?></strong>
                <?php if (!empty($result['password'])): ?> · 已设置访问密码<?php endif; ?>
                <?php if ((int)$result['max_visits'] > 0): ?> · 最大访问 <?php echo (int)$result['max_visits']; ?> 次<?php endif; ?>
                <?php if (!empty($result['expire_at'])): ?> · 有效期至 <?php echo sl_h($result['expire_at']); ?><?php endif; ?>
                <?php if (sl_store()->getConfig('stats_public', '1') === '1' && sl_page_visible('stats')): ?> · <a href="<?php echo sl_h(sl_url('stats.php?c=' . rawurlencode($result['short_code'])) ); ?>">查看访问统计</a><?php endif; ?>
            </div>
            <?php $variants = sl_short_url_variants($result['short_code']); if (count($variants) > 1): ?>
            <div class="result-variants">
                <span class="muted small">其它可用形式：</span>
                <?php foreach ($variants as $vk => $vv): if ($vv === sl_short_url($result['short_code'])) { continue; } ?>
                <a href="<?php echo sl_h($vv); ?>" target="_blank" rel="nofollow" class="variant-link"><?php echo sl_h($vv); ?></a>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div style="margin-top:14px"><a href="<?php echo sl_h(sl_url('')); ?>" class="btn btn-ghost">再生成一条</a></div>
        </div>
    <?php endif; ?>

    <?php if (sl_store()->getConfig('public_create', '1') === '1'): ?>
    <div class="card gen-card">
        <div class="card-title">创建短链接</div>
        <div class="card-sub">粘贴长链接，点击生成即可。高级选项可选填。</div>
        <form method="post" action="<?php echo sl_h(sl_url('')); ?>" id="createForm">
            <input type="hidden" name="do_create" value="1" />
            <input type="text" name="hp" value="" style="position:absolute;left:-9999px;top:-9999px" tabindex="-1" autocomplete="off" />
            <div class="field">
                <label for="longUrl">长链接</label>
                <input type="text" class="txt" id="longUrl" name="url" value="<?php echo sl_h($old['url']); ?>" placeholder="https://example.com/very/long/url" />
                <div class="hint">仅支持 http:// 与 https:// 链接</div>
            </div>
            <div class="adv-toggle"><a href="#" id="advToggle">展开高级选项</a></div>
            <div class="adv" id="advBox">
                <?php if (sl_store()->getConfig('allow_custom_code', '1') === '1'): ?>
                <div class="field">
                    <label for="code">自定义短码（可选）</label>
                    <input type="text" class="txt" id="code" name="code" value="<?php echo sl_h($old['code']); ?>" placeholder="如 mylink，留空自动生成" maxlength="190" />
                </div>
                <?php endif; ?>
                <div class="field-row">
                    <?php if (sl_store()->getConfig('allow_password', '1') === '1'): ?>
                    <div class="field-col">
                        <label for="password">访问密码（可选）</label>
                        <input type="text" class="txt" id="password" name="password" value="" placeholder="留空不需要密码" />
                    </div>
                    <?php endif; ?>
                    <?php if (sl_store()->getConfig('allow_max_visits', '1') === '1'): ?>
                    <div class="field-col">
                        <label for="max_visits">最大访问次数</label>
                        <input type="text" class="txt" id="max_visits" name="max_visits" value="<?php echo (int)$old['max_visits']; ?>" placeholder="0 表示不限" />
                    </div>
                    <?php endif; ?>
                    <?php if (sl_store()->getConfig('allow_expire', '1') === '1'): ?>
                    <div class="field-col field-col-last">
                        <label for="expire_days">有效期（天）</label>
                        <input type="text" class="txt" id="expire_days" name="expire_days" value="<?php echo (int)$old['expire_days']; ?>" placeholder="0 表示永久" />
                    </div>
                    <?php endif; ?>
                    <div class="clear"></div>
                </div>
                <?php if (sl_store()->getConfig('allow_redirect_mode', '0') === '1'): ?>
                <div class="field">
                    <label for="redirect_mode">跳转方式</label>
                    <select id="redirect_mode" name="redirect_mode">
                        <option value="0"<?php echo $old['redirect_mode'] == 0 ? ' selected="selected"' : ''; ?>>直接跳转</option>
                        <option value="1"<?php echo $old['redirect_mode'] == 1 ? ' selected="selected"' : ''; ?>>显示自定义 HTML</option>
                        <option value="2"<?php echo $old['redirect_mode'] == 2 ? ' selected="selected"' : ''; ?>>执行 JS 后跳转</option>
                        <option value="3"<?php echo $old['redirect_mode'] == 3 ? ' selected="selected"' : ''; ?>>弹窗提示后跳转</option>
                        <option value="4"<?php echo $old['redirect_mode'] == 4 ? ' selected="selected"' : ''; ?>>倒计时提示页</option>
                    </select>
                </div>
                <div class="field">
                    <label for="redirect_content">跳转内容（HTML / JS / 提示文字）</label>
                    <textarea id="redirect_content" name="redirect_content" rows="3"></textarea>
                </div>
                <?php endif; ?>
            </div>
            <?php if (sl_store()->getConfig('public_captcha', '0') === '1'): $cap = sl_captcha_new(); ?>
            <div class="field">
                <label for="captcha_answer">安全验证：<?php echo sl_h($cap['question']); ?></label>
                <input type="text" class="txt" id="captcha_answer" name="captcha_answer" value="" style="width:140px" />
                <input type="hidden" name="captcha_token" value="<?php echo sl_h($cap['token']); ?>" />
            </div>
            <?php endif; ?>
            <button type="submit" class="btn btn-primary btn-lg" id="createBtn">生成短链接</button>
        </form>
    </div>
    <?php else: ?>
    <div class="card">
        <div class="card-title">本站已关闭网页端创建</div>
        <div class="card-sub">如需批量生成，请使用 API 接口。管理员可在后台开启“公开创建”。</div>
        <?php if (sl_page_visible('docs')): ?><a class="btn btn-ghost" href="<?php echo sl_h(sl_url('docs.php')); ?>">查看 API 文档</a><?php endif; ?>
    </div>
    <?php endif; ?>

    <?php if (sl_store()->getConfig('show_home_stats', '1') === '1'): ?>
    <div class="stat-strip">
        <div class="stat-item"><span class="stat-num"><?php echo number_format($totalLinks); ?></span><span class="stat-label">累计短链接</span></div>
        <div class="stat-item"><span class="stat-num"><?php echo number_format($totalVisits); ?></span><span class="stat-label">累计访问</span></div>
        <div class="stat-item stat-item-last"><span class="stat-num"><?php echo number_format((int)$today['visits']); ?></span><span class="stat-label">今日访问</span></div>
    </div>
    <?php endif; ?>

    <div class="features">
        <div class="feature">
            <div class="feature-icon">01</div>
            <h3>自定义短码</h3>
            <p>用品牌词、活动名做短码，比随机字符更好记，也更容易传播。</p>
        </div>
        <div class="feature feature-middle">
            <div class="feature-icon">02</div>
            <h3>访问控制</h3>
            <p>支持密码访问、最大访问次数、有效期，链接想给谁看、看多久都由你决定。</p>
        </div>
        <div class="feature feature-last">
            <div class="feature-icon">03</div>
            <h3>开放 API</h3>
            <p>签名鉴权、来源域名白名单、目标黑名单，方便接入自有系统批量生成。</p>
        </div>
        <div class="clear"></div>
    </div>
</div>
<?php
sl_page_footer();
