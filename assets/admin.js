/* Linklet 后台脚本 - ES3 兼容 */
(function () {
    function win(e) { return window.event ? window.event : e; }
    function stop(e) { e = win(e); if (e) { e.returnValue = false; if (e.preventDefault) { e.preventDefault(); } } return false; }

    function setText(btn, txt) {
        if (!btn) { return; }
        if (!btn.getAttribute('data-old')) { btn.setAttribute('data-old', btn.innerHTML); }
        btn.innerHTML = txt;
        setTimeout(function () { var o = btn.getAttribute('data-old'); if (o) { btn.innerHTML = o; } }, 1600);
    }

    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'absolute';
        ta.style.left = '-9999px';
        ta.style.top = '0';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(ta);
        return ok;
    }

    window.slCopy = function (text, btn) {
        var ok = false;
        text = String(text);
        if (window.clipboardData && window.clipboardData.setData) {
            try { ok = window.clipboardData.setData('Text', text); } catch (e) { ok = false; }
        }
        if (!ok) {
            try { ok = fallbackCopy(text); } catch (e2) { ok = false; }
        }
        if (!ok && navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text);
            ok = true;
        }
        if (!ok) {
            window.prompt('请手动复制（Ctrl+C）：', text);
            return false;
        }
        setText(btn, '已复制');
        return false;
    };

    window.slConfirm = function (msg, form) {
        if (!window.confirm(msg)) { return false; }
        return true;
    };

    window.slSubmitOnce = function (btn) {
        if (!btn) { return true; }
        if (btn.getAttribute('data-submitting') === '1') { return false; }
        btn.setAttribute('data-submitting', '1');
        return true;
    };
})();

