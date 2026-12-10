<?php
/**
 * Rodaj — masraflar.
 * Aylık (son 12 ay), yıllık ve kategori grafikleri. Grafikler sunucuda,
 * bakim.json verisinden çizilir; her grafiğin aynı veriyi içeren erişilebilir
 * bir tablosu vardır. Kategori grafiği seçilen yıla (veya tüm zamana) göre süzülür.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$b = uygulama_baglami($kullanici);
$kayitlar = $b['kayitlar'];

$yillik = yillik_masraflar($kayitlar);
$yillar = array_column($yillik, 'yil');
$secilenYil = null;
if (is_string($_GET['yil'] ?? null) && preg_match('/^\d{4}$/', $_GET['yil']) && in_array((int) $_GET['yil'], $yillar, true)) {
    $secilenYil = (int) $_GET['yil'];
}
$kategoriKayitlari = $secilenYil !== null ? yil_kayitlari($kayitlar, $secilenYil) : $kayitlar;
$kategoriler = kategori_masraflari($kategoriKayitlari);
$aylik = aylik_masraflar($kayitlar, $b['bugun']);

$toplam = toplam_kurus($kayitlar);
$buYil = (int) substr($b['bugun'], 0, 4);
$buYilToplam = toplam_kurus(yil_kayitlari($kayitlar, $buYil));
$ortalama = $kayitlar !== [] ? (int) round($toplam / count($kayitlar)) : 0;
$kmBasina = km_basina_maliyet($kayitlar);

/** 0 ile en büyük değer arasında "yuvarlak" bir üst sınır ve 4 ızgara çizgisi. */
function grafik_olcegi(int $enBuyukKurus): array
{
    $tl = max(100, (int) ceil($enBuyukKurus / 100));
    $adim = 10 ** (int) floor(log10($tl));
    foreach ([1, 2, 2.5, 5, 10] as $c) {
        if ($tl <= $adim * $c * 4) {
            $ust = (int) ($adim * $c * 4);
            return [$ust * 100, array_map(static fn(int $i): int => (int) ($ust * $i / 4), range(1, 4))];
        }
    }
    return [$tl * 100, [$tl]];
}

/**
 * Sütun grafiği: sunucuda çizilen SVG + HTML eksen etiketleri.
 *
 * @param list<array{etiket: string, kurus: int, adet: int, vurgu?: bool}> $sutunlar
 */
function sutun_grafigi(array $sutunlar, string $baslikId): string
{
    [$ust, $cizgiler] = grafik_olcegi(max(array_column($sutunlar, 'kurus') ?: [0]));
    $n = count($sutunlar);
    $genislik = $n * 10;
    $html = '<figure class="cubuk-grafik" data-canlandir aria-labelledby="' . e($baslikId) . '">';
    $html .= '<div class="grafik-eksen" aria-hidden="true"><span class="ust-0">0</span>';
    foreach ($cizgiler as $c) {
        $html .= '<span class="ust-' . olcek($c * 100 / $ust) . '">' . e(number_format($c, 0, ',', '.')) . '</span>';
    }
    $html .= '</div><div class="grafik-alan">';
    foreach ($cizgiler as $c) {
        $html .= '<span class="grafik-izgara ust-' . olcek($c * 100 / $ust) . '" aria-hidden="true"></span>';
    }
    $html .= '<svg class="grafik-svg" viewBox="0 0 ' . $genislik . ' 100" preserveAspectRatio="none" role="img" aria-label="Sütun grafiği; değerler aşağıdaki tabloda.">';
    foreach ($sutunlar as $i => $s) {
        $h = $ust > 0 ? round($s['kurus'] / $ust * 100, 2) : 0;
        $h = $s['kurus'] > 0 ? max(0.8, $h) : 0;
        $html .= '<rect class="grafik-cubuk' . (!empty($s['vurgu']) ? ' vurgulu' : '') . '" x="' . ($i * 10 + 1.5) . '" y="' . (100 - $h) . '" width="7" height="' . $h . '">'
            . '<title>' . e($s['etiket'] . ': ' . para_bicimle($s['kurus']) . ', ' . $s['adet'] . ' kayıt') . '</title></rect>';
    }
    $html .= '</svg></div><div class="grafik-etiketler" aria-hidden="true">';
    foreach ($sutunlar as $s) {
        $html .= '<span>' . e($s['etiket']) . '</span>';
    }
    return $html . '</div></figure>';
}

function veri_tablosu(array $satirlar, string $ilkSutun, string $ozet): string
{
    $html = '<details class="grafik-tablo"><summary>Tablo olarak göster</summary><table class="veri-tablosu"><caption class="gorsel-gizli">' . e($ozet) . '</caption>';
    $html .= '<thead><tr><th scope="col">' . e($ilkSutun) . '</th><th scope="col" class="sayi">Kayıt</th><th scope="col" class="sayi">Harcama</th></tr></thead><tbody>';
    foreach ($satirlar as $s) {
        $html .= '<tr><th scope="row">' . e($s['etiket']) . '</th><td class="sayi">' . $s['adet'] . '</td><td class="sayi" data-kurus="' . $s['kurus'] . '">' . e(para_bicimle($s['kurus'])) . '</td></tr>';
    }
    return $html . '</tbody></table></details>';
}

$aylikSutunlar = array_map(static fn(array $a, int $i): array => $a + ['vurgu' => $i === 11], $aylik, array_keys($aylik));
$yillikSutunlar = array_map(static fn(array $y): array => ['etiket' => (string) $y['yil'], 'kurus' => $y['kurus'], 'adet' => $y['adet'], 'vurgu' => $y['yil'] === $secilenYil], $yillik);
$kategoriEnBuyuk = max(1, max(array_column($kategoriler, 'kurus') ?: [0]));

sayfa_basi('Masraflar', 'masraf', true, $b);
?>
<div class="sayfa-baslik">
  <div>
    <h1>Masraflar</h1>
    <p>Bakıma ne zaman, neye ne kadar harcadığınız. Bütün tutarlar kayıtlarınızdan hesaplanır.</p>
  </div>
  <div class="bolum-eylem">
    <a class="dugme" href="disa-aktar.php"><?= ikon('indir') ?>CSV indir</a>
    <a class="dugme" href="rapor.php"><?= ikon('yazdir') ?>Rapor</a>
  </div>
</div>

<?php if ($kayitlar === []): ?>
<div class="bos-durum"><?= ikon('masraf') ?><h2>Henüz masraf yok</h2><p>Bakım kaydı ekledikçe aylık, yıllık ve kategori grafikleri burada oluşur.</p><a class="dugme dugme-birincil" href="ekle.php"><?= ikon('ekle') ?>Bakım ekle</a></div>
<?php else: ?>
<dl class="kpi-seridi">
  <div class="kpi"><dt>Toplam harcama</dt><dd><?= e(para_kisa($toplam)) ?><small><?= count($kayitlar) ?> kayıt</small></dd></div>
  <div class="kpi"><dt><?= $buYil ?> yılı</dt><dd><?= e(para_kisa($buYilToplam)) ?><small><?= count(yil_kayitlari($kayitlar, $buYil)) ?> kayıt</small></dd></div>
  <div class="kpi"><dt>Kayıt başına ortalama</dt><dd><?= e(para_kisa($ortalama)) ?><small>bütün kayıtlar</small></dd></div>
  <div class="kpi"><dt>Kilometre başına</dt><dd><?= $kmBasina !== null ? e(number_format($kmBasina / 100, 2, ',', '.')) . ' ₺' : '—' ?><small><?= $kmBasina !== null ? 'ilk ve son kayıt arası' : 'en az iki farklı km gerekli' ?></small></dd></div>
</dl>

<section class="bolum" aria-labelledby="aylik-baslik">
  <?= bolum_basligi('aylik-baslik', 'Aylık harcama', 'Son 12 ay, ₺. Sağdaki sütun bu ay.') ?>
  <?= sutun_grafigi($aylikSutunlar, 'aylik-baslik') ?>
  <?= veri_tablosu($aylik, 'Ay', 'Son 12 ayın aylık harcamaları') ?>
</section>

<div class="grafik-ikili bolum">
  <section aria-labelledby="kategori-baslik">
    <?= bolum_basligi('kategori-baslik', 'Kategoriye göre', $secilenYil !== null ? $secilenYil . ' yılı.' : 'Tüm zamanlar.') ?>
    <nav class="yil-secici" aria-label="Kategori grafiği için yıl">
      <a href="masraflar.php#kategori-baslik"<?= $secilenYil === null ? ' aria-current="page"' : '' ?>>Tümü</a>
      <?php foreach (array_reverse($yillar) as $y): ?>
      <a href="masraflar.php?yil=<?= $y ?>#kategori-baslik"<?= $secilenYil === $y ? ' aria-current="page"' : '' ?>><?= $y ?></a>
      <?php endforeach; ?>
    </nav>
    <?php if ($kategoriler === []): ?>
    <p class="soluk">Bu yılda kayıt yok.</p>
    <?php else: ?>
    <ul class="yatay-grafik" data-canlandir>
      <?php foreach ($kategoriler as $k): ?>
      <li>
        <span class="yg-ad"><?= ikon(bakim_turleri()[$k['tur']]['ikon'] ?? 'anahtar') ?><?= e($k['etiket']) ?></span>
        <span class="yg-ray" aria-hidden="true"><span class="yg-dolgu genislik-<?= max(1, olcek($k['kurus'] / $kategoriEnBuyuk)) ?>"></span></span>
        <span class="yg-deger"><?= e(para_bicimle($k['kurus'])) ?><small>%<?= e(number_format($k['oran'] * 100, 0, ',', '.')) ?>, <?= $k['adet'] ?> kayıt</small></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </section>

  <section aria-labelledby="yillik-baslik">
    <?= bolum_basligi('yillik-baslik', 'Yıllara göre', 'Kayıt olmayan yıllar 0 olarak gösterilir.') ?>
    <?= sutun_grafigi($yillikSutunlar, 'yillik-baslik') ?>
    <?= veri_tablosu(array_map(static fn(array $y): array => ['etiket' => (string) $y['yil'], 'kurus' => $y['kurus'], 'adet' => $y['adet']], $yillik), 'Yıl', 'Yıllara göre harcamalar') ?>
  </section>
</div>
<?php endif; ?>
<?php
sayfa_sonu();
