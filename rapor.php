<?php
/**
 * Rodaj — yazdırılabilir bakım raporu.
 * Araç, güncel durum, kategori toplamları ve bütün kayıtlar tek sayfada.
 * Tarayıcının Yazdır komutu (veya "PDF olarak kaydet") ile çıktı alınır;
 * yazdırma stili assets/css/yazdir.css dosyasındadır.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$b = uygulama_baglami($kullanici);
$arac = $b['arac'];
$durumlar = durumlari_onem_sirala($b['durumlar']);
$kategoriler = kategori_masraflari($b['kayitlar']);
$toplam = toplam_kurus($b['kayitlar']);

sayfa_basi('Bakım raporu', 'rapor', true, $b, 'rapor-sayfasi');
?>
<div class="sayfa-baslik rapor-ust">
  <div>
    <p class="rapor-logo"><?= rodaj_logo('rapor-logo-svg') ?></p>
    <h1>Bakım raporu</h1>
    <p><?= e(arac_adi($arac)) ?><?= $arac['plaka'] !== '' ? ', ' . e($arac['plaka']) : '' ?>. <?= e(tarih_uzun($b['bugun'])) ?> tarihinde, <?= e(km_bicimle($b['guncel_km'])) ?> için hazırlandı.</p>
  </div>
  <div class="bolum-eylem ekranda">
    <button type="button" class="dugme dugme-birincil js-gerekli" data-yazdir><?= ikon('yazdir') ?>Yazdır veya PDF kaydet</button>
    <a class="dugme" href="disa-aktar.php"><?= ikon('indir') ?>CSV indir</a>
  </div>
</div>
<p class="dipnot ekranda">JavaScript kapalıysa tarayıcınızın Yazdır komutunu (Ctrl/Cmd + P) kullanın.</p>

<section class="rapor-bolum" aria-labelledby="r-arac">
  <h2 id="r-arac">Araç</h2>
  <dl class="bilgi-listesi rapor-bilgi">
    <div><dt>Marka ve model</dt><dd><?= e(arac_adi($arac)) ?></dd></div>
    <div><dt>Plaka</dt><dd><?= $arac['plaka'] !== '' ? e($arac['plaka']) : '—' ?></dd></div>
    <div><dt>Model yılı</dt><dd><?= $arac['yil'] ?? '—' ?></dd></div>
    <div><dt>Motor hacmi</dt><dd><?= $arac['motor_cc'] !== null ? $arac['motor_cc'] . ' cc' : '—' ?></dd></div>
    <div><dt>Güncel kilometre</dt><dd><?= e(km_bicimle($b['guncel_km'])) ?></dd></div>
    <div><dt>Toplam bakım harcaması</dt><dd><?= e(para_bicimle($toplam)) ?>, <?= count($b['kayitlar']) ?> kayıt</dd></div>
  </dl>
</section>

<section class="rapor-bolum" aria-labelledby="r-durum">
  <h2 id="r-durum">Bakım durumu</h2>
  <?php if ($b['kayitlar'] === []): ?>
  <p>Henüz bakım kaydı yok.</p>
  <?php else: ?>
  <div class="tablo-kaydir" tabindex="0" role="region" aria-label="Kaydırılabilir tablo"><table class="veri-tablosu">
    <thead><tr><th scope="col">Bakım</th><th scope="col">Durum</th><th scope="col">Aralık</th><th scope="col">Son bakım</th><th scope="col">Açıklama</th></tr></thead>
    <tbody>
      <?php foreach ($durumlar as $d): ?>
      <tr>
        <th scope="row"><?= e($d['etiket']) ?></th>
        <td><?= durum_rozeti($d['durum']) ?></td>
        <td><?= e(km_bicimle($d['aralik_km'])) ?><?= $d['aralik_ay'] !== null ? ' / ' . $d['aralik_ay'] . ' ay' : '' ?></td>
        <td><?= $d['son_kayit'] !== null ? e(tarih_bicimle($d['son_kayit']['tarih']) . ', ' . km_bicimle($d['son_kayit']['km'])) : '—' ?></td>
        <td><?= e($d['mesaj']) ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="dipnot"><?= e(ARALIK_UYARI_METNI) ?></p>
  <?php endif; ?>
</section>

<section class="rapor-bolum" aria-labelledby="r-kategori">
  <h2 id="r-kategori">Kategoriye göre harcama</h2>
  <?php if ($kategoriler === []): ?><p class="soluk">Kayıt yok.</p><?php else: ?>
  <div class="tablo-kaydir" tabindex="0" role="region" aria-label="Kaydırılabilir tablo"><table class="veri-tablosu">
    <thead><tr><th scope="col">Bakım türü</th><th scope="col" class="sayi">Kayıt</th><th scope="col" class="sayi">Oran</th><th scope="col" class="sayi">Harcama</th></tr></thead>
    <tbody>
      <?php foreach ($kategoriler as $k): ?>
      <tr><th scope="row"><?= e($k['etiket']) ?></th><td class="sayi"><?= $k['adet'] ?></td><td class="sayi">%<?= e(number_format($k['oran'] * 100, 1, ',', '.')) ?></td><td class="sayi"><?= e(para_bicimle($k['kurus'])) ?></td></tr>
      <?php endforeach; ?>
    </tbody>
    <tfoot><tr><th scope="row">Toplam</th><td class="sayi"><?= count($b['kayitlar']) ?></td><td class="sayi">%100</td><td class="sayi"><?= e(para_bicimle($toplam)) ?></td></tr></tfoot>
  </table></div>
  <?php endif; ?>
</section>

<section class="rapor-bolum" aria-labelledby="r-kayit">
  <h2 id="r-kayit">Bütün bakım kayıtları</h2>
  <?php if ($b['kayitlar'] === []): ?><p class="soluk">Kayıt yok.</p><?php else: ?>
  <div class="tablo-kaydir" tabindex="0" role="region" aria-label="Kaydırılabilir tablo"><table class="veri-tablosu rapor-kayitlar">
    <thead><tr><th scope="col">Tarih</th><th scope="col">Bakım türü</th><th scope="col" class="sayi">Kilometre</th><th scope="col" class="sayi">Ücret</th><th scope="col">Not</th></tr></thead>
    <tbody>
      <?php foreach ($b['kayitlar'] as $k): ?>
      <tr><td><?= e(tarih_bicimle($k['tarih'])) ?></td><td><?= e(tur_etiketi($k['tur'])) ?></td><td class="sayi"><?= e(km_bicimle($k['km'])) ?></td><td class="sayi"><?= e(para_bicimle((int) round($k['ucret'] * 100))) ?></td><td><?= $k['not'] !== '' ? nl2br(e($k['not'])) : '—' ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php
sayfa_sonu();
