<?php
require 'db.php';
oturumKontrol();

define('SYS_VERSION', '1.6.4 - Global Gala Konfigürasyon Entegrasyonu');

$katilimcilar = verileriGetir();
$ayarlar = ayarlariGetir();
$oda_tipleri = odaTipleriniGetir();

$mesaj = "";
$hata_mesaji = "";
$duzenlenecek = null;

// 🏛️ KONGRE PROFILLERINI DINAMIK AYIKLAMA
$kongre_profilleri = [];
foreach ($katilimcilar as $k) {
    $kongre_adi = trim($k['kongre'] ?? 'Belirtilmedi');
    if (!in_array($kongre_adi, $kongre_profilleri)) { $kongre_profilleri[] = $kongre_adi; }
}
sort($kongre_profilleri);

if (isset($_GET['profil_ozel']) && trim($_GET['profil_ozel']) !== '') {
    $_SESSION['secili_profil'] = trim($_GET['profil_ozel']);
} elseif (isset($_GET['profil'])) {
    $_SESSION['secili_profil'] = $_GET['profil'];
}
$secili_profil = $_SESSION['secili_profil'] ?? 'Tümü';

// 🍽️ KONGRE BAZLI GLOBAL GALA VE KONTENJAN KAYIT MOTORU
if (isset($_POST['yemek_kontenjan_kaydet'])) {
    $target_kongre = trim($_POST['yemek_target_kongre']);
    if (!empty($target_kongre)) {
        // Eski tekil veri yapısını bozmamak için dizi olarak genişletiyoruz
        $ayarlar['yemek_kontenjan'][$target_kongre] = [
            'limit' => (int)$_POST['yemek_limiti'],
            'tarih' => $_POST['gala_tarihi_global'],
            'saat' => $_POST['gala_saati_global']
        ];
        ayarlariKaydet($ayarlar);
        $mesaj = "<strong>[" . htmlspecialchars($target_kongre) . "]</strong> Global Gala Zamanı ve Kontenjanı başarıyla kaydedildi!";
    }
}

// ⏱️ KONGRE BAZLI NO-SHOW KAYIT MOTORU
if (isset($_POST['ayar_kaydet'])) {
    $target_kongre = trim($_POST['target_kongre']);
    if (!empty($target_kongre)) {
        $ayarlar['noshow'][$target_kongre]['tarih'] = $_POST['noshow_tarih'];
        $ayarlar['noshow'][$target_kongre]['saat'] = $_POST['noshow_saat'];
        ayarlariKaydet($ayarlar);
        $mesaj = "<strong>[" . htmlspecialchars($target_kongre) . "]</strong> Kongresi No-Show kuralları başarıyla kaydedildi!";
    }
}

// 🛏️ YENİ ODA TİPİ EKLEME MOTORU
if (isset($_POST['oda_tipi_ekle'])) {
    $yeni_oda_adi = trim($_POST['yeni_oda_adi']);
    $kontenjan = isset($_POST['yeni_kontenjan']) ? (int)$_POST['yeni_kontenjan'] : 0;
    if (!empty($yeni_oda_adi)) {
        $oda_tipleri[] = [ "id" => time(), "ad" => $yeni_oda_adi, "kontenjan" => $kontenjan ];
        odaTipleriniKaydet($oda_tipleri);
        $mesaj = "Yeni oda tipi ve kontenjanı başarıyla eklendi!";
    }
}

// 🛏️ ODA KONTENJANLARINI TOPLU GÜNCELLEME MOTORU
if (isset($_POST['kontenjan_guncelle'])) {
    if (isset($_POST['kontenjanlar']) && is_array($_POST['kontenjanlar'])) {
        foreach ($_POST['kontenjanlar'] as $oda_id => $kont_degeri) {
            foreach ($oda_tipleri as $key => $oda) {
                if ((int)$oda['id'] === (int)$oda_id) { $oda_tipleri[$key]['kontenjan'] = max(0, (int)$kont_degeri); }
            }
        }
        odaTipleriniKaydet($oda_tipleri);
        $mesaj = "Tüm oda kontenjanları başarıyla güncellendi!";
    }
}

// 🛏️ ODA TİPİ SİLME MOTORU
if (isset($_GET['oda_sil'])) {
    $silinecek_id = (int)$_GET['oda_sil'];
    foreach ($oda_tipleri as $key => $oda) {
        if ($oda['id'] === $silinecek_id) { unset($oda_tipleri[$key]); break; }
    }
    odaTipleriniKaydet(array_values($oda_tipleri));
    header("Location: kayit_konaklama.php?basarili=1");
    exit;
}

// 💾 KATILIMCI KAYIT VE DÜZENLEME MOTORU
if (isset($_POST['ad_soyad'])) {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $kongre_adi = trim($_POST['kongre'] !== '' ? $_POST['kongre'] : 'Belirtilmedi');
    
    // 🌍 GLOBAL GALA VERİLERİNİ OTOMATİK ÇEKME MOTORU
    $global_gala_ayari = $ayarlar['yemek_kontenjan'][$kongre_adi] ?? null;
    $gala_tarihi = is_array($global_gala_ayari) ? ($global_gala_ayari['tarih'] ?? '') : '';
    $gala_saat = is_array($global_gala_ayari) ? ($global_gala_ayari['saat'] ?? '20:00') : '20:00';

    $yemek_durumu = $_POST['yemek_durumu'] ?? 'Yok';
    $hatirlatma_tarihi = $_POST['yemek_hatirlatma_tarihi'] ?? '';
    $hatirlatma_saat = $_POST['yemek_hatirlatma_saat'] ?? '12:00';

    // "Haber Bekleniyor" durumunda tarih boşsa -> Otomatik +1 hafta ata
    if ($yemek_durumu === 'Haber Bekleniyor' && empty($hatirlatma_tarihi)) {
        $hatirlatma_tarihi = date('Y-m-d', strtotime('+1 week'));
    }

    $validasyon_hatasi = false;
    // Küresel gala tarihine göre hatırlatma vadesi kontrolü
    if (!empty($gala_tarihi) && !empty($hatirlatma_tarihi)) {
        $gala_zaman_damgasi = strtotime($gala_tarihi . ' ' . $gala_saat);
        $hatirlatma_zaman_damgasi = strtotime($hatirlatma_tarihi . ' ' . $hatirlatma_saat);

        if ($hatirlatma_zaman_damgasi > $gala_zaman_damgasi) {
            $hata_mesaji = "⚠️ <strong>Validasyon Hatası:</strong> Takip hatırlatma zamanı, tanımlı Küresel Gala Yemeği zamanından sonra olamaz! Lütfen tarihleri kontrol edin.";
            $validasyon_hatasi = true;
            $duzenlenecek = $_POST; 
        }
    }

    if (!$validasyon_hatasi) {
        $yeniVeri = [
            "kongre" => $kongre_adi,
            "ad_soyad" => trim($_POST['ad_soyad']),
            "firma_kurum" => trim($_POST['firma_kurum']),
            "unvan" => trim($_POST['unvan']),
            "eposta" => trim($_POST['eposta']),
            "telefon" => trim($_POST['telefon']),
            "konaklama_durumu" => $_POST['konaklama_durumu'],
            "otel_adi" => $_POST['otel_adi'] ?? "",
            "oda_tipi" => $_POST['oda_tipi'] ?? "",
            "check_in_tarihi" => $_POST['check_in_tarihi'] ?? "",
            "check_out_tarihi" => $_POST['check_out_tarihi'] ?? "",
            "refakatci_ad_soyad" => trim($_POST['refakatci_ad_soyad']),
            "konaklama_donemi" => $_POST['konaklama_donemi'] ?? 'Standart Konaklama',
            "odeme_tipi" => $_POST['odeme_tipi'] ?? 'Belirtilmedi',
            
            "toplam_fiyat" => (float)($_POST['toplam_fiyat'] ?? 0),
            "odenen" => (float)($_POST['odenen'] ?? 0),
            
            // Arka planda global değişkenlerden beslenen alanlar
            "yemek_durumu" => $yemek_durumu,
            "yemek_tarihi" => $gala_tarihi,
            "yemek_saat" => $gala_saat,
            
            "yemek_hatirlatma_tarihi" => $hatirlatma_tarihi,
            "yemek_hatirlatma_saat" => $hatirlatma_saat,
            "yemek_tutari" => (float)($_POST['yemek_tutari'] ?? 0),
            "yemek_odenen" => (float)($_POST['yemek_odenen'] ?? 0),
            
            "durum" => "Bekleniyor",
            "giris_tarihi" => null,
            "cikis_tarihi" => null
        ];

        if ($id > 0) {
            foreach ($katilimcilar as $key => $k) {
                if ((int)$k['id'] === $id) {
                    $yeniVeri['id'] = $id;
                    $yeniVeri['durum'] = $k['durum'] ?? 'Bekleniyor';
                    $yeniVeri['giris_tarihi'] = $k['giris_tarihi'] ?? null;
                    $yeniVeri['cikis_tarihi'] = $k['cikis_tarihi'] ?? null;
                    $katilimcilar[$key] = $yeniVeri;
                    break;
                }
            }
        } else {
            $yeniVeri['id'] = time();
            $katilimcilar[] = $yeniVeri;
        }
        
        verileriKaydet($katilimcilar);
        header("Location: kayit_konaklama.php?basarili=1");
        exit;
    }
}

if (isset($_GET['duzenle']) && empty($duzenlenecek)) {
    $id = (int)$_GET['duzenle'];
    foreach ($katilimcilar as $k) {
        if ((int)$k['id'] === $id) { $duzenlenecek = $k; break; }
    }
}

if (isset($_GET['basarili'])) { $mesaj = "İşlem başarıyla gerçekleştirildi!"; }

$filtrelenmis_havuz = [];
$pool_hotel_fiyat = 0; $pool_hotel_odenen = 0;
$pool_yemek_fiyat = 0; $pool_yemek_odenen = 0;

foreach ($katilimcilar as $k) {
    $k_kongre = trim($k['kongre'] ?? 'Belirtilmedi');
    $eslesiyor = ($secili_profil === 'Tümü') ?: ($k_kongre === $secili_profil || stripos($k['ad_soyad'] ?? '', $secili_profil) !== false);
    
    if($eslesiyor) {
        $filtrelenmis_havuz[] = $k;
        $pool_hotel_fiyat += (float)($k['toplam_fiyat'] ?? 0);
        $pool_hotel_odenen += (float)($k['odenen'] ?? 0);
        if (isset($k['yemek_durumu']) && ($k['yemek_durumu'] === 'Var' || $k['yemek_durumu'] === 'Haber Bekleniyor')) {
            $pool_yemek_fiyat += (float)($k['yemek_tutari'] ?? 0);
            $pool_yemek_odenen += (float)($k['yemek_odenen'] ?? 0);
        }
    }
}

// Global yemek/gala verilerini formda göstermek için ayıklama
$gala_ayari_aktif = $ayarlar['yemek_kontenjan'][$secili_profil] ?? null;
$global_gala_limit = is_array($gala_ayari_aktif) ? ($gala_ayari_aktif['limit'] ?? 100) : (int)($gala_ayari_aktif ?? 100);
$global_gala_tarih = is_array($gala_ayari_aktif) ? ($gala_ayari_aktif['tarih'] ?? '') : '';
$global_gala_saat = is_array($gala_ayari_aktif) ? ($gala_ayari_aktif['saat'] ?? '20:00') : '20:00';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Kayıt & Konaklama Ayarları</title>
    <script src="https://cdn.tailwindcss.com?v=1.6.4"></script>
</head>
<body class="bg-gray-50 p-6 flex flex-col min-h-screen">
    <div class="max-w-7xl mx-auto flex-grow w-full mb-12">
        
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-gray-800">🏨 Konaklama ve Yemek Operasyon Yönetimi</h1>
            <a href="index.php" class="bg-gray-800 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-gray-900">← Canlı Resepsiyon Ekranı</a>
        </div>

        <div class="bg-white p-4 rounded-xl shadow-sm border mb-6 flex flex-wrap justify-between items-center gap-4">
            <form method="GET" class="flex flex-wrap items-center gap-3 text-xs w-full sm:w-auto">
                <span class="font-bold text-gray-700 bg-blue-50 text-blue-800 px-3 py-2 rounded-lg border border-blue-200">🏛️ Kongre Havuzu Filtresi:</span>
                <select name="profil" onchange="this.form.submit()" class="bg-white border border-gray-300 p-2 rounded-lg text-gray-700 font-bold">
                    <option value="Tümü" <?php echo $secili_profil === 'Tümü' ? 'selected' : ''; ?>>🌍 Tüm Kongre Kayıtları</option>
                    <?php foreach($kongre_profilleri as $kongre): ?>
                        <option value="<?php echo htmlspecialchars($kongre); ?>" <?php echo $secili_profil === $kongre ? 'selected' : ''; ?>>🔹 <?php echo htmlspecialchars($kongre); ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>

        <?php if($mesaj): ?>
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4 font-medium text-xs"><?php echo $mesaj; ?></div>
        <?php endif; ?>

        <?php if($hata_mesaji): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 font-bold text-xs shadow-md animate-bounce"><?php echo $hata_mesaji; ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6 text-xs">
            <div class="bg-white p-3 rounded-lg shadow-sm border border-blue-200 grid grid-cols-2 gap-2">
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Otel Toplam</span><span class="text-base font-mono font-bold text-blue-700"><?php echo number_format($pool_hotel_fiyat, 2, ',', '.'); ?></span></div>
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Otel Tahsilat</span><span class="text-base font-mono font-bold text-emerald-700"><?php echo number_format($pool_hotel_odenen, 2, ',', '.'); ?></span></div>
            </div>
            <div class="bg-white p-3 rounded-lg shadow-sm border border-orange-200 grid grid-cols-2 gap-2">
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Yemek Toplam</span><span class="text-base font-mono font-bold text-orange-700"><?php echo number_format($pool_yemek_fiyat, 2, ',', '.'); ?></span></div>
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Yemek Tahsilat</span><span class="text-base font-mono font-bold text-amber-700"><?php echo number_format($pool_yemek_odenen, 2, ',', '.'); ?></span></div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="space-y-6">
                
                <div class="bg-white p-5 rounded-lg shadow-md border">
                    <h2 class="text-sm font-bold mb-3 border-b pb-2 text-blue-600 flex justify-between items-center">
                        <span><?php echo (isset($duzenlenecek['id']) && $duzenlenecek['id'] > 0) ? '📝 Katılımcı Güncelle' : '➕ Yeni Katılımcı'; ?></span>
                    </h2>
                    <form method="POST">
                        <input type="hidden" name="id" value="<?php echo isset($duzenlenecek['id']) ? $duzenlenecek['id'] : '0'; ?>">
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-bold text-blue-900 mb-1">🏛️ Kongre Adı</label>
                                <input type="text" name="kongre" required value="<?php echo htmlspecialchars($duzenlenecek['kongre'] ?? ($secili_profil !== 'Tümü' ? $secili_profil : '')); ?>" class="w-full p-2 border rounded text-sm bg-blue-50 font-bold">
                            </div>
                            <div><label class="block text-xs font-semibold text-gray-700">Ad Soyad</label><input type="text" name="ad_soyad" required value="<?php echo htmlspecialchars($duzenlenecek['ad_soyad'] ?? ''); ?>" class="w-full p-2 border rounded text-sm"></div>
                            
                            <div class="grid grid-cols-2 gap-2">
                                <input type="hidden" name="unvan" value="">
                                <div><label class="block text-xs font-semibold text-gray-700">E-posta</label><input type="email" name="eposta" required value="<?php echo htmlspecialchars($duzenlenecek['eposta'] ?? ''); ?>" class="w-full p-2 border rounded text-sm"></div>
                                <div><label class="block text-xs font-semibold text-gray-700">Telefon</label><input type="text" name="telefon" value="<?php echo htmlspecialchars($duzenlenecek['telefon'] ?? ''); ?>" class="w-full p-2 border rounded text-sm"></div>
                            </div>
                            
                            <input type="hidden" name="firma_kurum" value="">

                            <div class="bg-blue-50/50 p-3 rounded border border-blue-200 space-y-2">
                                <span class="block text-xs font-bold text-blue-900 uppercase">🏨 Otel Rezervasyon & Finans</span>
                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="block text-[11px]">Dönem</label><select name="konaklama_donemi" class="w-full p-1 border text-xs"><option>Standart Konaklama</option></select></div>
                                    <div><label class="block text-[11px]">Ödeme</label><select name="odeme_tipi" class="w-full p-1 border text-xs"><option>Kredi Kartı</option><option>Havale</option></select></div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="block text-[11px]">Otel Toplam</label><input type="number" step="0.01" name="toplam_fiyat" value="<?php echo $duzenlenecek['toplam_fiyat']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                    <div><label class="block text-[11px]">Otel Ödenen</label><input type="number" step="0.01" name="odenen" value="<?php echo $duzenlenecek['odenen']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div><select name="konaklama_durumu" class="w-full p-1 border text-xs"><option value="Yok" <?php echo (($duzenlenecek['konaklama_durumu']??'')=='Yok')?'selected':''; ?>>Konaklama Yok</option><option value="Var" <?php echo (($duzenlenecek['konaklama_durumu']??'')=='Var')?'selected':''; ?>>Otel Rez Var</option></select></div>
                                    <div><select name="oda_tipi" class="w-full p-1 border text-xs"><option value="">Oda Tipi...</option><?php foreach($oda_tipleri as $o): ?><option value="<?php echo $o['ad']; ?>" <?php echo (($duzenlenecek['oda_tipi']??'')==$o['ad'])?'selected':''; ?>><?php echo $o['ad']; ?></option><?php endforeach; ?></select></div>
                                </div>
                                <input type="hidden" name="otel_adi" value="Ana Otel">
                                <input type="hidden" name="refakatci_ad_soyad" value="">
                            </div>

                            <div class="bg-orange-50/70 p-3 rounded border border-orange-200 space-y-2">
                                <span class="block text-xs font-bold text-orange-900 uppercase">🍽️ Yemek Organizasyon & Finans</span>
                                
                                <div class="bg-amber-100 text-amber-950 p-1.5 rounded border border-amber-300 text-[10px] font-semibold">
                                    📅 Global Gala Zamanı: <?php echo !empty($global_gala_tarih) ? date('d.m.Y', strtotime($global_gala_tarih)).' - '.$global_gala_saat : '<span class="text-red-600 font-bold">KONTENJAN EKRANINDAN TARİH SET EDİNİZ</span>'; ?>
                                </div>

                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600 mb-0.5">Gala Katılım Durumu</label>
                                    <select name="yemek_durumu" class="bg-white border border-gray-300 p-2 rounded-lg text-sm w-full font-bold">
    <?php
    // Katılımcılardan kongre isimlerini canlı ekrandaki gibi dinamik ve benzersiz olarak ayıklıyoruz
    $gala_profilleri = [];
    if (isset($katilimcilar) && is_array($katilimcilar)) {
        foreach ($katilimcilar as $k) {
            $k_kongre = trim($k['kongre'] ?? 'Belirtilmedi');
            if (!in_array($k_kongre, $gala_profilleri)) { 
                $gala_profilleri[] = $k_kongre; 
            }
        }
    }
    sort($gala_profilleri);

    // Döngü ile tüm kongreleri seçim alanına basıyoruz
    foreach($gala_profilleri as $prog): 
    ?>
        <option value="<?php echo htmlspecialchars($prog); ?>">
            🔹 <?php echo htmlspecialchars($prog); ?>
        </option>
    <?php endforeach; ?>
</select>
                                    
                                    
                                    
                                    
                                    
                                </div>
                                
                                <div class="bg-white/80 p-2 rounded border border-orange-200 text-[10px] space-y-1">
                                    <span class="font-bold text-purple-900 block">⏰ Takip & Manuel Hatırlatma Kur</span>
                                    <div class="flex gap-1">
                                        <div class="w-1/2">
                                            <label class="text-[9px] text-gray-500">Hatırlatma Tarihi</label>
                                            <input type="date" name="yemek_hatirlatma_tarihi" value="<?php echo $duzenlenecek['yemek_hatirlatma_tarihi']??''; ?>" placeholder="Boşsa +1 Hafta" class="border rounded w-full p-1 font-mono bg-purple-50/30">
                                        </div>
                                        <div class="w-1/2">
                                            <label class="text-[9px] text-gray-500">Hatırlatma Saati</label>
                                            <input type="time" name="yemek_hatirlatma_saat" value="<?php echo $duzenlenecek['yemek_hatirlatma_saat']??'12:00'; ?>" class="border rounded w-full p-1 font-mono bg-purple-50/30">
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="block text-[11px]">Yemek Tutarı</label><input type="number" step="0.01" name="yemek_tutari" value="<?php echo $duzenlenecek['yemek_tutari']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                    <div><label class="block text-[11px]">Yemek Ödenen</label><input type="number" step="0.01" name="yemek_odenen" value="<?php echo $duzenlenecek['yemek_odenen']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="w-full bg-blue-600 text-white font-bold p-2 mt-4 rounded text-sm">Kaydet</button>
                    </form>
                </div>

                <div class="bg-gradient-to-br from-red-50 to-rose-50 p-4 rounded-lg shadow-md border border-red-200">
                    <h3 class="text-xs font-bold text-red-900 flex items-center gap-1.5 mb-2">⏱️ Kongre No-Show Sınır Ayarı</h3>
                    <form method="POST">
                        <input type="hidden" name="ayar_kaydet" value="1">
                        <div class="space-y-2">
                            <div>
                                <select name="target_kongre" required class="w-full p-1.5 border rounded text-xs bg-white font-bold text-red-900">
                                    <?php if($secili_profil !== 'Tümü'): ?><option value="<?php echo htmlspecialchars($secili_profil); ?>">🔹 <?php echo htmlspecialchars($secili_profil); ?></option><?php endif; ?>
                                    <?php foreach($kongre_profilleri as $kng): ?><option value="<?php echo htmlspecialchars($kng); ?>"><?php echo htmlspecialchars($kng); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600 mb-0.5">Son Check-in Tarihi</label>
                                    <input type="date" name="noshow_tarih" required value="<?php echo htmlspecialchars($ayarlar['noshow'][$secili_profil]['tarih'] ?? ''); ?>" class="w-full p-1 border rounded bg-white font-mono">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600 mb-0.5">Son Giriş Saati</label>
                                    <input type="time" name="noshow_saat" required value="<?php echo htmlspecialchars($ayarlar['noshow'][$secili_profil]['saat'] ?? '12:00'); ?>" class="w-full p-1 border rounded bg-white font-mono">
                                </div>
                            </div>
                            <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white text-[11px] font-bold py-1.5 rounded shadow-sm">
                                💾 No-Show Zaman Sınırını Kaydet
                            </button>
                        </div>
                    </form>
                </div>

                <div class="bg-orange-50 p-4 rounded-lg shadow-md border border-orange-300">
                    <h3 class="text-xs font-bold text-orange-900 mb-2">🍽️ Global Gala Yönetimi & Kontenjanı</h3>
                    <form method="POST">
                        <input type="hidden" name="yemek_kontenjan_kaydet" value="1">
                        <div class="space-y-2">
                            <div>
                                <label class="block text-[10px] font-bold text-gray-600">Hedef Kongre</label>
                                <select name="yemek_target_kongre" required class="w-full p-1 border text-xs bg-white font-bold"><option value="<?php echo $secili_profil; ?>"><?php echo $secili_profil; ?></option></select>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600">Gala Tarihi</label>
                                    <input type="date" name="gala_tarihi_global" required value="<?php echo htmlspecialchars($global_gala_tarih); ?>" class="w-full p-1 border text-xs font-mono bg-white">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600">Gala Saati</label>
                                    <input type="time" name="gala_saati_global" required value="<?php echo htmlspecialchars($global_gala_saat); ?>" class="w-full p-1 border text-xs font-mono bg-white">
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold text-gray-600">Kontenjan Limiti (Kişi)</label>
                                <input type="number" name="yemek_limiti" value="<?php echo (int)$global_gala_limit; ?>" class="w-full p-1 border text-xs font-mono bg-white">
                            </div>
                            <button type="submit" class="w-full bg-orange-600 hover:bg-orange-700 font-bold text-white text-xs py-1.5 rounded transition-colors shadow-sm">
                                💾 Global Gala Ayarlarını Kaydet
                            </button>
                        </div>
                    </form>
                </div>

                <div class="bg-purple-50 p-4 rounded-lg shadow-md border border-purple-300">
                    <h3 class="text-xs font-bold text-purple-900 mb-1.5">🛏️ Oda Tipleri Kontenjan Havuzu</h3>
                    <form method="POST" class="flex gap-1 mb-3 shadow-inner bg-white/50 p-1 rounded border">
                        <input type="hidden" name="oda_tipi_ekle" value="1">
                        <input type="text" name="yeni_oda_adi" placeholder="Örn: Deluxe Single" required class="flex-1 p-1 border text-xs rounded bg-white">
                        <input type="number" name="yeni_kontenjan" placeholder="Lmt" class="w-12 p-1 border text-xs text-center rounded bg-white font-mono">
                        <button class="bg-purple-700 hover:bg-purple-800 text-white text-xs px-2.5 rounded font-bold">+</button>
                    </form>
                    <form method="POST" class="mt-2 border-t border-purple-200 pt-2 space-y-1">
                        <input type="hidden" name="kontenjan_guncelle" value="1">
                        <div class="max-h-40 overflow-y-auto space-y-1 pr-0.5">
                            <?php foreach ($oda_tipleri as $o): ?>
                                <div class="flex justify-between items-center bg-white p-1 rounded border border-purple-100 text-[11px] gap-1 shadow-sm">
                                    <span class="truncate font-bold text-gray-700 flex-1 pl-1">⭐ <?php echo htmlspecialchars($o['ad']); ?></span>
                                    <input type="number" name="kontenjanlar[<?php echo $o['id']; ?>]" value="<?php echo (int)($o['kontenjan'] ?? 0); ?>" class="w-12 p-0.5 border text-center font-mono rounded bg-gray-50 font-bold text-purple-900">
                                    <a href="kayit_konaklama.php?oda_sil=<?php echo $o['id']; ?>" onclick="return confirm('Bu oda tipini ve tüm kontenjan limitini silmek istediğinize emin misiniz?')" class="text-red-500 font-bold px-1 hover:text-red-700 transition-colors">❌</a>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if(!empty($oda_tipleri)): ?>
                            <button type="submit" class="w-full bg-purple-700 hover:bg-purple-800 text-white text-[11px] font-bold py-1.5 rounded shadow-sm mt-2">
                                💾 Tüm Oda Kontenjanlarını Güncelle
                            </button>
                        <?php endif; ?>
                    </form>
                </div>

            </div>

            <div class="bg-white p-4 rounded-lg shadow-md border lg:col-span-2 overflow-hidden">
                <h2 class="text-sm font-bold mb-4 border-b pb-2 text-gray-700">📋 Kayıtlı Katılımcı Havuzu (<?php echo htmlspecialchars($secili_profil); ?>)</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead>
                            <tr class="bg-gray-100 border-b text-gray-600 font-bold">
                                <th class="p-3">Katılımcı / Kongre</th>
                                <th class="p-3">Konaklama Detayı</th>
                                <th class="p-3 bg-orange-50/50">Yemek Detayı</th>
                                <th class="p-3 font-mono">Finansal Raporlama</th>
                                <th class="p-3 text-center">İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach(array_reverse($filtrelenmis_havuz) as $k): 
                                $h_kalan = (float)($k['toplam_fiyat']??0) - (float)($k['odenen']??0);
                                $y_kalan = (float)($k['yemek_tutari']??0) - (float)($k['yemek_odenen']??0);
                                
                                $sure_doldu_mu = false;
                                if (($k['yemek_durumu'] ?? '') === 'Haber Bekleniyor' && !empty($k['yemek_hatirlatma_tarihi'])) {
                                    $bugun_ts = strtotime(date('Y-m-d'));
                                    $hatirlatma_ts = strtotime($k['yemek_hatirlatma_tarihi']);
                                    if ($bugun_ts >= $hatirlatma_ts) { $sure_doldu_mu = true; }
                                }
                            ?>
                            <tr class="border-b hover:bg-gray-50 <?php echo $sure_doldu_mu ? 'bg-red-50/50 hover:bg-red-50' : ''; ?>">
                                <td class="p-3">
                                    <strong class="text-gray-800 text-sm"><?php echo htmlspecialchars($k['ad_soyad'] ?? ''); ?></strong><br>
                                    <span class="text-[11px] bg-purple-100 text-purple-800 font-bold px-1 rounded">🏛️ <?php echo htmlspecialchars($k['kongre'] ?? 'Belirtilmedi'); ?></span>
                                </td>
                                <td class="p-3">
                                    <?php echo (($k['konaklama_durumu']??'')=='Var') ? '🏨 Var ('.htmlspecialchars($k['oda_tipi']??'').')' : '<span class="text-gray-400">Yok</span>'; ?>
                                </td>
                                <td class="p-3 bg-orange-50/30 space-y-1">
                                    <?php 
                                    if (($k['yemek_durumu']??'Yok') == 'Var') {
                                        echo '<span class="bg-green-100 text-green-800 text-[10px] font-bold px-1.5 py-0.5 rounded block w-max">🍽️ Kayıtlı (Ödedi)</span>';
                                    } elseif (($k['yemek_durumu']??'Yok') == 'Haber Bekleniyor') {
                                        echo '<span class="bg-amber-100 text-amber-800 text-[10px] font-bold px-1.5 py-0.5 rounded block w-max animate-pulse">⏳ Haber Bekleniyor</span>';
                                        if(!empty($k['yemek_hatirlatma_tarihi'])) {
                                            $formatted_date = date('d.m.Y', strtotime($k['yemek_hatirlatma_tarihi']));
                                            echo '<div class="text-[10px] text-purple-900 font-semibold">⏰ Son Karar: '.$formatted_date.' ('.htmlspecialchars($k['yemek_hatirlatma_saat']??'12:00').')</div>';
                                        }
                                        if($sure_doldu_mu) {
                                            echo '<span class="bg-red-600 text-white font-bold text-[9px] px-1 py-0.5 rounded block w-max animate-bounce shadow">⚠️ SÜRESİ DOLDU - ARANMALI!</span>';
                                        }
                                    } else {
                                        echo '<span class="text-gray-400">Yok</span>';
                                    }
                                    ?>
                                </td>
                                <td class="p-3 font-mono text-[10px] space-y-0.5">
                                    <div class="text-blue-900">Otel Kalan: <strong><?php echo number_format($h_kalan, 2, ',', '.'); ?></strong></div>
                                    <div class="text-orange-900">Yemek Kalan: <strong><?php echo number_format($y_kalan, 2, ',', '.'); ?></strong></div>
                                </td>
                                <td class="p-3 text-center">
                                    <a href="kayit_konaklama.php?duzenle=<?php echo $k['id']; ?>" class="bg-amber-500 text-white px-2 py-0.5 rounded font-semibold hover:bg-amber-600">Düzenle</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <footer class="w-full text-center py-4 border-t bg-white text-xs text-gray-400 mt-auto">
        Sistem Versiyonu: <strong class="text-blue-500"><?php echo SYS_VERSION; ?></strong>
    </footer>
</body>
</html>