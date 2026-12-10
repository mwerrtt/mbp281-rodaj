# Arşiv — iptal edilen 3D çalışmaları

Bu klasör, 10 Aralık 2026'da kullanıcının kararıyla iptal edilen 3D motosiklet çalışmalarını saklar. Dosyalar uygulamada kullanılmaz ve web üzerinden sunulmaz (`.htaccess` ve `router.php` erişimi engeller).

| Klasör | İçerik |
|---|---|
| `3d-prototip/blender/` | Prosedürel motosiklet betiği (`motosiklet_uret.py`). Blender kaynak dosyası (`.blend`) ve poster renderları (`cikti/`) yalnızca yereldedir |
| `3d-prototip/blender/testler/` | Exploded view v1/v2 denemeleri (yalnızca yerel, `.gitignore` kapsamında) |
| `3d-prototip/web/` | Optimize GLB (meshopt, 514 KB), yalnızca yerel |

Ayrıntılı geçmiş: `GELISTIRME_GUNLUGU.md`, Aşama 4 bölümleri. Poster renderı (`poster-ucceyrek.png`) bir süre demo araç fotoğrafı olarak kullanıldı; bu fotoğraf sonra kaldırıldı ve uygulama artık 3D çıktısı kullanmıyor.

GitHub'a hazırlık (11 Aralık 2026): iptal edilen çalışmanın ikili dosyaları (`.blend`, `.glb`, poster PNG'leri, toplam yaklaşık 5,5 MB) `.gitignore` kapsamına alındı ve depodan çıkarıldı. Bu dosyalar özgün çalışmadır; hassas veri içermedikleri için Git geçmişinden silinmedi. Betik (`motosiklet_uret.py`) depoda kaldığı için model Blender'da yeniden üretilebilir.
