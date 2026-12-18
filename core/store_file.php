<?php
if (!defined('SL_ROOT')) { exit; }
require_once dirname(__FILE__) . '/store.php';
require_once dirname(__FILE__) . '/schema.php';

/**
 * 无数据库（文件）存储：所有数据保存在 data/db.php
 * 文件以 <?php exit; ?> 开头，即使被直接访问也不会泄露内容。
 */
class SL_Store_File extends SL_Store {
    private $dir = '';
    private $file = '';
    private $lockFile = '';
    private $cfgCache = null;

    public function __construct($dir) {
        $this->dir = rtrim(str_replace('\\', '/', $dir), '/');
        if (!is_dir($this->dir)) { @mkdir($this->dir, 0777, true); }
        $this->file = $this->dir . '/db.php';
        $this->lockFile = $this->dir . '/db.lock';
    }

    public function driverName() {
        return '文件存储（无数据库）';
    }

    private function initial() {
        $tables = array();
        $seq = array();
        foreach (sl_schema_table_names() as $t) {
            $tables[$t] = array();
            $seq[$t] = 0;
        }
        return array('tables' => $tables, 'seq' => $seq, 'created' => date('Y-m-d H:i:s'));
    }

    private function lock($mode) {
        $fp = @fopen($this->lockFile, 'c');
        if (!$fp) { $fp = @fopen($this->lockFile, 'a'); }
        if (!$fp) { return null; }
        @flock($fp, $mode);
        return $fp;
    }

    private function unlock($fp) {
        if ($fp) { @flock($fp, LOCK_UN); @fclose($fp); }
    }

    private function load() {
        if (!file_exists($this->file)) { return $this->initial(); }
        $raw = @file_get_contents($this->file);
        if ($raw === false || $raw === '') { return $this->initial(); }
        $raw = preg_replace('/^<\?php\s+exit;\s*\?>\s*/', '', $raw);
        $data = json_decode($raw, true);
        if (!is_array($data) || !isset($data['tables']) || !is_array($data['tables'])) {
            return $this->initial();
        }
        if (!isset($data['seq']) || !is_array($data['seq'])) { $data['seq'] = array(); }
        foreach (sl_schema_table_names() as $t) {
            if (!isset($data['tables'][$t])) { $data['tables'][$t] = array(); }
            if (!isset($data['seq'][$t])) {
                $max = 0;
                foreach ($data['tables'][$t] as $id => $r) { if ((int)$id > $max) { $max = (int)$id; } }
                $data['seq'][$t] = $max;
            }
        }
        return $data;
    }

    private function save($data) {
        $json = json_encode($data);
        if ($json === false) { throw new SL_Store_Exception('数据编码失败'); }
        $tmp = $this->file . '.tmp';
        $ok = @file_put_contents($tmp, "<?php exit; ?>\n" . $json);
        if ($ok === false) {
            throw new SL_Store_Exception('数据写入失败，请检查 data 目录权限');
        }
        @chmod($tmp, 0666);
        if (!@rename($tmp, $this->file)) {
            @unlink($this->file);
            if (!@rename($tmp, $this->file)) {
                @unlink($tmp);
                throw new SL_Store_Exception('数据文件替换失败，请检查 data 目录权限');
            }
        }
    }

    public function installSchema($charset = 'utf8mb4', $engine = 'InnoDB') {
        if (!sl_mkdir($this->dir)) {
            return array('log' => array(), 'errors' => array('data 目录创建失败：' . $this->dir), 'charset' => 'utf8');
        }
        if (file_exists($this->file) && filesize($this->file) > 0) {
            return array('log' => array('检测到已有数据文件，保留现有数据'), 'errors' => array(), 'charset' => 'utf8');
        }
        $fp = $this->lock(LOCK_EX);
        $this->save($this->initial());
        $this->unlock($fp);
        @chmod($this->file, 0666);
        return array('log' => array('数据文件创建成功：data/db.php'), 'errors' => array(), 'charset' => 'utf8');
    }

    public function tableExists($table) {
        $db = $this->load();
        return isset($db['tables'][$table]);
    }

    private function equals($rowValue, $cond) {
        if (is_array($cond)) {
            foreach ($cond as $c) { if ((string)$rowValue === (string)$c) { return true; } }
            return false;
        }
        if ($cond === null) { return $rowValue === null; }
        return (string)$rowValue === (string)$cond;
    }

    private function matches($row, $where) {
        if (!is_array($where)) { return true; }
        foreach ($where as $k => $v) {
            $rv = isset($row[$k]) ? $row[$k] : null;
            if (!$this->equals($rv, $v)) { return false; }
        }
        return true;
    }

    private function searchMatch($row, $search, $fields) {
        $search = (string)$search;
        if ($search === '' || !is_array($fields)) { return true; }
        foreach ($fields as $f) {
            $v = isset($row[$f]) ? (string)$row[$f] : '';
            if (function_exists('stripos')) {
                if (stripos($v, $search) !== false) { return true; }
            } else {
                if (strpos(strtolower($v), strtolower($search)) !== false) { return true; }
            }
        }
        return false;
    }

    private function cmp($a, $b) {
        if (is_numeric($a) && is_numeric($b)) {
            $fa = (float)$a; $fb = (float)$b;
            if ($fa == $fb) { return 0; }
            return $fa < $fb ? -1 : 1;
        }
        $r = strcasecmp((string)$a, (string)$b);
        if ($r == 0) { return 0; }
        return $r < 0 ? -1 : 1;
    }

    private function sortRows(&$rows, $order, $table) {
        $defs = sl_schema_tables();
        $allowed = array('id' => true);
        if (isset($defs[$table])) {
            foreach ($defs[$table]['columns'] as $c => $d) { $allowed[$c] = true; }
        }
        $parts = array();
        if (is_string($order) && trim($order) !== '') {
            foreach (explode(',', $order) as $piece) {
                $piece = trim($piece);
                if (!preg_match('/^([A-Za-z0-9_]+)(\s+(ASC|DESC))?$/i', $piece, $m)) { continue; }
                if (!isset($allowed[$m[1]])) { continue; }
                $parts[] = array($m[1], isset($m[3]) ? strtoupper($m[3]) : 'ASC');
            }
        }
        if (count($parts) === 0) { $parts[] = array('id', 'DESC'); }
        // 使用 usort + 闭包会依赖 $this 绑定（PHP 5.4），这里用静态临时变量的替代：逐列排序
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            $field = $parts[$i][0];
            $dir = $parts[$i][1];
            $GLOBALS['__sl_sort_field'] = $field;
            $GLOBALS['__sl_sort_dir'] = $dir;
            usort($rows, array('SL_Store_File', 'sortCallback'));
        }
        unset($GLOBALS['__sl_sort_field'], $GLOBALS['__sl_sort_dir']);
    }

    public static function sortCallback($a, $b) {
        $f = isset($GLOBALS['__sl_sort_field']) ? $GLOBALS['__sl_sort_field'] : 'id';
        $dir = isset($GLOBALS['__sl_sort_dir']) ? $GLOBALS['__sl_sort_dir'] : 'ASC';
        $av = isset($a[$f]) ? $a[$f] : null;
        $bv = isset($b[$f]) ? $b[$f] : null;
        $r = SL_Store_File::compareValues($av, $bv);
        return $dir === 'DESC' ? -$r : $r;
    }

    public static function compareValues($a, $b) {
        if (is_numeric($a) && is_numeric($b)) {
            $fa = (float)$a; $fb = (float)$b;
            if ($fa == $fb) { return 0; }
            return $fa < $fb ? -1 : 1;
        }
        $r = strcasecmp((string)$a, (string)$b);
        if ($r == 0) { return 0; }
        return $r < 0 ? -1 : 1;
    }

    public function insert($table, $row) {
        $fp = $this->lock(LOCK_EX);
        $db = $this->load();
        if (!isset($db['tables'][$table])) { $db['tables'][$table] = array(); $db['seq'][$table] = 0; }
        $id = (int)$db['seq'][$table] + 1;
        $db['seq'][$table] = $id;
        $row['id'] = $id;
        if (!isset($row['created_at'])) { $row['created_at'] = date('Y-m-d H:i:s'); }
        $db['tables'][$table][(string)$id] = $row;
        $this->save($db);
        $this->unlock($fp);
        return $id;
    }

    public function update($table, $id, $row) {
        $fp = $this->lock(LOCK_EX);
        $db = $this->load();
        $key = (string)(int)$id;
        if (isset($db['tables'][$table][$key])) {
            foreach ($row as $k => $v) {
                if ($k === 'id') { continue; }
                $db['tables'][$table][$key][$k] = $v;
            }
            $this->save($db);
        }
        $this->unlock($fp);
    }

    public function delete($table, $id) {
        $fp = $this->lock(LOCK_EX);
        $db = $this->load();
        unset($db['tables'][$table][(string)(int)$id]);
        $this->save($db);
        $this->unlock($fp);
    }

    public function deleteWhere($table, $where) {
        $fp = $this->lock(LOCK_EX);
        $db = $this->load();
        if (isset($db['tables'][$table])) {
            foreach ($db['tables'][$table] as $id => $row) {
                if ($this->matches($row, $where)) { unset($db['tables'][$table][$id]); }
            }
            $this->save($db);
        }
        $this->unlock($fp);
    }

    public function get($table, $id) {
        $fp = $this->lock(LOCK_SH);
        $db = $this->load();
        $this->unlock($fp);
        $row = isset($db['tables'][$table][(string)(int)$id]) ? $db['tables'][$table][(string)(int)$id] : null;
        return $row;
    }

    public function findOne($table, $where) {
        $row = $this->findOneLocked($table, $where);
        return $row;
    }

    private function findOneLocked($table, $where) {
        $fp = $this->lock(LOCK_SH);
        $db = $this->load();
        $this->unlock($fp);
        if (!isset($db['tables'][$table])) { return null; }
        foreach ($db['tables'][$table] as $row) {
            if ($this->matches($row, $where)) { return $row; }
        }
        return null;
    }

    public function all($table, $where = array(), $order = '', $limit = 0, $offset = 0, $search = '', $searchFields = array()) {
        $fp = $this->lock(LOCK_SH);
        $db = $this->load();
        $this->unlock($fp);
        $rows = array();
        if (isset($db['tables'][$table])) {
            foreach ($db['tables'][$table] as $row) {
                if (!$this->matches($row, $where)) { continue; }
                if (!$this->searchMatch($row, $search, $searchFields)) { continue; }
                $rows[] = $row;
            }
        }
        $this->sortRows($rows, $order, $table);
        $limit = (int)$limit; $offset = (int)$offset;
        if ($limit > 0) { $rows = array_slice($rows, $offset, $limit); }
        return $rows;
    }

    public function count($table, $where = array(), $search = '', $searchFields = array()) {
        $fp = $this->lock(LOCK_SH);
        $db = $this->load();
        $this->unlock($fp);
        $n = 0;
        if (isset($db['tables'][$table])) {
            foreach ($db['tables'][$table] as $row) {
                if (!$this->matches($row, $where)) { continue; }
                if (!$this->searchMatch($row, $search, $searchFields)) { continue; }
                $n++;
            }
        }
        return $n;
    }

    public function increment($table, $id, $fields) {
        $fp = $this->lock(LOCK_EX);
        $db = $this->load();
        $key = (string)(int)$id;
        if (isset($db['tables'][$table][$key])) {
            foreach ($fields as $f => $delta) {
                $cur = isset($db['tables'][$table][$key][$f]) ? (int)$db['tables'][$table][$key][$f] : 0;
                $db['tables'][$table][$key][$f] = $cur + (int)$delta;
            }
            $this->save($db);
        }
        $this->unlock($fp);
    }

    public function getConfig($key, $default = null) {
        if ($this->cfgCache === null) {
            $fp = $this->lock(LOCK_SH);
            $db = $this->load();
            $this->unlock($fp);
            $this->cfgCache = array();
            if (isset($db['tables']['system_config'])) {
                foreach ($db['tables']['system_config'] as $row) {
                    $this->cfgCache[$row['config_key']] = $row['config_value'];
                }
            }
        }
        return array_key_exists($key, $this->cfgCache) ? $this->cfgCache[$key] : $default;
    }

    public function setConfig($key, $value) {
        $fp = $this->lock(LOCK_EX);
        $db = $this->load();
        $foundId = 0;
        if (isset($db['tables']['system_config'])) {
            foreach ($db['tables']['system_config'] as $id => $row) {
                if ((string)$row['config_key'] === (string)$key) { $foundId = (int)$id; break; }
            }
        }
        if ($foundId) {
            $db['tables']['system_config'][(string)$foundId]['config_value'] = $value;
            $db['tables']['system_config'][(string)$foundId]['updated_at'] = date('Y-m-d H:i:s');
        } else {
            if (!isset($db['seq']['system_config'])) { $db['seq']['system_config'] = 0; }
            $id = (int)$db['seq']['system_config'] + 1;
            $db['seq']['system_config'] = $id;
            $db['tables']['system_config'][(string)$id] = array(
                'id' => $id,
                'config_key' => $key,
                'config_value' => $value,
                'updated_at' => date('Y-m-d H:i:s')
            );
        }
        $this->save($db);
        $this->unlock($fp);
        if ($this->cfgCache !== null) { $this->cfgCache[$key] = $value; }
    }

    public function allConfig() {
        if ($this->cfgCache === null) {
            $this->getConfig('__probe__', null);
        }
        return $this->cfgCache;
    }

    public function rawQuery($sql) {
        return array();
    }

    public function path() {
        return $this->file;
    }

    public function size() {
        return file_exists($this->file) ? filesize($this->file) : 0;
    }
}
