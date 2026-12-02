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
- Commit: kullanıcı onayı ve git kimliği (`user.name`, `user.email`) bekleniyor.

### Kullanılan araçlar
Bash (PHP CLI 8.5 / XAMPP PHP 8.0 lint ve testleri, curl, rsync), Playwright MCP (tarayıcı testleri ve ekran görüntüleri). Bu aşamada Blender, Adobe, Figma ve Context7 kullanılmadı, çünkü bu aşama için gerekli değildi.
