/**
 * Servis Takip — High-DPI HTML5 Canvas WhatsApp Görsel Üretici
 * 1080px genişlikte kristal netliğinde PNG dekont, borç kartı ve alacak raporları üretir.
 * Mobil Web Share API (navigator.share({ files })) + PNG indirme + wa.me metin desteği.
 */
(function (window, document) {
    'use strict';

    var W = 1080;
    var PAD = 54;
    var CARD_X = PAD;
    var CARD_W = W - PAD * 2;
    var FONT_STACK = "'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, system-ui, sans-serif";

    var C = {
        bg: '#EEF2F8',
        white: '#FFFFFF',
        soft: '#F6F8FC',
        navy: '#13233A',
        navy2: '#1D3557',
        amber: '#F59E0B',
        amberSoft: '#FEF3C7',
        amberText: '#92400E',
        emerald: '#0E9F6E',
        emeraldSoft: '#E6F7F1',
        emeraldBorder: '#86EFAC',
        emeraldDark: '#065F46',
        danger: '#DC2626',
        dangerSoft: '#FEECEC',
        dangerBorder: '#FCA5A5',
        dangerDark: '#991B1B',
        text: '#13233A',
        text2: '#33455E',
        muted: '#5B6B82',
        border: '#DFE7F1',
        stripe: '#F8FAFD'
    };

    var cachedLogo = null;
    var logoPromise = null;
    var currentShareState = {
        blob: null,
        url: null,
        fileName: 'servis-paylas.png',
        title: 'Servis Takip',
        text: '',
        tel: ''
    };

    function fmtPara(n, birim) {
        if (window.ServisApp && window.ServisApp.para) {
            return window.ServisApp.para(n, birim);
        }
        var v = Number(n) || 0;
        return v.toFixed(2) + ' ' + (birim || '₺');
    }

    function fmtTarih(iso) {
        if (window.ServisApp && window.ServisApp.tarih) {
            return window.ServisApp.tarih(iso);
        }
        return String(iso || '-');
    }

    function cleanTel(t) {
        if (window.ServisApp && window.ServisApp.waTel) {
            return window.ServisApp.waTel(t);
        }
        return String(t || '').replace(/\D+/g, '');
    }

    function slug(s) {
        return String(s || 'rapor')
            .replace(/ç/gi, 'c').replace(/ğ/gi, 'g').replace(/ı/gi, 'i')
            .replace(/İ/g, 'i').replace(/ö/gi, 'o').replace(/ş/gi, 's').replace(/ü/gi, 'u')
            .replace(/[^a-zA-Z0-9]+/g, '-').replace(/^-+|-+$/g, '').toLowerCase() || 'belge';
    }

    function font(size, weight) {
        return (weight || 500) + ' ' + size + 'px ' + FONT_STACK;
    }

    function loadLogo() {
        if (cachedLogo) return Promise.resolve(cachedLogo);
        if (logoPromise) return logoPromise;
        logoPromise = new Promise(function (resolve) {
            var img = new Image();
            img.crossOrigin = 'anonymous';
            var timer = setTimeout(function () { resolve(null); }, 1800);
            img.onload = function () {
                clearTimeout(timer);
                cachedLogo = img;
                resolve(img);
            };
            img.onerror = function () {
                clearTimeout(timer);
                resolve(null);
            };
            img.src = 'assets/icons/logo.png';
        });
        return logoPromise;
    }

    async function readyAssets() {
        var jobs = [loadLogo()];
        if (document.fonts && document.fonts.ready) {
            jobs.push(Promise.race([
                document.fonts.ready.catch(function () { return null; }),
                new Promise(function (res) { setTimeout(res, 900); })
            ]));
        }
        var results = await Promise.all(jobs);
        return results[0] || null;
    }

    function roundRect(ctx, x, y, w, h, r) {
        var rad = Math.min(r, w / 2, h / 2);
        ctx.beginPath();
        ctx.moveTo(x + rad, y);
        ctx.arcTo(x + w, y, x + w, y + h, rad);
        ctx.arcTo(x + w, y + h, x, y + h, rad);
        ctx.arcTo(x, y + h, x, y, rad);
        ctx.arcTo(x, y, x + w, y, rad);
        ctx.closePath();
    }

    function fillRound(ctx, x, y, w, h, r, fill, stroke, lineW) {
        roundRect(ctx, x, y, w, h, r);
        if (fill) {
            ctx.fillStyle = fill;
            ctx.fill();
        }
        if (stroke) {
            ctx.strokeStyle = stroke;
            ctx.lineWidth = lineW || 2;
            ctx.stroke();
        }
    }

    function wrapText(ctx, text, maxWidth, maxLines) {
        var rawLines = String(text || '').split('\n');
        var out = [];
        for (var r = 0; r < rawLines.length; r++) {
            var words = rawLines[r].trim().split(/\s+/).filter(Boolean);
            if (!words.length) {
                out.push('');
                continue;
            }
            var line = words[0];
            for (var i = 1; i < words.length; i++) {
                var test = line + ' ' + words[i];
                if (ctx.measureText(test).width <= maxWidth) {
                    line = test;
                } else {
                    out.push(line);
                    line = words[i];
                }
            }
            out.push(line);
        }
        if (maxLines && out.length > maxLines) {
            out = out.slice(0, maxLines);
            var last = out[maxLines - 1];
            while (last.length > 3 && ctx.measureText(last + '…').width > maxWidth) {
                last = last.slice(0, -1);
            }
            out[maxLines - 1] = last + '…';
        }
        return out;
    }

    function fitText(ctx, text, maxWidth) {
        var s = String(text || '');
        if (ctx.measureText(s).width <= maxWidth) return s;
        while (s.length > 3 && ctx.measureText(s + '…').width > maxWidth) {
            s = s.slice(0, -1);
        }
        return s + '…';
    }

    function drawBadge(ctx, text, x, y, bg, color, alignRight) {
        ctx.save();
        ctx.font = font(21, 700);
        var tw = ctx.measureText(text).width;
        var bw = tw + 26;
        var bh = 38;
        var bx = alignRight ? x - bw : x;
        fillRound(ctx, bx, y, bw, bh, 19, bg);
        ctx.fillStyle = color;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(text, bx + bw / 2, y + bh / 2 + 1);
        ctx.restore();
        return bw;
    }

    function drawHeader(ctx, logo, title, subtitle, badgeText, rightTop, rightBottom) {
        var headerH = 228;
        var grad = ctx.createLinearGradient(0, 0, W, headerH);
        grad.addColorStop(0, '#13233A');
        grad.addColorStop(0.62, '#1D3557');
        grad.addColorStop(1, '#26456F');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, W, headerH);

        // Yumuşak amber dekoratif daire
        var glow = ctx.createRadialGradient(W - 90, 40, 10, W - 90, 40, 260);
        glow.addColorStop(0, 'rgba(245, 158, 11, 0.28)');
        glow.addColorStop(1, 'rgba(245, 158, 11, 0)');
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, W, headerH);

        // Alt amber şerit
        ctx.fillStyle = C.amber;
        ctx.fillRect(0, headerH - 9, W, 9);

        var textX = PAD;
        if (logo) {
            ctx.save();
            roundRect(ctx, PAD, 54, 112, 112, 26);
            ctx.clip();
            ctx.drawImage(logo, PAD, 54, 112, 112);
            ctx.restore();
            roundRect(ctx, PAD, 54, 112, 112, 26);
            ctx.strokeStyle = 'rgba(255,255,255,0.22)';
            ctx.lineWidth = 3;
            ctx.stroke();
            textX = PAD + 136;
        }

        // Üst etiket
        if (badgeText) {
            ctx.font = font(21, 800);
            ctx.fillStyle = '#FDE68A';
            ctx.textAlign = 'left';
            ctx.textBaseline = 'top';
            ctx.fillText(badgeText.toLocaleUpperCase('tr-TR'), textX, 54);
        }

        // İşletme adı
        ctx.font = font(40, 800);
        ctx.fillStyle = '#FFFFFF';
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        var titleMaxW = rightTop ? (W - textX - PAD - 280) : (W - textX - PAD);
        var titleLines = wrapText(ctx, title || 'Servis Takip', Math.max(260, titleMaxW), 2);
        titleLines.forEach(function (ln, idx) {
            ctx.fillText(ln, textX, 88 + idx * 46);
        });

        if (subtitle) {
            ctx.font = font(23, 600);
            ctx.fillStyle = 'rgba(255,255,255,0.80)';
            ctx.fillText(fitText(ctx, subtitle, Math.max(260, titleMaxW)), textX, 88 + titleLines.length * 46 + 4);
        }

        if (rightTop || rightBottom) {
            fillRound(ctx, W - PAD - 266, 54, 266, 112, 18, 'rgba(255,255,255,0.11)', 'rgba(255,255,255,0.20)', 2);
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            if (rightTop) {
                ctx.font = font(20, 700);
                ctx.fillStyle = '#FCD34D';
                ctx.fillText(fitText(ctx, rightTop, 236), W - PAD - 133, 74);
            }
            if (rightBottom) {
                ctx.font = font(25, 800);
                ctx.fillStyle = '#FFFFFF';
                ctx.fillText(fitText(ctx, rightBottom, 240), W - PAD - 133, 112);
            }
        }

        return headerH;
    }

    function drawIbanBox(ctx, y, banka, iban, yetkili, telefon) {
        if (!iban && !banka && !telefon) return y;
        var hasContact = Boolean(yetkili || telefon);
        var h = hasContact ? 156 : 118;
        fillRound(ctx, CARD_X, y, CARD_W, h, 20, '#F8FAFD', C.border, 2);

        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = font(19, 800);
        ctx.fillStyle = C.muted;
        ctx.fillText('ÖDEME & BANKA BİLGİLERİ', CARD_X + 28, y + 20);

        if (banka || iban) {
            ctx.font = font(24, 800);
            ctx.fillStyle = C.navy;
            var ibanLine = (banka ? banka + '  ·  ' : '') + (iban || '');
            ctx.fillText(fitText(ctx, ibanLine, CARD_W - 56), CARD_X + 28, y + 54);
        }

        if (hasContact) {
            ctx.font = font(22, 600);
            ctx.fillStyle = C.text2;
            var cLine = [yetkili ? 'Yetkili: ' + yetkili : '', telefon ? 'Tel: ' + telefon : ''].filter(Boolean).join('   ·   ');
            ctx.fillText(fitText(ctx, cLine, CARD_W - 56), CARD_X + 28, y + 100);
        }

        return y + h + 26;
    }

    function drawFooter(ctx, y, note, dateText) {
        if (note) {
            ctx.font = font(23, 600);
            ctx.fillStyle = C.text2;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'top';
            var nLines = wrapText(ctx, note, CARD_W - 40, 3);
            nLines.forEach(function (ln, i) {
                ctx.fillText(ln, W / 2, y + i * 32);
            });
            y += nLines.length * 32 + 24;
        }

        ctx.strokeStyle = '#D5DFEB';
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(CARD_X, y);
        ctx.lineTo(CARD_X + CARD_W, y);
        ctx.stroke();

        ctx.font = font(20, 600);
        ctx.fillStyle = C.muted;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.fillText('servis.scai.tr · Okul Servisi Öğrenci Takip Sistemi', CARD_X, y + 20);
        ctx.textAlign = 'right';
        ctx.fillText(dateText || ('Tarih: ' + new Date().toLocaleDateString('tr-TR')), CARD_X + CARD_W, y + 20);

        return y + 72;
    }

    function drawWatermark(ctx, totalH, text) {
        ctx.save();
        ctx.translate(W / 2, totalH / 2);
        ctx.rotate(-0.34);
        ctx.font = font(118, 900);
        ctx.fillStyle = 'rgba(220, 38, 38, 0.14)';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(text, 0, 0);
        ctx.restore();
    }

    function makeCanvas(height) {
        var canvas = document.createElement('canvas');
        canvas.width = W;
        canvas.height = Math.max(760, Math.ceil(height));
        var ctx = canvas.getContext('2d');
        ctx.fillStyle = C.bg;
        ctx.fillRect(0, 0, W, canvas.height);
        return { canvas: canvas, ctx: ctx };
    }

    function canvasToBlob(canvas) {
        return new Promise(function (resolve, reject) {
            canvas.toBlob(function (blob) {
                if (blob) resolve(blob);
                else reject(new Error('PNG görsel oluşturulamadı.'));
            }, 'image/png', 1.0);
        });
    }

    /* ----------------------------------------------------------------------
       1) ÖDEME MAKBUZU / DEKONT
       ---------------------------------------------------------------------- */
    function renderDekont(m, logo, dryRun, totalHeight) {
        var isl = m.isletme || {};
        var ogr = m.ogrenci || {};
        var birim = m.para_birimi || isl.para_birimi || '₺';
        var kalemler = Array.isArray(m.kalemler) ? m.kalemler : [];
        var iptal = Number(m.iptal) === 1;

        var pack = makeCanvas(dryRun ? 3200 : totalHeight);
        var ctx = pack.ctx;
        var y = drawHeader(
            ctx,
            logo,
            isl.dekont_baslik || isl.ad || 'Servis Takip',
            iptal ? 'İPTAL EDİLMİŞ MAKBUZ' : 'Resmî Ödeme Makbuzu / Tahsilat Dekontu',
            iptal ? 'İPTAL EDİLDİ' : 'ÖDEME MAKBUZU',
            'MAKBUZ NO',
            m.makbuz_no || '-'
        );
        y += 34;

        if (iptal) {
            fillRound(ctx, CARD_X, y, CARD_W, 88, 16, C.dangerSoft, C.dangerBorder, 2);
            ctx.font = font(26, 800);
            ctx.fillStyle = C.dangerDark;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText('BU MAKBUZ İPTAL EDİLMİŞTİR' + (m.iptal_nedeni ? ' — ' + fitText(ctx, m.iptal_nedeni, 460) : ''), W / 2, y + 44);
            y += 112;
        }

        // Öğrenci & Veli Bilgi Kartı
        var infoH = 228;
        fillRound(ctx, CARD_X, y, CARD_W, infoH, 22, C.white, C.border, 2);

        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = font(19, 800);
        ctx.fillStyle = C.muted;
        ctx.fillText('ÖĞRENCİ BİLGİLERİ', CARD_X + 30, y + 26);
        ctx.fillText('ÖDEME BİLGİLERİ', CARD_X + 540, y + 26);

        ctx.strokeStyle = C.border;
        ctx.lineWidth = 2;
        ctx.beginPath();
        ctx.moveTo(CARD_X + 512, y + 26);
        ctx.lineTo(CARD_X + 512, y + infoH - 26);
        ctx.stroke();

        ctx.font = font(30, 800);
        ctx.fillStyle = C.navy;
        ctx.fillText(fitText(ctx, ogr.ad_soyad || '-', 456), CARD_X + 30, y + 60);

        ctx.font = font(22, 600);
        ctx.fillStyle = C.text2;
        ctx.fillText(fitText(ctx, 'Veli: ' + (ogr.veli_ad_soyad || '-'), 456), CARD_X + 30, y + 106);
        ctx.fillText(fitText(ctx, 'Tel: ' + (ogr.veli_telefon || ogr.telefon || '-'), 456), CARD_X + 30, y + 142);
        var altMeta = [ogr.okul_adi, ogr.guzergah_adi].filter(Boolean).join(' · ');
        if (altMeta) {
            ctx.font = font(20, 600);
            ctx.fillStyle = C.muted;
            ctx.fillText(fitText(ctx, altMeta, 456), CARD_X + 30, y + 178);
        }

        ctx.font = font(23, 700);
        ctx.fillStyle = C.navy;
        ctx.fillText('Tarih: ' + (m.odeme_tarihi_tr || fmtTarih(m.odeme_tarihi)), CARD_X + 540, y + 64);
        ctx.fillText('Yöntem: ' + (m.odeme_yontemi_ad || 'Belirtilmemiş'), CARD_X + 540, y + 106);
        if (m.olusturan_ad) {
            ctx.font = font(20, 600);
            ctx.fillStyle = C.muted;
            ctx.fillText(fitText(ctx, 'Tahsil Eden: ' + m.olusturan_ad, 405), CARD_X + 540, y + 148);
        }
        if (m.aciklama) {
            ctx.font = font(19, 600);
            ctx.fillStyle = C.text2;
            ctx.fillText(fitText(ctx, 'Not: ' + m.aciklama, 405), CARD_X + 540, y + 180);
        }
        y += infoH + 26;

        // Ödenen Aylar Tablosu
        var rowH = 68;
        var tableHeaderH = 60;
        var shownRows = kalemler.length ? kalemler : [{ ay_adi: m.aylar_ozet || 'Servis Ücreti', tutar: m.toplam_tutar, borc_kalan: 0 }];
        var tableH = 74 + tableHeaderH + shownRows.length * rowH + 14;
        fillRound(ctx, CARD_X, y, CARD_W, tableH, 22, C.white, C.border, 2);

        ctx.font = font(22, 800);
        ctx.fillStyle = C.navy;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.fillText('ÖDEME YAPILAN AYLAR', CARD_X + 30, y + 26);

        var ty = y + 74;
        ctx.fillStyle = C.soft;
        ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, tableHeaderH);
        ctx.font = font(20, 800);
        ctx.fillStyle = C.muted;
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';
        ctx.fillText('DÖNEM AY', CARD_X + 30, ty + tableHeaderH / 2);
        ctx.textAlign = 'right';
        ctx.fillText('AY KALAN', CARD_X + CARD_W - 260, ty + tableHeaderH / 2);
        ctx.fillText('ÖDENEN TUTAR', CARD_X + CARD_W - 30, ty + tableHeaderH / 2);

        ty += tableHeaderH;
        shownRows.forEach(function (k, idx) {
            if (idx % 2 === 1) {
                ctx.fillStyle = C.stripe;
                ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, rowH);
            }
            ctx.strokeStyle = C.border;
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.moveTo(CARD_X + 24, ty);
            ctx.lineTo(CARD_X + CARD_W - 24, ty);
            ctx.stroke();

            ctx.textBaseline = 'middle';
            ctx.textAlign = 'left';
            ctx.font = font(24, 700);
            ctx.fillStyle = C.navy;
            ctx.fillText(fitText(ctx, k.ay_adi || k.donem_ay || '-', 420), CARD_X + 30, ty + rowH / 2);

            ctx.textAlign = 'right';
            ctx.font = font(22, 600);
            var ayKalan = Number(k.borc_kalan || 0);
            ctx.fillStyle = ayKalan > 0 ? C.amberText : C.emerald;
            ctx.fillText(ayKalan > 0 ? fmtPara(ayKalan, birim) : 'Kapandı', CARD_X + CARD_W - 260, ty + rowH / 2);

            ctx.font = font(25, 800);
            ctx.fillStyle = C.emeraldDark;
            ctx.fillText(fmtPara(k.tutar, birim), CARD_X + CARD_W - 30, ty + rowH / 2);

            ty += rowH;
        });

        y += tableH + 28;

        // Büyük Yeşil Toplam Ödenen Kutusu + Kalan Borç
        var boxGap = 20;
        var bigW = Math.round(CARD_W * 0.58);
        var smW = CARD_W - bigW - boxGap;
        var sumH = 152;

        fillRound(
            ctx, CARD_X, y, bigW, sumH, 22,
            iptal ? C.dangerSoft : C.emeraldSoft,
            iptal ? C.dangerBorder : C.emeraldBorder,
            3
        );
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = font(21, 800);
        ctx.fillStyle = iptal ? C.dangerDark : C.emeraldDark;
        ctx.fillText(iptal ? 'İPTAL EDİLEN TUTAR' : 'TOPLAM ÖDENEN TUTAR', CARD_X + 30, y + 28);
        ctx.font = font(48, 800);
        ctx.fillText(fmtPara(m.toplam_tutar, birim), CARD_X + 30, y + 66);

        var kalan = Number(m.ogrenci_kalan_borc || 0);
        fillRound(
            ctx, CARD_X + bigW + boxGap, y, smW, sumH, 22,
            kalan > 0 ? '#FFFBEB' : C.white,
            kalan > 0 ? '#FCD34D' : C.border,
            2
        );
        ctx.font = font(20, 800);
        ctx.fillStyle = kalan > 0 ? C.amberText : C.muted;
        ctx.fillText('KALAN TOPLAM BORÇ', CARD_X + bigW + boxGap + 26, y + 28);
        ctx.font = font(34, 800);
        ctx.fillStyle = kalan > 0 ? '#B45309' : C.emeraldDark;
        ctx.fillText(kalan > 0 ? fmtPara(kalan, birim) : 'Borcu Yok', CARD_X + bigW + boxGap + 26, y + 72);

        y += sumH + 28;

        y = drawIbanBox(ctx, y, isl.banka_adi, isl.iban, isl.yetkili_ad, isl.telefon);
        y = drawFooter(
            ctx,
            y,
            isl.dekont_alt_not || 'Ödemeniz için teşekkür ederiz.',
            'Düzenlenme: ' + (m.odeme_tarihi_tr || fmtTarih(m.odeme_tarihi))
        );

        if (!dryRun && iptal) {
            drawWatermark(ctx, y, 'İPTAL EDİLDİ');
        }

        return { canvas: pack.canvas, height: y };
    }

    /* ----------------------------------------------------------------------
       2) GÜNCEL BORÇ SORGULAMA KARTI
       ---------------------------------------------------------------------- */
    function renderBorcKarti(d, logo, dryRun, totalHeight) {
        var isl = d.isletme || {
            ad: d.isletme_adi || 'Servis Takip',
            dekont_baslik: d.isletme_dekont_baslik || d.isletme_adi || 'Servis Takip',
            dekont_alt_not: d.isletme_dekont_alt_not || '',
            iban: d.isletme_iban || '',
            banka_adi: d.isletme_banka_adi || '',
            telefon: d.isletme_telefon || '',
            yetkili_ad: d.isletme_yetkili_ad || ''
        };
        var ogr = d.ogrenci || d;
        var ozet = d.ozet || d;
        var birim = d.para_birimi || isl.para_birimi || '₺';
        var borclar = Array.isArray(d.borclar) ? d.borclar : (Array.isArray(d.aylik_dokum) ? d.aylik_dokum : []);
        var acikAylar = borclar.filter(function (b) {
            return b.durum !== 'pasif' && Number(b.kalan_tutar) > 0;
        });
        var maxShow = 14;
        var gosterilen = acikAylar.slice(0, maxShow);
        var gizliSayi = Math.max(0, acikAylar.length - gosterilen.length);

        var pack = makeCanvas(dryRun ? 3400 : totalHeight);
        var ctx = pack.ctx;
        var bugun = new Date().toLocaleDateString('tr-TR');

        var y = drawHeader(
            ctx,
            logo,
            isl.dekont_baslik || isl.ad || 'Servis Takip',
            'Güncel Borç Bilgilendirme Kartı',
            'BORÇ BİLGİLENDİRME',
            'KART TARİHİ',
            bugun
        );
        y += 34;

        // Öğrenci Kartı
        var cardH = 194;
        fillRound(ctx, CARD_X, y, CARD_W, cardH, 22, C.white, C.border, 2);
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = font(19, 800);
        ctx.fillStyle = C.muted;
        ctx.fillText('ÖĞRENCİ & VELİ', CARD_X + 30, y + 26);

        ctx.font = font(34, 800);
        ctx.fillStyle = C.navy;
        ctx.fillText(fitText(ctx, ogr.ad_soyad || '-', 620), CARD_X + 30, y + 58);

        ctx.font = font(23, 600);
        ctx.fillStyle = C.text2;
        ctx.fillText(fitText(ctx, 'Veli: ' + (ogr.veli_ad_soyad || '-') + (ogr.veli_telefon ? '  ·  ' + ogr.veli_telefon : ''), 650), CARD_X + 30, y + 108);

        var meta = [ogr.okul_adi, ogr.guzergah_adi].filter(Boolean).join(' · ');
        ctx.font = font(20, 600);
        ctx.fillStyle = C.muted;
        ctx.fillText(fitText(ctx, meta || 'Okul Servisi Hizmeti', 650), CARD_X + 30, y + 146);

        fillRound(ctx, CARD_X + CARD_W - 250, y + 40, 220, 114, 18, C.soft, C.border, 2);
        ctx.textAlign = 'center';
        ctx.font = font(18, 800);
        ctx.fillStyle = C.muted;
        ctx.fillText('AYLIK ÜCRET', CARD_X + CARD_W - 140, y + 62);
        ctx.font = font(29, 800);
        ctx.fillStyle = C.navy;
        ctx.fillText(fmtPara(ogr.aylik_ucret || 0, birim), CARD_X + CARD_W - 140, y + 98);
        y += cardH + 26;

        // 2 Büyük KPI Kutusu
        var kalan = Number(ozet.kalan_borc || 0);
        var geciken = Number(ozet.geciken_borc || 0);
        var kGap = 20;
        var kW = (CARD_W - kGap) / 2;
        var kH = 148;

        fillRound(ctx, CARD_X, y, kW, kH, 22,
            kalan > 0 ? C.navy : C.emeraldSoft,
            kalan > 0 ? C.navy : C.emeraldBorder, 2);
        ctx.textAlign = 'left';
        ctx.font = font(20, 800);
        ctx.fillStyle = kalan > 0 ? '#FDE68A' : C.emeraldDark;
        ctx.fillText('TOPLAM KALAN BORÇ', CARD_X + 28, y + 28);
        ctx.font = font(42, 800);
        ctx.fillStyle = kalan > 0 ? '#FFFFFF' : C.emeraldDark;
        ctx.fillText(kalan > 0 ? fmtPara(kalan, birim) : '0,00 ' + birim, CARD_X + 28, y + 68);

        fillRound(ctx, CARD_X + kW + kGap, y, kW, kH, 22,
            geciken > 0 ? C.dangerSoft : C.emeraldSoft,
            geciken > 0 ? C.dangerBorder : C.emeraldBorder, 2);
        ctx.font = font(20, 800);
        ctx.fillStyle = geciken > 0 ? C.dangerDark : C.emeraldDark;
        ctx.fillText('GECİKEN BORÇ', CARD_X + kW + kGap + 28, y + 28);
        ctx.font = font(42, 800);
        ctx.fillText(geciken > 0 ? fmtPara(geciken, birim) : 'Gecikme Yok', CARD_X + kW + kGap + 28, y + 68);
        y += kH + 26;

        // Açık Aylar Listesi
        if (gosterilen.length === 0) {
            fillRound(ctx, CARD_X, y, CARD_W, 130, 22, C.emeraldSoft, C.emeraldBorder, 2);
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.font = font(30, 800);
            ctx.fillStyle = C.emeraldDark;
            ctx.fillText('✓ Ödenmemiş borç bulunmamaktadır. Teşekkür ederiz!', W / 2, y + 65);
            y += 158;
        } else {
            var rH = 66;
            var headH = 56;
            var extraH = gizliSayi > 0 ? 52 : 12;
            var boxH = 74 + headH + gosterilen.length * rH + extraH;
            fillRound(ctx, CARD_X, y, CARD_W, boxH, 22, C.white, C.border, 2);
            ctx.textAlign = 'left';
            ctx.textBaseline = 'top';
            ctx.font = font(22, 800);
            ctx.fillStyle = C.navy;
            ctx.fillText('ÖDENMEMİŞ / KISMİ AYLAR (' + acikAylar.length + ' Ay)', CARD_X + 30, y + 26);

            var ty = y + 74;
            ctx.fillStyle = C.soft;
            ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, headH);
            ctx.font = font(19, 800);
            ctx.fillStyle = C.muted;
            ctx.textBaseline = 'middle';
            ctx.fillText('AY', CARD_X + 30, ty + headH / 2);
            ctx.textAlign = 'center';
            ctx.fillText('DURUM', CARD_X + 478, ty + headH / 2);
            ctx.textAlign = 'right';
            ctx.fillText('ÖDENEN', CARD_X + CARD_W - 230, ty + headH / 2);
            ctx.fillText('KALAN', CARD_X + CARD_W - 30, ty + headH / 2);

            ty += headH;
            gosterilen.forEach(function (b, idx) {
                if (idx % 2 === 1) {
                    ctx.fillStyle = C.stripe;
                    ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, rH);
                }
                ctx.strokeStyle = C.border;
                ctx.lineWidth = 1.5;
                ctx.beginPath();
                ctx.moveTo(CARD_X + 24, ty);
                ctx.lineTo(CARD_X + CARD_W - 24, ty);
                ctx.stroke();

                ctx.textBaseline = 'middle';
                ctx.textAlign = 'left';
                ctx.font = font(23, 700);
                ctx.fillStyle = C.navy;
                ctx.fillText(fitText(ctx, b.ay_adi || b.donem_ay || '-', 310), CARD_X + 30, ty + rH / 2);

                var gec = Number(b.gecikti_mi) === 1;
                var kismi = b.durum === 'kismi' || Number(b.odenen) > 0;
                var bText = gec ? 'Geciken' : (kismi ? 'Kısmi' : 'Bekliyor');
                var bBg = gec ? C.dangerSoft : (kismi ? C.amberSoft : '#EDF2F7');
                var bCol = gec ? C.dangerDark : (kismi ? C.amberText : C.muted);
                drawBadge(ctx, bText, CARD_X + 425, ty + (rH - 38) / 2, bBg, bCol, false);

                ctx.textAlign = 'right';
                ctx.font = font(21, 600);
                ctx.fillStyle = C.muted;
                ctx.fillText(fmtPara(b.odenen || 0, birim), CARD_X + CARD_W - 230, ty + rH / 2);

                ctx.font = font(24, 800);
                ctx.fillStyle = gec ? C.danger : C.navy;
                ctx.fillText(fmtPara(b.kalan_tutar || 0, birim), CARD_X + CARD_W - 30, ty + rH / 2);
                ty += rH;
            });

            if (gizliSayi > 0) {
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.font = font(20, 700);
                ctx.fillStyle = C.muted;
                ctx.fillText('+ ' + gizliSayi + ' ay daha (Toplam ' + acikAylar.length + ' açık ay)', W / 2, ty + 26);
            }
            y += boxH + 26;
        }

        y = drawIbanBox(ctx, y, isl.banka_adi, isl.iban, isl.yetkili_ad, isl.telefon);
        y = drawFooter(
            ctx,
            y,
            isl.dekont_alt_not || 'Ödeme bilgilerinizi paylaşmanızı rica eder, iyi günler dileriz.',
            'Tarih: ' + bugun
        );

        return { canvas: pack.canvas, height: y };
    }

    /* ----------------------------------------------------------------------
       3) ÖĞRENCİ BAZLI ALACAK RAPORU
       ---------------------------------------------------------------------- */
    function renderOgrenciRapor(r, logo, dryRun, totalHeight) {
        var isl = r.isletme || {};
        var ogr = r.ogrenci || {};
        var oz = r.ozet || {};
        var birim = r.para_birimi || isl.para_birimi || '₺';
        var aylar = Array.isArray(r.aylik_dokum) ? r.aylik_dokum : [];

        var pack = makeCanvas(dryRun ? 4200 : totalHeight);
        var ctx = pack.ctx;

        var y = drawHeader(
            ctx,
            logo,
            isl.dekont_baslik || isl.ad || 'Servis Takip',
            'Öğrenci Bazlı Alacak & Ödeme Döküm Raporu',
            'ÖĞRENCİ ALACAK RAPORU',
            'RAPOR TARİHİ',
            r.olusturma_tarihi_tr || new Date().toLocaleDateString('tr-TR')
        );
        y += 32;

        // Öğrenci Özeti
        var infoH = 160;
        fillRound(ctx, CARD_X, y, CARD_W, infoH, 20, C.white, C.border, 2);
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = font(32, 800);
        ctx.fillStyle = C.navy;
        ctx.fillText(fitText(ctx, ogr.ad_soyad || '-', 650), CARD_X + 28, y + 26);

        ctx.font = font(22, 600);
        ctx.fillStyle = C.text2;
        ctx.fillText(fitText(ctx, 'Veli: ' + (ogr.veli_ad_soyad || '-') + (ogr.veli_telefon ? '  ·  ' + ogr.veli_telefon : ''), 650), CARD_X + 28, y + 74);

        var meta = [ogr.okul_adi, ogr.guzergah_adi, ogr.arac_adi].filter(Boolean).join(' · ');
        ctx.font = font(20, 600);
        ctx.fillStyle = C.muted;
        ctx.fillText(fitText(ctx, meta || ('Dönem: ' + fmtTarih(ogr.donem_baslangic) + ' – ' + fmtTarih(ogr.donem_bitis)), 650), CARD_X + 28, y + 112);

        ctx.textAlign = 'right';
        ctx.font = font(18, 700);
        ctx.fillStyle = C.muted;
        ctx.fillText('AYLIK ÜCRET', CARD_X + CARD_W - 28, y + 36);
        ctx.font = font(28, 800);
        ctx.fillStyle = C.navy;
        ctx.fillText(fmtPara(ogr.aylik_ucret || 0, birim), CARD_X + CARD_W - 28, y + 66);
        ctx.font = font(19, 700);
        ctx.fillStyle = C.muted;
        ctx.fillText((oz.odenen_ay_sayisi || 0) + '/' + (oz.toplam_ay_sayisi || 0) + ' Ay Ödendi', CARD_X + CARD_W - 28, y + 112);
        y += infoH + 22;

        // 3 KPI Şeridi
        var gGap = 16;
        var gW = (CARD_W - gGap * 2) / 3;
        var gH = 118;
        var kpis = [
            { label: 'TOPLAM TAHAKKUK', val: fmtPara(oz.toplam_borc || 0, birim), bg: C.white, border: C.border, col: C.navy },
            { label: 'TOPLAM ÖDENEN', val: fmtPara(oz.toplam_odenen || 0, birim), bg: C.emeraldSoft, border: C.emeraldBorder, col: C.emeraldDark },
            { label: 'KALAN BORÇ', val: fmtPara(oz.kalan_borc || 0, birim), bg: Number(oz.kalan_borc) > 0 ? C.dangerSoft : C.emeraldSoft, border: Number(oz.kalan_borc) > 0 ? C.dangerBorder : C.emeraldBorder, col: Number(oz.kalan_borc) > 0 ? C.dangerDark : C.emeraldDark }
        ];
        kpis.forEach(function (k, i) {
            var kx = CARD_X + i * (gW + gGap);
            fillRound(ctx, kx, y, gW, gH, 18, k.bg, k.border, 2);
            ctx.textAlign = 'left';
            ctx.textBaseline = 'top';
            ctx.font = font(17, 800);
            ctx.fillStyle = k.col;
            ctx.fillText(k.label, kx + 22, y + 24);
            ctx.font = font(30, 800);
            ctx.fillText(fitText(ctx, k.val, gW - 40), kx + 22, y + 58);
        });
        y += gH + 24;

        // Ay Ay Döküm Tablosu
        var rH = 58;
        var headH = 54;
        var tableH = 72 + headH + Math.max(1, aylar.length) * rH + 14;
        fillRound(ctx, CARD_X, y, CARD_W, tableH, 20, C.white, C.border, 2);

        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = font(21, 800);
        ctx.fillStyle = C.navy;
        ctx.fillText('AYLIK DÖKÜM TABLOSU', CARD_X + 26, y + 24);

        var ty = y + 72;
        ctx.fillStyle = C.soft;
        ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, headH);
        ctx.font = font(17, 800);
        ctx.fillStyle = C.muted;
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';
        ctx.fillText('DÖNEM', CARD_X + 24, ty + headH / 2);
        ctx.textAlign = 'right';
        ctx.fillText('TUTAR', CARD_X + 345, ty + headH / 2);
        ctx.fillText('İNDİRİM', CARD_X + 485, ty + headH / 2);
        ctx.fillText('ÖDENEN', CARD_X + 640, ty + headH / 2);
        ctx.fillText('KALAN', CARD_X + 795, ty + headH / 2);
        ctx.textAlign = 'center';
        ctx.fillText('DURUM', CARD_X + 890, ty + headH / 2);

        ty += headH;
        aylar.forEach(function (b, idx) {
            if (idx % 2 === 1) {
                ctx.fillStyle = C.stripe;
                ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, rH);
            }
            ctx.strokeStyle = C.border;
            ctx.lineWidth = 1.5;
            ctx.beginPath();
            ctx.moveTo(CARD_X + 20, ty);
            ctx.lineTo(CARD_X + CARD_W - 20, ty);
            ctx.stroke();

            var pasif = b.durum === 'pasif';
            var gec = Number(b.gecikti_mi) === 1;
            var odendi = b.durum === 'odendi' || (!pasif && Number(b.kalan_tutar) <= 0);
            var kismi = !pasif && !odendi && Number(b.odenen) > 0;

            ctx.textBaseline = 'middle';
            ctx.textAlign = 'left';
            ctx.font = font(21, 700);
            ctx.fillStyle = pasif ? C.muted : C.navy;
            ctx.fillText(fitText(ctx, b.ay_adi || b.donem_ay, 196), CARD_X + 24, ty + rH / 2);

            ctx.textAlign = 'right';
            ctx.font = font(20, 600);
            ctx.fillStyle = pasif ? C.muted : C.text2;
            ctx.fillText(fmtPara(b.tutar, birim), CARD_X + 345, ty + rH / 2);
            ctx.fillStyle = Number(b.indirim) > 0 ? C.amberText : C.muted;
            ctx.fillText(Number(b.indirim) > 0 ? '-' + fmtPara(b.indirim, birim) : '-', CARD_X + 485, ty + rH / 2);
            ctx.fillStyle = Number(b.odenen) > 0 ? C.emeraldDark : C.muted;
            ctx.fillText(fmtPara(b.odenen, birim), CARD_X + 640, ty + rH / 2);
            ctx.font = font(20, 800);
            ctx.fillStyle = (!pasif && Number(b.kalan_tutar) > 0) ? (gec ? C.danger : C.navy) : C.muted;
            ctx.fillText(pasif ? '-' : fmtPara(b.kalan_tutar, birim), CARD_X + 795, ty + rH / 2);

            var sLbl = pasif ? 'Pasif' : (odendi ? 'Ödendi' : (gec ? 'Gecikti' : (kismi ? 'Kısmi' : 'Bekliyor')));
            var sBg = pasif ? '#EEF2F6' : (odendi ? C.emeraldSoft : (gec ? C.dangerSoft : (kismi ? C.amberSoft : '#EFF2F7')));
            var sCol = pasif ? C.muted : (odendi ? C.emeraldDark : (gec ? C.dangerDark : (kismi ? C.amberText : C.muted)));
            ctx.save();
            fillRound(ctx, CARD_X + 826, ty + (rH - 34) / 2, 128, 34, 17, sBg);
            ctx.font = font(17, 800);
            ctx.fillStyle = sCol;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(sLbl, CARD_X + 890, ty + rH / 2 + 1);
            ctx.restore();

            ty += rH;
        });

        y += tableH + 26;
        y = drawIbanBox(ctx, y, isl.banka_adi, isl.iban, isl.yetkili_ad, isl.telefon);
        y = drawFooter(
            ctx,
            y,
            isl.dekont_alt_not || 'Bilgi amaçlı hazırlanmış öğrenci ödeme dökümüdür.',
            'Oluşturulma: ' + (r.olusturma_tarihi_tr || new Date().toLocaleDateString('tr-TR'))
        );

        return { canvas: pack.canvas, height: y };
    }

    /* ----------------------------------------------------------------------
       4) GENEL ALACAK RAPORU
       ---------------------------------------------------------------------- */
    function renderAlacakRaporu(r, logo, dryRun, totalHeight) {
        var isl = r.isletme || {};
        var top = r.toplamlar || {};
        var fl = r.filtre || {};
        var birim = r.para_birimi || isl.para_birimi || '₺';
        var rows = Array.isArray(r.satirlar) ? r.satirlar : [];
        var maxRows = 32;
        var shown = rows.slice(0, maxRows);
        var extra = Math.max(0, rows.length - shown.length);

        var pack = makeCanvas(dryRun ? 4400 : totalHeight);
        var ctx = pack.ctx;

        var altBaslik = 'Genel Alacak Raporu · ' + (fl.ay_adi || 'Tüm Dönem') + (Number(fl.sadece_geciken) === 1 ? ' (Sadece Gecikenler)' : '');
        var y = drawHeader(
            ctx,
            logo,
            isl.ad || isl.dekont_baslik || 'Servis Takip',
            altBaslik,
            'ALACAK RAPORU',
            'RAPOR TARİHİ',
            r.olusturma_tarihi_tr || new Date().toLocaleDateString('tr-TR')
        );
        y += 32;

        // 3 Özet Kutusu
        var gGap = 16;
        var gW = (CARD_W - gGap * 2) / 3;
        var gH = 122;
        var cards = [
            { label: 'BORÇLU ÖĞRENCİ', val: String(top.ogrenci_sayisi || rows.length) + ' Öğrenci', bg: C.white, border: C.border, col: C.navy },
            { label: 'GECİKEN TOPLAM', val: fmtPara(top.geciken_borc || 0, birim), bg: C.dangerSoft, border: C.dangerBorder, col: C.dangerDark },
            { label: 'GENEL KALAN ALACAK', val: fmtPara(top.kalan_borc || 0, birim), bg: C.navy, border: C.navy, col: '#FDE68A', valCol: '#FFFFFF' }
        ];
        cards.forEach(function (k, i) {
            var kx = CARD_X + i * (gW + gGap);
            fillRound(ctx, kx, y, gW, gH, 18, k.bg, k.border, 2);
            ctx.textAlign = 'left';
            ctx.textBaseline = 'top';
            ctx.font = font(17, 800);
            ctx.fillStyle = k.col;
            ctx.fillText(k.label, kx + 22, y + 24);
            ctx.font = font(29, 800);
            ctx.fillStyle = k.valCol || k.col;
            ctx.fillText(fitText(ctx, k.val, gW - 40), kx + 22, y + 60);
        });
        y += gH + 24;

        // Tablo
        var rH = 60;
        var headH = 54;
        var footH = 68;
        var emptyH = shown.length === 0 ? 110 : 0;
        var extraH = extra > 0 ? 48 : 0;
        var tableH = 72 + headH + (shown.length ? shown.length * rH : emptyH) + extraH + footH;
        fillRound(ctx, CARD_X, y, CARD_W, tableH, 20, C.white, C.border, 2);

        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = font(21, 800);
        ctx.fillStyle = C.navy;
        ctx.fillText('BORÇLU ÖĞRENCİLER LİSTESİ', CARD_X + 26, y + 24);

        var ty = y + 72;
        ctx.fillStyle = C.soft;
        ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, headH);
        ctx.font = font(17, 800);
        ctx.fillStyle = C.muted;
        ctx.textBaseline = 'middle';
        ctx.fillText('ÖĞRENCİ / VELİ', CARD_X + 26, ty + headH / 2);
        ctx.textAlign = 'center';
        ctx.fillText('AY', CARD_X + 510, ty + headH / 2);
        ctx.textAlign = 'right';
        ctx.fillText('GECİKEN', CARD_X + 740, ty + headH / 2);
        ctx.fillText('KALAN ALACAK', CARD_X + CARD_W - 26, ty + headH / 2);

        ty += headH;
        if (shown.length === 0) {
            ctx.textAlign = 'center';
            ctx.font = font(24, 700);
            ctx.fillStyle = C.emeraldDark;
            ctx.fillText('Filtreye uygun açık alacak kaydı bulunmamaktadır.', W / 2, ty + emptyH / 2);
            ty += emptyH;
        } else {
            shown.forEach(function (s, idx) {
                if (idx % 2 === 1) {
                    ctx.fillStyle = C.stripe;
                    ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, rH);
                }
                ctx.strokeStyle = C.border;
                ctx.lineWidth = 1.5;
                ctx.beginPath();
                ctx.moveTo(CARD_X + 20, ty);
                ctx.lineTo(CARD_X + CARD_W - 20, ty);
                ctx.stroke();

                ctx.textAlign = 'left';
                ctx.textBaseline = 'middle';
                ctx.font = font(21, 800);
                ctx.fillStyle = C.navy;
                ctx.fillText(fitText(ctx, (idx + 1) + '. ' + (s.ad_soyad || '-'), 420), CARD_X + 26, ty + 22);
                ctx.font = font(17, 600);
                ctx.fillStyle = C.muted;
                var sub = [s.veli_ad_soyad, s.okul_adi || s.guzergah_adi].filter(Boolean).join(' · ');
                ctx.fillText(fitText(ctx, sub || s.veli_telefon || '', 420), CARD_X + 46, ty + 45);

                ctx.textAlign = 'center';
                ctx.font = font(19, 700);
                ctx.fillStyle = Number(s.geciken_ay_sayisi) > 0 ? C.dangerDark : C.text2;
                ctx.fillText((s.bekleyen_ay_sayisi || 0) + ' ay', CARD_X + 510, ty + rH / 2);

                ctx.textAlign = 'right';
                ctx.font = font(20, 700);
                ctx.fillStyle = Number(s.geciken_borc) > 0 ? C.danger : C.muted;
                ctx.fillText(Number(s.geciken_borc) > 0 ? fmtPara(s.geciken_borc, birim) : '-', CARD_X + 740, ty + rH / 2);

                ctx.font = font(22, 800);
                ctx.fillStyle = C.navy;
                ctx.fillText(fmtPara(s.kalan_borc || 0, birim), CARD_X + CARD_W - 26, ty + rH / 2);
                ty += rH;
            });

            if (extra > 0) {
                ctx.textAlign = 'center';
                ctx.font = font(19, 700);
                ctx.fillStyle = C.muted;
                ctx.fillText('+ ' + extra + ' öğrenci daha (Tam liste için uygulamadan yazdırabilirsiniz)', W / 2, ty + 24);
                ty += extraH;
            }
        }

        // Alt toplam satırı
        ctx.fillStyle = C.navy;
        ctx.fillRect(CARD_X + 2, ty, CARD_W - 4, footH);
        ctx.textAlign = 'left';
        ctx.textBaseline = 'middle';
        ctx.font = font(22, 800);
        ctx.fillStyle = '#FFFFFF';
        ctx.fillText('GENEL TOPLAM (' + (top.ogrenci_sayisi || rows.length) + ' Öğrenci)', CARD_X + 26, ty + footH / 2);
        ctx.textAlign = 'right';
        ctx.fillStyle = '#FCA5A5';
        ctx.fillText(fmtPara(top.geciken_borc || 0, birim), CARD_X + 740, ty + footH / 2);
        ctx.fillStyle = '#FCD34D';
        ctx.font = font(24, 800);
        ctx.fillText(fmtPara(top.kalan_borc || 0, birim), CARD_X + CARD_W - 26, ty + footH / 2);

        y += tableH + 26;
        y = drawFooter(
            ctx,
            y,
            '',
            'Oluşturulma: ' + (r.olusturma_tarihi_tr || new Date().toLocaleDateString('tr-TR'))
        );

        return { canvas: pack.canvas, height: y };
    }

    /* ----------------------------------------------------------------------
       Önizleme Modalı & Paylaşım Akışı
       ---------------------------------------------------------------------- */
    function modalHazirla() {
        var modal = document.getElementById('paylasModal');
        if (!modal || modal.dataset.bound === '1') return modal;
        modal.dataset.bound = '1';

        var shareBtn = document.getElementById('paylasShareBtn');
        var downloadBtn = document.getElementById('paylasDownloadBtn');
        var waTextBtn = document.getElementById('paylasWaTextBtn');
        var noteEl = document.getElementById('paylasInfoNote');

        function indirmeTetikle() {
            if (!currentShareState.url) return;
            var a = document.createElement('a');
            a.href = currentShareState.url;
            a.download = currentShareState.fileName;
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
        }

        function waUrlOlustur() {
            var tel = cleanTel(currentShareState.tel);
            var text = encodeURIComponent(currentShareState.text || '');
            return 'https://wa.me/' + (tel ? tel : '') + '?text=' + text;
        }

        if (downloadBtn) {
            downloadBtn.addEventListener('click', function () {
                indirmeTetikle();
                if (window.ServisApp) window.ServisApp.toast('Görsel PNG olarak indirildi.', 'success');
            });
        }

        if (waTextBtn) {
            waTextBtn.addEventListener('click', function () {
                window.open(waUrlOlustur(), '_blank', 'noopener');
            });
        }

        if (shareBtn) {
            shareBtn.addEventListener('click', async function () {
                if (!currentShareState.blob) return;
                var file = null;
                try {
                    file = new File([currentShareState.blob], currentShareState.fileName, { type: 'image/png' });
                } catch (e) {
                    file = null;
                }

                if (file && navigator.canShare && navigator.canShare({ files: [file] })) {
                    try {
                        await navigator.share({
                            files: [file],
                            title: currentShareState.title,
                            text: currentShareState.text
                        });
                        return;
                    } catch (err) {
                        if (err && err.name === 'AbortError') return;
                    }
                }

                // Masaüstü fallback: görseli indir + kullanıcıyı bilgilendir
                indirmeTetikle();
                if (noteEl) {
                    noteEl.style.display = 'block';
                    noteEl.textContent = 'Cihazınız doğrudan görsel paylaşımını desteklemiyor. PNG dosyası indirildi — WhatsApp Web açıp indirilen görseli kolayca sürükleyip bırakabilirsiniz.';
                }
                if (window.ServisApp) {
                    window.ServisApp.toast('Görsel indirildi! WhatsApp Web’den ekleyebilirsiniz.', 'info', 4500);
                }
            });
        }

        return modal;
    }

    async function uretVeAc(renderFn, data, meta) {
        var modal = modalHazirla();
        if (!modal) {
            alert('Paylaşım penceresi bulunamadı.');
            return;
        }

        var titleEl = document.getElementById('paylasModalTitle');
        var imgEl = document.getElementById('paylasPreviewImg');
        var noteEl = document.getElementById('paylasInfoNote');
        if (titleEl) titleEl.textContent = meta.modalTitle || 'WhatsApp Görsel Paylaş';
        if (noteEl) {
            noteEl.style.display = 'none';
            noteEl.textContent = '';
        }

        var logo = await readyAssets();
        // 1. geçiş: tam yüksekliği ölç
        var measure = renderFn(data, logo, true, 3600);
        // 2. geçiş: tam yüksekliğe göre kristal netliğinde çiz
        var finalRes = renderFn(data, logo, false, measure.height);
        var blob = await canvasToBlob(finalRes.canvas);

        if (currentShareState.url) {
            try { URL.revokeObjectURL(currentShareState.url); } catch (e) {}
        }
        var url = URL.createObjectURL(blob);

        currentShareState = {
            blob: blob,
            url: url,
            fileName: meta.fileName || 'servis-belge.png',
            title: meta.title || 'Servis Takip',
            text: meta.text || '',
            tel: meta.tel || ''
        };

        if (imgEl) {
            imgEl.src = url;
            imgEl.alt = meta.title || 'Önizleme';
        }

        if (window.ServisApp) {
            window.ServisApp.modalAc(modal);
        } else {
            modal.classList.add('open');
        }
    }

    async function dekontPaylas(makbuz) {
        if (!makbuz) return;
        var ogr = makbuz.ogrenci || {};
        var isl = makbuz.isletme || {};
        var birim = makbuz.para_birimi || isl.para_birimi || '₺';
        var metin = makbuz.whatsapp_mesaj || (
            'Sayın ' + (ogr.veli_ad_soyad || 'Veli') + ', ' + (ogr.ad_soyad || '') + ' için '
            + (makbuz.aylar_ozet || '') + ' servis ödemesi alınmıştır.\n'
            + 'Makbuz No: ' + (makbuz.makbuz_no || '-') + '\n'
            + 'Ödenen: ' + fmtPara(makbuz.toplam_tutar, birim) + '\n'
            + 'Kalan Borç: ' + fmtPara(makbuz.ogrenci_kalan_borc || 0, birim)
        );
        await uretVeAc(renderDekont, makbuz, {
            modalTitle: 'Dekont Paylaş — ' + (makbuz.makbuz_no || ''),
            fileName: 'dekont-' + slug(makbuz.makbuz_no || ogr.ad_soyad) + '.png',
            title: 'Ödeme Makbuzu ' + (makbuz.makbuz_no || ''),
            text: metin,
            tel: ogr.veli_whatsapp || ogr.veli_telefon || ogr.telefon || ''
        });
    }

    async function borcSorguPaylas(ogrenciDetay) {
        if (!ogrenciDetay) return;
        var ogr = ogrenciDetay.ogrenci || ogrenciDetay;
        var oz = ogrenciDetay.ozet || ogrenciDetay;
        var birim = ogrenciDetay.para_birimi || (ogrenciDetay.isletme && ogrenciDetay.isletme.para_birimi) || '₺';
        var islAd = (ogrenciDetay.isletme && ogrenciDetay.isletme.ad) || ogrenciDetay.isletme_adi || 'Servis Takip';
        var metin = ogrenciDetay.hatirlatma_mesaj || (
            'Sayın ' + (ogr.veli_ad_soyad || 'Veli') + ', ' + (ogr.ad_soyad || '')
            + ' isimli öğrencimizin ' + islAd + ' servis ücretine ait güncel kalan borcu '
            + fmtPara(oz.kalan_borc || 0, birim) + ' tutarındadır.'
            + (Number(oz.geciken_borc) > 0 ? ' Geciken tutar: ' + fmtPara(oz.geciken_borc, birim) + '.' : '')
        );
        await uretVeAc(renderBorcKarti, ogrenciDetay, {
            modalTitle: 'Borç Bilgilendirme Kartı',
            fileName: 'borc-' + slug(ogr.ad_soyad) + '.png',
            title: 'Borç Bilgilendirme — ' + (ogr.ad_soyad || ''),
            text: metin,
            tel: ogr.veli_whatsapp || ogr.veli_telefon || ogr.telefon || ''
        });
    }

    async function ogrenciRaporPaylas(rapor) {
        if (!rapor) return;
        var ogr = rapor.ogrenci || {};
        var oz = rapor.ozet || {};
        var birim = rapor.para_birimi || '₺';
        var metin = rapor.whatsapp_mesaj || (
            'Sayın ' + (ogr.veli_ad_soyad || 'Veli') + ', ' + (ogr.ad_soyad || '')
            + ' güncel servis ödeme dökümü ektedir.\n'
            + 'Toplam: ' + fmtPara(oz.toplam_borc || 0, birim)
            + ' | Ödenen: ' + fmtPara(oz.toplam_odenen || 0, birim)
            + ' | Kalan: ' + fmtPara(oz.kalan_borc || 0, birim)
        );
        await uretVeAc(renderOgrenciRapor, rapor, {
            modalTitle: 'Öğrenci Alacak Raporu',
            fileName: 'rapor-' + slug(ogr.ad_soyad) + '.png',
            title: 'Öğrenci Alacak Raporu — ' + (ogr.ad_soyad || ''),
            text: metin,
            tel: ogr.veli_whatsapp || ogr.veli_telefon || ogr.telefon || ''
        });
    }

    async function alacakRaporuPaylas(alacak) {
        if (!alacak) return;
        var top = alacak.toplamlar || {};
        var birim = alacak.para_birimi || '₺';
        var islAd = (alacak.isletme && alacak.isletme.ad) || 'Servis Takip';
        var metin = islAd + ' — Genel Alacak Raporu (' + (alacak.olusturma_tarihi_tr || '') + ')\n'
            + 'Borçlu Öğrenci: ' + (top.ogrenci_sayisi || 0) + '\n'
            + 'Geciken Toplam: ' + fmtPara(top.geciken_borc || 0, birim) + '\n'
            + 'Genel Kalan Alacak: ' + fmtPara(top.kalan_borc || 0, birim);
        await uretVeAc(renderAlacakRaporu, alacak, {
            modalTitle: 'Genel Alacak Raporu',
            fileName: 'genel-alacak-raporu-' + slug(alacak.olusturma_tarihi || 'bugun') + '.png',
            title: 'Genel Alacak Raporu',
            text: metin,
            tel: ''
        });
    }

    window.ServisPaylas = {
        dekontPaylas: dekontPaylas,
        borcSorguPaylas: borcSorguPaylas,
        ogrenciRaporPaylas: ogrenciRaporPaylas,
        alacakRaporuPaylas: alacakRaporuPaylas
    };
})(window, document);
