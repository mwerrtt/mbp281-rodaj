# Rodaj – Motosiklet Bakım Takip Uygulaması

İzmir Ekonomi Üniversitesi · İnternet Programcılığı II · 2026–2027 Güz dönem projesi

Rodaj, motosiklet sahiplerinin bakım kayıtlarını tek yerde tutmasını sağlayan bir PHP web uygulamasıdır. Yapılan bakımları (yağ, zincir, lastik, balata vb.) tarih, kilometre, ücret ve notla kaydeder. Güncel kilometreye ve son bakımdan bu yana geçen süreye göre yaklaşan veya geciken bakımları gösterir; masrafları aylık, yıllık ve kategoriye göre çizer.

## Özellikler

### Ödevin zorunlu kapsamı
- **Bakım kaydı (CRUD):** Bakım ekleme, listeleme, düzenleme ve silme. Her kaydın değişmeyen benzersiz bir `id` alanı vardır.
- **Yaklaşan bakım uyarısı:** Kullanıcı güncel kilometreyi girer. Uygulama her bakım türünün son kaydına ve aralığına göre kalan kilometreyi hesaplar; kaydı olmayan türleri ayrıca gösterir.
- **Filtreleme ve özet:** Bakım türü, tarih aralığı ve metin aramasıyla filtreleme. "Tüm kayıtlar" ve "Filtrelenmiş kayıtlar" toplamları ayrı gösterilir.
- **Kalıcı veri:** Kayıtlar `data/bakim.json`, kullanıcılar `data/kullanicilar.json` dosyasında tutulur.
- **Giriş sistemi:** `password_hash` / `password_verify` ve PHP `session`. Başarılı girişte oturum kimliği yenilenir; çerez HttpOnly ve SameSite=Lax'tır.
- **localStorage tercihi:** Son filtre (tür, tarih aralığı, arama, sıralama) ve tema tercihi saklanır. Parola, parola hashi ve oturum bilgisi localStorage'a yazılmaz.
- **Doğrulama:** Boş alan, yanlış veri tipi, negatif değer, geçersiz tarih ve bakım türü, bilinmeyen kayıt kimliği hem tarayıcıda hem PHP tarafında Türkçe mesajla reddedilir.

### Ek ürün özellikleri
| Sayfa | İçerik |
|---|---|
| `giris.php` | Karşılama ve giriş ekranı |
| `index.php` | Kontrol merkezi: güncel km, önce bakılacak tür, km cetveli, sıradaki bakımlar, son kayıtlar, araç kartı, 12 aylık masraf özeti, hızlı ekleme |
| `gecmis.php` | Kronolojik bakım geçmişi (yıl ve ay gruplu), gelişmiş filtre, arama, sıralama, CSV bağlantısı |
| `plan.php` | Her tür için durum şeridi; kullanıcının düzenleyebildiği km ve süre aralıkları, örnek değerlere dönme |
| `takvim.php` | Aylık takvim: yapılan, planlanan ve tahmini bakım günleri; seçilen güne "Bakım planla" formu; yaklaşan bakım ajandası |
| `masraflar.php` | Toplam, yıllık, kayıt başına ve km başına maliyet; aylık, yıllık ve kategori grafikleri |
| `garaj.php` | Dijital garaj: katalogdan marka, model, model yılı ve renk sürümü seçimi (ya da elle tanımlama), model fotoğrafı, kişisel fotoğraf, güncel km ve km geçmişi |
| `garaj-sil.php` | Onay sayfasıyla yalnızca motosiklet bilgisini ya da bütün garaj verisini (fotoğraf, km geçmişi, bakım kayıtları) silme |
| `katalog-surum.php` | Seçilen modelin üretici sürümlerini (yıl ve renk) JSON olarak verir; yalnızca oturum açmış kullanıcıya |
| `kaynaklar.php` | Katalog fotoğraflarının kaynak, yazar ve lisans listesi (herkese açık) |
| `bildirimler.php` | Geciken ve yaklaşan bakımlardan üretilen bildirimler; okundu / okunmadı işaretleme |
| `rapor.php` | Yazdırılabilir bakım raporu |
| `disa-aktar.php` | Filtreye uygun kayıtların CSV dışa aktarımı |

- **Tema:** Açık, koyu ve sistem teması; tercih localStorage'da saklanır.
- **Mobil kullanım:** 960 px altında alt gezinme çubuğu ve ortada büyük "Ekle" düğmesi; dokunma hedefleri en az 44 px.
- **Durum arayüzleri:** Boş, başarılı (toast), hatalı (alan altı mesaj ve form üstü hata özeti) ve yükleniyor (gönderim sırasında `aria-busy`) durumları.
- **Hareket:** Sayfa geçişleri (View Transitions), sayaç ve grafik girişleri, zeminde fareyi izleyen soluk nokta ağı (`assets/js/yildizlar.js`; veri alanlarının arkasında kalır). `prefers-reduced-motion: reduce` altında hepsi kapanır.
- **Grafikler:** Sunucuda SVG olarak çizilir; her grafiğin altında aynı verinin erişilebilir tablosu bulunur.

### JavaScript kapalıyken
Bütün işlevler sunucu tarafında çalışır: giriş, ekleme, düzenleme, silme (onay sayfasıyla), filtre, grafikler, takvim, bildirimler, fotoğraf yükleme ve CSV. JavaScript yalnızca kolaylık ekler: anlık doğrulama, silme penceresi, filtre tercihinin geri yüklenmesi, tema düğmeleri, parola göster, yüklemeden önce fotoğrafı küçültme ve hareketler. JavaScript gerektiren düğmeler (ör. parola göster, yazdır) JavaScript yokken gizlenir.

## Kullanılan teknolojiler

| Amaç | Kullanım |
|---|---|
| Sunucu işlemleri | PHP (8.0 ve üzeri), GD eklentisi (fotoğraf yeniden kodlama) |
| Arayüz | HTML ve CSS |
| Tarayıcı işlemleri | JavaScript (framework yok) |
| Kalıcı veri | JSON dosyaları (`data/`) |
| Tercih saklama | localStorage |
| Yazı tipi | Archivo ve Barlow Condensed Bold (ikisi de SIL Open Font License 1.1; `assets/fonts/OFL-*.txt`), yerel olarak sunulur |
| Yerel çalıştırma | XAMPP veya PHP yerleşik sunucusu |
| Sürüm kontrolü | Git |

Uygulama bütün varlıkları yerelden sunar. Node geliştirme sırasında yazı tipi kaynağı ve Playwright tabanlı üretici görseli toplayıcısı için kullanılır.

## Klasör yapısı

```
rodaj/
├── data/                   Web'e kapalı
│   ├── bakim.json          Bakım kayıtları (sentetik demo verisi)
│   ├── kullanicilar.json   Deneme hesabı (hashli parola), araç, aralıklar, km geçmişi
│   └── fotograflar/        Yüklenen araç fotoğrafları (sunucuda üretilen adlarla)
├── lib/
│   ├── ayarlar.php         Bakım türleri, örnek aralıklar, eşikler (tek ayar yeri)
│   ├── veri.php            JSON okuma ve yazma (kilit + atomik yazma)
│   ├── oturum.php          Oturum, giriş/çıkış, CSRF
│   ├── dogrulama.php       Sunucu tarafı doğrulama
│   ├── bakim.php           Durum, filtre, arama, masraf, takvim ve bildirim hesapları
│   ├── arac.php            Araç bilgisi, aralıklar, km geçmişi, fotoğraf kaydetme
│   ├── katalog.php         Motosiklet kataloğu okuma, görsel önceliği, atıf
│   ├── motosiklet-katalogu.json  Marka/model kataloğu (salt okunur, web'e kapalı)
│   ├── uretici-katalogu.json     Üretici model ve sürüm listesi (görsel dosyası içermez)
│   ├── baglam.php          Sayfaların ortak verisi (durumlar, güncel km, bildirimler)
│   ├── gorunum.php         HTML escape, ortak sayfa iskeleti, form ve bileşenler
│   └── baslat.php          Ortak başlatıcı ve hata yakalayıcı
├── assets/
│   ├── app.js              Doğrulama, filtre tercihi, tema, silme penceresi, hareketler
│   ├── js/tema.js          Tema tercihini sayfa çizilmeden uygular
│   ├── js/yildizlar.js     Zemindeki dekoratif nokta ağı ve imleç halkası
│   ├── css/rodaj.css       Arayüz stilleri ve tasarım belirteçleri
│   ├── css/yazdir.css      Yazdırma stilleri
│   ├── fonts/              Archivo, Barlow Condensed ve lisansları
│   ├── img/                Logo (R işareti SVG/PNG), favicon, ikon sprite'ı
│   ├── images/motorcycles/<marka>/<model>.webp   Commons katalog fotoğrafları (1600×1000 ve 800×500)
│   └── images/uretici/     Üretici fotoğrafları (yalnızca yerel, depoda yok)
├── araclar/                Demo veri üretici, katalog araştırma/üretim betikleri, XAMPP kopyalama betiği (web'e kapalı)
├── testler/                Birim ve HTTP testleri (web'e kapalı)
├── tasarim/                Logo kaynağı (Illustrator .ai/.svg), marka notları (web'e kapalı)
├── arsiv/                  İptal edilen 3D çalışmasının betiği ve notu (web'e kapalı, uygulamada kullanılmaz)
├── index.php, gecmis.php, plan.php, takvim.php, masraflar.php, garaj.php,
├── bildirimler.php, rapor.php, ekle.php, duzenle.php, sil.php, giris.php, garaj-sil.php
├── katalog-surum.php       Garaj formu için üretici sürüm listesi (JSON)
├── foto.php                Araç fotoğrafını yalnızca sahibine sunar
├── kaynaklar.php           Görsel kaynakları ve lisansları
├── disa-aktar.php          CSV dışa aktarma
├── router.php              PHP yerleşik sunucusu için erişim kuralları
├── .htaccess               Apache erişim, sıkıştırma ve önbellek kuralları
└── README.md
```

`data/`, `lib/`, `araclar/`, `testler/`, `tasarim/`, `arsiv/`, `.git` ve `.md`/`.json` dosyaları web üzerinden açılamaz. Apache'de `.htaccess`, PHP yerleşik sunucusunda `router.php` bu kuralları uygular.

## Kurulum ve çalıştırma

### Yöntem 1 — XAMPP (Windows)
1. XAMPP'ı kurun ve **Apache** servisini başlatın.
2. Proje klasörünü `C:\xampp\htdocs\rodaj` içine kopyalayın.
3. Tarayıcıda şu adresi açın: `http://localhost/rodaj/`
4. Varsayılan port 80'dir. Farklı bir port kullanıyorsanız adrese portu da ekleyin: `http://localhost:8080/rodaj/`

### Yöntem 2 — XAMPP (macOS)
macOS'ta Apache `daemon` kullanıcısıyla çalışır; Masaüstü gibi kişisel klasörlere genellikle erişemez. Bu yüzden proje `htdocs` içine kopyalanır.

1. XAMPP Manager'dan **Apache**'yi başlatın.
2. `htdocs` klasörü yönetici sahipliğinde olduğu için `rodaj` klasörünü bir kez oluşturun:
   ```bash
   sudo mkdir /Applications/XAMPP/htdocs/rodaj && sudo chown "$(whoami)":admin /Applications/XAMPP/htdocs/rodaj
   ```
3. Proje klasöründe kopyalama betiğini çalıştırın. Betik, Apache'nin yazabilmesi için `data/` ve `data/fotograflar/` iznini de ayarlar (`--veri` demo verisini de kopyalar):
   ```bash
   bash araclar/xampp-senkron.sh --veri
   ```
4. `http://localhost/rodaj/` adresini açın.

### Yöntem 3 — PHP yerleşik sunucusu (yalnızca yerel geliştirme)
```bash
php -d upload_max_filesize=8M -d post_max_size=10M -S 127.0.0.1:8000 router.php
```
Ardından `http://127.0.0.1:8000/` adresini açın. Sunucuyu yalnızca `127.0.0.1` üzerinde çalıştırın. `router.php` olmadan başlatırsanız erişim kuralları çalışmaz. `-d` seçenekleri 8 MB'a kadar fotoğraf yüklemeye izin verir; PHP'nin varsayılan sınırı 2 MB'dır.

GitHub Pages üzerinde PHP çalışmaz. Uygulamayı mutlaka `localhost` üzerinden açın.

## JSON dosyaları

- `data/bakim.json`: Bakım kayıtları. Liste sırası kimlik olarak kullanılmaz; her kaydın değişmeyen `id` alanı vardır.
- `data/kullanicilar.json`: Kullanıcı bilgileri, güncel kilometre ve km geçmişi, araç bilgileri, kullanıcıya özel bakım aralıkları ve okunan bildirim anahtarları. Parolalar `password_hash` ile üretilmiş hash olarak saklanır.

Bu dosyalar okunamazsa ya da JSON bozuksa uygulama mevcut veriyi boş listeyle **ezmez** ve anlaşılır bir hata gösterir. Yazma işlemleri kilit altında, önce aynı klasördeki geçici bir dosyaya yapılır ve sonra atomik olarak yer değiştirilir.

Depodaki `data/*.json` dosyaları yalnızca sentetik demo verisidir (deneme hesabı, uydurma bakım kayıtları ve Yamaha MT-07 demo aracı). Uygulamayı kendi kayıtlarınızla kullanıyorsanız bu iki dosyadaki değişiklikleri commit etmeyin.

Demo verisini yeniden üretmek için (mevcut kayıtlar ve fotoğraflar silinir):
```bash
php araclar/demo-veri-olustur.php --zorla
```

## Araç fotoğrafı

Garaj sayfasından JPEG, PNG veya WebP fotoğraf yüklenebilir (en fazla 8 MB, en az 200 × 150 piksel). Sunucu dosya türünü uzantıdan değil içerikten denetler, görüntüyü GD ile en fazla 1600 piksele küçültüp yeniden kodlar (EXIF ve GPS bilgileri silinir), dosya adını kendisi üretir ve dosyayı web'e kapalı `data/fotograflar/` altında saklar. Fotoğraf `foto.php` üzerinden yalnızca oturum açmış sahibine sunulur. Kişisel fotoğraflar `.gitignore` ile depodan dışlanır.

Garaj ve kontrol merkezi önce kişisel fotoğrafı, ardından uygun üretici sürümünü, ardından Commons fotoğrafını gösterir. Hiçbiri yoksa kullanıcı kendi fotoğrafını ekleyebilir. Katalog fotoğrafı yüklenemezse sayfa aynı boş duruma geçer.

## Motosiklet kataloğu ve görseller

Garajda önce marka, sonra o markanın modelleri seçilir; seçilen modelin fotoğrafı, motor hacmi ve üretim yılları otomatik gelir. Katalogda olmayan bir motosiklet "Katalogda yok, elle gireceğim" seçeneğiyle tanımlanır.

- **Kapsam** — Temel katalog 25 marka ve 125 model içerir. Üretici kataloğu 18 markada 436 model ve 548 görsel sürümü ekler. Ortak 49 kayıt birleştirildiğinde garajda 512 model bulunur.
- **Veri:** `lib/motosiklet-katalogu.json` salt okunurdur ve web'den açılamaz. Her kayıtta kimlik, marka, model, üretim yılları, motor hacmi, kategori, teknik bilgi kaynağı (Wikipedia sayfası) ve görsel bilgileri bulunur. Doğrulanamayan alanlar boş bırakılmıştır (125 modelin 70'inde üretim yılı, 53'ünde motor hacmi var).
- **Fotoğraflar:** 70 modelin fotoğrafı Wikimedia Commons'tan alınmıştır. Hepsinin lisansı yeniden kullanıma izin verir (CC BY, CC BY-SA, CC0 veya kamu malı). Her fotoğrafın kaynak sayfası, yazarı ve lisansı katalogda kayıtlıdır ve uygulamada `kaynaklar.php` sayfasında listelenir. Yapay zekâ ile üretilmiş görsel kullanılmamıştır. Filigranlı, okunabilir plakalı, yanlış model veya nesle ait görünen adaylar elenmiştir.
- **İşleme:** Fotoğraflar yalnızca kırpılır ve orantılı ölçeklenir (16:10). Motosikletin geometrisi değiştirilmez. Her biri 1600×1000 ve 800×500 WebP olarak `assets/images/motorcycles/<marka>/<model>.webp` altında yerel olarak saklanır; meta veriler silinir.
- **Uyarı:** Katalog fotoğrafı temsilîdir. Teknik bilgiler model ailesinin genel değerleridir; motosikletinizin ruhsat ve kılavuz bilgilerinin yerine geçmez.

Katalog araçları (`araclar/katalog/`, web'e kapalı): `arastir.php` Wikipedia ve Commons'tan aday toplar, `kontak.php` ve `inceleme.php` gözle kontrol sayfaları üretir, `secimler.php` elle doğrulanmış seçimleri tutar, `olustur.php` görselleri indirip işler ve kataloğu yazar.

### Üretici fotoğraflarını yerelde kullanma

Garaj formunda marka ve modeli, ardından varsa model yılı ve renk sürümünü seçin. Bilinen yıl ve renk forma aktarılır. Otomatik seçim kayıtlı yıla uyar. Yıl boşsa en yeni sürümler arasından seçilir. Kaynak bilgisi garajda ve `kaynaklar.php` sayfasında görünür.

Üretici WebP’leri yalnızca kişisel ve yerel kullanım için `assets/images/uretici/` altında tutulur. Yeni bir Git kopyasında model listesi ve lisanslı Commons fotoğrafları hazırdır. Yerel üretici fotoğraflarını oluşturmak için Node, Chrome, PHP GD ve tercihen `cwebp` ile proje kökünde çalıştırın.

```sh
npm ci
node araclar/katalog/uretici-topla.mjs
php araclar/katalog/uretici-isle.php
php araclar/katalog/uretici-katalog.php
```

Ham dosyalar hazırsa ilk iki komut atlanabilir. Yalnızca incelenmiş zemin düzeltmelerini uygulamak için `php araclar/katalog/uretici-isle.php --duzeltmeler` çalıştırılır. Maskeler özgün dosyanın SHA-256 özetiyle eşleştirilir. Bir üretici aynı adresteki fotoğrafı değiştirirse yeniden görsel inceleme gerekir.

## Depoya girmeyen dosyalar

`.gitignore` şu dosyaları GitHub'a göndermez; hepsi yerelde kalır:

| Dosyalar | Neden |
|---|---|
| `assets/images/uretici/`, `araclar/katalog/onbellek/` | Üretici sitelerinden indirilen fotoğrafların dağıtım izni yok; yalnızca kişisel ve yerel kullanım |
| `data/fotograflar/` | Kullanıcının yüklediği kişisel araç fotoğrafları |
| `.env`, `yerel-ayarlar.php`, `*.key`, `*.pem`, `credentials*.json` vb. | Gizli anahtar ve yerel yapılandırma |
| `data/.kilit`, `*.tmp`, `*.bak`, `*.log` | Çalışma anı ve geçici dosyalar |
| `testler/cikti/`, `.playwright-mcp/`, `test-results/`, `lighthouse*` | Test çıktıları ve ekran görüntüleri |
| `arsiv/3d-prototip/` altındaki `.blend`, `.glb` ve poster renderları | İptal edilen 3D çalışmasının ikili dosyaları |
| `node_modules/` | `npm ci` ile yeniden kurulur |

Klonlanan bir kopyada uygulama Commons fotoğrafları ve demo verisiyle eksiksiz çalışır; üretici fotoğrafları yalnızca yukarıdaki komutlarla yerelde oluşturulursa görünür.

## Bakım aralıkları ve uyarı eşiği

Bakım aralıkları **örnek değerlerdir; motosikletinizin üretici bakım kılavuzunun yerini tutmaz.** Örnek değerler ve eşikler `lib/ayarlar.php` dosyasında tanımlıdır. Her kullanıcı kendi aralıklarını Bakım planı sayfasından değiştirebilir ve örnek değerlere dönebilir.

| Tür | Örnek aralık |
|---|---|
| Motor yağı | 6.000 km veya 12 ay |
| Yağ filtresi | 12.000 km veya 24 ay |
| Zincir bakımı | 1.000 km |
| Lastik | 12.000 km veya 60 ay |
| Fren balatası | 10.000 km |
| Hava filtresi | 12.000 km veya 24 ay |
| Buji | 12.000 km veya 24 ay |
| Diğer | aralık yok (uyarıya girmez) |

Durum kuralı (`YAKLASAN_ESIK_KM = 500`, `YAKLASAN_ESIK_GUN = 30`). Kilometre ve süre kuralı ayrı hesaplanır, kötü olan sonuç kullanılır:
- Türde kayıt yoksa → **Kayıt yok**
- Kalan km 0 veya daha az ya da süre dolmuşsa → **Gecikti**
- Kalan km 1 ile 500 arasında ya da kalan süre 30 gün veya daha azsa → **Yaklaşıyor**
- Diğer durumlarda → **Güncel**

Tahmini bakım tarihi, km geçmişinden hesaplanan günlük ortalama kullanımla bulunur. En az 30 günlük veri yoksa tahmin yapılmaz.

## Deneme hesabı

Yalnızca bu proje için hazırlanmış sentetik test hesabıdır:

- **E-posta:** `demo@rodaj.test`
- **Parola:** `Rodaj2026!`

Bu hesap sadece sunum ve test içindir; gerçek bir ortamda kullanılacak güvenli bir kimlik bilgisi değildir. Demo bakım kayıtları ve araç bilgileri tamamen uydurmadır.

## Testler

```bash
php testler/calistir.php                       # birim ve işlev testleri (geçici klasörde)
bash testler/http-calistir.sh                  # HTTP güvenlik ve işlev testleri (izole kopya)
bash testler/http-calistir.sh /Applications/XAMPP/bin/php   # aynı testler, XAMPP'ın PHP 8.0 sunucusuyla
```

`http-calistir.sh` projenin geçici bir kopyasını oluşturur ve gerçek `data/` klasörüne dokunmaz. Çalışan bir XAMPP kopyasına karşı `php testler/http-test.php http://localhost/rodaj/` de kullanılabilir; bu test demo aracını ve fotoğrafını değiştirir, sonra `bash araclar/xampp-senkron.sh --veri` ile demo verisi geri yüklenir.

Son ölçülen sonuçlar (10–11 Aralık 2026; Lighthouse ve performans satırları katalog güncellemesinden önceki ölçümdür):

| Kontrol | Sonuç |
|---|---|
| Birim testleri, PHP 8.5.6 ve PHP 8.0.28 | 107/107 |
| HTTP testleri, PHP 8.5.6 ve PHP 8.0.28 yerleşik sunucu | 108/108 |
| HTTP testleri, Apache/XAMPP (macOS, PHP 8.0.28) | 108/108 |
| Lighthouse (mobil): giriş, merkez, geçmiş, plan, takvim, masraflar, garaj, ekle | Erişilebilirlik 100, En iyi uygulamalar 100, SEO 100 |
| Performans izi, kontrol merkezi (4× CPU, Slow 4G, yerel sunucu) | LCP 2.171 ms, CLS 0,00 |
| Konsol hatası (bütün sayfalar, 320 ve 1440 px) | 0 |
| 320 px'te yatay taşma | Yok |

Ayrıntılar: [GELISTIRME_GUNLUGU.md](GELISTIRME_GUNLUGU.md).

## Bilinen eksikler

- Birden fazla motosiklet desteği bu sürümde yok.
- PHP 8.0 uyumu için `fsync` kullanılmıyor. Atomik değiştirme eski dosyanın bozulmasını önler, ancak ani güç kesintisinde son yazmanın diske ulaşması garanti edilmez.
- Giriş denemesi sınırı oturum tabanlıdır (eğitim amaçlı basit bir önlem).
- Bildirimler uygulama içidir; e-posta veya anlık bildirim gönderilmez.

## Lisans ve not

Bu proje eğitim amaçlı hazırlanmıştır. R işaretinin biçimi yapay zekâ görüntü aracıyla (ImageGen) üretilmiş, ardından Illustrator'da Image Trace ile vektöre dönüştürülmüştür; kaynak `tasarim/logo/rodaj-apeks.ai`, ayrıntılar `tasarim/MARKA.md` dosyasındadır. Arayüz ikonları ve önceki RODAJ logotipi betikle özgün olarak üretilmiştir. Motosiklet fotoğrafları Wikimedia Commons yazarlarına aittir; yazar ve lisans bilgileri `kaynaklar.php` sayfasında ve `assets/images/motorcycles/KAYNAKLAR.md` dosyasında yer alır. CC BY-SA lisanslı fotoğrafların kırpılmış hâlleri aynı lisansla paylaşılır. Archivo ve Barlow Condensed yazı tipleri SIL Open Font License 1.1 ile dağıtılır. Üretici fotoğrafları depoda yer almaz. Geliştirmede Claude Code (yapay zekâ kodlama aracı), Illustrator MCP (logo vektörü) ve Playwright, Chrome DevTools gibi test araçları kullanılmıştır; kullanılan araçlar ve gerçek test çıktıları [GELISTIRME_GUNLUGU.md](GELISTIRME_GUNLUGU.md) dosyasında kayıtlıdır. Kodu anlamak ve doğrulamak öğrencinin sorumluluğundadır.
