<?php
require 'db.php';
oturumKontrol();

define('SYS_VERSION', '1.7.1 - Ozel Fiyat & Ek Bilgi & Transfer Not');

function yemekKontenjanLimitiniGetir($ayar) {
    return is_array($ayar) ? (int)($ayar['limit'] ?? 0) : (int)$ayar;
}

// 🚀 CANLI AJAX SORGUSU
if (isset($_GET['ajax_kontrol'])) {
    $katilimcilar = verileriGetir();
    $ayarlar = ayarlariGetir();
    $simdi = time();
    $degisti = false;

    foreach ($katilimcilar as $key => $k) {
        $k_kongre = trim($k['kongre'] ?? 'Belirtilmedi');
        $k_tarih = $ayarlar['noshow'][$k_kongre]['tarih'] ?? '';
        $k_saat = $ayarlar['noshow'][$k_kongre]['saat'] ?? '';
        
        if (!empty($k_tarih)) {
            $limit_timestamp = strtotime($k_tarih . ' ' . $k_saat);
            $durum = $k['durum'] ?? 'Bekleniyor';
            $konaklama = $k['konaklama_durumu'] ?? 'Yok';
            
            if ($konaklama === 'Var') {
                if ($durum === 'Bekleniyor' && $simdi >= $limit_timestamp) {
                    $katilimcilar[$key]['durum'] = 'No-Show';
                    $degisti = true;
                } 
                elseif ($durum === 'No-Show' && $simdi < $limit_timestamp) {
                    $katilimcilar[$key]['durum'] = 'Bekleniyor';
                    $degisti = true;
                }
            }
        }
    }
    if ($degisti) verileriKaydet($katilimcilar);
    echo json_encode(["status" => "ok", "refresh_needed" => $degisti]);
    exit;
}

$katilimcilar = verileriGetir();
$ayarlar = ayarlariGetir();
$oda_tipleri = odaTipleriniGetir();
$simdi = time();

// 🛡️ GÜVENLİK KALKANI: Eğer veri dizisi boş veya hatalı gelirse sayfanın çökmesini engeller
if (!is_array($katilimcilar)) { $katilimcilar = []; }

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

// SAYFA YÜKLENİRKEN NO-SHOW KONTROLÜ
$degisti = false;
foreach ($katilimcilar as $key => $k) {
    $k_kongre = trim($k['kongre'] ?? 'Belirtilmedi');
    $k_tarih = $ayarlar['noshow'][$k_kongre]['tarih'] ?? '';
    $k_saat = $ayarlar['noshow'][$k_kongre]['saat'] ?? '';
    
    if (!empty($k_tarih)) {
        $limit_timestamp = strtotime($k_tarih . ' ' . $k_saat);
        $durum = $k['durum'] ?? 'Bekleniyor';
        $konaklama = $k['konaklama_durumu'] ?? 'Yok';
        
        if ($konaklama === 'Var') {
            if ($durum === 'Bekleniyor' && $simdi >= $limit_timestamp) {
                $katilimcilar[$key]['durum'] = 'No-Show';
                $degisti = true;
            } elseif ($durum === 'No-Show' && $simdi < $limit_timestamp) {
                $katilimcilar[$key]['durum'] = 'Bekleniyor';
                $degisti = true;
            }
        }
    }
}
if ($degisti) verileriKaydet($katilimcilar);

// RESEPSİYON MANUEL AKSİYONLARI
if (isset($_GET['islem']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $islem = $_GET['islem'];
    foreach ($katilimcilar as $key => $k) {
        if ((int)$k['id'] === $id) {
            if ($islem == 'checkin') { $katilimcilar[$key]['durum'] = 'Giriş Yaptı'; $katilimcilar[$key]['giris_tarihi'] = date('Y-m-d H:i:s'); $katilimcilar[$key]['cikis_tarihi'] = null; }
            if ($islem == 'checkout') { $katilimcilar[$key]['durum'] = 'Çıkış Yaptı'; $katilimcilar[$key]['cikis_tarihi'] = date('Y-m-d H:i:s'); }
            if ($islem == 'iptal') { $katilimcilar[$key]['durum'] = 'Bekleniyor'; $katilimcilar[$key]['giris_tarihi'] = null; $katilimcilar[$key]['cikis_tarihi'] = null; }
            break;
        }
    }
    verileriKaydet($katilimcilar);
    header("Location: index.php");
    exit;
}

// 🎯 KONGRE PROFILINE GÖRE VERI FILTRELEME
$filtrelenmis_katilimcilar = [];
foreach ($katilimcilar as $k) {
    $k_kongre = trim($k['kongre'] ?? 'Belirtilmedi');
    if ($secili_profil === 'Tümü') {
        $filtrelenmis_katilimcilar[] = $k;
    } else {
        $kongre_eslesme = ($k_kongre === $secili_profil);
        $ozel_arama_eslesme = (stripos($k['ad_soyad'] ?? '', $secili_profil) !== false || stripos($k_kongre, $secili_profil) !== false);
        
        if ($kongre_eslesme || $ozel_arama_eslesme) { $filtrelenmis_katilimcilar[] = $k; }
    }
}

// Profil Bazlı Ana Sayaçlar, Otel Finansalları ve Yemek Finansalları
$sayilar = ['Bekleniyor' => 0, 'Giriş Yaptı' => 0, 'Çıkış Yaptı' => 0, 'No-Show' => 0];

$hotel_fiyat_sum = 0;
$hotel_odenen_sum = 0;

$yemek_tutari_sum = 0;
$yemek_odenen_sum = 0;
$yemek_katilimci_sayisi = 0;

foreach ($filtrelenmis_katilimcilar as $k) {
    $d = $k['durum'] ?? 'Bekleniyor';
    if (isset($sayilar[$d])) $sayilar[$d]++;
    
    // 🛏️ Otel Finansal Akümülasyonu
    $hotel_fiyat_sum += (float)($k['toplam_fiyat'] ?? 0);
    $hotel_odenen_sum += (float)($k['odenen'] ?? 0);
    
    // 🍽️ Yemek Finansal Akümülasyonu
    if (isset($k['yemek_durumu']) && $k['yemek_durumu'] === 'Var') {
        $yemek_katilimci_sayisi++;
        $yemek_tutari_sum += (float)($k['yemek_tutari'] ?? 0);
        $yemek_odenen_sum += (float)($k['yemek_odenen'] ?? 0);
    }
}
$hotel_kalan_sum = $hotel_fiyat_sum - $hotel_odenen_sum;
$yemek_kalan_sum = $yemek_tutari_sum - $yemek_odenen_sum;

// Yemek Kontenjan Verisi
$yemek_kontenjan_limiti = yemekKontenjanLimitiniGetir($ayarlar['yemek_kontenjan'][$secili_profil] ?? 0);
if ($secili_profil === 'Tümü') {
    $yemek_kontenjan_limiti = 0;
    foreach ($ayarlar['yemek_kontenjan'] ?? [] as $kont) { $yemek_kontenjan_limiti += yemekKontenjanLimitiniGetir($kont); }
}
$yemek_kalan_kontenjan = $yemek_kontenjan_limiti - $yemek_katilimci_sayisi;
$yemek_doluluk_yuzde = $yemek_kontenjan_limiti > 0 ? min(100, round(($yemek_katilimci_sayisi / $yemek_kontenjan_limiti) * 100)) : 0;

$gosterim_listesi = array_reverse($filtrelenmis_katilimcilar);

$aktif_p_tarih = $ayarlar['noshow'][$secili_profil]['tarih'] ?? '';
$aktif_p_saat = $ayarlar['noshow'][$secili_profil]['saat'] ?? '';
$gosterilecek_limit = !empty($aktif_p_tarih) ? date('d.m.Y', strtotime($aktif_p_tarih)) . ' ' . $aktif_p_saat : 'Tanımlanmadı';
if ($secili_profil === 'Tümü') { $gosterilecek_limit = "Her kongrenin kendi ayarı uygulanır"; }
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Canlı Resepsiyon Masası</title>
    <script src="https://cdn.tailwindcss.com?v=1.6.6"></script>
    <script>
        function canlıSaat() {
            const simdi = new Date();
            const gun = String(simdi.getDate()).padStart(2, '0');
            const ay = String(simdi.getMonth() + 1).padStart(2, '0');
            const yil = simdi.getFullYear();
            const saat = String(simdi.getHours()).padStart(2, '0');
            const dakika = String(simdi.getMinutes()).padStart(2, '0');
            const saniye = String(simdi.getSeconds()).padStart(2, '0');
            const clockEl = document.getElementById('live_clock');
            if(clockEl) clockEl.innerText = `${gun}.${ay}.${yil} - ${saat}:${dakika}:${saniye}`;
        }
        function noshowArkaplanKontrol() {
            fetch('index.php?ajax_kontrol=1')
                .then(response => response.json())
                .then(data => { if (data.refresh_needed === true) window.location.reload(); });
        }
        setInterval(canlıSaat, 1000);
        setInterval(noshowArkaplanKontrol, 10000);
        window.onload = canlıSaat;
    </script>
</head>
<body class="bg-gray-100 p-8 flex flex-col min-h-screen">
    <div class="max-w-7xl mx-auto flex-1 w-full">
        
        <div class="flex justify-between items-center mb-6 bg-white p-4 rounded-xl shadow-sm border">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">🎯 Canlı Giriş Resepsiyon Masası</h1>
                <p class="text-gray-500 text-xs">Bu Profilin No-Show Sınırı: <strong class="text-amber-700 bg-amber-50 px-2 py-0.5 rounded border border-amber-200"><?php echo $gosterilecek_limit; ?></strong></p>
            </div>
            <div class="text-right">
                <div id="live_clock" class="text-lg font-mono font-bold bg-gray-900 text-green-400 px-4 py-1.5 rounded-lg shadow-inner mb-1">00.00.0000 - 00:00:00</div>
                    <div class="text-xs text-gray-600 flex gap-2">
                        <a href="kongre_ayarlar.php" class="text-indigo-600 hover:underline font-bold">Kongre Ayarlar</a>
                        <a href="kayit_konaklama.php" class="text-blue-600 hover:underline font-bold">Kayıt/Kontenjan/Finans</a>
                        <a href="logout.php" class="text-red-600 hover:underline">Çıkış</a>
                    </div>
            </div>
        </div>

        <div class="bg-white p-4 rounded-xl shadow-sm border mb-6 flex flex-wrap justify-between items-center gap-4">
            <form method="GET" class="flex flex-wrap items-center gap-3 text-xs w-full sm:w-auto">
                <span class="font-bold text-gray-700 bg-blue-50 text-blue-800 px-3 py-2 rounded-lg border border-blue-200">🏛️ Aktif Kongre Profili:</span>
                <select name="profil" onchange="this.form.submit()" class="bg-white border border-gray-300 p-2 rounded-lg text-gray-700 font-bold shadow-inner">
                    <option value="Tümü" <?php echo $secili_profil === 'Tümü' ? 'selected' : ''; ?>>🌍 Tüm Kongreler (Genel Görünüm)</option>
                    <?php foreach($kongre_profilleri as $kongre): ?>
                        <option value="<?php echo htmlspecialchars($kongre); ?>" <?php echo $secili_profil === $kongre ? 'selected' : ''; ?>>🔹 <?php echo htmlspecialchars($kongre); ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="flex items-center gap-1 border rounded-lg bg-gray-50 p-1">
                    <input type="text" name="profil_ozel" placeholder="Kongre adına göre profil aç..." class="p-1 text-xs border rounded bg-white text-gray-700 w-52">
                    <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white font-bold px-3 py-1 rounded">Profili Aç</button>
                </div>
            </form>
            <div class="text-xs font-semibold text-gray-500">
                Şu Anki Çalışma Alanı: <span class="text-blue-600 font-bold bg-blue-100 px-2 py-1 rounded border border-blue-300">"<?php echo htmlspecialchars($secili_profil); ?>"</span>
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
            <div class="bg-yellow-500 text-white p-2.5 rounded-lg shadow font-bold text-xs">⏳ Bekleyen: <?php echo $sayilar['Bekleniyor']; ?> Kişi</div>
            <div class="bg-green-600 text-white p-2.5 rounded-lg shadow font-bold text-xs">🔑 İçeride (Check-in): <?php echo $sayilar['Giriş Yaptı']; ?> Kişi</div>
            <div class="bg-amber-600 text-white p-2.5 rounded-lg shadow font-bold text-xs">🚪 Ayrılan (Check-out): <?php echo $sayilar['Çıkış Yaptı']; ?> Kişi</div>
            <div class="bg-red-600 text-white p-2.5 rounded-lg shadow font-bold text-xs">💤 No-Show: <?php echo $sayilar['No-Show']; ?> Kişi</div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
            <div class="bg-white p-4 rounded-xl shadow-sm border border-blue-200">
                <span class="text-xs font-bold text-blue-800 uppercase tracking-wider block mb-3">🏨 Otel & Konaklama Finans Özetleri</span>
                <div class="grid grid-cols-3 gap-2">
                    <div class="bg-blue-50 p-2.5 rounded-lg border border-blue-100">
                        <span class="text-[9px] font-bold text-blue-500 block uppercase">Toplam Ciro</span>
                        <span class="text-sm font-mono font-bold text-blue-900"><?php echo number_format($hotel_fiyat_sum, 2, ',', '.'); ?></span>
                    </div>
                    <div class="bg-emerald-50 p-2.5 rounded-lg border border-emerald-100">
                        <span class="text-[9px] font-bold text-emerald-500 block uppercase">Tahsil Edilen</span>
                        <span class="text-sm font-mono font-bold text-emerald-900"><?php echo number_format($hotel_odenen_sum, 2, ',', '.'); ?></span>
                    </div>
                    <div class="bg-purple-50 p-2.5 rounded-lg border border-purple-100">
                        <span class="text-[9px] font-bold text-purple-500 block uppercase">Kalan Alacak</span>
                        <span class="text-sm font-mono font-bold text-purple-900"><?php echo number_format($hotel_kalan_sum, 2, ',', '.'); ?></span>
                    </div>
                </div>
            </div>

            <div class="bg-white p-4 rounded-xl shadow-sm border border-orange-200">
                <div class="flex justify-between items-center mb-3">
                    <span class="text-xs font-bold text-orange-800 uppercase tracking-wider block">🍽️ Yemek Organizasyon Finans Özetleri</span>
                    <span class="text-[10px] bg-orange-100 text-orange-800 font-bold px-2 py-0.5 rounded border border-orange-200">Kayıtlı: <?php echo $yemek_katilimci_sayisi; ?> Kişi</span>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <div class="bg-orange-50 p-2.5 rounded-lg border border-orange-100">
                        <span class="text-[9px] font-bold text-orange-600 block uppercase">Yemek Toplam</span>
                        <span class="text-sm font-mono font-bold text-orange-900"><?php echo number_format($yemek_tutari_sum, 2, ',', '.'); ?></span>
                    </div>
                    <div class="bg-amber-50 p-2.5 rounded-lg border border-amber-100">
                        <span class="text-[9px] font-bold text-amber-600 block uppercase">Yemek Tahsilat</span>
                        <span class="text-sm font-mono font-bold text-orange-900"><?php echo number_format($yemek_odenen_sum, 2, ',', '.'); ?></span>
                    </div>
                    <div class="bg-red-50 p-2.5 rounded-lg border border-red-100">
                        <span class="text-[9px] font-bold text-red-500 block uppercase">Yemek Kalan</span>
                        <span class="text-sm font-mono font-bold text-red-900"><?php echo number_format($yemek_kalan_sum, 2, ',', '.'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <div class="bg-white p-4 rounded-xl shadow-sm border border-orange-300 bg-gradient-to-b from-white to-orange-50/30 flex flex-col justify-between">
                <div>
                    <div class="flex justify-between items-start mb-1">
                        <h4 class="font-bold text-orange-900 text-sm">🍽️ Yemek Organizasyonu Kontenjanı</h4>
                        <span class="text-xs font-mono px-2 py-0.5 rounded font-bold <?php echo $yemek_kalan_kontenjan <= 5 ? 'bg-red-100 text-red-700 border border-red-200' : 'bg-green-100 text-green-700 border border-green-200'; ?>">
                            Boş Yer: <?php echo $yemek_kalan_kontenjan; ?>
                        </span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2.5 mb-2 overflow-hidden border">
                        <div class="h-2.5 rounded-full bg-orange-600" style="width: <?php echo $yemek_doluluk_yuzde; ?>%"></div>
                    </div>
                </div>
                <div class="text-[10px] text-right font-bold text-orange-800 bg-orange-100/50 p-1 rounded">Doluluk: %<?php echo $yemek_doluluk_yuzde; ?></div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-purple-200 overflow-hidden lg:col-span-2">
                <div class="bg-purple-800 text-white px-4 py-2 font-bold text-xs">🛏️ Oda Tipi Dağılım Raporu</div>
                <div class="p-3 grid grid-cols-1 md:grid-cols-2 gap-3 max-h-40 overflow-y-auto">
                    <?php
                    $seciliKongreAyar = $ayarlar['kongreler'][$secili_profil] ?? [];
                    $odaKontenjan = $seciliKongreAyar['oda_tipleri_kontenjan'] ?? [];
                    // Aktif (checked-in & bekleyen) katilimcilar icin oda tipi dagilimi
                    $odaTipiAktifSayim = [];
                    $odaTipiKapasite = [];
                    foreach ($filtrelenmis_katilimcilar as $k) {
                        $drm = $k['durum'] ?? 'Bekleniyor';
                        if ($drm === 'Cikis Yapti' || $drm === 'No-Show') continue;
                        $oAdi = trim($k['oda_tipi'] ?? '');
                        if (empty($oAdi)) continue;
                        if (!isset($odaTipiAktifSayim[$oAdi])) $odaTipiAktifSayim[$oAdi] = 0;
                        $odaTipiAktifSayim[$oAdi]++;
                    }
                    $gosterilenOdaTipleri = [];
                    foreach ($oda_tipleri as $oda):
                        $oda_adi = $oda['ad'];
                        $gosterilenOdaTipleri[] = $oda_adi;
                        $kontVeri = $odaKontenjan[$oda_adi] ?? [];
                        $kisiSay = max(1, (int)(is_array($kontVeri) ? ($kontVeri['kisi'] ?? 1) : 1));
                        $kontToplam = 0;
                        if (is_array($kontVeri) && isset($kontVeri['kontenjanlar'])) {
                            foreach ($kontVeri['kontenjanlar'] as $hKont) $kontToplam += (int)$hKont;
                        }
                        $aktifKisi = $odaTipiAktifSayim[$oda_adi] ?? 0;
                        if ($kontToplam > 0) {
                            $doluOda = ceil($aktifKisi / $kisiSay);
                            $kalanOda = $kontToplam - $doluOda;
                        } else {
                            $doluOda = ceil($aktifKisi / $kisiSay);
                            $kalanOda = max(0, $kontToplam - $doluOda);
                        }
                    ?>
                        <div class="bg-white p-2 rounded border border-purple-100 flex justify-between items-center text-xs">
                            <span class="font-bold text-gray-700 truncate w-32">⭐ <?php echo htmlspecialchars($oda_adi); ?></span>
                            <span class="text-gray-500">Aktif: <strong><?php echo $aktifKisi; ?></strong> / Kalan Oda: <strong class="<?php echo $kalanOda <= 1 ? 'text-red-600':'text-green-600'; ?>"><?php echo $kalanOda; ?></strong></span>
                        </div>
                    <?php endforeach;
                    // ayarlar.json'daki oda_tipleri_kontenjan'dan global odalar.json'da olmayan tipleri de goster
                    foreach ($odaKontenjan as $oAdi => $oData):
                        if (in_array($oAdi, $gosterilenOdaTipleri)) continue;
                        $kisiSay = max(1, (int)(is_array($oData) ? ($oData['kisi'] ?? 1) : 1));
                        $kontToplam = 0;
                        if (is_array($oData) && isset($oData['kontenjanlar'])) {
                            foreach ($oData['kontenjanlar'] as $hKont) $kontToplam += (int)$hKont;
                        }
                        $aktifKisi = $odaTipiAktifSayim[$oAdi] ?? 0;
                        $doluOda = $kontToplam > 0 ? ceil($aktifKisi / $kisiSay) : 0;
                        $kalanOda = max(0, $kontToplam - $doluOda);
                    ?>
                        <div class="bg-white p-2 rounded border border-purple-100 flex justify-between items-center text-xs">
                            <span class="font-bold text-gray-700 truncate w-32">⭐ <?php echo htmlspecialchars($oAdi); ?></span>
                            <span class="text-gray-500">Aktif: <strong><?php echo $aktifKisi; ?></strong> / Kalan Oda: <strong class="<?php echo $kalanOda <= 1 ? 'text-red-600':'text-green-600'; ?>"><?php echo $kalanOda; ?></strong></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-lg shadow overflow-hidden mb-8 border">
            <div class="bg-gray-800 text-white px-4 py-2.5 font-bold text-sm">📋 Aktif Katılımcı Takip Listesi (Giriş Bekleyenler & İçeridekiler)</div>
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-gray-100 border-b font-bold text-gray-700">
                        <th class="p-4">Katılımcı / Kongre</th>
                        <th class="p-4">Otel Konaklama Detayı</th>
                        <th class="p-4 bg-orange-50/50">🍽️ Yemek Organizasyonu</th>
                        <th class="p-4">Mali Durumlar (Bağımsız)</th>
                        <th class="p-4 text-center">Aksiyon</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $aktif_var = false;
                    foreach ($gosterim_listesi as $k): 
                        if(isset($k['durum']) && $k['durum'] == 'No-Show') continue; 
                        $aktif_var = true;

                        $hotel_fiyat = (float)($k['toplam_fiyat'] ?? 0); $hotel_odenen = (float)($k['odenen'] ?? 0); $hotel_kalan = $hotel_fiyat - $hotel_odenen;
                        $y_tutari = (float)($k['yemek_tutari'] ?? 0); $y_odenen = (float)($k['yemek_odenen'] ?? 0); $y_kalan = $y_tutari - $y_odenen;

                        // ⏰ GALA YEMEĞİ SÜRESİ DOLDU MU KONTROL MOTORU
                        $gala_sure_doldu = false;
                        if (($k['yemek_durumu'] ?? '') === 'Haber Bekleniyor' && !empty($k['yemek_hatirlatma_tarihi'])) {
                            $bugun_ts = strtotime(date('Y-m-d'));
                            $hatirlatma_ts = strtotime($k['yemek_hatirlatma_tarihi']);
                            if ($bugun_ts >= $hatirlatma_ts) { $gala_sure_doldu = true; }
                        }
                        
                        // Alarm varsa satırın rengini hafif kırmızımsı yapalım
                        $row_color = $gala_sure_doldu ? 'bg-red-50/80 hover:bg-red-100/70' : 'hover:bg-gray-50';
                    ?>
                        <tr class="border-b <?php echo $row_color; ?>">
                            <td class="p-4">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <div class="font-bold text-gray-800 text-sm"><?php echo htmlspecialchars($k['ad_soyad'] ?? ''); ?></div>
                                    
                                    <?php if ($gala_sure_doldu): ?>
                                        <span class="bg-red-600 text-white font-bold text-[9px] px-1.5 py-0.5 rounded shadow animate-bounce">
                                            ⚠️ SÜRESİ DOLDU - ARANMALI!
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <span class="inline-block mt-1 bg-purple-100 text-purple-800 font-bold px-1.5 py-0.5 rounded text-[10px]">🏛️ <?php echo htmlspecialchars($k['kongre'] ?? 'Belirtilmedi'); ?></span>
                                <span class="inline-block ml-1 text-[10px] font-bold px-1 py-0.5 rounded <?php echo $k['durum']=='Giriş Yaptı'?'bg-green-100 text-green-800':'bg-yellow-100 text-yellow-800'; ?>"><?php echo $k['durum'] ?? 'Bekleniyor'; ?></span>
                                <?php if (!empty($k['kayit_turu'])): ?>
                                    <br><span class="text-indigo-600 text-[10px] font-semibold">📋 <?php echo htmlspecialchars($k['kayit_turu']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($k['transfer_arac'])): ?>
                                    <br><span class="text-teal-600 text-[10px] font-semibold">🚐 <?php echo htmlspecialchars($k['transfer_arac']); ?> (<?php echo number_format((float)($k['transfer_ucreti'] ?? 0), 2, ',', '.'); ?> ₺)</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-4">
                                <?php if (isset($k['konaklama_durumu']) && $k['konaklama_durumu'] == 'Var'): ?>
                                    <span class="text-blue-700 font-bold">🏨 <?php echo htmlspecialchars($k['otel_adi'] ?? ''); ?> (<?php echo htmlspecialchars($k['oda_tipi'] ?? 'Belirtilmedi'); ?>)</span>
                                    <?php if (!empty($k['check_in_tarihi']) || !empty($k['check_out_tarihi'])): ?>
                                        <span class="text-gray-500 text-[10px] block mt-1">📅 <?php echo !empty($k['check_in_tarihi']) ? date('d.m.Y', strtotime($k['check_in_tarihi'])) : '-'; ?> → <?php echo !empty($k['check_out_tarihi']) ? date('d.m.Y', strtotime($k['check_out_tarihi'])) : '-'; ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-gray-400 italic">Konaklama Yok</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-4 bg-orange-50/30">
                                <?php if (isset($k['yemek_durumu']) && $k['yemek_durumu'] == 'Var'): ?>
                                    <span class="text-orange-700 font-bold block">🍽️ Kayıtlı</span>
                                    <span class="text-gray-500 text-[10px] block">📅 <?php echo htmlspecialchars($k['yemek_tarihi'] ?? ''); ?> - <?php echo htmlspecialchars($k['yemek_saat'] ?? ''); ?></span>
                                <?php elseif (isset($k['yemek_durumu']) && $k['yemek_durumu'] == 'Haber Bekleniyor'): ?>
                                    <span class="text-amber-700 font-bold block">⏳ Haber Bekleniyor</span>
                                    <?php if(!empty($k['yemek_hatirlatma_tarihi'])): ?>
                                        <span class="text-purple-900 font-bold text-[10px] block">⏰ Limit: <?php echo date('d.m.Y', strtotime($k['yemek_hatirlatma_tarihi'])); ?></span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-gray-400 italic">Yemek Kaydı Yok</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-4 font-mono text-[11px] space-y-1">
                                <div class="bg-blue-50/50 px-1 rounded border border-blue-100">🏨 Kalan: <strong class="<?php echo $hotel_kalan > 0 ? 'text-red-600' : 'text-gray-700'; ?>"><?php echo number_format($hotel_kalan, 2, ',', '.'); ?></strong></div>
                                <div class="bg-orange-50/50 px-1 rounded border border-orange-100">🍽️ Yemek Kalan: <strong class="<?php echo $y_kalan > 0 ? 'text-red-600' : 'text-gray-700'; ?>"><?php echo number_format($y_kalan, 2, ',', '.'); ?></strong></div>
                            </td>
                            <td class="p-4 text-center">
                                <?php if (($k['durum'] ?? 'Bekleniyor') == 'Bekleniyor'): ?>
                                    <a href="index.php?islem=checkin&id=<?php echo $k['id']; ?>" class="bg-green-600 text-white px-3 py-1 rounded font-bold text-xs hover:bg-green-700 shadow-sm">Check-in</a>
                                <?php elseif ($k['durum'] == 'Giriş Yaptı'): ?>
                                    <div class="flex justify-center gap-1 flex-wrap">
                                        <a href="index.php?islem=checkout&id=<?php echo $k['id']; ?>" onclick="return confirm('Bu katılımcı için check-out yapmak istediğinize emin misiniz?');" class="bg-amber-500 text-white px-3 py-1 rounded font-bold text-xs hover:bg-amber-600 shadow-sm">Check-out</a>
                                        <a href="print.php?id=<?php echo $k['id']; ?>" target="_blank" class="bg-blue-600 text-white px-3 py-1 rounded font-bold text-xs hover:bg-blue-700 shadow-sm">Yaka Kartı Bas</a>
                                    </div>
                                <?php elseif ($k['durum'] == 'Çıkış Yaptı'): ?>
                                    <a href="index.php?islem=checkin&id=<?php echo $k['id']; ?>" class="bg-green-600 text-white px-3 py-1 rounded font-bold text-xs hover:bg-green-700 shadow-sm">Tekrar Check-in</a>
                                <?php else: ?>
                                    <a href="index.php?islem=iptal&id=<?php echo $k['id']; ?>" class="bg-gray-500 text-white px-2 py-1 rounded font-bold text-xs hover:bg-gray-600">Sıfırla</a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if(!$aktif_var): ?>
                        <tr><td colspan="5" class="p-4 text-center text-gray-500">Aktif kayıt bulunmamaktadır.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-lg shadow overflow-hidden border border-red-200 mb-8">
            <div class="bg-red-800 text-white px-4 py-2.5 font-bold text-sm flex justify-between items-center">
                <span>💤 No-Show Durumuna Düşen Katılımcılar (Giriş Süresi Dolan Odalar)</span>
                <span class="text-xs bg-red-700 px-2 py-0.5 rounded font-mono font-bold"><?php echo $sayilar['No-Show']; ?> Kişi</span>
            </div>
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-red-50 border-b font-bold text-red-900">
                        <th class="p-4">Zaman Aşımına Uğrayan Katılımcı</th>
                        <th class="p-4">Rezerve Edilen Oda Detayı</th>
                        <th class="p-4">🍽️ Yemek Durumu</th>
                        <th class="p-4">Mali Durumlar</th>
                        <th class="p-4 text-center">Yönetim</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $noshow_var = false;
                    foreach ($gosterim_listesi as $k): 
                        if((trim($k['durum'] ?? '')) !== 'No-Show') continue;
                        $noshow_var = true;

                        $hotel_fiyat = (float)($k['toplam_fiyat'] ?? 0); $hotel_odenen = (float)($k['odenen'] ?? 0); $hotel_kalan = $hotel_fiyat - $hotel_odenen;
                        $y_tutari = (float)($k['yemek_tutari'] ?? 0); $y_odenen = (float)($k['yemek_odenen'] ?? 0); $y_kalan = $y_tutari - $y_odenen;

                        // No show tablosunda da gala kontrolü aktif olsun
                        $gala_sure_doldu_ns = false;
                        if (($k['yemek_durumu'] ?? '') === 'Haber Bekleniyor' && !empty($k['yemek_hatirlatma_tarihi'])) {
                            $bugun_ts = strtotime(date('Y-m-d'));
                            $hatirlatma_ts = strtotime($k['yemek_hatirlatma_tarihi']);
                            if ($bugun_ts >= $hatirlatma_ts) { $gala_sure_doldu_ns = true; }
                        }
                    ?>
                        <tr class="border-b bg-red-50/30 hover:bg-red-50">
                            <td class="p-4">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <div class="font-bold text-red-900 text-sm"><?php echo htmlspecialchars($k['ad_soyad'] ?? ''); ?></div>
                                    <?php if ($gala_sure_doldu_ns): ?>
                                        <span class="bg-red-600 text-white font-bold text-[9px] px-1.5 py-0.5 rounded shadow animate-bounce">
                                            ⚠️ ARANMALI!
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <span class="inline-block mt-1 bg-red-100 text-red-800 font-bold px-1.5 py-0.5 rounded text-[10px]">🏛️ <?php echo htmlspecialchars($k['kongre'] ?? 'Belirtilmedi'); ?></span>
                                <?php if (!empty($k['kayit_turu'])): ?>
                                    <span class="text-indigo-600 text-[10px] block mt-1">📋 <?php echo htmlspecialchars($k['kayit_turu']); ?></span>
                                <?php endif; ?>
                                <?php if (!empty($k['transfer_arac'])): ?>
                                    <span class="text-teal-600 text-[10px] block mt-1">🚐 <?php echo htmlspecialchars($k['transfer_arac']); ?> (<?php echo number_format((float)($k['transfer_ucreti'] ?? 0), 2, ',', '.'); ?> ₺)</span>
                                <?php endif; ?>
                            </td>
                            <td class="p-4 text-gray-700">
                                <span class="font-bold text-blue-800">🏨 <?php echo htmlspecialchars($k['otel_adi'] ?? ''); ?></span> (<?php echo htmlspecialchars($k['oda_tipi'] ?? ''); ?>)
                            </td>
                            <td class="p-4">
                                <?php 
                                if(isset($k['yemek_durumu']) && $k['yemek_durumu'] === 'Var') {
                                    echo '🎯 Gala Kaydı Var';
                                } elseif (isset($k['yemek_durumu']) && $k['yemek_durumu'] === 'Haber Bekleniyor') {
                                    echo '⏳ Haber Bekleniyor';
                                } else {
                                    echo '<span class="text-gray-400">Yok</span>';
                                }
                                ?>
                            </td>
                            <td class="p-4 font-mono text-[11px]">
                                <span class="text-red-700 block">Otel Borç: <?php echo number_format($hotel_kalan, 2, ',', '.'); ?></span>
                                <span class="text-red-700 block">Yemek Borç: <?php echo number_format($y_kalan, 2, ',', '.'); ?></span>
                            </td>
                            <td class="p-4 text-center">
                                <div class="flex justify-center gap-1">
                                    <a href="index.php?islem=checkin&id=<?php echo $k['id']; ?>" class="bg-green-600 text-white px-2 py-1 rounded font-bold text-[11px] hover:bg-green-700 shadow-sm">Geç Giriş Al</a>
                                    <a href="index.php?islem=iptal&id=<?php echo $k['id']; ?>" class="bg-gray-600 text-white px-2 py-1 rounded font-bold text-[11px] hover:bg-gray-700 shadow-sm">Bekleyene Çek</a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if(!$noshow_var): ?>
                        <tr><td colspan="5" class="p-4 text-center text-gray-400 italic">Şu anda süresi dolup No-Show havuzuna düşen kimse bulunmuyor.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

    </div>
    <footer class="w-full text-center py-4 border-t bg-white text-xs text-gray-400 mt-auto">
        Sistem Versiyonu: <strong class="text-blue-500"><?php echo SYS_VERSION; ?></strong>
    </footer>
</body>
</html>
