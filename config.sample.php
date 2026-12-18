<?php
/**
 * Linklet 配置示例
 * 安装向导会自动生成 config.php；本文件仅供手动部署或排错参考。
 * 请勿把本文件改名为 config.php 后直接使用（secret / api_salt 必须随机生成）。
 */
if (!defined('SL_ROOT')) { header('HTTP/1.1 404 Not Found'); exit; }

return array(
    // 存储驱动：mysql 或 file
    'driver' => 'mysql',

    // MySQL 参数（driver=mysql 时生效，库名/用户名/前缀都可自定义）
    'db' => array(
        'host' => '127.0.0.1',
        'port' => 3306,
        'socket' => '',
        'name' => 'your_database',
        'user' => 'your_user',
        'pass' => 'your_password',
        'prefix' => 'sl_',
        'charset' => 'utf8mb4'
    ),

    // 文件存储参数（driver=file 时生效，相对 SL_ROOT）
    'file' => array(
        'path' => 'data'
    ),

    // 登录 Cookie 签名密钥，必须修改为随机字符串
    'secret' => 'please-change-this-to-a-random-string',

    // API 签名盐，必须修改为随机字符串
    'api_salt' => 'please-change-this-to-another-random-string',

    // 调试模式：0 关闭，1 打开（会在页面显示详细错误）
    'debug' => 0,

    'timezone' => 'Asia/Shanghai',
    'version' => '2.2.0',
    'installed_at' => '2026-01-01 00:00:00'
);
