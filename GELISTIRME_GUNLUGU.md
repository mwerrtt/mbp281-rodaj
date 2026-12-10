# Rodaj — Geliştirme Günlüğü

Her aşamada oluşturulan dosyalar, kullanılan araçlar, gerçek test sonuçları ve tespit edilen sorunlar burada tutulur. Başarısız testler ve yapılamayan işlemler açıkça yazılır.

---

## Aşama 1 — Keşif (2 Aralık 2026)

Ayrıntılar [GELISTIRME_PLANI.md](GELISTIRME_PLANI.md) dosyasında. Özet:
- MCP smoke testleri: Blender, Figma, Playwright, Chrome DevTools, Context7 ve Codebase Memory çalıştı.
- Illustrator'da açık bir modal diyalog vardı. Photoshop ve InDesign kapalıydı; bu üçünün uygulamayla bağlantısı test edilemedi.
- Kullanıcı planı onayladı. Kararlar: README'yi yeniden adlandırma, yerel Git, XAMPP için yalnızca `/Applications/XAMPP/htdocs/rodaj` klasörüne yazma, sentetik demo verisi, değiştirilebilir 500 km eşiği, PHP 8.0+ uyumu.

---

## Aşama 2 — Çekirdek PHP + JSON (2 Aralık 2026)

### Yapılanlar
| İş | Sonuç |
|---|---|
| `README(1).md` → `README.md` | ✅ |
| Yerel Git deposu (`git init -b main`) | ✅ Henüz commit yok. Uzak depo ve push yok. Not: makinede `git user.name/user.email` tanımlı değil; commit öncesi kullanıcının tanımlaması gerekiyor (global ayarlara dokunulmadı). |
| `.gitignore` | ✅ `node_modules`, `.playwright-mcp`, `testler/cikti`, kilit/geçici dosyalar, `.blend1`, `.env` |
| Veri katmanı, oturum, CRUD, doğrulama, filtre, uyarılar, localStorage | ✅ |
| Erişim engeli: `.htaccess` (kök + klasör bazında) ve `router.php` | ✅ Yerleşik sunucuda test edildi. Apache testi yapılamadı (aşağıya bakın). |
| Sentetik demo verisi | ✅ 29 kayıt, 1 deneme hesabı |
| XAMPP kopyası | ✅ İlk denemede yapılamadı: `htdocs` klasörü `root:admin drwxr-xr-x`, `sudo` kullanılmadı. Kullanıcı `htdocs/rodaj` klasörünü kendisi oluşturdu, ardından kopyalandı ve test edildi (aşağıda). |

### Oluşturulan dosyalar
```
lib/ayarlar.php        Türler, ÖRNEK aralıklar, YAKLASAN_ESIK_KM = 500, doğrulama sınırları, veri dizini
lib/veri.php           JSON okuma/yazma: flock (paylaşımlı/özel), yapı doğrulama, geçici dosya + rename
lib/dogrulama.php      Sunucu doğrulaması (form ve filtre), Türkçe alan mesajları
lib/bakim.php          Durum kuralları, son geçerli kayıt, filtre, kuruş tabanlı toplam, biçimlendirme
lib/oturum.php         Session ayarları, CSRF, giriş/çıkış, deneme sınırı, bildirimler
lib/gorunum.php        e() escape, güvenlik başlıkları (CSP vb.), sayfa iskeleti, ortak form
lib/baslat.php         Ortak başlatıcı, güvenli hata sayfası
giris.php index.php ekle.php duzenle.php sil.php
router.php             PHP yerleşik sunucusu için .htaccess eşdeğeri
.htaccess, data|lib|testler|tasarim|araclar/.htaccess
assets/app.js          localStorage filtre tercihi, istemci doğrulaması, silme onayı
assets/css/rodaj.css   Aşama 2 temel stil (palet token'ları, mobil kart görünümü)
araclar/demo-veri-olustur.php   Sentetik veri üretici (yalnızca CLI)
araclar/xampp-senkron.sh        XAMPP kopyalama betiği (sabit hedef)
testler/calistir.php            Birim/işlev testleri
testler/yardimci/eszamanli-ekle.php
testler/http-test.php, testler/http-calistir.sh   HTTP güvenlik + CRUD testleri (izole kopya)
data/bakim.json, data/kullanicilar.json           Sentetik demo verisi
```

### Önemli teknik kararlar
- **Durum kuralı** (`lib/bakim.php → durum_hesapla`): `kalan ≤ 0` → geciken (0 için "Bakım zamanı geldi"), `0 < kalan ≤ eşik` → yaklaşan (tam eşik dahil), `kalan > eşik` → güncel. Kaydı olmayan tür "Kayıt yok" olarak gösterilir; uydurma kalan değer gösterilmez.
- **Son geçerli kayıt**: en yüksek km; eşitlikte daha yeni tarih, o da eşitse son güncellenen kayıt.
- **Güncel km**: kullanıcı kaydında saklanır. Kilometre sayacı geri gitmeyeceği için hesapta en yüksek kayıt km'sinden düşük kabul edilmez. Daha yüksek km'li bir kayıt eklendiğinde otomatik yükseltilir ve kullanıcıya bildirilir. Elle daha düşük bir değer girmek reddedilir.
- **Ücret toplamı** kuruş cinsinden tam sayıyla hesaplanır (0,1 + 0,2 = 0,30).
- **PHP 8.0 uyumu**: `enum`, `readonly`, `array_is_list`, `fsync` kullanılmadı. `password_hash` maliyeti sabit (`cost=12`), böylece 8.0 ve 8.5 arasında gereksiz yeniden hash olmuyor.
- **Bilinen sınırlama**: `fsync` PHP 8.1 ile geldiği için kullanılmadı. Atomik `rename` eski dosyanın yarım kalmasını önler, ancak ani güç kesintisinde yazılan son değişikliğin diske ulaştığı garanti edilmez. İki dosyayı birlikte güncelleyen işlemlerde (kayıt + güncel km) her dosya ayrı ayrı atomiktir, ikisi birlikte değil.

### Testler (gerçek çıktılar)
| Test | PHP 8.5.6 | PHP 8.0.28 (XAMPP ikilisi) |
|---|---|---|
| `php -l` (17 dosya) | ✅ hatasız | ✅ hatasız |
| `php testler/calistir.php` | ✅ 57/57 | ✅ 57/57 |
| `bash testler/http-calistir.sh` (yerleşik sunucu) | ✅ 58/58 | ✅ 58/58 |
| `php testler/http-test.php http://localhost/rodaj/` (**Apache 2.4.56 + PHP 8.0.28**) | — | ✅ 58/58 |

Birim testlerinin kapsadığı konular: durum sınırları (eşik+1, tam eşik, 1, 0, −1), kayıt yok, son geçerli kayıt, filtre (uçlar dahil), kuruş toplamı, 16 geçersiz form senaryosu, dizi tipinde gönderilen alan, HTML içeren not, kontrol karakterleri, id biçimi, kalıcılık, 1000 id'nin benzersizliği, bozuk JSON'da dosyanın ezilmemesi, beklenmeyen yapı, eksik dosya, istisna sonrası yazmama, yazılamayan dizin, **eşzamanlı yazma (6 süreç × 15 ekleme = 90 kayıt, kayıp yok)**.

HTTP testlerinin kapsadığı konular: 25 yasak yol (JSON, `lib`, `.git`, `.md`, klasör listeleme, büyük/küçük harf, `%2F`, `%00`, `../`), oturumsuz GET yönlendirmesi ve POST reddi, CSRF'siz/yanlış CSRF'li giriş, ekleme ve silme, yanlış parola, kayıtlı olmayan e-posta, girişte oturum kimliğinin yenilenmesi, HttpOnly + SameSite çerezi, güvenlik başlıkları, sayfada hash olmaması, 422 doğrulama mesajları, XSS escape, filtre toplamı, düzenlemede id'nin korunması, bilinmeyen/hatalı id'de 404, GET ile silme ve çıkış yapılamaması, çıkış sonrası eski oturum kimliğinin geçersiz olması.

**Playwright MCP (tarayıcı, izole kopya, 127.0.0.1:8770):**
- ✅ Boş girişte Türkçe istemci mesajları ve ilk hatalı alana odak
- ✅ Giriş → panel
- ✅ Filtre (zincir, 2026 sonrası): 5 kayıt, 1.850,00 ₺ (elle doğrulandı: 350+350+380+380+390)
- ✅ localStorage'da yalnızca `rodaj.filtre.v1` var; parola, hash, kimlik yok; sessionStorage boş; `document.cookie` boş (HttpOnly)
- ✅ Parametresiz yeniden açılışta tercih geri yüklendi ve bilgi notu göründü; "Temizle" tercihi sildi
- ✅ Elle bozulmuş tercih (`"><script>` türü, `2026-99-99` tarihi) reddedildi ve silindi
- ✅ Silme onayında "İptal" kaydı korudu (29 kayıt kaldı)
- ✅ Ekleme formunda negatif km ve harfli ücret için Türkçe mesajlar; geçerli kayıt eklendi, not escape edildi (`&lt;b&gt;`), güncel km otomatik yükseltildi
- ✅ 390 px genişlikte yatay taşma yok (ölçüm: `scrollWidth` 390)
- Ekran görüntüleri: `testler/cikti/asama2-*.png` (git dışı)

### Tespit edilen ve düzeltilen sorunlar
1. **Router boş bayt açığı** (HTTP testi yakaladı): `/data/bakim.json%00.php` isteği `realpath()` içinde ölümcül hataya yol açıyor, **200** döndürüyor ve hata metninde sunucudaki dosya yolunu gösteriyordu. JSON içeriği sızmadı. Düzeltme: kontrol karakteri içeren yollar 400 alıyor, router'da `display_errors=0`. Test, hata ayrıntısı sızıntısını da denetleyecek şekilde sıkılaştırıldı.
2. **Yerleşik sunucuda 404 yerine panel**: bulunamayan dosyalar (ör. `/favicon.ico`) `index.php`'ye düşüyordu. Router artık 404 döndürüyor.
3. **Gönder tıklamasının ıskalanması** (Playwright yakaladı): hatalı alan düzeltilip doğrudan "Giriş yap"a tıklandığında, alan terk edilirken (`change`) hata mesajları siliniyor, sayfa kayıyor ve tıklama düğmeyi ıskalıyordu. İlk denemede giriş olmadı. Düzeltme: mesajlar yazma sırasında (`input`) güncelleniyor. Senaryo baştan tekrarlandı ve tek tıklamayla giriş yapıldı.
4. **Mobil etiket kırılması**: kart görünümünde "Not" etiketi "N / ot" diye bölünüyordu; durum kartlarında "Örnek aralık" kötü kırılıyordu. CSS ile düzeltildi ve tekrar ekran görüntüsüyle kontrol edildi.

5. **XAMPP kopyalama betiği Apache yazdıktan sonra başarısız oluyordu**: Apache atomik yazma yaptığında `bakim.json` dosyasının sahibi `daemon` oluyor; betikteki `chmod` "Operation not permitted" ile düşüyor ve betik 1 koduyla çıkıyordu. Düzeltme: veri dosyaları geçici dosyaya kopyalanıp `mv` ile değiştiriliyor, `chmod` yalnızca kullanıcıya ait dosyalara uygulanıyor. Normal, `--veri` ve "Apache yazdıktan sonra" senaryoları tekrar denendi; üçü de 0 koduyla bitti.

### Apache (XAMPP) doğrulaması
- `.htaccess` kuralları Apache altında çalışıyor: 25 yasak yolun tamamı 403/404 döndü. Apache `error_log` dosyasında beklenen `client denied by server configuration` ve `server-generated directory index forbidden` kayıtları görüldü.
- Apache (`daemon` kullanıcısı) `data/` klasörüne atomik olarak yazabiliyor: test kaydı eklendi, düzenlendi ve silindi; kayıt sayısı 29'da kaldı, geride geçici dosya kalmadı.
- Yanıt başlıkları: `X-Powered-By: PHP/8.0.28`, çerez `path=/rodaj/; HttpOnly; SameSite=Lax`, CSP ve `X-Frame-Options: DENY` mevcut.

### Bekleyen
- ~~Commit: kullanıcı onayı ve git kimliği bekleniyor.~~ Kullanıcı Aşama 2'yi onayladı ve git kimliğini yalnızca bu depo için (yerel ayar) tanımladı. Çekirdek altyapı `42f4fc8` ile yerel olarak commit edildi. Push yapılmadı.

### Kullanılan araçlar
Bash (PHP CLI 8.5 / XAMPP PHP 8.0 lint ve testleri, curl, rsync), Playwright MCP (tarayıcı testleri ve ekran görüntüleri). Bu aşamada Blender, Adobe, Figma ve Context7 kullanılmadı, çünkü bu aşama için gerekli değildi.

---

## Aşama 3 — Marka kimliği ve arayüz tasarım sistemi (2–3 Aralık 2026)

Durum: **tamamlandı, kullanıcı onayladı.** Yerel commit `0baa15b`. Push yapılmadı.

### Yapılanlar
| İş | Sonuç |
|---|---|
| Özgün logo (yatay, yalnızca işaret, favicon, 180 px dokunma simgesi) | ✅ Betikle üretilen SVG (`tasarim/logo/logo-uret.mjs`) |
| Yerel yazı tipi: Archivo değişken (genişlik 62–125, ağırlık 100–900) | ✅ latin + latin-ext `woff2`, OFL lisans metni `assets/fonts/OFL-Archivo.txt` |
| Tasarım sistemi (`assets/css/rodaj.css` baştan yazıldı) | ✅ Belirteçler, tip ölçeği, durum dili, duyarlı yerleşim, azaltılmış hareket |
| Panel yeniden düzenlendi (`index.php`) | ✅ km plakası, "Önce bakılacak" özeti, sayaçlar, bakım şeridi satırları |
| Giriş, ekleme, düzenleme, silme ve hata sayfaları | ✅ Büyük harfli üst etiketler kaldırıldı, giriş sayfası iki sütunlu yerleşim |
| Marka belgesi | ✅ `tasarim/MARKA.md` |
| Bağımlılıklar sabitlendi | ✅ `package.json` + `package-lock.json` (aşağıda) |

### Marka ve tasarım kararları
- **Kavram:** "servis kılavuzu". Panel bir gösterge ekranı ve servis defteri gibi okunur.
- **Logo:** "O" harfinin yerine gösterge işareti var. 300° açık bir halka, turuncu bir bakım bandı ve banda yaklaşan bir ibreden oluşuyor. İbre güncel kilometreyi, bant yaklaşan bakım aralığını anlatır. Harfler yazı tipinden dönüştürülmedi, elle kurulmuş vektör yollardır. Gösterge, harflerle optik olarak dengelemek için yaklaşık 2 birim taşırıldı ve halka kalınlığı 22 birime çıkarıldı. ® işareti kullanılmadı.
- **Renk:** karbon `#101010`, grafit, kırık beyaz `#EDECE7`, tek vurgu rengi turuncu `#FF5500`. Durum renkleri: gecikti `#FF4D61`, yaklaşıyor `#F5B700`, kayıt yok `#8B8C8F`. Durum hiçbir zaman yalnızca renkle anlatılmaz; her durumda biçim ve metin de var (elmas, üçgen, içi boş daire, kesikli kare).
- **Bakım şeridi:** durum kartlarının yerine her tür için bir satır geldi. Satırdaki şerit, aralığın %0–120'sini gösterir. Üzerinde kullanılan kısım, "yaklaşıyor" eşiği, bakım noktası ve aşım bölgesi işaretli. Kayıt olmayan türde ilerleme uydurulmaz; kesikli boş şerit ve "Kayıt ekle" bağlantısı gösterilir. CSP satır içi stile izin vermediği için şeritler SVG öznitelikleriyle çizildi. Hesap `lib/bakim.php → serit_olculeri()` içinde.
- **km plakası:** sayfanın en güçlü öğesi. Kırık beyaz, yarış numarası plakasına benzeyen bir blok. Rakam, kapsayıcı genişliğine göre ölçeklenir (`container-type` + `cqi`).
- Arayüz metni cümle biçiminde. Nokta ile ayrılmış meta dizileri, tek aralıklı yazı ve buton metnine eklenen "+" kaldırıldı.

### Değişen ve eklenen dosyalar
```
lib/gorunum.php        logo_svg() (sabit yoldan satır içi SVG), lcfirst_tr(), favicon + font preload, yeni üst bar
lib/bakim.php          serit_olculeri(): bakım şeridi için SVG ölçüleri (kayıt yoksa null)
index.php giris.php ekle.php duzenle.php sil.php   yeni yerleşim ve metinler
assets/css/rodaj.css   tasarım sistemi
assets/fonts/          Archivo woff2 (2 dosya) + OFL lisansı
assets/img/            favicon.svg, apple-touch-icon.png, logo/*.svg (5 sürüm)
tasarim/logo/          logo-uret.mjs, rodaj-logo-kaynak.svg (ilk çizim), rodaj-yatay-zeminli.svg, yollar.json
tasarim/MARKA.md       marka ve tasarım sistemi kuralları
testler/http-test.php  özet testleri yeni metinlere ve data-ozet işaretlerine uyarlandı
package.json, package-lock.json
```

### Bağımlılıklar ve lisanslar
| Paket | Sürüm | Lisans | Kullanım |
|---|---|---|---|
| three | 0.187.0 | MIT | 3D katman (henüz kullanılmadı) |
| gsap | 3.15.1 | GreenSock Standard "no charge" | Animasyon (henüz kullanılmadı) |
| @fontsource-variable/archivo | 5.3.0 | SIL OFL 1.1 | Yazı tipi dosyaları |
| @gltf-transform/cli | 4.5.1 (geliştirme) | MIT | GLB optimizasyonu |
| esbuild | 0.28.2 (geliştirme) | MIT | three.js paketleme (henüz kullanılmadı) |

- **GSAP lisansı okundu** (gsap.com/standard-license, son değişiklik 30 Mayıs 2025). Ücretsiz; eğitim ve ticari web sitelerinde kullanım serbest. Telif başlıkları değiştirilmemeli. Dosyaların public bir depoda ayrıca dağıtılması metinde açıkça ele alınmıyor. Kendi sitesinde kendi sunucusundan sunmak kapsamda görünüyor. Depo public yapılmadan önce bu nokta ayrıca değerlendirilmeli.
- **`npm audit`:** 4 orta düzey uyarı var. Kaynak, yalnızca geliştirmede kullanılan `@gltf-transform/cli` içindeki `minimatch` bağımlılığı. Tarayıcıya giden dosyalarda bu paket yok. Önerilen `npm audit fix --force`, CLI'ı 3.x'e düşüren kırıcı bir değişiklik olduğu için uygulanmadı.
- **esbuild kurulum betiği** onaylanmadı (`npm install-scripts`). Platform ikilisi isteğe bağlı bağımlılıktan geldiği için `npx esbuild --version` çalışıyor (0.28.2).

### Testler (gerçek çıktılar)
| Test | Sonuç |
|---|---|
| `php -l` (değişen PHP dosyaları) | ✅ hatasız |
| `php testler/calistir.php` (PHP 8.5.6) | ✅ 57/57 |
| `bash testler/http-calistir.sh` (PHP 8.5.6, yerleşik sunucu) | ✅ 58/58 |
| PHP 8.0.28 ve Apache/XAMPP ile tekrar | ⏳ **Bu aşamada çalıştırılmadı.** Değişiklikler görünüm katmanında ama sonraki regresyon turunda yapılmalı. |

**Playwright MCP (yerel yerleşik sunucu, 127.0.0.1:8000):**
- ✅ Giriş sayfası 1440 px: `asama3-giris-masaustu.png`
- ✅ Panel 1440 px, tam sayfa: `asama3-panel-masaustu.png`
- ✅ Panel 390 px: `asama3-panel-mobil*.png`. Yatay taşma yok (ölçüm: `scrollWidth` 390 = `clientWidth` 390).
- ✅ Ekleme formu 1280 px, hatalı gönderim (boş tür, −5 km, "abc" ücret). Üç Türkçe mesaj çıktı ve ilk hatalı alana odaklandı: `asama3-ekle-hata.png`
- Ekran görüntüleri `testler/cikti/` altında (git dışı).

### Görsel değerlendirmede bulunan ve düzeltilen sorunlar
1. **Giriş sloganı taşıyordu:** "kilometresinde." sütuna sığmıyor, kırpılıyordu. Ayrıca slogan sütunu logodan bağımsız hizalanıyordu. Yazı boyutu küçültüldü ve içerik ızgarasına hizalandı. ⚠️ Düzeltmeden sonra yeni ekran görüntüsü **alınmadı**.
2. **km plakasında "km" birimi kutudan taşıyordu** (1440 px). Rakam kapsayıcı genişliğine göre ölçekleniyor. 390 px görüntüsünde düzgün. ⚠️ 1440 px'te düzeltme sonrası görüntü **alınmadı**.
3. **"Önce bakılacak" metni tekrar ediyordu** ("Gecikti. 300 km gecikti."). Gecikti ve kayıt yok durumlarında yalnızca mesaj, diğerlerinde "Yaklaşıyor, 250 km kaldı." biçimi kullanılıyor.
4. **Alan hatası simgesi bozuk görünüyordu:** küçük kutudaki "!" düzgün çizilmiyordu. Durum diliyle tutarlı bir elmas işaretle değiştirildi. ⚠️ Görsel olarak tekrar **kontrol edilmedi**.

### MCP ve araç kullanımı
- **Illustrator MCP:** `ListDocuments` yine "A modal dialog is open in Illustrator" hatası verdi (Aşama 1'deki engel sürüyor). Logo bu yüzden Illustrator'da açılıp kontrol **edilemedi**. Betikle SVG olarak üretildi ve ön izlemeler macOS Quick Look (`qlmanage`) ile alındı.
- **Figma MCP:** kullanılmadı. Tasarım sistemi doğrudan HTML/CSS prototipi olarak kuruldu ve Playwright ekran görüntüleriyle değerlendirildi. Figma dosyası oluşturulmadı.
- **Web Fetch:** GSAP lisans sayfası okundu.
- **Skill:** frontend-design (tasarım planı ve öz eleştiri).

---

## Aşama 4 (deneme) — Özgün Blender motosiklet modeli (3 Aralık 2026)

Durum: **kullanıcının talimatıyla durduruldu.** Dosyalar silinmedi; alternatif olarak saklanıyor. Web'e entegre edilmedi ve commit edilmedi. Kullanıcı, KTM 1390 Super Duke R tabanlı bir modeli harici bir 3D üretim aracıyla hazırlayıp GLB veya FBX olarak verecek. O model gelince marka işaretlerinin kaldırılması, mekanik parçaların ayrılması, malzemeler ve web optimizasyonu birlikte değerlendirilecek.

### Yapılanlar
- **Blender MCP:** `get_addon_status` → Blender 5.3.0, eklenti güncel. 3D üretim sağlayıcıları (Tripo, Hunyuan3D, Hyper3D, Meshy) ve Sketchfab kapalı; yalnızca Poly Haven açık. Hiçbir dış varlık veya üretim aracı kullanılmadı.
- Model tamamen kodla üretildi: `tasarim/blender/motosiklet_uret.py` (bpy + bmesh). Betik sahneyi her çalıştırmada sıfırdan ve aynı biçimde kurar.
- **Ölçüler:** dingil mesafesi 1,42 m, 17" jant, çatal açısı 24°.
- **Parçalar:**
  - Lastik ve jantlar (Y biçimli 5 kol, turuncu kenar şeridi), dalgalı yüzer fren diskleri (taşıyıcı ve pimlerle), radyal kaliperler.
  - İkiz kiriş şasi, alt şasi boruları, salıncak (köprü ve zincir gergileri), monoşok (turuncu yay), ters olmayan çatal ve maşalar.
  - Sıralı 4 silindir motor: karter, kanatçıklı blok, kafa, eksantrik kapağı, 4 buji bobini, yan kapaklar, yağ doldurma kapağı, yağ filtresi, hava kutusu.
  - 4'ü 1 egzoz ve susturucu; 42/15 dişli ile 107 baklalı zincir.
  - Depo, sele, kuyruk, LED far, gösterge, gidon, levyeler, aynalar, çamurluklar, radyatör, basamaklar.
- **Gruplar:** düğümler bakım türleriyle eşleşiyor: `motor`, `zincir`, `fren_on`, `fren_arka`, `teker_on`, `teker_arka`, `depo`, `govde`. Her grubun `patlama` özelliği, three.js uzayında parçalanma ofsetini tutuyor.
- **Bakım noktaları:** 7 boş nesne (`nokta_yag`, `nokta_yag_filtresi`, `nokta_hava_filtresi`, `nokta_buji`, `nokta_zincir`, `nokta_lastik`, `nokta_balata`). Her biri `bakim_turu` ve `etiket` özellikleri taşıyor.
- **Malzemeler:** 15 PBR malzeme (vernikli karbon boya, alüminyum, çelik, kauçuk, turuncu, ışık yayan far ve stop camları vb.). Doku kullanılmadı.
- **Stüdyo sahnesi:** zemin, üç alan ışığı, kamera, AgX. Ayrı bir koleksiyonda; GLB'ye girmiyor.

### Ölçülen sonuçlar
| Ölçüm | Değer |
|---|---|
| Kaynak sahne | 115 mesh, 87.180 üçgen |
| Birleştirilmiş GLB (her grupta malzemeye göre birleştirme) | 39 mesh (≈ 39 çizim çağrısı) |
| Ham GLB | 2,16 MB |
| Optimize GLB (meshopt + quantization, `gltf-transform` 4.5.1) | **514 KB** (hedef: 5–10 MB altı) |
| `.blend` (sıkıştırılmış) | 830 KB |
| Poster renderları (EEVEE, 96 örnek) | `poster-ucceyrek.png` 1920×1080, `poster-yan.png` 1600×1000 |
| Betik çalışma süresi | 0,07–0,12 s |

### Görsel değerlendirme (renderlar ve `look` görüntüleri) ve düzeltmeler
1. **Fren diski dolu plaka gibi görünüyordu:** taşıyıcının dış yarıçapı diskin sürtünme bandını örtüyordu. Taşıyıcı göbek halkası ve 6 kol olarak yeniden yapıldı.
2. **Profil eksenleri terslenmişti:** şasi kirişleri ince boru gibi, çamurluklar yüzgeç gibi görünüyordu. Süpürme profillerinin genişlik ve yükseklik eksenleri düzeltildi.
3. **Radyatör düz siyah kutuydu:** 16 yatay lamel eklendi. Lastikler fazla griydi, malzeme koyulaştırıldı. Ön çamurluğun açısı kısaltıldı.
4. **Parçalanma önizlemesinde motor zeminin içine giriyordu:** motor ofseti aşağı yerine sağa doğru verildi.
5. **GLB'de bakım noktaları kayboluyordu:** `gltf-transform optimize` içindeki budama adımı içi boş yaprak düğümleri siliyordu. `--prune false` ile yeniden üretildi; 7 noktanın ve `patlama` verisinin korunduğu dosya içinden doğrulandı.
6. **İlk betik çalıştırması 180 s zaman aşımına uğradı.** İşlem Blender'da tamamlanmıştı; sonraki çalıştırmalar 0,1 s altında sürdü. Gecikme betikten değil Blender tarafından kaynaklandı; kesin neden belirlenemedi.

### Değerlendirme
Model orantılı ve mekanik olarak tutarlı. Parçalar okunuyor ve "oyuncak" görünmüyor. Ancak prosedürel bir modelde detay seviyesi sınırlı: lastik dişi, kaynak izleri, kablolar ve hortumlar yok, yüzeyler basit. Bu deneme yalnızca alternatif ve yedek olarak tutuluyor.

### Saklanan dosyalar (commit edilmedi)
```
tasarim/blender/motosiklet_uret.py          üretici betik
tasarim/blender/rodaj-motosiklet.blend      Blender kaynak dosyası (.blend1 yedeği .gitignore kapsamında)
tasarim/blender/cikti/rodaj-motosiklet-ham.glb, poster-ucceyrek.png, poster-yan.png
assets/models/rodaj-motosiklet.glb          optimize GLB (hiçbir sayfada kullanılmıyor)
```

### Diğer araçlar
- **Photoshop MCP:** `photoshop_status` başarılı (Photoshop 2027, 28.0.0). Posteri web için dışa aktarmak üzere `open_document` çağrıldı; kullanıcı bu sırada çalışmayı durdurdu. Belgenin açılıp açılmadığı doğrulanmadı. Hiçbir dosyada değişiklik yapılmadı ve dışa aktarma yapılmadı.
- Yerel PHP sunucusu (127.0.0.1:8000) kullanıcının izniyle açık bırakıldı.

### Sıradaki
Kullanıcıdan GLB veya FBX modeli bekleniyor. Model gelince lisans ve marka işareti kontrolü, parça ayrımı, malzemeler ve optimizasyon değerlendirilecek. O zamana kadar başka işlem yapılmayacak.

---

## Aşama 4 (deneme, devam) — Exploded view animasyon altyapısı (3 Aralık 2026)

Durum: **prototip olarak kabul edildi.** Mevcut motosikletin geometrisi ve animasyonu üzerinde daha fazla çalışma yapılmayacak. Nihai hedef, gerçekçi KTM 1390 Super Duke R geometrisine sahip yüksek kaliteli bir model. Model temin edilince `build_v2.py` altyapısı o modele uyarlanacak. Parça çakışmaları, mekanik hareket yönleri ve bakım noktaları yeni model üzerinden değerlendirilecek. Web entegrasyonu başlamadı. Orijinal dosyalar (`rodaj-motosiklet.blend`, `motosiklet_uret.py`, `cikti/`) değiştirilmedi; bütün denemeler kopyalar üzerinde yapıldı.

### Yapılanlar
| İş | Sonuç |
|---|---|
| Google Flow ile video üretme yaklaşımı | Kullanıcı kararıyla bırakıldı; çalışma Blender'da sürüyor. |
| Referans video incelemesi ("Exploded View 3D Objects Animation in Blender", YouTube) | ✅ Transkript okundu. Videodaki hazırlık adımları (Apply Rotation, Separate, Convert to Mesh, Origin to Geometry) mesh verisini kalıcı değiştirdiği için kullanılmadı. |
| Exploded Assembly Studio kaynak kodu ve lisans incelemesi | ✅ Sürüm 1.14.0, GPL-2.0-or-later, tek geliştirici, 22 commit. Ağa, dosyalara veya alt süreçlere erişmiyor. Mesh, materyal, modifier ve origin'e yazmıyor. Eklenti Blender'a kurulmadı. |
| Blender 5.3.0 uyumluluğu | ✅ Eklentinin kendi test paketi 335/335 geçti. Testler Claude'un izole bulut ortamında, resmi `bpy` 5.3.0 modülüyle (Linux, arayüzsüz) çalıştırıldı. Mac'teki arayüz panelleri test edilmedi. |
| v1: eklentinin Radial Technical preset'i (kopya üzerinde) | ✅ 108 parça (6 kaliper kapağı kendi kaliperiyle birlikte). Kareler 1→60 ayrılma, 60–120 bekleme, 120→180 birleşme. Sequence, Rotation ve Camera kapalı. 21/21 kontrol geçti. |
| v2: gerçekçi bileşen yönleri (`build_v2.py`, kopya üzerinde) | ✅ 99 parça kendi söküm ekseninde ayrılıyor. Şasi kirişleri, alt şasi (4), direksiyon kafası, alt tabla ve karter sabit referans. Kareler 1→60 ayrılma, 60–121 bekleme, 121→180 birleşme; kare f ile kare 181−f birebir aynı. 23/23 kontrol geçti, 180 karenin her biri tarandı. |
| v2: bakım noktaları | ✅ 7 `nokta_*` işareti ilgili parçasıyla aynı yer değiştirmeyi alıyor: balata → sağ ön kaliper, buji → bobinler, hava filtresi → hava kutusu, yağ → doldurma kapağı, yağ filtresi, zincir → zincir baklaları, lastik → arka lastik. Eşleşmeler parça yüzeyine olan mesafeyle kontrol edildi. |
| v2: kamera | ✅ Dönüş ve 50 mm lens korunarak kendi bakış ekseninde geri çekildi: (2,20, −3,30, 1,15) → (3,14, −4,40, 1,53). Kamera animasyonu yok. |
| KTM 1390 Super Duke R model araştırması | ✅ Satın alma yapılmadı, kredi harcanmadı (ayrıntılar aşağıda). |

### Ölçülen sonuçlar
| Kontrol | v1 (Radial) | v2 |
|---|---|---|
| 115 mesh ve 16 materyal bit bit aynı | ✅ | ✅ |
| Ebeveyn, materyal yuvası, modifier, görünürlük aynı | ✅ | ✅ |
| Kare 1 ve 180 orijinal pozla aynı | Fark 0,0005 mm (32 bit yuvarlama) | Fark 0 |
| Ayrılma / birleşme süresi | 59 / 60 kare | 59 / 59 kare |
| Bekleme sırasında kıpırdama | 0 | 0 (her kare) |
| Bütün parçalar aynı karede başlıyor | ✅ | ✅ |
| Düz çizgi hareket, dönme ve ölçek sabit | ✅ | ✅ |
| Zemin altına inen parça | 46 parça (en fazla 43 cm) | Yok |
| Sahne kamerası kadrajı dışına çıkan parça | 34 parça | Yok; en dar kenar payı %5 |
| İşaretler ilgili parçayı takip ediyor | Hayır, sabit kalıyordu | ✅ (sapma 0,0002 mm) |

Doğrulamalar eklentiyi yüklemeyen ayrı bir betikle, orijinal dosyanın kopyasıyla karşılaştırılarak yapıldı.

### Tespit edilen ve düzeltilen sorunlar
1. **v1'de zemin, kadraj, zamanlama ve işaretler:** Radyal dağılım merkezin altındaki parçaları zeminin içine itiyordu, yakın çekim kamera geniş dağılımı kesiyordu, birleşme ayrılmadan 1 kare uzundu ve işaretler yerinde kalıyordu. v2'de dördü de giderildi.
2. **Eklentinin sınırı:** Preset'ler (Radial, Axis, Axis Split) grup başına çapraz yönleri eşzamanlı kuramıyor; panel rolü (Enclosure) parçaları sırayla açıyor. Bu yüzden v2'nin keyframe'leri eklentiyle değil `build_v2.py` ile yazıldı. Yapı aynı: yalnızca konum anahtarları. v2 dosyasında eklentiyle yeniden Build yapılırsa v2 keyframe'leri silinir.
3. **Bezier zamanlaması eksen başına farklıydı (0,26 mm sapma):** Blender otomatik tutamakları her eksende değer büyüklüğüne göre hesaplıyor. Sine ease-in-out'a geçildi.
4. **Ayrılmış pozda iki temas:** radyatör çerçevesi direksiyon kafası ve alt tablaya, üst tabla eksantrik kapağına değiyordu. Yönleri düzeltildi; sınır kutusu taramasında yeni temas kalmadı.
5. **Doğrulama betiğinde sayısal hata:** düz çizgi kontrolü √(v² − t²) formülüyle 32 bit sayılarda yapay 0,3 mm sapma gösteriyordu. Çapraz çarpım formülüne geçildi; gerçek sapma 0,00008 mm.
6. **Kontrol edilmeyen:** hareket sırasındaki geçişler. Örneğin salıncak pimi sola çıkarken zincir hizasından geçiyor. Yeni modelde değerlendirilecek.

### KTM 1390 Super Duke R model araştırması
Sketchfab, CGTrader, TurboSquid, Superhive, 3dmodels.org (eski Hum3D) ve GitHub tarandı. Kaplamalı, parçaları ayrı ve web'de yeniden dağıtıma izin veren hazır bir 1390 Super Duke R modeli bulunamadı.

| Model | Fiyat | Teknik | Lisans notu |
|---|---|---|---|
| REYSTUDIO "Base model KTM 1390 Super Duke 2024" (tek gerçek 1390 R) | CGTrader $37,80 (indirimli, normal $54), Superhive $49, TurboSquid $59 | 122.278 poligon; Blender 4.2, FBX, OBJ, Maya; materyal, doku ve UV yok; parçaların ayrı nesne olup olmadığı belirtilmemiş | CGTrader ve Superhive Royalty Free; TurboSquid'de yalnızca editoryal |
| 3dmodels.org KTM 1290 Super Duke R 2020 (önceki nesil) | Görülemedi (site robot doğrulaması istiyor) | Ana parçalar ayrı nesne; FBX, OBJ, 3DS, C4D | Sayfada görülemedi |
| Hum3D KTM 1290 Super Duke R 2014 (daha eski nesil) | Görülemedi | 367.000 poligon, kaplamalı, UV'li, ana parçalar ayrı | Web kısıtı belirtilmemiş |
| Sketchfab "Ktm-1290-super-duke-low-poly-and-stylized" | Ücretsiz | 14.664 yüz, stilize; aynı model başka hesaplarca da yüklenmiş, asıl sahibi belirsiz | CC Attribution |

Web görüntüleyici (three.js/glTF) model dosyasını tarayıcıya gönderdiği için pazar yerlerinin standart lisansları yeterli değil; satıcıdan ek lisans gerekecek. KTM markası ayrıca izin gerektirebilir. Bu bir hukuki değerlendirme değildir.

### Saklanan dosyalar (`tasarim/blender/testler/`, `.gitignore` kapsamında, commit edilmedi)
```
testler/v1/  rodaj-motosiklet_EAS_radial_test.blend   v1 (eklenti, Radial Technical)
             rodaj_EAS_radial_onizleme.gif            v1 önizleme (geçici geniş kamera)
             rodaj_EAS_dogrulama_raporu.json          v1 doğrulama (21/21)
             eklenti_testleri_blender53.log           eklentinin kendi testleri, Blender 5.3.0 (335/335)
             build_radial.py, verify_test.py, render_wide.py, framing_stats.py,
             inspect_scene.py, api_probe.py, negative_scale_check.py
             SHA256SUMS.txt
testler/v2/  rodaj-motosiklet_EAS_v2_test.blend       v2 (gerçekçi yönler, Blender 5.3)
             rodaj_v2_onizleme_sahne_kamerasi.gif     v2 önizleme (sahne kamerası)
             rodaj_v2_dogrulama_raporu.json           v2 doğrulama (23/23)
             v2_patlama_tasarimi.csv                  99 parça + 7 işaret için yer değiştirme (m) ve gerekçe
             build_v2.py                              v2'yi orijinal dosyanın kopyasından yeniden üreten betik
             verify_v2.py, render_preview.py, marker_check.py, parts_table.py
             SHA256SUMS.txt
```
- **Bütünlük:** 22 dosya kopyalandı ve SHA-256 ile doğrulandı. `.blend`, `.json`, `.csv`, `.log` ve `.py` dosyaları kaynakla bayt bayt aynı.
- **GIF'ler:** İki GIF'in değeri farklı çıktı. Aktarım sırasında platform her GIF'e 5.796 baytlık bir C2PA içerik kimlik bilgisi (köken) bloğu ekledi. Bu blok dışında dosyalar bayt bayt aynı; 61 karenin pikselleri birebir aynı. Köken bloğu silinmedi. `SHA256SUMS.txt` dosyaları klasördeki gerçek dosyalara göre üretildi; `sha256sum -c` (Mac'te `shasum -a 256 -c SHA256SUMS.txt`) ile tüm dosyalar geçiyor. Kaynaktaki GIF değerleri: v1 `f498efd254f957cf52905d4d6f07ba1c0e38d6c8a7b84685885625c2566b19c0`, v2 `527d578b20803c6787c328904ed6bffb6a748dff93e24e9d75fb572a812b9bc9`.
- **`.gitignore`:** `tasarim/blender/testler/` satırı eklendi; `git check-ignore` ile doğrulandı. Klasörden depoya girecek dosya yok.
- **`CLAUDE.md`:** 5. bölümün sonuna "Durum notu (3 Aralık 2026)" eklendi: animasyon altyapısı onaylandı, nihai model henüz temin edilmedi.

### Diğer araçlar
- **Blender:** Yalnızca görüntülendi (sürüm 5.3.0 ve dosya yolu okundu); sahnede değişiklik yapılmadı.
- **Claude tarayıcısı:** YouTube transkripti ve pazar yeri sayfaları okundu; satın alma veya giriş yapılmadı.
- **Claude Docs:** Bu oturumda yanlışlıkla ayrı bir "Rodaj Exploded View — Geliştirme Günlüğü" belgesi açıldı. İçeriği bu bölüme taşındı. Kullanıcı kararıyla belge silinmedi, arşiv olarak duruyor. Bundan sonra yalnızca bu dosya (`GELISTIRME_GUNLUGU.md`) güncellenir.

### Sıradaki
Profesyonel KTM 1390 Super Duke R modeli temin edilecek. Satın almadan önce REYSTUDIO'ya parçaların ayrı nesne olup olmadığı ve web görüntüleyici için genişletilmiş lisans sorulabilir (mesaj kullanıcı onayıyla gönderilir). Model gelince `build_v2.py` yeni modelin parça adlarına ve gruplarına uyarlanacak; çakışmalar, mekanik yönler ve bakım noktaları yeni model üzerinden değerlendirilecek. O zamana kadar web entegrasyonu yapılmayacak.

## Aşama 5 — Ürün platformu (10 Aralık 2026)

Proje yönü değişti: 3D, Blender exploded view ve harici yapay zekâyla 3D model üretimi iptal edildi; çalışmalar `arsiv/3d-prototip/` altına taşındı (commit `0e7a71d`). Hedef, gerçek kullanıcıların günlük kullanabileceği bir bakım platformu. Arayüz denetimi, bilgi mimarisi ve plan `GELISTIRME_PLANI.md` içinde (commit `10e7573`). Mevcut PHP, JSON, oturum, CRUD, localStorage ve güvenlik altyapısı korundu.

### Yapılanlar
- **Veri katmanı:** `lib/arac.php` (araç bilgisi, kullanıcı aralıkları, km geçmişi, okunan bildirimler, fotoğraf kaydetme), `lib/baglam.php` (sayfaların ortak verisi, güncel km kaydı, dönüş adresi beyaz listesi). `lib/bakim.php`'ye süre kuralı, metin araması, sıralama, aylık/yıllık/kategori masrafları, km başına maliyet, günlük ortalama ve tahmini bakım tarihi, takvim ızgarası ve olayları, bildirim üretimi eklendi.
- **Sayfalar:** Kontrol merkezi (`index.php`) yeniden yazıldı; geçmiş, plan, takvim, masraflar, garaj, bildirimler, rapor, CSV ve fotoğraf sunumu sayfaları eklendi. Giriş ekranı yeniden tasarlandı. Ekleme, düzenleme ve silme sayfaları yeni yerleşime ve dönüş adresine uyarlandı.
- **Ortak yerleşim:** Masaüstünde üst gezinme, bildirim zili, tema ve hesap menüsü; 960 px altında alt gezinme çubuğu. Özgün SVG ikon sprite'ı (`assets/img/ikonlar.svg`). Toast bildirimleri, `<dialog>` silme penceresi, form üstü hata özeti.
- **İstemci:** `assets/app.js` yeniden yazıldı: tema, açılır menüler, toast, silme penceresi, filtre tercihi (`rodaj.filtre.v1`, arama ve sıralama eklendi), istemci doğrulaması (aralık alanları ve tür seçimi dahil), not sayacı, parola göster, yazdır, sayaç ve görünür olunca canlanan grafikler, yüklemeden önce fotoğraf küçültme.
- **Hareket:** View Transitions, sayaç, grafik ve cetvel girişleri. `prefers-reduced-motion: reduce` altında kapalı.
- **Güvenlik:** Bütün yeni değiştiren işlemler POST + CSRF. Fotoğraf: içerikten tür denetimi, boyut ve çözünürlük sınırı, GD ile yeniden kodlama (EXIF/GPS silinir), sunucuda üretilen ad, `data/fotograflar/` altında saklama, oturum denetimli `foto.php`. CSV'de formül enjeksiyonu koruması. Dönüş adresleri beyaz listede.
- **Hata davranışı:** `lib/baslat.php` çıktıyı tamponluyor; sayfa yarıdayken hata olursa yarım sayfa yerine yalnızca hata sayfası gösteriliyor.
- **Varlıklar ve bağımlılıklar:** Giriş görseli ve demo araç fotoğrafı arşivdeki özgün Blender renderından üretildi. `three`, `gsap`, `@gltf-transform/cli` ve `esbuild` kaldırıldı; `package.json` yalnızca Archivo yazı tipi kaynağını tutuyor. Statik varlık adreslerine dosya değişiklik zamanından sürüm parametresi eklendi. `.htaccess`'e sıkıştırma ve önbellek kuralları eklendi.
- **Araçlar:** Demo veri üretici araç bilgisi, km geçmişi ve demo fotoğrafı da üretiyor. `araclar/xampp-senkron.sh` arşivi ve çalışma anındaki fotoğrafları dışarıda bırakıyor, `--veri` ile demo fotoğrafını da kopyalıyor. `testler/http-calistir.sh` yükleme sınırlarını 8/10 MB'a çıkarıyor.

### Testler (gerçek çıktılar)
| Komut | Sonuç |
|---|---|
| `php testler/calistir.php` (PHP 8.5.6) | ✅ 94/94 (57'si önceki testler) |
| `/Applications/XAMPP/bin/php testler/calistir.php` (PHP 8.0.28) | ✅ 94/94 |
| `bash testler/http-calistir.sh` (PHP 8.5.6 yerleşik sunucu) | ✅ 94/94 (önceki 58 test korundu; özet ve filtre testleri `gecmis.php`'ye taşındı) |
| `bash testler/http-calistir.sh /Applications/XAMPP/bin/php` (PHP 8.0.28 yerleşik sunucu) | ✅ 94/94 |
| `php testler/http-test.php http://localhost/rodaj/` (Apache) | ⏳ Çalıştırılmadı: Apache kapalı. Güncel kopya `htdocs/rodaj`'a aktarıldı. |

Yeni HTTP testleri: yeni sayfaların oturumsuz erişimi ve POST reddi, `data/fotograflar/` erişim engeli, Türkçe büyük/küçük harf duyarsız arama, geçersiz filtre değerleri, açık yönlendirme denemesi, CSV (BOM, ayraç, formül koruması, filtre ve toplam satırı), takvim, masraf tablolarının CSV ve geçmiş toplamıyla tutarlılığı, aralık değişince durumun yeniden hesaplanması, örnek aralıklara dönme, bildirim okundu/okunmadı/tümü ve bilinmeyen anahtar, araç bilgisi doğrulaması, garajda km güncelleme, fotoğraf yükleme (CSRF'siz, sahte uzantı, küçük görüntü, geçerli yükleme, yeniden kodlama, oturumsuz erişim, silme), rapor.

### Tarayıcı denetimi (Playwright ve Chrome DevTools)
- Ekran görüntüleri: `testler/cikti/v2-*.png|jpg` (1440 px açık tema, 390 px koyu tema).
- İşlev senaryoları: giriş, bildirim okundu işaretleme (rozet 3 → 2), istemci doğrulaması (negatif km, harfli ücret), HTML içeren notla ekleme (metin olarak gösterildi), silme penceresiyle silme, filtre tercihinin localStorage'dan geri yüklenmesi (localStorage'da yalnızca `rodaj.filtre.v1` ve `rodaj.tema`; oturum çerezi JavaScript'ten okunamıyor).
- JavaScript kapalı ayrı bağlamda: giriş, sunucu doğrulaması, ekleme, onay sayfasıyla silme, grafikler ve filtre çalıştı; parola göster düğmesi gizli.
- 320 ve 1440 px'te 11 sayfa: konsol hatası 0. Sayfalar iframe içinde açılmayı reddediyor (`frame-ancestors`).
- Azaltılmış hareket: grafik sütunları animasyonsuz görünüyor, sayaç doğrudan son değeri gösteriyor.
- Lighthouse (mobil; giriş, merkez, geçmiş, plan, takvim, masraflar, garaj, ekle): Erişilebilirlik, En iyi uygulamalar ve SEO 100. Bildirimler ve rapor sayfaları ölçülmedi. Raporlar `testler/cikti/lighthouse/`.
- Performans izi, kontrol merkezi (4× CPU, Slow 4G, PHP yerleşik sunucu): LCP 2.171 ms, CLS 0,00. Yerleşik sunucu sıkıştırma ve önbellek yapmadığı için Apache ölçümü daha iyi olabilir; ölçülmedi.

### Görsel ve işlev denetiminde bulunan ve düzeltilen sorunlar
1. Giriş ekranında slogan sütun dışına taşıyordu; özellik metinlerinin kontrastı düşüktü.
2. `gecmis.php` 500 hatası veriyordu: `strict_types` altında yıl anahtarı (int) `e()`'ye gönderiliyordu. Hata yarım sayfa üzerine basılıyordu; çıktı tamponlaması eklendi.
3. Masraf grafiğinde eski HTML çubuk kuralı SVG sütunlarını sayfa genişliğine yayıyordu; kategori çubukları satır içi öğe olduğu için genişlik almıyordu.
4. Plan sayfasında birim etiketleri giriş alanından uzak düşüyordu.
5. Garajda araç adı tireden bölünüyordu; bölünmeyen tire ve dengeli satır kırma kullanıldı.
6. Mobilde km cetveli etiketleri üst üste biniyordu; 760 px altında etiketler gizlendi (ayrıntı hemen alttaki listede).
7. Rapor tablosu 320 px'te taşıyordu; ekranda yatay kaydırılabilir bölge yapıldı.
8. Lighthouse: plakadaki turuncu "km" yazısının kontrastı 2,7:1 idi (plakaya kendi vurgu rengi verildi); geçmiş sayfasında başlık sırası h1 → h3 atlıyordu (görünmeyen h2 eklendi); meta açıklaması yoktu.
9. HTTP testinde HTML içeren renk değeri kaydedilir sanılmıştı; sunucu bunu doğru biçimde "geçersiz karakter" olarak reddediyor. Test beklentisi düzeltildi.

### MCP ve araç kullanımı
- **Playwright:** ekran görüntüleri, işlev senaryoları, JavaScript kapalı bağlam, taşma ve konsol taraması, azaltılmış hareket.
- **Chrome DevTools:** Lighthouse denetimleri ve performans izi.
- **Illustrator:** bağlantı kurulamadı (ECONNREFUSED); bu aşamada gerekmedi.
- Ücretli servis, satın alma veya uzak depoya gönderme yapılmadı.

### Sıradaki
- XAMPP Apache başlatılıp `php testler/http-test.php http://localhost/rodaj/` çalıştırılacak, ardından `bash araclar/xampp-senkron.sh --veri` ile demo verisi geri yüklenecek.
- Bildirimler ve rapor sayfaları için Lighthouse; Apache üzerinde performans ölçümü.

## Aşama 6 — Gerçek motosiklet kataloğu ve dijital garaj (10 Aralık 2026)

Kullanıcı eski Blender görselini ve "Atölye N-890" gibi kurgusal adları kaldırmak, yerine gerçek marka ve modellerden oluşan bir katalog ile lisansı doğrulanmış gerçek fotoğraflar kullanmak istedi.

### Yapılanlar
- Blender türevi giriş görselleri (`assets/img/giris-sahne-*`) ve demo fotoğrafı (`araclar/demo/arac-demo.jpg`) depodan kaldırıldı. Kaynakları `arsiv/` ve Git geçmişinde duruyor; uygulamada kullanılmıyor.
- `lib/motosiklet-katalogu.json`: 25 marka, 125 model. Model listesi Türkiye'de yaygın modeller öncelikli hazırlandı. Kaynak olarak arabam.com'un 2024 marka satış sıralaması ([bağlantı](https://www.arabam.com/blog/genel/2024-yilinin-en-cok-satan-motor-markalari/)) ve araclo.com'un en çok satan modeller yazısı ([bağlantı](https://www.araclo.com/blog/turkiyenin-en-cok-satilan-motosikletleri-2026-guncel-siralama-fiyatlar-ve-yorumlar)) kullanıldı. ODMD'nin model bazlı resmî listesine ulaşılamadı; sıralama yalnızca marka düzeyinde doğrulandı.
- Teknik bilgi (üretim yılları, motor hacmi) yalnızca modelin Wikipedia sayfasındaki bilgi kutusundan alındı. Sayfa yanlış modele ya da eski nesle çıktığında alanlar boş bırakıldı. Örnekler: Bonneville T120 ve Moto Guzzi V7 sayfaları 1959 ve 1971 klasiklerine, Kawasaki Z650 sayfası 1977 modeline, Street Glide araması Super Glide'a çıktı. Sonuç: 125 modelin 70'inde üretim yılı, 53'ünde motor hacmi var.
- Fotoğraflar: 70 model için Wikimedia Commons fotoğrafı.
  - Lisans dağılımı: CC BY-SA 4.0: 37, CC BY-SA 3.0: 9, CC BY 4.0: 5, CC0: 5, kamu malı: 3, CC BY 2.0: 4, CC BY 3.0: 2, CC BY 2.5: 2, CC BY-SA 2.0: 2, CC BY-SA 2.5: 1.
  - ND ve NC lisanslar kabul edilmedi.
  - Her aday önce temas sayfasında, seçilen sonra işlenmiş hâliyle büyük boyutta gözle incelendi.
  - Reddedilenler: 500px filigranlı Panigale V4; zaman damgalı CB125F; okunabilir plakalı veya yanlış varyant şüpheli görseller (CB650R, CBR650R ilk seçim, Fireblade); Forza 350 diye gelen ADV350/X-ADV fotoğrafları; yalnızca detay ya da kesik kırpım veren KTM 125 Duke fotoğrafları; klasik Vespa Sprint ve Address V125 fotoğrafları.
  - Üretici basın görseli izlenimi veren, lisansı şüpheli stüdyo PNG'leri kullanılmadı. KTM 1290 Super Duke R fotoğrafı KTM AG'nin kendisinin CC BY-SA 4.0 ile Commons'a yüklediği görseldir.
  - SYM Maxsym TL 500 için yalnızca Maxsym 400 fotoğrafı bulunduğundan kayıt Maxsym 400 olarak değiştirildi.
- İşleme: Fotoğraflar 16:10 kırpılıp orantılı ölçeklendi, `cwebp` ile 1600×1000 (kalite 80) ve 800×500 (kalite 78) WebP üretildi, meta veriler silindi. Toplam boyut 19 MB, model başına ortalama yaklaşık 270 KB. Photoshop MCP bu iş için kullanılmadı; kırpma ve ölçekleme GD ile, kodlama `cwebp` ile yapıldı. Şeffaf arka planlı görsel yalnızca Benelli TRK 502 için bulundu (Commons'taki "noBG" türevi); diğerleri doğal arka planlı.
- Dijital garaj (`garaj.php`):
  - Seçilen marka model listesini filtreler; model seçilince fotoğraf, motor hacmi ve yıl ipucu otomatik gelir. Kullanıcı modeli değiştirirse motor hacmi yeni modelin değerine güncellenir.
  - "Katalogda yok" seçeneğiyle elle tanımlama yapılabilir.
  - Sunucu, gelen `katalog_id`'yi doğrular; geçerli bir id gelirse marka ve model katalogdan alınır, istemciden gelen marka/model yok sayılır.
  - Görsel önceliği: kişisel fotoğraf → katalog fotoğrafı → tasarlanmış boş durum. Fotoğraf yüklenemezse sayfa JavaScript ile aynı boş duruma geçer ve atıf satırı gizlenir.
  - Garajın yeni sahne düzeni: büyük model tipografisi, plaka rozeti; km, model yılı, motor hacmi ve sınıf göstergeleri; "Motosikleti düzenle" ve "Fotoğraf ekle/değiştir" düğmeleri; Commons atfı. Giriş animasyonu yalnızca `prefers-reduced-motion: no-preference` altında çalışır.
- `kaynaklar.php`: her katalog fotoğrafının küçük görseli, Commons sayfası, yazarı, lisansı ve teknik bilgi kaynağı. Herkese açık; sayfa altbilgisinden bağlantı verildi.
- Giriş sayfası ve kontrol merkezi araç kartı katalog fotoğrafını (Yamaha MT-07, Na-Thur, CC BY-SA 3.0) atfıyla kullanıyor.
- `.htaccess`: `AddType image/webp .webp` eklendi.

### Karşılaşılan sorunlar
- Wikimedia API ve upload.wikimedia.org paralel isteklerde HTTP 429 döndürdü. Çözüm: istekler sıraya alındı, sunucu başına bekleme eklendi, `Retry-After` dikkate alındı. Araştırma kaldığı yerden sürdürülebilir hâle getirildi. Bu yüzden 127 modelin taranması son çalıştırmada yaklaşık 1 saat sürdü. Üretim betiği indirilemeyen görseli atlayıp uyarı veriyor; yeniden çalıştırıldığında tamamlıyor.
- Commons'ın `imageinfo` adreslerindeki `?utm_…` parametresi küçültme adresini bozuyordu; ilk görseller büyük özgün dosyalardan indirildi. Parametre temizlendi.
- Wikipedia aramasının yanlış sayfaya çıktığı durumlar (Forza 350 → NSS250, Z650 → 1977 Z650 vb.) elle elendi.

### Ölçülen sonuçlar
| Kontrol | Sonuç |
|---|---|
| Birim testleri, PHP 8.5.6 ve PHP 8.0.28 | 103/103 (9 yeni katalog testi) |
| HTTP testleri, PHP 8.5.6 ve PHP 8.0.28 yerleşik sunucu | 105/105 (yeni: seçenek–görsel eşleşmesi, bilinmeyen katalog id'si 422, istemcinin marka/model ezememesi, elle tanım, kaynaklar sayfası, giriş görseli) |
| Playwright: marka → model filtresi | KTM seçilince yalnız KTM modelleri |
| Playwright: elle giriş | Kuba Blueberry 50 kaydedildi, sahne `gorsel-yok` |
| Playwright: kişisel fotoğraf yükleme → model değişimi → kaldırma | Kişisel fotoğraf öncelikli kaldı; kaldırınca katalog fotoğrafına döndü |
| Playwright: katalog görsel isteği engellendi | Sahne boş duruma geçti, atıf gizlendi |
| Playwright: 320 px açık tema, 390 px, 1440 px açık/koyu | Yatay taşma yok; azaltılmış harekette animasyon kapalı |
| Konsol hatası (bütün sayfalar) | 0 |
| `kaynaklar.php` | 70 satır, 70 görselin hepsi yüklendi |

### Apache/XAMPP testi
Kullanıcı Apache'yi başlattıktan sonra (`xampp startapache`) proje `araclar/xampp-senkron.sh --veri` ile kopyalandı.
- `php testler/http-test.php http://localhost/rodaj/`: 105/105. Apache, PHP 8.0.28 ile çalışıyor.
- `curl` ile: katalog WebP dosyaları `Content-Type: image/webp` ve 30 günlük önbellekle sunuluyor. `lib/motosiklet-katalogu.json`, `lib/katalog.php`, `araclar/katalog/*.php`, `assets/images/motorcycles/KAYNAKLAR.md`, görsel klasörlerinin dizin listesi ve `data/kullanicilar.json` 403 döndürüyor. `kaynaklar.php` 200 döndürüyor.
- Playwright ile Apache üzerinde giriş yapıldı, garajda BMW → R 1250 GS seçildi. Önizleme ve kaydedilmiş sahne doğru fotoğrafı gösterdi; konsol hatası ve 4xx/5xx yanıt olmadı.
- Test sonrasında XAMPP demo verisi `--veri` ile geri yüklendi.

### Yapılmayanlar
- Lighthouse yeniden ölçülmedi; README'deki Lighthouse satırları önceki sürüme aittir.
- 55 modelde fotoğraf yok: Husqvarna, CFMoto, Indian, Bajaj, Vespa ve GasGas modellerinin hepsi, diğer markaların bazı modelleri. Bu modellerde garaj, "Fotoğraf ekle" yönlendirmesiyle boş durumu gösterir.


## Üretici fotoğrafları ve garaj vitrini (10–11 Aralık 2026)

Önceki çalışmada toplanan yerel dosyalardan devam edildi. İlk katalogda 433 sürüm vardı. Yerel işlem sonuçları yeniden derlendiğinde CFMoto, Kymco, Mondial, RKS ve SYM kayıtları da listeye girdi. Son üretici kataloğu 18 marka, 436 model ve 548 sürüm içeriyor. Temel katalogla 49 model ortak. Birleşik model sayısı 512.

### Görsel inceleme

- Koyu zeminde jant telleri arasında ve gövdenin altında kalan beyaz alanlar, lastik altındaki açık gölge şeritleri ve kaynaktaki baskılar tespit edildi. 192 kaynak için her iki WebP boyutunda yeniden uygulanabilen düzeltmeler kaydedildi.
- BMW S 1000 RR’nin üç sürümündeki kalan “R” harfi ve Kawasaki Versys 1100’ün sağ üstündeki etkinlik etiketi kullanıcının seçimiyle aynı fotoğraftan temizlendi. Model üzerindeki yazılar korundu.
- Mondial 125 Drift L ve X-Treme Maxx 200i’de tekerlek boşlukları, Fuzion 125’te zemindeki gölge işlendi. Fuzion’un beyaz arka çantasındaki silinmiş kısım özgün pikselleriyle geri alındı.
- 548 büyük görsel ve 548 küçük görsel GD ile açıldı. 1600×1000 ve 800×500 boyut, şeffaf köşe ve görünür içerik kontrolleri geçti. Aynı düzeltme komutu tekrar çalıştırıldığında işlenen dosya sayısı sıfırdı.
- Özgün kadraj genişliği 19 sürümde 400 pikselin altında kalıyor. Honda Monkey, NX500, X-ADV ve Suzuki Address 125, Avenis 125, Burgman Street 125EX, DR-Z4S, DR-Z4SM, GSX-8R, GSX-8S, GSX-R125, GSX-S125, GSX-S1000, GSX-S1000GT, GSX-S1000GX, Hayabusa, V-Strom 800, V-Strom 800 DE ve V-Strom 1050 DE büyük ekranda yumuşak görünebilir. Kaynak fotoğrafları değiştirilmedi.
- Yerel inceleme çıktıları `testler/cikti/v4-uretici-karsilastirma.jpg`, `v4-garaj-320.png` ve `v4-garaj-1440.png` dosyalarında. Ham ve işlenmiş üretici görselleri ile bu çıktılar Git dışında tutuluyor.

### Garaj ve doğrulama

- Garajda model değişince önceki sürüm seçenekleri hemen temizleniyor. Açık bir sürüm seçimi bilinen yılı ve rengi forma aktarırken sayfayı yeniden açmak kullanıcının kaydettiği rengi koruyor. Görsel yüklenemezse önizlemede açıklama gösteriliyor.
- Otomatik seçimde yıl boşken renk eşleşmesinin daha eski bir yılı öne geçirmesi düzeltildi. İşlenmiş fotoğraf adresindeki sürüm bilgisi tarayıcının güncel WebP’yi almasını sağlıyor.
- Chrome’da 320 px açık tema ve azaltılmış hareket, 1440 px koyu tema ile KTM 390 Duke sürümleri arasında geçiş, kaydetme, yeniden açma ve kontrol merkezinde aynı görselin gösterilmesi denendi. Mobilde üretici önizlemesinin açıklaması görselin altına alındı. İki genişlikte de sayfa yatay taşmadı.
- PHP 8.5.6 ve XAMPP PHP 8.0.28 ile birim testleri 107/107. Her iki yerleşik sunucuda ve ayrı bir geçici XAMPP Apache kurulumunda HTTP testleri 108/108. Üretici görselsiz temiz kopyada HTTP betiği 108/108 tamamlandı. Bu kopyada sürüm kaydetme senaryosu yerel görsel gerektirdiği için atlanıyor. Testler sentetik verilerle çalıştı. Önceki Lighthouse ölçümleri bu sürüm için yenilenmedi.

## 11 Aralık 2026 · R işaretinin Illustrator kaynağı

- ImageGen'den gelen R işareti Illustrator MCP ile Illustrator 31.0'da Image Trace ile vektöre dönüştürüldü. Kaynak: `tasarim/logo/rodaj-apeks.ai`; izlemenin girdisi olan özgün PNG `tasarim/logo/rodaj-apeks-imagegen.png` olarak saklandı. Ayrıntılı adımlar `tasarim/MARKA.md` içinde.
- Başlık, rapor ve altbilgi artık `assets/img/logo/rodaj-apeks.svg` kullanıyor. `rodaj-apeks.png` ve `rodaj-ikon.png` aynı kaynaktan Illustrator dışa aktarımıyla yenilendi. Giriş ekranındaki vitrin SVG'sinin yolu Illustrator yoluyla değiştirildi.
- İşaret elle sıfırdan çizilmedi; izlenmiş vektördür. Birim testleri 107/107, HTTP testleri 108/108 (PHP 8.5.6 yerleşik sunucu). Giriş ve kontrol merkezi 320 ve 1440 px'te, açık ve koyu temada Playwright ile görüntülendi; konsol temiz.
