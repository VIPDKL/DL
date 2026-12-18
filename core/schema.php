<?php
/**
 * 数据表结构定义（MySQL / 文件存储共用）
 */
if (!defined('SL_ROOT')) { exit; }

function sl_schema_tables() {
    return array(
        'short_links' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'short_code' => "varchar(190) NOT NULL DEFAULT ''",
                'long_url' => "text NOT NULL",
                'password' => "varchar(255) DEFAULT NULL",
                'max_visits' => "int(11) NOT NULL DEFAULT 0",
                'visits' => "int(11) NOT NULL DEFAULT 0",
                'status' => "tinyint(1) NOT NULL DEFAULT 1",
                'is_permanent_ban' => "tinyint(1) NOT NULL DEFAULT 0",
                'ban_expire' => "datetime DEFAULT NULL",
                'ban_reason' => "varchar(255) DEFAULT NULL",
                'redirect_mode' => "tinyint(1) NOT NULL DEFAULT 0",
                'redirect_content' => "text",
                'created_by_key_id' => "int(11) DEFAULT NULL",
                'created_at' => "datetime DEFAULT NULL",
                'updated_at' => "datetime DEFAULT NULL",
                'expire_at' => "datetime DEFAULT NULL",
                'last_visit_at' => "datetime DEFAULT NULL",
                'last_ip' => "varchar(64) DEFAULT NULL",
                'note' => "varchar(255) DEFAULT NULL"
            ),
            'keys' => array(
                'PRIMARY KEY (`id`)',
                'UNIQUE KEY `short_code` (`short_code`)',
                'KEY `created_at` (`created_at`)',
                'KEY `created_by` (`created_by_key_id`)',
                'KEY `status` (`status`)'
            )
        ),
        'api_keys' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'api_key' => "varchar(64) NOT NULL DEFAULT ''",
                'secret_key' => "varchar(64) NOT NULL DEFAULT ''",
                'domain_whitelist' => "text",
                'length_mode' => "varchar(50) DEFAULT '1'",
                'is_active' => "tinyint(1) NOT NULL DEFAULT 1",
                'ban_reason' => "varchar(255) DEFAULT NULL",
                'ban_expire' => "datetime DEFAULT NULL",
                'email' => "varchar(190) DEFAULT NULL",
                'expire_at' => "datetime DEFAULT NULL",
                'allow_custom_code' => "tinyint(1) NOT NULL DEFAULT 1",
                'allow_set_pwd' => "tinyint(1) NOT NULL DEFAULT 1",
                'blacklist_domains' => "text",
                'allowed_redirect_modes' => "varchar(30) DEFAULT '0'",
                'allowed_styles' => "varchar(30) DEFAULT 'go,g,s'",
                'default_style' => "varchar(10) DEFAULT ''",
                'allow_fields' => "tinyint(1) NOT NULL DEFAULT 1",
                'notes' => "text",
                'name' => "varchar(128) DEFAULT NULL",
                'created_at' => "datetime DEFAULT NULL"
            ),
            'keys' => array(
                'PRIMARY KEY (`id`)',
                'UNIQUE KEY `api_key` (`api_key`)',
                'KEY `created_at` (`created_at`)'
            )
        ),
        'admin_users' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'username' => "varchar(64) NOT NULL DEFAULT 'admin'",
                'password' => "varchar(255) NOT NULL DEFAULT ''",
                'email' => "varchar(190) DEFAULT NULL",
                'status' => "tinyint(1) NOT NULL DEFAULT 1",
                'role' => "varchar(20) NOT NULL DEFAULT 'admin'",
                'is_system' => "tinyint(1) NOT NULL DEFAULT 0",
                'permissions' => "text",
                'created_by' => "int(11) NOT NULL DEFAULT 0",
                'token_version' => "int(11) NOT NULL DEFAULT 1",
                'last_login_at' => "datetime DEFAULT NULL",
                'last_login_ip' => "varchar(64) DEFAULT NULL",
                'created_at' => "datetime DEFAULT NULL"
            ),
            'keys' => array('PRIMARY KEY (`id`)', 'UNIQUE KEY `username` (`username`)')
        ),
        'smtp_config' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'host' => "varchar(255) DEFAULT NULL",
                'port' => "int(11) NOT NULL DEFAULT 587",
                'username' => "varchar(255) DEFAULT NULL",
                'password' => "varchar(255) DEFAULT NULL",
                'encryption' => "varchar(10) DEFAULT 'tls'",
                'from_address' => "varchar(190) DEFAULT NULL",
                'from_name' => "varchar(190) DEFAULT NULL",
                'enabled' => "tinyint(1) NOT NULL DEFAULT 0",
                'updated_at' => "datetime DEFAULT NULL"
            ),
            'keys' => array('PRIMARY KEY (`id`)')
        ),
        'system_config' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'config_key' => "varchar(100) NOT NULL DEFAULT ''",
                'config_value' => "text",
                'updated_at' => "datetime DEFAULT NULL"
            ),
            'keys' => array('PRIMARY KEY (`id`)', 'UNIQUE KEY `config_key` (`config_key`)')
        ),
        'stats_daily' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'day' => "varchar(10) NOT NULL DEFAULT ''",
                'visits' => "int(11) NOT NULL DEFAULT 0",
                'links' => "int(11) NOT NULL DEFAULT 0",
                'api_calls' => "int(11) NOT NULL DEFAULT 0"
            ),
            'keys' => array('PRIMARY KEY (`id`)', 'UNIQUE KEY `day` (`day`)')
        ),
        'visit_logs' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'link_id' => "int(11) NOT NULL DEFAULT 0",
                'short_code' => "varchar(190) DEFAULT NULL",
                'ip' => "varchar(64) DEFAULT NULL",
                'ua' => "varchar(255) DEFAULT NULL",
                'referer' => "varchar(255) DEFAULT NULL",
                'created_at' => "datetime DEFAULT NULL"
            ),
            'keys' => array('PRIMARY KEY (`id`)', 'KEY `created_at` (`created_at`)', 'KEY `link_id` (`link_id`)')
        ),
        'login_logs' => array(
            'columns' => array(
                'id' => "int(11) NOT NULL AUTO_INCREMENT",
                'username' => "varchar(64) DEFAULT NULL",
                'ip' => "varchar(64) DEFAULT NULL",
                'ua' => "varchar(255) DEFAULT NULL",
                'success' => "tinyint(1) NOT NULL DEFAULT 0",
                'created_at' => "datetime DEFAULT NULL"
            ),
            'keys' => array('PRIMARY KEY (`id`)', 'KEY `created_at` (`created_at`)')
        )
    );
}

function sl_schema_create_sql($table, $prefix, $charset, $engine) {
    $tables = sl_schema_tables();
    if (!isset($tables[$table])) { return ''; }
    $prefix = preg_replace('/[^A-Za-z0-9_]/', '', (string)$prefix);
    if ($charset !== 'utf8' && $charset !== 'utf8mb4') { $charset = 'utf8mb4'; }
    if ($engine !== 'MyISAM') { $engine = 'InnoDB'; }
    $lines = array();
    foreach ($tables[$table]['columns'] as $name => $def) {
        $lines[] = '  `' . $name . '` ' . $def;
    }
    foreach ($tables[$table]['keys'] as $key) {
        $lines[] = '  ' . $key;
    }
    return "CREATE TABLE `" . $prefix . $table . "` (\n" . implode(",\n", $lines) . "\n) ENGINE=" . $engine
        . " DEFAULT CHARSET=" . $charset . " COLLATE=" . ($charset === 'utf8mb4' ? 'utf8mb4_general_ci' : 'utf8_general_ci');
}

function sl_schema_table_names() {
    $out = array();
    foreach (sl_schema_tables() as $k => $v) { $out[] = $k; }
    return $out;
}

/**
 * 默认系统配置
 */
function sl_default_config() {
    return array(
        'site_name' => 'Linklet',
        'site_desc' => 'Simple links, lightly shared.',
        'site_url' => 'auto',
        'timezone' => 'Asia/Shanghai',
        'url_mode' => 'auto',
        'rewrite_ok' => '0',
        'link_style' => 'go',
        'link_styles_allowed' => 'go,g,s',
        'icp' => '',
        'footer_text' => '',
        'theme_color' => '#165DFF',
        'brand_mark' => 'L',
        'home_title' => '把长链接，变成好记的短链接',
        'home_intro' => '一条链接，一个短码。支持自定义短码、访问密码、访问上限、有效期与多种跳转方式。',
        'home_notice' => '',
        'home_badges' => '无需登录即可使用,支持 API 调用,数据实时统计',
        'custom_css' => '',
        'custom_head' => '',
        'custom_footer' => '',
        'hide_admin_link' => '1',
        'show_docs_page' => '1',
        'show_stats_page' => '0',
        'show_home_stats' => '1',
        'notice_enabled' => '0',
        'notice_md' => '',
        'contact_email' => '528617363@qq.com',
        'contact_label' => '联系我们',
        'contact_position' => 'footer',
        'contact_extra' => '',
        'clock_enabled' => '1',
        'clock_source' => 'local',
        'clock_fullscreen' => '1',
        'default_redirect' => '301',
        'code_min' => '6',
        'code_max' => '8',
        'code_charset' => 'mix',
        'code_custom_exclude' => '',
        'public_create' => '1',
        'public_captcha' => '0',
        'public_rate' => '20',
        'public_rate_window' => '3600',
        'allow_custom_code' => '1',
        'allow_password' => '1',
        'allow_expire' => '1',
        'allow_max_visits' => '1',
        'allow_redirect_mode' => '0',
        'default_max_visits' => '0',
        'default_expire_days' => '0',
        'max_code_per_ip' => '200',
        'password_min' => '4',
        'reserved_codes' => 'admin,api,install,index,go,g,s,stats,docs,assets,data,core,login,logout,static,time',
        'block_private_targets' => '1',
        'block_localhost' => '1',
        'log_visits' => '0',
        'log_retention' => '7',
        'stats_public' => '1',
        'maintenance' => '0',
        'maintenance_msg' => "## 站点维护中\n\n我们正在升级服务，稍后回来。\n\n如有紧急事项，请联系页脚的邮箱。",
        'force_https' => '0',
        'admin_session_hours' => '12',
        'login_max_fail' => '5',
        'login_lock_minutes' => '15',
        'admin_email' => '',
        'api_enabled' => '1',
        'api_sign_tolerance' => '300',
        'api_allow_time' => '1',
        'api_allow_fields' => '1',
        'api_fields_default' => '',
        'api_allow_update' => '1',
        'api_allow_delete' => '1',
        'api_allow_ping' => '0',
        'api_create_rate' => '120',
        'api_default_max_visits' => '0',
        'api_default_expire_days' => '0',
        'api_allow_stats' => '1',
        'api_allow_list' => '1',
        'api_list_limit' => '50',
        'smtp_accounts' => '',
        'smtp_cursor' => '0',
        'smtp_rotate' => '1',
        'smtp_daily_limit' => '0',
        'email_force_domain' => '1',
        'email_template_new_key' => '<p>您好 {name}：</p><p>您的短链 API 密钥已创建。</p><p>API Key：{api_key}<br />Secret Key：{secret_key}<br />到期时间：{expire}</p>',
        'email_template_expire' => '<p>您好 {name}：</p><p>您的 API 密钥 {api_key} 将于 {expire} 到期（剩余 {days} 天），请及时续期。</p>',
        'install_time' => '',
        'install_version' => '2.2.0'
    );
}

function sl_config_keys() {
    static $keys = null;
    if ($keys === null) {
        $keys = array();
        foreach (sl_default_config() as $k => $v) { $keys[$k] = true; }
    }
    return $keys;
}

function sl_is_config_key($k) {
    $keys = sl_config_keys();
    return isset($keys[$k]);
}

/**
 * 代码字符集
 */
function sl_code_charset($mode, $customExclude = '') {
    $lower = 'abcdefghijkmnpqrstuvwxyz';
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $digits = '23456789';
    $fullLower = 'abcdefghijklmnopqrstuvwxyz';
    $fullUpper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $fullDigits = '0123456789';
    switch ($mode) {
        case 'num': $chars = $fullDigits; break;
        case 'lower': $chars = $fullLower; break;
        case 'upper': $chars = $fullUpper; break;
        case 'mix': $chars = $lower . $upper . $digits; break;
        case 'all': $chars = $fullLower . $fullUpper . $fullDigits; break;
        default: $chars = $lower . $upper . $digits;
    }
    if ($customExclude !== '') {
        $ex = str_split($customExclude);
        $chars = implode('', array_diff(str_split($chars), $ex));
    }
    if ($chars === '') { $chars = $digits; }
    return $chars;
}

function sl_is_reserved_code($code) {
    $code = strtolower((string)$code);
    $reserved = sl_store()->getConfig('reserved_codes', 'admin,api,install,index,go,stats,docs');
    $list = explode(',', $reserved);
    foreach ($list as $r) {
        if (strtolower(trim($r)) === $code) { return true; }
    }
    return false;
}

/**
 * 版本升级：为旧版数据补齐新增的管理员字段与配置项
 * 老用户直接覆盖文件即可，无需手动改表或重装
 */
function sl_upgrade_admin_columns() {
    return array(
        'role' => "varchar(20) NOT NULL DEFAULT 'admin'",
        'is_system' => "tinyint(1) NOT NULL DEFAULT 0",
        'permissions' => "text NULL",
        'created_by' => "int(11) NOT NULL DEFAULT 0"
    );
}

function sl_upgrade_admin_defaults() {
    return array('role' => 'admin', 'is_system' => 0, 'permissions' => '', 'created_by' => 0);
}

function sl_upgrade_run() {
    $store = sl_store();
    if ((string)$store->getConfig('install_version', '') === SL_VERSION) { return; }

    $dir = isset($GLOBALS['SL_DATA_DIR']) ? $GLOBALS['SL_DATA_DIR'] : SL_ROOT . '/data';
    $lock = $dir . '/upgrade.lock';
    if (file_exists($lock) && (time() - (int)@filemtime($lock)) < 120) { return; }
    @sl_write_file($lock, (string)time());

    try {
        $defaults = sl_upgrade_admin_defaults();
        $driver = isset($GLOBALS['SL_CFG']['driver']) ? $GLOBALS['SL_CFG']['driver'] : 'file';
        if ($driver === 'mysql') {
            $cols = sl_upgrade_admin_columns();
            $have = array();
            $rows = $store->rawQuery('SHOW COLUMNS FROM ' . '`' . str_replace('`', '', $store->table('admin_users')) . '`');
            foreach ($rows as $r) {
                $name = isset($r['Field']) ? $r['Field'] : (isset($r['field']) ? $r['field'] : '');
                if ($name !== '') { $have[strtolower($name)] = true; }
            }
            foreach ($cols as $name => $def) {
                if (isset($have[strtolower($name)])) { continue; }
                $store->rawQuery('ALTER TABLE `' . str_replace('`', '', $store->table('admin_users')) . '` ADD COLUMN `' . $name . '` ' . $def);
            }
        } else {
            $rows = $store->all('admin_users');
            foreach ($rows as $r) {
                $patch = array();
                foreach ($defaults as $k => $v) {
                    if (!array_key_exists($k, $r)) { $patch[$k] = $v; }
                }
                if (count($patch)) { $store->update('admin_users', $r['id'], $patch); }
            }
        }

        // api_keys 新增的形式与字段权限
        $keyCols = array(
            'allowed_styles' => "varchar(30) DEFAULT 'go,g,s'",
            'default_style' => "varchar(10) DEFAULT ''",
            'allow_fields' => "tinyint(1) NOT NULL DEFAULT 1"
        );
        $keyDefaults = array('allowed_styles' => 'go,g,s', 'default_style' => '', 'allow_fields' => 1);
        if ($driver === 'mysql') {
            $have = array();
            $rows = $store->rawQuery('SHOW COLUMNS FROM `' . str_replace('`', '', $store->table('api_keys')) . '`');
            foreach ($rows as $r) {
                $name = isset($r['Field']) ? $r['Field'] : (isset($r['field']) ? $r['field'] : '');
                if ($name !== '') { $have[strtolower($name)] = true; }
            }
            foreach ($keyCols as $name => $def) {
                if (isset($have[strtolower($name)])) { continue; }
                $store->rawQuery('ALTER TABLE `' . str_replace('`', '', $store->table('api_keys')) . '` ADD COLUMN `' . $name . '` ' . $def);
            }
        } else {
            $rows = $store->all('api_keys');
            foreach ($rows as $r) {
                $patch = array();
                foreach ($keyDefaults as $k => $v) { if (!array_key_exists($k, $r)) { $patch[$k] = $v; } }
                if (count($patch)) { $store->update('api_keys', $r['id'], $patch); }
            }
        }

        // 保证系统管理员存在：把最早创建的账号提升为系统管理员
        if ((int)$store->count('admin_users', array('is_system' => 1)) === 0) {
            $first = $store->all('admin_users', array(), 'id ASC', 1);
            if (count($first)) {
                $store->update('admin_users', $first[0]['id'], array('role' => 'super', 'is_system' => 1, 'permissions' => '*'));
            }
        }

        $existing = $store->allConfig();
        foreach (sl_default_config() as $k => $v) {
            if (!array_key_exists($k, $existing)) { $store->setConfig($k, $v); }
        }

        // 2.1 -> 2.2：旧 url_mode 映射为新的短链形式；签名容差由分钟改为秒
        if (version_compare($cur, '2.2.0', '<') && $cur !== '') {
            $oldMode = isset($existing['url_mode']) ? (string)$existing['url_mode'] : 'auto';
            $store->setConfig('link_style', $oldMode === 'rewrite' ? 's' : 'go');
            $oldTol = isset($existing['api_sign_tolerance']) ? (int)$existing['api_sign_tolerance'] : 1;
            if ($oldTol > 0 && $oldTol <= 10) { $store->setConfig('api_sign_tolerance', (string)($oldTol * 60)); }
            $oldNotice = isset($existing['home_notice']) ? trim((string)$existing['home_notice']) : '';
            if ($oldNotice !== '' && !isset($existing['notice_md'])) {
                $store->setConfig('notice_md', $oldNotice);
                $store->setConfig('notice_enabled', '1');
            }
            $store->setConfig('show_stats_page', '0');
        }
        $store->setConfig('install_version', SL_VERSION);
    } catch (Exception $e) {
        @sl_log_file('db', 'upgrade: ' . $e->getMessage());
    }
    @unlink($lock);
}
