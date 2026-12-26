# KESKIN TV — AirTies Air 7200 Smart Media Hub (`v6.0.0 STABİL`)

[![Version](https://img.shields.io/badge/version-v6.0.0%20STABİL-0ea5e9.svg)](#değişiklik-günlüğü-changelog)
[![Platform](https://img.shields.io/badge/hardware-AirTies%20Air%207200%20(BCM7231B2)-10b981.svg)](#hedef-donanım)
[![Browser](https://img.shields.io/badge/browser-Opera%20TV%209.80%20%2F%20Presto-f59e0b.svg)](#mimari)
[![License](https://img.shields.io/badge/license-MIT-6366f1.svg)](LICENSE)

**KESKIN TV**, 2013 model **AirTies Air 7200** (eski Tivibu IPTV set-top box) cihazını modern bir **Apple tvOS esintili Akıllı Medya Merkezi, IPTV/VOD Oynatıcı, Canlı TV PVR Kayıt Cihazı, Yerel USB Medya Tarayıcı ve LedVision Dijital Pano İstemcisi** haline dönüştüren uçtan uca yazılım ve gömülü Linux özelleştirme projesidir.

> **Geliştirici:** İhsan Keskin • Dijinova Teknoloji (`dijinova.net`)  
> **Son Derlenme Tarihi:** 26.12.2026 (`v6.0.0 STABİL`)

---

## Temel Özellikler

### 1. Apple tvOS Esintili, MIPS Optimize Arayüz (`web/iptv_ui.html`)
- 594 MHz MIPS32 CPU ve 2013 Opera 9.80 (Presto) için özel olarak optimize edilmiş **sıfır gecikmeli** koyu lacivert cam estetiği (opak önceden harmanlanmış renkler, tam sayı kaydırma, hafif `-o-transition` akıcı geçiş animasyonları).
- 3 satırlı D-Pad odaklı Ana Ekran: Hero banner + 7 uygulama kartı (`Canlı TV`, `Filmler`, `Diziler`, `SeyirTURK`, `USB Medya`, `LedVision`, `Ayarlar & OTA`) + Öne Çıkan Kanallar şeridi + anlık kumanda tuş geri bildirimi.
- **Akıllı `◀ / ▶` Panel Öncelikli Grup Gezinme:** Kanal/Film/Dizi/SeyirTURK listelerinde `▶` doğrudan sonraki gruba geçer; `◀` ilk basışta sol Kategoriler paneline, ikinci basışta önceki gruba geçer.
- **Türkçe T9 (`ABC`) & Rakamsal (`123`) Ekran Klavyesi:** Kumanda rakam tuşlarıyla hızlı metin/arama girişi.

### 2. Canlı TV, VOD (Film/Dizi) & Akıllı Bilgi Bandı (`web/api.php`, `web/hls.php`)
- **M3U / M3U8 & Xtream Codes Desteği:** 50 MB+ büyük listeleri akışlı (streaming) ayrıştırarak Canlı TV, Film ve Dizi olarak otomatik sınıflandırma; çoklu M3U listesi yönetimi ve uzaktan güncelleme.
- **Evrensel TLS 1.3 → Düz HTTP Köprüsü (`hls.php`):** 2013 Opera’nın desteklemediği modern HTTPS/TLS 1.3 akışlarını, demuxed HLS v4 yayınlarını ve görselleri (`img.php`, WebP → JPEG dönüştürme dahil) cihaza düz HTTP üzerinden aktarır.
- **Saf PHP Anlık MPEG-TS Video+Ses Birleştirici (Muxer):** Ayrı ses ve video playlisti kullanan modern HLS VOD yayınlarını Broadcom Nexus donanım oynatıcısı için gerçek zamanlı olarak tek MPEG-TS akışında (PID `0x0100` + `0x0101` + MPEG-2 CRC32 PMT) birleştirir.
- **Önbellekli Çoklu Dublaj & Özelleştirilebilir Altyazı:** 10 dakikalık sunucu playlist önbelleği sayesinde kesintisiz `TR → EN → TR` dublaj geçişi, WebVTT altyazı motoru ve Ayarlar altından varsayılan ses dili, altyazı dili, boyut, renk, font ve arka plan seçimi.
- **Gelişmiş Bilgi Bandı (EPG & Telemetri):** Kanal geçişlerinde Canlı TV 3 sn / VOD 5 sn; **INFO (`i`)** veya **EPG** tuşuyla açıldığında **10 sn** açık kalır.

### 3. SeyirTURK Bulut Köprüsü (`web/seyirturk.php`)
- Çoklu kaynak çözümleyici (Setfilmizleyin, Filmekseni, Dizibal, Diziyou, Dizilab/Dizirella, Dean Edwards JS unpacker).
- Film ve dizi bölüm çözümleme, otomatik `.vtt` altyazı çıkarma ve herkese açık katalog üzerinden Türkçe karakter uyumlu yerel **Arama** ve **Yıllar** filtreleme.

### 4. Canlı TV USB / PVR Kayıt & Yerel USB Medya Tarayıcı (`device/sysstats.sh`, `web/hls.php?record=1`)
- Tam ekran Canlı TV izlerken **KIRMIZI** veya kumandadaki **● REC** tuşuyla tek basışta canlı yayını `.ts` olarak kaydetme; ekranda canlı **`● KAYIT • Kanal • Süre • Boyut`** göstergesi.
- Yazılabilir USB bellek takılıysa otomatik `USB/PVR/` klasörüne, takılı değilse genişletilmiş **813 MB Dahili PVR (`/ttnet/pvr`)** bölümüne kaydeder.
- **USB Medya Tarayıcı:** FAT32/NTFS/ext2-4 USB bellekleri otomatik bağlar, HTTP `206 Partial Content` Range desteğiyle video (`.mp4`, `.mkv`, `.ts`, `.avi`), ses (`.mp3`, `.flac`) ve tam ekran fotoğraf (`.jpg`, `.png`) oynatır.

### 5. LedVision Dijital Pano Opera 9.80 Köprüsü (`web/ledvision.php`)
- Modern Bootstrap/Flexbox/Grid tabanlı LedVision panolarını (`mon.php` ve `pair.php`) 2013 Opera 9.80’de masaüstü tarayıcı görünümüne birebir yaklaştıran uyarlama.
- 2013 `OpenSans` fontunda bulunmayan tüm FontAwesome ve emoji ikonları için yerleşik `image/svg+xml` vektör ikon servisi (`ledvision.php?icon=...`).

### 6. Gömülü Linux & Donanım Özelleştirmeleri (`device/`)
- **Genişletilmiş 1.5 GB NAND (UBI4):** Kullanılmayan `mtd9` bölümünden `90.6 MB /mnt/storage`, `466.2 MB /ttnet` ve `813.7 MB /ttnet/pvr` kalıcı UBIFS birimleri.
- **Kalıcı Açılış Kancası (`mtd5` `/etc/rc.d/rc.S` → `/ttnet/startup.sh`):** Her yeniden başlatmada `ubi4` disklerini bağlar, Opera `Cross-Network Navigation` iznini açar, `8899` JSONP telemetri/USB/PVR servisini ve **Dropbear SSH (port 22)** sunucusunu başlatır, kullanılmayan eski TTNET TR-069 (`/usr/bin/agent`) servisini kapatır.
- **Donanım Açılış Logosu (CFE Splash):** CFE NVRAM üzerine özel KESKIN TV açılış logosu (`SPLASH=ENABLE`).
- **Ayarlar → Donanım & Sistem Bilgileri + Info:** Canlı CPU %, RAM MB/%, çalışma süresi, IP/DNS, NAND disk durumu, HDMI/SCART çıkışı, OTA güncelleme ve tarihli değişiklik günlüğü.

---

## Hedef Donanım

| Bileşen | Özellik |
| :--- | :--- |
| **Cihaz** | AirTies Air 7200 (Tivibu STB) |
| **SoC / CPU** | Broadcom BCM7231B2 (BMIPS4380 Dual-Thread MIPS32 rel1 LE @ 594 MHz) |
| **RAM** | 512 MB DDR3 (168 MB Linux + 185 MB AV BMEM + Grafik) |
| **Depolama** | 2 GiB Toshiba NAND (`mtd0`–`mtd9`, genişletilmiş `ubi4` ile ~1.4 GB kalıcı alan) |
| **İşletim Sistemi** | Gömülü Linux `2.6.37` (uClibc `0.9.32`) |
| **Tarayıcı / Oynatıcı** | Opera TV 9.80 (Presto) + Broadcom Nexus OIPF Donanım H.264/MPEG-TS Dekoderi |

---

## Mimari

```
┌──────────────────────────────────┐        HTTP (Düz Metin / TLS 1.3 Köprü)        ┌─────────────────────────────────────┐
│   AirTies Air 7200 (BCM7231B2)   │ ◄────────────────────────────────────────────► │    Bulut Sunucu (PHP 8.x + cURL)    │
│                                  │                                                │                                     │
│  • Opera TV 9.80 + Broadcom OIPF │        JSONP (127.0.0.1:8899)                  │  • web/iptv_ui.html (tvOS Arayüz)   │
│  • /ttnet/startup.sh (Otomatik)  │ ◄──────────────────────► /ttnet/sysstats.sh    │  • web/api.php (M3U/Xtream/Ayar/OTA)  │
│  • Dropbear SSH (Port 22)        │   (CPU/RAM/NAND, USB Range, Canlı PVR Kayıt)   │  • web/hls.php (TLS Köprü + TS Muxer) │
│  • Genişletilmiş 1.5 GB UBI4     │                                                │  • web/seyirturk.php (VOD Çözümleyici)│
│                                  │                                                │  • web/ledvision.php (SVG Pano Köprü) │
└──────────────────────────────────┘                                                └─────────────────────────────────────┘
```

---

## Depo Yapısı

```
keskin-tv-air7200/
├── web/
│   ├── index.php            # Giriş yönlendiricisi
│   ├── iptv_ui.html         # Apple tvOS esintili ana TV arayüzü (ES5 / Opera 9.80 uyumlu)
│   ├── api.php              # M3U/Xtream ayrıştırıcı, ayarlar, favoriler, EPG & OTA API
│   ├── hls.php              # Evrensel TLS 1.3 köprüsü, PHP MPEG-TS muxer & ?record=1 PVR akışı
│   ├── seyirturk.php        # SeyirTURK katalog, arama, yıl filtresi, çoklu VOD çözümleyici & VTT
│   ├── ledvision.php        # LedVision Opera 9.80 masaüstü düzeni & vektör SVG ikon servisi
│   ├── ledvision/index.php  # /ledvision/ alt yol yönlendiricisi
│   ├── img.php              # Düz HTTP görsel proxy & anlık WebP -> JPEG dönüştürücü
│   ├── admin.html           # Web yönetim paneli
│   ├── manifest.json        # OTA kararlı sürüm bildirimi (v6.0.0)
│   ├── hero_bg.jpg          # Ana ekran panoramik hero görseli
│   └── logo.png             # KESKIN TV logosu
├── device/
│   ├── startup.sh           # Air 7200 açılış betiği (UBI4, Opera Cross-Network, 8899, SSH, TR-069 stop)
│   └── sysstats.sh          # Yerel JSONP telemetri, USB medya Range sunucusu ve PVR kayıt servisi
├── LICENSE                  # MIT Lisansı
└── README.md
```

---

## Kurulum & Dağıtım

### 1. Bulut Sunucu (`web/`)
1. `web/` klasörünün içeriğini PHP 7.4+ / 8.x (`curl`, `gd` uzantıları etkin) destekleyen bir HTTP sunucusuna (ör. `http://tv.alanadiniz.com/`) yükleyin.
2. `web/api.php` içindeki `default_settings()` altında kendi M3U / Xtream liste adreslerinizi tanımlayın (veya ilk açılışta TV üzerinden **Ayarlar → M3U Listeleri** bölümünden ekleyin).
3. `web/data/` dizinine PHP yazma izni (`0775`) verin.

### 2. Air 7200 Cihaz Tarafı (`device/`)
1. `device/startup.sh` ve `device/sysstats.sh` dosyalarını cihazda `/ttnet/` altına kopyalayıp çalıştırılabilir yapın (`chmod 755 /ttnet/startup.sh /ttnet/sysstats.sh`).
2. `mtd5` (`RootFS`) içindeki `/etc/rc.d/rc.S` dosyasında `START_URL="http://tv.alanadiniz.com/"` olarak ayarlayın ve Opera başlatılmadan hemen önce şu kancayı ekleyin:
   ```sh
   if [ -x /ttnet/startup.sh ]; then
       /ttnet/startup.sh &
   fi
   ```
3. (İsteğe bağlı) **Dropbear SSH** için `MIPS32 rel1` (`brcm47xx` uClibc) `dropbear` ikilisini `/ttnet/bin/dropbear` olarak yerleştirip `dropbearkey -t rsa -s 1024 -f /ttnet/etc/dropbear/rsa_key` ile anahtar üretin.
4. `ubiformat` sonrası `dd` ile geri okunan `mtd5` imajının `rootfs_data_size` ve `rootfs_data_crc` değerlerini `env_test` ile CFE NVRAM’a kaydedin.

---

## Kumanda Kısayolları

| Tuş | İşlev |
| :--- | :--- |
| **`◀ / ▶`** (Listelerde) | Panel geçişi öncelikli; 2. basışta veya yan panel yoksa doğrudan **Önceki / Sonraki Grup** |
| **`KIRMIZI` / `● REC`** (Tam Ekran Canlı TV) | Canlı yayını **USB / Dahili PVR**’a kaydetmeyi başlatır / durdurur |
| **`INFO (i)` / `EPG`** | Kanal, EPG ve akış bilgisini **10 saniye** boyunca ekranda gösterir |
| **`DİL`** (`MAVİ` Canlı / `YEŞİL` VOD) | Ses / dublaj dilini değiştirir (VOD’da kaldığı yerden devam eder) |
| **`ALTYAZI`** (`SARI` Canlı / `KIRMIZI` VOD) | Altyazı parçasını açar / değiştirir / kapatır |
| **`◀◀ / ▶▶`** (VOD) | `-2 dk / +2 dk` hızlı sarma (`◀/▶`: `±30 sn`, `▲/▼`: `±5 dk`) |
| **`P+ / P-`** | Canlı TV’de sonraki/önceki kanal, VOD/Dizilerde sonraki/önceki bölüm |
| **`YEŞİL`** (Ana Ekran / Listeler) | Hızlı M3U liste değiştirici |
| **`123/ABC`** (Arama Klavyesi) | Türkçe T9 Alfabe (`ABC`) ve Rakam (`123`) giriş modu geçişi |

---

## Değişiklik Günlüğü (Changelog)

- **`26.12.2026` — `v6.0.0 STABİL`:**
  - Ayarlar altına **Info (Yazılım, Geliştirici, Son Derlenme & Tarihli Değişiklik Günlüğü)** sayfası eklendi.
  - **INFO (`i`) / EPG** ile açılan bilgi bandı **10 sn** yapıldı.
  - Tüm listelere panel öncelikli akıllı **`◀ / ▶` grup gezinme** ve kumanda eşlemeye **`● PVR Kayıt`** + **`EPG Bilgisi`** tuşları eklendi.
  - **Canlı TV USB/PVR Kayıt** (`hls.php?record=1` + `/pvr/start|stop|status` + canlı `● KAYIT` göstergesi) eklendi.
  - **Dropbear SSH** (`MIPS32 rel1`) kuruldu, eski **TR-069 (`/usr/bin/agent`)** durduruldu, Opera `Allow Cross Network Navigation=1` kalıcı olarak açıldı ve `mtd5` otomatik açılış kancası flashlandı.
  - Hafif `-o-transition` tvOS geçiş animasyonları, LedVision vektör SVG ikon servisi, SeyirTURK herkese açık arama/yıl filtresi ve VOD 10 dk önbellekli `TR → EN → TR` dublaj geçişi eklendi.
- **`26.12.2026` — `v5.5.0`:** Genişletilmiş 1.5 GB NAND (`90.6M /storage`, `466.2M /ttnet`, `813.7M /ttnet/pvr`), tam ekran yükseklik listeler, LedVision 4×2 masaüstü düzeni ve canlı donanım telemetrisi.
- **`25.12.2026` — `v5.2.0 – v5.4.0`:** SeyirTURK çoklu kaynak film/dizi çözümleyici, anlık PHP MPEG-TS Video+Ses muxer, WebVTT özelleştirilebilir altyazı motoru ve T9 Türkçe `123/ABC` tuş takımı.
- **`25.12.2026` — `v5.0.0 – v5.1.0`:** Apple tvOS koyu cam arayüz yeniden tasarımı, KESKIN TV CFE donanım açılış logosu ve yerel USB Medya Range oynatıcı.
- **`24.12.2026` — `v1.0.0 – v4.x`:** Air 7200 ilk bulut köprü mimarisi, M3U/Xtream ayrıştırıcı, HDMI/SCART ayarları, Tivibu kumanda eşleme ve OTA güncelleme altyapısı.

---

## Lisans

Bu proje [MIT Lisansı](LICENSE) altında açık kaynak olarak paylaşılmıştır.
