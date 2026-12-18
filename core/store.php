<?php
if (!defined('SL_ROOT')) { exit; }

class SL_Store_Exception extends Exception { }

/**
 * 存储抽象层：MySQL 与文件存储共用同一套文档式 API。
 * 所有 $table 参数均为逻辑表名（不含前缀），字段名来自内部结构定义。
 */
abstract class SL_Store {
    public $prefix = '';

    abstract public function driverName();

    abstract public function installSchema($charset = 'utf8mb4', $engine = 'InnoDB');

    abstract public function tableExists($table);

    abstract public function insert($table, $row);

    abstract public function update($table, $id, $row);

    abstract public function delete($table, $id);

    abstract public function deleteWhere($table, $where);

    abstract public function get($table, $id);

    abstract public function findOne($table, $where);

    abstract public function all($table, $where = array(), $order = '', $limit = 0, $offset = 0, $search = '', $searchFields = array());

    abstract public function count($table, $where = array(), $search = '', $searchFields = array());

    abstract public function increment($table, $id, $fields);

    abstract public function getConfig($key, $default = null);

    abstract public function setConfig($key, $value);

    abstract public function allConfig();

    abstract public function rawQuery($sql);

    public function table($name) {
        return $this->prefix . $name;
    }

    public function getConfigInt($key, $default = 0) {
        $v = $this->getConfig($key, $default);
        return (int)$v;
    }

    public function getConfigBool($key, $default = false) {
        $v = $this->getConfig($key, $default ? '1' : '0');
        return $v === '1' || $v === 1 || $v === true;
    }

    public function countAll($table) {
        return $this->count($table);
    }

    public function sum($table, $field, $where = array()) {
        $rows = $this->all($table, $where, '', 0, 0);
        $sum = 0;
        foreach ($rows as $r) {
            if (isset($r[$field])) { $sum += (int)$r[$field]; }
        }
        return $sum;
    }

    public function todayStat($day = '') {
        if ($day === '') { $day = date('Y-m-d'); }
        $row = $this->findOne('stats_daily', array('day' => $day));
        if (!$row) {
            $id = $this->insert('stats_daily', array('day' => $day, 'visits' => 0, 'links' => 0, 'api_calls' => 0));
            $row = $this->get('stats_daily', $id);
        }
        return $row;
    }

    public function bumpStat($field, $by = 1) {
        $row = $this->todayStat(date('Y-m-d'));
        if (!$row) { return; }
        $fields = array();
        $fields[$field] = (int)$by;
        $this->increment('stats_daily', $row['id'], $fields);
    }

    public function configSetMany($data) {
        foreach ($data as $k => $v) {
            if (sl_is_config_key($k)) { $this->setConfig($k, $v); }
        }
    }
}
