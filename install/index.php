<?php
/**
 * 安装向导（无需依赖已安装的 config.php）
 */
define('SL_ROOT', dirname(dirname(__FILE__)));
define('SL_INSTALL', true);
if (!defined('SL_VERSION')) { define('SL_VERSION', '2.2.0'); }
require_once SL_ROOT . '/core/util.php';
require_once SL_ROOT . '/core/schema.php';
require_once SL_ROOT . '/core/store.php';
require_once SL_ROOT . '/core/store_mysql.php';
require_once SL_ROOT . '/core/store_file.php';

$lockFile = SL_ROOT . '/install.lock';
$base = sl_detect_base_path();
$self = sl_current_origin() . $base . '/install/index.php';
$adminUrl = sl_current_origin() . $base . '/admin/';

function i_h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function i_checked($v) { return $v ? ' checked="checked"' : ''; }
function i_selected($v, $cur) { return (string)$v === (string)$cur ? ' selected="selected"' : ''; }

$defaults = array(
    'driver' => 'file',
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_socket' => '',
    'db_user' => '',
    'db_pass' => '',
    'db_name' => '',
    'db_prefix' => 'sl_',
    'db_charset' => 'utf8mb4',
    'db_engine' => 'auto',
    'db_create' => 1,
    'force' => 0,
    'data_path' => 'data',
    'site_name' => 'Linklet',
    'site_desc' => 'Simple links, lightly shared.',
    'site_url' => 'auto',
    'timezone' => 'Asia/Shanghai',
    'url_mode' => 'query',
    'link_style' => 'go',
    'default_redirect' => '301',
    'code_min' => '6',
    'code_max' => '8',
    'code_charset' => 'mix',
    'public_create' => 1,
    'public_captcha' => 0,
    'allow_custom_code' => 1,
    'allow_password' => 1,
    'allow_expire' => 1,
    'allow_max_visits' => 1,
    'allow_redirect_mode' => 0,
    'log_visits' => 0,
    'stats_public' => 1,
    'admin_user' => 'admin',
    'admin_pass' => '',
    'admin_pass2' => '',
    'admin_email' => '',
    'contact_email' => '528617363@qq.com',
    'debug' => 0
);
$boolKeys = array('db_create', 'force', 'public_create', 'public_captcha', 'allow_custom_code', 'allow_password',
    'allow_expire', 'allow_max_visits', 'allow_redirect_mode', 'log_visits', 'stats_public', 'debug');

$w = $defaults;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedStep = isset($_POST['step']) ? (int)$_POST['step'] : 0;
    $boolControls = array(
        3 => array('db_create', 'force'),
        4 => array('public_create', 'public_captcha', 'allow_custom_code', 'allow_password', 'allow_expire', 'allow_max_visits', 'allow_redirect_mode', 'log_visits', 'stats_public', 'db_create', 'force', 'debug'),
        5 => $boolKeys
    );
    foreach ($defaults as $k => $v) {
        if (in_array($k, $boolKeys)) {
            if (isset($boolControls[$postedStep]) && in_array($k, $boolControls[$postedStep])) {
                $w[$k] = isset($_POST[$k]) ? sl_bool($_POST[$k]) : 0;
            } else {
                $w[$k] = (int)$defaults[$k];
            }
        } elseif (isset($_POST[$k])) {
            $w[$k] = $_POST[$k];
            if (is_string($w[$k])) { $w[$k] = trim($w[$k]); }
        }
    }
}

$step = isset($_POST['step']) ? (int)$_POST['step'] : (isset($_GET['step']) ? (int)$_GET['step'] : 1);
if ($step < 1 || $step > 5) { $step = 1; }
$errors = array();
$notices = array();
$testResult = null;
$installLog = array();
$installDone = false;
$cleanupDone = false;

/* ---------------- 环境检测 ---------------- */

function i_checks() {
    $items = array();
    $phpOk = version_compare(PHP_VERSION, '5.3.0', '>=');
    $phpHint = version_compare(PHP_VERSION, '7.0.0', '>=') ? '版本满足，推荐' : ($phpOk ? '满足最低要求，建议升级到 PHP 7.0+' : '版本过低，无法运行');
    $items[] = array('name' => 'PHP 版本 >= 5.3', 'status' => $phpOk ? 'ok' : 'fail', 'value' => PHP_VERSION, 'hint' => $phpHint, 'required' => true);

    $json = function_exists('json_encode') && function_exists('json_decode');
    $items[] = array('name' => 'JSON 扩展', 'status' => $json ? 'ok' : 'fail', 'value' => $json ? '支持' : '缺失', 'hint' => '文件存储与 API 必需', 'required' => true);

    $pdo = class_exists('PDO');
    $pdoMysql = $pdo && in_array('mysql', PDO::getAvailableDrivers());
    $mysqli = class_exists('mysqli');
    $dbOk = $pdoMysql || $mysqli;
    $items[] = array('name' => '数据库扩展（PDO_MySQL 或 mysqli）', 'status' => $dbOk ? 'ok' : 'warn', 'value' => $pdoMysql ? 'PDO_MySQL' : ($mysqli ? 'mysqli' : '均未启用'), 'hint' => $dbOk ? '可用于数据库模式' : '无数据库模式仍可安装', 'required' => false);

    $items[] = array('name' => 'mbstring 扩展', 'status' => function_exists('mb_strlen') ? 'ok' : 'warn', 'value' => function_exists('mb_strlen') ? '支持' : '未启用', 'hint' => '未启用时中文截取按字节处理', 'required' => false);
    $items[] = array('name' => 'cURL 扩展', 'status' => function_exists('curl_init') ? 'ok' : 'warn', 'value' => function_exists('curl_init') ? '支持' : '未启用', 'hint' => '仅影响 API 目标链接检测', 'required' => false);
    $items[] = array('name' => 'OpenSSL 扩展', 'status' => extension_loaded('openssl') ? 'ok' : 'warn', 'value' => extension_loaded('openssl') ? '支持' : '未启用', 'hint' => 'SSL SMTP 发信会受影响', 'required' => false);
    $items[] = array('name' => 'GD 扩展', 'status' => function_exists('imagecreatetruecolor') ? 'ok' : 'warn', 'value' => function_exists('imagecreatetruecolor') ? '支持' : '未启用', 'hint' => '本程序不强制依赖', 'required' => false);

    $fw = function_exists('file_put_contents');
    $flock = function_exists('flock');
    $items[] = array('name' => '文件写入函数', 'status' => ($fw && $flock) ? 'ok' : 'fail', 'value' => ($fw ? 'file_put_contents ' : '') . ($flock ? 'flock' : ($fw ? '（缺少 flock）' : '缺失')), 'hint' => '配置与数据保存必需', 'required' => true);

    $rootWritable = is_writable(SL_ROOT);
    $items[] = array('name' => '根目录可写（生成 config.php）', 'status' => $rootWritable ? 'ok' : 'fail', 'value' => $rootWritable ? '可写' : '不可写', 'hint' => '也可安装后手动上传 config.php', 'required' => true);

    $dataDir = SL_ROOT . '/data';
    if (!is_dir($dataDir)) { @mkdir($dataDir, 0777, true); }
    $dataWritable = is_dir($dataDir) && is_writable($dataDir);
    $probe = $dataDir . '/.write-test-' . sl_random_str(6);
    $writeOk = false;
    if ($dataWritable) { $writeOk = @file_put_contents($probe, 'ok') !== false; if ($writeOk) { @unlink($probe); } }
    $items[] = array('name' => 'data 目录可写', 'status' => $writeOk ? 'ok' : 'fail', 'value' => $writeOk ? '可写' : '不可写', 'hint' => '用于配置缓存、限流、日志与无数据库数据', 'required' => true);

    $installWritable = is_writable(dirname(__FILE__)) || is_writable(SL_ROOT);
    $items[] = array('name' => '安装目录可清理', 'status' => $installWritable ? 'ok' : 'warn', 'value' => $installWritable ? '可写' : '只读', 'hint' => '安装完成后可手动删除 install 目录', 'required' => false);

    $sw = isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : '未知';
    $items[] = array('name' => 'Web 服务器', 'status' => 'ok', 'value' => $sw, 'hint' => 'Apache 使用 .htaccess，Nginx 需按文档配置伪静态', 'required' => false);

    $rewrite = i_rewrite_hint();
    $items[] = array('name' => '伪静态（短链 /abc）', 'status' => $rewrite[0] ? 'ok' : 'warn', 'value' => $rewrite[0] ? '预计可用' : '未检测到', 'hint' => $rewrite[1], 'required' => false);

    $disable = (string)ini_get('disable_functions');
    $needFns = array('file_put_contents', 'flock', 'fsockopen');
    $missing = array();
    foreach ($needFns as $fn) {
        if (strpos($disable, $fn) !== false) { $missing[] = $fn; }
    }
    $items[] = array('name' => '关键函数未被禁用', 'status' => count($missing) ? 'warn' : 'ok', 'value' => count($missing) ? ('禁用：' . implode(', ', $missing)) : '正常', 'hint' => 'fsockopen 仅影响邮件功能', 'required' => count($missing) ? false : false);

    $maxExec = (int)ini_get('max_execution_time');
    $items[] = array('name' => '脚本超时时间', 'status' => ($maxExec === 0 || $maxExec >= 30) ? 'ok' : 'warn', 'value' => $maxExec === 0 ? '不限制' : ($maxExec . ' 秒'), 'hint' => '建议不低于 30 秒', 'required' => false);

    $items[] = array('name' => '服务器时间', 'status' => 'ok', 'value' => date('Y-m-d H:i:s'), 'hint' => '时区：' . date_default_timezone_get(), 'required' => false);

    return $items;
}

function i_rewrite_hint() {
    $sw = isset($_SERVER['SERVER_SOFTWARE']) ? strtolower($_SERVER['SERVER_SOFTWARE']) : '';
    $apache = (strpos($sw, 'apache') !== false || strpos($sw, 'litespeed') !== false);
    $mod = false;
    if (function_exists('apache_get_modules')) {
        $mods = @apache_get_modules();
        if (is_array($mods) && in_array('mod_rewrite', $mods)) { $mod = true; }
    }
    if (strpos($sw, 'microsoft-iis') !== false) {
        return array(0, 'IIS 需要 URL Rewrite 模块；未配置时请使用兼容模式（?c=），功能不受影响');
    }
    if (!$apache) {
        return array(0, '未识别为 Apache/LiteSpeed，Nginx 请按文档添加 rewrite 规则，或使用兼容模式');
    }
    if ($mod) {
        return array(1, '.htaccess 已随包提供，且检测到 mod_rewrite，安装后可在后台工具中实测');
    }
    return array(1, '.htaccess 已随包提供；如主机未开启 mod_rewrite，请在后台切换为兼容模式');
}

/* ---------------- 数据库测试 ---------------- */

function i_db_config($w) {
    return array(
        'host' => $w['db_host'],
        'port' => (int)$w['db_port'],
        'socket' => $w['db_socket'],
        'user' => $w['db_user'],
        'pass' => $w['db_pass'],
        'name' => $w['db_name'],
        'prefix' => $w['db_prefix'],
        'charset' => $w['db_charset']
    );
}

function i_validate_storage(&$w, &$errors) {
    if ($w['driver'] === 'mysql') {
        if (!preg_match('/^[A-Za-z0-9\.\-_]{1,255}$/', $w['db_host'])) { $errors[] = '数据库主机格式不正确'; }
        if (!preg_match('/^[0-9]{1,5}$/', (string)$w['db_port']) || (int)$w['db_port'] < 1 || (int)$w['db_port'] > 65535) { $errors[] = '数据库端口不正确'; }
        if ($w['db_user'] === '') { $errors[] = '请填写数据库用户名'; }
        if ($w['db_name'] === '' || !preg_match('/^[A-Za-z0-9_\-]{1,64}$/', $w['db_name'])) { $errors[] = '数据库名只能包含字母、数字、下划线、中划线（1-64 位）'; }
        if (!preg_match('/^[A-Za-z0-9_]{0,32}$/', $w['db_prefix'])) { $errors[] = '数据表前缀只能包含字母、数字、下划线'; }
        if ($w['db_charset'] !== 'utf8' && $w['db_charset'] !== 'utf8mb4') { $w['db_charset'] = 'utf8mb4'; }
        if (!class_exists('PDO') && !class_exists('mysqli')) { $errors[] = '当前 PHP 未启用 PDO_MySQL 或 mysqli，无法使用数据库模式'; }
    } else {
        if ($w['data_path'] === '') { $w['data_path'] = 'data'; }
        if (strpos($w['data_path'], "\0") !== false) { $errors[] = '存储目录不合法'; }
    }
    return count($errors) === 0;
}

function i_db_test($w, &$messages, &$err) {
    $messages = array();
    $err = '';
    try {
        $cfg = i_db_config($w);
        $cfg['name'] = '';
        $store = new SL_Store_MySQL($cfg);
        $messages[] = '连接数据库服务器成功';

        $dbName = $w['db_name'];
        try {
            $store->selectDb($dbName);
            $messages[] = '数据库 ' . $dbName . ' 已存在，可直接使用';
        } catch (Exception $e) {
            if (!$w['db_create']) {
                $err = '数据库 ' . $dbName . ' 不存在，且未勾选“自动创建数据库”';
                return false;
            }
            $store->createDatabase($dbName, $w['db_charset']);
            $messages[] = '数据库 ' . $dbName . ' 创建成功';
            $store->selectDb($dbName);
        }

        $prefix = preg_replace('/[^A-Za-z0-9_]/', '', $w['db_prefix']);
        $testTable = $prefix . 'zz_test_' . sl_random_str(6, 'abcdefghijklmnopqrstuvwxyz0123456789');
        $sql = 'CREATE TABLE `' . $testTable . '` (`id` int(11) NOT NULL AUTO_INCREMENT, `v` varchar(20) DEFAULT NULL, PRIMARY KEY (`id`)) ENGINE=InnoDB DEFAULT CHARSET=' . ($w['db_charset'] === 'utf8' ? 'utf8' : 'utf8mb4');
        try {
            $store->rawQuery($sql);
            $store->rawQuery('INSERT INTO `' . $testTable . '` (`v`) VALUES (\'ok\')');
            $rows = $store->rawQuery('SELECT * FROM `' . $testTable . '`');
            if (count($rows) < 1) { throw new Exception('写入测试数据失败'); }
            $store->rawQuery('DROP TABLE `' . $testTable . '`');
            $messages[] = '建表、写入、查询、删表权限正常';
        } catch (Exception $e) {
            $tryDrop = true;
            try { $store->rawQuery('DROP TABLE IF EXISTS `' . $testTable . '`'); } catch (Exception $e2) { $tryDrop = false; }
            $err = '数据库权限不足：' . $e->getMessage();
            return false;
        }

        $existing = array();
        $tables = $store->rawQuery('SHOW TABLES');
        foreach ($tables as $row) {
            $vals = array_values($row);
            $name = isset($vals[0]) ? $vals[0] : '';
            if (strpos($name, $prefix) === 0) { $existing[] = $name; }
        }
        if (count($existing) > 0) {
            $messages[] = '检测到该前缀下已有 ' . count($existing) . ' 张表：' . implode(', ', array_slice($existing, 0, 6)) . (count($existing) > 6 ? ' ...' : '');
            if (!$w['force']) {
                $messages[] = '如继续安装，请勾选“强制重建数据表”（会清空这些表的数据）';
            }
        }
        $store->close();
        return true;
    } catch (Exception $e) {
        $err = $e->getMessage();
        return false;
    }
}

/* ---------------- 执行安装 ---------------- */

function i_install($w, &$log, &$err) {
    $log = array();
    $err = '';
    $driver = $w['driver'];
    $siteUrl = $w['site_url'] === 'auto' ? 'auto' : rtrim($w['site_url'], '/');

    $store = null;
    try {
        if ($driver === 'mysql') {
            $cfg = i_db_config($w);
            $cfg['name'] = '';
            $store = new SL_Store_MySQL($cfg);
            $log[] = '数据库服务器连接成功';
            try {
                $store->selectDb($w['db_name']);
                $log[] = '使用现有数据库 ' . $w['db_name'];
            } catch (Exception $e) {
                if (!$w['db_create']) { throw new Exception('数据库不存在，且未允许自动创建'); }
                $store->createDatabase($w['db_name'], $w['db_charset']);
                $log[] = '数据库 ' . $w['db_name'] . ' 创建成功';
                $store->selectDb($w['db_name']);
            }

            $prefix = $w['db_prefix'];
            $tables = $store->rawQuery('SHOW TABLES');
            $existing = array();
            foreach ($tables as $row) {
                $vals = array_values($row);
                if (isset($vals[0]) && strpos($vals[0], $prefix) === 0) { $existing[] = $vals[0]; }
            }
            if (count($existing) > 0 && !$w['force']) {
                throw new Exception('该前缀下已存在数据表（' . implode(', ', array_slice($existing, 0, 4)) . '），请更换前缀，或勾选“强制重建”');
            }
            if (count($existing) > 0 && $w['force']) {
                foreach (sl_schema_table_names() as $t) {
                    $name = $prefix . $t;
                    $store->rawQuery('DROP TABLE IF EXISTS `' . str_replace('`', '', $name) . '`');
                }
                $log[] = '已按“强制重建”清理旧数据表';
            }

            $engine = $w['db_engine'] === 'myisam' ? 'MyISAM' : 'InnoDB';
            $res = $store->installSchema($w['db_charset'], $engine);
            foreach ($res['log'] as $line) { $log[] = $line; }
            if (count($res['errors']) > 0) {
                foreach ($res['errors'] as $e) { $log[] = '错误：' . $e; }
                throw new Exception('数据表创建未全部成功，请检查数据库权限或字符集');
            }
        } else {
            $dataPath = $w['data_path'];
            if (strpos($dataPath, '/') === 0 || preg_match('/^[A-Za-z]:/', $dataPath)) { $dir = rtrim($dataPath, '/'); }
            else { $dir = SL_ROOT . '/' . ltrim($dataPath, '/'); }
            if (!is_dir($dir) && !@mkdir($dir, 0777, true)) { throw new Exception('存储目录创建失败：' . $dir); }
            if (!is_writable($dir)) { throw new Exception('存储目录不可写：' . $dir); }
            $dbFile = $dir . '/db.php';
            if (file_exists($dbFile) && filesize($dbFile) > 0 && !$w['force']) {
                throw new Exception('存储目录中已有数据文件 db.php，请勾选“强制重建”或更换目录（原文件会备份）');
            }
            if (file_exists($dbFile) && $w['force']) {
                $bak = $dbFile . '.bak-' . date('YmdHis');
                @rename($dbFile, $bak);
                $log[] = '已备份原数据文件：' . basename($bak);
            }
            $store = new SL_Store_File($dir);
            $res = $store->installSchema();
            foreach ($res['log'] as $line) { $log[] = $line; }
            if (count($res['errors']) > 0) { throw new Exception(implode('；', $res['errors'])); }
        }

        $adminUser = $w['admin_user'];
        $store->insert('admin_users', array(
            'username' => $adminUser,
            'password' => sl_pw_hash($w['admin_pass']),
            'email' => $w['admin_email'],
            'status' => 1,
            'role' => 'super',
            'is_system' => 1,
            'permissions' => '*',
            'created_by' => 0,
            'token_version' => 1,
            'last_login_at' => null,
            'last_login_ip' => null,
            'created_at' => sl_now()
        ));
        $log[] = '管理员账号创建成功';

        $store->insert('smtp_config', array(
            'host' => '',
            'port' => 587,
            'username' => '',
            'password' => '',
            'encryption' => 'tls',
            'from_address' => '',
            'from_name' => $w['site_name'],
            'enabled' => 0,
            'updated_at' => sl_now()
        ));
        $log[] = 'SMTP 默认配置写入成功';

        $rewriteOk = '0';
        if ($w['url_mode'] === 'rewrite') { $rewriteOk = '1'; }
        elseif ($w['url_mode'] === 'auto') { $rewrite = i_rewrite_hint(); $rewriteOk = $rewrite[0] ? '1' : '0'; }

        $configs = sl_default_config();
        $configs['site_name'] = $w['site_name'] !== '' ? $w['site_name'] : 'Linklet';
        $configs['site_desc'] = $w['site_desc'];
        $configs['site_url'] = $siteUrl;
        $configs['timezone'] = $w['timezone'];
        $style = in_array($w['link_style'], array('go', 'g', 's'), true) ? $w['link_style'] : 'go';
        $configs['link_style'] = $style;
        $configs['link_styles_allowed'] = 'go,g,s';
        $configs['url_mode'] = $style === 's' ? 'rewrite' : 'query';
        $configs['rewrite_ok'] = $rewriteOk;
        $configs['default_redirect'] = $w['default_redirect'] === '302' ? '302' : '301';
        $configs['code_min'] = max(1, min(190, (int)$w['code_min']));
        $configs['code_max'] = max((int)$configs['code_min'], min(190, (int)$w['code_max']));
        $configs['code_charset'] = in_array($w['code_charset'], array('mix', 'all', 'lower', 'upper', 'num')) ? $w['code_charset'] : 'mix';
        $configs['public_create'] = $w['public_create'] ? '1' : '0';
        $configs['public_captcha'] = $w['public_captcha'] ? '1' : '0';
        $configs['allow_custom_code'] = $w['allow_custom_code'] ? '1' : '0';
        $configs['allow_password'] = $w['allow_password'] ? '1' : '0';
        $configs['allow_expire'] = $w['allow_expire'] ? '1' : '0';
        $configs['allow_max_visits'] = $w['allow_max_visits'] ? '1' : '0';
        $configs['allow_redirect_mode'] = $w['allow_redirect_mode'] ? '1' : '0';
        $configs['log_visits'] = $w['log_visits'] ? '1' : '0';
        $configs['stats_public'] = $w['stats_public'] ? '1' : '0';
        $configs['admin_email'] = $w['admin_email'];
        $configs['contact_email'] = $w['contact_email'] !== '' ? $w['contact_email'] : '528617363@qq.com';
        $configs['install_time'] = sl_now();
        $configs['install_version'] = SL_VERSION;

        foreach ($configs as $k => $v) {
            $store->setConfig($k, $v);
        }
        $log[] = '系统配置写入成功';

        $store->insert('stats_daily', array('day' => date('Y-m-d'), 'visits' => 0, 'links' => 0, 'api_calls' => 0));
        $log[] = '统计初始化完成';

        if ($driver === 'mysql') { $store->close(); }

        $secret = sl_random_hex(32);
        $apiSalt = sl_random_str(32);
        $cfgArr = array(
            'driver' => $driver,
            'db' => $driver === 'mysql' ? array(
                'host' => $w['db_host'],
                'port' => (int)$w['db_port'],
                'socket' => $w['db_socket'],
                'name' => $w['db_name'],
                'user' => $w['db_user'],
                'pass' => $w['db_pass'],
                'prefix' => $w['db_prefix'],
                'charset' => $w['db_charset']
            ) : array(),
            'file' => array('path' => $w['data_path']),
            'secret' => $secret,
            'api_salt' => $apiSalt,
            'debug' => $w['debug'] ? 1 : 0,
            'timezone' => $w['timezone'],
            'version' => SL_VERSION,
            'installed_at' => sl_now()
        );
        $code = "<?php\n/* 由安装向导生成，请勿直接访问 */\nif (!defined('SL_ROOT')) { header('HTTP/1.1 404 Not Found'); exit; }\nreturn " . var_export($cfgArr, true) . ";\n";
        if (!sl_write_file(SL_ROOT . '/config.php', $code)) {
            throw new Exception('config.php 写入失败，请检查根目录权限');
        }
        @chmod(SL_ROOT . '/config.php', 0644);
        $log[] = '配置文件 config.php 写入成功';

        $lock = json_encode(array('installed_at' => sl_now(), 'version' => SL_VERSION, 'driver' => $driver, 'site_url' => $siteUrl));
        if (!sl_write_file(SL_ROOT . '/install.lock', $lock)) {
            throw new Exception('install.lock 写入失败，请检查根目录权限');
        }
        $log[] = '安装锁生成成功';
        return true;
    } catch (Exception $e) {
        $err = $e->getMessage();
        return false;
    }
}

/* ---------------- 动作处理 ---------------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_cleanup'])) {
    if (!file_exists($lockFile)) {
        $errors[] = '系统尚未安装完成，不能清理安装目录';
        $step = 6;
    } else {
        $dir = dirname(__FILE__);
        $ok = sl_rmdir_recursive($dir);
        if ($ok) {
            header('Location: ' . $adminUrl);
            exit;
        }
        $cleanupDone = false;
        header('Location: ' . $self . '?err=cleanup');
        exit;
    }
}

if (file_exists($lockFile) && !isset($_POST['do_cleanup'])) {
    $installed = true;
} else {
    $installed = false;
}

if (!$installed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($step === 1 && isset($_POST['do_next'])) {
        if (!isset($_POST['agree'])) { $errors[] = '请先阅读并同意安装说明'; }
        $checks = i_checks();
        foreach ($checks as $c) {
            if ($c['required'] && $c['status'] === 'fail') { $errors[] = '环境检测未通过：' . $c['name']; }
        }
        if (count($errors) === 0) { $step = 2; }
    } elseif ($step === 2 && isset($_POST['do_next'])) {
        if ($w['driver'] !== 'mysql' && $w['driver'] !== 'file') { $errors[] = '请选择存储模式'; }
        if (count($errors) === 0) { $step = 3; }
    } elseif ($step === 3) {
        if (isset($_POST['do_test'])) {
            if (i_validate_storage($w, $errors)) {
                if ($w['driver'] === 'mysql') {
                    $ok = i_db_test($w, $notices, $testErr);
                    if (!$ok) { $errors[] = $testErr; }
                    $testResult = array('ok' => $ok, 'messages' => $notices);
                } else {
                    $dir = $w['data_path'];
                    if (strpos($dir, '/') !== 0 && !preg_match('/^[A-Za-z]:/', $dir)) { $dir = SL_ROOT . '/' . ltrim($dir, '/'); }
                    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
                    $ok = is_dir($dir) && is_writable($dir);
                    if ($ok) {
                        $probe = rtrim($dir, '/') . '/.test-' . sl_random_str(5);
                        $ok = @file_put_contents($probe, 'ok') !== false;
                        if ($ok) { @unlink($probe); }
                    }
                    $notices = $ok ? array('目录存在且可写：' . $dir) : array('目录不可写，请先创建并设置 755/777 权限：' . $dir);
                    if (!$ok) { $errors[] = '存储目录不可写'; }
                    $testResult = array('ok' => $ok, 'messages' => $notices);
                }
            }
        } elseif (isset($_POST['do_next'])) {
            if (i_validate_storage($w, $errors)) { $step = 4; }
        }
    } elseif ($step === 4 && isset($_POST['do_next'])) {
        if ($w['site_name'] === '') { $errors[] = '请填写站点名称'; }
        if ($w['site_url'] !== 'auto' && !sl_valid_url($w['site_url'])) { $errors[] = '站点地址必须是以 http:// 或 https:// 开头的完整地址'; }
        if (!preg_match('/^[A-Za-z0-9_@\.\-]{3,64}$/', $w['admin_user'])) { $errors[] = '管理员用户名 3-64 位，只能包含字母、数字、下划线、@、点、中划线'; }
        if (strlen($w['admin_pass']) < 6) { $errors[] = '管理员密码至少 6 位'; }
        if ($w['admin_pass'] !== $w['admin_pass2']) { $errors[] = '两次输入的管理员密码不一致'; }
        if (!sl_valid_email($w['admin_email'])) { $errors[] = '管理员邮箱格式不正确'; }
        if ($w['contact_email'] !== '' && !sl_valid_email($w['contact_email'])) { $errors[] = '联系邮箱格式不正确'; }
        if ((int)$w['code_min'] < 1 || (int)$w['code_min'] > 190 || (int)$w['code_max'] < (int)$w['code_min'] || (int)$w['code_max'] > 190) {
            $errors[] = '短码长度需在 1-190 之间，且最大值不小于最小值';
        }
        if (count($errors) === 0) { $step = 5; }
    } elseif ($step === 5 && isset($_POST['do_install'])) {
        if (i_validate_storage($w, $errors)) {
            $ok = i_install($w, $installLog, $installErr);
            if ($ok) {
                $installDone = true;
                $step = 6;
            } else {
                $errors[] = $installErr;
                $installLog[] = '安装中止：' . $installErr;
            }
        }
    }
}

if ($step === 6 && $installDone === false && !isset($cleanupFail)) {
    $step = 5;
}

$checks = ($step === 1) ? i_checks() : array();
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="zh-CN">
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1" />
<title>安装向导 - Linklet</title>
<link rel="stylesheet" type="text/css" href="<?php echo i_h($base); ?>/install/style.css" />
</head>
<body>
<div class="install-top"><div class="wrap"><span class="logo">Linklet</span><span class="ver">v2.2 安装向导</span></div></div>
<div class="wrap">

<?php if ($installed): ?>
    <div class="card">
        <?php if (isset($_GET['err']) && $_GET['err'] === 'cleanup'): ?>
        <div class="alert alert-err">自动删除失败，请通过 FTP 手动删除整个 install 目录。</div>
        <?php endif; ?>
        <div class="done-icon">OK</div>
        <h1>系统已经安装</h1>
        <p class="muted">如需重新安装，请先通过 FTP 删除根目录下的 <code>install.lock</code> 与 <code>config.php</code>，再访问本页面。</p>
        <p style="margin-top:18px"><a class="btn btn-primary" href="<?php echo i_h($adminUrl); ?>">进入管理后台</a> <a class="btn" href="<?php echo i_h($base); ?>/index.php">访问站点首页</a></p>
        <?php if (file_exists(dirname(__FILE__))): ?>
        <form method="post" action="<?php echo i_h($self); ?>" style="margin-top:22px" onsubmit="return confirm('确定删除 install 安装目录？删除后无法再从网页安装，但系统会正常运行。');">
            <input type="hidden" name="do_cleanup" value="1" />
            <button type="submit" class="btn btn-danger">删除 install 安装目录（推荐）</button>
        </form>
        <?php endif; ?>
    </div>

<?php elseif ($step === 6): ?>
    <div class="card">
        <div class="done-icon">OK</div>
        <h1>安装完成</h1>
        <p class="muted">请立即完成下面的安全操作，再开始使用。</p>
        <div class="install-log">
            <?php foreach ($installLog as $line): ?><div><?php echo i_h($line); ?></div><?php endforeach; ?>
        </div>
        <div class="security-box">
            <h3>安全清单</h3>
            <ol>
                <li>删除 <code>install</code> 安装目录（下方可一键删除）。</li>
                <li>确认 <code>config.php</code> 权限为 644，不要公开分享。</li>
                <li>如果使用数据库模式，定期备份数据库；无数据库模式请备份 <code>data/db.php</code>。</li>
                <li>后台地址：<a href="<?php echo i_h($adminUrl); ?>"><?php echo i_h($adminUrl); ?></a>，请妥善保管管理员账号。</li>
                <li>建议开启 HTTPS，并在后台“系统设置 - 安全”中开启强制 HTTPS。</li>
            </ol>
        </div>
        <p style="margin-top:18px">
            <a class="btn btn-primary" href="<?php echo i_h($adminUrl); ?>">进入管理后台</a>
            <a class="btn" href="<?php echo i_h($base); ?>/index.php">访问首页</a>
            <a class="btn" href="<?php echo i_h($base); ?>/docs.php">API 文档</a>
        </p>
        <form method="post" action="<?php echo i_h($self); ?>" style="margin-top:20px" onsubmit="return confirm('确定删除 install 安装目录？');">
            <input type="hidden" name="do_cleanup" value="1" />
            <button type="submit" class="btn btn-danger">一键删除 install 目录</button>
            <span class="small muted">若删除失败，请用 FTP 手动删除整个 install 文件夹</span>
        </form>
    </div>

<?php else: ?>
    <div class="steps">
        <?php
        $stepNames = array(1 => '环境检测', 2 => '存储模式', 3 => '连接参数', 4 => '站点设置', 5 => '确认安装');
        foreach ($stepNames as $n => $label) {
            $cls = $n === $step ? 'on' : ($n < $step ? 'done' : '');
            echo '<div class="step ' . $cls . '"><span class="num">' . $n . '</span>' . $label . '</div>';
        }
        ?>
    </div>

    <?php if (count($errors) > 0): ?>
        <div class="alert alert-err">
            <?php foreach ($errors as $e): ?><div><?php echo i_h($e); ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($testResult !== null && count($testResult['messages']) > 0): ?>
        <div class="alert <?php echo $testResult['ok'] ? 'alert-ok' : 'alert-err'; ?>">
            <?php foreach ($testResult['messages'] as $m): ?><div><?php echo i_h($m); ?></div><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($step === 1): ?>
    <div class="card">
        <h1>欢迎使用 Linklet</h1>
        <p class="muted">本向导会检测服务器环境，并引导你完成数据库（可选）与站点参数配置。全部设置都可以在安装后于后台修改。</p>

        <h2>环境检测</h2>
        <div class="table-wrap">
            <table class="check-table">
                <tr><th>检测项</th><th>当前值</th><th>结果</th><th>说明</th></tr>
                <?php foreach ($checks as $c): ?>
                <tr>
                    <td><?php echo i_h($c['name']); ?><?php if ($c['required']): ?><span class="req">必需</span><?php endif; ?></td>
                    <td><?php echo i_h($c['value']); ?></td>
                    <td><span class="tag tag-<?php echo $c['status']; ?>"><?php echo $c['status'] === 'ok' ? '通过' : ($c['status'] === 'warn' ? '建议' : '不通过'); ?></span></td>
                    <td class="muted"><?php echo i_h($c['hint']); ?></td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>

        <div class="notice">
            <strong>安装说明：</strong>本程序支持 PHP 5.3 - 8.x，支持 MySQL/MariaDB 与“无数据库”文件存储两种模式；支持任意域名、二级域名、子目录安装，安装后自动识别当前域名。
        </div>

        <form method="post" action="<?php echo i_h($self); ?>">
            <input type="hidden" name="step" value="1" />
            <label class="agree"><input type="checkbox" name="agree" value="1" /> 我已阅读安装说明，并确认服务器环境符合要求</label>
            <div class="actions"><button type="submit" name="do_next" value="1" class="btn btn-primary">开始安装</button></div>
        </form>
    </div>

    <?php elseif ($step === 2): ?>
    <div class="card">
        <h1>选择数据存储方式</h1>
        <p class="muted">两种模式功能完全一致，可随时在后台导出备份。虚拟主机没有数据库时选“无数据库模式”即可。</p>
        <form method="post" action="<?php echo i_h($self); ?>">
            <input type="hidden" name="step" value="2" />
            <?php foreach ($w as $k => $v): if (in_array($k, $boolKeys) || is_array($v)) { continue; } ?>
                <input type="hidden" name="<?php echo i_h($k); ?>" value="<?php echo i_h($v); ?>" />
            <?php endforeach; ?>
            <div class="mode-option">
                <label>
                    <input type="radio" name="driver" value="mysql"<?php echo $w['driver'] === 'mysql' ? ' checked="checked"' : ''; ?> />
                    <strong>数据库模式（MySQL / MariaDB）</strong>
                </label>
                <p class="muted">适合有独立数据库的空间，数据量大时性能更好。支持自定义库名、用户名、密码与表前缀。</p>
            </div>
            <div class="mode-option">
                <label>
                    <input type="radio" name="driver" value="file"<?php echo $w['driver'] === 'file' ? ' checked="checked"' : ''; ?> />
                    <strong>无数据库模式（文件存储）</strong>
                </label>
                <p class="muted">不需要任何数据库，数据保存在 data/db.php。适合免费空间、纯静态空间或不想配置数据库的场景。</p>
            </div>
            <div class="actions">
                <a class="btn" href="<?php echo i_h($self); ?>?step=1">上一步</a>
                <button type="submit" name="do_next" value="1" class="btn btn-primary">下一步</button>
            </div>
        </form>
    </div>

    <?php elseif ($step === 3): ?>
    <div class="card">
        <h1><?php echo $w['driver'] === 'mysql' ? '数据库连接参数' : '文件存储参数'; ?></h1>
        <p class="muted">所有参数都可以自由填写，不要求使用主机商默认的库名或用户名（只要数据库账号有相应权限）。</p>
        <form method="post" action="<?php echo i_h($self); ?>">
            <input type="hidden" name="step" value="3" />
            <input type="hidden" name="driver" value="<?php echo i_h($w['driver']); ?>" />
            <?php if ($w['driver'] === 'mysql'): ?>
                <div class="form-row"><label>数据库地址</label><div class="ctl"><input type="text" name="db_host" value="<?php echo i_h($w['db_host']); ?>" /> <span class="small muted">如 localhost、127.0.0.1 或主机商提供的地址</span></div></div>
                <div class="form-row"><label>端口</label><div class="ctl"><input type="text" name="db_port" value="<?php echo i_h($w['db_port']); ?>" style="width:100px" /> <span class="small muted">默认 3306</span></div></div>
                <div class="form-row"><label>Socket（可选）</label><div class="ctl"><input type="text" name="db_socket" value="<?php echo i_h($w['db_socket']); ?>" /> <span class="small muted">一般留空，特殊主机可填 /tmp/mysql.sock</span></div></div>
                <div class="form-row"><label>数据库名</label><div class="ctl"><input type="text" name="db_name" value="<?php echo i_h($w['db_name']); ?>" /> <span class="small muted">可自定义，如 my_shortlink</span></div></div>
                <div class="form-row"><label>数据库用户名</label><div class="ctl"><input type="text" name="db_user" value="<?php echo i_h($w['db_user']); ?>" /></div></div>
                <div class="form-row"><label>数据库密码</label><div class="ctl"><input type="password" name="db_pass" value="<?php echo i_h($w['db_pass']); ?>" /></div></div>
                <div class="form-row"><label>数据表前缀</label><div class="ctl"><input type="text" name="db_prefix" value="<?php echo i_h($w['db_prefix']); ?>" style="width:140px" /> <span class="small muted">同一数据库装多个程序时用于区分</span></div></div>
                <div class="form-row"><label>字符集</label><div class="ctl"><select name="db_charset"><option value="utf8mb4"<?php echo i_selected('utf8mb4', $w['db_charset']); ?>>utf8mb4（推荐，支持表情）</option><option value="utf8"<?php echo i_selected('utf8', $w['db_charset']); ?>>utf8（老数据库兼容）</option></select></div></div>
                <div class="form-row"><label>数据表引擎</label><div class="ctl"><select name="db_engine"><option value="auto"<?php echo i_selected('auto', $w['db_engine']); ?>>自动（优先 InnoDB）</option><option value="myisam"<?php echo i_selected('myisam', $w['db_engine']); ?>>MyISAM（老主机兼容）</option></select></div></div>
                <div class="form-row"><label>数据库不存在时</label><div class="ctl"><label class="inline"><input type="checkbox" name="db_create" value="1"<?php echo i_checked($w['db_create']); ?> /> 自动创建数据库（需要账号有 CREATE 权限）</label></div></div>
                <div class="form-row"><label>强制重建</label><div class="ctl"><label class="inline"><input type="checkbox" name="force" value="1"<?php echo i_checked($w['force']); ?> /> 该前缀下已有表时清空并重建（危险，会丢失旧数据）</label></div></div>
            <?php else: ?>
                <div class="form-row"><label>存储目录</label><div class="ctl"><input type="text" name="data_path" value="<?php echo i_h($w['data_path']); ?>" /> <span class="small muted">相对程序根目录，默认 data；也可填服务器绝对路径</span></div></div>
                <div class="form-row"><label>强制重建</label><div class="ctl"><label class="inline"><input type="checkbox" name="force" value="1"<?php echo i_checked($w['force']); ?> /> 已有 db.php 时备份并重新初始化（原数据会保留为 .bak 文件）</label></div></div>
                <div class="notice">无数据库模式不需要填写任何数据库信息。安装后请定期备份 <code>data/db.php</code>。</div>
            <?php endif; ?>
            <?php foreach ($w as $k => $v): if (in_array($k, $boolKeys) || in_array($k, array('driver', 'db_host', 'db_port', 'db_socket', 'db_name', 'db_user', 'db_pass', 'db_prefix', 'db_charset', 'db_engine', 'data_path')) || is_array($v)) { continue; } ?>
                <input type="hidden" name="<?php echo i_h($k); ?>" value="<?php echo i_h($v); ?>" />
            <?php endforeach; ?>
            <div class="actions">
                <a class="btn" href="<?php echo i_h($self); ?>?step=2">上一步</a>
                <button type="submit" name="do_test" value="1" class="btn">测试连接 / 权限</button>
                <button type="submit" name="do_next" value="1" class="btn btn-primary">下一步</button>
            </div>
        </form>
    </div>

    <?php elseif ($step === 4): ?>
    <div class="card">
        <h1>站点设置与管理员账号</h1>
        <p class="muted">这些设置安装后都可以在后台修改。站点地址保持“自动识别”即可支持任意域名与子目录。</p>
        <form method="post" action="<?php echo i_h($self); ?>">
            <input type="hidden" name="step" value="4" />
            <?php foreach ($w as $k => $v): if ($k === 'admin_pass2' || is_array($v) || in_array($k, $boolKeys)) { continue; } ?>
                <input type="hidden" name="<?php echo i_h($k); ?>" value="<?php echo i_h($v); ?>" />
            <?php endforeach; ?>
            <?php foreach (array('db_create', 'force', 'debug') as $bk): ?>
                <input type="hidden" name="<?php echo i_h($bk); ?>" value="<?php echo $w[$bk] ? '1' : '0'; ?>" />
            <?php endforeach; ?>

            <h2>基本设置</h2>
            <div class="form-row"><label>站点名称</label><div class="ctl"><input type="text" name="site_name" value="<?php echo i_h($w['site_name']); ?>" /></div></div>
            <div class="form-row"><label>站点描述</label><div class="ctl"><input type="text" name="site_desc" value="<?php echo i_h($w['site_desc']); ?>" /></div></div>
            <div class="form-row"><label>站点地址</label><div class="ctl"><input type="radio" name="site_url_mode" value="auto"<?php echo $w['site_url'] === 'auto' ? ' checked="checked"' : ''; ?> onclick="document.getElementById('siteUrlInput').value='auto';" /> 自动识别当前域名（推荐）<br />
                <input type="radio" name="site_url_mode" value="manual"<?php echo $w['site_url'] !== 'auto' ? ' checked="checked"' : ''; ?> onclick="document.getElementById('siteUrlInput').focus();" /> 固定地址：
                <input type="text" id="siteUrlInput" name="site_url" value="<?php echo i_h($w['site_url']); ?>" style="width:70%" placeholder="https://example.com/shortlink" /></div></div>
            <div class="form-row"><label>时区</label><div class="ctl"><select name="timezone">
                <?php
                $tzs = array('Asia/Shanghai', 'Asia/Hong_Kong', 'Asia/Taipei', 'Asia/Tokyo', 'Asia/Seoul', 'Asia/Singapore', 'UTC', 'Europe/London', 'America/New_York', 'America/Los_Angeles');
                foreach ($tzs as $tz) { echo '<option value="' . i_h($tz) . '"' . i_selected($tz, $w['timezone']) . '>' . i_h($tz) . '</option>'; }
                ?>
            </select></div></div>
            <div class="form-row"><label>短链形式</label><div class="ctl"><select name="link_style">
                <option value="go"<?php echo i_selected('go', $w['link_style']); ?>>go.php?c=abc（默认，无需伪静态）</option>
                <option value="g"<?php echo i_selected('g', $w['link_style']); ?>>g.php?g=abc（无需伪静态）</option>
                <option value="s"<?php echo i_selected('s', $w['link_style']); ?>>/s/abc（需要伪静态规则）</option>
            </select> <span class="small muted">三种形式安装后都能在后台随时切换，也可给不同 API 密钥分配不同形式</span></div></div>
            <div class="form-row"><label>默认跳转</label><div class="ctl"><select name="default_redirect"><option value="301"<?php echo i_selected('301', $w['default_redirect']); ?>>301 永久</option><option value="302"<?php echo i_selected('302', $w['default_redirect']); ?>>302 临时</option></select></div></div>

            <h2>短链与前台</h2>
            <div class="form-row"><label>短码长度</label><div class="ctl"><input type="text" name="code_min" value="<?php echo i_h($w['code_min']); ?>" style="width:80px" /> 至 <input type="text" name="code_max" value="<?php echo i_h($w['code_max']); ?>" style="width:80px" /> 位</div></div>
            <div class="form-row"><label>短码字符集</label><div class="ctl"><select name="code_charset">
                <option value="mix"<?php echo i_selected('mix', $w['code_charset']); ?>>大小写字母 + 数字（排除易混淆字符）</option>
                <option value="all"<?php echo i_selected('all', $w['code_charset']); ?>>全部字母 + 数字</option>
                <option value="num"<?php echo i_selected('num', $w['code_charset']); ?>>纯数字</option>
                <option value="lower"<?php echo i_selected('lower', $w['code_charset']); ?>>小写字母</option>
                <option value="upper"<?php echo i_selected('upper', $w['code_charset']); ?>>大写字母</option>
            </select></div></div>
            <div class="form-row"><label>网页端创建</label><div class="ctl"><label class="inline"><input type="checkbox" name="public_create" value="1"<?php echo i_checked($w['public_create']); ?> /> 允许访客在首页直接生成短链</label></div></div>
            <div class="form-row"><label>图形/算术验证</label><div class="ctl"><label class="inline"><input type="checkbox" name="public_captcha" value="1"<?php echo i_checked($w['public_captcha']); ?> /> 公开创建时要求回答简单算术题（防刷）</label></div></div>
            <div class="form-row"><label>自定义短码</label><div class="ctl"><label class="inline"><input type="checkbox" name="allow_custom_code" value="1"<?php echo i_checked($w['allow_custom_code']); ?> /> 允许前台填写自定义短码</label></div></div>
            <div class="form-row"><label>访问密码</label><div class="ctl"><label class="inline"><input type="checkbox" name="allow_password" value="1"<?php echo i_checked($w['allow_password']); ?> /> 允许给短链设置访问密码</label></div></div>
            <div class="form-row"><label>有效期</label><div class="ctl"><label class="inline"><input type="checkbox" name="allow_expire" value="1"<?php echo i_checked($w['allow_expire']); ?> /> 允许设置有效期</label></div></div>
            <div class="form-row"><label>最大访问次数</label><div class="ctl"><label class="inline"><input type="checkbox" name="allow_max_visits" value="1"<?php echo i_checked($w['allow_max_visits']); ?> /> 允许限制访问次数</label></div></div>
            <div class="form-row"><label>多种跳转方式</label><div class="ctl"><label class="inline"><input type="checkbox" name="allow_redirect_mode" value="1"<?php echo i_checked($w['allow_redirect_mode']); ?> /> 允许前台选择 HTML / JS / 弹窗 / 倒计时跳转</label></div></div>
            <div class="form-row"><label>访问日志</label><div class="ctl"><label class="inline"><input type="checkbox" name="log_visits" value="1"<?php echo i_checked($w['log_visits']); ?> /> 记录每次访问的 IP、UA（数据量较大，默认关闭）</label></div></div>
            <div class="form-row"><label>公开统计页</label><div class="ctl"><label class="inline"><input type="checkbox" name="stats_public" value="1"<?php echo i_checked($w['stats_public']); ?> /> 允许访客查看短链访问统计</label></div></div>

            <h2>管理员账号</h2>
            <div class="form-row"><label>用户名</label><div class="ctl"><input type="text" name="admin_user" value="<?php echo i_h($w['admin_user']); ?>" /></div></div>
            <div class="form-row"><label>密码</label><div class="ctl"><input type="password" name="admin_pass" value="<?php echo i_h($w['admin_pass']); ?>" /> <span class="small muted">至少 6 位，建议 12 位以上</span></div></div>
            <div class="form-row"><label>确认密码</label><div class="ctl"><input type="password" name="admin_pass2" value="<?php echo i_h($w['admin_pass2']); ?>" /></div></div>
            <div class="form-row"><label>管理员邮箱</label><div class="ctl"><input type="text" name="admin_email" value="<?php echo i_h($w['admin_email']); ?>" /> <span class="small muted">用于接收密钥提醒与找回通知，可留空</span></div></div>
            <div class="form-row"><label>前台联系邮箱</label><div class="ctl"><input type="text" name="contact_email" value="<?php echo i_h($w['contact_email']); ?>" /> <span class="small muted">显示在前台页脚或右侧，安装后可在后台改位置或关闭</span></div></div>

            <div class="actions">
                <a class="btn" href="<?php echo i_h($self); ?>?step=3">上一步</a>
                <button type="submit" name="do_next" value="1" class="btn btn-primary">下一步</button>
            </div>
        </form>
    </div>

    <?php elseif ($step === 5): ?>
    <div class="card">
        <h1>确认安装</h1>
        <p class="muted">请核对以下信息，确认后开始创建数据表/数据文件、写入配置与管理员账号。</p>
        <div class="table-wrap">
            <table class="sum-table">
                <tr><th>存储模式</th><td><?php echo $w['driver'] === 'mysql' ? '数据库（MySQL/MariaDB）' : '无数据库（文件存储）'; ?></td></tr>
                <?php if ($w['driver'] === 'mysql'): ?>
                <tr><th>数据库</th><td><?php echo i_h($w['db_user']); ?>@<?php echo i_h($w['db_host']); ?>:<?php echo i_h($w['db_port']); ?> / <?php echo i_h($w['db_name']); ?></td></tr>
                <tr><th>表前缀</th><td><?php echo i_h($w['db_prefix']); ?>（字符集 <?php echo i_h($w['db_charset']); ?>）</td></tr>
                <?php else: ?>
                <tr><th>存储目录</th><td><?php echo i_h($w['data_path']); ?>/db.php</td></tr>
                <?php endif; ?>
                <tr><th>站点名称</th><td><?php echo i_h($w['site_name']); ?></td></tr>
                <tr><th>站点地址</th><td><?php echo $w['site_url'] === 'auto' ? '自动识别当前域名' : i_h($w['site_url']); ?></td></tr>
                <tr><th>短链形式</th><td><?php echo $w['link_style'] === 's' ? '/s/abc（伪静态）' : ($w['link_style'] === 'g' ? 'g.php?g=abc' : 'go.php?c=abc'); ?></td></tr>
                <tr><th>联系邮箱</th><td><?php echo i_h($w['contact_email']); ?></td></tr>
                <tr><th>默认跳转</th><td><?php echo i_h($w['default_redirect']); ?></td></tr>
                <tr><th>短码</th><td><?php echo i_h($w['code_min']); ?>-<?php echo i_h($w['code_max']); ?> 位 / <?php echo i_h($w['code_charset']); ?></td></tr>
                <tr><th>公开创建</th><td><?php echo $w['public_create'] ? '开启' : '关闭'; ?> <?php echo $w['public_captcha'] ? '（需要算术验证）' : ''; ?></td></tr>
                <tr><th>管理员</th><td><?php echo i_h($w['admin_user']); ?>（密码已设置）</td></tr>
                <tr><th>管理员邮箱</th><td><?php echo $w['admin_email'] !== '' ? i_h($w['admin_email']) : '未填写'; ?></td></tr>
            </table>
        </div>
        <?php if (count($installLog) > 0): ?>
        <div class="install-log">
            <?php foreach ($installLog as $line): ?><div><?php echo i_h($line); ?></div><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <form method="post" action="<?php echo i_h($self); ?>">
            <input type="hidden" name="step" value="5" />
            <?php foreach ($w as $k => $v): if (is_array($v) || $k === 'admin_pass2') { continue; }
                if (in_array($k, $boolKeys)) { if ($v) { ?>
                    <input type="hidden" name="<?php echo i_h($k); ?>" value="1" />
                <?php } continue; } ?>
                <input type="hidden" name="<?php echo i_h($k); ?>" value="<?php echo i_h($v); ?>" />
            <?php endforeach; ?>
            <div class="actions">
                <a class="btn" href="<?php echo i_h($self); ?>?step=4">上一步</a>
                <button type="submit" name="do_install" value="1" class="btn btn-primary">开始安装</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>
<div class="install-foot">Linklet v2.2 · Simple links, lightly shared. · 如遇到问题请查阅 README.md</div>
</body>
</html>
