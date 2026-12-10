#!/usr/bin/env node
/**
 * Rodaj — üretici kataloğu toplama betiği (yalnızca geliştirme aracı; uygulama Node gerektirmez).
 *
 * Markaların resmî model sayfalarını başsız Chrome ile açar, sayfadaki <img>/<picture>
 * öğelerinden model adı, model yılı, renk ve ürün görseli adreslerini çıkarır, görselleri
 * yerel önbelleğe indirir. Erişim engeli (403, bot doğrulaması) olan siteler atlanır ve
 * kayda geçirilir; engel aşılmaya çalışılmaz.
 *
 *   node araclar/katalog/uretici-topla.mjs                 → bütün markalar
 *   node araclar/katalog/uretici-topla.mjs ktm yamaha      → yalnızca bu markalar
 *   node araclar/katalog/uretici-topla.mjs ktm --yenile    → kaydı sıfırdan topla
 *   node araclar/katalog/uretici-topla.mjs --indirme       → yalnızca sayfaları tara
 *
 * Kaldığı yerden devam eder: her sayfa ziyaretinden sonra araclar/katalog/uretici/veri/<marka>.json
 * yazılır; ziyaret edilmiş sayfalar ve indirilmiş görseller (adresin SHA-1 özetiyle adlandırılır)
 * tekrar istenmez. Ham görseller araclar/katalog/onbellek/ham/ altına iner ve depoya girmez.
 */
import { chromium } from 'playwright-core';
import { createHash } from 'node:crypto';
import fs from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { PROFILLER } from './uretici/profiller.mjs';

const KOK = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '../..');
const VERI = path.join(KOK, 'araclar/katalog/uretici/veri');
const HAM = path.join(KOK, 'araclar/katalog/onbellek/ham');
const SAYFA_ARASI_MS = 1500;
const GORSEL_ARASI_MS = 600;
const UST_BAYT = 30 * 1024 * 1024;

const argv = process.argv.slice(2);
const yenile = argv.includes('--yenile');
const indirme = argv.includes('--indirme');
const secilen = argv.filter(a => !a.startsWith('--'));
const profiller = PROFILLER.filter(p => secilen.length === 0 || secilen.includes(p.id));
if (profiller.length === 0) {
  console.error('Bilinmeyen marka. Seçenekler: ' + PROFILLER.map(p => p.id).join(', '));
  process.exit(1);
}

const bekle = ms => new Promise(r => setTimeout(r, ms));
const ozet = s => createHash('sha1').update(s).digest('hex');
async function oku(dosya) {
  try { return JSON.parse(await fs.readFile(dosya, 'utf8')); } catch { return null; }
}
async function yaz(dosya, veri) {
  const gecici = dosya + '.tmp';
  await fs.writeFile(gecici, JSON.stringify(veri, null, 1) + '\n');
  await fs.rename(gecici, dosya);
}
async function varMi(dosya) {
  try { await fs.access(dosya); return true; } catch { return false; }
}

async function sayfaAc(page, url) {
  const yanit = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const durum = yanit ? yanit.status() : 0;
  if (durum >= 400) {
    throw Object.assign(new Error(`HTTP ${durum}`), { durum });
  }
  await page.waitForTimeout(3000);
  // Tembel yüklenen görseller için sayfayı yavaşça kaydır.
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += 700) { scrollTo(0, y); await new Promise(r => setTimeout(r, 140)); }
    scrollTo(0, 0);
  });
  await page.waitForTimeout(800);
  return durum;
}

async function markaTopla(ctx, p) {
  const dosya = path.join(VERI, `${p.id}.json`);
  let kayit = yenile ? null : await oku(dosya);
  kayit ??= { id: p.id, marka: p.ad, site: p.site, kosullar: p.kosullar ?? null, not: p.not ?? null, listeler: p.listeler.map(l => l.url), toplama: null, durum: 'eksik', engel: [], modeller: [], ziyaret: {} };
  const page = await ctx.newPage();
  try {
    if (kayit.durum !== 'tamam') {
      // 1) Liste (kategori) sayfaları
      for (const liste of p.listeler) {
        if (kayit.ziyaret[liste.url]) continue;
        try {
          await sayfaAc(page, liste.url);
          const kartlar = await page.evaluate(p.kart, { kategori: liste.kategori ?? null, ...(p.kartArg ?? {}) });
          for (const k of kartlar) {
            const ayr = p.ayristir(k);
            if (!ayr || (p.dahil && !p.dahil(ayr))) continue;
            const anahtar = ayr.sayfa ?? `${ayr.ad}|${ayr.yil}`;
            let m = kayit.modeller.find(x => x.anahtar === anahtar);
            if (!m) {
              m = { anahtar, ad: ayr.ad, yil: ayr.yil ?? null, kategori: ayr.kategori ?? liste.kategori ?? null, cc: ayr.cc ?? null, sayfa: ayr.sayfa ?? liste.url, gorseller: [] };
              kayit.modeller.push(m);
            }
            m.kategori ??= ayr.kategori ?? liste.kategori ?? null;
            for (const g of ayr.gorseller ?? []) {
              if (!m.gorseller.some(x => x.url === g.url)) m.gorseller.push({ renk: g.renk ?? null, url: g.url, aci: g.aci ?? null });
            }
          }
          kayit.ziyaret[liste.url] = 'tamam';
          console.log(`  ${p.id}: liste ${liste.url} → ${kartlar.length} kart`);
        } catch (e) {
          kayit.ziyaret[liste.url] = 'hata: ' + e.message;
          if (e.durum === 403 || e.durum === 401) kayit.engel.push({ url: liste.url, durum: e.durum });
          console.log(`  ${p.id}: liste HATA ${liste.url}: ${e.message}`);
        }
        await yaz(dosya, kayit);
        await bekle(SAYFA_ARASI_MS);
      }
      // 2) Model sayfaları (renk seçenekleri ve motor hacmi)
      if (p.model) {
        for (const m of kayit.modeller) {
          if (!m.sayfa || kayit.ziyaret[m.sayfa]) continue;
          try {
            await sayfaAc(page, m.sayfa);
            const d = await page.evaluate(p.model, { ad: m.ad, yil: m.yil, ...(p.modelArg ?? {}) });
            const ayr = p.modelAyristir ? p.modelAyristir(d, m) : d;
            if (Number.isInteger(ayr.cc)) m.cc = ayr.cc;
            if (ayr.yil && !m.yil) m.yil = ayr.yil;
            if (Array.isArray(ayr.gorseller) && ayr.gorseller.length) {
              // Model sayfasındaki renk seçenekleri liste görselinin yerini alır.
              m.gorseller = [];
              for (const g of ayr.gorseller) if (!m.gorseller.some(x => x.url === g.url)) m.gorseller.push({ renk: g.renk ?? null, url: g.url, aci: g.aci ?? null });
            }
            kayit.ziyaret[m.sayfa] = 'tamam';
            console.log(`  ${p.id}: ${m.yil ?? '?'} ${m.ad} → ${m.gorseller.length} görsel, ${m.cc ?? '?'} cc`);
          } catch (e) {
            kayit.ziyaret[m.sayfa] = 'hata: ' + e.message;
            if (e.durum === 403 || e.durum === 401) kayit.engel.push({ url: m.sayfa, durum: e.durum });
            console.log(`  ${p.id}: model HATA ${m.sayfa}: ${e.message}`);
          }
          await yaz(dosya, kayit);
          await bekle(SAYFA_ARASI_MS);
        }
      }
      kayit.durum = 'tamam';
      kayit.toplama = new Date().toISOString().slice(0, 10);
      await yaz(dosya, kayit);
    }

    // 3) Görselleri indir (daha önce indirilenler atlanır)
    if (!indirme) {
      let yeni = 0;
      for (const m of kayit.modeller) {
        for (const g of m.gorseller) {
          // Göreli adresler (/storage/...) ürün sayfasına göre mutlak adrese çevrilir.
          try { g.url = new URL(g.url, m.sayfa ?? p.site).href; } catch { continue; }
          const uzanti = (g.url.match(/\.(png|webp|jpe?g|avif)(?:$|[?#])/i)?.[1] ?? 'img').toLowerCase().replace('jpeg', 'jpg');
          const hedef = path.join(HAM, `${ozet(g.url)}.${uzanti}`);
          g.ham = path.relative(KOK, hedef);
          if (await varMi(hedef)) { g.indirildi = true; continue; }
          try {
            const yanit = await ctx.request.get(g.url, { timeout: 60000, headers: { Referer: m.sayfa ?? p.site } });
            const tur = yanit.headers()['content-type'] ?? '';
            if (!yanit.ok()) throw new Error('HTTP ' + yanit.status());
            if (!tur.startsWith('image/')) throw new Error('görsel değil: ' + tur);
            const govde = await yanit.body();
            if (govde.length > UST_BAYT) throw new Error('çok büyük');
            await fs.writeFile(hedef + '.tmp', govde);
            await fs.rename(hedef + '.tmp', hedef);
            g.indirildi = true;
            g.tur = tur;
            yeni++;
          } catch (e) {
            g.indirildi = false;
            g.hata = e.message;
            console.log(`  ${p.id}: indirilemedi ${g.url}: ${e.message}`);
          }
          await bekle(GORSEL_ARASI_MS);
        }
      }
      await yaz(dosya, kayit);
      console.log(`  ${p.id}: ${yeni} yeni görsel indirildi`);
    }
  } finally {
    await page.close();
  }
  const g = kayit.modeller.reduce((t, m) => t + m.gorseller.length, 0);
  console.log(`${p.ad}: ${kayit.modeller.length} model kaydı, ${g} görsel${kayit.engel.length ? `, ${kayit.engel.length} engellenen sayfa` : ''}`);
}

await fs.mkdir(VERI, { recursive: true });
await fs.mkdir(HAM, { recursive: true });
const tarayici = await chromium.launch({ channel: 'chrome', headless: true });
const ctx = await tarayici.newContext({ viewport: { width: 1440, height: 1000 }, locale: 'en-GB' });
try {
  for (const p of profiller) {
    console.log(`→ ${p.ad}`);
    try { await markaTopla(ctx, p); } catch (e) { console.log(`${p.ad}: HATA ${e.message}`); }
  }
} finally {
  await tarayici.close();
}
