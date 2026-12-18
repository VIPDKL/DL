<?php
if (!defined('SL_ROOT')) { define('SL_ROOT', dirname(__FILE__)); }
require_once SL_ROOT . '/core/bootstrap.php';
require_once SL_ROOT . '/core/ui.php';
require_once SL_ROOT . '/core/links.php';

// 维护模式：暂停跳转，管理员不受影响
if (sl_store()->getConfig('maintenance', '0') === '1' && !sl_auth_user()) {
    sl_status_header(503);
    if (!headers_sent()) { header('Retry-After: 3600'); }
    sl_page_head('站点维护中');
    sl_page_header('');
    $mmsg = (string)sl_store()->getConfig('maintenance_msg', '');
    if (trim($mmsg) === '') { $mmsg = '## 站点维护中\n\n暂停访问，请稍后再试。'; }
    echo '<div class="wrap main"><div class="card maintenance-card">' . sl_md($mmsg) . '</div></div>';
    sl_page_footer();
    exit;
}

$code = '';
if (isset($_GET['c'])) { $code = $_GET['c']; }
elseif (isset($_GET['code'])) { $code = $_GET['code']; }
$code = is_string($code) ? trim($code) : '';

if ($code === '' || !sl_valid_code($code)) {
    sl_error_page('链接无效', '短码格式不正确，请确认链接是否完整。');
    exit;
}

$link = sl_get_link_by_code($code);
if (!$link) {
    sl_error_page('链接不存在', '该短链接不存在，可能已被删除或从未创建。');
    exit;
}

$state = sl_link_state($link);
if ($state['state'] !== 'ok') {
    sl_error_page('链接不可访问', $state['message']);
    exit;
}

if (!headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow');
}

// 密码保护
if (!empty($link['password'])) {
    if (!sl_pw_ok($code)) {
        $pwError = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_pw'])) {
            $pwd = isset($_POST['pwd']) ? (string)$_POST['pwd'] : '';
            if (sl_pw_check($link, $pwd)) {
                sl_pw_set($code);
                sl_redirect(sl_url('go.php?c=' . rawurlencode($code)), 302);
                exit;
            }
            $pwError = '密码错误，请重新输入';
            usleep(300000);
        }
        sl_status_header($pwError === '' ? 401 : 401);
        sl_page_head('访问受保护的链接');
        sl_page_header('');
        ?>
        <div class="wrap main">
            <div class="card pw-card">
                <h2>访问受保护的链接</h2>
                <p class="muted" style="margin-bottom:16px">该短链接已设置访问密码，请输入后继续。</p>
                <?php if ($pwError !== ''): ?><?php sl_alert('err', sl_h($pwError)); ?><?php endif; ?>
                <form method="post" action="<?php echo sl_h(sl_url('go.php?c=' . rawurlencode($code))); ?>">
                    <input type="hidden" name="do_pw" value="1" />
                    <div class="field">
                        <label for="pwd">访问密码</label>
                        <input type="password" class="txt" id="pwd" name="pwd" value="" />
                    </div>
                    <button type="submit" class="btn btn-primary btn-block">进入链接</button>
                </form>
                <div class="hint" style="margin-top:12px">短码：<?php echo sl_h($code); ?></div>
            </div>
        </div>
        <?php
        sl_page_footer();
        exit;
    }
}

// 统计访问
sl_track_visit($link);

$mode = (int)$link['redirect_mode'];
$content = (string)$link['redirect_content'];
$target = (string)$link['long_url'];
$redirectType = sl_store()->getConfig('default_redirect', '301') === '302' ? 302 : 301;

if ($mode === 0) {
    if (!headers_sent()) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Location: ' . $target, true, $redirectType);
    } else {
        echo '<script type="text/javascript">window.location.href=' . sl_json($target) . ';</script>';
        echo '<noscript><meta http-equiv="refresh" content="0;url=' . sl_h($target) . '" /></noscript>';
    }
    exit;
}

if ($mode === 1) {
    if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); }
    $content = str_replace('{url}', sl_h($target), $content);
    if (trim($content) === '') {
        echo '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><title>正在跳转</title></head><body style="font-family:Arial;padding:40px"><p>正在跳转，请点击：<a href="' . sl_h($target) . '">' . sl_h($target) . '</a></p></body></html>';
    } else {
        echo $content;
    }
    exit;
}

if ($mode === 2) {
    if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); }
    $jsUrl = str_replace(array('\\', "'", '"', "\r", "\n", '<'), array('\\\\', "\\'", '\\"', '', '', '\\x3C'), $target);
    $content = str_replace('{url}', $jsUrl, $content);
    echo '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><title>跳转中</title></head><body>';
    echo '<script type="text/javascript">' . $content . '</script>';
    echo '<noscript><p>浏览器未启用 JavaScript，<a href="' . sl_h($target) . '">点击继续访问</a></p><meta http-equiv="refresh" content="0;url=' . sl_h($target) . '" /></noscript>';
    echo '</body></html>';
    exit;
}

if ($mode === 3) {
    $text = $content !== '' ? $content : '即将跳转到目标页面';
    if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); }
    echo '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8" /><title>跳转提示</title></head><body>';
    echo '<script type="text/javascript">alert(' . sl_json($text) . ');window.location.href=' . sl_json($target) . ';</script>';
    echo '<noscript><p>' . sl_h($text) . '</p><a href="' . sl_h($target) . '">继续访问</a><meta http-equiv="refresh" content="0;url=' . sl_h($target) . '" /></noscript>';
    echo '</body></html>';
    exit;
}

// 模式 4：倒计时提示页
$seconds = 3;
$msg = '目标页面已准备就绪，将在 <span id="sec">3</span> 秒后自动跳转。';
if (trim($content) !== '') {
    if (preg_match('/^[0-9]{1,2}$/', trim($content))) {
        $seconds = max(1, min(15, (int)trim($content)));
    } else {
        $msg = str_replace('{url}', sl_h($target), $content);
    }
}
if (!headers_sent()) { header('Content-Type: text/html; charset=utf-8'); }
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="zh-CN">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="refresh" content="<?php echo (int)$seconds; ?>;url=<?php echo sl_h($target); ?>" />
<title>即将跳转</title>
<style type="text/css">
body{font-family:"Microsoft YaHei",Arial,sans-serif;background:#f3f5f9;color:#1f2937;margin:0;padding:40px 16px}
.box{max-width:520px;margin:0 auto;background:#fff;border:1px solid #e3e8ef;padding:28px}
h1{font-size:20px;margin:0 0 10px}
p{color:#5b6475;line-height:1.8;margin:0 0 14px}
a.btn{display:inline-block;background:#165DFF;color:#fff;text-decoration:none;padding:9px 20px}
.tip{font-size:12px;color:#8a94a6;word-break:break-all;margin-top:14px}
</style>
</head>
<body>
<div class="box">
<h1>即将离开本站</h1>
<p><?php echo $msg; ?></p>
<p><a class="btn" href="<?php echo sl_h($target); ?>">立即前往</a></p>
<div class="tip">目标地址：<?php echo sl_h($target); ?></div>
</div>
<script type="text/javascript">
(function(){
 var n=<?php echo (int)$seconds; ?>;
 var el=document.getElementById?document.getElementById('sec'):null;
 function tick(){
   n=n-1;
   if(el){el.innerHTML=n;}
   if(n<=0){window.location.href=<?php echo sl_json($target); ?>;return;}
   setTimeout(tick,1000);
 }
 setTimeout(tick,1000);
})();
</script>
</body>
</html>
<?php
exit;
