<?php
/**
 * Rodaj — bakım paneli.
 *  - Güncel kilometre girişi (POST + CSRF)
 *  - Bakım durumları (kalan / geciken / kayıt yok)
 *  - Tür ve tarih filtresi, tüm ve filtrelenmiş kayıtların ayrı özetleri
 *  - Kayıt listesi (düzenle / sil)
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
            veri_guncelle(['bakim', 'kullanicilar'], static function (array $v) use ($kullanici, $yeniKm): array {
                $enYuksek = en_yuksek_km(kullanici_kayitlari($v['bakim']['kayitlar'], $kullanici['id']));
                if ($yeniKm < $enYuksek) {
                    throw new DomainException('Güncel kilometre, en yüksek bakım kaydındaki kilometreden (' . km_bicimle($enYuksek) . ') küçük olamaz.');
                }
                foreach ($v['kullanicilar']['kullanicilar'] as $i => $k) {
                    if ($k['id'] === $kullanici['id']) {
                        $v['kullanicilar']['kullanicilar'][$i]['guncel_km'] = $yeniKm;
                    }
                }
                return ['kullanicilar' => $v['kullanicilar']];
            });
            bildirim_ekle('basari', 'Güncel kilometre ' . km_bicimle($yeniKm) . ' olarak kaydedildi.');
            yonlendir('index.php');
        } catch (DomainException $hata) {
            $kmHatasi = $hata->getMessage();
        }
    }
    http_response_code(422);
}

// --- Veri ve hesaplar --------------------------------------------------------
$tumKayitlar = kayitlari_sirala(kullanici_kayitlari(veri_oku('bakim')['kayitlar'], $kullanici['id']));
// Kilometre sayacı geri gitmez: güncel km hiçbir zaman en yüksek kayıttan düşük kabul edilmez.
$guncelKm = max((int) ($kullanici['guncel_km'] ?? 0), en_yuksek_km($tumKayitlar));

[$filtre, $filtreUyarilari] = filtreyi_dogrula($_GET);
$filtreAktif = filtre_aktif_mi($filtre);
$filtreliKayitlar = kayitlari_filtrele($tumKayitlar, $filtre);
$durumlar = durumlari_onem_sirala(bakim_durumlari($tumKayitlar, $guncelKm));

$sayac = ['geciken' => 0, 'yaklasan' => 0, 'kayit_yok' => 0, 'guncel' => 0];
foreach ($durumlar as $d) {
    $sayac[$d['durum']]++;
}

$siradaki = $durumlar[0] ?? null;

sayfa_basi('Bakım paneli', 'panel');
?>
<section class="panel-ust" aria-labelledby="panel-baslik">
  <div class="panel-kimlik">
    <h1 id="panel-baslik" class="panel-baslik">Bakım paneli</h1>
    <p class="selam">Merhaba, <?= e($kullanici['ad']) ?>.</p>
  </div>

  <form method="post" action="index.php" class="plaka" data-dogrula novalidate aria-labelledby="plaka-baslik">
    <input type="hidden" name="islem" value="km_guncelle">
    <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
    <p class="plaka-baslik" id="plaka-baslik">Güncel kilometre</p>
    <p class="plaka-deger" aria-hidden="true"><?= e(number_format($guncelKm, 0, ',', '.')) ?><span class="plaka-birim">km</span></p>
    <div class="alan plaka-alan">
      <label for="guncel_km">Yeni kilometre</label>
      <div class="satir">
        <input id="guncel_km" name="guncel_km" type="number" inputmode="numeric" required min="0" max="<?= KM_UST_SINIR ?>" step="1"
               value="<?= e($kmGirdisi ?? (string) $guncelKm) ?>"<?= $kmHatasi !== null ? ' aria-invalid="true" aria-describedby="hata-guncel_km"' : '' ?>>
        <button type="submit" class="dugme dugme-plaka">Güncelle</button>
      </div>
      <?php if ($kmHatasi !== null): ?><p class="alan-hatasi" id="hata-guncel_km" role="alert"><?= e($kmHatasi) ?></p><?php endif; ?>
    </div>
  </form>

  <div class="panel-ozet" aria-label="Durum özeti">
    <?php if ($siradaki !== null): ?>
    <div class="siradaki siradaki-<?= e($siradaki['durum']) ?>">
      <p class="siradaki-baslik">Önce bakılacak</p>
      <p class="siradaki-tur"><?= e($siradaki['etiket']) ?></p>
      <p class="siradaki-mesaj"><span class="durum-isaret" aria-hidden="true"></span><?= e(in_array($siradaki['durum'], ['geciken', 'kayit_yok'], true) ? $siradaki['mesaj'] : $siradaki['durum_etiketi'] . ', ' . lcfirst_tr($siradaki['mesaj'])) ?></p>
    </div>
    <?php endif; ?>
    <ul class="sayac-listesi">
      <li class="sayac sayac-geciken"><span class="sayac-sayi"><?= $sayac['geciken'] ?></span> gecikti</li>
      <li class="sayac sayac-yaklasan"><span class="sayac-sayi"><?= $sayac['yaklasan'] ?></span> yaklaşıyor</li>
      <li class="sayac sayac-guncel"><span class="sayac-sayi"><?= $sayac['guncel'] ?></span> güncel</li>
      <li class="sayac sayac-kayit_yok"><span class="sayac-sayi"><?= $sayac['kayit_yok'] ?></span> kayıt yok</li>
    </ul>
  </div>
</section>

<section class="serit-bolumu" aria-labelledby="durum-baslik">
  <div class="bolum-baslik">
    <h2 id="durum-baslik">Bakım durumu</h2>
    <p class="bolum-aciklama"><?= km_bicimle($guncelKm) ?> için hesaplandı. Kalan mesafe <?= km_bicimle(YAKLASAN_ESIK_KM) ?> veya altına inince bakım “yaklaşıyor” sayılır.</p>
  </div>
  <ol class="serit-listesi">
    <?php foreach ($durumlar as $d): $o = serit_olculeri($d); ?>
    <li class="serit serit-<?= e($d['durum']) ?>" data-tur="<?= e($d['tur']) ?>" data-durum="<?= e($d['durum']) ?>">
      <div class="serit-ad">
        <h3><?= e($d['etiket']) ?></h3>
        <p class="serit-aralik">Örnek aralık <?= km_bicimle($d['aralik_km']) ?></p>
      </div>
      <p class="durum-rozet"><span class="durum-isaret" aria-hidden="true"></span><?= e($d['durum_etiketi']) ?></p>
      <div class="serit-cubuk" aria-hidden="true">
        <svg viewBox="0 0 1000 28" preserveAspectRatio="none" focusable="false">
          <?php if ($o === null): ?>
          <line class="cubuk-bos" x1="0" y1="14" x2="1000" y2="14"/>
          <?php else: ?>
          <rect class="cubuk-ray" x="0" y="11" width="1000" height="6"/>
          <rect class="cubuk-asim" x="<?= $o['bakim'] ?>" y="11" width="<?= round(1000 - $o['bakim'], 1) ?>" height="6"/>
          <rect class="cubuk-dolu" x="0" y="11" width="<?= $o['dolu'] ?>" height="6"/>
          <rect class="cubuk-esik" x="<?= $o['esik'] ?>" y="5" width="2" height="18"/>
          <rect class="cubuk-bakim" x="<?= $o['bakim'] - 1 ?>" y="2" width="3" height="24"/>
          <rect class="cubuk-ibre" x="<?= max(0, $o['dolu'] - 2) ?>" y="0" width="4" height="28"/>
          <?php endif; ?>
        </svg>
      </div>
      <div class="serit-bilgi">
        <p class="serit-mesaj"><?= e($d['mesaj']) ?></p>
        <?php if ($d['son_kayit'] !== null): ?>
        <p class="serit-ayrinti">Son bakım <?= km_bicimle($d['son_kayit']['km']) ?> (<?= e(tarih_bicimle($d['son_kayit']['tarih'])) ?>), sonraki <?= km_bicimle((int) $d['sonraki_km']) ?>.</p>
        <?php else: ?>
        <p class="serit-ayrinti">İlk kaydı ekleyince kalan mesafe hesaplanır.</p>
        <?php endif; ?>
      </div>
      <p class="serit-eylem">
        <?php if ($d['son_kayit'] !== null): ?>
        <a href="index.php?tur=<?= e(rawurlencode($d['tur'])) ?>#kayitlar">Geçmişi göster<span class="gorsel-gizli">: <?= e($d['etiket']) ?></span></a>
        <?php else: ?>
        <a href="ekle.php?tur=<?= e(rawurlencode($d['tur'])) ?>">Kayıt ekle<span class="gorsel-gizli">: <?= e($d['etiket']) ?></span></a>
        <?php endif; ?>
      </p>
    </li>
    <?php endforeach; ?>
  </ol>
  <p class="dipnot"><?= e(ARALIK_UYARI_METNI) ?> Aralıklar <code>lib/ayarlar.php</code> dosyasından değiştirilebilir.</p>
</section>

<section class="kayit-bolumu" id="kayitlar" aria-labelledby="kayit-baslik">
  <div class="bolum-baslik">
    <h2 id="kayit-baslik">Bakım kayıtları</h2>
    <a class="dugme dugme-birincil" href="ekle.php">Bakım ekle</a>
  </div>

  <form method="get" action="index.php" class="filtre-formu" id="filtre-formu" data-filtre-formu>
    <div class="alan">
      <label for="f-tur">Bakım türü</label>
      <select id="f-tur" name="tur"><?= tur_secenekleri($filtre['tur'], true, 'Tümü') ?></select>
    </div>
    <div class="alan">
      <label for="f-baslangic">Başlangıç</label>
      <input id="f-baslangic" name="baslangic" type="date" value="<?= e($filtre['baslangic']) ?>">
    </div>
    <div class="alan">
      <label for="f-bitis">Bitiş</label>
      <input id="f-bitis" name="bitis" type="date" value="<?= e($filtre['bitis']) ?>">
    </div>
    <div class="form-eylemleri">
      <button type="submit" class="dugme">Filtrele</button>
      <a class="dugme dugme-ikincil" href="index.php?filtre=temiz#kayitlar" data-filtre-temizle>Temizle</a>
    </div>
  </form>

  <?php foreach ($filtreUyarilari as $uyari): ?>
    <p class="bildirim bildirim-uyari" role="status"><?= e($uyari) ?></p>
  <?php endforeach; ?>
  <p class="bildirim bildirim-bilgi" role="status" data-geri-yukleme-notu hidden>Son filtre tercihiniz bu tarayıcıdan geri yüklendi.</p>

  <div class="ozetler">
    <div class="ozet" data-ozet="tum">
      <h3 class="ozet-baslik">Tüm kayıtlar</h3>
      <p class="ozet-deger" data-toplam><?= e(para_bicimle(toplam_kurus($tumKayitlar))) ?></p>
      <p class="ozet-alt"><?= count($tumKayitlar) ?> kayıt, toplam harcama</p>
    </div>
    <div class="ozet<?= $filtreAktif ? ' ozet-vurgu' : '' ?>" data-ozet="filtreli">
      <h3 class="ozet-baslik">Filtrelenmiş kayıtlar</h3>
      <p class="ozet-deger" data-toplam><?= e(para_bicimle(toplam_kurus($filtreliKayitlar))) ?></p>
      <p class="ozet-alt">
        <?php if ($filtreAktif):
            $parcalar = [$filtre['tur'] !== '' ? tur_etiketi($filtre['tur']) : 'Tüm türler'];
            if ($filtre['baslangic'] !== '') { $parcalar[] = tarih_bicimle($filtre['baslangic']) . ' ve sonrası'; }
            if ($filtre['bitis'] !== '') { $parcalar[] = tarih_bicimle($filtre['bitis']) . ' ve öncesi'; }
        ?>
          <?= count($filtreliKayitlar) ?> kayıt. <?= e(implode(', ', $parcalar)) ?>.
        <?php else: ?>
          <?= count($filtreliKayitlar) ?> kayıt. Filtre uygulanmadı.
        <?php endif; ?>
      </p>
    </div>
  </div>

  <?php if ($filtreliKayitlar === []): ?>
    <p class="bos-durum"><?= $tumKayitlar === [] ? 'Henüz bakım kaydı yok. İlk kaydı ekleyerek başlayın.' : 'Bu filtreye uyan kayıt bulunamadı.' ?></p>
  <?php else: ?>
  <div class="tablo-sarmal">
    <table class="kayit-tablosu">
      <caption class="gorsel-gizli">Bakım kayıtları<?= $filtreAktif ? ' (filtrelenmiş)' : '' ?></caption>
      <thead>
        <tr><th scope="col">Tarih</th><th scope="col">Tür</th><th scope="col" class="sayi">Kilometre</th><th scope="col" class="sayi">Ücret</th><th scope="col">Not</th><th scope="col"><span class="gorsel-gizli">İşlemler</span></th></tr>
      </thead>
      <tbody>
        <?php foreach ($filtreliKayitlar as $k): ?>
        <tr>
          <td data-etiket="Tarih"><?= e(tarih_bicimle($k['tarih'])) ?></td>
          <td data-etiket="Tür"><?= e(tur_etiketi($k['tur'])) ?></td>
          <td data-etiket="Kilometre" class="sayi"><?= e(km_bicimle($k['km'])) ?></td>
          <td data-etiket="Ücret" class="sayi"><?= e(para_bicimle((int) round($k['ucret'] * 100))) ?></td>
          <td data-etiket="Not" class="not-hucre"><?= $k['not'] !== '' ? nl2br(e($k['not'])) : '<span class="soluk">—</span>' ?></td>
          <td class="islemler">
            <a href="duzenle.php?id=<?= e($k['id']) ?>">Düzenle</a>
            <form method="post" action="sil.php" data-onay="<?= e(tarih_bicimle($k['tarih']) . ' tarihli ' . tur_etiketi($k['tur']) . ' kaydı silinsin mi? Bu işlem geri alınamaz.') ?>">
              <input type="hidden" name="csrf" value="<?= e(csrf_jetonu()) ?>">
              <input type="hidden" name="id" value="<?= e($k['id']) ?>">
              <button type="submit" class="metin-dugme tehlike">Sil</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</section>
<?php
sayfa_sonu();
