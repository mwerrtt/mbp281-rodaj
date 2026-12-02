# Rodaj – Motosiklet Bakım Takip Uygulaması

İzmir Ekonomi Üniversitesi · İnternet Programcılığı II · 2026–2027 Güz dönem projesi

Rodaj, motosiklet sahiplerinin bakım kayıtlarını tek yerde tutmasını sağlayan bir PHP web uygulamasıdır. Yapılan bakımları (yağ, zincir, lastik, balata vb.) tarih, kilometre, ücret ve notla kaydeder. Güncel kilometreye göre yaklaşan veya geciken bakımları listeler ve toplam bakım masrafını gösterir.

## Özellikler

- **Bakım kaydı (CRUD):** Bakım ekleme, listeleme, düzenleme ve silme.
- **Yaklaşan bakım uyarısı:** Kullanıcı güncel kilometreyi girer. Uygulama her bakım türünün aralığına göre yaklaşan ya da geciken bakımları gösterir.
- **Filtreleme ve özet:** İşlem türüne veya tarihe göre filtreleme, filtre sonucunda toplam harcama.
- **Kalıcı veri:** Kayıtlar `data/bakim.json` dosyasında tutulur. Sayfa yenilense ya da uygulama kapatılıp açılsa da veriler kalır.
- **Giriş sistemi:** Parolalar `password_hash` ile hashlenir, giriş `password_verify` ile doğrulanır, oturum PHP `session` ile yönetilir.
- **localStorage tercihi:** Son seçilen filtre tarayıcının localStorage alanında saklanır ve sayfa tekrar açıldığında uygulanır. Parola, parola hashi ve giriş yetkisi localStorage'a yazılmaz.
- **Doğrulama:** Boş alan, yanlış veri tipi ve negatif fiyat gibi değerler hem tarayıcıda hem PHP tarafında kontrol edilir.

## Kullanılan teknolojiler

| Amaç | Kullanım |
|---|---|
| Sunucu işlemleri | PHP (8.0 ve üzeri) |
| Arayüz | HTML ve CSS |
| Tarayıcı işlemleri | JavaScript (framework yok) |
| Kalıcı veri | JSON dosyası (`data/`) |
| Tercih saklama | localStorage |
| Yerel çalıştırma | XAMPP veya PHP yerleşik sunucusu |
| Sürüm kontrolü | Git ve public GitHub deposu |

## Klasör yapısı

```
rodaj/
├── data/
│   ├── bakim.json          Bakım kayıtları (sentetik demo verisi)
│   └── kullanicilar.json   Deneme hesabı (hashli parola)
├── lib/
│   ├── ayarlar.php         Bakım türleri, örnek aralıklar, yaklaşan eşiği (tek ayar yeri)
│   ├── veri.php            JSON okuma ve yazma (kilit + atomik yazma)
│   ├── oturum.php          Oturum, giriş/çıkış, CSRF
│   ├── dogrulama.php       Sunucu tarafı doğrulama
│   ├── bakim.php           Bakım durumu, filtre ve toplam hesapları
│   ├── gorunum.php         HTML escape, ortak sayfa iskeleti ve form
│   └── baslat.php          Ortak başlatıcı
├── assets/
│   ├── app.js              localStorage filtre tercihi, istemci doğrulaması
│   └── css/rodaj.css       Arayüz stilleri
├── araclar/                Demo veri üretici ve XAMPP kopyalama betiği (web'e kapalı)
├── testler/                Birim ve HTTP testleri (web'e kapalı)
├── index.php               Bakım paneli: durumlar, filtre, liste, özetler
├── ekle.php                Yeni bakım ekleme
├── duzenle.php             Bakım güncelleme
├── sil.php                 Bakım silme
├── giris.php               Giriş ve çıkış
├── router.php              PHP yerleşik sunucusu için erişim kuralları
├── .htaccess               Apache erişim kuralları
├── .gitignore
└── README.md
```

`data/`, `lib/`, `araclar/`, `testler/`, `tasarim/`, `.git` ve `.md`/`.json` dosyaları web üzerinden açılamaz. Apache'de `.htaccess`, PHP yerleşik sunucusunda `router.php` bu kuralları uygular.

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
3. Proje klasöründe kopyalama betiğini çalıştırın. Betik, Apache'nin yazabilmesi için `data/` iznini de ayarlar:
   ```bash
   bash araclar/xampp-senkron.sh
   ```
4. `http://localhost/rodaj/` adresini açın.

### Yöntem 3 — PHP yerleşik sunucusu (yalnızca yerel geliştirme)
```bash
php -S 127.0.0.1:8000 router.php
```
Ardından `http://127.0.0.1:8000/` adresini açın. Sunucuyu yalnızca `127.0.0.1` üzerinde çalıştırın. `router.php` olmadan başlatırsanız erişim kuralları çalışmaz.

GitHub Pages üzerinde PHP çalışmaz. Uygulamayı mutlaka `localhost` üzerinden açın.

## JSON dosyaları

- `data/bakim.json`: Bakım kayıtları. Her kaydın değişmeyen bir `id` alanı vardır. Liste sırası kimlik olarak kullanılmaz.
- `data/kullanicilar.json`: Kullanıcı bilgileri ve güncel kilometre. Parolalar düz metin değil, `password_hash` ile üretilmiş hash olarak saklanır. Web üzerinden doğrudan erişilemeyecek şekilde korunmuştur.

Bu dosyalar okunamazsa ya da JSON bozuksa uygulama mevcut veriyi boş listeyle **ezmez** ve anlaşılır bir hata gösterir. Yazma işlemleri kilit altında, önce aynı klasördeki geçici bir dosyaya yapılır ve sonra atomik olarak yer değiştirilir.

Demo verisini yeniden üretmek için (mevcut kayıtlar silinir):
```bash
php araclar/demo-veri-olustur.php --zorla
```

## Bakım aralıkları ve uyarı eşiği

Bakım aralıkları **örnek değerlerdir; motosikletinizin üretici bakım kılavuzunun yerini tutmaz.** Aralıklar ve yaklaşan bakım eşiği yalnızca `lib/ayarlar.php` dosyasında tanımlıdır ve oradan değiştirilebilir.

| Tür | Örnek aralık |
|---|---|
| Motor yağı | 6.000 km |
| Yağ filtresi | 12.000 km |
| Zincir bakımı | 1.000 km |
| Lastik | 12.000 km |
| Fren balatası | 10.000 km |
| Hava filtresi | 12.000 km |
| Buji | 12.000 km |
| Diğer | aralık yok (uyarıya girmez) |

Durum kuralı (`YAKLASAN_ESIK_KM = 500`):
- Türde kayıt yoksa → **Kayıt yok**
- Kalan km 0 veya daha az → **Gecikti** (0 ise "Bakım zamanı geldi")
- Kalan km 1 ile eşik arasında (eşik dahil) → **Yaklaşıyor**
- Kalan km eşikten büyük → **Güncel**

## Deneme hesabı

Yalnızca bu proje için hazırlanmış sentetik test hesabıdır:

- **E-posta:** `demo@rodaj.test`
- **Parola:** `Rodaj2026!`

Bu hesap sadece sunum ve test içindir; gerçek bir ortamda kullanılacak güvenli bir kimlik bilgisi değildir. Demo bakım kayıtları tamamen uydurmadır.

## Testler

```bash
php testler/calistir.php                       # birim ve işlev testleri (geçici klasörde)
bash testler/http-calistir.sh                  # HTTP güvenlik ve CRUD testleri (izole kopya)
php testler/http-test.php http://localhost/rodaj/   # çalışan XAMPP kopyasına karşı
```

Son ölçülen sonuçlar ve bulunan sorunlar için bkz. [GELISTIRME_GUNLUGU.md](GELISTIRME_GUNLUGU.md).

## Proje durumu

- [x] Proje yapısı ve README
- [x] JSON okuma ve yazma (`lib/veri.php`)
- [x] Bakım kaydı CRUD işlemleri
- [x] Giriş, parola hashleme ve oturum kontrolü
- [x] Yaklaşan bakım uyarısı
- [x] Filtreleme ve toplam harcama
- [x] localStorage tercih saklama
- [x] Doğrulama ve hata mesajları
- [x] Apache (XAMPP) altında erişim kuralları testi
- [ ] Marka kimliği ve arayüz tasarımı
- [ ] 3D tanıtım ve garaj (Three.js, GSAP)

## Bilinen eksikler

- Birden fazla motosiklet desteği bu sürümde yok.
- PHP 8.0 uyumu için `fsync` kullanılmıyor. Atomik değiştirme eski dosyanın bozulmasını önler, ancak ani güç kesintisinde son yazmanın diske ulaşması garanti edilmez.
- Giriş denemesi sınırı oturum tabanlıdır (eğitim amaçlı basit bir önlem).

## Lisans ve not

Bu proje eğitim amaçlı hazırlanmıştır. Kullanılan yapay zekâ araçlarından yararlanılan kısımlar, kodu anlamak ve doğrulamak öğrencinin sorumluluğundadır.
