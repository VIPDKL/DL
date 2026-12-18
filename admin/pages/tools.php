<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$testResult = '';
$testOk = false;

function sl_tools_probe($url, &$err = '') {
    $err = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HEADER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Linklet-SelfTest/1.0');
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $header = (string)curl_getinfo($ch, CURLINFO_HEADER_OUT);
        $errno = curl_errno($ch);
        if ($errno) { $err = 'cURL 错误 ' . $errno . '：' . curl_error($ch); }
        curl_close($ch);
        if ($resp === false) { return array('code' => 0, 'headers' => ''); }
        $parts = preg_split("/\r?\n\r?\n/", $resp, 2);
        return array('code' => $code, 'headers' => isset($parts[0]) ? $parts[0] : '', 'body' => isset($parts[1]) ? $parts[1] : '');
    }
    $ctx = stream_context_create(array('http' => array('timeout' => 8, 'ignore_errors' => true, 'follow_location' => 0, 'user_agent' => 'Linklet-SelfTest/1.0'), 'ssl' => array('verify_peer' => false, 'verify_peer_name' => false)));
    $body = @file_get_contents($url, false, $ctx);
    if ($body === false) { $err = '无法连接测试地址'; return array('code' => 0, 'headers' => ''); }
    $code = 200;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m)) { $code = (int)$m[1]; }
    return array('code' => $code, 'headers' => implode("\n", isset($http_response_header) ? $http_response_header : array()), 'body' => $body);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('tools', 'err=csrf')); exit; }
    if (isset($_POST['do']) && $_POST['do'] === 'test_rewrite') {
        $code = 'zt' . sl_random_str(7, 'abcdefghijklmnopqrstuvwxyz0123456789');
        $tmp = sl_create_link(array('url' => 'https://example.com/rewrite-self-test', 'code' => $code, 'note' => '系统伪静态自检临时链接'), $e);
        if (!$tmp) {
            $testResult = '无法创建测试链接：' . $e;
        } else {
            $target = sl_short_url($code, 's');
            $err = '';
            $res = sl_tools_probe($target, $err);
            $headers = isset($res['headers']) ? $res['headers'] : '';
            $body = isset($res['body']) ? $res['body'] : '';
            if (preg_match('/^Location:\s*([^\r\n]+)/im', $headers, $m) && strpos($m[1], 'example.com/rewrite-self-test') !== false) {
                $testOk = true;
                $testResult = '伪静态可用：' . $target . ' 正确返回跳转（HTTP ' . $res['code'] . '）。';
                $store->setConfig('rewrite_ok', '1');
            } elseif (strpos($body, 'example.com/rewrite-self-test') !== false) {
                $testOk = true;
                $testResult = '伪静态可用：短码已正确解析（HTTP ' . $res['code'] . '）。';
                $store->setConfig('rewrite_ok', '1');
            } else {
                $testResult = '伪静态不可用：请求 ' . $target . ' 返回 HTTP ' . $res['code'] . '。' . ($err !== '' ? ' ' . $err : '') . ' 请检查服务器重写规则（见 rewrite 目录），或把默认短链形式改为 go.php?c= / g.php?g= 这两种免配置形式。';
                $store->setConfig('rewrite_ok', '0');
            }
            sl_delete_link($tmp['id']);
        }
    } elseif (isset($_POST['do']) && $_POST['do'] === 'clear_rate') {
        $dir = SL_ROOT . '/data/rl';
        if (is_dir($dir)) {
            $files = glob($dir . '/*.php');
            if ($files) { foreach ($files as $f) { @unlink($f); } }
        }
        sl_redirect(sl_admin_url_p('tools', 'ok=cleared'));
        exit;
    }
}

$driver = isset($GLOBALS['SL_CFG']['driver']) ? $GLOBALS['SL_CFG']['driver'] : 'file';
$exts = array('json', 'pdo_mysql', 'mysqli', 'mbstring', 'curl', 'openssl', 'gd', 'fileinfo', 'iconv', 'zlib');
$checks = array();
$checks[] = array('PHP 版本', PHP_VERSION, version_compare(PHP_VERSION, '5.3.0', '>='), '建议 7.0 以上，最低 5.3');
$checks[] = array('JSON 扩展', function_exists('json_encode') ? '已启用' : '未启用', function_exists('json_encode'), '核心功能依赖');
$checks[] = array('MySQL 扩展', (extension_loaded('pdo_mysql') || extension_loaded('mysqli')) ? '已启用' : '未启用', (extension_loaded('pdo_mysql') || extension_loaded('mysqli')), '数据库模式需要');
$checks[] = array('mbstring', extension_loaded('mbstring') ? '已启用' : '未启用', true, '可选，缺失时使用内置回退');
$checks[] = array('cURL', extension_loaded('curl') ? '已启用' : '未启用', true, '可选，API 探测与自检使用');
$checks[] = array('OpenSSL', extension_loaded('openssl') ? '已启用' : '未启用', true, 'HTTPS / SMTP SSL 可选');
$checks[] = array('GD', extension_loaded('gd') ? '已启用' : '未启用', true, '可选，用于图形验证码扩展');
$dataDir = SL_ROOT . '/data';
$checks[] = array('data 目录可写', is_dir($dataDir) && is_writable($dataDir) ? '可写' : '不可写', is_dir($dataDir) && is_writable($dataDir), '文件模式必须可写');
$checks[] = array('config.php 存在', file_exists(SL_ROOT . '/config.php') ? '存在' : '缺失', file_exists(SL_ROOT . '/config.php'), '安装后生成');
$checks[] = array('install 目录', is_dir(SL_ROOT . '/install') ? '仍存在（建议安装后删除）' : '已删除', !is_dir(SL_ROOT . '/install'), '安全建议');
$checks[] = array('install.lock', file_exists(SL_ROOT . '/install.lock') ? '存在' : '缺失', file_exists(SL_ROOT . '/install.lock'), '防重复安装');
$checks[] = array('.htaccess', file_exists(SL_ROOT . '/.htaccess') ? '存在' : '未找到', file_exists(SL_ROOT . '/.htaccess'), 'Apache 伪静态与安全');
$checks[] = array('PHP 时间', date('Y-m-d H:i:s'), true, '服务器时区：' . date_default_timezone_get());
$checks[] = array('服务器软件', isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '未知', true, '');
$checks[] = array('当前域名', sl_host(), true, '协议：' . sl_scheme());
$checks[] = array('站点地址识别', sl_url(''), true, '安装时自动检测，可在设置中固定');

sl_admin_head('工具与环境', 'tools');
sl_admin_page_title('工具与环境', '服务器检查、伪静态自检与维护工具');
if ($testResult !== '') {
    echo '<div class="adm-alert adm-alert-' . ($testOk ? 'ok' : 'err') . '">' . sl_h($testResult) . '</div>';
}
?>
<div class="adm-card">
    <div class="adm-card-title">服务器环境检查</div>
    <div class="adm-card-sub">逐项检查运行依赖与安全建议</div>
    <div class="adm-table-wrap">
        <table class="adm-table">
            <tr><th>检查项</th><th>结果</th><th>说明</th></tr>
            <?php foreach ($checks as $c): ?>
            <tr>
                <td><?php echo sl_h($c[0]); ?></td>
                <td><?php echo $c[2] ? '<span class="adm-badge adm-badge-ok">通过</span>' : '<span class="adm-badge adm-badge-err">需处理</span>'; ?> <?php echo sl_h($c[1]); ?></td>
                <td class="small muted"><?php echo sl_h($c[3]); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
</div>

<div class="adm-card">
    <div class="adm-card-title">伪静态自检</div>
    <div class="adm-card-sub">当前默认形式：<span class="adm-code"><?php echo sl_h(sl_short_url('CODE')); ?></span>；已启用：<?php echo sl_h(implode(' , ', sl_link_styles_allowed())); ?>。本自检针对 /s/短码 形式，会临时创建一条测试短链并立即删除。</div>
    <?php if (!sl_link_style_allowed('s')): ?>
    <div class="adm-alert adm-alert-warn">站点当前未启用 /s/短码 形式，go.php?c= 与 g.php?g= 两种形式无需伪静态即可使用。若要启用 /s/，请先配置服务器重写规则再自检。</div>
    <?php endif; ?>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('tools')); ?>">
        <input type="hidden" name="do" value="test_rewrite" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">开始伪静态自检</button>
    </form>
</div>

<div class="adm-card">
    <div class="adm-card-title">当前配置摘要</div>
    <table class="adm-kv">
        <tr><td class="k">存储驱动</td><td><?php echo $driver === 'mysql' ? 'MySQL' : '文件存储'; ?></td></tr>
        <tr><td class="k">PHP SAPI</td><td><?php echo sl_h(PHP_SAPI); ?></td></tr>
        <tr><td class="k">内存限制</td><td><?php echo sl_h(ini_get('memory_limit')); ?></td></tr>
        <tr><td class="k">上传限制</td><td><?php echo sl_h(ini_get('upload_max_filesize')); ?></td></tr>
        <tr><td class="k">最大执行时间</td><td><?php echo sl_h(ini_get('max_execution_time')); ?> 秒</td></tr>
        <tr><td class="k">禁用函数</td><td class="small"><?php echo sl_h(ini_get('disable_functions') !== '' ? ini_get('disable_functions') : '无'); ?></td></tr>
        <tr><td class="k">短码范围</td><td><?php echo (int)sl_config('code_min'); ?> - <?php echo (int)sl_config('code_max'); ?> 位，字符集 <?php echo sl_h(sl_config('code_charset')); ?></td></tr>
        <tr><td class="k">数据目录</td><td><?php echo sl_h($dataDir); ?></td></tr>
    </table>
</div>

<div class="adm-card">
    <div class="adm-card-title">维护</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('tools')); ?>" onsubmit="return slConfirm('清空全部限流计数？', this);">
        <input type="hidden" name="do" value="clear_rate" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn">清空限流计数</button>
    </form>
    <p class="muted small" style="margin-top:10px;">伪静态规则示例位于安装包的 rewrite 目录：Apache 使用 .htaccess，Nginx 使用 nginx.conf，IIS 使用 web.config。</p>
</div>
<?php sl_admin_foot(); ?>

