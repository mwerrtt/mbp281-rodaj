// Rodaj logo üretici — gösterge işaretinin geometrisini hesaplar ve SVG dosyalarını yazar.
// Çalıştırma: node tasarim/logo/logo-uret.mjs   (yalnızca geliştirme aracı)
import { writeFileSync, mkdirSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const kok = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const R2 = (n) => Math.round(n * 100) / 100;
const nokta = (cx, cy, r, aci) => {
  const a = (aci * Math.PI) / 180;
  return [R2(cx + r * Math.cos(a)), R2(cy + r * Math.sin(a))];
};
// Halka dilimi: saat yönünde bas→bit açıları (SVG'de y aşağı, açı saat yönünde artar).
function dilim(cx, cy, dis, ic, bas, bit) {
  const sup = bit - bas;
  const buyuk = sup > 180 ? 1 : 0;
  const [x1, y1] = nokta(cx, cy, dis, bas);
  const [x2, y2] = nokta(cx, cy, dis, bit);
  const [x3, y3] = nokta(cx, cy, ic, bit);
  const [x4, y4] = nokta(cx, cy, ic, bas);
  return `M${x1} ${y1}A${dis} ${dis} 0 ${buyuk} 1 ${x2} ${y2}L${x3} ${y3}A${ic} ${ic} 0 ${buyuk} 0 ${x4} ${y4}Z`;
}
function ibre(cx, cy, aci, boy, kuyruk, yariGenislik) {
  const a = (aci * Math.PI) / 180;
  const d = [Math.cos(a), Math.sin(a)];
  const p = [-d[1], d[0]];
  const uc = [R2(cx + d[0] * boy), R2(cy + d[1] * boy)];
  const k = [R2(cx - d[0] * kuyruk), R2(cy - d[1] * kuyruk)];
  const b1 = [R2(cx + p[0] * yariGenislik), R2(cy + p[1] * yariGenislik)];
  const b2 = [R2(cx - p[0] * yariGenislik), R2(cy - p[1] * yariGenislik)];
  return `M${uc[0]} ${uc[1]}L${b1[0]} ${b1[1]}L${k[0]} ${k[1]}L${b2[0]} ${b2[1]}Z`;
}

// Gösterge: dış yarıçap 52 (yuvarlak biçim için ~2 birim optik taşma), halka kalınlığı 22.
// Alt boşluk 60° (60°→120°). Bant 316°→16°. İbre 304°: banda yaklaşıyor.
function gosterge({ kalin = false } = {}) {
  const cx = 52, cy = 50, dis = 52, ic = kalin ? 26 : 30;
  return {
    halka: [dilim(cx, cy, dis, ic, 120, 312), dilim(cx, cy, dis, ic, 20, 60)],
    bant: dilim(cx, cy, dis, ic, 316, 376),
    ibre: ibre(cx, cy, 304, kalin ? 24 : 27, kalin ? 7 : 6, kalin ? 7 : 5),
    gobek: { cx, cy, r: kalin ? 9 : 7.5 },
    genislik: 104,
  };
}

const HARF = {
  r: 'M0 0H76A31 31 0 0 1 76 62L110 100H80L48 62H26V100H0ZM26 20H74A11 11 0 0 1 74 42H26Z',
  d: 'M0 0H58A50 50 0 0 1 58 100H0ZM26 21H58A29 29 0 0 1 58 79H26Z',
  a: 'M0 100L38 0H72L110 100H82L73.64 78H36.36L28 100ZM43.96 58L55 28.95L66.04 58Z',
  j: 'M82 0H108V62A38 38 0 0 1 70 100H40A38 38 0 0 1 2 62V56H28V62A12 12 0 0 0 40 74H70A12 12 0 0 0 82 62Z',
};

function gostergeGrubu(g, renk, vurgu, x = 0) {
  return `<g transform="translate(${x} 0)">` +
    g.halka.map((d) => `<path fill="${renk}" d="${d}"/>`).join('') +
    `<path fill="${vurgu}" d="${g.bant}"/>` +
    `<path fill="${renk}" d="${g.ibre}"/>` +
    `<circle fill="${renk}" cx="${g.gobek.cx}" cy="${g.gobek.cy}" r="${g.gobek.r}"/></g>`;
}

function yatay(renk, vurgu, zemin) {
  const g = gosterge();
  // Harf aralıkları optik olarak ayarlandı (yuvarlak biçimlerin yanında daha dar).
  const x = { r: 0, o: 122, d: 240, a: 362, j: 484 };
  const govde =
    `<path fill="${renk}" fill-rule="evenodd" d="${HARF.r}"/>` +
    gostergeGrubu(g, renk, vurgu, x.o) +
    `<path fill="${renk}" fill-rule="evenodd" transform="translate(${x.d} 0)" d="${HARF.d}"/>` +
    `<path fill="${renk}" fill-rule="evenodd" transform="translate(${x.a} 0)" d="${HARF.a}"/>` +
    `<path fill="${renk}" fill-rule="evenodd" transform="translate(${x.j} 0)" d="${HARF.j}"/>`;
  const arka = zemin ? `<rect x="-40" y="-40" width="672" height="182" fill="${zemin}"/>` : '';
  const vb = zemin ? '-40 -40 672 182' : '0 -2 592 104';
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${vb}" role="img" aria-label="Rodaj"><title>Rodaj</title>${arka}${govde}</svg>\n`;
}

function isaret(renk, vurgu, zemin, { kalin = false, kenar = 0 } = {}) {
  const g = gosterge({ kalin });
  const boy = 104 + kenar * 2;
  const arka = zemin ? `<rect x="${-kenar}" y="${-kenar - 2}" width="${boy}" height="${boy}" rx="${kalin ? 14 : 0}" fill="${zemin}"/>` : '';
  return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${-kenar} ${-kenar - 2} ${boy} ${boy}" role="img" aria-label="Rodaj"><title>Rodaj</title>${arka}${gostergeGrubu(g, renk, vurgu)}</svg>\n`;
}

const KARBON = '#101010', BEYAZ = '#EDECE7', TURUNCU = '#FF5500';
const yaz = (yol, icerik) => { mkdirSync(dirname(join(kok, yol)), { recursive: true }); writeFileSync(join(kok, yol), icerik); };

yaz('tasarim/logo/rodaj-yatay-zeminli.svg', yatay(BEYAZ, TURUNCU, KARBON));
yaz('assets/img/logo/rodaj-yatay-acik.svg', yatay(BEYAZ, TURUNCU));
yaz('assets/img/logo/rodaj-yatay-koyu.svg', yatay(KARBON, TURUNCU));
yaz('assets/img/logo/rodaj-isaret.svg', isaret(BEYAZ, TURUNCU));
// Satır içi kullanım (PHP): metin rengi currentColor, bant turuncu.
yaz('assets/img/logo/rodaj-yatay-satir.svg', yatay('currentColor', TURUNCU));
yaz('assets/img/logo/rodaj-isaret-satir.svg', isaret('currentColor', TURUNCU));
yaz('assets/img/favicon.svg', isaret(BEYAZ, TURUNCU, KARBON, { kalin: true, kenar: 10 }));
// PHP tarafında satır içi kullanım için yollar (currentColor + vurgu sınıfı).
yaz('tasarim/logo/yollar.json', JSON.stringify({ gosterge: gosterge(), harf: HARF }, null, 2) + '\n');
console.log('Logo dosyaları yazıldı.');
