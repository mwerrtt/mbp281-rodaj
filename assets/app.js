/**
 * Rodaj — tarayıcı tarafı yardımcıları (framework yok).
 *
 * 1) localStorage: yalnızca son filtre tercihi { tur, baslangic, bitis } saklanır.
 *    Kimlik, oturum bilgisi, parola veya parola hash'i ASLA yazılmaz.
 * 2) İstemci doğrulaması: Türkçe mesajlarla hızlı geri bildirim. Asıl doğrulama sunucudadır.
 * 3) Silme onayı.
 */
(function () {
  'use strict';

  var FILTRE_ANAHTARI = 'rodaj.filtre.v1';
  var FILTRE_ALANLARI = ['tur', 'baslangic', 'bitis'];
  var TARIH_KALIBI = /^\d{4}-\d{2}-\d{2}$/;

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
    var ay = String(t.getMonth() + 1).padStart(2, '0');
    var gun = String(t.getDate()).padStart(2, '0');
    return t.getFullYear() + '-' + ay + '-' + gun;
  }

  // ---------------------------------------------------------------------------
  // 1) Filtre tercihi
  // ---------------------------------------------------------------------------
  function filtreTercihi() {
    var form = document.querySelector('[data-filtre-formu]');
    if (!form) return;
    var depo = depolama();
    if (!depo) return;

    var parametreler = new URLSearchParams(window.location.search);
    var turSecenekleri = Array.prototype.map.call(form.elements.tur.options, function (o) { return o.value; });

    function adresiTemizle(silinecekler) {
      silinecekler.forEach(function (ad) { parametreler.delete(ad); });
      var sorgu = parametreler.toString();
      window.history.replaceState(null, '', window.location.pathname + (sorgu ? '?' + sorgu : '') + window.location.hash);
    }

    // "Temizle" bağlantısı: kayıtlı tercihi sil.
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
        tercih[ad] = form.elements[ad].value || '';
        if (tercih[ad] !== '') bosMu = false;
      });
      if (bosMu) {
        depo.removeItem(FILTRE_ANAHTARI);
      } else {
        depo.setItem(FILTRE_ANAHTARI, JSON.stringify(tercih));
      }
      if (parametreler.get('geri') === '1') {
        var not = document.querySelector('[data-geri-yukleme-notu]');
        if (not) not.hidden = false;
        adresiTemizle(['geri']);
      }
      return;
    }

    // Adreste filtre yoksa kayıtlı tercihi doğrulayıp uygula.
    var kayitli;
    try {
      kayitli = JSON.parse(depo.getItem(FILTRE_ANAHTARI) || 'null');
    } catch (hata) {
      kayitli = null;
    }
    if (!kayitli || typeof kayitli !== 'object') {
      depo.removeItem(FILTRE_ANAHTARI);
      return;
    }
    var yeni = new URLSearchParams();
    var gecerli = true;
    FILTRE_ALANLARI.forEach(function (ad) {
      var deger = typeof kayitli[ad] === 'string' ? kayitli[ad] : '';
      if (deger === '') return;
      if (ad === 'tur' && turSecenekleri.indexOf(deger) === -1) gecerli = false;
      if (ad !== 'tur' && !tarihGecerliMi(deger)) gecerli = false;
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
  // 2) İstemci doğrulaması
  // ---------------------------------------------------------------------------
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
    parola: function (d) { return d === '' ? 'Parola boş bırakılamaz.' : null; }
  };

  function kmKurali(d, alan, ad) {
    if (d === '') return ad + ' boş bırakılamaz.';
    if (/^-\s*\d/.test(d)) return ad + ' negatif olamaz.';
    if (!/^\d{1,7}$/.test(d)) return ad + ' yalnızca rakamlardan oluşan bir tam sayı olmalıdır (ör. 12500).';
    if (alan.max && Number(d) > Number(alan.max)) return ad + ' çok büyük.';
    return null;
  }

  function hataGoster(alan, mesaj) {
    var kutu = alan.closest('.alan') || alan.parentNode;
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
      alan.setAttribute('aria-invalid', 'true');
      alan.setAttribute('aria-describedby', kimlik);
    } else {
      if (p) p.remove();
      alan.removeAttribute('aria-invalid');
      alan.removeAttribute('aria-describedby');
    }
  }

  function alaniDenetle(alan) {
    var kural = KURALLAR[alan.name];
    if (!kural) return true;
    // Tarayıcı sayı alanına harf girilirse value boş döner; badInput ile ayırt edilir.
    var deger = alan.validity && alan.validity.badInput ? '-geçersiz-' : (alan.value || '').trim();
    var mesaj = kural(deger, alan);
    hataGoster(alan, mesaj);
    return mesaj === null;
  }

  function dogrulama() {
    Array.prototype.forEach.call(document.querySelectorAll('form[data-dogrula]'), function (form) {
      form.addEventListener('submit', function (olay) {
        var ilkHatali = null;
        Array.prototype.forEach.call(form.elements, function (alan) {
          if (!alan.name || !KURALLAR[alan.name]) return;
          if (!alaniDenetle(alan) && !ilkHatali) ilkHatali = alan;
        });
        if (ilkHatali) {
          olay.preventDefault();
          ilkHatali.focus();
        }
      });
      // Hatalı alan düzeltilirken mesaj yazma sırasında güncellenir. ("change" olayı
      // alan terk edilirken tetiklendiği için mesaj silinince sayfa kayıyor ve
      // gönder düğmesine yapılan tıklama ıskalanıyordu.)
      var yeniden = function (olay) {
        if (olay.target.getAttribute && olay.target.getAttribute('aria-invalid') === 'true') alaniDenetle(olay.target);
      };
      form.addEventListener('input', yeniden);
      form.addEventListener('change', yeniden);
    });

    var ozet = document.querySelector('[data-hata-ozeti]');
    if (ozet) ozet.focus();
  }

  // ---------------------------------------------------------------------------
  // 3) Silme onayı
  // ---------------------------------------------------------------------------
  function silmeOnayi() {
    document.addEventListener('submit', function (olay) {
      var form = olay.target;
      if (form instanceof HTMLFormElement && form.hasAttribute('data-onay')) {
        if (!window.confirm(form.getAttribute('data-onay'))) olay.preventDefault();
      }
    });
  }

  function baslat() {
    filtreTercihi();
    dogrulama();
    silmeOnayi();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', baslat);
  } else {
    baslat();
  }
})();
