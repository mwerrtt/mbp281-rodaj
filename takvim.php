<?php
/**
 * Rodaj — bakım takvimi.
 * Seçilen ayda yapılan bakımlar ve tahmini bakım günleri. Tahmin; süre
 * aralığından ve (en az 30 günlük veri varsa) günlük ortalama km'den gelir.
 * Veri yetersizse tarih uydurulmaz; bu bakımlar ajandada ayrıca listelenir.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$b = uygulama_baglami($kullanici);

$ay = is_string($_GET['ay'] ?? null) ? $_GET['ay'] : substr($b['bugun'], 0, 7);
$ayTarihi = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ay) ? DateTimeImmutable::createFromFormat('!Y-m-d', $ay . '-01') : false;
if ($ayTarihi === false || (int) $ayTarihi->format('Y') < 1950 || (int) $ayTarihi->format('Y') > 2100) {
    $ay = substr($b['bugun'], 0, 7);
    $ayTarihi = DateTimeImmutable::createFromFormat('!Y-m-d', $ay . '-01');
}
$onceki = $ayTarihi->modify('-1 month')->format('Y-m');
$sonraki = $ayTarihi->modify('+1 month')->format('Y-m');
$izgara = takvim_izgarasi($ay);
$olaylar = takvim_olaylari($b['kayitlar'], $b['durumlar'], $b['gunluk_km'], $ay, $b['bugun']);
$ayBasligi = ay_adi((int) $ayTarihi->format('n')) . ' ' . $ayTarihi->format('Y');

// Ajanda: bütün türlerin tahmini tarihleri (bugünden itibaren), tahminsizler ayrı.
$ajanda = [];
$tahminsiz = [];
foreach (durumlari_onem_sirala($b['durumlar']) as $d) {
    $t = tahmini_bakim_tarihi($d, $b['gunluk_km'], $b['bugun']);
    if ($t !== null) {
        $ajanda[] = ['tarih' => $t, 'd' => $d];
    } else {
        $tahminsiz[] = $d;
    }
}
usort($ajanda, static fn(array $x, array $y): int => $x['tarih'] <=> $y['tarih']);

sayfa_basi('Bakım takvimi', 'takvim', true, $b);
?>
<div class="sayfa-baslik">
  <div>
    <h1>Bakım takvimi</h1>
    <p>Yapılan bakımlar ve tahmini bakım günleri. <?= $b['gunluk_km'] !== null ? 'Tahminler günde ortalama ' . e(number_format($b['gunluk_km'], 0, ',', '.')) . ' km kullanımınıza göre.' : 'Km tahmini için en az ' . TAHMIN_EN_AZ_GUN . ' günlük kilometre verisi gerekiyor; şimdilik yalnızca süre aralıkları kullanılıyor.' ?></p>
  </div>
</div>

<section aria-labelledby="ay-baslik">
  <div class="takvim-ust">
    <h2 id="ay-baslik" aria-live="polite"><?= e($ayBasligi) ?></h2>
    <nav class="takvim-gezinme" aria-label="Ay seçimi">
      <a class="ikon-dugme" href="takvim.php?ay=<?= e($onceki) ?>"><?= ikon('sol') ?><span class="gorsel-gizli">Önceki ay</span></a>
      <a class="dugme dugme-kucuk" href="takvim.php">Bu ay</a>
      <a class="ikon-dugme" href="takvim.php?ay=<?= e($sonraki) ?>"><?= ikon('sag') ?><span class="gorsel-gizli">Sonraki ay</span></a>
    </nav>
  </div>
  <p class="cetvel-not takvim-lejant"><span class="olay olay-yapildi"><span class="durum-isaret" aria-hidden="true"></span>Yapılan bakım</span><span class="olay olay-planlandi"><span class="durum-isaret" aria-hidden="true"></span>Tahmini bakım günü</span></p>
  <table class="takvim">
    <caption class="gorsel-gizli"><?= e($ayBasligi) ?> bakım takvimi</caption>
    <thead><tr><?php foreach (['Pzt' => 'Pazartesi', 'Sal' => 'Salı', 'Çar' => 'Çarşamba', 'Per' => 'Perşembe', 'Cum' => 'Cuma', 'Cmt' => 'Cumartesi', 'Paz' => 'Pazar'] as $kisa => $uzun): ?><th scope="col"><abbr title="<?= e($uzun) ?>"><?= e($kisa) ?></abbr></th><?php endforeach; ?></tr></thead>
    <tbody>
      <?php foreach ($izgara as $hafta): ?>
      <tr>
        <?php foreach ($hafta as $gun): ?>
        <?php if ($gun === null): ?><td class="bos"></td><?php continue; endif; ?>
        <td class="<?= $gun === $b['bugun'] ? 'bugun' : ($gun < $b['bugun'] ? 'gecmis-gun' : '') ?>"<?= $gun === $b['bugun'] ? ' aria-current="date"' : '' ?>>
          <span class="gun-no"><?= (int) substr($gun, 8, 2) ?><span class="gorsel-gizli"> <?= e(ay_adi((int) substr($gun, 5, 2))) ?></span></span>
          <?php foreach ($olaylar[$gun] ?? [] as $o): ?>
          <?php if ($o['tip'] === 'yapildi'): ?>
          <a class="olay olay-yapildi" href="duzenle.php?id=<?= e($o['kayit']['id']) ?>"><span class="durum-isaret" aria-hidden="true"></span><span class="olay-metin"><?= e($o['etiket']) ?></span><span class="gorsel-gizli">: yapıldı, <?= e(para_bicimle((int) round($o['kayit']['ucret'] * 100))) ?></span></a>
          <?php else: ?>
          <a class="olay olay-planlandi durum-<?= e($o['durum']) ?>" href="ekle.php?tur=<?= e(rawurlencode($o['tur'])) ?>&amp;donus=takvim"><span class="durum-isaret" aria-hidden="true"></span><span class="olay-metin"><?= e($o['etiket']) ?></span><span class="gorsel-gizli">: tahmini bakım günü</span></a>
          <?php endif; ?>
          <?php endforeach; ?>
        </td>
        <?php endforeach; ?>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</section>

<section class="bolum ajanda" aria-labelledby="ajanda-baslik">
  <?= bolum_basligi('ajanda-baslik', 'Yaklaşan bakım günleri', 'Tahmini tarihe göre sıralı.') ?>
  <?php if ($ajanda === []): ?>
  <div class="bos-durum"><?= ikon('takvim') ?><h3>Tahmini tarih yok</h3><p>Bakım kaydı ekledikçe ve kilometreyi düzenli girdikçe tarihler burada görünür.</p></div>
  <?php else: ?>
  <ul>
    <?php foreach ($ajanda as $a): $d = $a['d']; ?>
    <li>
      <time datetime="<?= e($a['tarih']) ?>"><?= $a['tarih'] === $b['bugun'] ? 'Bugün' : e(tarih_bicimle($a['tarih'])) ?></time>
      <span><strong><?= e($d['etiket']) ?></strong> <span class="soluk"><?= e($d['mesaj']) ?></span></span>
      <?= durum_rozeti($d['durum']) ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <?php if ($tahminsiz !== []): ?>
  <p class="dipnot">Tarih tahmini yapılamayanlar: <?= e(implode(', ', array_map(static fn(array $d): string => $d['etiket'] . ($d['durum'] === 'kayit_yok' ? ' (kayıt yok)' : ''), $tahminsiz))) ?>.</p>
  <?php endif; ?>
</section>
<?php
sayfa_sonu();
