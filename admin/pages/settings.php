<?php
if (!defined('SL_ROOT')) { exit; }

$store = sl_store();
$tab = isset($_GET['tab']) ? (string)$_GET['tab'] : 'general';
$tabs = array('general', 'links', 'security', 'email', 'install', 'data');
if (!in_array($tab, $tabs, true)) { $tab = 'general'; }

/* ---------- 数据导出 ---------- */
if ($tab === 'data' && isset($_GET['export'])) {
    $type = $_GET['export'] === 'json' ? 'json' : 'csv';
    $links = $store->all('short_links', array(), 'id ASC', 0, 0);
    if ($type === 'json') {
        $out = array();
        foreach ($links as $l) {
            $out[] = array(
                'short_code' => $l['short_code'], 'long_url' => $l['long_url'],
                'password' => !empty($l['password']) ? '1' : '0',
                'visits' => (int)$l['visits'], 'max_visits' => (int)$l['max_visits'],
                'status' => (int)$l['status'], 'expire_at' => $l['expire_at'],
                'redirect_mode' => (int)$l['redirect_mode'], 'note' => $l['note'],
                'created_at' => $l['created_at']
            );
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="linklet-' . date('Ymd-His') . '.json"');
        echo sl_json($out);
        exit;
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="linklet-' . date('Ymd-His') . '.csv"');
    echo "\xEF\xBB\xBF";
    echo "id,short_code,long_url,has_password,visits,max_visits,status,expire_at,redirect_mode,created_at,note\n";
    foreach ($links as $l) {
        $fields = array($l['id'], $l['short_code'], $l['long_url'], !empty($l['password']) ? 1 : 0, $l['visits'], $l['max_visits'], $l['status'], $l['expire_at'], $l['redirect_mode'], $l['created_at'], $l['note']);
        $line = array();
        foreach ($fields as $f) { $line[] = '"' . str_replace('"', '""', (string)$f) . '"'; }
        echo implode(',', $line) . "\n";
    }
    exit;
}

$errMsg = '';
$okMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!sl_csrf_check()) { sl_redirect(sl_admin_url_p('settings', 'tab=' . $tab . '&err=csrf')); exit; }
    $postTab = isset($_POST['tab']) ? (string)$_POST['tab'] : $tab;

    if ($postTab === 'general') {
        $siteUrl = isset($_POST['site_url']) ? trim((string)$_POST['site_url']) : 'auto';
        if ($siteUrl !== 'auto' && !preg_match('#^https?://[^\s]+$#i', $siteUrl)) {
            sl_redirect(sl_admin_url_p('settings', 'tab=general&err=url')); exit;
        }
        if ($siteUrl !== 'auto') { $siteUrl = rtrim($siteUrl, '/'); }
        $color = isset($_POST['theme_color']) ? trim((string)$_POST['theme_color']) : '#165DFF';
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) { $color = '#165DFF'; }
        $tz = isset($_POST['timezone']) ? (string)$_POST['timezone'] : 'Asia/Shanghai';
        if (!in_array($tz, timezone_identifiers_list(), true)) { $tz = 'Asia/Shanghai'; }
        $redirect = isset($_POST['default_redirect']) && $_POST['default_redirect'] === '302' ? '302' : '301';
        $contactPos = isset($_POST['contact_position']) && in_array($_POST['contact_position'], array('footer', 'side', 'both', 'none'), true) ? $_POST['contact_position'] : 'footer';
        $clockSrc = isset($_POST['clock_source']) && $_POST['clock_source'] === 'server' ? 'server' : 'local';
        $store->configSetMany(array(
            'site_name' => sl_strim(trim((string)$_POST['site_name']), 60, ''),
            'site_desc' => sl_strim(trim((string)$_POST['site_desc']), 200, ''),
            'site_url' => $siteUrl,
            'timezone' => $tz,
            'default_redirect' => $redirect,
            'icp' => sl_strim(trim((string)$_POST['icp']), 80, ''),
            'footer_text' => sl_strim(trim((string)$_POST['footer_text']), 200, ''),
            'theme_color' => $color,
            'brand_mark' => sl_strim(trim(isset($_POST['brand_mark']) ? (string)$_POST['brand_mark'] : 'L'), 2, 'L'),
            'home_title' => sl_strim(trim(isset($_POST['home_title']) ? (string)$_POST['home_title'] : ''), 100, ''),
            'home_intro' => sl_strim(trim(isset($_POST['home_intro']) ? (string)$_POST['home_intro'] : ''), 300, ''),
            'home_badges' => sl_strim(trim(isset($_POST['home_badges']) ? (string)$_POST['home_badges'] : ''), 300, ''),
            'notice_enabled' => !empty($_POST['notice_enabled']) ? '1' : '0',
            'notice_md' => (string)(isset($_POST['notice_md']) ? $_POST['notice_md'] : ''),
            'contact_email' => sl_strim(trim(isset($_POST['contact_email']) ? (string)$_POST['contact_email'] : ''), 190, ''),
            'contact_label' => sl_strim(trim(isset($_POST['contact_label']) ? (string)$_POST['contact_label'] : '联系我们'), 30, '联系我们'),
            'contact_position' => $contactPos,
            'contact_extra' => sl_strim(trim(isset($_POST['contact_extra']) ? (string)$_POST['contact_extra'] : ''), 120, ''),
            'clock_enabled' => !empty($_POST['clock_enabled']) ? '1' : '0',
            'clock_source' => $clockSrc,
            'clock_fullscreen' => !empty($_POST['clock_fullscreen']) ? '1' : '0',
            'custom_css' => str_replace('</style', '', isset($_POST['custom_css']) ? (string)$_POST['custom_css'] : ''),
            'custom_head' => (string)(isset($_POST['custom_head']) ? $_POST['custom_head'] : ''),
            'custom_footer' => (string)(isset($_POST['custom_footer']) ? $_POST['custom_footer'] : ''),
            'hide_admin_link' => !empty($_POST['hide_admin_link']) ? '1' : '0',
            'show_docs_page' => !empty($_POST['show_docs_page']) ? '1' : '0',
            'show_stats_page' => !empty($_POST['show_stats_page']) ? '1' : '0',
            'show_home_stats' => !empty($_POST['show_home_stats']) ? '1' : '0',
            'stats_public' => !empty($_POST['stats_public']) ? '1' : '0',
            'maintenance' => !empty($_POST['maintenance']) ? '1' : '0',
            'maintenance_msg' => (string)(isset($_POST['maintenance_msg']) ? $_POST['maintenance_msg'] : '')
        ));
        sl_redirect(sl_admin_url_p('settings', 'tab=general&ok=saved'));
        exit;

    } elseif ($postTab === 'links') {
        $min = isset($_POST['code_min']) ? (int)$_POST['code_min'] : 6;
        $max = isset($_POST['code_max']) ? (int)$_POST['code_max'] : 8;
        if ($min < 1) { $min = 1; }
        if ($max < $min) { $max = $min; }
        if ($max > 190) { $max = 190; }
        $charset = isset($_POST['code_charset']) && in_array($_POST['code_charset'], array('mix', 'lower', 'upper', 'num', 'alpha'), true) ? $_POST['code_charset'] : 'mix';
        $styles = isset($_POST['link_styles']) && is_array($_POST['link_styles']) ? $_POST['link_styles'] : array();
        $styleOk = array();
        foreach ($styles as $sv) { $sv = trim((string)$sv); if (sl_link_style_valid($sv) && !in_array($sv, $styleOk, true)) { $styleOk[] = $sv; } }
        if (count($styleOk) === 0) { $styleOk[] = 'go'; }
        $defStyle = isset($_POST['link_style']) ? trim((string)$_POST['link_style']) : 'go';
        if (!in_array($defStyle, $styleOk, true)) { $defStyle = $styleOk[0]; }
        $store->configSetMany(array(
            'link_style' => $defStyle,
            'link_styles_allowed' => implode(',', $styleOk),
            'url_mode' => $defStyle === 's' ? 'rewrite' : 'query',
            'code_min' => $min, 'code_max' => $max, 'code_charset' => $charset,
            'code_custom_exclude' => trim((string)$_POST['code_custom_exclude']),
            'reserved_codes' => trim((string)$_POST['reserved_codes']),
            'public_create' => !empty($_POST['public_create']) ? '1' : '0',
            'public_captcha' => !empty($_POST['public_captcha']) ? '1' : '0',
            'public_rate' => max(0, (int)$_POST['public_rate']),
            'public_rate_window' => max(60, (int)$_POST['public_rate_window']),
            'allow_custom_code' => !empty($_POST['allow_custom_code']) ? '1' : '0',
            'allow_password' => !empty($_POST['allow_password']) ? '1' : '0',
            'allow_expire' => !empty($_POST['allow_expire']) ? '1' : '0',
            'allow_max_visits' => !empty($_POST['allow_max_visits']) ? '1' : '0',
            'allow_redirect_mode' => isset($_POST['allow_redirect_mode']) && $_POST['allow_redirect_mode'] === '1' ? '1' : '0',
            'password_min' => max(1, (int)$_POST['password_min']),
            'default_max_visits' => max(0, (int)$_POST['default_max_visits']),
            'default_expire_days' => max(0, (int)$_POST['default_expire_days']),
            'max_code_per_ip' => max(0, (int)$_POST['max_code_per_ip']),
            'block_private_targets' => !empty($_POST['block_private_targets']) ? '1' : '0',
            'block_localhost' => !empty($_POST['block_localhost']) ? '1' : '0'
        ));
        sl_redirect(sl_admin_url_p('settings', 'tab=links&ok=saved'));
        exit;

    } elseif ($postTab === 'security') {
        $store->configSetMany(array(
            'force_https' => !empty($_POST['force_https']) ? '1' : '0',
            'admin_session_hours' => max(1, min(720, (int)$_POST['admin_session_hours'])),
            'login_max_fail' => max(0, (int)$_POST['login_max_fail']),
            'login_lock_minutes' => max(0, (int)$_POST['login_lock_minutes']),
            'admin_email' => trim((string)$_POST['admin_email']),
            'api_enabled' => isset($_POST['api_enabled']) && $_POST['api_enabled'] === '0' ? '0' : '1',
            'api_sign_tolerance' => max(0, min(86400, (int)$_POST['api_sign_tolerance'])),
            'api_allow_ping' => !empty($_POST['api_allow_ping']) ? '1' : '0',
            'api_allow_stats' => !empty($_POST['api_allow_stats']) ? '1' : '0',
            'api_allow_list' => !empty($_POST['api_allow_list']) ? '1' : '0',
            'api_allow_update' => !empty($_POST['api_allow_update']) ? '1' : '0',
            'api_allow_delete' => !empty($_POST['api_allow_delete']) ? '1' : '0',
            'api_allow_time' => !empty($_POST['api_allow_time']) ? '1' : '0',
            'api_allow_fields' => !empty($_POST['api_allow_fields']) ? '1' : '0',
            'api_fields_default' => sl_strim(trim((string)$_POST['api_fields_default']), 300, ''),
            'api_default_max_visits' => max(0, (int)$_POST['api_default_max_visits']),
            'api_default_expire_days' => max(0, (int)$_POST['api_default_expire_days']),
            'api_list_limit' => max(1, min(200, (int)$_POST['api_list_limit'])),
            'api_create_rate' => max(0, (int)$_POST['api_create_rate']),
            'log_visits' => !empty($_POST['log_visits']) ? '1' : '0',
            'log_retention' => max(1, min(365, (int)$_POST['log_retention']))
        ));
        sl_redirect(sl_admin_url_p('settings', 'tab=security&ok=saved'));
        exit;

    } elseif ($postTab === 'email') {
        $data = array(
            'host' => trim((string)$_POST['smtp_host']),
            'port' => max(1, (int)$_POST['smtp_port']),
            'username' => trim((string)$_POST['smtp_username']),
            'password' => (string)$_POST['smtp_password'],
            'encryption' => in_array($_POST['smtp_encryption'], array('none', 'tls', 'ssl'), true) ? $_POST['smtp_encryption'] : 'tls',
            'from_address' => trim((string)$_POST['smtp_from']),
            'from_name' => trim((string)$_POST['smtp_from_name']),
            'enabled' => !empty($_POST['smtp_enabled']) ? 1 : 0,
            'updated_at' => sl_now()
        );
        $row = $store->get('smtp_config', 1);
        if ($row) { $store->update('smtp_config', 1, $data); }
        else { $data['id'] = 1; $store->insert('smtp_config', $data); }

        $accounts = array();
        if (isset($_POST['acct']) && is_array($_POST['acct'])) {
            foreach ($_POST['acct'] as $a) {
                if (!is_array($a)) { continue; }
                if (!empty($a['delete'])) { continue; }
                $h = isset($a['host']) ? trim((string)$a['host']) : '';
                $f = isset($a['from_address']) ? trim((string)$a['from_address']) : '';
                if ($h === '' && $f === '') { continue; }
                $accounts[] = array(
                    'host' => $h,
                    'port' => max(1, (int)(isset($a['port']) ? $a['port'] : 587)),
                    'username' => isset($a['username']) ? trim((string)$a['username']) : '',
                    'password' => isset($a['password']) ? (string)$a['password'] : '',
                    'encryption' => (isset($a['encryption']) && in_array($a['encryption'], array('none', 'tls', 'ssl'), true)) ? $a['encryption'] : 'tls',
                    'from_address' => $f,
                    'from_name' => isset($a['from_name']) ? trim((string)$a['from_name']) : '',
                    'enabled' => !empty($a['enabled']) ? 1 : 0
                );
            }
        }
        $store->configSetMany(array(
            'smtp_accounts' => count($accounts) ? sl_json($accounts) : '',
            'smtp_rotate' => !empty($_POST['smtp_rotate']) ? '1' : '0',
            'smtp_daily_limit' => max(0, (int)$_POST['smtp_daily_limit']),
            'email_force_domain' => !empty($_POST['email_force_domain']) ? '1' : '0',
            'email_template_new_key' => (string)$_POST['email_template_new_key'],
            'email_template_expire' => (string)$_POST['email_template_expire']
        ));
        if (isset($_POST['do_test']) && $_POST['do_test'] === '1') {
            $to = trim((string)$_POST['test_to']);
            if (!sl_valid_email($to)) {
                $errMsg = '测试收件邮箱格式不正确';
            } else {
                $err = ''; $from = '';
                if (sl_mail_send($to, sl_site_name() . ' SMTP 测试邮件', '<p>这是一封来自 ' . sl_h(sl_site_name()) . ' 的测试邮件，用于验证发信通道。</p>', $err, $from)) {
                    $okMsg = '测试邮件已由 ' . $from . ' 发送至 ' . $to;
                } else {
                    $errMsg = '发送失败：' . $err;
                }
            }
        } else {
            sl_redirect(sl_admin_url_p('settings', 'tab=email&ok=saved'));
            exit;
        }

    } elseif ($postTab === 'install') {
        $siteUrl = isset($_POST['site_url']) ? trim((string)$_POST['site_url']) : 'auto';
        if ($siteUrl !== 'auto' && !preg_match('#^https?://[^\s]+$#i', $siteUrl)) {
            sl_redirect(sl_admin_url_p('settings', 'tab=install&err=url')); exit;
        }
        if ($siteUrl !== 'auto') { $siteUrl = rtrim($siteUrl, '/'); }
        $tz = isset($_POST['timezone']) ? (string)$_POST['timezone'] : 'Asia/Shanghai';
        if (!in_array($tz, timezone_identifiers_list(), true)) { $tz = 'Asia/Shanghai'; }
        $store->configSetMany(array(
            'site_name' => sl_strim(trim((string)$_POST['site_name']), 60, ''),
            'site_desc' => sl_strim(trim((string)$_POST['site_desc']), 200, ''),
            'site_url' => $siteUrl,
            'timezone' => $tz,
            'admin_email' => trim((string)$_POST['admin_email']),
            'contact_email' => sl_strim(trim((string)$_POST['contact_email']), 190, ''),
            'public_create' => !empty($_POST['public_create']) ? '1' : '0',
            'public_captcha' => !empty($_POST['public_captcha']) ? '1' : '0',
            'log_visits' => !empty($_POST['log_visits']) ? '1' : '0'
        ));

        $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
        if (($do === 'dbtest' || $do === 'dbsave') && isset($GLOBALS['SL_CFG']['driver']) && $GLOBALS['SL_CFG']['driver'] === 'mysql') {
            $newDb = array(
                'host' => trim((string)$_POST['db_host']),
                'port' => max(1, (int)$_POST['db_port']),
                'socket' => trim((string)$_POST['db_socket']),
                'name' => trim((string)$_POST['db_name']),
                'user' => trim((string)$_POST['db_user']),
                'pass' => (string)$_POST['db_pass'],
                'prefix' => trim((string)$_POST['db_prefix']),
                'charset' => (isset($_POST['db_charset']) && $_POST['db_charset'] === 'utf8') ? 'utf8' : 'utf8mb4'
            );
            if ($newDb['host'] === '' || $newDb['name'] === '' || $newDb['user'] === '') {
                $errMsg = '数据库主机、库名、用户名不能为空';
            } else {
                try {
                    $test = new SL_Store_MySQL($newDb);
                    if (!$test->tableExists('short_links') || !$test->tableExists('admin_users')) {
                        $errMsg = '连接成功，但该库中找不到前缀为「' . $newDb['prefix'] . '」的数据表，未保存';
                    } else {
                        $test->close();
                        if ($do === 'dbsave') {
                            $cfgArr = $GLOBALS['SL_CFG'];
                            $cfgArr['db'] = $newDb;
                            $code = "<?php\n/* 由安装向导生成，请勿直接访问 */\nif (!defined('SL_ROOT')) { header('HTTP/1.1 404 Not Found'); exit; }\nreturn " . var_export($cfgArr, true) . ";\n";
                            if (sl_write_file(SL_ROOT . '/config.php', $code)) {
                                @chmod(SL_ROOT . '/config.php', 0644);
                                $okMsg = '数据库参数已保存并生效';
                            } else {
                                $errMsg = 'config.php 写入失败，请检查文件权限';
                            }
                        } else {
                            $okMsg = '连接测试通过，数据表存在';
                        }
                    }
                } catch (Exception $e) {
                    $errMsg = '连接失败：' . $e->getMessage();
                }
            }
        } else {
            sl_redirect(sl_admin_url_p('settings', 'tab=install&ok=saved'));
            exit;
        }

    } elseif ($postTab === 'data') {
        $do = isset($_POST['do']) ? (string)$_POST['do'] : '';
        if ($do === 'clear_rate') {
            $dir = sl_data_dir() . '/rl';
            if (is_dir($dir)) {
                $files = glob($dir . '/*.php');
                if ($files) { foreach ($files as $f) { @unlink($f); } }
            }
            sl_redirect(sl_admin_url_p('settings', 'tab=data&ok=cleared'));
            exit;
        } elseif ($do === 'clear_logs') {
            $store->deleteWhere('visit_logs', array());
            sl_redirect(sl_admin_url_p('settings', 'tab=data&ok=cleared'));
            exit;
        }
    }
}

$cfg = array();
foreach (sl_default_config() as $k => $v) { $cfg[$k] = sl_config($k, $v); }
$smtp = $store->get('smtp_config', 1);
if (!$smtp) {
    $smtp = array('host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from_address' => '', 'from_name' => '', 'enabled' => 0);
}
$smtpAccounts = array();
$decoded = json_decode((string)$cfg['smtp_accounts'], true);
if (is_array($decoded)) { foreach ($decoded as $a) { if (is_array($a)) { $smtpAccounts[] = $a; } } }
for ($i = 0; $i < 2; $i++) {
    $smtpAccounts[] = array('host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from_address' => '', 'from_name' => '', 'enabled' => 1);
}
$allowedStyles = sl_link_styles_allowed();
$dbCfg = isset($GLOBALS['SL_CFG']['db']) ? $GLOBALS['SL_CFG']['db'] : array();
$isMysql = isset($GLOBALS['SL_CFG']['driver']) && $GLOBALS['SL_CFG']['driver'] === 'mysql';

$tzList = array('Asia/Shanghai', 'Asia/Chongqing', 'Asia/Hong_Kong', 'Asia/Taipei', 'Asia/Tokyo', 'Asia/Seoul', 'Asia/Singapore', 'Asia/Bangkok', 'Asia/Kolkata', 'Asia/Dubai', 'Europe/London', 'Europe/Paris', 'Europe/Berlin', 'Europe/Moscow', 'America/New_York', 'America/Chicago', 'America/Los_Angeles', 'America/Sao_Paulo', 'Australia/Sydney', 'Pacific/Auckland', 'UTC');

sl_admin_head('系统设置', 'settings');
sl_admin_page_title('系统设置', '站点外观、短链规则、API、邮件与安装参数');
?>
<div class="adm-tabs">
    <a href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=general')); ?>" class="<?php echo $tab === 'general' ? 'on' : ''; ?>">基础与外观</a>
    <a href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=links')); ?>" class="<?php echo $tab === 'links' ? 'on' : ''; ?>">短链规则</a>
    <a href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=security')); ?>" class="<?php echo $tab === 'security' ? 'on' : ''; ?>">安全与 API</a>
    <a href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=email')); ?>" class="<?php echo $tab === 'email' ? 'on' : ''; ?>">邮件服务</a>
    <a href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=install')); ?>" class="<?php echo $tab === 'install' ? 'on' : ''; ?>">安装参数</a>
    <a href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=data')); ?>" class="<?php echo $tab === 'data' ? 'on' : ''; ?>">数据与维护</a>
</div>
<?php if ($errMsg !== ''): ?><div class="adm-alert adm-alert-err"><?php echo sl_h($errMsg); ?></div><?php endif; ?>
<?php if ($okMsg !== ''): ?><div class="adm-alert adm-alert-ok"><?php echo sl_h($okMsg); ?></div><?php endif; ?>

<?php if ($tab === 'general'): ?>
<div class="adm-card">
    <div class="adm-card-title">站点信息</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=general')); ?>">
        <input type="hidden" name="tab" value="general" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row"><label for="site_name">站点名称</label><div class="adm-form-ctl"><input type="text" id="site_name" name="site_name" value="<?php echo sl_h($cfg['site_name']); ?>" maxlength="60" /><span class="hint">显示在左上角与页脚，默认 Linklet。</span></div></div>
        <div class="adm-form-row"><label for="site_desc">站点描述</label><div class="adm-form-ctl"><input type="text" id="site_desc" name="site_desc" value="<?php echo sl_h($cfg['site_desc']); ?>" maxlength="200" /></div></div>
        <div class="adm-form-row"><label for="site_url">站点地址</label><div class="adm-form-ctl"><input type="text" id="site_url" name="site_url" value="<?php echo sl_h($cfg['site_url']); ?>" /><span class="hint">填 auto 自动识别当前域名与子目录（推荐）。</span></div></div>
        <div class="adm-form-row"><label for="timezone">时区</label><div class="adm-form-ctl"><select id="timezone" name="timezone"><?php foreach ($tzList as $tz): ?><option value="<?php echo sl_h($tz); ?>"<?php echo $cfg['timezone'] === $tz ? ' selected="selected"' : ''; ?>><?php echo sl_h($tz); ?></option><?php endforeach; if (!in_array($cfg['timezone'], $tzList, true)): ?><option value="<?php echo sl_h($cfg['timezone']); ?>" selected="selected"><?php echo sl_h($cfg['timezone']); ?></option><?php endif; ?></select></div></div>
        <div class="adm-form-row"><label for="theme_color">主题色</label><div class="adm-form-ctl"><input type="text" id="theme_color" name="theme_color" value="<?php echo sl_h($cfg['theme_color']); ?>" maxlength="7" /></div></div>
        <div class="adm-form-row"><label for="brand_mark">品牌标记</label><div class="adm-form-ctl"><input type="text" id="brand_mark" name="brand_mark" value="<?php echo sl_h($cfg['brand_mark']); ?>" maxlength="2" style="width:100px" /><span class="hint">左上角 1-2 个字符，默认 L。</span></div></div>
        <div class="adm-form-row"><label for="default_redirect">默认跳转状态码</label><div class="adm-form-ctl"><select id="default_redirect" name="default_redirect"><option value="301"<?php echo $cfg['default_redirect'] === '301' ? ' selected="selected"' : ''; ?>>301 永久</option><option value="302"<?php echo $cfg['default_redirect'] === '302' ? ' selected="selected"' : ''; ?>>302 临时</option></select></div></div>
        <div class="adm-form-row"><label for="footer_text">页脚补充文字</label><div class="adm-form-ctl"><input type="text" id="footer_text" name="footer_text" value="<?php echo sl_h($cfg['footer_text']); ?>" maxlength="200" /></div></div>
        <div class="adm-form-row"><label for="icp">备案号</label><div class="adm-form-ctl"><input type="text" id="icp" name="icp" value="<?php echo sl_h($cfg['icp']); ?>" maxlength="80" /></div></div>

        <div class="adm-card-title" style="margin-top:18px;">首页文案</div>
        <div class="adm-form-row"><label for="home_title">主标题</label><div class="adm-form-ctl"><input type="text" id="home_title" name="home_title" value="<?php echo sl_h($cfg['home_title']); ?>" maxlength="100" /></div></div>
        <div class="adm-form-row"><label for="home_intro">副标题</label><div class="adm-form-ctl"><textarea id="home_intro" name="home_intro" style="height:64px;"><?php echo sl_h($cfg['home_intro']); ?></textarea></div></div>
        <div class="adm-form-row"><label for="home_badges">标签</label><div class="adm-form-ctl"><input type="text" id="home_badges" name="home_badges" value="<?php echo sl_h($cfg['home_badges']); ?>" maxlength="300" /><span class="hint">逗号分隔。</span></div></div>

        <div class="adm-card-title" style="margin-top:18px;">公告（Markdown）</div>
        <div class="adm-form-row"><label>公告开关</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="notice_enabled" value="1"<?php echo $cfg['notice_enabled'] === '1' ? ' checked="checked"' : ''; ?> /> 在首页显示公告</label><span class="hint">默认关闭。</span></div></div>
        <div class="adm-form-row"><label for="notice_md">公告内容</label><div class="adm-form-ctl"><textarea id="notice_md" name="notice_md" style="height:140px;" placeholder="## 标题&#10;&#10;支持 **粗体**、[链接](https://example.com)、![图片](https://example.com/a.png)、列表与代码"><?php echo sl_h($cfg['notice_md']); ?></textarea><span class="hint">完整 Markdown：标题、粗斜体、链接、图片、有序/无序列表、引用、代码块、分隔线。原始 HTML 会被转义。</span></div></div>

        <div class="adm-card-title" style="margin-top:18px;">联系方式</div>
        <div class="adm-form-row"><label for="contact_email">联系邮箱</label><div class="adm-form-ctl"><input type="text" id="contact_email" name="contact_email" value="<?php echo sl_h($cfg['contact_email']); ?>" maxlength="190" /></div></div>
        <div class="adm-form-row"><label for="contact_label">联系标签</label><div class="adm-form-ctl"><input type="text" id="contact_label" name="contact_label" value="<?php echo sl_h($cfg['contact_label']); ?>" maxlength="30" style="width:200px" /></div></div>
        <div class="adm-form-row"><label for="contact_position">显示位置</label><div class="adm-form-ctl"><select id="contact_position" name="contact_position"><option value="footer"<?php echo $cfg['contact_position'] === 'footer' ? ' selected="selected"' : ''; ?>>页脚</option><option value="side"<?php echo $cfg['contact_position'] === 'side' ? ' selected="selected"' : ''; ?>>右侧悬浮</option><option value="both"<?php echo $cfg['contact_position'] === 'both' ? ' selected="selected"' : ''; ?>>页脚 + 右侧</option><option value="none"<?php echo $cfg['contact_position'] === 'none' ? ' selected="selected"' : ''; ?>>不显示</option></select></div></div>
        <div class="adm-form-row"><label for="contact_extra">补充说明</label><div class="adm-form-ctl"><input type="text" id="contact_extra" name="contact_extra" value="<?php echo sl_h($cfg['contact_extra']); ?>" maxlength="120" placeholder="例如：工作日 9:00-18:00 回复" /></div></div>

        <div class="adm-card-title" style="margin-top:18px;">左上角时钟</div>
        <div class="adm-form-row"><label>时钟</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="clock_enabled" value="1"<?php echo $cfg['clock_enabled'] === '1' ? ' checked="checked"' : ''; ?> /> 显示实时时间（精确到秒）</label>&nbsp;
            <label class="inline"><input type="checkbox" name="clock_fullscreen" value="1"<?php echo $cfg['clock_fullscreen'] === '1' ? ' checked="checked"' : ''; ?> /> 允许双击全屏表盘</label>
        </div></div>
        <div class="adm-form-row"><label for="clock_source">时间来源</label><div class="adm-form-ctl"><select id="clock_source" name="clock_source"><option value="local"<?php echo $cfg['clock_source'] === 'local' ? ' selected="selected"' : ''; ?>>访客本地时间</option><option value="server"<?php echo $cfg['clock_source'] === 'server' ? ' selected="selected"' : ''; ?>>服务器时间（调用 API 对时）</option></select><span class="hint">选服务器时间时会请求 api.php 的 time 动作校准，失败自动回退本地时间。</span></div></div>

        <div class="adm-card-title" style="margin-top:18px;">前台页面显示</div>
        <div class="adm-form-row"><label>导航与页面</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="show_docs_page" value="1"<?php echo $cfg['show_docs_page'] === '1' ? ' checked="checked"' : ''; ?> /> API 文档</label>&nbsp;
            <label class="inline"><input type="checkbox" name="show_stats_page" value="1"<?php echo $cfg['show_stats_page'] === '1' ? ' checked="checked"' : ''; ?> /> 数据统计页</label>&nbsp;
            <label class="inline"><input type="checkbox" name="show_home_stats" value="1"<?php echo $cfg['show_home_stats'] === '1' ? ' checked="checked"' : ''; ?> /> 首页统计数字</label>&nbsp;
            <label class="inline"><input type="checkbox" name="stats_public" value="1"<?php echo $cfg['stats_public'] === '1' ? ' checked="checked"' : ''; ?> /> 允许访客查看统计</label>
            <span class="hint">默认只有「首页 + API 文档」。关闭统计页后，直接访问 stats.php 也会返回 404。</span>
        </div></div>
        <div class="adm-form-row"><label>后台入口</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="hide_admin_link" value="1"<?php echo $cfg['hide_admin_link'] === '1' ? ' checked="checked"' : ''; ?> /> 前台隐藏后台地址</label><span class="hint">隐藏后只能直接访问 /admin/。</span></div></div>

        <div class="adm-card-title" style="margin-top:18px;">自定义代码</div>
        <div class="adm-form-row"><label for="custom_css">自定义 CSS</label><div class="adm-form-ctl"><textarea id="custom_css" name="custom_css" style="height:100px;"><?php echo sl_h($cfg['custom_css']); ?></textarea></div></div>
        <div class="adm-form-row"><label for="custom_head">自定义 head</label><div class="adm-form-ctl"><textarea id="custom_head" name="custom_head" style="height:80px;"><?php echo sl_h($cfg['custom_head']); ?></textarea></div></div>
        <div class="adm-form-row"><label for="custom_footer">自定义页脚 HTML</label><div class="adm-form-ctl"><textarea id="custom_footer" name="custom_footer" style="height:80px;"><?php echo sl_h($cfg['custom_footer']); ?></textarea></div></div>

        <div class="adm-card-title" style="margin-top:18px;">站点维护（Markdown）</div>
        <div class="adm-form-row"><label>维护模式</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="maintenance" value="1"<?php echo $cfg['maintenance'] === '1' ? ' checked="checked"' : ''; ?> /> 开启维护（首页、跳转、统计均暂停，后台不受影响）</label></div></div>
        <div class="adm-form-row"><label for="maintenance_msg">维护页内容</label><div class="adm-form-ctl"><textarea id="maintenance_msg" name="maintenance_msg" style="height:180px;" placeholder="## 站点维护中&#10;&#10;![说明图](https://example.com/notice.png)&#10;&#10;[查看进度](https://example.com/status)"><?php echo sl_h($cfg['maintenance_msg']); ?></textarea><span class="hint">完整 Markdown，可放图片、可点击跳转的链接、列表与代码块。返回 HTTP 503。</span></div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存设置</button></div>
    </form>
</div>

<?php elseif ($tab === 'links'): ?>
<div class="adm-card">
    <div class="adm-card-title">短链形式</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=links')); ?>">
        <input type="hidden" name="tab" value="links" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row"><label>启用的形式</label><div class="adm-form-ctl">
            <?php foreach (sl_link_styles() as $sk => $sv): ?>
            <label class="inline"><input type="checkbox" name="link_styles[]" value="<?php echo $sk; ?>"<?php echo in_array($sk, $allowedStyles, true) ? ' checked="checked"' : ''; ?> /> <?php echo sl_h(sl_short_url('CODE', $sk)); ?></label><br />
            <?php endforeach; ?>
            <span class="hint">可多选。第三种 /s/短码 需要服务器伪静态规则，规则见安装包 rewrite 目录；前两种无需任何配置。</span>
        </div></div>
        <div class="adm-form-row"><label for="link_style">默认形式</label><div class="adm-form-ctl"><select id="link_style" name="link_style"><?php foreach (sl_link_styles() as $sk => $sv): ?><option value="<?php echo $sk; ?>"<?php echo $cfg['link_style'] === $sk ? ' selected="selected"' : ''; ?>><?php echo sl_h(sl_short_url('CODE', $sk)); ?></option><?php endforeach; ?></select><span class="hint">网页创建与 API 未指定 style 时使用。</span></div></div>

        <div class="adm-card-title" style="margin-top:18px;">短码与权限</div>
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>自动短码最小长度</label><input type="text" name="code_min" value="<?php echo (int)$cfg['code_min']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>自动短码最大长度</label><input type="text" name="code_max" value="<?php echo (int)$cfg['code_max']; ?>" /></div>
            <div class="adm-form-item"><label>短码字符集</label><select name="code_charset"><option value="mix"<?php echo $cfg['code_charset'] === 'mix' ? ' selected="selected"' : ''; ?>>混合（推荐）</option><option value="lower"<?php echo $cfg['code_charset'] === 'lower' ? ' selected="selected"' : ''; ?>>小写字母</option><option value="upper"<?php echo $cfg['code_charset'] === 'upper' ? ' selected="selected"' : ''; ?>>大写字母</option><option value="num"<?php echo $cfg['code_charset'] === 'num' ? ' selected="selected"' : ''; ?>>纯数字</option><option value="alpha"<?php echo $cfg['code_charset'] === 'alpha' ? ' selected="selected"' : ''; ?>>字母</option></select></div>
            <div class="adm-form-item adm-form-item-last"><label>排除字符</label><input type="text" name="code_custom_exclude" value="<?php echo sl_h($cfg['code_custom_exclude']); ?>" placeholder="例如 0O1lI" /></div>
            <div class="adm-form-item"><label>访问密码最小长度</label><input type="text" name="password_min" value="<?php echo (int)$cfg['password_min']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>单 IP 最大创建数</label><input type="text" name="max_code_per_ip" value="<?php echo (int)$cfg['max_code_per_ip']; ?>" /></div>
            <div class="adm-form-item"><label>默认最大访问次数</label><input type="text" name="default_max_visits" value="<?php echo (int)$cfg['default_max_visits']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>默认有效期（天）</label><input type="text" name="default_expire_days" value="<?php echo (int)$cfg['default_expire_days']; ?>" /></div>
        </div>
        <div class="adm-form-row"><label for="reserved_codes">保留短码</label><div class="adm-form-ctl"><textarea id="reserved_codes" name="reserved_codes"><?php echo sl_h($cfg['reserved_codes']); ?></textarea><span class="hint">逗号分隔。</span></div></div>
        <div class="adm-form-row"><label>公开创建</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="public_create" value="1"<?php echo $cfg['public_create'] === '1' ? ' checked="checked"' : ''; ?> /> 允许访客在首页创建短链</label></div></div>
        <div class="adm-form-row"><label>算术验证</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="public_captcha" value="1"<?php echo $cfg['public_captcha'] === '1' ? ' checked="checked"' : ''; ?> /> 公开创建需回答算术题</label></div></div>
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>创建频率上限（次）</label><input type="text" name="public_rate" value="<?php echo (int)$cfg['public_rate']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>统计窗口（秒）</label><input type="text" name="public_rate_window" value="<?php echo (int)$cfg['public_rate_window']; ?>" /></div>
        </div>
        <div class="adm-form-row"><label>公开创建可设置</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="allow_custom_code" value="1"<?php echo $cfg['allow_custom_code'] === '1' ? ' checked="checked"' : ''; ?> /> 自定义短码</label>&nbsp;
            <label class="inline"><input type="checkbox" name="allow_password" value="1"<?php echo $cfg['allow_password'] === '1' ? ' checked="checked"' : ''; ?> /> 访问密码</label>&nbsp;
            <label class="inline"><input type="checkbox" name="allow_expire" value="1"<?php echo $cfg['allow_expire'] === '1' ? ' checked="checked"' : ''; ?> /> 有效期</label>&nbsp;
            <label class="inline"><input type="checkbox" name="allow_max_visits" value="1"<?php echo $cfg['allow_max_visits'] === '1' ? ' checked="checked"' : ''; ?> /> 访问上限</label>
        </div></div>
        <div class="adm-form-row"><label>跳转方式选择</label><div class="adm-form-ctl"><select name="allow_redirect_mode"><option value="0"<?php echo $cfg['allow_redirect_mode'] !== '1' ? ' selected="selected"' : ''; ?>>仅直接跳转</option><option value="1"<?php echo $cfg['allow_redirect_mode'] === '1' ? ' selected="selected"' : ''; ?>>允许选择 HTML / JS / 弹窗 / 倒计时</option></select></div></div>
        <div class="adm-form-row"><label>目标地址限制</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="block_private_targets" value="1"<?php echo $cfg['block_private_targets'] === '1' ? ' checked="checked"' : ''; ?> /> 禁止内网 IP 段</label>&nbsp;
            <label class="inline"><input type="checkbox" name="block_localhost" value="1"<?php echo $cfg['block_localhost'] === '1' ? ' checked="checked"' : ''; ?> /> 禁止 localhost / 本机</label>
        </div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存规则</button></div>
    </form>
</div>

<?php elseif ($tab === 'security'): ?>
<div class="adm-card">
    <div class="adm-card-title">后台与安全</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=security')); ?>">
        <input type="hidden" name="tab" value="security" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>后台登录有效期（小时）</label><input type="text" name="admin_session_hours" value="<?php echo (int)$cfg['admin_session_hours']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>管理员通知邮箱</label><input type="text" name="admin_email" value="<?php echo sl_h($cfg['admin_email']); ?>" /></div>
            <div class="adm-form-item"><label>登录失败上限（次）</label><input type="text" name="login_max_fail" value="<?php echo (int)$cfg['login_max_fail']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>锁定时长（分钟）</label><input type="text" name="login_lock_minutes" value="<?php echo (int)$cfg['login_lock_minutes']; ?>" /></div>
        </div>
        <div class="adm-form-row"><label>强制 HTTPS</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="force_https" value="1"<?php echo $cfg['force_https'] === '1' ? ' checked="checked"' : ''; ?> /> 所有请求强制跳转 https</label></div></div>
        <div class="adm-form-row"><label>访问日志</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="log_visits" value="1"<?php echo $cfg['log_visits'] === '1' ? ' checked="checked"' : ''; ?> /> 记录每次访问的 IP / UA / 来源</label></div></div>

        <div class="adm-card-title" style="margin-top:18px;">API 能力</div>
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>API 总开关</label><select name="api_enabled"><option value="1"<?php echo $cfg['api_enabled'] === '1' ? ' selected="selected"' : ''; ?>>启用</option><option value="0"<?php echo $cfg['api_enabled'] !== '1' ? ' selected="selected"' : ''; ?>>关闭</option></select></div>
            <div class="adm-form-item adm-form-item-last"><label>签名时间容差（秒）</label><input type="text" name="api_sign_tolerance" value="<?php echo (int)$cfg['api_sign_tolerance']; ?>" /><span class="hint">单位是秒，默认 300。0 表示不校验时间。客户端可用 action=time 对时。</span></div>
            <div class="adm-form-item"><label>每小时每密钥创建上限</label><input type="text" name="api_create_rate" value="<?php echo (int)$cfg['api_create_rate']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>list 最大返回条数</label><input type="text" name="api_list_limit" value="<?php echo (int)$cfg['api_list_limit']; ?>" /></div>
            <div class="adm-form-item"><label>API 默认访问上限</label><input type="text" name="api_default_max_visits" value="<?php echo (int)$cfg['api_default_max_visits']; ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>API 默认有效期（天）</label><input type="text" name="api_default_expire_days" value="<?php echo (int)$cfg['api_default_expire_days']; ?>" /></div>
            <div class="adm-form-item"><label>日志保留天数</label><input type="text" name="log_retention" value="<?php echo (int)$cfg['log_retention']; ?>" /></div>
        </div>
        <div class="adm-form-row"><label>允许的动作</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="api_allow_time" value="1"<?php echo $cfg['api_allow_time'] === '1' ? ' checked="checked"' : ''; ?> /> time 对时（免签名）</label>&nbsp;
            <label class="inline"><input type="checkbox" name="api_allow_stats" value="1"<?php echo $cfg['api_allow_stats'] === '1' ? ' checked="checked"' : ''; ?> /> stats / info / visits</label>&nbsp;
            <label class="inline"><input type="checkbox" name="api_allow_list" value="1"<?php echo $cfg['api_allow_list'] === '1' ? ' checked="checked"' : ''; ?> /> list</label>&nbsp;
            <label class="inline"><input type="checkbox" name="api_allow_update" value="1"<?php echo $cfg['api_allow_update'] === '1' ? ' checked="checked"' : ''; ?> /> update</label>&nbsp;
            <label class="inline"><input type="checkbox" name="api_allow_delete" value="1"<?php echo $cfg['api_allow_delete'] === '1' ? ' checked="checked"' : ''; ?> /> delete</label>
        </div></div>
        <div class="adm-form-row"><label>返回字段自选</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="api_allow_fields" value="1"<?php echo $cfg['api_allow_fields'] === '1' ? ' checked="checked"' : ''; ?> /> 允许客户端用 fields 指定返回字段</label><span class="hint">还需在密钥上单独开启该权限。</span></div></div>
        <div class="adm-form-row"><label for="api_fields_default">默认返回字段</label><div class="adm-form-ctl"><input type="text" id="api_fields_default" name="api_fields_default" value="<?php echo sl_h($cfg['api_fields_default']); ?>" placeholder="留空使用内置默认；例如 code,short_url,visited,visit_count" /><span class="hint">客户端未传 fields 时生效。可用：code short_url style urls long_url visits visit_count visited max_visits status expire_at created_at last_visit_at updated_at has_password redirect_mode note last_ip</span></div></div>
        <div class="adm-form-row"><label>check 探测</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="api_allow_ping" value="1"<?php echo $cfg['api_allow_ping'] === '1' ? ' checked="checked"' : ''; ?> /> 允许 check 探测目标地址可访问性</label></div></div>
        <table class="adm-kv" style="margin-top:10px;">
            <tr><td class="k">api_salt</td><td><span class="adm-code"><?php echo sl_h(isset($GLOBALS['SL_CFG']['api_salt']) ? $GLOBALS['SL_CFG']['api_salt'] : ''); ?></span></td></tr>
            <tr><td class="k">签名公式</td><td><span class="adm-code">md5(api_key + timestamp + secret_key + api_salt)</span></td></tr>
            <tr><td class="k">存储驱动</td><td><?php echo $isMysql ? 'MySQL' : '文件'; ?></td></tr>
        </table>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存安全设置</button></div>
    </form>
</div>

<?php elseif ($tab === 'email'): ?>
<div class="adm-card">
    <div class="adm-card-title">主发信邮箱</div>
    <div class="adm-card-sub">用于发送密钥凭证与到期提醒。所有邮件正文都会自动附带当前站点域名。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=email')); ?>">
        <input type="hidden" name="tab" value="email" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>SMTP 主机</label><input type="text" name="smtp_host" value="<?php echo sl_h($smtp['host']); ?>" placeholder="smtp.example.com" /></div>
            <div class="adm-form-item adm-form-item-last"><label>端口</label><input type="text" name="smtp_port" value="<?php echo (int)$smtp['port']; ?>" /></div>
            <div class="adm-form-item"><label>用户名</label><input type="text" name="smtp_username" value="<?php echo sl_h($smtp['username']); ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>密码 / 授权码</label><input type="password" name="smtp_password" value="<?php echo sl_h($smtp['password']); ?>" /></div>
            <div class="adm-form-item"><label>加密方式</label><select name="smtp_encryption"><option value="ssl"<?php echo $smtp['encryption'] === 'ssl' ? ' selected="selected"' : ''; ?>>SSL（465）</option><option value="tls"<?php echo $smtp['encryption'] === 'tls' ? ' selected="selected"' : ''; ?>>TLS（587）</option><option value="none"<?php echo $smtp['encryption'] === 'none' ? ' selected="selected"' : ''; ?>>不加密（25）</option></select></div>
            <div class="adm-form-item adm-form-item-last"><label>发件邮箱</label><input type="text" name="smtp_from" value="<?php echo sl_h($smtp['from_address']); ?>" /></div>
            <div class="adm-form-item"><label>发件人名称</label><input type="text" name="smtp_from_name" value="<?php echo sl_h($smtp['from_name']); ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>启用</label><label class="inline"><input type="checkbox" name="smtp_enabled" value="1"<?php echo !empty($smtp['enabled']) ? ' checked="checked"' : ''; ?> /> 启用主邮箱</label></div>
        </div>

        <div class="adm-card-title" style="margin-top:18px;">备用发信邮箱（防限流）</div>
        <div class="adm-card-sub">发信失败或当日额度用尽时自动切换下一个。留空行会被忽略；勾选“删除”可移除。</div>
        <?php foreach ($smtpAccounts as $i => $a): ?>
        <div class="adm-mail-acct">
            <div class="adm-form-grid">
                <div class="adm-form-item"><label>主机</label><input type="text" name="acct[<?php echo $i; ?>][host]" value="<?php echo sl_h(isset($a['host']) ? $a['host'] : ''); ?>" /></div>
                <div class="adm-form-item adm-form-item-last"><label>端口</label><input type="text" name="acct[<?php echo $i; ?>][port]" value="<?php echo (int)(isset($a['port']) ? $a['port'] : 587); ?>" /></div>
                <div class="adm-form-item"><label>用户名</label><input type="text" name="acct[<?php echo $i; ?>][username]" value="<?php echo sl_h(isset($a['username']) ? $a['username'] : ''); ?>" /></div>
                <div class="adm-form-item adm-form-item-last"><label>密码 / 授权码</label><input type="password" name="acct[<?php echo $i; ?>][password]" value="<?php echo sl_h(isset($a['password']) ? $a['password'] : ''); ?>" /></div>
                <div class="adm-form-item"><label>发件邮箱</label><input type="text" name="acct[<?php echo $i; ?>][from_address]" value="<?php echo sl_h(isset($a['from_address']) ? $a['from_address'] : ''); ?>" /></div>
                <div class="adm-form-item adm-form-item-last"><label>发件人名称</label><input type="text" name="acct[<?php echo $i; ?>][from_name]" value="<?php echo sl_h(isset($a['from_name']) ? $a['from_name'] : ''); ?>" /></div>
                <div class="adm-form-item"><label>加密</label><select name="acct[<?php echo $i; ?>][encryption]"><option value="ssl"<?php echo (isset($a['encryption']) ? $a['encryption'] : '') === 'ssl' ? ' selected="selected"' : ''; ?>>SSL</option><option value="tls"<?php echo (!isset($a['encryption']) || $a['encryption'] === 'tls') ? ' selected="selected"' : ''; ?>>TLS</option><option value="none"<?php echo (isset($a['encryption']) ? $a['encryption'] : '') === 'none' ? ' selected="selected"' : ''; ?>>不加密</option></select></div>
                <div class="adm-form-item adm-form-item-last"><label>状态</label>
                    <label class="inline"><input type="checkbox" name="acct[<?php echo $i; ?>][enabled]" value="1"<?php echo !empty($a['enabled']) ? ' checked="checked"' : ''; ?> /> 启用</label>&nbsp;
                    <label class="inline"><input type="checkbox" name="acct[<?php echo $i; ?>][delete]" value="1" /> 删除</label>
                </div>
            </div>
        </div>
        <?php endforeach; ?>

        <div class="adm-form-grid">
            <div class="adm-form-item"><label>单邮箱每日发信上限</label><input type="text" name="smtp_daily_limit" value="<?php echo (int)$cfg['smtp_daily_limit']; ?>" /><span class="hint">0 表示不限制。达到上限自动换下一个邮箱。</span></div>
            <div class="adm-form-item adm-form-item-last"><label>轮询与容错</label><label class="inline"><input type="checkbox" name="smtp_rotate" value="1"<?php echo $cfg['smtp_rotate'] === '1' ? ' checked="checked"' : ''; ?> /> 轮询使用并失败自动切换</label></div>
        </div>
        <div class="adm-form-row"><label>正文附域名</label><div class="adm-form-ctl"><label class="inline"><input type="checkbox" name="email_force_domain" value="1"<?php echo $cfg['email_force_domain'] === '1' ? ' checked="checked"' : ''; ?> /> 每封邮件自动附带当前域名与站点地址</label></div></div>
        <div class="adm-form-row"><label for="email_template_new_key">新密钥邮件模板</label><div class="adm-form-ctl"><textarea id="email_template_new_key" name="email_template_new_key" style="height:110px;"><?php echo sl_h($cfg['email_template_new_key']); ?></textarea><span class="hint">占位符：{name} {api_key} {secret_key} {expire} {site} {domain}</span></div></div>
        <div class="adm-form-row"><label for="email_template_expire">到期提醒模板</label><div class="adm-form-ctl"><textarea id="email_template_expire" name="email_template_expire" style="height:90px;"><?php echo sl_h($cfg['email_template_expire']); ?></textarea><span class="hint">占位符：{name} {api_key} {expire} {days} {site} {domain}</span></div></div>
        <div class="adm-form-row"><label for="test_to">测试收件邮箱</label><div class="adm-form-ctl"><input type="text" id="test_to" name="test_to" value="<?php echo sl_h($cfg['contact_email']); ?>" /><span class="hint">点“保存并发送测试邮件”会按轮询策略真实发信。</span></div></div>
        <div class="adm-form-actions">
            <button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存邮件设置</button>
            <button type="submit" name="do_test" value="1" class="adm-btn">保存并发送测试邮件</button>
        </div>
    </form>
</div>

<?php elseif ($tab === 'install'): ?>
<div class="adm-card">
    <div class="adm-card-title">安装期参数</div>
    <div class="adm-card-sub">安装向导里设置过的项目，都可以在这里直接修改，无需重装。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=install')); ?>">
        <input type="hidden" name="tab" value="install" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <div class="adm-form-row"><label for="i_site_name">站点名称</label><div class="adm-form-ctl"><input type="text" id="i_site_name" name="site_name" value="<?php echo sl_h($cfg['site_name']); ?>" maxlength="60" /></div></div>
        <div class="adm-form-row"><label for="i_site_desc">站点描述</label><div class="adm-form-ctl"><input type="text" id="i_site_desc" name="site_desc" value="<?php echo sl_h($cfg['site_desc']); ?>" maxlength="200" /></div></div>
        <div class="adm-form-row"><label for="i_site_url">站点地址</label><div class="adm-form-ctl"><input type="text" id="i_site_url" name="site_url" value="<?php echo sl_h($cfg['site_url']); ?>" /><span class="hint">auto 或固定地址，如 https://s.example.com/sl。</span></div></div>
        <div class="adm-form-row"><label for="i_timezone">时区</label><div class="adm-form-ctl"><select id="i_timezone" name="timezone"><?php foreach ($tzList as $tz): ?><option value="<?php echo sl_h($tz); ?>"<?php echo $cfg['timezone'] === $tz ? ' selected="selected"' : ''; ?>><?php echo sl_h($tz); ?></option><?php endforeach; if (!in_array($cfg['timezone'], $tzList, true)): ?><option value="<?php echo sl_h($cfg['timezone']); ?>" selected="selected"><?php echo sl_h($cfg['timezone']); ?></option><?php endif; ?></select></div></div>
        <div class="adm-form-row"><label for="i_admin_email">管理员邮箱</label><div class="adm-form-ctl"><input type="text" id="i_admin_email" name="admin_email" value="<?php echo sl_h($cfg['admin_email']); ?>" /></div></div>
        <div class="adm-form-row"><label for="i_contact_email">联系邮箱</label><div class="adm-form-ctl"><input type="text" id="i_contact_email" name="contact_email" value="<?php echo sl_h($cfg['contact_email']); ?>" /></div></div>
        <div class="adm-form-row"><label>其他</label><div class="adm-form-ctl">
            <label class="inline"><input type="checkbox" name="public_create" value="1"<?php echo $cfg['public_create'] === '1' ? ' checked="checked"' : ''; ?> /> 公开创建</label>&nbsp;
            <label class="inline"><input type="checkbox" name="public_captcha" value="1"<?php echo $cfg['public_captcha'] === '1' ? ' checked="checked"' : ''; ?> /> 算术验证</label>&nbsp;
            <label class="inline"><input type="checkbox" name="log_visits" value="1"<?php echo $cfg['log_visits'] === '1' ? ' checked="checked"' : ''; ?> /> 访问日志</label>
        </div></div>
        <div class="adm-form-actions"><button type="submit" class="adm-btn adm-btn-primary" onclick="return slSubmitOnce(this);">保存安装参数</button></div>
    </form>
</div>
<div class="adm-card">
    <div class="adm-card-title">存储与数据库</div>
    <table class="adm-kv">
        <tr><td class="k">存储驱动</td><td><?php echo $isMysql ? 'MySQL 数据库' : '文件存储（无需数据库）'; ?></td></tr>
        <tr><td class="k">安装时间</td><td><?php echo sl_h($cfg['install_time']); ?></td></tr>
        <tr><td class="k">数据版本</td><td><?php echo sl_h($cfg['install_version']); ?></td></tr>
        <tr><td class="k">程序版本</td><td><?php echo sl_h(SL_VERSION); ?></td></tr>
    </table>
    <?php if ($isMysql): ?>
    <div class="adm-card-sub" style="margin-top:12px;">修改数据库参数前会先真实连接并检查数据表是否存在，检查不通过不会写入。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=install')); ?>">
        <input type="hidden" name="tab" value="install" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <input type="hidden" name="site_name" value="<?php echo sl_h($cfg['site_name']); ?>" />
        <input type="hidden" name="site_desc" value="<?php echo sl_h($cfg['site_desc']); ?>" />
        <input type="hidden" name="site_url" value="<?php echo sl_h($cfg['site_url']); ?>" />
        <input type="hidden" name="timezone" value="<?php echo sl_h($cfg['timezone']); ?>" />
        <input type="hidden" name="admin_email" value="<?php echo sl_h($cfg['admin_email']); ?>" />
        <input type="hidden" name="contact_email" value="<?php echo sl_h($cfg['contact_email']); ?>" />
        <div class="adm-form-grid">
            <div class="adm-form-item"><label>数据库主机</label><input type="text" name="db_host" value="<?php echo sl_h(isset($dbCfg['host']) ? $dbCfg['host'] : ''); ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>端口</label><input type="text" name="db_port" value="<?php echo (int)(isset($dbCfg['port']) ? $dbCfg['port'] : 3306); ?>" /></div>
            <div class="adm-form-item"><label>库名</label><input type="text" name="db_name" value="<?php echo sl_h(isset($dbCfg['name']) ? $dbCfg['name'] : ''); ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>用户名</label><input type="text" name="db_user" value="<?php echo sl_h(isset($dbCfg['user']) ? $dbCfg['user'] : ''); ?>" /></div>
            <div class="adm-form-item"><label>密码</label><input type="password" name="db_pass" value="<?php echo sl_h(isset($dbCfg['pass']) ? $dbCfg['pass'] : ''); ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>表前缀</label><input type="text" name="db_prefix" value="<?php echo sl_h(isset($dbCfg['prefix']) ? $dbCfg['prefix'] : ''); ?>" /></div>
            <div class="adm-form-item"><label>Socket（可留空）</label><input type="text" name="db_socket" value="<?php echo sl_h(isset($dbCfg['socket']) ? $dbCfg['socket'] : ''); ?>" /></div>
            <div class="adm-form-item adm-form-item-last"><label>字符集</label><select name="db_charset"><option value="utf8mb4"<?php echo (isset($dbCfg['charset']) ? $dbCfg['charset'] : '') !== 'utf8' ? ' selected="selected"' : ''; ?>>utf8mb4</option><option value="utf8"<?php echo (isset($dbCfg['charset']) ? $dbCfg['charset'] : '') === 'utf8' ? ' selected="selected"' : ''; ?>>utf8</option></select></div>
        </div>
        <div class="adm-form-actions">
            <button type="submit" name="do" value="dbtest" class="adm-btn">测试连接</button>
            <button type="submit" name="do" value="dbsave" class="adm-btn adm-btn-primary" onclick="return slConfirm('确认修改数据库参数？', this.form);">保存数据库参数</button>
        </div>
    </form>
    <?php else: ?>
    <div class="adm-card-sub" style="margin-top:12px;">当前为文件存储，数据保存在 data/db.php，无需数据库参数。</div>
    <?php endif; ?>
</div>

<?php else: ?>
<div class="adm-card">
    <div class="adm-card-title">数据导出</div>
    <div class="adm-card-sub">导出全部短链接记录，可用于备份或迁移（不含访问密码明文）。</div>
    <p><a class="adm-btn" href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=data') . '&export=csv'); ?>">导出 CSV</a> <a class="adm-btn" href="<?php echo sl_h(sl_admin_url_p('settings', 'tab=data') . '&export=json'); ?>">导出 JSON</a></p>
</div>
<div class="adm-card">
    <div class="adm-card-title">维护操作</div>
    <div class="adm-card-sub">清理不会删除短链接本身，请谨慎操作。</div>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=data')); ?>" style="display:inline;" onsubmit="return slConfirm('清空全部访问日志？', this);">
        <input type="hidden" name="tab" value="data" /><input type="hidden" name="do" value="clear_logs" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn adm-btn-danger">清空访问日志</button>
    </form>
    <form method="post" action="<?php echo sl_h(sl_admin_url_p('settings', 'tab=data')); ?>" style="display:inline;" onsubmit="return slConfirm('清空限流计数？', this);">
        <input type="hidden" name="tab" value="data" /><input type="hidden" name="do" value="clear_rate" /><input type="hidden" name="_token" value="<?php echo sl_h(sl_csrf_token()); ?>" />
        <button type="submit" class="adm-btn">清空限流计数</button>
    </form>
</div>
<div class="adm-card">
    <div class="adm-card-title">存储信息</div>
    <table class="adm-kv">
        <tr><td class="k">存储驱动</td><td><?php echo $isMysql ? 'MySQL（表前缀 ' . sl_h($dbCfg['prefix']) . '）' : '文件存储（data/db.php）'; ?></td></tr>
        <tr><td class="k">短链接数量</td><td><?php echo (int)$store->count('short_links'); ?></td></tr>
        <tr><td class="k">API 密钥数量</td><td><?php echo (int)$store->count('api_keys'); ?></td></tr>
        <tr><td class="k">访问日志数量</td><td><?php echo (int)$store->count('visit_logs'); ?></td></tr>
        <tr><td class="k">发信邮箱数量</td><td><?php echo count(sl_smtp_pool()); ?></td></tr>
    </table>
</div>
<?php endif; ?>
<?php sl_admin_foot(); ?>