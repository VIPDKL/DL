<?php
if (!defined('SL_ROOT')) { exit; }

function sl_theme_color() {
    $c = sl_store()->getConfig('theme_color', '#165DFF');
    if (!preg_match('/^#[0-9A-Fa-f]{6}$/', $c)) { $c = '#165DFF'; }
    return $c;
}

function sl_site_name() {
    $n = sl_store()->getConfig('site_name', 'Linklet');
    return $n === '' ? 'Linklet' : $n;
}

function sl_brand_mark() {
    $m = sl_store()->getConfig('brand_mark', 'L');
    $m = trim((string)$m);
    if ($m === '') { $m = 'L'; }
    if (sl_strlen($m) > 2) { $m = sl_strim($m, 2, ''); }
    return $m;
}

function sl_admin_link_hidden() {
    return sl_store()->getConfig('hide_admin_link', '1') === '1';
}

function sl_page_visible($page) {
    if ($page === 'docs') { return sl_store()->getConfig('show_docs_page', '1') === '1'; }
    if ($page === 'stats') { return sl_store()->getConfig('show_stats_page', '0') === '1'; }
    if ($page === 'admin') { return !sl_admin_link_hidden(); }
    return true;
}

function sl_contact_email() {
    return trim((string)sl_store()->getConfig('contact_email', '528617363@qq.com'));
}

function sl_contact_position() {
    $p = (string)sl_store()->getConfig('contact_position', 'footer');
    if (!in_array($p, array('footer', 'side', 'both', 'none'), true)) { $p = 'footer'; }
    return $p;
}

function sl_contact_html($place) {
    $pos = sl_contact_position();
    if ($pos === 'none') { return ''; }
    if ($place === 'footer' && $pos !== 'footer' && $pos !== 'both') { return ''; }
    if ($place === 'side' && $pos !== 'side' && $pos !== 'both') { return ''; }
    $mail = sl_contact_email();
    $label = trim((string)sl_store()->getConfig('contact_label', '联系我们'));
    if ($label === '') { $label = '联系我们'; }
    $extra = trim((string)sl_store()->getConfig('contact_extra', ''));
    $html = '<span class="contact-label">' . sl_h($label) . '</span>';
    if ($mail !== '' && sl_valid_email($mail)) {
        $html .= ' <a href="mailto:' . sl_h($mail) . '">' . sl_h($mail) . '</a>';
    } elseif ($mail !== '') {
        $html .= ' <span>' . sl_h($mail) . '</span>';
    }
    if ($extra !== '') { $html .= ' <span class="contact-extra">' . sl_h($extra) . '</span>'; }
    return $html;
}

function sl_page_head($title, $desc = '', $extraHead = '') {
    $siteName = sl_site_name();
    if ($desc === '') { $desc = sl_store()->getConfig('site_desc', 'Simple links, lightly shared.'); }
    $fullTitle = $title === '' ? $siteName : $title . ' - ' . $siteName;
    $color = sl_theme_color();
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">' . "\n";
    echo '<html xmlns="http://www.w3.org/1999/xhtml" lang="zh-CN">' . "\n<head>\n";
    echo '<meta http-equiv="Content-Type" content="text/html; charset=utf-8" />' . "\n";
    echo '<meta name="viewport" content="width=device-width, initial-scale=1.0" />' . "\n";
    echo '<meta http-equiv="X-UA-Compatible" content="IE=edge,chrome=1" />' . "\n";
    echo '<title>' . sl_h($fullTitle) . '</title>' . "\n";
    echo '<meta name="description" content="' . sl_h($desc) . '" />' . "\n";
    echo '<link rel="stylesheet" type="text/css" href="' . sl_h(sl_url('assets/site.css?v=' . SL_VERSION)) . '" />' . "\n";
    echo '<style type="text/css">.brand-mark,.stat-num{color:' . $color . '}.btn-primary{background:' . $color . ';border-color:' . $color . '}.topbar{border-top:3px solid ' . $color . '}.clock-face-ring{border-color:' . $color . '}</style>' . "\n";
    $clockOn = sl_store()->getConfig('clock_enabled', '1') === '1';
    $clockSrc = sl_store()->getConfig('clock_source', 'local') === 'server' ? 'server' : 'local';
    $clockFull = sl_store()->getConfig('clock_fullscreen', '1') === '1' ? 1 : 0;
    echo '<script type="text/javascript">var SL_CLOCK={on:' . ($clockOn ? 1 : 0) . ',src:"' . $clockSrc . '",full:' . $clockFull . ',api:"' . sl_h(sl_url('api.php')) . '",server:' . (int)time() . ',tz:"' . sl_h((string)sl_store()->getConfig('timezone', 'Asia/Shanghai')) . '"};</script>' . "\n";
    echo '<script type="text/javascript" src="' . sl_h(sl_url('assets/site.js?v=' . SL_VERSION)) . '"></script>' . "\n";
    $customCss = (string)sl_store()->getConfig('custom_css', '');
    if (trim($customCss) !== '') { echo '<style type="text/css">' . $customCss . '</style>' . "\n"; }
    $customHead = (string)sl_store()->getConfig('custom_head', '');
    if (trim($customHead) !== '') { echo $customHead . "\n"; }
    echo $extraHead;
    echo '</head>' . "\n<body>\n";
}

function sl_page_header($active = '') {
    $siteName = sl_site_name();
    echo '<div class="topbar"><div class="wrap topbar-inner">';
    echo '<div class="brand"><a href="' . sl_h(sl_url('')) . '" class="brand-link"><span class="brand-mark">' . sl_h(sl_brand_mark()) . '</span><span class="brand-text">' . sl_h($siteName) . '</span></a>';
    if (sl_store()->getConfig('clock_enabled', '1') === '1') {
        echo '<span class="brand-clock" id="slClock" title="双击全屏看时间">--:--:--</span>';
    }
    echo '</div>';
    echo '<div class="nav">';
    $items = array('' => '首页');
    if (sl_page_visible('docs')) { $items['docs.php'] = 'API 文档'; }
    if (sl_page_visible('stats')) { $items['stats.php'] = '数据统计'; }
    foreach ($items as $k => $label) {
        $cls = ($active === $k) ? ' class="on"' : '';
        echo '<a href="' . sl_h(sl_url($k)) . '"' . $cls . '>' . sl_h($label) . '</a>';
    }
    if (sl_page_visible('admin')) { echo '<a href="' . sl_h(sl_admin_url()) . '" class="nav-admin">管理后台</a>'; }
    echo '</div><div class="clear"></div></div></div>';
    $side = sl_contact_html('side');
    if ($side !== '') { echo '<div class="contact-side">' . $side . '</div>'; }
}

function sl_page_footer() {
    $siteName = sl_site_name();
    $footer = sl_store()->getConfig('footer_text', '');
    $icp = sl_store()->getConfig('icp', '');
    echo '<div class="footer"><div class="wrap">';
    echo '<div class="footer-main"><span>&copy; ' . date('Y') . ' ' . sl_h($siteName) . '</span>';
    echo '<span class="footer-links">';
    $links = array();
    if (sl_page_visible('docs')) { $links[] = '<a href="' . sl_h(sl_url('docs.php')) . '">API 文档</a>'; }
    if (sl_page_visible('stats')) { $links[] = '<a href="' . sl_h(sl_url('stats.php')) . '">数据统计</a>'; }
    if (sl_page_visible('admin')) { $links[] = '<a href="' . sl_h(sl_admin_url()) . '">管理后台</a>'; }
    echo implode(' | ', $links);
    echo '</span><div class="clear"></div></div>';
    $contact = sl_contact_html('footer');
    if ($contact !== '') { echo '<div class="footer-text footer-contact">' . $contact . '</div>'; }
    if ($footer !== '') { echo '<div class="footer-text">' . sl_h($footer) . '</div>'; }
    if ($icp !== '') { echo '<div class="footer-text">' . sl_h($icp) . '</div>'; }
    $customFooter = (string)sl_store()->getConfig('custom_footer', '');
    if (trim($customFooter) !== '') { echo '<div class="footer-text">' . $customFooter . '</div>'; }
    echo '<div class="footer-text muted powered">Powered by Linklet</div>';
    echo '<div class="footer-text muted tagline">Simple links, lightly shared.</div>';
    echo '</div></div>' . "\n";
    if (sl_store()->getConfig('clock_enabled', '1') === '1' && sl_store()->getConfig('clock_fullscreen', '1') === '1') {
        echo '<div class="clock-overlay" id="slClockOverlay"><div class="clock-inner">';
        echo '<a href="#" class="clock-close" id="slClockClose">关闭 ×</a>';
        echo '<div class="clock-face-wrap"><canvas id="slClockFace" width="320" height="320" class="clock-face"></canvas>';
        echo '<div class="clock-face-fallback" id="slClockFallback"></div></div>';
        echo '<div class="clock-digital" id="slClockBig">--:--:--</div>';
        echo '<div class="clock-date" id="slClockDate"></div>';
        echo '<div class="clock-tip">双击时间进入 · 点击任意处或按 ESC 退出</div>';
        echo '</div></div>' . "\n";
    }
    echo '</body>' . "\n" . '</html>';
}

function sl_alert($type, $msg) {
    $cls = $type === 'ok' ? 'alert-ok' : ($type === 'warn' ? 'alert-warn' : 'alert-err');
    echo '<div class="alert ' . $cls . '">' . $msg . '</div>';
}

function sl_error_page($title, $message) {
    sl_status_header(404);
    sl_page_head($title);
    sl_page_header('');
    echo '<div class="wrap main"><div class="card center-card"><div class="empty-icon">404</div><h2>' . sl_h($title) . '</h2><p class="muted">' . sl_h($message) . '</p><p><a class="btn btn-primary" href="' . sl_h(sl_url('')) . '">返回首页</a></p></div></div>';
    sl_page_footer();
}