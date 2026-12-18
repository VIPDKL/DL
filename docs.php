<?php
define('SL_ROOT', dirname(__FILE__));
require_once SL_ROOT . '/core/bootstrap.php';
require_once SL_ROOT . '/core/ui.php';
require_once SL_ROOT . '/core/apidoc.php';

if (!sl_auth_user() && sl_store()->getConfig('show_docs_page', '1') !== '1') {
    sl_error_page('页面未开放', '管理员已关闭 API 文档页面。');
    exit;
}

// Markdown 下载
if (isset($_GET['format']) && $_GET['format'] === 'md') {
    $md = sl_api_doc_md();
    while (ob_get_level() > 0) { @ob_end_clean(); }
    header('Content-Type: text/markdown; charset=utf-8');
    header('Content-Disposition: attachment; filename="Linklet-API-' . date('Ymd') . '.md"');
    header('Content-Length: ' . strlen($md));
    header('Cache-Control: no-store');
    echo $md;
    exit;
}

sl_page_head('API 文档');
sl_page_header('docs.php');
?>
<div class="wrap main">
<div class="doc-actions">
    <a class="btn btn-primary" href="<?php echo sl_h(sl_url('docs.php?format=md')); ?>">下载 Markdown 文档</a>
    <a class="btn btn-ghost" href="<?php echo sl_h(sl_url('')); ?>">返回首页</a>
</div>
<div class="card doc">
<?php echo sl_md(sl_api_doc_md()); ?>
</div>
</div>
<?php
sl_page_footer();