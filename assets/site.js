/* Linklet 前台脚本 - ES3 兼容（IE7+） */
(function () {
    function addEvent(el, type, fn) {
        if (!el) { return; }
        if (el.addEventListener) { el.addEventListener(type, fn, false); }
        else if (el.attachEvent) { el.attachEvent('on' + type, fn); }
        else { el['on' + type] = fn; }
    }

    function byId(id) {
        if (!id) { return null; }
        if (document.getElementById) { return document.getElementById(id); }
        if (document.all) { return document.all[id]; }
        return null;
    }

    function hasClass(el, cls) {
        return (' ' + el.className + ' ').indexOf(' ' + cls + ' ') > -1;
    }

    function toggleAdv() {
        var box = byId('advBox');
        var link = byId('advToggle');
        if (!box || !link) { return; }
        var hidden = box.style.display === 'none';
        box.style.display = hidden ? 'block' : 'none';
        link.innerHTML = hidden ? '收起高级选项' : '展开高级选项';
        return false;
    }

    function selectText(el) {
        if (!el) { return; }
        if (el.select) {
            el.select();
        } else if (window.getSelection && document.createRange) {
            var range = document.createRange();
            range.selectNodeContents(el);
            var sel = window.getSelection();
            sel.removeAllRanges();
            sel.addRange(range);
        }
    }

    function copyText(text, tipEl) {
        var ok = false;
        try {
            if (window.clipboardData && window.clipboardData.setData) {
                ok = window.clipboardData.setData('Text', text);
            } else if (document.body && document.body.createTextRange) {
                var range = document.body.createTextRange();
                var temp = document.createElement('textarea');
                temp.value = text;
                document.body.appendChild(temp);
                range.moveToElementText(temp);
                range.select();
                ok = document.execCommand('copy');
                document.body.removeChild(temp);
            } else if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text);
                ok = true;
            }
        } catch (e) { ok = false; }
        if (!ok && tipEl) {
            var input = byId('shortUrlText');
            if (input) { selectText(input); }
            if (tipEl) { tipEl.innerHTML = '已选中，请按 Ctrl+C 复制'; }
            return false;
        }
        if (tipEl) {
            tipEl.innerHTML = '已复制到剪贴板';
            setTimeout(function () { tipEl.innerHTML = ''; }, 3000);
        }
        return false;
    }

    function bindCopy() {
        var btn = byId('copyBtn');
        if (!btn) { return; }
        addEvent(btn, 'click', function () {
            var text = '';
            var input = byId('shortUrlText');
            if (input) { text = input.value || input.innerHTML; }
            var tip = byId('copyTip');
            copyText(text, tip);
            return false;
        });
    }

    function bindAdv() {
        var link = byId('advToggle');
        if (!link) { return; }
        addEvent(link, 'click', function () { return toggleAdv(); });
        var box = byId('advBox');
        if (box) { box.style.display = 'none'; }
    }

    function bindForm() {
        var form = byId('createForm');
        if (!form) { return; }
        addEvent(form, 'submit', function () {
            var url = byId('longUrl');
            if (url && url.value) {
                var v = url.value.replace(/^\s+|\s+$/g, '');
                if (!/^https?:\/\//i.test(v)) {
                    alert('链接必须以 http:// 或 https:// 开头');
                    url.focus();
                    return false;
                }
            }
            var btn = byId('createBtn');
            if (btn) {
                btn.disabled = true;
                btn.innerHTML = '生成中...';
            }
            return true;
        });
    }

    /* ---------------- 时钟 ---------------- */
    var clockOffset = 0;
    var clockTimer = null;
    var faceTimer = null;

    function pad2(n) { return n < 10 ? '0' + n : '' + n; }

    function nowDate() {
        return new Date(new Date().getTime() + clockOffset);
    }

    function weekName(d) {
        var names = ['星期日', '星期一', '星期二', '星期三', '星期四', '星期五', '星期六'];
        return names[d.getDay()];
    }

    function syncServerTime() {
        if (!window.SL_CLOCK || SL_CLOCK.src !== 'server') { return; }
        var xhr = null;
        try {
            if (window.XMLHttpRequest) { xhr = new XMLHttpRequest(); }
            else if (window.ActiveXObject) { xhr = new ActiveXObject('Microsoft.XMLHTTP'); }
        } catch (e) { xhr = null; }
        if (!xhr) { return; }
        var sent = new Date().getTime();
        try {
            xhr.open('POST', SL_CLOCK.api, true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onreadystatechange = function () {
                if (xhr.readyState !== 4) { return; }
                if (xhr.status !== 200) { return; }
                var data = null;
                try { data = eval('(' + xhr.responseText + ')'); } catch (e2) { data = null; }
                if (!data || !data.timestamp) { return; }
                var rtt = new Date().getTime() - sent;
                clockOffset = (data.timestamp * 1000 + Math.floor(rtt / 2)) - new Date().getTime();
            };
            xhr.send('action=time');
        } catch (e3) { }
    }

    function drawFace(d) {
        var cv = byId('slClockFace');
        if (!cv || !cv.getContext) { return false; }
        var ctx = cv.getContext('2d');
        if (!ctx) { return false; }
        var w = cv.width, h = cv.height;
        var cx = w / 2, cy = h / 2, r = Math.min(w, h) / 2 - 10;
        ctx.clearRect(0, 0, w, h);

        ctx.beginPath();
        ctx.arc(cx, cy, r, 0, Math.PI * 2, false);
        ctx.fillStyle = '#ffffff';
        ctx.fill();
        ctx.lineWidth = 4;
        ctx.strokeStyle = '#165DFF';
        ctx.stroke();

        var i, ang, x1, y1, x2, y2;
        for (i = 0; i < 60; i++) {
            ang = (i * Math.PI) / 30;
            var big = (i % 5 === 0);
            var inner = big ? r - 16 : r - 8;
            x1 = cx + Math.sin(ang) * inner;
            y1 = cy - Math.cos(ang) * inner;
            x2 = cx + Math.sin(ang) * (r - 3);
            y2 = cy - Math.cos(ang) * (r - 3);
            ctx.beginPath();
            ctx.lineWidth = big ? 3 : 1;
            ctx.strokeStyle = big ? '#1f2d3d' : '#9aa7b8';
            ctx.moveTo(x1, y1);
            ctx.lineTo(x2, y2);
            ctx.stroke();
        }

        ctx.fillStyle = '#1f2d3d';
        ctx.font = 'bold 20px Arial';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        for (i = 1; i <= 12; i++) {
            ang = (i * Math.PI) / 6;
            ctx.fillText('' + i, cx + Math.sin(ang) * (r - 36), cy - Math.cos(ang) * (r - 36));
        }

        var sec = d.getSeconds();
        var min = d.getMinutes() + sec / 60;
        var hr = (d.getHours() % 12) + min / 60;

        function hand(angle, len, width, color) {
            ctx.beginPath();
            ctx.lineWidth = width;
            ctx.strokeStyle = color;
            ctx.lineCap = 'round';
            ctx.moveTo(cx, cy);
            ctx.lineTo(cx + Math.sin(angle) * len, cy - Math.cos(angle) * len);
            ctx.stroke();
        }
        hand((hr * Math.PI) / 6, r * 0.5, 7, '#1f2d3d');
        hand((min * Math.PI) / 30, r * 0.72, 5, '#33475b');
        hand((sec * Math.PI) / 30, r * 0.82, 2, '#e34d59');

        ctx.beginPath();
        ctx.arc(cx, cy, 6, 0, Math.PI * 2, false);
        ctx.fillStyle = '#e34d59';
        ctx.fill();
        return true;
    }

    function renderClock() {
        var d = nowDate();
        var t = pad2(d.getHours()) + ':' + pad2(d.getMinutes()) + ':' + pad2(d.getSeconds());
        var el = byId('slClock');
        if (el) { el.innerHTML = t; }
        var overlay = byId('slClockOverlay');
        if (overlay && overlay.style.display === 'block') {
            var big = byId('slClockBig');
            if (big) { big.innerHTML = t; }
            var dt = byId('slClockDate');
            if (dt) { dt.innerHTML = d.getFullYear() + ' 年 ' + (d.getMonth() + 1) + ' 月 ' + d.getDate() + ' 日 · ' + weekName(d); }
            var ok = drawFace(d);
            var cv = byId('slClockFace');
            var fb = byId('slClockFallback');
            if (cv) { cv.style.display = ok ? 'block' : 'none'; }
            if (fb) {
                fb.style.display = ok ? 'none' : 'block';
                if (!ok) { fb.innerHTML = t; }
            }
        }
    }

    function openClock() {
        var overlay = byId('slClockOverlay');
        if (!overlay) { return false; }
        overlay.style.display = 'block';
        if (document.body) { document.body.style.overflow = 'hidden'; }
        renderClock();
        return false;
    }

    function closeClock() {
        var overlay = byId('slClockOverlay');
        if (!overlay) { return false; }
        overlay.style.display = 'none';
        if (document.body) { document.body.style.overflow = ''; }
        return false;
    }

    function bindClock() {
        if (!window.SL_CLOCK || !SL_CLOCK.on) { return; }
        syncServerTime();
        renderClock();
        clockTimer = setInterval(renderClock, 1000);
        if (SL_CLOCK.src === 'server') { setInterval(syncServerTime, 600000); }
        if (!SL_CLOCK.full) { return; }
        var el = byId('slClock');
        if (el) {
            addEvent(el, 'dblclick', function () { return openClock(); });
            addEvent(el, 'click', function () {
                var last = el.getAttribute('data-lastclick') || 0;
                var now = new Date().getTime();
                el.setAttribute('data-lastclick', now);
                if (now - last < 400) { return openClock(); }
                return true;
            });
        }
        var overlay = byId('slClockOverlay');
        if (overlay) {
            overlay.style.display = 'none';
            addEvent(overlay, 'click', function () { return closeClock(); });
        }
        var closeBtn = byId('slClockClose');
        if (closeBtn) { addEvent(closeBtn, 'click', function () { return closeClock(); }); }
        addEvent(document, 'keydown', function (e) {
            var ev = e || window.event;
            var key = ev.keyCode || ev.which;
            if (key === 27) { closeClock(); }
        });
    }

    function init() {
        bindAdv();
        bindCopy();
        bindForm();
        bindClock();
    }

    if (document.addEventListener) {
        document.addEventListener('DOMContentLoaded', init, false);
    } else {
        addEvent(window, 'load', init);
    }
})();
