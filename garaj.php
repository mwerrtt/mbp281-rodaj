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
$gorsel = arac_gorseli($arac, $b['foto_var']);
$katalogModel = katalog_bul($arac['katalog_id']);
$kategori = katalog_kategori_adi($katalogModel['kategori'] ?? null);
$seciliKatalog = $aracDeger('katalog_id');
$gruplar = katalog_markaya_gore();
$seciliModel = katalog_bul($seciliKatalog);
$seciliAtif = $seciliModel !== null && katalog_gorseli_var_mi($seciliModel) ? katalog_atfi($seciliModel) : null;
$seciliSurumler = katalog_surumleri($seciliModel);
$seciliSurum = $aracDeger('katalog_surum');
// Önizleme: seçili sürüm → en yeni üretici sürümü → Commons fotoğrafı.
$onizlemeSurum = null;
foreach ($seciliSurumler as $s) {
    if ($s['id'] === $seciliSurum) {
        $onizlemeSurum = $s;
    }
}
$onizlemeSurum ??= $seciliSurumler[0] ?? null;
$yilOnerileri = array_values(array_unique(array_filter(array_column($seciliSurumler, 'yil'), 'is_int')));
// Kayıtlı modelin üretici görselleri var ama girilen yıla ait değilse bunu açıkça söyle.
$yilUyusmuyor = $gorsel['tur'] !== 'uretici' && $gorsel['tur'] !== 'kisisel' && $arac['yil'] !== null && katalog_surumleri($katalogModel) !== [];
$markaAdi = $arac['marka'] !== '' ? $arac['marka'] : null;
$aracVar = count(array_filter($arac, static fn ($v) => $v !== null && $v !== '')) > 0;
$modelAdi = $arac['model'] !== '' ? $arac['model'] : ($markaAdi === null ? ($aracVar ? 'Motosikletim' : 'Motosiklet ekle') : '');

sayfa_basi('Garaj', 'garaj', true, $b);
?>
<section class="arac-sahne gorsel-<?= e($gorsel['tur']) ?>" aria-labelledby="arac-adi" data-arac-sahne data-surum-boyasi="<?= e($gorsel['surum']['renk'] ?? '') ?>" data-boya="<?= e($arac['renk']) ?>">
  <div class="arac-sahne-gorsel">
    <?php if ($gorsel['tur'] === 'uretici'): $izMetni = mb_strtoupper($modelAdi, 'UTF-8'); ?>
    <svg class="sahne-iz" viewBox="0 -85 <?= max(120, mb_strlen($izMetni) * 65) ?> 100" aria-hidden="true" focusable="false">
      <text><?= e($izMetni) ?></text>
    </svg>
    <?php endif; ?>
    <?php if ($gorsel['src'] !== null): ?>
    <img src="<?= e($gorsel['src']) ?>"<?= $gorsel['srcset'] !== null ? ' srcset="' . e($gorsel['srcset']) . '" sizes="(max-width: 960px) 100vw, 64vw"' : '' ?> alt="<?= e($gorsel['alt']) ?>" width="<?= $gorsel['en'] ?>" height="<?= $gorsel['boy'] ?>" fetchpriority="high" decoding="async" data-arac-gorsel>
    <?php endif; ?>
    <div class="arac-sahne-bos">
      <span class="bos-iz" aria-hidden="true"><?= e(mb_strtoupper($markaAdi ?? 'Rodaj', 'UTF-8')) ?></span>
      <p><?= $gorsel['tur'] === 'yok' ? ($katalogModel !== null ? 'Bu model için katalogda fotoğraf yok.' : 'Henüz fotoğraf yok.') : 'Fotoğraf yüklenemedi.' ?> <a href="#foto">Kendi fotoğrafınızı ekleyin</a>.</p>
    </div>
  </div>
  <div class="arac-sahne-metin">
    <?php if ($markaAdi !== null): ?><p class="arac-marka"><?= e($markaAdi) ?></p><?php endif; ?>
    <h1 id="arac-adi" class="arac-model"><?php if ($markaAdi !== null): ?><span class="gorsel-gizli"><?= e($markaAdi) ?> </span><?php endif; ?><?= str_replace('-', "\u{2011}", e($modelAdi)) ?></h1>
    <?php if ($arac['plaka'] !== ''): ?><p class="arac-plaka"><span class="plaka-rozet"><?= e($arac['plaka']) ?></span></p><?php endif; ?>
  </div>
  <div class="arac-sahne-alt">
    <dl class="arac-olcumler">
      <div><dt>Kilometre</dt><dd><?= e(number_format($b['guncel_km'], 0, ',', '.')) ?><small> km</small></dd></div>
      <div><dt>Model yılı</dt><dd><?= $arac['yil'] !== null ? $arac['yil'] : '—' ?></dd></div>
      <div><dt>Motor</dt><dd><?= $arac['motor_cc'] !== null ? e(number_format($arac['motor_cc'], 0, ',', '.')) . '<small> cc</small>' : '—' ?></dd></div>
      <div><dt>Sınıf</dt><dd><?= $kategori !== null ? e($kategori) : '—' ?></dd></div>
    </dl>
    <div class="arac-eylemleri">
      <a class="dugme dugme-birincil" href="#arac-duzenle"><?= ikon('duzenle') ?><?= $aracVar ? 'Motosikleti düzenle' : 'Motosiklet ekle' ?></a>
      <a class="dugme" href="#foto"><?= ikon('foto') ?><?= $gorsel['tur'] === 'kisisel' ? 'Fotoğrafı değiştir' : 'Fotoğraf ekle' ?></a>
      <?php if ($aracVar): ?><a class="dugme" href="garaj-sil.php?kapsam=motosiklet"><?= ikon('sil') ?>Motosikleti kaldır</a><?php endif; ?>
    </div>
  </div>
  <?php if ($gorsel['tur'] === 'uretici'): $sv = $gorsel['surum']; ?>
  <p class="gorsel-atif"><?= e(surum_etiketi($sv)) ?>. Görsel: <?= $gorsel['atif']['kaynak'] !== null ? '<a href="' . e($gorsel['atif']['kaynak']) . '" rel="noopener" target="_blank">' . e($gorsel['atif']['marka']) . ' resmî sitesi</a>' : e($gorsel['atif']['marka']) . ' resmî sitesi' ?>, yalnızca yerel kullanım için önbellekte.<?= $gorsel['eslesme'] === 'en-yeni' && $arac['yil'] === null ? ' Model yılı girilmediği için en yeni model yılı gösteriliyor.' : '' ?></p>
  <?php elseif ($gorsel['tur'] === 'katalog' && $gorsel['atif'] !== null): $a = $gorsel['atif']; ?>
  <p class="gorsel-atif">Katalog fotoğrafı: <a href="<?= e($a['kaynak']) ?>" rel="noopener" target="_blank"><?= e($a['yazar']) ?></a>, <?= $a['lisans_url'] !== null ? '<a href="' . e($a['lisans_url']) . '" rel="noopener license" target="_blank">' . e($a['lisans']) . '</a>' : e($a['lisans']) ?>, Wikimedia Commons. Temsilî görseldir; sizin motosikletiniz değildir.<?= $yilUyusmuyor ? ' ' . e((string) $arac['yil']) . ' model yılı için üretici görseli yok; başka yılın görseli gösterilmez.' : '' ?></p>
  <?php elseif ($gorsel['tur'] === 'kisisel'): ?>
  <p class="gorsel-atif">Kendi fotoğrafınız. Yalnızca siz görebilirsiniz.</p>
  <?php endif; ?>
</section>

<dl class="arac-ek">
  <div><dt>Renk</dt><dd><?= $arac['renk'] !== '' ? e($arac['renk']) : '—' ?></dd></div>
  <div><dt>Bakım kaydı</dt><dd><?= count($b['kayitlar']) ?><?= $ilkKayit !== null ? ', ilki ' . e(tarih_bicimle($ilkKayit['tarih'])) : '' ?></dd></div>
  <div><dt>Günlük ortalama</dt><dd><?= $b['gunluk_km'] !== null ? e(number_format($b['gunluk_km'], 0, ',', '.')) . ' km' : 'Veri yetersiz' ?></dd></div>
  <?php if ($katalogModel !== null && katalog_yil_araligi($katalogModel) !== null): ?><div><dt>Üretim</dt><dd><?= e(katalog_yil_araligi($katalogModel)) ?></dd></div><?php endif; ?>
</dl>

<div class="garaj-izgara bolum">
  <section id="arac-duzenle" aria-labelledby="bilgi-baslik">
    <?= bolum_basligi('bilgi-baslik', 'Motosiklet', 'Kataloğdan marka ve modelinizi seçin. Listede yoksa elle tanımlayın. Plaka dışındaki bütün alanlar raporda görünür.') ?>
    <form method="post" action="garaj.php#arac-duzenle" class="arac-formu" data-dogrula data-katalog-formu novalidate>
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <input type="hidden" name="islem" value="arac">
      <?php if ($aracHatalari !== []): ?><div class="form-izgara-tam"><?= hata_ozeti($aracHatalari, 'Motosiklet bilgileri kaydedilmedi.') ?></div><?php endif; ?>
      <div class="alan js-gerekli">
        <label for="marka_sec">Marka</label>
        <select id="marka_sec" data-marka-sec>
          <option value="">Marka seçin</option>
          <?php foreach ($gruplar as $g): ?>
          <option value="<?= e($g['ad']) ?>"<?= $seciliModel !== null && $seciliModel['marka'] === $g['ad'] ? ' selected' : '' ?>><?= e($g['ad']) ?><?= $g['modeller'] === [] ? ' (katalogda model yok)' : '' ?></option>
          <?php endforeach; ?>
          <option value="__diger">Başka bir marka</option>
        </select>
      </div>
      <div class="alan">
        <label for="katalog_id">Model</label>
        <select id="katalog_id" name="katalog_id" data-model-sec<?= aria_hata($aracHatalari, 'katalog_id') ?>>
          <option value="">Katalogda yok, elle gireceğim</option>
          <?php foreach ($gruplar as $g): if ($g['modeller'] === []) { continue; } ?>
          <optgroup label="<?= e($g['ad']) ?>">
            <?php foreach ($g['modeller'] as $m): $atif = katalog_gorseli_var_mi($m) ? katalog_atfi($m) : null; $ilkSurum = katalog_surumleri($m)[0] ?? null; ?>
            <option value="<?= e($m['id']) ?>" data-marka="<?= e($m['marka']) ?>" data-model="<?= e($m['model']) ?>"<?php
              if ($ilkSurum !== null) { echo ' data-gorsel="' . e($ilkSurum['gorsel_kucuk'] ?? $ilkSurum['gorsel']) . '" data-uretici="1" data-atif="' . e(surum_etiketi($ilkSurum) . ', ' . $m['marka'] . ' resmî sitesi') . '"'; }
              elseif ($atif !== null) { echo ' data-gorsel="' . e($m['gorsel_kucuk'] ?? $m['gorsel']) . '" data-atif="' . e($atif['yazar'] . ', ' . $atif['lisans']) . '"'; }
              if (!empty($ilkSurum['renk'])) { echo ' data-renk="' . e($ilkSurum['renk']) . '"'; }
              if (is_int($m['motor_cc'] ?? null)) { echo ' data-cc="' . $m['motor_cc'] . '"'; }
              if (is_int($m['yil_baslangic'] ?? null)) { echo ' data-yil-bas="' . $m['yil_baslangic'] . '"'; }
              if (is_int($m['yil_bitis'] ?? null)) { echo ' data-yil-bit="' . $m['yil_bitis'] . '"'; }
              if (!is_int($m['yil_baslangic'] ?? null) && katalog_yil_araligi($m) !== null) { echo ' data-yil-metni="' . e(katalog_yil_araligi($m)) . '"'; }
            ?><?= $seciliKatalog === $m['id'] ? ' selected' : '' ?>><?= e($m['model']) ?><?= katalog_yil_araligi($m) !== null ? ' (' . e(katalog_yil_araligi($m)) . ')' : '' ?></option>
            <?php endforeach; ?>
          </optgroup>
          <?php endforeach; ?>
        </select>
        <?= alan_hatasi($aracHatalari, 'katalog_id') ?>
        <p class="alan-ipucu" data-yil-ipucu><?= $seciliModel !== null && katalog_yil_araligi($seciliModel) !== null ? 'Üretim: ' . e(katalog_yil_araligi($seciliModel)) . '.' : 'Katalogdaki model seçildiğinde marka, model ve motor hacmi otomatik doldurulur.' ?></p>
      </div>
      <div class="alan" data-surum-alani<?= $seciliSurumler === [] ? ' hidden' : '' ?>>
        <label for="katalog_surum">Model yılı ve renk</label>
        <select id="katalog_surum" name="katalog_surum" data-surum-sec<?= aria_hata($aracHatalari, 'katalog_surum') ?>>
          <option value="">Otomatik: girdiğim model yılına göre</option>
          <?php foreach ($seciliSurumler as $s): ?>
          <option value="<?= e($s['id']) ?>" data-gorsel="<?= e($s['gorsel_kucuk'] ?? $s['gorsel']) ?>"<?= $s['yil'] !== null ? ' data-yil="' . $s['yil'] . '"' : '' ?><?= $s['renk'] !== null ? ' data-renk="' . e($s['renk']) . '"' : '' ?><?= $seciliSurum === $s['id'] ? ' selected' : '' ?>><?= e(surum_etiketi($s)) ?></option>
          <?php endforeach; ?>
        </select>
        <?= alan_hatasi($aracHatalari, 'katalog_surum') ?>
        <p class="alan-ipucu">Üreticinin resmî görselleri model yılına ve renge göre ayrılır. Bir sürüm seçtiğinizde bilinen model yılı ve renk forma aktarılır. Rengi aracınıza göre düzenleyebilirsiniz.</p>
      </div>
      <?php $onizGorsel = $onizlemeSurum !== null ? ($onizlemeSurum['gorsel_kucuk'] ?? $onizlemeSurum['gorsel']) : ($seciliAtif !== null ? ($seciliModel['gorsel_kucuk'] ?? $seciliModel['gorsel']) : null); ?>
      <figure class="katalog-onizleme<?= $onizGorsel === null ? ' bos' : '' ?><?= $onizlemeSurum !== null ? ' uretici' : '' ?>" data-katalog-onizleme aria-live="polite">
        <div class="onizleme-sahne"><img<?= $onizGorsel !== null ? ' src="' . e($onizGorsel) . '"' : '' ?> alt="" width="800" height="500" loading="lazy" decoding="async"<?= $onizGorsel === null ? ' hidden' : '' ?>></div>
        <figcaption><?php
          if ($onizlemeSurum !== null) { echo e(surum_etiketi($onizlemeSurum)) . '. Görsel: ' . e($seciliModel['marka']) . ' resmî sitesi.'; }
          elseif ($seciliAtif !== null) { echo 'Fotoğraf: ' . e($seciliAtif['yazar'] . ', ' . $seciliAtif['lisans']); }
          else { echo $seciliModel !== null ? 'Bu model için katalog görseli yok; kendi fotoğrafınızı ekleyebilirsiniz.' : 'Model seçildiğinde görseli burada görünür.'; }
        ?></figcaption>
      </figure>
      <fieldset class="elle-giris form-izgara-tam" data-elle-giris>
        <legend>Katalogda yoksa elle tanımlayın</legend>
        <div class="alan">
          <label for="marka">Marka</label>
          <input id="marka" name="marka" type="text" maxlength="40" autocomplete="off" value="<?= e($aracDeger('marka')) ?>"<?= aria_hata($aracHatalari, 'marka') ?>>
          <?= alan_hatasi($aracHatalari, 'marka') ?>
        </div>
        <div class="alan">
          <label for="model">Model</label>
          <input id="model" name="model" type="text" maxlength="60" autocomplete="off" value="<?= e($aracDeger('model')) ?>"<?= aria_hata($aracHatalari, 'model') ?>>
          <?= alan_hatasi($aracHatalari, 'model') ?>
        </div>
      </fieldset>
      <?php foreach ([
          'yil' => ['Model yılı', 'number', 'inputmode="numeric" min="1950" max="' . ((int) date('Y') + 1) . '"'],
          'motor_cc' => ['Motor hacmi (cc)', 'number', 'inputmode="numeric" min="50" max="3000"'],
          'plaka' => ['Plaka', 'text', 'maxlength="15" autocomplete="off" autocapitalize="characters"'],
          'renk' => ['Renk', 'text', 'maxlength="30" autocomplete="off"'],
      ] as $alan => [$etiket, $tip, $ek]): ?>
      <div class="alan">
        <label for="<?= $alan ?>"><?= e($etiket) ?></label>
        <input id="<?= $alan ?>" name="<?= $alan ?>" type="<?= $tip ?>" <?= $ek ?><?= $alan === 'yil' ? ' list="yil-onerileri"' : '' ?> value="<?= e($aracDeger($alan)) ?>"<?= aria_hata($aracHatalari, $alan) ?>>
        <?php if ($alan === 'yil'): ?><datalist id="yil-onerileri" data-yil-onerileri><?php foreach ($yilOnerileri as $y): ?><option value="<?= $y ?>"></option><?php endforeach; ?></datalist><?php endif; ?>
        <?= alan_hatasi($aracHatalari, $alan) ?>
      </div>
      <?php endforeach; ?>
      <div class="form-eylemleri">
        <button type="submit" class="dugme dugme-birincil" data-gonder><?= ikon('onay') ?>Motosikleti kaydet</button>
      </div>
    </form>
  </section>

  <div class="garaj-yan">
  <section id="foto" aria-labelledby="foto-baslik">
    <?= bolum_basligi('foto-baslik', 'Fotoğraf', 'Kendi fotoğrafınız katalog fotoğrafının yerine gösterilir ve yalnızca size sunulur.') ?>
    <?php if ($b['foto_var']): ?>
    <div class="arac-foto kucuk"><img src="foto.php?v=<?= e(substr((string) $arac['foto'], 17, 8)) ?>" alt="Yüklediğiniz fotoğraf" width="1600" height="1000" loading="lazy" decoding="async" data-foto-onizleme></div>
    <?php endif; ?>
    <form method="post" action="garaj.php#foto" enctype="multipart/form-data" class="foto-formu" data-foto-formu>
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <input type="hidden" name="islem" value="foto">
      <div class="alan">
        <label for="foto"><?= $b['foto_var'] ? 'Fotoğrafı değiştir' : 'Kendi fotoğrafınızı ekleyin' ?></label>
        <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" required<?= $fotoHatasi !== null ? ' aria-invalid="true" aria-describedby="hata-foto"' : '' ?>>
        <?php if ($fotoHatasi !== null): ?><p class="alan-hatasi" id="hata-foto" role="alert"><?= e($fotoHatasi) ?></p><?php endif; ?>
        <p class="alan-ipucu">JPEG, PNG veya WebP, en fazla <?= (int) (FOTO_UST_BAYT / 1024 / 1024) ?> MB. Konum ve kamera bilgileri (EXIF/GPS) kaydedilmeden silinir.</p>
      </div>
      <button type="submit" class="dugme" data-gonder><?= ikon('foto') ?>Yükle</button>
    </form>
    <?php if ($b['foto_var']): ?>
    <form method="post" action="garaj.php#foto">
      <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
      <input type="hidden" name="islem" value="foto_sil">
      <button type="submit" class="metin-dugme">Fotoğrafı kaldır<?= $katalogModel !== null ? ', katalog fotoğrafına dön' : '' ?></button>
    </form>
    <?php endif; ?>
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
</div>
<section class="bolum" aria-labelledby="garaj-yonetimi">
  <h2 id="garaj-yonetimi">Garaj yönetimi</h2>
  <p>Araçla birlikte bütün bakım ve kilometre kayıtlarını silerek yeniden başlayabilirsiniz.</p>
  <a class="dugme" href="garaj-sil.php?kapsam=garaj"><?= ikon('sil') ?>Garajı tamamen temizle</a>
</section>
<?php
sayfa_sonu();
