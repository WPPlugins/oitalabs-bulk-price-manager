/*!
 * oitalabs arayüz kiti (oui) — yönetim ekranı yardımcıları · 1.0.0
 * window.OUI: toast(), confirm(), icon(), setTheme(). Birden fazla oitalabs eklentisi
 * aynı ekranda yüklenirse ilk yüklenen kullanılır (kit yalnızca geriye uyumlu değişir).
 */
(function () {
    'use strict';
    if (window.OUI && window.OUI.version) return;

    var ICONS = {
        check: '<path d="M20 6 9 17l-5-5"/>',
        info: '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
        alert: '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
        ok: '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        error: '<circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>'
    };
    var cfg = window.OUI_CONFIG || {};
    var toastTimer = null;
    var THEME_KEY = 'oui-theme';

    function icon(name, size) {
        var body = (cfg.icons && cfg.icons[name]) || ICONS[name] || '';
        var s = size || 16;
        return '<svg class="oui-i" width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + body + '</svg>';
    }

    function text(value) {
        var span = document.createElement('span');
        span.textContent = value == null ? '' : String(value);
        return span.innerHTML;
    }

    /** Kısa bilgi balonu. type: 'ok' | 'error' | 'info' */
    function toast(message, type) {
        var el = document.getElementById('oui-toast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'oui-toast';
            el.setAttribute('role', 'status');
            el.setAttribute('aria-live', 'polite');
            (document.querySelector('.oui') || document.body).appendChild(el);
        }
        var kind = type === 'success' ? 'ok' : (type || 'info');
        el.className = 'oui-toast is-' + kind;
        el.innerHTML = icon(kind === 'ok' ? 'ok' : (kind === 'error' ? 'error' : 'info'), 18) + '<span>' + text(message) + '</span>';
        el.hidden = false;
        window.clearTimeout(toastTimer);
        toastTimer = window.setTimeout(function () { el.hidden = true; }, kind === 'error' ? 7000 : 4500);
    }

    /** Onay penceresi; Promise<boolean> döner. window.confirm yerine kullanılır. */
    function confirmDialog(opts) {
        opts = opts || {};
        var strings = cfg.strings || {};
        return new Promise(function (resolve) {
            var dlg = document.createElement('dialog');
            dlg.className = 'oui-dialog' + (opts.danger ? ' oui-dialog--danger' : '');
            dlg.innerHTML = '<form method="dialog"><div class="oui-dialog__body"><div class="oui-dialog__icon">' + icon(opts.danger ? 'alert' : 'info', 20) + '</div>' +
                '<h2>' + text(opts.title || strings.confirmTitle || 'Emin misiniz?') + '</h2>' +
                (opts.text ? '<p>' + text(opts.text) + '</p>' : '') + '</div>' +
                '<div class="oui-dialog__foot"><button value="no" class="oui-btn">' + text(opts.cancelText || strings.cancel || 'Vazgeç') + '</button>' +
                '<button value="yes" class="oui-btn ' + (opts.danger ? 'oui-btn--danger' : 'oui-btn--primary') + '">' + text(opts.confirmText || strings.confirm || 'Onayla') + '</button></div></form>';
            var host = document.querySelector('.oui') || document.body;
            host.appendChild(dlg);
            // Düğmeler pencereyi doğrudan kapatır; sayfadaki başka submit dinleyicileri araya giremez.
            dlg.querySelectorAll('button[value]').forEach(function (b) {
                b.type = 'button';
                b.addEventListener('click', function () { dlg.close(b.value); });
            });
            dlg.addEventListener('close', function () {
                var ok = dlg.returnValue === 'yes';
                dlg.remove();
                resolve(ok);
            });
            if (typeof dlg.showModal === 'function') {
                dlg.showModal();
                dlg.querySelector('button[value="yes"]').focus();
            } else {
                dlg.remove();
                resolve(window.confirm((opts.title ? opts.title + '\n\n' : '') + (opts.text || '')));
            }
        });
    }

    function setTheme(theme, animate) {
        var apply = function () {
            document.body.setAttribute('data-oui-theme', theme);
            try { localStorage.setItem(THEME_KEY, theme); } catch (e) {}
            document.querySelectorAll('.oui-theme').forEach(function (b) {
                b.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
            });
        };
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (animate && document.startViewTransition && !reduce) {
            document.startViewTransition(apply);
        } else {
            apply();
        }
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest && event.target.closest('.oui-theme');
        if (!btn) return;
        var current = document.body.getAttribute('data-oui-theme') === 'dark' ? 'dark' : 'light';
        setTheme(current === 'dark' ? 'light' : 'dark', true);
    });

    /* <form data-oui-confirm="Başlık" data-oui-confirm-text="…">: göndermeden önce onay penceresi (geri alınamayan işlemler). */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (!form || !form.hasAttribute || !form.hasAttribute('data-oui-confirm') || form.__ouiOk) return;
        event.preventDefault();
        confirmDialog({ title: form.getAttribute('data-oui-confirm'), text: form.getAttribute('data-oui-confirm-text') || '', confirmText: form.getAttribute('data-oui-confirm-button') || '', danger: true }).then(function (ok) {
            if (!ok) return;
            form.__ouiOk = true;
            form.submit();
        });
    }, true);

    window.OUI = { version: '1.0.0', icon: icon, toast: toast, confirm: confirmDialog, setTheme: setTheme, escape: text };
})();
