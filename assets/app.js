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
        // Tema değişimi yalnızca CSS renk geçişiyle yapılır. Aynı sayfa içi View Transition
        // kullanılmaz: kullanıcı hemen başka sayfaya geçerse tarayıcı o geçişi "invalid state"
        // ile iptal eder ve yarım kalmış (soluk) içerik sayfalar arası geçişte arkada görünür.
        if (!hareketAzalt.matches) kok.classList.add('tema-gecisi');
        if (secim === 'sistem') kok.removeAttribute('data-tema'); else kok.setAttribute('data-tema', secim);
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

    function kutuBul() {
      var kutu = form.parentNode.querySelector('.arac-foto');
      if (!kutu) {
        kutu = document.createElement('div');
        kutu.className = 'arac-foto kucuk';
        form.parentNode.insertBefore(kutu, form);
      }
      return kutu;
    }

    function onizle(dosya) {
      var kutu = kutuBul();
      var resim = kutu.querySelector('img');
      if (!resim) {
        resim = document.createElement('img');
        kutu.appendChild(resim);
      }
      resim.alt = 'Seçilen fotoğrafın önizlemesi';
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
      if (girdi.files && girdi.files[0]) kutuBul().classList.add('yukleniyor');
    });
  }

  // ---------------------------------------------------------------------------
  // Motosiklet kataloğu: marka seçimi modelleri süzer; model seçimi katalog
  // fotoğrafını, motor hacmini ve üretim yılı ipucunu gösterir. JavaScript
  // kapalıyken markaya göre gruplanmış tek model listesi çalışır.
  // ---------------------------------------------------------------------------
  function katalogSecimi() {
    var form = document.querySelector('[data-katalog-formu]');
    if (!form) return;
    var markaSec = form.querySelector('[data-marka-sec]');
    var modelSec = form.querySelector('[data-model-sec]');
    var elle = form.querySelector('[data-elle-giris]');
    var onizleme = form.querySelector('[data-katalog-onizleme]');
    var ipucu = form.querySelector('[data-yil-ipucu]');
    var yil = form.elements.yil;
    var cc = form.elements.motor_cc;
    var markaGirdi = form.elements.marka;
    var modelGirdi = form.elements.model;
    if (!markaSec || !modelSec) return;

    // Bütün seçenekler bir kez saklanır; marka değişince liste yeniden kurulur.
    var bosSecenek = modelSec.options[0];
    var tumSecenekler = hepsi('option[value]:not([value=""])', modelSec);

    function yilAraligi(o) {
      var bas = o.getAttribute('data-yil-bas');
      var bit = o.getAttribute('data-yil-bit');
      if (!bas) return '';
      return bit ? (bas === bit ? bas : bas + '–' + bit) : bas + ' ve sonrası';
    }

    function modelleriKur() {
      var marka = markaSec.value;
      var secili = modelSec.value;
      modelSec.textContent = '';
      modelSec.appendChild(bosSecenek);
      var uygun = tumSecenekler.filter(function (o) { return marka && o.getAttribute('data-marka') === marka; });
      uygun.forEach(function (o) { modelSec.appendChild(o); });
      modelSec.value = uygun.some(function (o) { return o.value === secili; }) ? secili : '';
      bosSecenek.textContent = !marka ? 'Önce marka seçin' : (uygun.length ? 'Listede yok, elle gireceğim' : 'Bu marka için katalogda model yok, elle girin');
      modelSec.disabled = !marka;
    }

    function modelGuncelle(kullaniciSecti) {
      var o = modelSec.options[modelSec.selectedIndex];
      var katalogda = o && o.value !== '';
      if (elle) elle.hidden = katalogda;
      if (katalogda) {
        if (markaGirdi) markaGirdi.value = o.getAttribute('data-marka');
        if (modelGirdi) modelGirdi.value = o.getAttribute('data-model');
        var ccDeger = o.getAttribute('data-cc');
        // Kullanıcı modeli değiştirdiğinde hacim yeni modelin katalog değerini alır;
        // sayfa açılışında ve katalogda hacmi olmayan modellerde kayıtlı değer korunur.
        // Yeni modelin hacmi katalogda yoksa önceki modelin hacmi taşınmaz; alan boşalır.
        if (kullaniciSecti && cc) {
          cc.value = ccDeger || '';
        }
        var aralik = yilAraligi(o);
        if (yil) {
          yil.min = o.getAttribute('data-yil-bas') || '1950';
        }
        var resmiYillar = o.getAttribute('data-yil-metni');
        if (ipucu) ipucu.textContent = aralik ? 'Üretim: ' + aralik + '. Model yılını girin.'
          : (resmiYillar ? 'Üreticinin sitesinde ' + resmiYillar + ' bulunuyor; önceki yılların üretim aralığı doğrulanamadı.' : 'Bu modelin üretim yılları doğrulanamadı.');
      } else {
        if (yil) yil.min = '1950';
        if (kullaniciSecti && markaGirdi && markaSec.value && markaSec.value !== '__diger') markaGirdi.value = markaSec.value;
        if (kullaniciSecti && markaGirdi && markaSec.value === '__diger' && tumSecenekler.some(function (x) { return x.getAttribute('data-marka') === markaGirdi.value; })) markaGirdi.value = '';
        if (ipucu) ipucu.textContent = 'Marka ve modeli aşağıya yazın.';
      }
      if (kullaniciSecti) surumleriGetir(katalogda ? o.value : '');
      if (!onizleme) return;
      var gorsel = katalogda ? o.getAttribute('data-gorsel') : null;
      if (gorsel) {
        onizlemeGoster(gorsel, o.getAttribute('data-marka') + ' ' + o.getAttribute('data-model'),
          (o.getAttribute('data-uretici') ? '' : 'Fotoğraf: ') + o.getAttribute('data-atif'), !!o.getAttribute('data-uretici'), o.dataset.renk);
      } else {
        onizlemeGoster(null, '', katalogda ? 'Bu model için katalog görseli yok; kendi fotoğrafınızı ekleyebilirsiniz.' : 'Katalogda olmayan motosikletler için kendi fotoğrafınızı ekleyebilirsiniz.', false);
      }
    }

    // Önizleme görseli yumuşak geçişle değişir: eski görsel solar, yenisi yüklenince belirir.
    var gecisSayaci = 0;
    function onizlemeGoster(src, ad, yaziMetni, uretici, surumBoyasi) {
      if (!onizleme) return;
      var resim = onizleme.querySelector('img');
      var yazi = onizleme.querySelector('figcaption');
      var bu = ++gecisSayaci;
      yazi.textContent = yaziMetni;
      onizleme.classList.toggle('uretici', !!uretici);
      var paletModeli = ad || (markaSec.value + ' ' + (modelSec.value || modelGirdi.value));
      motosikletPaleti(onizleme, null, paletModeli, '', surumBoyasi);
      if (!src) {
        onizleme.classList.add('bos');
        onizleme.classList.remove('degisiyor');
        resim.hidden = true;
        resim.removeAttribute('src');
        resim.alt = '';
        return;
      }
      if (resim.getAttribute('src') === src && !resim.hidden && resim.complete && resim.naturalWidth) {
        motosikletPaleti(onizleme, resim, paletModeli, '', surumBoyasi);
        onizleme.classList.remove('degisiyor');
        return;
      }
      onizleme.classList.add('degisiyor');
      var yeni = new Image();
      yeni.onerror = function () {
        if (bu === gecisSayaci) onizlemeGoster(null, '', 'Model görseli yüklenemedi.', false);
      };
      yeni.onload = function () {
        if (bu !== gecisSayaci) return;
        motosikletPaleti(onizleme, yeni, paletModeli, '', surumBoyasi);
        resim.src = src;
        resim.alt = ad + (uretici ? ' (üretici görseli)' : ' (katalog fotoğrafı)');
        resim.hidden = false;
        onizleme.classList.remove('bos');
        window.requestAnimationFrame(function () { onizleme.classList.remove('degisiyor'); });
      };
      yeni.src = src;
    }

    // Model yılı · renk sürümleri: model değişince sunucudan alınır (JavaScript kapalıyken
    // liste kayıtlı model için sunucuda üretilir).
    var surumSec = form.querySelector('[data-surum-sec]');
    var surumAlani = form.querySelector('[data-surum-alani]');
    var yilOnerileri = form.querySelector('[data-yil-onerileri]');
    var renk = form.elements.renk;
    var istekSayaci = 0;
    function surumleriKur(liste) {
      if (!surumSec) return;
      var ilk = surumSec.options[0];
      surumSec.textContent = '';
      surumSec.appendChild(ilk);
      liste.forEach(function (s) {
        var o = document.createElement('option');
        o.value = s.id;
        o.textContent = s.etiket;
        o.setAttribute('data-gorsel', s.gorsel);
        if (s.yil) o.setAttribute('data-yil', s.yil);
        if (s.renk) o.setAttribute('data-renk', s.renk);
        surumSec.appendChild(o);
      });
      surumSec.value = '';
      if (surumAlani) surumAlani.hidden = liste.length === 0;
      if (yilOnerileri) {
        yilOnerileri.textContent = '';
        liste.map(function (s) { return s.yil; }).filter(function (y, i, d) { return y && d.indexOf(y) === i; }).forEach(function (y) {
          var o = document.createElement('option');
          o.value = y;
          yilOnerileri.appendChild(o);
        });
      }
    }
    function surumleriGetir(id) {
      var bu = ++istekSayaci;
      surumleriKur([]);
      if (!id || !window.fetch) return;
      fetch('katalog-surum.php?model=' + encodeURIComponent(id), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (y) { return y.ok ? y.json() : { surumler: [] }; })
        .then(function (v) { if (bu === istekSayaci) surumleriKur(Array.isArray(v.surumler) ? v.surumler : []); })
        .catch(function () { if (bu === istekSayaci) surumleriKur([]); });
    }
    function surumGoster(secimDegisti) {
      var o = surumSec.options[surumSec.selectedIndex];
      var m = modelSec.options[modelSec.selectedIndex];
      if (!o || !o.value) { modelGuncelle(false); return; }
      if (secimDegisti && yil && o.getAttribute('data-yil')) yil.value = o.getAttribute('data-yil');
      if (secimDegisti && renk && o.getAttribute('data-renk')) renk.value = Array.from(o.getAttribute('data-renk')).slice(0, 30).join('');
      onizlemeGoster(o.getAttribute('data-gorsel'), m ? m.getAttribute('data-marka') + ' ' + m.getAttribute('data-model') : '',
        o.textContent + '. Görsel: ' + (m ? m.getAttribute('data-marka') : '') + ' resmî sitesi.', true, o.dataset.renk);
    }
    if (surumSec) {
      surumSec.addEventListener('change', function () { surumGoster(true); });
    }

    // Başlangıç: kayıtlı model varsa markası seçili gelir; elle girilmiş markayı da seç.
    if (!markaSec.value && markaGirdi && markaGirdi.value) {
      var eslesen = hepsi('option', markaSec).filter(function (x) { return x.value === markaGirdi.value; })[0];
      markaSec.value = eslesen ? eslesen.value : '__diger';
    }
    modelleriKur();
    modelGuncelle(false);
    if (surumSec && surumSec.value) surumGoster(false);
    markaSec.addEventListener('change', function () { modelleriKur(); modelGuncelle(true); });
    modelSec.addEventListener('change', function () { modelGuncelle(true); });
  }

  // Katalog veya kişisel görsel yüklenemezse sahnede hazırlanmış boş durum gösterilir.
  function aracGorseli() {
    hepsi('[data-arac-gorsel]').forEach(function (resim) {
      var sahne = resim.closest('[data-arac-sahne], .arac-foto');
      function kirik() { if (sahne) sahne.classList.add('gorsel-kirik'); }
      if (resim.complete && resim.naturalWidth === 0) kirik();
      resim.addEventListener('error', kirik);
    });
  }

  function garajBasligi() {
    var sahne = document.querySelector('[data-arac-sahne]');
    if (!sahne) return;
    var iz = sahne.querySelector('.sahne-iz');
    function iziSigdir() {
      if (!iz) return;
      var kutu = iz.querySelector('text').getBBox();
      if (kutu.width) iz.setAttribute('viewBox', [kutu.x - 3, kutu.y - 3, kutu.width + 6, kutu.height + 6].join(' '));
    }
    iziSigdir();
    if (document.fonts) document.fonts.ready.then(iziSigdir);

    var resim = sahne.querySelector('[data-arac-gorsel]');
    var ad = sahne.querySelector('.arac-model').textContent.trim();
    function guncelle() {
      motosikletPaleti(sahne, resim, ad, sahne.dataset.boya, sahne.dataset.surumBoyasi);
    }
    guncelle();
    if (resim) resim.addEventListener('load', guncelle);
  }

  function motosikletPaleti(alan, resim, model, boya, surumBoyasi) {
    function parlaklik(renk) {
      var kanallar = renk.map(function (n) {
        var v = n / 255;
        return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
      });
      return kanallar[0] * 0.2126 + kanallar[1] * 0.7152 + kanallar[2] * 0.0722;
    }
    function tonuAyarla(renk, acikTema) {
      var hedef = acikTema ? 0 : 255;
      var zemin = acikTema ? 0.84 : 0.0052;
      var ton = renk.slice();
      while ((Math.max(parlaklik(ton), zemin) + 0.05) / (Math.min(parlaklik(ton), zemin) + 0.05) < 4.5) {
        ton = ton.map(function (n) { return n + (hedef - n) * 0.08; });
      }
      return 'rgb(' + ton.map(Math.round).join(',') + ')';
    }
    function paletiYaz(ana, yardimci) {
      alan.style.setProperty('--boya-acik', tonuAyarla(ana, true));
      alan.style.setProperty('--boya-koyu', tonuAyarla(ana, false));
      alan.style.setProperty('--ikinci-acik', tonuAyarla(yardimci, true));
      alan.style.setProperty('--ikinci-koyu', tonuAyarla(yardimci, false));
    }

    // Fotoğrafı olmayan model de her açılışta aynı kimliği taşır.
    var boyalar = { 'sarı': [247,204,16], 'turuncu': [239,90,22], 'kırmızı': [213,46,48], 'mavi': [44,98,199], 'yeşil': [67,155,70], 'beyaz': [220,222,218], 'siyah': [45,48,50], 'gri': [133,140,144], 'mor': [141,81,172] };
    var kayit = (surumBoyasi || boya || '').toLocaleLowerCase('tr');
    var ceviri = { yellow: 'sarı', orange: 'turuncu', red: 'kırmızı', blue: 'mavi', green: 'yeşil', white: 'beyaz', black: 'siyah', grey: 'gri', gray: 'gri', purple: 'mor' };
    kayit = kayit.replace(/yellow|orange|red|blue|green|white|black|grey|gray|purple/g, function (ad) { return ceviri[ad]; });
    var eslesen = Object.keys(boyalar).find(function (ad) { return kayit.includes(ad); });
    var kimlik = 0;
    for (var i = 0; i < model.length; i++) kimlik = (Math.imul(kimlik, 31) + model.charCodeAt(i)) >>> 0;
    var tonlar = [[184,89,65], [59,128,163], [148,110,177], [78,146,109], [176,136,60], [66,139,143]];
    var temel = boyalar[eslesen] || tonlar[kimlik % tonlar.length];
    var ikinci = [121, 129, 134];
    if (resim && resim.complete && resim.naturalWidth) {
      var tuval = document.createElement('canvas');
      tuval.width = 64;
      tuval.height = 32;
      var ctx = tuval.getContext('2d');
      if (!ctx) { paletiYaz(temel, ikinci); return; }
      ctx.drawImage(resim, 0, 0, 64, 32);
      var veri = ctx.getImageData(10, 9, 45, 14).data;
      var gruplar = new Map();
      var opak = 0;
      for (var i = 0; i < veri.length; i += 4) {
        if (veri[i + 3] < 212) continue;
        opak++;
        var rgb = [veri[i], veri[i + 1], veri[i + 2]];
        var fark = Math.max.apply(null, rgb) - Math.min.apply(null, rgb);
        // Aynı boyanın gölgeli ve aydınlık piksellerini tek tonda topla.
        var aci = Math.atan2(Math.sqrt(3) * (rgb[1] - rgb[2]), 2 * rgb[0] - rgb[1] - rgb[2]);
        var renkli = fark >= 36;
        var anahtar = renkli ? (Math.round(aci * 9 / Math.PI) + 18) % 18 : 'gri-' + (rgb[0] >> 5);
        var grup = gruplar.get(anahtar) || { sayi: 0, agirlik: 0, renkli: renkli, toplam: [0, 0, 0] };
        grup.sayi++;
        grup.agirlik += fark + 1;
        rgb.forEach(function (n, kanal) { grup.toplam[kanal] += n; });
        gruplar.set(anahtar, grup);
      }
      var adaylar = Array.from(gruplar.values()).filter(function (g) { return g.sayi >= Math.max(3, opak * 0.01); });
      adaylar.sort(function (a, b) { return b.agirlik - a.agirlik; });
      function ortalama(grup) { return grup.toplam.map(function (n) { return n / grup.sayi; }); }
      if (adaylar.length) {
        var baskin = adaylar.find(function (g) { return g.renkli; }) || adaylar[0];
        if (eslesen && surumBoyasi) {
          var boyaRengi = boyalar[eslesen];
          function uzaklik(g) {
            var rgb = ortalama(g);
            return Math.hypot(rgb[0] - boyaRengi[0], rgb[1] - boyaRengi[1], rgb[2] - boyaRengi[2]);
          }
          var yakin = adaylar.slice().sort(function (a, b) { return uzaklik(a) - uzaklik(b); })[0];
          temel = uzaklik(yakin) < 115 ? ortalama(yakin) : boyaRengi;
        } else {
          temel = ortalama(baskin);
        }
        var farkli = adaylar.slice().sort(function (a, b) { return b.sayi - a.sayi; }).find(function (g) {
          var rgb = ortalama(g);
          return Math.hypot(rgb[0] - temel[0], rgb[1] - temel[1], rgb[2] - temel[2]) > 95;
        });
        if (farkli) ikinci = ortalama(farkli);
        var vurgu = ortalama(baskin);
        if (baskin.renkli && Math.hypot(vurgu[0] - temel[0], vurgu[1] - temel[1], vurgu[2] - temel[2]) > 95) ikinci = vurgu;
      }
    }
    paletiYaz(temel, ikinci);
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
    katalogSecimi();
    aracGorseli();
    garajBasligi();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', baslat);
  } else {
    baslat();
  }
})();
