/**
 * Rodaj — tarayıcı tarafı (framework yok). JavaScript kapalıyken bütün
 * işlevler sunucu tarafında çalışmaya devam eder; buradaki her şey ek kolaylıktır.
 *
 * localStorage'a yalnızca şunlar yazılır:
 *   rodaj.filtre.v1 : son filtre tercihi { tur, baslangic, bitis, q, sirala }
 *   rodaj.tema      : "acik" | "koyu" | "sistem"
 * Kimlik, oturum bilgisi, parola veya parola hash'i ASLA yazılmaz.
 */
(function () {
  'use strict';

  var FILTRE_ANAHTARI = 'rodaj.filtre.v1';
  var TEMA_ANAHTARI = 'rodaj.tema';
  var FILTRE_ALANLARI = ['tur', 'baslangic', 'bitis', 'q', 'sirala'];
  var TARIH_KALIBI = /^\d{4}-\d{2}-\d{2}$/;
  var hareketAzalt = window.matchMedia('(prefers-reduced-motion: reduce)');

  function hepsi(secici, kok) { return Array.prototype.slice.call((kok || document).querySelectorAll(secici)); }

  /** localStorage kullanılamıyorsa (gizli mod, kapalı depolama) null döner. */
  function depolama() {
    try {
      var deneme = '__rodaj__';
      window.localStorage.setItem(deneme, deneme);
      window.localStorage.removeItem(deneme);
      return window.localStorage;
    } catch (hata) {
      return null;
    }
  }

  function tarihGecerliMi(metin) {
    if (!TARIH_KALIBI.test(metin)) return false;
    var p = metin.split('-').map(Number);
    var t = new Date(Date.UTC(p[0], p[1] - 1, p[2]));
    return t.getUTCFullYear() === p[0] && t.getUTCMonth() === p[1] - 1 && t.getUTCDate() === p[2];
  }

  function bugunIso() {
    var t = new Date();
    return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0');
  }

  // ---------------------------------------------------------------------------
  // Tema: açık / koyu / sistem
  // ---------------------------------------------------------------------------
  function tema() {
    var depo = depolama();
    var kok = document.documentElement;
    var dugmeler = hepsi('[data-tema-sec]');
    if (!dugmeler.length) return;

    function isaretle(secim) {
      dugmeler.forEach(function (d) { d.setAttribute('aria-pressed', String(d.getAttribute('data-tema-sec') === secim)); });
    }
    var mevcut = kok.getAttribute('data-tema') || 'sistem';
    isaretle(mevcut);

    dugmeler.forEach(function (dugme) {
      dugme.addEventListener('click', function () {
        var secim = dugme.getAttribute('data-tema-sec');
        var uygula = function () {
          if (secim === 'sistem') kok.removeAttribute('data-tema'); else kok.setAttribute('data-tema', secim);
        };
        kok.classList.add('tema-gecisi');
        if (document.startViewTransition && !hareketAzalt.matches) document.startViewTransition(uygula); else uygula();
        window.setTimeout(function () { kok.classList.remove('tema-gecisi'); }, 300);
        if (depo) {
          if (secim === 'sistem') depo.removeItem(TEMA_ANAHTARI); else depo.setItem(TEMA_ANAHTARI, secim);
        }
        isaretle(secim);
        var menu = dugme.closest('details');
        if (menu) menu.open = false;
      });
    });
  }

  // ---------------------------------------------------------------------------
  // Açılır menüler: dışarı tıklayınca ve Escape ile kapanır
  // ---------------------------------------------------------------------------
  function acilirMenuler() {
    var menuler = hepsi('details.acilir');
    document.addEventListener('click', function (olay) {
      menuler.forEach(function (m) { if (m.open && !m.contains(olay.target)) m.open = false; });
    });
    document.addEventListener('keydown', function (olay) {
      if (olay.key !== 'Escape') return;
      menuler.forEach(function (m) {
        if (m.open) { m.open = false; m.querySelector('summary').focus(); }
      });
    });
    menuler.forEach(function (m) {
      m.addEventListener('toggle', function () {
        if (m.open) menuler.forEach(function (diger) { if (diger !== m) diger.open = false; });
      });
    });
  }

  // ---------------------------------------------------------------------------
  // Toast bildirimleri: başarı ve bilgi 6 sn sonra kapanır, hatalar kalır
  // ---------------------------------------------------------------------------
  function toastKapat(toast) {
    if (!toast || toast.classList.contains('kapaniyor')) return;
    toast.classList.add('kapaniyor');
    window.setTimeout(function () { toast.remove(); }, hareketAzalt.matches ? 0 : 230);
  }

  function toastlar() {
    hepsi('[data-toast]').forEach(function (toast) {
      var kapat = toast.querySelector('[data-toast-kapat]');
      if (kapat) kapat.addEventListener('click', function () { toastKapat(toast); });
      if (!toast.classList.contains('toast-hata')) {
        var zaman = window.setTimeout(function () { toastKapat(toast); }, 6000);
        toast.addEventListener('mouseenter', function () { window.clearTimeout(zaman); });
        toast.addEventListener('focusin', function () { window.clearTimeout(zaman); });
      }
    });
  }

  // ---------------------------------------------------------------------------
  // Silme onayı: <dialog>. JavaScript yoksa bağlantı onay sayfasına gider.
  // ---------------------------------------------------------------------------
  function silmePenceresi() {
    var pencere = document.getElementById('sil-penceresi');
    if (!pencere || typeof pencere.showModal !== 'function') return;
    var form = pencere.querySelector('form');
    var aciklama = pencere.querySelector('[data-sil-aciklama]');
    var tetikleyen = null;

    document.addEventListener('click', function (olay) {
      var baglanti = olay.target.closest && olay.target.closest('[data-sil]');
      if (!baglanti) return;
      olay.preventDefault();
      tetikleyen = baglanti;
      form.elements.id.value = baglanti.getAttribute('data-sil');
      form.elements.donus.value = baglanti.getAttribute('data-donus') || '';
      aciklama.textContent = baglanti.getAttribute('data-sil-metin') || '';
      pencere.showModal();
      var vazgec = pencere.querySelector('[data-pencere-kapat]');
      if (vazgec) vazgec.focus();
    });
    pencere.addEventListener('click', function (olay) {
      if (olay.target === pencere || (olay.target.closest && olay.target.closest('[data-pencere-kapat]'))) pencere.close();
    });
    pencere.addEventListener('close', function () { if (tetikleyen) tetikleyen.focus(); });
    form.addEventListener('submit', function () {
      var dugme = form.querySelector('[type="submit"]');
      if (dugme) dugme.setAttribute('aria-busy', 'true');
    });
  }

  // ---------------------------------------------------------------------------
  // Filtre tercihi (geçmiş sayfası)
  // ---------------------------------------------------------------------------
  function filtreTercihi() {
    var form = document.querySelector('[data-filtre-formu]');
    if (!form) return;
    var depo = depolama();
    if (!depo) return;

    var parametreler = new URLSearchParams(window.location.search);
    var secenekler = function (ad) {
      return form.elements[ad] ? Array.prototype.map.call(form.elements[ad].options, function (o) { return o.value; }) : [];
    };

    function adresiTemizle(silinecekler) {
      silinecekler.forEach(function (ad) { parametreler.delete(ad); });
      var sorgu = parametreler.toString();
      window.history.replaceState(null, '', window.location.pathname + (sorgu ? '?' + sorgu : '') + window.location.hash);
    }

    // "Temizle": kayıtlı tercihi sil.
    if (parametreler.get('filtre') === 'temiz') {
      depo.removeItem(FILTRE_ANAHTARI);
      adresiTemizle(['filtre']);
      return;
    }

    var adresteFiltreVar = FILTRE_ALANLARI.some(function (ad) { return parametreler.has(ad); });
    if (adresteFiltreVar) {
      // Sunucunun doğruladığı (formda gösterilen) değerleri sakla.
      var tercih = {};
      var bosMu = true;
      FILTRE_ALANLARI.forEach(function (ad) {
        tercih[ad] = form.elements[ad] ? form.elements[ad].value || '' : '';
        if (tercih[ad] !== '' && !(ad === 'sirala' && tercih[ad] === 'yeni')) bosMu = false;
      });
      if (bosMu) depo.removeItem(FILTRE_ANAHTARI); else depo.setItem(FILTRE_ANAHTARI, JSON.stringify(tercih));
      if (parametreler.get('geri') === '1') {
        var not = document.querySelector('[data-geri-yukleme-notu]');
        if (not) not.hidden = false;
        adresiTemizle(['geri']);
      }
      return;
    }

    // Adreste filtre yoksa kayıtlı tercihi doğrulayıp uygula.
    var kayitli;
    try { kayitli = JSON.parse(depo.getItem(FILTRE_ANAHTARI) || 'null'); } catch (hata) { kayitli = null; }
    if (!kayitli || typeof kayitli !== 'object') {
      depo.removeItem(FILTRE_ANAHTARI);
      return;
    }
    var yeni = new URLSearchParams();
    var gecerli = true;
    FILTRE_ALANLARI.forEach(function (ad) {
      var deger = typeof kayitli[ad] === 'string' ? kayitli[ad] : '';
      if (deger === '' || (ad === 'sirala' && deger === 'yeni')) return;
      if ((ad === 'tur' || ad === 'sirala') && secenekler(ad).indexOf(deger) === -1) gecerli = false;
      if ((ad === 'baslangic' || ad === 'bitis') && !tarihGecerliMi(deger)) gecerli = false;
      if (ad === 'q' && deger.length > 100) gecerli = false;
      yeni.set(ad, deger);
    });
    if (!gecerli || yeni.toString() === '') {
      depo.removeItem(FILTRE_ANAHTARI); // bozuk veya boş tercih kullanılmaz
      return;
    }
    yeni.set('geri', '1');
    window.location.replace(window.location.pathname + '?' + yeni.toString() + window.location.hash);
  }

  // ---------------------------------------------------------------------------
  // İstemci doğrulaması (asıl doğrulama sunucudadır)
  // ---------------------------------------------------------------------------
  function kmKurali(d, alan, ad) {
    if (d === '') return ad + ' boş bırakılamaz.';
    if (/^-\s*\d/.test(d)) return ad + ' negatif olamaz.';
    if (!/^\d{1,7}$/.test(d)) return ad + ' yalnızca rakamlardan oluşan bir tam sayı olmalıdır (ör. 12500).';
    if (alan.max && Number(d) > Number(alan.max)) return ad + ' çok büyük.';
    return null;
  }

  function etiketMetni(alan) {
    var tr = alan.closest('tr');
    var baslik = tr && tr.querySelector('th');
    return baslik ? baslik.firstChild.textContent.trim() : '';
  }

  var KURALLAR = {
    tur: function (d) { return d === '' ? 'Bakım türü seçilmelidir.' : null; },
    tarih: function (d, alan) {
      if (d === '') return 'Tarih boş bırakılamaz.';
      if (!tarihGecerliMi(d)) return 'Geçerli bir tarih girin (GG.AA.YYYY).';
      if (d > bugunIso()) return 'Bakım tarihi bugünden ileri olamaz.';
      if (alan.min && d < alan.min) return 'Bakım tarihi çok eski görünüyor.';
      return null;
    },
    km: function (d, alan) { return kmKurali(d, alan, 'Kilometre'); },
    guncel_km: function (d, alan) { return kmKurali(d, alan, 'Güncel kilometre'); },
    ucret: function (d) {
      if (d === '') return 'Ücret boş bırakılamaz. Ücretsiz işlemler için 0 yazın.';
      if (/^-\s*\d/.test(d)) return 'Ücret negatif olamaz.';
      if (!/^\d{1,7}([.,]\d{1,2})?$/.test(d)) return 'Ücret sayı olmalıdır; en fazla iki ondalık basamak kullanın (ör. 1250,50).';
      return null;
    },
    not: function (d, alan) {
      var sinir = Number(alan.getAttribute('maxlength')) || 1000;
      return d.length > sinir ? 'Not en fazla ' + sinir + ' karakter olabilir.' : null;
    },
    eposta: function (d) {
      if (d === '') return 'E-posta boş bırakılamaz.';
      return /^[^\s@]+@[^\s@]+$/.test(d) ? null : 'Geçerli bir e-posta adresi girin.';
    },
    parola: function (d) { return d === '' ? 'Parola boş bırakılamaz.' : null; },
    aralik_km: function (d, alan) {
      var ad = etiketMetni(alan);
      if (d === '') return ad + ': kilometre aralığı boş bırakılamaz.';
      if (/^-\s*\d/.test(d)) return ad + ': aralık negatif olamaz.';
      if (!/^\d{1,6}$/.test(d) || Number(d) < Number(alan.min) || Number(d) > Number(alan.max)) {
        return ad + ': aralık ' + Number(alan.min).toLocaleString('tr-TR') + ' ile ' + Number(alan.max).toLocaleString('tr-TR') + ' km arasında bir tam sayı olmalıdır.';
      }
      return null;
    },
    aralik_ay: function (d, alan) {
      if (d === '') return null;
      if (!/^\d{1,3}$/.test(d) || Number(d) < 1 || Number(d) > Number(alan.max)) {
        return etiketMetni(alan) + ': süre 1 ile ' + alan.max + ' ay arasında olmalı ya da boş bırakılmalıdır.';
      }
      return null;
    }
  };

  function kuralBul(alan) {
    return KURALLAR[alan.getAttribute && alan.getAttribute('data-kural')] || KURALLAR[alan.name] || null;
  }

  function hataGoster(alan, mesaj) {
    var grup = alan.type === 'radio' ? alan.closest('fieldset') : null;
    var hedef = grup || alan;
    var kutu = grup || alan.closest('.alan') || alan.parentNode;
    var kimlik = 'hata-' + alan.name;
    var p = document.getElementById(kimlik);
    if (mesaj) {
      if (!p) {
        p = document.createElement('p');
        p.className = 'alan-hatasi';
        p.id = kimlik;
        kutu.appendChild(p);
      }
      p.textContent = mesaj;
      hedef.setAttribute('aria-invalid', 'true');
      hedef.setAttribute('aria-describedby', kimlik);
    } else {
      if (p) p.remove();
      hedef.removeAttribute('aria-invalid');
      hedef.removeAttribute('aria-describedby');
    }
  }

  function alanDegeri(alan) {
    if (alan.type === 'radio') {
      var secili = alan.form.querySelector('input[name="' + alan.name + '"]:checked');
      return secili ? secili.value : '';
    }
    // Tarayıcı sayı alanına harf girilirse value boş döner; badInput ile ayırt edilir.
    return alan.validity && alan.validity.badInput ? '-geçersiz-' : (alan.value || '').trim();
  }

  function alaniDenetle(alan) {
    var kural = kuralBul(alan);
    if (!kural) return true;
    var mesaj = kural(alanDegeri(alan), alan);
    hataGoster(alan, mesaj);
    return mesaj === null;
  }

  function dogrulama() {
    hepsi('form[data-dogrula]').forEach(function (form) {
      form.addEventListener('submit', function (olay) {
        var ilkHatali = null;
        var denetlenen = {};
        Array.prototype.forEach.call(form.elements, function (alan) {
          if (!alan.name || !kuralBul(alan)) return;
          if (alan.type === 'radio') {
            if (denetlenen[alan.name]) return;
            denetlenen[alan.name] = true;
          }
          if (!alaniDenetle(alan) && !ilkHatali) ilkHatali = alan;
        });
        if (ilkHatali) {
          olay.preventDefault();
          ilkHatali.focus();
          return;
        }
        var dugme = form.querySelector('[data-gonder]');
        if (dugme) window.setTimeout(function () { dugme.setAttribute('aria-busy', 'true'); }, 0);
      });
      // Hatalı alan düzeltilirken mesaj yazma sırasında güncellenir.
      var yeniden = function (olay) {
        var alan = olay.target;
        var hedef = alan.type === 'radio' ? alan.closest('fieldset') : alan;
        if (hedef && hedef.getAttribute && hedef.getAttribute('aria-invalid') === 'true') alaniDenetle(alan);
      };
      form.addEventListener('input', yeniden);
      form.addEventListener('change', yeniden);
    });

    var ozet = document.querySelector('[data-hata-ozeti]');
    if (ozet) ozet.focus();
  }

  // ---------------------------------------------------------------------------
  // Not karakter sayacı, parola göster, yazdır
  // ---------------------------------------------------------------------------
  function kucukYardimcilar() {
    hepsi('textarea[data-sayac]').forEach(function (alan) {
      var deger = alan.closest('.alan').querySelector('[data-sayac-deger]');
      if (!deger) return;
      alan.addEventListener('input', function () { deger.textContent = String(alan.value.length); });
    });
    hepsi('[data-parola-goster]').forEach(function (dugme) {
      var alan = document.getElementById(dugme.getAttribute('aria-controls'));
      var metin = dugme.querySelector('.gorsel-gizli');
      dugme.addEventListener('click', function () {
        var goster = alan.type === 'password';
        alan.type = goster ? 'text' : 'password';
        dugme.setAttribute('aria-pressed', String(goster));
        if (metin) metin.textContent = goster ? 'Parolayı gizle' : 'Parolayı göster';
      });
    });
    hepsi('[data-yazdir]').forEach(function (dugme) {
      dugme.addEventListener('click', function () { window.print(); });
    });
  }

  // ---------------------------------------------------------------------------
  // Hareket: sayaçlar ve görünür olunca canlanan grafikler
  // ---------------------------------------------------------------------------
  function sayaclar() {
    var bicim = new Intl.NumberFormat('tr-TR');
    hepsi('[data-sayac-hedef]').forEach(function (el) {
      var hedef = Number(el.getAttribute('data-sayac-hedef'));
      var son = el.getAttribute('data-sayac-son') || '';
      if (!isFinite(hedef) || hareketAzalt.matches || hedef === 0) return;
      var sure = 900;
      var baslangic = null;
      var adim = function (zaman) {
        if (baslangic === null) baslangic = zaman;
        var t = Math.min(1, (zaman - baslangic) / sure);
        var e = 1 - Math.pow(1 - t, 3);
        el.textContent = bicim.format(Math.round(hedef * (0.82 + 0.18 * e))) + son;
        if (t < 1) window.requestAnimationFrame(adim);
      };
      window.requestAnimationFrame(adim);
    });
  }

  function canlandirmalar() {
    var hedefler = hepsi('[data-canlandir], [data-belir]');
    if (!hedefler.length) return;
    if (hareketAzalt.matches || !('IntersectionObserver' in window)) {
      hedefler.forEach(function (el) { el.classList.add('gorundu'); });
      return;
    }
    var gozlemci = new IntersectionObserver(function (girdiler) {
      girdiler.forEach(function (g) {
        if (g.isIntersecting) {
          g.target.classList.add('gorundu');
          gozlemci.unobserve(g.target);
        }
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.15 });
    hedefler.forEach(function (el) { gozlemci.observe(el); });
  }

  // ---------------------------------------------------------------------------
  // Fotoğraf: yüklemeden önce önizleme ve tarayıcıda küçültme.
  // Sunucu yine de tür, boyut ve içerik denetimi yapar ve yeniden kodlar.
  // ---------------------------------------------------------------------------
  function fotoYukleme() {
    var form = document.querySelector('[data-foto-formu]');
    if (!form) return;
    var girdi = form.elements.foto;
    var UZUN_KENAR = 1600;
    var ESIK = 1.5 * 1024 * 1024;

    function onizle(dosya) {
      var kutu = document.querySelector('.garaj-foto .arac-foto');
      if (!kutu) return;
      var resim = kutu.querySelector('img');
      if (!resim) {
        kutu.textContent = '';
        kutu.classList.remove('bos');
        resim = document.createElement('img');
        resim.alt = 'Seçilen fotoğrafın önizlemesi';
        kutu.appendChild(resim);
      }
      var adres = URL.createObjectURL(dosya);
      resim.onload = function () { URL.revokeObjectURL(adres); };
      resim.src = adres;
    }

    girdi.addEventListener('change', function () {
      var dosya = girdi.files && girdi.files[0];
      if (!dosya) return;
      onizle(dosya);
      if (!/^image\/(jpeg|png|webp)$/.test(dosya.type) || dosya.size <= ESIK || typeof createImageBitmap !== 'function' || typeof DataTransfer !== 'function') return;
      createImageBitmap(dosya, { imageOrientation: 'from-image' }).then(function (bit) {
        var oran = Math.min(1, UZUN_KENAR / Math.max(bit.width, bit.height));
        var tuval = document.createElement('canvas');
        tuval.width = Math.round(bit.width * oran);
        tuval.height = Math.round(bit.height * oran);
        tuval.getContext('2d').drawImage(bit, 0, 0, tuval.width, tuval.height);
        tuval.toBlob(function (blob) {
          if (!blob || blob.size >= dosya.size) return;
          var aktarim = new DataTransfer();
          aktarim.items.add(new File([blob], 'arac.jpg', { type: 'image/jpeg' }));
          girdi.files = aktarim.files;
        }, 'image/jpeg', 0.85);
      }).catch(function () { /* küçültülemezse özgün dosya gönderilir */ });
    });
    form.addEventListener('submit', function () {
      var kutu = document.querySelector('.garaj-foto .arac-foto');
      if (kutu) kutu.classList.add('yukleniyor');
    });
  }

  function baslat() {
    tema();
    acilirMenuler();
    toastlar();
    filtreTercihi();
    dogrulama();
    silmePenceresi();
    kucukYardimcilar();
    sayaclar();
    canlandirmalar();
    fotoYukleme();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', baslat);
  } else {
    baslat();
  }
})();
