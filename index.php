<?php
/**
 * Rodaj — kontrol merkezi.
 *  - Güncel kilometre girişi (POST islem=km_guncelle + CSRF)
 *  - Önce bakılacak iş, durum sayaçları ve km cetveli
 *  - Yaklaşan bakımlar (tahmini tarihle), son kayıtlar, araç ve masraf özeti
 * Ayrıntılı liste ve filtreler gecmis.php, aralıklar plan.php sayfasındadır.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();

// --- Güncel kilometre güncelleme -------------------------------------------
$kmHatasi = null;
$kmGirdisi = null;
if (post_istegi_mi()) {
    post_ve_csrf_zorunlu();
    if (($_POST['islem'] ?? '') !== 'km_guncelle') {
        hata_sayfasi(400, 'Bilinmeyen işlem.');
    }
    $kmGirdisi = alan_metni($_POST, 'guncel_km');
    [$yeniKm, $kmHatasi] = km_dogrula($kmGirdisi, 'Güncel kilometre');
    if ($kmHatasi === null) {
        try {
            guncel_km_kaydet($kullanici['id'], $yeniKm);
            bildirim_ekle('basari', 'Güncel kilometre ' . km_bicimle($yeniKm) . ' olarak kaydedildi.');
            yonlendir('index.php');
        } catch (DomainException $hata) {
            $kmHatasi = $hata->getMessage();
        }
    }
    http_response_code(422);
}

$b = uygulama_baglami($kullanici);
$durumlar = durumlari_onem_sirala($b['durumlar']);
$sayac = ['geciken' => 0, 'yaklasan' => 0, 'kayit_yok' => 0, 'guncel' => 0];
foreach ($durumlar as $d) {
    $sayac[$d['durum']]++;
}
$siradaki = $durumlar[0] ?? null;

// --- km cetveli --------------------------------------------------------------
// Sıfır noktası güncel km. Gecikmiş bakımlar soldaki taralı bölgede, diğerleri
// kalan mesafeye göre sağda. Etiketler çakışmasın diye üç şeride dağıtılır.
$cetvel = [];
$gecmisPay = 0;
$ileriKm = 0;
$olcuAdimi = 1000;
$kayitliDurumlar = array_values(array_filter($durumlar, static fn(array $d): bool => $d['kalan_km'] !== null));
if ($kayitliDurumlar !== []) {
    $gecikenVar = min(array_column($kayitliDurumlar, 'kalan_km')) < 0;
    $gecmisPay = $gecikenVar ? 12 : 0;
    $enUzak = max(1000, max(array_column($kayitliDurumlar, 'kalan_km')));
    foreach ([1000, 2000, 2500, 5000, 10000, 20000] as $adim) {
        $olcuAdimi = $adim;
        if ($enUzak / $adim <= 6) {
            break;
        }
    }
    $ileriKm = (int) (ceil($enUzak / $olcuAdimi) * $olcuAdimi);
    $enCokGecikme = max(1, -min(0, min(array_column($kayitliDurumlar, 'kalan_km'))));
    $konum = static function (int $kalan) use ($gecmisPay, $ileriKm, $enCokGecikme): float {
        if ($kalan < 0) {
            return $gecmisPay * (0.85 - 0.75 * min(1, (-$kalan) / $enCokGecikme));
        }
        return $gecmisPay + (100 - $gecmisPay - 3) * $kalan / $ileriKm;
    };
    $siraliCetvel = $kayitliDurumlar;
    usort($siraliCetvel, static fn(array $x, array $y): int => $x['kalan_km'] <=> $y['kalan_km']);
    $seritSon = [-100, -100, -100];
    foreach ($siraliCetvel as $d) {
        $x = max(3, min(96, $konum((int) $d['kalan_km'])));
        $serit = null;
        foreach ($seritSon as $i => $son) {
            if ($x - $son >= 11) {
                $serit = $i;
                break;
            }
        }
        $serit = $serit ?? (int) array_search(min($seritSon), $seritSon, true);
        $seritSon[$serit] = $x;
        $cetvel[] = ['d' => $d, 'x' => (int) round($x), 'serit' => $serit];
    }
}

// --- Yan bloklar -------------------------------------------------------------
$yaklasanlar = array_slice(array_values(array_filter($durumlar, static fn(array $d): bool => $d['durum'] !== 'guncel')), 0, 5);
if (count($yaklasanlar) < 3) {
    $yaklasanlar = array_slice($durumlar, 0, 4);
}
$sonKayitlar = array_slice($b['kayitlar'], 0, 4);
$aylik = aylik_masraflar($b['kayitlar'], $b['bugun']);
$aylikEnBuyuk = max(1, max(array_column($aylik, 'kurus')));
$buYil = (int) substr($b['bugun'], 0, 4);
$buYilToplam = toplam_kurus(yil_kayitlari($b['kayitlar'], $buYil));
$son12Toplam = array_sum(array_column($aylik, 'kurus'));
$arac = $b['arac'];

sayfa_basi('Kontrol merkezi', 'merkez', true, $b);
?>
<div class="sayfa-baslik">
  <div>
    <h1>Kontrol merkezi</h1>
    <p class="selam">Merhaba <strong><?= e($kullanici['ad']) ?></strong>, <?= e(tarih_uzun($b['bugun'])) ?>.</p>
  </div>
</div>

<section class="merkez-ust" aria-label="Kilometre ve bakım özeti">
  <form method="post" action="index.php" class="plaka" data-dogrula novalidate aria-labelledby="plaka-baslik">
    <input type="hidden" name="islem" value="km_guncelle">
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <div class="plaka-ust">
      <h2 class="plaka-baslik" id="plaka-baslik">Güncel kilometre</h2>
      <a class="plaka-arac" href="garaj.php"><?= e(arac_adi($arac)) ?></a>
    </div>
    <p class="plaka-deger"><span data-sayac-hedef="<?= $b['guncel_km'] ?>"><?= e(number_format($b['guncel_km'], 0, ',', '.')) ?></span><span class="plaka-birim">km</span></p>
    <div class="alan">
      <label for="guncel_km" class="gorsel-gizli">Yeni kilometre</label>
      <div class="satir-form">
        <input id="guncel_km" name="guncel_km" type="number" inputmode="numeric" required min="0" max="<?= KM_UST_SINIR ?>" step="1"
               placeholder="Sayaçtaki değer" value="<?= e($kmGirdisi ?? '') ?>"<?= $kmHatasi !== null ? ' aria-invalid="true" aria-describedby="hata-guncel_km"' : '' ?>>
        <button type="submit" class="dugme">Kaydet</button>
      </div>
      <?php if ($kmHatasi !== null): ?><p class="alan-hatasi" id="hata-guncel_km" role="alert"><?= e($kmHatasi) ?></p><?php endif; ?>
      <p class="plaka-alt"><?= $b['gunluk_km'] !== null ? 'Günde ortalama ' . e(number_format($b['gunluk_km'], 0, ',', '.')) . ' km sürüyorsunuz.' : 'Kilometreyi düzenli girdikçe tahmini bakım tarihleri hesaplanır.' ?></p>
    </div>
  </form>

  <div class="durum-paneli<?= $siradaki !== null && in_array($siradaki['durum'], ['geciken', 'yaklasan'], true) ? ' vurgu-' . e($siradaki['durum']) : '' ?>">
    <?php if ($siradaki !== null): ?>
    <div class="siradaki">
      <h2 class="siradaki-baslik">Önce bakılacak</h2>
      <p class="siradaki-tur"><?= ikon($siradaki['ikon']) ?><?= e($siradaki['etiket']) ?></p>
      <p class="siradaki-mesaj"><?= durum_rozeti($siradaki['durum']) ?> <span><?= e($siradaki['durum'] === 'kayit_yok' ? $siradaki['mesaj'] : lcfirst_tr($siradaki['mesaj'])) ?></span></p>
      <?php if ($siradaki['durum'] === 'guncel'): ?>
      <p class="soluk">Bütün bakımlar güncel. Sıradaki iş en yakın olanı.</p>
      <?php endif; ?>
      <a class="ok-baglanti" href="ekle.php?tur=<?= e(rawurlencode($siradaki['tur'])) ?>&amp;donus=index"><?= e($siradaki['durum'] === 'kayit_yok' ? 'İlk kaydı ekle' : 'Bakımı kaydet') ?><?= ikon('sag') ?></a>
    </div>
    <?php else: ?>
    <div class="siradaki">
      <h2 class="siradaki-baslik">Önce bakılacak</h2>
      <p class="siradaki-mesaj"><?= $b['kayitlar'] === [] ? 'İlk bakım kaydınızdan sonra burada bir bakım önerisi göreceksiniz.' : 'Bakım aralığı tanımlı bir tür yok.' ?></p>
      <a class="ok-baglanti" href="plan.php">Bakım planını aç<?= ikon('sag') ?></a>
    </div>
    <?php endif; ?>
    <ul class="sayac-listesi" aria-label="Durum sayıları">
      <?php foreach (['geciken' => 'Gecikti', 'yaklasan' => 'Yaklaşıyor', 'guncel' => 'Güncel', 'kayit_yok' => 'Kayıt yok'] as $durum => $etiket): ?>
      <li><a class="sayac-<?= $durum ?><?= $sayac[$durum] === 0 ? ' sifir' : '' ?>" href="plan.php#durum-<?= $durum ?>"><span class="sayac-sayi"><?= $sayac[$durum] ?></span><?= e($etiket) ?></a></li>
      <?php endforeach; ?>
    </ul>
  </div>
</section>

<?php if ($cetvel !== []): ?>
<section class="cetvel-bolumu" aria-labelledby="cetvel-baslik">
  <?= bolum_basligi('cetvel-baslik', 'Kilometre cetveli', 'Kırmızı çizgi bugünkü kilometreniz. Her işaret, o bakımın kaç km sonra geldiğini gösterir.', '<a class="ok-baglanti" href="plan.php">Bakım planı' . ikon('sag') . '</a>') ?>
  <div class="cetvel" data-canlandir aria-hidden="true">
    <div class="cetvel-yol">
      <?php if ($gecmisPay > 0): ?><div class="cetvel-gecmis genislik-<?= $gecmisPay ?>"><span class="cetvel-gecmis-etiket">Gecikmiş</span></div><?php endif; ?>
      <?php for ($km = 0; $km <= $ileriKm; $km += (int) ($olcuAdimi / 2)):
          $x = (int) round($gecmisPay + (100 - $gecmisPay - 3) * $km / $ileriKm); ?>
      <span class="cetvel-cizgi konum-<?= $x ?><?= $km % $olcuAdimi === 0 ? ' buyuk' : '' ?>"></span>
      <?php endfor; ?>
      <div class="cetvel-simdi konum-<?= $gecmisPay ?>"><span><?= e(km_bicimle($b['guncel_km'])) ?></span></div>
      <?php foreach ($cetvel as $c): $d = $c['d']; ?>
      <span class="cetvel-isaret durum-<?= e($d['durum']) ?> serit-<?= $c['serit'] ?> konum-<?= $c['x'] ?>">
        <span class="isaret-etiket"><?= e($d['etiket']) ?><small><?= $d['kalan_km'] < 0 ? e(km_bicimle(-$d['kalan_km'])) . ' geçti' : '+' . e(km_bicimle($d['kalan_km'])) ?></small></span>
        <span class="isaret-sap"></span>
        <span class="durum-isaret"></span>
      </span>
      <?php endforeach; ?>
    </div>
    <div class="cetvel-olcu">
      <?php for ($km = 0; $km <= $ileriKm; $km += $olcuAdimi):
          $x = (int) round($gecmisPay + (100 - $gecmisPay - 3) * $km / $ileriKm); ?>
      <span class="konum-<?= $x ?><?= $x === 0 ? ' basta' : ($km === $ileriKm ? ' sonda' : '') ?>"><?= $km === 0 ? 'Bugün' : '+' . e(number_format($km, 0, ',', '.')) ?></span>
      <?php endfor; ?>
    </div>
  </div>
  <p class="cetvel-not"><span><?= durum_rozeti('geciken') ?></span><span><?= durum_rozeti('yaklasan', 'Yaklaşıyor (≤ ' . km_bicimle(YAKLASAN_ESIK_KM) . ' veya ≤ ' . YAKLASAN_ESIK_GUN . ' gün)') ?></span><span><?= durum_rozeti('guncel') ?></span></p>
</section>
<?php endif; ?>

<div class="merkez-izgara">
  <div>
    <section aria-labelledby="yaklasan-baslik">
      <?= bolum_basligi('yaklasan-baslik', 'Sıradaki bakımlar', '', '<a class="ok-baglanti" href="takvim.php">Takvim' . ikon('sag') . '</a>') ?>
      <?php
      $planlar = array_filter($kullanici['takvim_planlari'] ?? [], static fn(array $p): bool => $p['tarih'] >= $b['bugun']);
      ksort($planlar);
      foreach (array_slice($planlar, 0, 5) as $plan): ?>
      <a class="satir" href="takvim.php?ay=<?= e(substr($plan['tarih'], 0, 7)) ?>"><span class="satir-ikon"><?= ikon('takvim') ?></span><span class="satir-ana"><strong><?= e(tur_etiketi($plan['tur'])) ?></strong><span>Planlanan bakım</span></span><time><?= e(tarih_bicimle($plan['tarih'])) ?></time></a>
      <?php endforeach; ?>
      <?php if ($yaklasanlar === [] && $planlar === []): ?>
      <p class="soluk">Planlanmış bakım yok.</p>
      <?php elseif ($yaklasanlar !== []): ?>
      <ul class="satir-listesi">
        <?php foreach ($yaklasanlar as $d): $tahmin = tahmini_bakim_tarihi($d, $b['gunluk_km'], $b['bugun']); ?>
        <li>
          <a class="satir" href="ekle.php?tur=<?= e(rawurlencode($d['tur'])) ?>&amp;donus=index">
            <span class="satir-ikon"><?= ikon($d['ikon']) ?></span>
            <span class="satir-ana"><strong><?= e($d['etiket']) ?></strong><span><?= e($d['mesaj']) ?></span></span>
            <span class="satir-sag"><?= durum_rozeti($d['durum']) ?><span class="soluk"><?= $tahmin !== null ? ($tahmin === $b['bugun'] ? 'Bugün' : 'Tahmini ' . e(tarih_bicimle($tahmin))) : ($d['durum'] === 'kayit_yok' ? 'Kayıt ekleyin' : 'Tarih için veri yetersiz') ?></span></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>

    <section class="bolum" aria-labelledby="son-baslik">
      <?= bolum_basligi('son-baslik', 'Son kayıtlar', '', '<a class="ok-baglanti" href="gecmis.php">Tüm geçmiş' . ikon('sag') . '</a>') ?>
      <?php if ($sonKayitlar === []): ?>
      <div class="bos-durum"><?= ikon('anahtar') ?><h3>Henüz bakım kaydı yok</h3><p>Yaptırdığınız ilk bakımı ekleyin; kalan mesafeler buna göre hesaplanır.</p><a class="dugme dugme-birincil" href="ekle.php"><?= ikon('ekle') ?>Bakım ekle</a></div>
      <?php else: ?>
      <ul class="satir-listesi">
        <?php foreach ($sonKayitlar as $k): ?>
        <li>
          <a class="satir" href="duzenle.php?id=<?= e($k['id']) ?>&amp;donus=index">
            <span class="satir-ikon"><?= ikon(bakim_turleri()[$k['tur']]['ikon'] ?? 'anahtar') ?></span>
            <span class="satir-ana"><strong><?= e(tur_etiketi($k['tur'])) ?></strong><span><?= e(tarih_bicimle($k['tarih'])) ?> · <?= e(km_bicimle($k['km'])) ?></span></span>
            <span class="satir-sag"><strong><?= e(para_bicimle((int) round($k['ucret'] * 100))) ?></strong></span>
          </a>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </section>
  </div>

  <aside aria-label="Araç ve masraf">
    <section class="yan-blok" aria-labelledby="arac-baslik">
      <h2 id="arac-baslik" class="gorsel-gizli">Aracım</h2>
      <a class="arac-karti" href="garaj.php">
        <?php $gorsel = arac_gorseli($arac, $b['foto_var']); ?>
        <?php if ($gorsel['src'] !== null): ?>
        <span class="arac-foto<?= $gorsel['tur'] === 'uretici' ? ' uretici' : '' ?>"><img src="<?= e($gorsel['src']) ?>"<?= $gorsel['srcset'] !== null ? ' srcset="' . e($gorsel['srcset']) . '" sizes="(max-width: 960px) 100vw, 26rem"' : '' ?> alt="<?= e($gorsel['alt']) ?>" width="<?= $gorsel['en'] ?>" height="<?= $gorsel['boy'] ?>" loading="lazy" decoding="async" data-arac-gorsel></span>
        <?php else: ?>
        <span class="arac-foto bos"><?= ikon('garaj') ?><span class="arac-foto-not">Modelinizi garajdan seçin ya da fotoğraf ekleyin.</span></span>
        <?php endif; ?>
        <span class="arac-ad"><?= e(arac_adi($arac)) ?></span>
        <?php if ($gorsel['tur'] === 'uretici'): ?><span class="arac-atif"><?= e(surum_etiketi($gorsel['surum'])) ?>. Görsel: <?= e($gorsel['atif']['marka']) ?> resmî sitesi</span><?php endif; ?>
        <?php if ($gorsel['tur'] === 'katalog' && $gorsel['atif'] !== null): ?><span class="arac-atif">Katalog fotoğrafı: <?= e($gorsel['atif']['yazar'] . ', ' . $gorsel['atif']['lisans']) ?>, Wikimedia Commons</span><?php endif; ?>
        <span class="arac-alt"><?php if ($arac['plaka'] !== ''): ?><span class="plaka-rozet"><?= e($arac['plaka']) ?></span> <?php endif; ?><?= e(implode(', ', array_filter([$arac['yil'] !== null ? (string) $arac['yil'] : '', $arac['motor_cc'] !== null ? $arac['motor_cc'] . ' cc' : '']))) ?: 'Araç bilgilerini garajdan ekleyin.' ?></span>
      </a>
    </section>

    <section class="yan-blok" aria-labelledby="masraf-baslik">
      <?= bolum_basligi('masraf-baslik', 'Masraf', '', '<a class="ok-baglanti" href="masraflar.php">Ayrıntı' . ikon('sag') . '</a>') ?>
      <div class="masraf-ozeti">
        <p><span class="buyuk-sayi" data-sayac-hedef="<?= (int) round($son12Toplam / 100) ?>" data-sayac-son=" ₺"><?= e(para_kisa($son12Toplam)) ?></span></p>
        <p class="soluk">Son 12 ay. Bu yıl <?= e(para_kisa($buYilToplam)) ?>.</p>
        <div class="kucuk-grafik" data-canlandir aria-hidden="true">
          <?php foreach ($aylik as $i => $a): ?><span class="yukseklik-<?= max(2, olcek($a['kurus'] / $aylikEnBuyuk)) ?><?= $i === count($aylik) - 1 ? ' bu-ay' : '' ?>"></span><?php endforeach; ?>
        </div>
        <p class="kucuk-grafik-olcu" aria-hidden="true"><span><?= e($aylik[0]['etiket']) ?></span><span><?= e($aylik[count($aylik) - 1]['etiket']) ?></span></p>
      </div>
    </section>

    <section class="yan-blok hizli-ekle" aria-labelledby="hizli-baslik">
      <?= bolum_basligi('hizli-baslik', 'Hızlı ekle') ?>
      <ul class="cip-listesi">
        <?php foreach (bakim_turleri() as $tur => $bilgi): ?>
        <li><a class="cip" href="ekle.php?tur=<?= e(rawurlencode($tur)) ?>&amp;donus=index"><span><?= ikon($bilgi['ikon']) ?><?= e($bilgi['etiket']) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </aside>
</div>
<?php
sayfa_sonu();
