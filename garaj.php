<?php
/**
 * Rodaj — dijital garaj.
 *  - Araç fotoğrafı yükleme / kaldırma (POST + CSRF, multipart)
 *  - Araç bilgileri (POST islem=arac + CSRF)
 *  - Güncel kilometre ve km geçmişi (POST islem=km + CSRF)
 * Fotoğraf web'e kapalı data/fotograflar içinde saklanır ve foto.php ile
 * yalnızca sahibine sunulur.
 */

declare(strict_types=1);

require __DIR__ . '/lib/baslat.php';

$kullanici = giris_zorunlu();
$aracHatalari = [];
$aracGirdisi = null;
$fotoHatasi = null;
$kmHatasi = null;
$kmGirdisi = null;

if (post_istegi_mi()) {
    // post_max_size aşılırsa PHP $_POST ve $_FILES'ı boş bırakır; CSRF hatası yerine anlaşılır mesaj ver.
    if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        hata_sayfasi(413, 'Gönderilen dosya sunucunun kabul ettiği boyuttan büyük (' . ini_get('post_max_size') . '). Daha küçük bir fotoğraf seçin.');
    }
    post_ve_csrf_zorunlu();
    $islem = is_string($_POST['islem'] ?? null) ? $_POST['islem'] : '';

    if ($islem === 'foto') {
        try {
            $yeniAd = foto_kaydet($_FILES['foto'] ?? null, $kullanici['id']);
            $eskiAd = null;
            try {
                kullanici_kaydini_guncelle($kullanici['id'], static function (array $k) use ($yeniAd, &$eskiAd): array {
                    $arac = arac_bilgisi($k);
                    $eskiAd = $arac['foto'];
                    $arac['foto'] = $yeniAd;
                    $k['arac'] = $arac;
                    return $k;
                });
            } catch (Throwable $hata) {
                foto_sil($yeniAd); // kayıt yazılamadıysa yetim dosya bırakma
                throw $hata;
            }
            if ($eskiAd !== null && $eskiAd !== $yeniAd) {
                foto_sil($eskiAd);
            }
            bildirim_ekle('basari', 'Araç fotoğrafı kaydedildi.');
            yonlendir('garaj.php');
        } catch (FotoHatasi $hata) {
            $fotoHatasi = $hata->getMessage();
            http_response_code(422);
        }
    } elseif ($islem === 'foto_sil') {
        $eskiAd = null;
        kullanici_kaydini_guncelle($kullanici['id'], static function (array $k) use (&$eskiAd): array {
            $arac = arac_bilgisi($k);
            $eskiAd = $arac['foto'];
            $arac['foto'] = null;
            $k['arac'] = $arac;
            return $k;
        });
        foto_sil($eskiAd);
        bildirim_ekle('basari', 'Araç fotoğrafı kaldırıldı.');
        yonlendir('garaj.php');
    } elseif ($islem === 'arac') {
        [$temiz, $aracHatalari] = arac_formunu_dogrula($_POST);
        if ($temiz !== null) {
            kullanici_kaydini_guncelle($kullanici['id'], static function (array $k) use ($temiz): array {
                $k['arac'] = array_merge($temiz, ['foto' => arac_bilgisi($k)['foto']]);
                return $k;
            });
            bildirim_ekle('basari', 'Araç bilgileri kaydedildi.');
            yonlendir('garaj.php');
        }
        $aracGirdisi = $_POST;
        http_response_code(422);
    } elseif ($islem === 'km') {
        $kmGirdisi = alan_metni($_POST, 'guncel_km');
        [$yeniKm, $kmHatasi] = km_dogrula($kmGirdisi, 'Güncel kilometre');
        if ($kmHatasi === null) {
            try {
                guncel_km_kaydet($kullanici['id'], $yeniKm);
                bildirim_ekle('basari', 'Güncel kilometre ' . km_bicimle($yeniKm) . ' olarak kaydedildi.');
                yonlendir('garaj.php#km');
            } catch (DomainException $hata) {
                $kmHatasi = $hata->getMessage();
            }
        }
        http_response_code(422);
    } else {
        hata_sayfasi(400, 'Bilinmeyen işlem.');
    }
}

$b = uygulama_baglami(kullanici_bul_id($kullanici['id']) ?? $kullanici);
$arac = $b['arac'];
$aracDeger = static function (string $alan) use ($arac, $aracGirdisi): string {
    if ($aracGirdisi !== null && is_string($aracGirdisi[$alan] ?? null)) {
        return $aracGirdisi[$alan];
    }
    return $arac[$alan] === null ? '' : (string) $arac[$alan];
};
$gecmis = array_reverse($b['km_gecmisi']);
$ilkKayit = $b['kayitlar'] !== [] ? $b['kayitlar'][count($b['kayitlar']) - 1] : null;

sayfa_basi('Garaj', 'garaj', true, $b);
?>
<div class="garaj-ust">
  <section class="garaj-foto" aria-labelledby="foto-baslik">
    <h2 id="foto-baslik" class="gorsel-gizli">Araç fotoğrafı</h2>
    <?php if ($b['foto_var']): ?>
    <div class="arac-foto"><img src="foto.php?v=<?= e(substr((string) $arac['foto'], 17, 8)) ?>" alt="<?= e(arac_adi($arac)) ?> fotoğrafı" width="1600" height="900" data-foto-onizleme></div>
    <?php else: ?>
    <div class="arac-foto bos" data-foto-bos><?= ikon('foto') ?><span class="gorsel-gizli">Henüz fotoğraf yok</span></div>
    <?php endif; ?>
    <form method="post" action="garaj.php" enctype="multipart/form-data" class="foto-formu" data-foto-formu>
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <input type="hidden" name="islem" value="foto">
      <div class="alan">
        <label for="foto"><?= $b['foto_var'] ? 'Fotoğrafı değiştir' : 'Fotoğraf ekle' ?></label>
        <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" required<?= $fotoHatasi !== null ? ' aria-invalid="true" aria-describedby="hata-foto"' : '' ?>>
        <?php if ($fotoHatasi !== null): ?><p class="alan-hatasi" id="hata-foto" role="alert"><?= e($fotoHatasi) ?></p><?php endif; ?>
        <p class="alan-ipucu">JPEG, PNG veya WebP, en fazla <?= (int) (FOTO_UST_BAYT / 1024 / 1024) ?> MB. Konum ve kamera bilgileri (EXIF/GPS) kaydedilmeden silinir.</p>
      </div>
      <button type="submit" class="dugme" data-gonder><?= ikon('foto') ?>Yükle</button>
    </form>
    <?php if ($b['foto_var']): ?>
    <form method="post" action="garaj.php">
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <input type="hidden" name="islem" value="foto_sil">
      <button type="submit" class="metin-dugme">Fotoğrafı kaldır</button>
    </form>
    <?php endif; ?>
  </section>

  <section class="arac-baslik" aria-labelledby="arac-adi">
    <h1 id="arac-adi" class="arac-ad"><?= str_replace('-', "\u{2011}", e(arac_adi($arac))) ?></h1>
    <?php if ($arac['plaka'] !== ''): ?><p><span class="plaka-rozet"><?= e($arac['plaka']) ?></span></p><?php endif; ?>
    <dl class="bilgi-listesi">
      <div><dt>Güncel kilometre</dt><dd><?= e(km_bicimle($b['guncel_km'])) ?></dd></div>
      <div><dt>Model yılı</dt><dd><?= $arac['yil'] !== null ? $arac['yil'] : '—' ?></dd></div>
      <div><dt>Motor hacmi</dt><dd><?= $arac['motor_cc'] !== null ? $arac['motor_cc'] . ' cc' : '—' ?></dd></div>
      <div><dt>Renk</dt><dd><?= $arac['renk'] !== '' ? e($arac['renk']) : '—' ?></dd></div>
      <div><dt>Bakım kaydı</dt><dd><?= count($b['kayitlar']) ?><?= $ilkKayit !== null ? ', ilki ' . e(tarih_bicimle($ilkKayit['tarih'])) : '' ?></dd></div>
      <div><dt>Günlük ortalama</dt><dd><?= $b['gunluk_km'] !== null ? e(number_format($b['gunluk_km'], 0, ',', '.')) . ' km' : 'Veri yetersiz' ?></dd></div>
    </dl>
  </section>
</div>

<div class="garaj-izgara bolum">
  <section aria-labelledby="bilgi-baslik">
    <?= bolum_basligi('bilgi-baslik', 'Araç bilgileri', 'Bütün alanlar isteğe bağlıdır; raporda ve kontrol merkezinde görünür.') ?>
    <form method="post" action="garaj.php" class="arac-formu" data-dogrula novalidate>
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <input type="hidden" name="islem" value="arac">
      <?php if ($aracHatalari !== []): ?><div class="form-izgara-tam"><?= hata_ozeti($aracHatalari, 'Araç bilgileri kaydedilmedi.') ?></div><?php endif; ?>
      <?php foreach ([
          'marka' => ['Marka', 'text', 'maxlength="40" autocomplete="off"'],
          'model' => ['Model', 'text', 'maxlength="60" autocomplete="off"'],
          'yil' => ['Model yılı', 'number', 'inputmode="numeric" min="1950" max="' . ((int) date('Y') + 1) . '"'],
          'plaka' => ['Plaka', 'text', 'maxlength="15" autocomplete="off" autocapitalize="characters"'],
          'motor_cc' => ['Motor hacmi (cc)', 'number', 'inputmode="numeric" min="50" max="3000"'],
          'renk' => ['Renk', 'text', 'maxlength="30" autocomplete="off"'],
      ] as $alan => [$etiket, $tip, $ek]): ?>
      <div class="alan">
        <label for="<?= $alan ?>"><?= e($etiket) ?></label>
        <input id="<?= $alan ?>" name="<?= $alan ?>" type="<?= $tip ?>" <?= $ek ?> value="<?= e($aracDeger($alan)) ?>"<?= aria_hata($aracHatalari, $alan) ?>>
        <?= alan_hatasi($aracHatalari, $alan) ?>
      </div>
      <?php endforeach; ?>
      <div class="form-eylemleri">
        <button type="submit" class="dugme dugme-birincil" data-gonder><?= ikon('onay') ?>Bilgileri kaydet</button>
      </div>
    </form>
  </section>

  <section id="km" aria-labelledby="km-baslik">
    <?= bolum_basligi('km-baslik', 'Kilometre', 'Sayaç değerini düzenli girmek, tahmini bakım tarihlerini mümkün kılar.') ?>
    <form method="post" action="garaj.php#km" class="km-formu" data-dogrula novalidate>
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <input type="hidden" name="islem" value="km">
      <div class="alan">
        <label for="guncel_km">Sayaçtaki kilometre</label>
        <div class="satir-form">
          <div class="birimli"><input id="guncel_km" name="guncel_km" type="number" inputmode="numeric" required min="0" max="<?= KM_UST_SINIR ?>" value="<?= e($kmGirdisi ?? (string) $b['guncel_km']) ?>"<?= $kmHatasi !== null ? ' aria-invalid="true" aria-describedby="hata-guncel_km"' : '' ?>><span class="birim" aria-hidden="true">km</span></div>
          <button type="submit" class="dugme">Kaydet</button>
        </div>
        <?php if ($kmHatasi !== null): ?><p class="alan-hatasi" id="hata-guncel_km" role="alert"><?= e($kmHatasi) ?></p><?php endif; ?>
      </div>
    </form>
    <h3 class="alt-baslik">Kilometre geçmişi</h3>
    <?php if ($gecmis === []): ?>
    <p class="soluk">Henüz kilometre girişi yok. Bakım kayıtlarındaki kilometreler de tahminlerde kullanılır.</p>
    <?php else: ?>
    <table class="veri-tablosu">
      <caption class="gorsel-gizli">Kilometre geçmişi, en yeni önce</caption>
      <thead><tr><th scope="col">Tarih</th><th scope="col" class="sayi">Kilometre</th><th scope="col" class="sayi">Fark</th></tr></thead>
      <tbody>
        <?php foreach (array_slice($gecmis, 0, 12) as $i => $g): $onceki = $gecmis[$i + 1] ?? null; ?>
        <tr><th scope="row"><?= e(tarih_bicimle($g['tarih'])) ?></th><td class="sayi"><?= e(km_bicimle($g['km'])) ?></td><td class="sayi soluk"><?= $onceki !== null ? '+' . e(number_format($g['km'] - $onceki['km'], 0, ',', '.')) : '—' ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php endif; ?>
  </section>
</div>
<?php
sayfa_sonu();
