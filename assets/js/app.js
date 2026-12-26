/**
 * Servis Takip — Ortak İstemci Yardımcıları
 */
(function (window, document) {
    'use strict';

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') || '' : '';
    }

    function para(n, birim) {
        var val = Number(n);
        if (!Number.isFinite(val)) val = 0;
        var b = (birim && String(birim).trim() !== '') ? String(birim).trim() : '₺';
        try {
            return val.toLocaleString('tr-TR', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            }) + ' ' + b;
        } catch (e) {
            return val.toFixed(2) + ' ' + b;
        }
    }

    /**
     * Kullanıcının yazdığı tutarı çözer (sunucudaki tutar_coz ile aynı kurallar).
     * "2500", "2500,50", "2.500", "2.500,50" geçerlidir; boş/anlaşılmayan girişte null döner.
     */
    function tutarCoz(val) {
        if (typeof val === 'number') return Number.isFinite(val) ? Math.round(val * 100) / 100 : null;
        var s = String(val ?? '').replace(/₺|TL|\s/gi, '');
        if (/^[1-9]\d{0,2}(\.\d{3})+(,\d{1,2})?$/.test(s)) {
            s = s.replace(/\./g, '').replace(',', '.');
        } else if (/^[1-9]\d{0,2}(,\d{3})+(\.\d{1,2})?$/.test(s)) {
            s = s.replace(/,/g, '');
        } else if (/^\d+([.,]\d{1,2})?$/.test(s)) {
            s = s.replace(',', '.');
        } else {
            return null;
        }
        return Math.round(parseFloat(s) * 100) / 100;
    }

    /** Sayıyı tutar giriş kutusunda gösterilecek biçime çevirir: 2500.5 -> "2500,50" */
    function tutarYaz(n) {
        var val = Number(n);
        return (Number.isFinite(val) ? val : 0).toFixed(2).replace('.', ',');
    }

    function tarih(iso) {
        var s = String(iso ?? '').trim();
        if (!s || s.startsWith('0000-00-00')) return '-';
        var m = s.match(/^(\d{4})-(\d{2})-(\d{2})/);
        if (m) return m[3] + '.' + m[2] + '.' + m[1];
        return s;
    }

    function tarihSaat(iso) {
        var s = String(iso ?? '').trim();
        if (!s || s.startsWith('0000-00-00')) return '-';
        var m = s.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);
        if (m) return m[3] + '.' + m[2] + '.' + m[1] + ' ' + m[4] + ':' + m[5];
        return tarih(s);
    }

    function waTel(tel) {
        var d = String(tel ?? '').replace(/\D+/g, '');
        if (!d) return '';
        if (d.startsWith('0090')) d = d.slice(2);
        else if (d.startsWith('0') && d.length === 11) d = '90' + d.slice(1);
        else if (d.length === 10 && d.startsWith('5')) d = '90' + d;
        return (d.length >= 10 && d.length <= 15) ? d : '';
    }

    function initials(name) {
        var parts = String(name ?? '').trim().split(/\s+/).filter(Boolean);
        if (!parts.length) return '?';
        var first = parts[0].charAt(0);
        var last = parts.length > 1 ? parts[parts.length - 1].charAt(0) : '';
        return (first + last).toLocaleUpperCase('tr-TR');
    }

    function toast(mesaj, tur, sure) {
        var wrap = document.getElementById('toastContainer');
        if (!wrap) {
            wrap = document.createElement('div');
            wrap.id = 'toastContainer';
            wrap.className = 'toast-wrap';
            document.body.appendChild(wrap);
        }
        var el = document.createElement('div');
        var cls = tur || 'info';
        el.className = 'toast ' + cls;
        el.setAttribute('role', 'status');
        el.innerHTML = '<span>' + esc(mesaj) + '</span>'
            + '<button type="button" class="toast-close" aria-label="Kapat">&times;</button>';
        var closeBtn = el.querySelector('.toast-close');
        var timer = null;
        function remove() {
            if (timer) clearTimeout(timer);
            if (el.parentNode) el.parentNode.removeChild(el);
        }
        closeBtn.addEventListener('click', remove);
        wrap.appendChild(el);
        timer = setTimeout(remove, sure || 3800);
    }

    async function api(url, opts) {
        opts = opts || {};
        var method = String(opts.method || (opts.body ? 'POST' : 'GET')).toUpperCase();
        var headers = Object.assign({
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }, opts.headers || {});

        if (method !== 'GET' && method !== 'HEAD') {
            var token = csrfToken();
            if (token && !headers['X-CSRF-Token']) {
                headers['X-CSRF-Token'] = token;
            }
        }

        var body = opts.body;
        if (body && typeof body === 'object' && !(body instanceof FormData) && !(body instanceof URLSearchParams)) {
            if (!headers['Content-Type']) {
                headers['Content-Type'] = 'application/json; charset=UTF-8';
            }
            body = JSON.stringify(body);
        }

        var res;
        try {
            res = await fetch(url, {
                method: method,
                headers: headers,
                body: (method === 'GET' || method === 'HEAD') ? undefined : body,
                credentials: 'same-origin'
            });
        } catch (networkErr) {
            var netMsg = 'Sunucuya bağlanılamadı. İnternet bağlantınızı kontrol edin.';
            if (!opts.sessiz) toast(netMsg, 'danger');
            throw new Error(netMsg);
        }

        var text = await res.text();
        var json = null;
        try {
            json = text ? JSON.parse(text) : null;
        } catch (parseErr) {
            json = null;
        }

        if (!res.ok || !json || json.ok === false) {
            var msg = (json && json.mesaj)
                ? json.mesaj
                : (res.status === 401 ? 'Oturum süreniz doldu. Lütfen yeniden giriş yapın.' : 'İşlem tamamlanamadı (Hata: ' + res.status + ').');
            if (!opts.sessiz) toast(msg, 'danger');
            var err = new Error(msg);
            err.status = res.status;
            err.payload = json;
            throw err;
        }

        return json;
    }

    function openOverlay(el) {
        if (!el) return;
        el.classList.add('open');
        el.setAttribute('aria-hidden', 'false');
        document.body.classList.add('no-scroll');
    }

    function closeOverlay(el) {
        if (!el) return;
        el.classList.remove('open');
        el.setAttribute('aria-hidden', 'true');
        if (!document.querySelector('.sheet-backdrop.open, .modal-backdrop.open')) {
            document.body.classList.remove('no-scroll');
        }
    }

    function modalAc(id) {
        openOverlay(typeof id === 'string' ? document.getElementById(id) : id);
    }

    function modalKapat(id) {
        closeOverlay(typeof id === 'string' ? document.getElementById(id) : id);
    }

    function ayFarkEkle(ym, delta) {
        var m = String(ym || '').match(/^(\d{4})-(\d{2})$/);
        if (!m) return ym;
        var y = parseInt(m[1], 10);
        var a = parseInt(m[2], 10) - 1 + delta;
        var d = new Date(y, a, 1);
        return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
    }

    function debounce(fn, ms) {
        var t = null;
        return function () {
            var args = arguments;
            var ctx = this;
            clearTimeout(t);
            t = setTimeout(function () { fn.apply(ctx, args); }, ms || 220);
        };
    }

    function initGlobalUI() {
        // Kullanıcı menüsü
        var btn = document.getElementById('userMenuBtn');
        var dd = document.getElementById('userDropdown');
        if (btn && dd) {
            btn.addEventListener('click', function (e) {
                e.stopPropagation();
                var open = dd.classList.toggle('open');
                btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            });
            document.addEventListener('click', function (e) {
                if (!dd.contains(e.target) && !btn.contains(e.target)) {
                    dd.classList.remove('open');
                    btn.setAttribute('aria-expanded', 'false');
                }
            });
        }

        // Süper Yönetici İşletme Seçici
        var islSel = document.getElementById('globalIsletmeSec');
        if (islSel) {
            var onceki = islSel.value;
            islSel.addEventListener('change', async function () {
                var val = islSel.value;
                islSel.disabled = true;
                try {
                    await api('api/tanimlamalar.php', {
                        method: 'POST',
                        body: {
                            islem: 'isletme_sec',
                            isletme_id: val === '' ? 0 : parseInt(val, 10)
                        }
                    });
                    window.location.reload();
                } catch (err) {
                    islSel.value = onceki;
                    islSel.disabled = false;
                }
            });
        }

        // Backdrop ve kapatma butonları
        document.addEventListener('click', function (e) {
            var closeTarget = e.target.closest('[data-close-overlay]');
            if (closeTarget) {
                var sel = closeTarget.getAttribute('data-close-overlay');
                if (sel) modalKapat(sel);
                else closeOverlay(closeTarget.closest('.sheet-backdrop, .modal-backdrop'));
                return;
            }
            if (e.target.classList && (e.target.classList.contains('sheet-backdrop') || e.target.classList.contains('modal-backdrop'))) {
                closeOverlay(e.target);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                if (dd) dd.classList.remove('open');
                var acik = document.querySelectorAll('.sheet-backdrop.open, .modal-backdrop.open');
                if (acik.length) {
                    closeOverlay(acik[acik.length - 1]);
                }
            }
        });

        // Arama kutusu temizle butonları
        document.querySelectorAll('.search-box').forEach(function (box) {
            var input = box.querySelector('input');
            var clr = box.querySelector('.search-clear');
            if (!input || !clr) return;
            function sync() {
                clr.classList.toggle('visible', input.value.length > 0);
            }
            input.addEventListener('input', sync);
            clr.addEventListener('click', function () {
                input.value = '';
                sync();
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.focus();
            });
            sync();
        });

        // PWA "Uygulamayı İndir" tetikleyicileri
        initPwaInstall();
    }

    var pwaDeferredPrompt = null;

    function pwaStandaloneMi() {
        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
            || window.navigator.standalone === true;
    }

    function pwaModalGuncelle() {
        var directWrap = document.getElementById('pwaDirectWrap');
        var installedBox = document.getElementById('pwaInstalledBox');
        var iosGuide = document.getElementById('pwaIosGuide');
        var androidGuide = document.getElementById('pwaAndroidGuide');
        var desktopGuide = document.getElementById('pwaDesktopGuide');
        var kurulu = pwaStandaloneMi();

        if (installedBox) installedBox.style.display = kurulu ? 'block' : 'none';
        if (directWrap) directWrap.style.display = (!kurulu && pwaDeferredPrompt) ? 'block' : 'none';

        var ua = navigator.userAgent || '';
        var isIos = /iPhone|iPad|iPod/i.test(ua);
        var isAndroid = /Android/i.test(ua);
        if (iosGuide && androidGuide && desktopGuide) {
            if (isIos) {
                iosGuide.style.borderColor = '#F59E0B';
                iosGuide.style.background = '#FFFBEB';
            } else if (isAndroid) {
                androidGuide.style.borderColor = '#0E9F6E';
                androidGuide.style.background = '#F0FDF4';
            } else {
                desktopGuide.style.borderColor = '#13233A';
                desktopGuide.style.background = '#F8FAFD';
            }
        }
    }

    async function uygulamaIndir() {
        var dd = document.getElementById('userDropdown');
        if (dd) dd.classList.remove('open');

        if (pwaStandaloneMi()) {
            toast('Uygulama cihazınızda zaten yüklü.', 'success');
            return;
        }

        if (pwaDeferredPrompt) {
            try {
                pwaDeferredPrompt.prompt();
                var choice = await pwaDeferredPrompt.userChoice;
                if (choice && choice.outcome === 'accepted') {
                    toast('Uygulama ana ekranınıza ekleniyor...', 'success');
                    pwaDeferredPrompt = null;
                    var banner = document.getElementById('pwaInstallBanner');
                    if (banner) banner.style.display = 'none';
                    return;
                }
            } catch (e) {
                // Fallback olarak rehber modalını aç
            }
        }

        pwaModalGuncelle();
        modalAc('uygulamaIndirModal');
    }

    function initPwaInstall() {
        window.addEventListener('beforeinstallprompt', function (e) {
            e.preventDefault();
            pwaDeferredPrompt = e;
            pwaModalGuncelle();
        });

        window.addEventListener('appinstalled', function () {
            pwaDeferredPrompt = null;
            var banner = document.getElementById('pwaInstallBanner');
            if (banner) banner.style.display = 'none';
            modalKapat('uygulamaIndirModal');
            toast('Uygulama başarıyla yüklendi!', 'success');
        });

        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('[data-pwa-install]');
            if (trigger) {
                e.preventDefault();
                uygulamaIndir();
                return;
            }
            var dismiss = e.target.closest('[data-pwa-dismiss]');
            if (dismiss) {
                var banner = document.getElementById('pwaInstallBanner');
                if (banner) banner.style.display = 'none';
                try { localStorage.setItem('servis_pwa_banner_gizle', '1'); } catch (_) {}
            }
        });

        var directBtn = document.getElementById('pwaDirectInstallBtn');
        if (directBtn) {
            directBtn.addEventListener('click', function () {
                if (pwaDeferredPrompt) {
                    modalKapat('uygulamaIndirModal');
                    uygulamaIndir();
                }
            });
        }

        // Ana sayfadaki "Uygulamayı İndir" tanıtım kartını yalnızca tarayıcıdayken ve gizlenmemişse göster
        var banner = document.getElementById('pwaInstallBanner');
        if (banner) {
            var gizli = false;
            try { gizli = localStorage.getItem('servis_pwa_banner_gizle') === '1'; } catch (_) {}
            if (!pwaStandaloneMi() && !gizli) {
                banner.style.display = 'flex';
            }
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGlobalUI);
    } else {
        initGlobalUI();
    }

    window.ServisApp = {
        esc: esc,
        csrfToken: csrfToken,
        para: para,
        tutarCoz: tutarCoz,
        tutarYaz: tutarYaz,
        tarih: tarih,
        tarihSaat: tarihSaat,
        waTel: waTel,
        initials: initials,
        toast: toast,
        api: api,
        modalAc: modalAc,
        modalKapat: modalKapat,
        sheetAc: modalAc,
        sheetKapat: modalKapat,
        ayFarkEkle: ayFarkEkle,
        debounce: debounce,
        uygulamaIndir: uygulamaIndir
    };
})(window, document);

