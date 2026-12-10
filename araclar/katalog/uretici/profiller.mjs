/**
 * Rodaj — üretici sitesi profilleri. Her profil:
 *   listeler     resmî model listesi sayfaları ve Rodaj kategorisi
 *   kart(arg)    liste sayfasında çalışır; ürün kartlarını döndürür (tarayıcı içinde)
 *   ayristir(k)  kartı { ad, yil, sayfa, gorseller } biçimine çevirir (Node'da)
 *   model(arg)   isteğe bağlı; model sayfasında çalışır (renkler, motor hacmi)
 *   modelAyristir(d, m)  model sayfası sonucunu yorumlar
 * Seçiciler sitelerin herkese açık HTML'ine dayanır; site değişirse profil güncellenir.
 */

// --- Ortak yardımcılar --------------------------------------------------------

const RENKLER = [
  ['dark grey', 'Koyu gri'], ['dark gray', 'Koyu gri'], ['matt black', 'Mat siyah'], ['matte black', 'Mat siyah'],
  ['orange', 'Turuncu'], ['black', 'Siyah'], ['white', 'Beyaz'], ['grey', 'Gri'], ['gray', 'Gri'],
  ['blue', 'Mavi'], ['silver', 'Gümüş'], ['green', 'Yeşil'], ['red', 'Kırmızı'], ['yellow', 'Sarı'],
  ['purple', 'Mor'], ['brown', 'Kahverengi'], ['beige', 'Bej'], ['gold', 'Altın'], ['bronze', 'Bronz'],
  ['titanium', 'Titanyum'], ['carbon', 'Karbon'], ['sand', 'Kum'], ['khaki', 'Haki'], ['cyan', 'Turkuaz'],
];

/** Dosya adı ya da metindeki İngilizce renk sözcüğünü Türkçe adıyla döndürür (bulunamazsa null). */
export function renkBul(metin) {
  const parca = decodeURIComponent(String(metin)).toLowerCase().split(/[^a-z0-9]+/).filter(Boolean);
  const dizi = ' ' + parca.join(' ') + ' ';
  for (const [en, tr] of RENKLER) if (dizi.includes(' ' + en + ' ')) return tr;
  return null;
}

/**
 * Sayfadaki renk seçici sırası görsel sırasıyla aynıysa adında renk geçmeyen görsellere
 * seçicideki rengi verir. Dosya adından bulunan renkler sırayla çelişirse hiçbir şey yapmaz.
 */
export function renkleriEslestir(gorseller, secici) {
  if (secici.length === 0) return;
  if (gorseller.length === 1 && secici.length === 1) {
    gorseller[0].renk ??= secici[0];
    return;
  }
  if (gorseller.length !== secici.length) return;
  if (gorseller.some((g, i) => g.renk !== null && g.renk !== secici[i])) return;
  gorseller.forEach((g, i) => { g.renk ??= secici[i]; });
}

const yilBul = metin => {
  const m = String(metin).match(/(?:^|[^0-9])(20[12][0-9])(?:[^0-9]|$)/);
  return m ? Number(m[1]) : null;
};
const ccSayisi = s => {
  if (s == null) return null;
  const n = Math.round(Number(String(s).replace(/\s/g, '').replace(/[.,](?=\d{3}\b)/, '').replace(',', '.')));
  return Number.isFinite(n) && n >= 40 && n <= 3000 ? n : null;
};
const temizAd = (s, marka) => String(s).replace(new RegExp('\\b' + marka + '\\b', 'ig'), '')
  .replace(/\b20[12][0-9]\b/g, '').replace(/\|/g, ' ').replace(/\s+/g, ' ').trim();

/** Görsel dosya adı, modelin ayırt edici sayı ve sözcüklerini içeriyor mu? */
function adaUyar(url, ad) {
  const dosya = decodeURIComponent(url.split('/').pop()).toLowerCase();
  const sayilar = ad.match(/\d{2,4}/g) ?? [];
  for (const s of sayilar) if (!new RegExp('(^|[^0-9])' + s + '([^0-9]|$)').test(dosya)) return false;
  const sozcukler = ad.toLowerCase().split(/[^a-z]+/).filter(w => w.length >= 3);
  return sozcukler.every(w => dosya.includes(w));
}

// --- KTM grubu (KTM, Husqvarna, GASGAS): aynı site altyapısı -------------------
// Ürün görselleri "PHO_BIKE_90_RE_" (sağdan 90°, şeffaf PNG) adıyla Azure CDN'de durur.

function pierKart() {
  return [...document.querySelectorAll('img')]
    .filter(i => /PHO_BIKE_90_RE_/.test(i.currentSrc || i.src))
    .map(i => {
      const a = i.closest('a');
      return { baslik: i.alt || '', sayfa: a ? a.href.split('#')[0] : null, gorsel: (i.currentSrc || i.src).split('?')[0] };
    })
    .filter(k => k.sayfa && /\/models\/.+\.html$/.test(k.sayfa));
}

function pierModel() {
  const urls = [...new Set([...document.querySelectorAll('img, source')]
    .flatMap(i => [i.currentSrc, i.src, i.getAttribute('data-src')].filter(Boolean))
    .map(s => s.split('?')[0])
    .filter(s => /PHO_BIKE_90_RE_/.test(s)))];
  const t = document.body.innerText;
  const cc = t.match(/Displacement\s*\n?\s*([\d.,]+)\s*(?:cm³|cm3|cc)/i);
  const renkler = [...document.querySelectorAll('.models__color-option[data-color]')].map(e => e.getAttribute('data-color'));
  return { urls, cc: cc ? cc[1] : null, renkler };
}

function pierProfil({ id, ad, site, listeler, kosullar }) {
  return {
    id, ad, site, kosullar, listeler,
    kart: pierKart,
    ayristir(k) {
      const yil = yilBul(k.baslik) ?? yilBul(k.sayfa);
      const modelAdi = temizAd(k.baslik, ad).replace(/^GASGAS\s+/i, '');
      if (!modelAdi || !yil) return null;
      return { ad: modelAdi, yil, sayfa: k.sayfa, gorseller: [{ url: k.gorsel, renk: renkBul(k.gorsel), aci: 'sag' }] };
    },
    model: pierModel,
    modelAyristir(d, m) {
      const gorseller = d.urls.filter(u => adaUyar(u, m.ad)).map(u => ({ url: u, renk: renkBul(u), aci: 'sag' }));
      renkleriEslestir(gorseller, (d.renkler ?? []).map(renkBul));
      return { cc: ccSayisi(d.cc), gorseller };
    },
  };
}

// --- Yamaha Motor Europe -------------------------------------------------------
// Liste kartlarında model yılı başına bir stüdyo görseli (beyaz zemin, sağ ön çapraz):
// .../product-assets/<yıl>/<kod>/<yıl>-Yamaha-<kod>-EU-<Renk_Adı>-Studio-001-03_Mobile.jpg
// "_Mobile" eki kaldırılınca 2000 px özgün görsel gelir.

function yamahaKart() {
  return [...document.querySelectorAll('img')]
    .filter(i => /product-assets\/20\d\d\/.+-Studio-/.test(i.currentSrc || i.src))
    .map(i => {
      const a = i.closest('a');
      return { baslik: i.alt || '', sayfa: a ? a.href.split('#')[0] : null, gorsel: (i.currentSrc || i.src).split('?')[0] };
    })
    .filter(k => k.sayfa && /\/pdp\//.test(k.sayfa));
}

const yamaha = {
  id: 'yamaha', ad: 'Yamaha', site: 'https://www.yamaha-motor.eu/gb/en/',
  kosullar: 'https://www.yamaha-motor.eu/gb/en/legal-notice/',
  listeler: [
    { url: 'https://www.yamaha-motor.eu/gb/en/motorcycles/supersport/', kategori: 'spor' },
    { url: 'https://www.yamaha-motor.eu/gb/en/motorcycles/hyper-naked/', kategori: 'naked' },
    { url: 'https://www.yamaha-motor.eu/gb/en/motorcycles/sport-heritage/', kategori: 'klasik' },
    { url: 'https://www.yamaha-motor.eu/gb/en/motorcycles/sport-touring/', kategori: 'spor_touring' },
    { url: 'https://www.yamaha-motor.eu/gb/en/motorcycles/adventure/', kategori: 'adventure' },
    { url: 'https://www.yamaha-motor.eu/gb/en/motorcycles/125cc/', kategori: 'commuter' },
    { url: 'https://www.yamaha-motor.eu/gb/en/scooters/sport/', kategori: 'maxi_scooter' },
    { url: 'https://www.yamaha-motor.eu/gb/en/scooters/adventure/', kategori: 'maxi_scooter' },
    { url: 'https://www.yamaha-motor.eu/gb/en/scooters/125cc/', kategori: 'scooter' },
  ],
  kart: yamahaKart,
  ayristir(k) {
    const yil = Number(k.gorsel.match(/product-assets\/(20\d\d)\//)?.[1]) || null;
    const ad = k.baslik.replace(/^Yamaha\s+/i, '').replace(/\s+(motorcycles?|scooters?)$/i, '').trim();
    const renkAdi = k.gorsel.match(/-EU-(.+?)-Studio-/)?.[1]?.replace(/_/g, ' ') ?? null;
    if (!ad || !yil) return null;
    return { ad, yil, sayfa: k.sayfa, gorseller: [{ url: k.gorsel.replace(/_Mobile(\.jpg)$/i, '$1'), renk: renkAdi && renkAdi !== 'NA' ? renkAdi : null, aci: 'sag-on' }] };
  },
};

// --- Kawasaki Europe -----------------------------------------------------------
// Ürün görselleri PIM stüdyo arşivinde: ..._<renk kodu>_DA_RS_K.jpg (RS: sağ yan, RF: sağ ön).
// Liste küçük resminin "_jcr_content/renditions/..." eki atılınca 1920 px özgün dosya gelir.

function kawasakiKart() {
  return [...document.querySelectorAll('img')]
    .filter(i => /\/pim\/studio\//.test(i.currentSrc || i.src))
    .map(i => {
      const a = i.closest('a');
      return { baslik: i.alt || '', sayfa: a ? a.href.split('#')[0] : null, gorsel: (i.currentSrc || i.src).replace(/\/_jcr_content\/.*$/, '') };
    })
    .filter(k => k.sayfa && /_20\d\d\.html$/.test(k.sayfa));
}

function kawasakiModel() {
  const urls = [...new Set([...document.querySelectorAll('img, source')]
    .flatMap(i => [i.currentSrc, i.src, i.getAttribute('data-src'), ...(i.getAttribute('srcset') || '').split(',')].filter(Boolean))
    .map(v => v.trim().split(' ')[0].replace(/\/_jcr_content\/.*$/, ''))
    .filter(v => /\/pim\/studio\//.test(v) && /\.(jpe?g|png)$/i.test(v)))];
  const renkler = [...document.querySelectorAll('.productsummary__color-name')].map(e => e.textContent.trim()).filter(Boolean);
  return { urls, renkler: [...new Set(renkler)] };
}

const kawasaki = {
  id: 'kawasaki', ad: 'Kawasaki', site: 'https://www.kawasaki.eu/en.html',
  kosullar: 'https://www.kawasaki.eu/en/meta/legal_notice.html',
  listeler: ['Hypersport', 'Supersport_Sport', 'Supernaked', 'Sport_Tourer', 'Adventure_Tourer', 'Adventure', 'Retro_Sport', 'Classic', 'Urban_Cruiser', 'A2_Bikes']
    .map(k => ({ url: `https://www.kawasaki.eu/en/Motorcycles/${k}.html`, kategori: { Hypersport: 'spor', Supersport_Sport: 'spor', Supernaked: 'naked', Sport_Tourer: 'spor_touring', Adventure_Tourer: 'adventure', Adventure: 'adventure', Retro_Sport: 'klasik', Classic: 'klasik', Urban_Cruiser: 'cruiser', A2_Bikes: null }[k] })),
  kart: kawasakiKart,
  ayristir(k) {
    const yil = yilBul(k.sayfa);
    const ad = k.baslik.replace(/\|\s*20\d\d/, '').trim();
    if (!ad || !yil) return null;
    return { ad, yil, sayfa: k.sayfa, gorseller: [{ url: k.gorsel, renk: null, aci: 'sag-on' }] };
  },
  model: kawasakiModel,
  modelAyristir(d, m) {
    const yy = String(m.yil).slice(2);
    // Yalnızca bu model yılının stüdyo görselleri; renk kodu başına bir görsel (önce sağ yan, yoksa sağ ön).
    const yilin = d.urls.filter(u => new RegExp('_' + yy + '_?[A-Z]{2,3}\\d').test(u.split('/').pop()));
    const kodlar = new Map();
    for (const aci of ['RS', 'RF']) {
      for (const u of yilin) {
        const ad = u.split('/').pop();
        const kod = ad.match(/([A-Z]{2}\d)_?D_?A?_?(?:RS|RF)/)?.[1];
        if (kod && new RegExp('_' + aci + '_|D' + aci).test(ad) && !kodlar.has(kod)) kodlar.set(kod, u);
      }
    }
    const gorseller = [...kodlar.values()].map(u => ({ url: u, renk: null, aci: /RS/.test(u.split('/').pop()) ? 'sag' : 'sag-on' }));
    renkleriEslestir(gorseller, d.renkler ?? []);
    return { gorseller };
  },
  // Kategori atanmamış (A2) kayıtlar başka listede de varsa oradaki kategori kullanılır.
};

// --- Honda Türkiye -------------------------------------------------------------
// Model listesi tek sayfada; kart görselleri şeffaf PNG. Model sayfasındaki renk seçicide
// her renk için ayrı PNG (ör. /img/motosiklet/cl250/gray.png) ve Türkçe renk adı bulunur.

function hondaKart() {
  return [...document.querySelectorAll('img')]
    .filter(i => /\/img\/motosiklet\/modelImg\//.test(i.currentSrc || i.src))
    .map(i => {
      const a = i.closest('a');
      return { baslik: i.alt || '', sayfa: a ? a.href.split('#')[0] : null, gorsel: (i.currentSrc || i.src).split('?')[0] };
    })
    .filter(k => k.sayfa && /\/motosiklet\/modeller\/[a-z-]+\/[a-z0-9-]+$/.test(k.sayfa));
}

function hondaModel() {
  const t = document.body.innerText;
  const cc = t.match(/Motor Hacmi\s*\n+\s*([\d.,]+)\s*(?:cc|cm)/i);
  const urls = [...new Set([...document.querySelectorAll('img')]
    .flatMap(i => [i.currentSrc, i.src, i.getAttribute('data-src')].filter(Boolean))
    .map(v => v.split('?')[0])
    .filter(v => /\/img\/motosiklet\/[a-z0-9-]+\/[a-z0-9-]+\.png$/i.test(v) && !/modelImg|logo|banner|thumb|icon/i.test(v)))];
  const renkler = [...document.querySelectorAll('.cs-color-name')].map(e => e.textContent.trim()).filter(Boolean);
  return { urls, renkler, cc: cc ? cc[1] : null, yil: (document.title.match(/20[12]\d/) || [null])[0] };
}

const HONDA_KATEGORI = { scooter: 'scooter', 'big-scooter': 'maxi_scooter', naked: 'naked', adventure: 'adventure', sport: 'spor', 'super-sport': 'spor', touring: 'touring', 'sport-touring': 'spor_touring', cruiser: 'cruiser', 'off-road': 'enduro', 'mini-bike': 'commuter', 'cub': 'commuter', commuter: 'commuter' };

const honda = {
  id: 'honda', ad: 'Honda', site: 'https://www.honda.com.tr/motosiklet',
  kosullar: 'https://www.honda.com.tr/yasal-uyari',
  listeler: [{ url: 'https://www.honda.com.tr/motosiklet/modeller', kategori: null }],
  kart: hondaKart,
  ayristir(k) {
    const ad = k.baslik.replace(/^Honda\s+/i, '').trim();
    const seg = k.sayfa.match(/\/modeller\/([a-z-]+)\//)?.[1];
    if (!ad) return null;
    return { ad, yil: yilBul(k.gorsel.split('/').pop()), kategori: HONDA_KATEGORI[seg] ?? null, sayfa: k.sayfa, gorseller: [{ url: k.gorsel, renk: null, aci: 'sag-on' }] };
  },
  model: hondaModel,
  modelAyristir(d, m) {
    const gorseller = d.urls.map(u => ({ url: u, renk: null, aci: 'sag-on' }));
    renkleriEslestir(gorseller, d.renkler);
    // Renk görseli yoksa liste görseli kalır.
    return { cc: ccSayisi(d.cc), gorseller: gorseller.length ? gorseller : null };
  },
};

// --- Genel profil -----------------------------------------------------------------
// Liste sayfasında görsel adresi `gorsel` desenine, kart bağlantısı `sayfa` desenine uyan
// ürün kartlarını alır. srcset varsa en geniş aday seçilir. İsteğe bağlı model sayfası
// ziyareti renk görsellerini (`modelGorsel` deseni), renk adlarını (`renkSecici`) ve motor
// hacmini toplar.

function genelKart(arg) {
  const g = new RegExp(arg.gorsel, 'i');
  const s = arg.sayfa ? new RegExp(arg.sayfa, 'i') : null;
  const sonuc = [];
  for (const i of document.querySelectorAll('img')) {
    let src = i.currentSrc || i.src || '';
    if (!src || src.startsWith('data:')) src = i.getAttribute('data-lazy-src') || i.getAttribute('data-src') || src;
    try { src = new URL(src, location.href).href; } catch { continue; }
    let enIyi = 0;
    for (const parca of (i.getAttribute('srcset') || i.getAttribute('data-srcset') || '').split(',')) {
      const [u, w] = parca.trim().split(/\s+/);
      const n = parseInt(w, 10);
      if (u && n > enIyi) { enIyi = n; src = new URL(u, location.href).href; }
    }
    if (!g.test(src)) continue;
    const a = i.closest('a');
    const kart = i.closest(arg.kartSecici || 'a, li, article');
    sonuc.push({ baslik: (i.alt || '').trim(), metin: (kart ? kart.innerText : '').trim().slice(0, 160), sayfa: a ? a.href.split('#')[0] : null, gorsel: src });
  }
  return s ? sonuc.filter(k => k.sayfa && s.test(k.sayfa)) : sonuc;
}

function genelModel(arg) {
  const g = arg.modelGorsel ? new RegExp(arg.modelGorsel, 'i') : null;
  const urls = [];
  if (g) {
    for (const i of document.querySelectorAll('img, source')) {
      const adaylar = [i.currentSrc, i.src, i.getAttribute('data-src'), i.getAttribute('data-lazy')];
      let enIyi = 0;
      let secilen = null;
      for (const parca of (i.getAttribute('srcset') || i.getAttribute('data-srcset') || '').split(',')) {
        const [u, w] = parca.trim().split(/\s+/);
        const n = parseInt(w, 10) || 1;
        if (u && n >= enIyi) { enIyi = n; secilen = new URL(u, location.href).href; }
      }
      if (secilen) adaylar.unshift(secilen);
      const u = adaylar.find(v => v && g.test(v));
      if (u && !urls.includes(u)) urls.push(u);
    }
  }
  const renkler = arg.renkSecici ? [...new Set([...document.querySelectorAll(arg.renkSecici)].map(e => (e.getAttribute(arg.renkOznitelik || 'data-none') || e.textContent || '').trim()).filter(Boolean))] : [];
  const t = document.body.innerText;
  const cc = t.match(/(?:Displacement|Engine capacity|Cylinder capacity|Capacity|Motor hacmi|Silindir hacmi|Engine Displacement|Cubic capacity)\s*[:\n]?\s*(?:\n\s*)?([\d.,]{2,6})\s*(?:cc|cm³|cm3|ccm)/i);
  return { urls, renkler, cc: cc ? cc[1] : null, baslik: document.title };
}

/**
 * @param o.ad        marka adı
 * @param o.adTemizle (k) => model adı; varsayılan: alt metninden marka ve yıl atılır
 * @param o.yil       (k) => model yılı; varsayılan: görsel adresi, bağlantı ya da başlıktaki yıl
 */
function genelProfil(o) {
  return {
    id: o.id, ad: o.ad, site: o.site, kosullar: o.kosullar ?? null, not: o.not ?? null, listeler: o.listeler,
    kart: genelKart,
    kartArg: { gorsel: o.gorsel, sayfa: o.sayfa ?? null, kartSecici: o.kartSecici ?? null },
    ayristir(k) {
      const ad = (o.adTemizle ? o.adTemizle(k) : temizAd(k.baslik || k.metin.split('\n')[0], o.ad)).replace(/\s+/g, ' ').trim();
      if (!ad || ad.length > 40 || (o.haric && o.haric.test(ad))) return null;
      const yil = o.yil ? o.yil(k) : (yilBul(k.baslik) ?? yilBul(k.sayfa ?? '') ?? yilBul(decodeURIComponent(k.gorsel.split('/').pop())));
      const url = o.gorselDuzelt ? o.gorselDuzelt(k.gorsel) : k.gorsel;
      return { ad, yil, kategori: o.kategori ? o.kategori(k, ad) : null, sayfa: k.sayfa, gorseller: [{ url, renk: o.renk ? o.renk(k) : renkBul(k.gorsel.split('/').pop()), aci: o.aci ?? null }] };
    },
    model: o.modelGorsel || o.renkSecici || o.ccAl ? genelModel : null,
    modelArg: { modelGorsel: o.modelGorsel ?? null, renkSecici: o.renkSecici ?? null, renkOznitelik: o.renkOznitelik ?? null },
    modelAyristir(d, m) {
      let gorseller = d.urls.map(u => ({ url: o.gorselDuzelt ? o.gorselDuzelt(u) : u, renk: renkBul(u.split('/').pop()), aci: o.aci ?? null }));
      if (o.modelFiltre) gorseller = gorseller.filter(g => o.modelFiltre(g.url, m));
      if (o.modelIlk) gorseller = gorseller.slice(0, o.modelIlk);
      renkleriEslestir(gorseller, d.renkler.map(r => o.renkCevir ? o.renkCevir(r) : r));
      return { cc: ccSayisi(d.cc), gorseller: gorseller.length ? gorseller : null };
    },
  };
}

const sorgusuz = u => u.split('?')[0];
const slugAd = k => (k.sayfa ?? '').split('/').pop().replace(/\.html$/, '').toUpperCase();
const ilkSatir = k => (k.metin || '').split('\n').map(x => x.trim()).find(Boolean) || '';

const suzuki = genelProfil({
  id: 'suzuki', ad: 'Suzuki', site: 'https://www.suzuki.com.tr/tr/motosiklet/',
  kosullar: 'https://www.suzuki.com.tr/tr/yasal-uyari.html',
  listeler: [{ url: 'https://www.suzuki.com.tr/tr/motosiklet/modeller.html', kategori: null }],
  gorsel: '/asset/motosiklet/images/anasayfa/[a-z0-9-]+\\.webp',
  sayfa: '/tr/motosiklet/[a-z0-9-]+\\.html$',
  adTemizle: k => (k.baslik || slugAd(k)).replace(/^Suzuki\s+/i, ''),
  gorselDuzelt: sorgusuz,
  modelGorsel: '/renkler/suzuki-motor-\\d+\\.webp',
  renkSecici: '.renkler .nav-link p',
  aci: 'sag-on',
});

const cfmoto = genelProfil({
  id: 'cfmoto', ad: 'CFMoto', site: 'https://www.cfmoto.com.tr/',
  listeler: [{ url: 'https://www.cfmoto.com.tr/', kategori: null }],
  gorsel: '/images/urunler/menu/',
  sayfa: '/urunler/[a-z0-9-]+$',
  haric: /CFORCE|UFORCE|ZFORCE|traktör|^T\d|ATV|UTV|GOES|TERROX|Zeeho/i,
  adTemizle: k => k.baslik.replace(/^CFMOTO\s+/i, '').replace(/\(([^)]*)\)/g, (_, x) => ' ' + x.charAt(0) + x.slice(1).toLocaleLowerCase('tr')),
  kategori: (k, ad) => /NK\b/i.test(ad) ? 'naked' : /SR/i.test(ad) ? 'spor' : /CL-C/i.test(ad) ? 'cruiser' : /CL-X/i.test(ad) ? 'klasik' : /MT|DUAL/i.test(ad) ? 'adventure' : null,
  yil: () => null,
  renkSecici: '.js-color-txt',
  ccAl: true,
});

function symModel() {
  const urls = [...new Set([...document.querySelectorAll('img')].map(i => i.currentSrc || i.src).filter(v => /\/storage\/architecture\/.+\/colou?rs?\//i.test(v)))];
  const t = document.body.innerText;
  const cc = t.match(/Displacement\s*\n?\s*([\d.,]+)\s*c\.?c/i);
  return { urls, renkler: [], cc: cc ? cc[1] : null };
}
// SYM renk görsellerinin adı boya kodudur (BK-007U, WH, GY009C...); yalnızca baştaki
// renk kısaltması okunur.
const SYM_RENK = { BK: 'Siyah', WH: 'Beyaz', GY: 'Gri', SL: 'Gümüş', R: 'Kırmızı', RD: 'Kırmızı', BU: 'Mavi', BL: 'Mavi', BUP: 'Mavi', Y: 'Sarı', YL: 'Sarı', GN: 'Yeşil', G: 'Yeşil', OR: 'Turuncu', BR: 'Kahverengi', BE: 'Bej' };
function symRenk(u) {
  const ad = decodeURIComponent(u.split('/').pop()).replace(/\.[a-z]+$/i, '').replace(/^[A-Z0-9]+_(?=[A-Z])/, '');
  const kod = (ad.match(/^([A-Za-z]{1,3})(?=[-_\d]|$)/) || [])[1];
  return kod ? SYM_RENK[kod.toUpperCase()] ?? null : null;
}
const sym = {
  ...genelProfil({
    id: 'sym', ad: 'SYM', site: 'https://www.sym-global.com/',
    listeler: [{ url: 'https://www.sym-global.com/', kategori: 'scooter' }],
    gorsel: '/storage/architecture/.+/colou?rs?/',
    sayfa: '^https://www\\.sym-global\\.com/[a-z0-9-]+$',
    adTemizle: k => k.baslik.replace(/^SYM\s+/i, ''),
    yil: () => null,
  }),
  model: symModel,
  modelAyristir(d, m) {
    // Sayfadaki menü başka ürünlerin görsellerini de içerir; yalnızca aynı ürün klasörü.
    const klasor = m.gorseller[0]?.url.match(/product~\d+\/colou?rs?\//i)?.[0];
    const gorseller = klasor ? d.urls.filter(u => u.includes(klasor)).map(u => ({ url: u, renk: symRenk(u), aci: null })) : [];
    return { cc: ccSayisi(d.cc), gorseller: gorseller.length ? gorseller : null };
  },
};

const kymco = genelProfil({
  id: 'kymco', ad: 'Kymco', site: 'https://www.kymco.com.tr/tr/',
  listeler: [{ url: 'https://www.kymco.com.tr/tr/', kategori: 'scooter' }],
  gorsel: '/asset/images/modeller/(scooter|maxi-scooter|motosiklet)/[a-z0-9-]+/kymco-model\\.webp',
  sayfa: '/tr/[a-z0-9-]+\\.html$',
  adTemizle: k => k.baslik.replace(/^Kymco\s+/i, ''),
  kategori: k => /maxi/.test(k.gorsel) ? 'maxi_scooter' : /motosiklet/.test(k.gorsel) ? 'naked' : 'scooter',
  yil: () => null,
  gorselDuzelt: sorgusuz,
  modelGorsel: '/renkler/kymco-\\d+\\.webp',
  modelFiltre: (u, m) => u.includes('/' + (m.sayfa.split('/').pop().replace('.html', '')) + '/'),
});

const rks = genelProfil({
  id: 'rks', ad: 'RKS', site: 'https://www.rksmotor.com.tr/',
  listeler: [{ url: 'https://www.rksmotor.com.tr/', kategori: null }],
  gorsel: '/upload/',
  sayfa: '/model/[a-z0-9-]+\\.html$',
  adTemizle: k => k.baslik || slugAd(k),
  yil: () => null,
  haric: /BENDA|SFA|X300|RODOS|BLACKWOLF|OFFROAD/i,
  gorselDuzelt: u => u.replace('/upload/urunler/thumb/', '/upload/urunler/'),
  modelGorsel: '/upload/urunler/[a-z0-9-]+-\\d{8}-\\d{6}-\\d+\\.png$',
  modelFiltre: (u, m) => u.split('/').pop().startsWith(m.sayfa.split('/').pop().replace('.html', '') + '-'),
  modelIlk: 1,
});

function mondialModel(arg) {
  const t = document.body.innerText;
  const cc = t.match(/Silindir Hacmi\s*\n?\s*([\d.,]+)\s*cc/i);
  const urls = [];
  const renkler = [];
  for (const i of document.querySelectorAll('img')) {
    const alt = (i.alt || '').trim();
    const src = i.currentSrc || i.src || '';
    if (!/tsoftstatic\.com\/model/.test(src) || !alt.toLowerCase().startsWith(arg.ad.toLowerCase())) continue;
    const renk = alt.slice(arg.ad.length).trim();
    if (!renk || /^-\s*\d+$/.test(renk)) continue;
    const buyuk = src.replace(/-K\.webp$/, '-O.webp');
    if (!urls.includes(buyuk)) { urls.push(buyuk); renkler.push(renk); }
  }
  return { urls, renkler, cc: cc ? cc[1] : null };
}
const mondial = {
  ...genelProfil({
    id: 'mondial', ad: 'Mondial', site: 'https://www.mondialmotor.com.tr/',
    listeler: [
      { url: 'https://www.mondialmotor.com.tr/modeller/scooter', kategori: 'scooter' },
      { url: 'https://www.mondialmotor.com.tr/modeller/cub', kategori: 'commuter' },
      { url: 'https://www.mondialmotor.com.tr/modeller/touring', kategori: 'touring' },
      { url: 'https://www.mondialmotor.com.tr/modeller/cross', kategori: 'enduro' },
    ],
    gorsel: 'tsoftstatic\\.com/model',
    sayfa: '/model/[a-z0-9-]+$',
    adTemizle: k => k.baslik.replace(/^Mondial\s+/i, ''),
    yil: () => null,
    gorselDuzelt: u => u.replace(/-K\.webp$/, '-O.webp'),
  }),
  model: mondialModel,
  modelAyristir(d) {
    return { cc: ccSayisi(d.cc), gorseller: d.urls.length ? d.urls.map((u, i) => ({ url: u, renk: d.renkler[i] ?? null, aci: null })) : null };
  },
};

// --- Triumph (Türkiye sitesi; görseller Triumph'ın Cloudinary deposunda) -------------
// Model sayfalarında ailedeki her sürümün sağ yan (RHS) şeffaf PNG'si bulunur. Dosya adı
// "<Model>_MY<yy>_<Renk>_RHS..." biçimindedir; model, model yılı ve renk buradan okunur.

function triumphKart() {
  return [...document.querySelectorAll('img')]
    .map(i => i.currentSrc || i.src || '')
    .filter(u => /media\.triumphmotorcycles\.co\.uk\/.+_RHS[^/]*$/i.test(decodeURIComponent(u.split('?')[0])))
    .map(u => ({ gorsel: u.split('?')[0], baslik: decodeURIComponent(u.split('?')[0].split('/').pop()) }));
}
const TRIUMPH_KATEGORI = [[/street triple|speed triple|trident/i, 'naked'], [/tiger sport/i, 'spor_touring'], [/tiger/i, 'adventure'], [/scrambler/i, 'scrambler'], [/speed 400|speed twin|bonneville|thruxton|speedmaster|bobber/i, 'klasik'], [/rocket/i, 'cruiser'], [/daytona/i, 'spor']];
const triumphSayfa = y => 'https://www.triumphmotorcycles.com.tr/motorcycles/' + y;
const triumph = {
  id: 'triumph', ad: 'Triumph', site: 'https://www.triumphmotorcycles.com.tr/',
  not: 'triumphmotorcycles.co.uk ve bazı Türkiye sayfaları 403 döndürdü; bu sayfalar atlandı.',
  listeler: ['roadsters/street-triple/street-triple-765-rs', 'roadsters/trident/trident-660', 'roadsters/trident/trident-800', 'adventure/tiger-sport/tiger-sport-660', 'adventure/tiger-sport/tiger-sport-800-tour', 'adventure/tiger-1200/tiger-1200-gt-pro', 'classic/bonneville/bonneville-t100', 'classic/bonneville/bonneville-bobber', 'classic/scrambler/scrambler-900', 'classic/scrambler/scrambler-1200-x', 'classic/scrambler/scrambler-400-x', 'classic/speed/speed-400', 'classic/speed/speed-twin-1200', 'rocket-3/rocket-3-storm'].map(y => ({ url: triumphSayfa(y), kategori: null })),
  kart: triumphKart,
  ayristir(k) {
    const parca = k.baslik.replace(/\.png$/i, '').split('_');
    const my = parca.findIndex(x => /^MY\d{2}$/.test(x));
    if (my < 1) return null;
    const ad = parca.slice(0, my).join(' ').replace(/\s+/g, ' ').trim();
    const renkAd = parca[my + 1] && !/^RHS$/i.test(parca[my + 1]) ? parca[my + 1] : null;
    const url = k.gorsel.replace(/\/image\/upload\/.*?\/v\d+\//, '/image/upload/c_limit,w_1920/f_png/v1/');
    return { ad, yil: 2000 + Number(parca[my].slice(2)), kategori: (TRIUMPH_KATEGORI.find(([r]) => r.test(ad)) || [null, null])[1], sayfa: null, gorseller: [{ url, renk: renkBul(renkAd ?? '') ?? renkAd, aci: 'sag' }] };
  },
};

// --- MV Agusta: üst menüde her sürümün şeffaf PNG'si; özgün dosya /media/<id>/main.png --
function mvKart() {
  return [...document.querySelectorAll('img')]
    .filter(i => /\/media\/[0-9a-f-]+\/conversions\/main-m\.png/.test(i.src))
    .map(i => {
      const a = i.closest('a');
      return { baslik: (i.alt || '').trim(), sayfa: a ? a.href.split('#')[0] : null, gorsel: i.src.replace(/\/conversions\/main-m\.png$/, '/main.png') };
    });
}
const MV_AILE = { rush: ['Rush', 'naked'], brutale: ['Brutale', 'naked'], dragster: ['Dragster', 'naked'], 'turismo-veloce': ['Turismo Veloce', 'spor_touring'], superveloce: ['Superveloce', 'spor'], 'enduro-veloce': ['Enduro Veloce', 'adventure'], 'lucky-explorer': ['Lucky Explorer', 'adventure'], f3: ['F3', 'spor'] };
const mvagusta = {
  id: 'mvagusta', ad: 'MV Agusta', site: 'https://www.mvagusta.com/tr/en',
  listeler: [{ url: 'https://www.mvagusta.com/tr/en/models', kategori: null }],
  kart: mvKart,
  ayristir(k) {
    const aile = Object.keys(MV_AILE).find(a => (k.sayfa ?? '').includes('/product/' + a + '/'));
    if (!aile || !k.baslik) return null;
    const [aileAd, kategori] = MV_AILE[aile];
    const alt = k.baslik.toLowerCase().replace(/\b\w/g, c => c.toUpperCase());
    const ad = alt.toLowerCase().startsWith(aileAd.toLowerCase()) ? alt : `${aileAd} ${alt}`;
    // Ürün adresindeki "-25" eki model yılını belirtir (1000-rs-25 → 2025).
    const ek = k.sayfa.match(/-(2\d)$/);
    return { ad, yil: ek ? 2000 + Number(ek[1]) : null, kategori, sayfa: null, gorseller: [{ url: k.gorsel, renk: null, aci: 'sag' }] };
  },
};

// --- Indian (ABD sitesi): görsel yolu /<aile>/<yıl>/colours/<sürüm>/<renk>/... ---------
function indianKart() {
  return [...document.querySelectorAll('img')]
    .filter(i => i.alt && /\/assets\/images\/motorcycles\//.test(i.currentSrc || i.src))
    .map(i => ({ baslik: i.alt.trim(), gorsel: (i.currentSrc || i.src).split('?')[0], sayfa: null }));
}
const indian = {
  id: 'indian', ad: 'Indian', site: 'https://www.indianmotorcycle.com/en-us/',
  listeler: [{ url: 'https://www.indianmotorcycle.com/en-us/motorcycles/', kategori: null }],
  kart: indianKart,
  ayristir(k) {
    const yol = k.gorsel.match(/\/motorcycles\/([a-z-]+)\/[a-z0-9-]+\/(20\d\d)\/(?:colours\/[a-z0-9-]+\/([a-z0-9-]+)\/)?/);
    if (!yol) return null;
    const ad = k.baslik.replace(/^20\d\d\s+/, '').replace(/^Indian\s+/i, '').replace(/\s+motorcycle.*$/i, '').trim();
    if (!ad || ad.length > 40) return null;
    const kategori = { cruiser: 'cruiser', bagger: 'touring', touring: 'touring', 'dark-horse': 'cruiser' }[yol[1]] ?? 'cruiser';
    const renkAd = yol[3] ? yol[3].replace(/-/g, ' ') : null;
    // Yol yılı içerik klasörüdür; dosya adındaki yıl görselin model yılıdır.
    const yil = yilBul(k.gorsel.split('/').pop()) ?? Number(yol[2]);
    return { ad, yil, kategori, sayfa: null, gorseller: [{ url: k.gorsel, renk: renkAd ? (renkBul(renkAd) ?? renkAd) : null, aci: 'sag' }] };
  },
};

// --- Harley-Davidson (Birleşik Krallık sitesi) ---------------------------------------
// Menü görselinin alt metni "2027-street-bob-m74lc-motorcycle-nav" biçimindedir. Model
// sayfasındaki "-motorcycle-01.jpg" beyaz zeminli tam yan stüdyo görselidir.
const harley = {
  ...genelProfil({
    id: 'harley', ad: 'Harley-Davidson', site: 'https://www.harley-davidson.com/gb/en/',
    listeler: [{ url: 'https://www.harley-davidson.com/gb/en/motorcycles/index.html', kategori: null }],
    gorsel: 'ctfasset/.+-motorcycle-nav\\.jpg',
    sayfa: '/gb/en/motorcycles/[a-z0-9-]+\\.html$',
    adTemizle: k => k.baslik.replace(/^20\d\d-/, '').replace(/-[a-z]\d{2}[a-z]*-motorcycle-nav$/i, '').replace(/-motorcycle-nav$/i, '').replace(/-/g, ' ').replace(/\b\w/g, c => c.toUpperCase()).replace(/\bSt\b/, 'ST').replace(/\bCvo\b/, 'CVO').replace(/\bX\b/g, 'X'),
    kategori: (k, ad) => /glide|king|ultra|tri /i.test(ad) ? 'touring' : /pan america/i.test(ad) ? 'adventure' : /sprint|x 440|x440/i.test(ad) ? 'naked' : 'cruiser',
    modelGorsel: '-motorcycle-01\\.jpg',
    modelIlk: 1,
    aci: 'sag',
  }),
};

// --- Bajaj (Hindistan sitesi): model sayfasındaki 360° karelerin ilki tam yan görünüm --
function bajajKart() {
  return [...new Set([...document.querySelectorAll('a')].map(a => a.href.split('?')[0]).filter(h => /\/bikes\/[a-z-]+\/[a-z0-9-]+$/.test(h)))]
    .map(h => ({ sayfa: h, baslik: '', gorsel: '' }));
}
function bajajModel() {
  const t = document.body.innerText;
  const cc = t.match(/Displacement\s*\n?\s*([\d.,]+)\s*cc/i);
  const urls = [...new Set([...document.querySelectorAll('img')].map(i => (i.currentSrc || i.src).split('?')[0]).filter(u => /sitecorecontenthub\.cloud\/api\/public\/content\/prod-\d+-[a-z0-9-]+-0?1$/.test(u)))];
  return { urls, renkler: [], cc: cc ? cc[1] : null };
}
const bajaj = {
  id: 'bajaj', ad: 'Bajaj', site: 'https://www.bajajauto.com/',
  listeler: [{ url: 'https://www.bajajauto.com/bikes', kategori: null }],
  kart: bajajKart,
  ayristir(k) {
    const slug = k.sayfa.split('/').pop().replace(/^bajaj-/, '');
    const ad = slug.replace(/-ng04$/, '').split('-').map(x => /^(ns|rs|n|f|cx|ct)\d*[a-z]*$/.test(x) || /\d/.test(x) ? x.toUpperCase() : x[0].toUpperCase() + x.slice(1)).join(' ');
    const kategori = /avenger/.test(slug) ? 'cruiser' : /platina|ct-|freedom|pulsar-1[25]0/.test(slug) ? 'commuter' : /rs200|220f/.test(slug) ? 'spor' : /dominar/.test(slug) ? 'spor_touring' : 'naked';
    return { ad, yil: null, kategori, sayfa: k.sayfa, gorseller: [] };
  },
  model: bajajModel,
  modelAyristir(d) {
    const gorseller = d.urls.map(u => {
      const r = u.split('/').pop().replace(/^prod-\d+-/, '').replace(/-0?1$/, '');
      return { url: u, renk: renkBul(r.replace(/-/g, ' ')), aci: 'sag-on' };
    });
    return { cc: ccSayisi(d.cc), gorseller: gorseller.length ? gorseller : null };
  },
};

// --- BMW Motorrad Türkiye ----------------------------------------------------------------
// Görseller sayfada blob: adresiyle gösterilir; gerçek CDN adresi tarayıcının kaynak
// zamanlama listesinde (performance API) görünür. Yapılandırıcı görseli tam yan stüdyo
// çekimidir (BMW motosikletleri sola bakar; görsel çevrilmez).
function bmwKart() {
  return [...new Set([...document.querySelectorAll('a')].map(a => a.href.split('?')[0].split('#')[0]).filter(h => /\/tr\/models\/[a-z-]+\/[a-z0-9-]+\.html$/.test(h)))]
    .map(h => ({ sayfa: h, baslik: '', gorsel: '' }));
}
function bmwModel() {
  const kaynak = performance.getEntriesByType('resource').map(e => e.name.split('?')[0]);
  const urls = [...new Set(kaynak.filter(u => /\/softconfigurator\/[^/]+-softconfigurator\.jpg/.test(u)).map(u => u.replace(/\.asset\.\d+\.jpg.*$/, '')))];
  const t = document.body.innerText;
  const cc = t.match(/(?:Silindir hacmi|Motor hacmi)\s*\n?\s*([\d.,]+)\s*(?:cc|cm)/i);
  return { urls, renkler: [], cc: cc ? cc[1] : null };
}
const BMW_KATEGORI = { adventure: 'adventure', sport: 'spor', roadster: 'naked', tour: 'touring', heritage: 'klasik', 'urban-mobility': 'scooter' };
const bmw = {
  id: 'bmw', ad: 'BMW Motorrad', site: 'https://www.bmw-motorrad.com.tr/tr/home.html',
  listeler: [{ url: 'https://www.bmw-motorrad.com.tr/tr/models/bmw-motorrad-modelleri.html', kategori: null }],
  kart: bmwKart,
  ayristir(k) {
    const [, kat, slug] = k.sayfa.match(/\/models\/([a-z-]+)\/([a-z0-9-]+)\.html$/);
    if (!BMW_KATEGORI[kat] || /modelleri|compare|karsilastir/.test(slug)) return null;
    const ad = slug.split('-').map((x, i) => i === 0 ? x.replace(/^([a-z]+)(\d+)([a-z]*)$/, (_, a, b, c) => [a.toUpperCase(), b, c.toUpperCase()].filter(Boolean).join(' ')) : x[0].toUpperCase() + x.slice(1)).join(' ');
    return { ad, yil: null, kategori: BMW_KATEGORI[kat], sayfa: k.sayfa, gorseller: [] };
  },
  model: bmwModel,
  modelAyristir(d) {
    const gorseller = d.urls.map(u => ({ url: u, renk: null, aci: 'sol' }));
    const yil = d.urls.map(u => u.match(/\/(20\d\d)(?:-\d)?\//)).find(Boolean);
    return { cc: ccSayisi(d.cc), yil: yil ? Number(yil[1]) : null, gorseller: gorseller.length ? gorseller : null };
  },
};

// --- Profiller -----------------------------------------------------------------

export const PROFILLER = [
  yamaha,
  kawasaki,
  honda,
  suzuki,
  cfmoto,
  sym,
  kymco,
  rks,
  mondial,
  triumph,
  mvagusta,
  indian,
  harley,
  bajaj,
  bmw,
  pierProfil({
    id: 'ktm', ad: 'KTM', site: 'https://www.ktm.com/en-int.html',
    kosullar: 'https://www.ktm.com/en-int/legal/imprint.html',
    listeler: [
      { url: 'https://www.ktm.com/en-int/models/naked-bike.html', kategori: 'naked' },
      { url: 'https://www.ktm.com/en-int/models/supersport.html', kategori: 'spor' },
      { url: 'https://www.ktm.com/en-int/models/sports-tourer.html', kategori: 'spor_touring' },
      { url: 'https://www.ktm.com/en-int/models/adventure.html', kategori: 'adventure' },
      { url: 'https://www.ktm.com/en-int/models/supermoto.html', kategori: 'supermoto' },
      { url: 'https://www.ktm.com/en-int/models/dual-sport.html', kategori: 'enduro' },
      { url: 'https://www.ktm.com/en-int/models/enduro.html', kategori: 'enduro' },
    ],
  }),
  pierProfil({
    id: 'husqvarna', ad: 'Husqvarna', site: 'https://www.husqvarna-motorcycles.com/en-int.html',
    kosullar: 'https://www.husqvarna-motorcycles.com/en-int/legal/imprint.html',
    listeler: [
      { url: 'https://www.husqvarna-motorcycles.com/en-int/models/naked.html', kategori: 'naked' },
      { url: 'https://www.husqvarna-motorcycles.com/en-int/models/travel.html', kategori: 'adventure' },
      { url: 'https://www.husqvarna-motorcycles.com/en-int/models/supermoto.html', kategori: 'supermoto' },
      { url: 'https://www.husqvarna-motorcycles.com/en-int/models/enduro.html', kategori: 'enduro' },
    ],
  }),
  pierProfil({
    id: 'gasgas', ad: 'GasGas', site: 'https://www.gasgas.com/en-int.html',
    kosullar: 'https://www.gasgas.com/en-int/legal/imprint.html',
    listeler: [
      { url: 'https://www.gasgas.com/en-int/models/motorcycles.html', kategori: 'enduro' },
    ],
  }),
];
