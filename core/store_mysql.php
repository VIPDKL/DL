<?php
if (!defined('SL_ROOT')) { exit; }
require_once dirname(__FILE__) . '/store.php';
require_once dirname(__FILE__) . '/schema.php';

class SL_Store_MySQL extends SL_Store {
    private $pdo = null;
    private $mysqli = null;
    private $mode = 'pdo';
    private $cfg = array();
    private $cfgCache = null;

    public function __construct($cfg) {
        $this->cfg = $cfg;
        $this->prefix = isset($cfg['prefix']) ? preg_replace('/[^A-Za-z0-9_]/', '', $cfg['prefix']) : '';
        $this->connect();
    }

    public function driverName() {
        return 'MySQL / ' . ($this->mode === 'pdo' ? 'PDO' : 'mysqli');
    }

    private function connect() {
        $host = isset($this->cfg['host']) ? $this->cfg['host'] : 'localhost';
        $port = isset($this->cfg['port']) ? (int)$this->cfg['port'] : 3306;
        $socket = isset($this->cfg['socket']) ? $this->cfg['socket'] : '';
        $user = isset($this->cfg['user']) ? $this->cfg['user'] : '';
        $pass = isset($this->cfg['pass']) ? $this->cfg['pass'] : '';
        $name = isset($this->cfg['name']) ? $this->cfg['name'] : '';
        $charset = isset($this->cfg['charset']) ? $this->cfg['charset'] : 'utf8mb4';
        if ($charset !== 'utf8' && $charset !== 'utf8mb4') { $charset = 'utf8mb4'; }

        if (class_exists('PDO')) {
            $drivers = PDO::getAvailableDrivers();
            if (in_array('mysql', $drivers)) {
                try {
                    $dsn = 'mysql:';
                    if ($socket !== '') { $dsn .= 'unix_socket=' . $socket . ';'; }
                    else { $dsn .= 'host=' . $host . ';port=' . $port . ';'; }
                    if ($name !== '') { $dsn .= 'dbname=' . $name . ';'; }
                    $dsn .= 'charset=' . $charset;
                    $this->pdo = new PDO($dsn, $user, $pass, array(
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES => false
                    ));
                    $this->mode = 'pdo';
                    if ($name !== '') {
                        $this->pdo->exec('SET NAMES ' . $charset);
                    }
                    return;
                } catch (Exception $e) {
                    $this->pdo = null;
                    $this->lastError = $e->getMessage();
                }
            }
        }

        if (class_exists('mysqli')) {
            if (function_exists('mysqli_report')) { @mysqli_report(MYSQLI_REPORT_OFF); }
            $m = @new mysqli($host, $user, $pass, $name, $port, $socket);
            if ($m && !$m->connect_error) {
                $this->mysqli = $m;
                $this->mode = 'mysqli';
                @$m->set_charset($charset);
                return;
            }
            $this->lastError = $m ? $m->connect_error : 'mysqli 初始化失败';
        }
        throw new SL_Store_Exception('数据库连接失败：' . (isset($this->lastError) ? $this->lastError : '未知错误'));
    }

    public $lastError = '';

    public function selectDb($name) {
        $name = (string)$name;
        if ($this->mode === 'pdo') {
            $this->pdo->exec('USE `' . str_replace('`', '', $name) . '`');
        } else {
            if (!$this->mysqli->select_db($name)) {
                throw new SL_Store_Exception('无法选择数据库：' . $this->mysqli->error);
            }
        }
    }

    public function createDatabase($name, $charset = 'utf8mb4') {
        $name = str_replace('`', '', (string)$name);
        $charset = ($charset === 'utf8') ? 'utf8' : 'utf8mb4';
        $sql = 'CREATE DATABASE IF NOT EXISTS `' . $name . '` DEFAULT CHARACTER SET ' . $charset;
        if ($this->mode === 'pdo') {
            $this->pdo->exec($sql);
        } else {
            if (!$this->mysqli->query($sql)) {
                throw new SL_Store_Exception('创建数据库失败：' . $this->mysqli->error);
            }
        }
    }

    public function serverVersion() {
        if ($this->mode === 'pdo') {
            return (string)$this->pdo->getAttribute(PDO::ATTR_SERVER_VERSION);
        }
        return (string)$this->mysqli->server_info;
    }

    private function esc($v) {
        if (is_int($v) || is_float($v)) { return (string)$v; }
        if ($v === null) { return 'NULL'; }
        if ($this->mode === 'pdo') {
            return $this->pdo->quote((string)$v);
        }
        return "'" . $this->mysqli->real_escape_string((string)$v) . "'";
    }

    private function ident($name) {
        $name = preg_replace('/[^A-Za-z0-9_]/', '', (string)$name);
        return '`' . $name . '`';
    }

    private function buildWhere($where) {
        $parts = array();
        if (!is_array($where)) { return ''; }
        foreach ($where as $k => $v) {
            $col = $this->ident($k);
            if (is_array($v)) {
                if (count($v) === 0) { $parts[] = $col . ' IN (NULL)'; continue; }
                $vals = array();
                foreach ($v as $vv) { $vals[] = $this->esc($vv); }
                $parts[] = $col . ' IN (' . implode(',', $vals) . ')';
            } elseif ($v === null) {
                $parts[] = $col . ' IS NULL';
            } else {
                $parts[] = $col . ' = ' . $this->esc($v);
            }
        }
        return count($parts) ? ' WHERE ' . implode(' AND ', $parts) : '';
    }

    private function buildSearch($search, $fields) {
        $search = trim((string)$search);
        if ($search === '' || !is_array($fields) || count($fields) === 0) { return ''; }
        $term = str_replace(array('%', '_'), array('\%', '\_'), $search);
        $parts = array();
        foreach ($fields as $f) {
            $parts[] = $this->ident($f) . " LIKE " . $this->esc('%' . $term . '%');
        }
        return '(' . implode(' OR ', $parts) . ')';
    }

    private function buildOrder($order, $table) {
        $tableDefs = sl_schema_tables();
        $allowed = array('id' => true);
        if (isset($tableDefs[$table])) {
            foreach ($tableDefs[$table]['columns'] as $c => $d) { $allowed[$c] = true; }
        }
        $parts = array();
        if (is_string($order) && trim($order) !== '') {
            foreach (explode(',', $order) as $piece) {
                $piece = trim($piece);
                if (!preg_match('/^([A-Za-z0-9_]+)(\s+(ASC|DESC))?$/i', $piece, $m)) { continue; }
                if (!isset($allowed[$m[1]])) { continue; }
                $dir = isset($m[3]) ? strtoupper($m[3]) : 'ASC';
                $parts[] = $this->ident($m[1]) . ' ' . $dir;
            }
        }
        if (count($parts) === 0) { $parts[] = '`id` DESC'; }
        return ' ORDER BY ' . implode(', ', $parts);
    }

    private function run($sql) {
        if ($this->mode === 'pdo') {
            return $this->pdo->query($sql);
        }
        $res = $this->mysqli->query($sql);
        if ($res === false) {
            throw new SL_Store_Exception('SQL 执行失败：' . $this->mysqli->error . ' | ' . $sql);
        }
        return $res;
    }

    private function rows($res) {
        $out = array();
        if ($this->mode === 'pdo') {
            $out = $res->fetchAll(PDO::FETCH_ASSOC);
        } else {
            while ($r = $res->fetch_assoc()) { $out[] = $r; }
            $res->free();
        }
        return $out;
    }

    public function rawQuery($sql) {
        $res = $this->run($sql);
        if (is_object($res)) { return $this->rows($res); }
        return array();
    }

    public function queryOne($sql) {
        $rows = $this->rawQuery($sql);
        return count($rows) ? $rows[0] : null;
    }

    public function tableExists($table) {
        $sql = "SHOW TABLES LIKE " . $this->esc($this->prefix . $table);
        $rows = $this->rawQuery($sql);
        return count($rows) > 0;
    }

    public function installSchema($charset = 'utf8mb4', $engine = 'InnoDB') {
        $log = array();
        $errors = array();
        $charset = ($charset === 'utf8') ? 'utf8' : 'utf8mb4';
        foreach (sl_schema_table_names() as $table) {
            $sql = sl_schema_create_sql($table, $this->prefix, $charset, $engine);
            try {
                $this->run($sql);
                $log[] = '数据表 ' . $this->prefix . $table . ' 创建成功';
            } catch (Exception $e) {
                if ($engine === 'InnoDB') {
                    try {
                        $sql2 = sl_schema_create_sql($table, $this->prefix, $charset, 'MyISAM');
                        $this->run($sql2);
                        $log[] = '数据表 ' . $this->prefix . $table . ' 创建成功（已回退 MyISAM）';
                        continue;
                    } catch (Exception $e2) { }
                }
                if ($charset === 'utf8mb4') {
                    try {
                        $sql3 = sl_schema_create_sql($table, $this->prefix, 'utf8', $engine);
                        $this->run($sql3);
                        $log[] = '数据表 ' . $this->prefix . $table . ' 创建成功（字符集回退 utf8）';
                        $charset = 'utf8';
                        continue;
                    } catch (Exception $e3) { }
                }
                $errors[] = '数据表 ' . $this->prefix . $table . ' 创建失败：' . $e->getMessage();
            }
        }
        return array('log' => $log, 'errors' => $errors, 'charset' => $charset);
    }

    public function insert($table, $row) {
        $cols = array(); $vals = array();
        foreach ($row as $k => $v) {
            $cols[] = $this->ident($k);
            $vals[] = $this->esc($v);
        }
        $sql = 'INSERT INTO ' . $this->ident($this->prefix . $table) . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', $vals) . ')';
        if ($this->mode === 'pdo') {
            $this->pdo->exec($sql);
            return (int)$this->pdo->lastInsertId();
        }
        if (!$this->mysqli->query($sql)) {
            throw new SL_Store_Exception('写入失败：' . $this->mysqli->error);
        }
        return (int)$this->mysqli->insert_id;
    }

    public function update($table, $id, $row) {
        $sets = array();
        foreach ($row as $k => $v) { $sets[] = $this->ident($k) . ' = ' . $this->esc($v); }
        if (count($sets) === 0) { return; }
        $sql = 'UPDATE ' . $this->ident($this->prefix . $table) . ' SET ' . implode(', ', $sets) . ' WHERE `id` = ' . (int)$id;
        $this->run($sql);
    }

    public function delete($table, $id) {
        $this->run('DELETE FROM ' . $this->ident($this->prefix . $table) . ' WHERE `id` = ' . (int)$id);
    }

    public function deleteWhere($table, $where) {
        $this->run('DELETE FROM ' . $this->ident($this->prefix . $table) . $this->buildWhere($where));
    }

    public function get($table, $id) {
        $sql = 'SELECT * FROM ' . $this->ident($this->prefix . $table) . ' WHERE `id` = ' . (int)$id . ' LIMIT 1';
        $rows = $this->rawQuery($sql);
        return count($rows) ? $rows[0] : null;
    }

    public function findOne($table, $where) {
        $sql = 'SELECT * FROM ' . $this->ident($this->prefix . $table) . $this->buildWhere($where) . ' LIMIT 1';
        $rows = $this->rawQuery($sql);
        return count($rows) ? $rows[0] : null;
    }

    public function all($table, $where = array(), $order = '', $limit = 0, $offset = 0, $search = '', $searchFields = array()) {
        $sql = 'SELECT * FROM ' . $this->ident($this->prefix . $table) . $this->buildWhere($where);
        $sw = $this->buildSearch($search, $searchFields);
        if ($sw !== '') {
            $sql .= ($sql === 'SELECT * FROM ' . $this->ident($this->prefix . $table) ? ' WHERE ' : ' AND ') . $sw;
        }
        $sql .= $this->buildOrder($order, $table);
        $limit = (int)$limit; $offset = (int)$offset;
        if ($limit > 0) { $sql .= ' LIMIT ' . $offset . ', ' . $limit; }
        return $this->rawQuery($sql);
    }

    public function count($table, $where = array(), $search = '', $searchFields = array()) {
        $sql = 'SELECT COUNT(*) AS c FROM ' . $this->ident($this->prefix . $table) . $this->buildWhere($where);
        $sw = $this->buildSearch($search, $searchFields);
        if ($sw !== '') {
            $sql .= ($sql === 'SELECT COUNT(*) AS c FROM ' . $this->ident($this->prefix . $table) ? ' WHERE ' : ' AND ') . $sw;
        }
        $rows = $this->rawQuery($sql);
        return count($rows) ? (int)$rows[0]['c'] : 0;
    }

    public function increment($table, $id, $fields) {
        $sets = array();
        foreach ($fields as $k => $delta) {
            $sets[] = $this->ident($k) . ' = ' . $this->ident($k) . ' + ' . (int)$delta;
        }
        if (count($sets) === 0) { return; }
        $this->run('UPDATE ' . $this->ident($this->prefix . $table) . ' SET ' . implode(', ', $sets) . ' WHERE `id` = ' . (int)$id);
    }

    public function getConfig($key, $default = null) {
        if ($this->cfgCache === null) {
            $this->cfgCache = array();
            $rows = $this->rawQuery('SELECT `config_key`,`config_value` FROM ' . $this->ident($this->prefix . 'system_config'));
            foreach ($rows as $r) { $this->cfgCache[$r['config_key']] = $r['config_value']; }
        }
        return array_key_exists($key, $this->cfgCache) ? $this->cfgCache[$key] : $default;
    }

    public function setConfig($key, $value) {
        $key = (string)$key;
        $row = $this->findOne('system_config', array('config_key' => $key));
        if ($row) {
            $this->update('system_config', $row['id'], array('config_value' => $value, 'updated_at' => date('Y-m-d H:i:s')));
        } else {
            $this->insert('system_config', array('config_key' => $key, 'config_value' => $value, 'updated_at' => date('Y-m-d H:i:s')));
        }
        if ($this->cfgCache !== null) { $this->cfgCache[$key] = $value; }
    }

    public function allConfig() {
        if ($this->cfgCache === null) {
            $this->cfgCache = array();
            $rows = $this->rawQuery('SELECT `config_key`,`config_value` FROM ' . $this->ident($this->prefix . 'system_config'));
            foreach ($rows as $r) { $this->cfgCache[$r['config_key']] = $r['config_value']; }
        }
        return $this->cfgCache;
    }

    public function close() {
        $this->pdo = null;
        if ($this->mysqli) { @$this->mysqli->close(); $this->mysqli = null; }
    }
}
