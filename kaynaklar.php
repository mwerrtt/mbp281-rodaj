<?php
/**
 * Rodaj — motosiklet kataloğu görsellerinin kaynakları, yazarları ve lisansları.
 * Herkese açıktır (giriş ekranındaki fotoğrafın atfı da buradan doğrulanabilir).
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$id = oturumdaki_kullanici_id();
$kullanici = $id !== null ? kullanici_bul_id($id) : null;
$b = $kullanici !== null ? uygulama_baglami($kullanici) : null;
$gorselli = array_values(array_filter(katalog()['modeller'], 'katalog_gorseli_var_mi'));
usort($gorselli, static fn (array $a, array $b): int => strnatcasecmp($a['marka'] . ' ' . $a['model'], $b['marka'] . ' ' . $b['model']));

sayfa_basi('Görsel kaynakları', '', $b !== null, $b);
?>
<header class="sayfa-baslik">
  <div>
  <h1>Görsel kaynakları</h1>
  <p>Katalogdaki motosiklet fotoğrafları Wikimedia Commons'tan, yeniden kullanıma izin veren lisanslarla alınmıştır. Her görsel 16:10 oranına kırpılıp küçültülmüş ve WebP biçimine dönüştürülmüştür; CC BY-SA lisanslı görsellerin bu sürümleri aynı lisansla paylaşılır. Görseller temsilîdir ve kullanıcıların kendi motosikletlerini göstermez. Marka adları sahiplerine aittir.</p>
  </div>
</header>

<section class="bolum" aria-labelledby="liste-baslik">
  <?= bolum_basligi('liste-baslik', count($gorselli) . ' fotoğraf', 'Teknik bilgilerin kaynağı her modelin satırında bağlantı olarak verilmiştir.') ?>
  <div class="tablo-kaydir" tabindex="0" role="region" aria-label="Görsel kaynakları tablosu">
  <table class="veri-tablosu kaynak-tablosu">
    <caption class="gorsel-gizli">Katalog görselleri, yazarları ve lisansları</caption>
    <thead><tr><th scope="col">Model</th><th scope="col">Fotoğraf</th><th scope="col">Yazar</th><th scope="col">Lisans</th><th scope="col">Teknik bilgi</th></tr></thead>
    <tbody>
      <?php foreach ($gorselli as $m): $a = katalog_atfi($m); ?>
      <tr>
        <th scope="row"><?= e($m['marka'] . ' ' . $m['model']) ?></th>
        <td><img src="<?= e($m['gorsel_kucuk']) ?>" alt="" width="160" height="100" loading="lazy" decoding="async" class="kaynak-kucuk"> <a href="<?= e($a['kaynak']) ?>" rel="noopener" target="_blank">Commons sayfası</a></td>
        <td><?= e($a['yazar']) ?></td>
        <td><?= $a['lisans_url'] !== null ? '<a href="' . e($a['lisans_url']) . '" rel="noopener license" target="_blank">' . e($a['lisans']) . '</a>' : e($a['lisans']) ?></td>
        <td><?= is_string($m['bilgi_kaynagi'] ?? null) ? '<a href="' . e($m['bilgi_kaynagi']) . '" rel="noopener" target="_blank">Kaynak</a>' : '—' ?></td>
      </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>
<?php
sayfa_sonu();
