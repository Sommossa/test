<?php
require 'db.php';
oturumKontrol();
define('SYS_VERSION', '1.7.1 - Otel-Kayıt Türü Eşleştirme');

$mesaj = "";
$tumAyarlar = getKongreAyarlari();
$kongrelerListesi = kongreAdlariniListele();
$seciliKongre = $_GET['kongre'] ?? $_POST['secili_kongre'] ?? '';
$kongre = $seciliKongre ? ($tumAyarlar['kongreler'][$seciliKongre] ?? []) : [];
$pb = $kongre['otel_finans']['para_birimi'] ?? 'TRY';
$pbSembol = $pb === 'TRY' ? '₺' : ($pb === 'EUR' ? '€' : '$');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $seciliKongre) {
    $k = &$tumAyarlar['kongreler'][$seciliKongre];
    $k['ad'] = $_POST['kongre_adi'] ?? $seciliKongre;
    $k['otel_adi'] = $_POST['otel_adi'] ?? '';
    $k['yan_oteller'] = [];
    if (isset($_POST['yan_otel_adi'])) {
        foreach ($_POST['yan_otel_adi'] as $i => $o) {
            $o = trim($o); if (!empty($o)) $k['yan_oteller'][] = ['ad' => $o, 'aciklama' => $_POST['yan_otel_aciklama'][$i] ?? ''];
        }
    }
    $k['otel_finans'] = [
        'para_birimi' => $_POST['para_birimi'] ?? 'TRY',
        'kdv_orani' => (int)($_POST['kdv_orani'] ?? 18),
        'odeme_vade_gun' => (int)($_POST['odeme_vade_gun'] ?? 30),
        'iptal_politikasi' => $_POST['iptal_politikasi'] ?? ''
    ];
    $k['kayit_turleri'] = [];
    if (isset($_POST['kayit_tur_adi'])) {
        foreach ($_POST['kayit_tur_adi'] as $i => $kt) {
            $kt = trim($kt); if (!empty($kt)) {
                $k['kayit_turleri'][] = [
                    'ad' => $kt,
                    'otel_adi' => $_POST['kayit_tur_otel'][$i] ?? '',
                    'oda_tipi' => $_POST['kayit_tur_oda'][$i] ?? '',
                    'erken_fiyat' => (float)($_POST['kayit_tur_erken_fiyat'][$i] ?? 0),
                    'standart_fiyat' => (float)($_POST['kayit_tur_standart_fiyat'][$i] ?? 0),
                    'gec_fiyat' => (float)($_POST['kayit_tur_gec_fiyat'][$i] ?? 0),
                    'baslangic' => $_POST['kayit_tur_baslangic'][$i] ?? '',
                    'bitis' => $_POST['kayit_tur_bitis'][$i] ?? ''
                ];
            }
        }
    }
    $k['oda_tipleri_kontenjan'] = [];
    $hotelColumns = $_POST['oda_hotel_columns'] ?? [];
    if (isset($_POST['oda_adi'])) {
        foreach ($_POST['oda_adi'] as $i => $adi) {
            $adi = trim($adi); if (!empty($adi)) {
                $kontenjanlar = [];
                foreach ($hotelColumns as $hidx => $hotel) {
                    $key = 'oda_kont_' . $hidx;
                    $kontenjanlar[$hotel] = (int)($_POST[$key][$i] ?? 0);
                }
                $k['oda_tipleri_kontenjan'][$adi] = [
                    'kisi' => max(1, (int)($_POST['oda_kisi'][$i] ?? 1)),
                    'fiyat' => (float)($_POST['oda_fiyat'][$i] ?? 0),
                    'kontenjanlar' => $kontenjanlar
                ];
            }
        }
    }
    $k['transfer_araclar'] = [];
    if (isset($_POST['arac_turu'])) {
        foreach ($_POST['arac_turu'] as $i => $turu) {
            $turu = trim($turu); if (!empty($turu)) {
                $k['transfer_araclar'][] = [
                    'id' => 'tr_' . ($i + 1) . '_' . time(), 'arac_turu' => $turu,
                    'kapasite' => (int)($_POST['arac_kapasite'][$i] ?? 0), 'fiyat' => (float)($_POST['arac_fiyat'][$i] ?? 0),
                    'para_birimi' => $_POST['para_birimi'] ?? 'TRY', 'aciklama' => $_POST['arac_aciklama'][$i] ?? ''
                ];
            }
        }
    }
    $k['ek_ozellikler'] = [
        'welcomepaketi' => isset($_POST['welcomepaketi']), 'kongre_cantasi' => isset($_POST['kongre_cantasi']),
        'badge_baski' => isset($_POST['badge_baski']), 'wifi_destek' => isset($_POST['wifi_destek']),
        'engelli_erisim' => isset($_POST['engelli_erisim']), 'ozel_diyet_menusu' => isset($_POST['ozel_diyet_menusu']),
        'aciklama' => $_POST['aciklama'] ?? ''
    ];
    saveKongreAyarlari($tumAyarlar);
    $mesaj = '<div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4 font-medium text-xs">Kongre genel ayarlar� kaydedildi!</div>';
    $kongre = $tumAyarlar['kongreler'][$seciliKongre] ?? [];
    // Refresh para birimi sembol� after save
    $pb = $kongre['otel_finans']['para_birimi'] ?? 'TRY';
    $pbSembol = $pb === 'TRY' ? '₺' : ($pb === 'EUR' ? '€' : '$');
}

// �zel fiyatl� kat�l�mc�lar� veriler.json'dan �ek
$ozelFiyatliKatilimcilar = [];
if ($seciliKongre) {
    $tumVeri = verileriGetir();
    foreach ($tumVeri as $v) {
        if (trim($v['kongre'] ?? '') === $seciliKongre && !empty($v['kayit_turu']) && !empty($v['kayit_turu_ozel_fiyat'])) {
            $ozelFiyatliKatilimcilar[] = $v;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Kongre Genel Ayarlar</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-50 p-6 flex flex-col min-h-screen">
    <div class="max-w-6xl mx-auto flex-grow w-full mb-12">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-gray-800">Kongre Genel Ayarlar</h1>
            <div class="flex gap-2">
                <a href="kayit_konaklama.php" class="bg-amber-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-amber-700">Kay�t/Konaklama</a>
                <a href="index.php" class="bg-gray-800 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-gray-900">Resepsiyon Paneli</a>
            </div>
        </div>
        <?php if ($mesaj) echo $mesaj; ?>
        <form method="GET" action="" class="bg-white p-4 rounded-xl shadow-sm border mb-6 flex flex-wrap items-center gap-4">
            <span class="font-bold text-gray-700 bg-blue-50 text-blue-800 px-3 py-2 rounded-lg border border-blue-200">Kongre Secimi:</span>
            <select name="kongre" onchange="this.form.submit()" class="bg-white border border-gray-300 p-2 rounded-lg text-gray-700 font-bold">
                <option value="">-- Kongre Secin --</option>
                <?php foreach ($kongrelerListesi as $k): ?>
                    <option value="<?php echo htmlspecialchars($k); ?>" <?php echo $seciliKongre === $k ? 'selected' : ''; ?>><?php echo htmlspecialchars($k); ?></option>
                <?php endforeach; ?>
            </select>
            <?php if ($seciliKongre): ?>
                <span class="text-xs bg-blue-100 text-blue-800 px-2 py-1 rounded font-bold">Duzenleniyor: <?php echo htmlspecialchars($seciliKongre); ?></span>
            <?php endif; ?>
        </form>
        <?php if ($seciliKongre): ?>
        <form method="POST" action="?kongre=<?php echo urlencode($seciliKongre); ?>">
            <input type="hidden" name="secili_kongre" value="<?php echo htmlspecialchars($seciliKongre); ?>">

            <div class="bg-white p-5 rounded-xl shadow-sm border border-blue-300 mb-6">
                <h2 class="text-lg font-bold text-blue-800 mb-4 border-b pb-2">1. Kongre Temel Bilgileri</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                    <div><label class="block text-xs font-bold text-gray-700 mb-1">Kongre Adi</label><input type="text" name="kongre_adi" value="<?php echo htmlspecialchars($kongre['ad'] ?? $seciliKongre); ?>" class="w-full p-2 border rounded text-sm bg-blue-50 font-bold"></div>
                    <div><label class="block text-xs font-bold text-gray-700 mb-1">Ana Otel</label><input type="text" name="otel_adi" value="<?php echo htmlspecialchars($kongre['otel_adi'] ?? ''); ?>" class="w-full p-2 border rounded text-sm" placeholder="Orn: Hilton Kongre Oteli"></div>
                </div>
                <h3 class="text-md font-bold text-indigo-700 mb-2">Yan Oteller</h3>
                <div id="yan-otel-container" class="space-y-2">
                    <?php $yanOteller = $kongre['yan_oteller'] ?? []; if (!empty($yanOteller)): foreach ($yanOteller as $yo): ?>
                    <div class="yan-otel-row flex gap-2 items-center">
                        <input type="text" name="yan_otel_adi[]" value="<?php echo htmlspecialchars($yo['ad'] ?? ''); ?>" placeholder="Otel Adi" class="flex-1 p-2 border rounded text-sm bg-white">
                        <input type="text" name="yan_otel_aciklama[]" value="<?php echo htmlspecialchars($yo['aciklama'] ?? ''); ?>" placeholder="Aciklama" class="w-64 p-2 border rounded text-sm bg-white">
                        <button type="button" onclick="this.closest('.yan-otel-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endforeach; else: ?>
                    <div class="yan-otel-row flex gap-2 items-center">
                        <input type="text" name="yan_otel_adi[]" placeholder="Orn: City Hotel" class="flex-1 p-2 border rounded text-sm bg-white">
                        <input type="text" name="yan_otel_aciklama[]" placeholder="Aciklama" class="w-64 p-2 border rounded text-sm bg-white">
                        <button type="button" onclick="this.closest('.yan-otel-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endif; ?>
                </div>
                <button type="button" onclick="addYanOtelRow()" class="mt-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded text-sm font-bold">+ Yan Otel Ekle</button>
            </div>

            <div class="bg-white p-5 rounded-xl shadow-sm border border-emerald-300 mb-6">
                <h2 class="text-lg font-bold text-emerald-800 mb-4 border-b pb-2">2. Otel Rezervasyon & Finans</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div><label class="block text-xs font-bold text-gray-700 mb-1">Para Birimi</label>
                        <select name="para_birimi" class="w-full p-2 border rounded text-sm bg-white font-bold">
                            <option value="TRY" <?php echo $pb === 'TRY' ? 'selected' : ''; ?>>TRY (₺)</option>
                            <option value="EUR" <?php echo $pb === 'EUR' ? 'selected' : ''; ?>>EUR (€)</option>
                            <option value="USD" <?php echo $pb === 'USD' ? 'selected' : ''; ?>>USD ($)</option>
                        </select>
                    </div>
                    <div><label class="block text-xs font-bold text-gray-700 mb-1">KDV Orani (%)</label><input type="number" name="kdv_orani" value="<?php echo $kongre['otel_finans']['kdv_orani'] ?? 18; ?>" class="w-full p-2 border rounded text-sm font-mono"></div>
                    <div><label class="block text-xs font-bold text-gray-700 mb-1">Odeme Vade (Gun)</label><input type="number" name="odeme_vade_gun" value="<?php echo $kongre['otel_finans']['odeme_vade_gun'] ?? 30; ?>" class="w-full p-2 border rounded text-sm font-mono"></div>
                    <div class="md:col-span-3"><label class="block text-xs font-bold text-gray-700 mb-1">Iptal & Iade Politikasi</label><textarea name="iptal_politikasi" class="w-full p-2 border rounded text-sm" rows="2"><?php echo htmlspecialchars($kongre['otel_finans']['iptal_politikasi'] ?? ''); ?></textarea></div>
                </div>
            </div>

            <?php
            $hotelList = [];
            if (!empty($kongre['otel_adi'])) $hotelList[] = $kongre['otel_adi'];
            foreach (($kongre['yan_oteller'] ?? []) as $yo) { $hotelList[] = $yo['ad']; }
            ?>

            <div class="bg-white p-5 rounded-xl shadow-sm border border-purple-300 mb-6">
                <h2 class="text-lg font-bold text-purple-800 mb-4 border-b pb-2">3. Oda Tipleri Kontenjan Havuzu</h2>
                <?php foreach ($hotelList as $hidx => $hotel): ?>
                <input type="hidden" name="oda_hotel_columns[]" value="<?php echo htmlspecialchars($hotel); ?>">
                <?php endforeach; ?>
                <div class="flex gap-2 items-center text-xs font-bold text-gray-600 mb-1 px-1">
                    <span class="w-40">Oda Tipi</span>
                    <span class="w-16 text-center">Kisi</span>
                    <span class="w-24 text-right">Gecelik (<?php echo $pbSembol; ?>)</span>
                    <?php foreach ($hotelList as $hotel): ?>
                    <span class="w-24 text-center">Kontenjan (<?php echo htmlspecialchars($hotel); ?>)</span>
                    <?php endforeach; ?>
                    <span class="w-10"></span>
                </div>
                <div id="oda-container" class="space-y-2">
                    <?php $odalar = $kongre['oda_tipleri_kontenjan'] ?? []; if (!empty($odalar)): foreach ($odalar as $odaAdi => $odaData): $odaFiyat = is_array($odaData) ? ($odaData['fiyat'] ?? 0) : 0; $odaKisi = is_array($odaData) ? ($odaData['kisi'] ?? 1) : 1; ?>
                    <div class="oda-row flex gap-2 items-center">
                        <input type="text" name="oda_adi[]" value="<?php echo htmlspecialchars($odaAdi); ?>" placeholder="Oda Tipi" class="w-40 p-2 border rounded text-sm bg-white">
                        <input type="number" min="1" name="oda_kisi[]" value="<?php echo $odaKisi; ?>" class="w-16 p-2 border rounded text-sm text-center font-mono">
                        <input type="number" step="0.01" name="oda_fiyat[]" value="<?php echo $odaFiyat; ?>" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <?php foreach ($hotelList as $hidx => $hotel):
                        $kont = 0;
                        if (is_array($odaData) && isset($odaData['kontenjanlar'][$hotel])) {
                            $kont = $odaData['kontenjanlar'][$hotel];
                        } elseif (is_array($odaData) && isset($odaData['kontenjan'])) {
                            $kont = $hidx === 0 ? $odaData['kontenjan'] : 0;
                        }
                        ?>
                        <input type="number" name="oda_kont_<?php echo $hidx; ?>[]" value="<?php echo $kont; ?>" class="w-24 p-2 border rounded text-sm text-center font-mono">
                        <?php endforeach; ?>
                        <button type="button" onclick="this.closest('.oda-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endforeach; else: ?>
                    <div class="oda-row flex gap-2 items-center">
                        <input type="text" name="oda_adi[]" placeholder="Orn: Deluxe Single" class="w-40 p-2 border rounded text-sm bg-white">
                        <input type="number" min="1" name="oda_kisi[]" value="1" class="w-16 p-2 border rounded text-sm text-center font-mono">
                        <input type="number" step="0.01" name="oda_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <?php foreach ($hotelList as $hidx => $hotel): ?>
                        <input type="number" name="oda_kont_<?php echo $hidx; ?>[]" class="w-24 p-2 border rounded text-sm text-center font-mono">
                        <?php endforeach; ?>
                        <button type="button" onclick="this.closest('.oda-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endif; ?>
                </div>
                <button type="button" onclick="addOdaRow()" class="mt-2 bg-purple-700 hover:bg-purple-800 text-white px-4 py-2 rounded text-sm font-bold">+ Yeni Oda Tipi Ekle</button>
            </div>

            <div class="bg-white p-5 rounded-xl shadow-sm border border-amber-300 mb-6">
                <h2 class="text-lg font-bold text-amber-800 mb-4 border-b pb-2">4. Kayit Turleri (Zamana Gore Fiyatlandirma)</h2>
                <p class="text-xs text-gray-500 mb-3">Kayit yapilirken oda tipi, otel ve fiyat otomatik gelir, yonetici ozellestirebilir.</p>
                <?php $kayitTurleri = $kongre['kayit_turleri'] ?? []; $odaList = $kongre['oda_tipleri_kontenjan'] ?? []; $anaOtel = $kongre['otel_adi'] ?? ''; $yanOteller = $kongre['yan_oteller'] ?? []; ?>
                <div class="flex gap-2 items-center text-xs font-bold text-gray-600 mb-1 px-1">
                    <span class="w-36">Tur Adi</span>
                    <span class="w-28">Otel</span>
                    <span class="w-36">Oda Tipi</span>
                    <span class="w-24 text-right">Erken (<?php echo $pbSembol; ?>)</span>
                    <span class="w-24 text-right">Standart (<?php echo $pbSembol; ?>)</span>
                    <span class="w-24 text-right">Gec (<?php echo $pbSembol; ?>)</span>
                    <span class="w-28">Baslangic</span>
                    <span class="w-28">Bitis</span>
                    <span class="w-10"></span>
                </div>
                <div id="kayit-tur-container" class="space-y-2">
                    <?php if (!empty($kayitTurleri)): foreach ($kayitTurleri as $kt): ?>
                    <div class="kayit-tur-row flex gap-2 items-center">
                        <input type="text" name="kayit_tur_adi[]" value="<?php echo htmlspecialchars($kt['ad'] ?? ''); ?>" placeholder="Tur Adi" class="w-36 p-2 border rounded text-sm bg-white">
                        <select name="kayit_tur_otel[]" onchange="otelDegisti(this)" class="w-28 p-2 border rounded text-sm bg-white font-mono">
                            <option value="">-- Otel Sec --</option>
                            <option value="<?php echo htmlspecialchars($anaOtel); ?>" <?php echo ($kt['otel_adi'] ?? '') === $anaOtel ? 'selected' : ''; ?>><?php echo htmlspecialchars($anaOtel ?: 'Ana Otel'); ?></option>
                            <?php foreach ($yanOteller as $yo): ?>
                            <option value="<?php echo htmlspecialchars($yo['ad']); ?>" <?php echo ($kt['otel_adi'] ?? '') === $yo['ad'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($yo['ad']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="kayit_tur_oda[]" class="w-36 p-2 border rounded text-sm bg-white font-mono">
                            <option value="">-- Oda Sec --</option>
                            <?php foreach ($odaList as $odaA => $odaD): ?>
                            <option value="<?php echo htmlspecialchars($odaA); ?>" <?php echo ($kt['oda_tipi'] ?? '') === $odaA ? 'selected' : ''; ?>><?php echo htmlspecialchars($odaA); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" step="0.01" name="kayit_tur_erken_fiyat[]" value="<?php echo $kt['erken_fiyat'] ?? 0; ?>" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="number" step="0.01" name="kayit_tur_standart_fiyat[]" value="<?php echo $kt['standart_fiyat'] ?? 0; ?>" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="number" step="0.01" name="kayit_tur_gec_fiyat[]" value="<?php echo $kt['gec_fiyat'] ?? 0; ?>" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="date" name="kayit_tur_baslangic[]" value="<?php echo $kt['baslangic'] ?? ''; ?>" class="w-28 p-2 border rounded text-sm font-mono">
                        <input type="date" name="kayit_tur_bitis[]" value="<?php echo $kt['bitis'] ?? ''; ?>" class="w-28 p-2 border rounded text-sm font-mono">
                        <button type="button" onclick="this.closest('.kayit-tur-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endforeach; else: ?>
                    <div class="kayit-tur-row flex gap-2 items-center">
                        <input type="text" name="kayit_tur_adi[]" placeholder="Orn: Erken Kayit" class="w-36 p-2 border rounded text-sm bg-white">
                        <select name="kayit_tur_otel[]" onchange="otelDegisti(this)" class="w-28 p-2 border rounded text-sm bg-white font-mono">
                            <option value="">-- Otel Sec --</option>
                            <option value="<?php echo htmlspecialchars($anaOtel); ?>"><?php echo htmlspecialchars($anaOtel ?: 'Ana Otel'); ?></option>
                            <?php foreach ($yanOteller as $yo): ?>
                            <option value="<?php echo htmlspecialchars($yo['ad']); ?>"><?php echo htmlspecialchars($yo['ad']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="kayit_tur_oda[]" class="w-36 p-2 border rounded text-sm bg-white font-mono">
                            <option value="">-- Oda Sec --</option>
                            <?php foreach ($odaList as $odaA => $odaD): ?>
                            <option value="<?php echo htmlspecialchars($odaA); ?>"><?php echo htmlspecialchars($odaA); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" step="0.01" name="kayit_tur_erken_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="number" step="0.01" name="kayit_tur_standart_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="number" step="0.01" name="kayit_tur_gec_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="date" name="kayit_tur_baslangic[]" class="w-28 p-2 border rounded text-sm font-mono">
                        <input type="date" name="kayit_tur_bitis[]" class="w-28 p-2 border rounded text-sm font-mono">
                        <button type="button" onclick="this.closest('.kayit-tur-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="flex gap-2 mt-2">
                    <button type="button" onclick="addKayitTurRow()" class="bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 rounded text-sm font-bold">+ Kayit Turu Ekle</button>
                    <?php if ($seciliKongre): ?>
                    <button type="button" onclick="ozelFiyatPopup()" class="bg-purple-600 hover:bg-purple-700 text-white px-4 py-2 rounded text-sm font-bold">Ozel Fiyat Verilen Katilimci Listesi (<?php echo count($ozelFiyatliKatilimcilar); ?>)</button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-white p-5 rounded-xl shadow-sm border border-orange-300 mb-6">
                <h2 class="text-lg font-bold text-orange-800 mb-4 border-b pb-2">5. Genel Transfer Arac Bilgileri & Ucretleri</h2>
                <div class="flex gap-2 items-center text-xs font-bold text-gray-600 mb-1 px-1">
                    <span class="flex-1">Arac Turu</span>
                    <span class="w-20 text-center">Kisi</span>
                    <span class="w-24 text-right">Fiyat (<?php echo $pbSembol; ?>)</span>
                    <span class="w-40">Aciklama</span>
                    <span class="w-10"></span>
                </div>
                <div id="transfer-container" class="space-y-2">
                    <?php $araclar = $kongre['transfer_araclar'] ?? []; if (!empty($araclar)): foreach ($araclar as $arac): ?>
                    <div class="transfer-row flex gap-2 items-center">
                        <input type="text" name="arac_turu[]" value="<?php echo htmlspecialchars($arac['arac_turu'] ?? ''); ?>" placeholder="Arac Turu" class="flex-1 p-2 border rounded text-sm bg-white">
                        <input type="number" name="arac_kapasite[]" value="<?php echo $arac['kapasite'] ?? 0; ?>" class="w-20 p-2 border rounded text-sm text-center font-mono">
                        <input type="number" step="0.01" name="arac_fiyat[]" value="<?php echo $arac['fiyat'] ?? 0; ?>" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="text" name="arac_aciklama[]" value="<?php echo htmlspecialchars($arac['aciklama'] ?? ''); ?>" placeholder="Aciklama" class="w-40 p-2 border rounded text-sm bg-white">
                        <button type="button" onclick="this.closest('.transfer-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endforeach; else: ?>
                    <div class="transfer-row flex gap-2 items-center">
                        <input type="text" name="arac_turu[]" placeholder="Orn: VIP Minibus" class="flex-1 p-2 border rounded text-sm bg-white">
                        <input type="number" name="arac_kapasite[]" class="w-20 p-2 border rounded text-sm text-center font-mono">
                        <input type="number" step="0.01" name="arac_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono">
                        <input type="text" name="arac_aciklama[]" placeholder="Aciklama" class="w-40 p-2 border rounded text-sm bg-white">
                        <button type="button" onclick="this.closest('.transfer-row').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>
                    </div>
                    <?php endif; ?>
                </div>
                <button type="button" onclick="addTransferRow()" class="mt-2 bg-orange-600 hover:bg-orange-700 text-white px-4 py-2 rounded text-sm font-bold">+ Yeni Arac Turu Ekle</button>
            </div>

            <div class="bg-white p-5 rounded-xl shadow-sm border border-teal-300 mb-6">
                <h2 class="text-lg font-bold text-teal-800 mb-4 border-b pb-2">6. Destekleyici ve Ek Ozellikler</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <label class="flex items-center gap-2 bg-gray-50 p-3 rounded border cursor-pointer hover:bg-gray-100"><input type="checkbox" name="welcomepaketi" <?php echo ($kongre['ek_ozellikler']['welcomepaketi'] ?? false) ? 'checked' : ''; ?> class="w-4 h-4"><span class="text-sm font-medium">Hos Geldin Paketi</span></label>
                    <label class="flex items-center gap-2 bg-gray-50 p-3 rounded border cursor-pointer hover:bg-gray-100"><input type="checkbox" name="kongre_cantasi" <?php echo ($kongre['ek_ozellikler']['kongre_cantasi'] ?? false) ? 'checked' : ''; ?> class="w-4 h-4"><span class="text-sm font-medium">Kongre Cantasi</span></label>
                    <label class="flex items-center gap-2 bg-gray-50 p-3 rounded border cursor-pointer hover:bg-gray-100"><input type="checkbox" name="badge_baski" <?php echo ($kongre['ek_ozellikler']['badge_baski'] ?? false) ? 'checked' : ''; ?> class="w-4 h-4"><span class="text-sm font-medium">Badge Baski</span></label>
                    <label class="flex items-center gap-2 bg-gray-50 p-3 rounded border cursor-pointer hover:bg-gray-100"><input type="checkbox" name="wifi_destek" <?php echo ($kongre['ek_ozellikler']['wifi_destek'] ?? false) ? 'checked' : ''; ?> class="w-4 h-4"><span class="text-sm font-medium">WiFi Destegi</span></label>
                    <label class="flex items-center gap-2 bg-gray-50 p-3 rounded border cursor-pointer hover:bg-gray-100"><input type="checkbox" name="engelli_erisim" <?php echo ($kongre['ek_ozellikler']['engelli_erisim'] ?? false) ? 'checked' : ''; ?> class="w-4 h-4"><span class="text-sm font-medium">Engelli Erisimi</span></label>
                    <label class="flex items-center gap-2 bg-gray-50 p-3 rounded border cursor-pointer hover:bg-gray-100"><input type="checkbox" name="ozel_diyet_menusu" <?php echo ($kongre['ek_ozellikler']['ozel_diyet_menusu'] ?? false) ? 'checked' : ''; ?> class="w-4 h-4"><span class="text-sm font-medium">Ozel Diyet Menusu</span></label>
                </div>
                <div class="mt-4"><label class="block text-xs font-bold text-gray-700 mb-1">Aciklama / Notlar</label><textarea name="aciklama" class="w-full p-2 border rounded text-sm" rows="2"><?php echo htmlspecialchars($kongre['ek_ozellikler']['aciklama'] ?? ''); ?></textarea></div>
            </div>

            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 rounded-lg text-base shadow-lg">Tum Kongre Genel Ayarlarini Kaydet</button>
        </form>
        <?php endif; ?>
    </div>

    <!-- Ozel Fiyat Popup -->
    <div id="ozelFiyatModal" class="fixed inset-0 bg-black bg-opacity-50 hidden items-center justify-center z-50 p-4" onclick="if(event.target===this)ozelFiyatPopupClose()">
        <div class="bg-white rounded-xl shadow-2xl w-full max-w-3xl max-h-[80vh] flex flex-col" onclick="event.stopPropagation()">
            <div class="flex justify-between items-center p-4 border-b">
                <h3 class="text-lg font-bold text-purple-900">Ozel Fiyat Verilen Katilimcilar (<?php echo htmlspecialchars($seciliKongre); ?>)</h3>
                <button onclick="ozelFiyatPopupClose()" class="text-gray-500 hover:text-gray-800 text-2xl font-bold">&times;</button>
            </div>
            <div class="overflow-auto p-4 flex-1">
                <?php if (empty($ozelFiyatliKatilimcilar)): ?>
                <p class="text-gray-500 text-center py-8">Bu kongre icin ozel fiyat verilen katilimci bulunmuyor.</p>
                <?php else: ?>
                <table class="w-full text-xs text-left">
                    <thead><tr class="bg-purple-100 text-purple-900 font-bold"><th class="p-2">Katilimci</th><th class="p-2">Kayit Turu</th><th class="p-2 text-right">Varsayilan</th><th class="p-2 text-right">Ozel Fiyat</th><th class="p-2">Oda</th><th class="p-2">Transfer</th></tr></thead>
                    <tbody>
                        <?php foreach ($ozelFiyatliKatilimcilar as $ofk): ?>
                        <tr class="border-b hover:bg-purple-50">
                            <td class="p-2 font-semibold"><?php echo htmlspecialchars($ofk['ad_soyad'] ?? ''); ?></td>
                            <td class="p-2"><?php echo htmlspecialchars($ofk['kayit_turu'] ?? ''); ?></td>
                            <td class="p-2 text-right font-mono"><?php echo number_format((float)($ofk['kayit_turu_fiyat'] ?? 0), 2, ',', '.'); ?> <?php echo $pbSembol; ?></td>
                            <td class="p-2 text-right font-mono font-bold text-purple-800"><?php echo number_format((float)($ofk['toplam_fiyat'] ?? 0), 2, ',', '.'); ?> <?php echo $pbSembol; ?></td>
                            <td class="p-2"><?php echo htmlspecialchars($ofk['oda_tipi'] ?? '-'); ?></td>
                            <td class="p-2"><?php echo htmlspecialchars($ofk['transfer_arac'] ?? '-'); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
            <div class="p-4 border-t text-right">
                <button onclick="ozelFiyatPopupClose()" class="bg-gray-600 text-white px-4 py-2 rounded text-sm font-bold hover:bg-gray-700">Kapat</button>
            </div>
        </div>
    </div>

    <footer class="w-full text-center py-4 border-t bg-white text-xs text-gray-400 mt-auto">
        Sistem Versiyonu: <strong class="text-blue-500"><?php echo SYS_VERSION; ?></strong>
    </footer>

    <script>
    var odaKontenjanData = <?php echo json_encode($odaList); ?>;
    var hotelCount = <?php echo count($hotelList); ?>;
    function addYanOtelRow() {
        var c = document.getElementById('yan-otel-container');
        var d = document.createElement('div'); d.className = 'yan-otel-row flex gap-2 items-center';
        d.innerHTML = '<input type="text" name="yan_otel_adi[]" placeholder="Orn: City Hotel" class="flex-1 p-2 border rounded text-sm bg-white"><input type="text" name="yan_otel_aciklama[]" placeholder="Aciklama" class="w-64 p-2 border rounded text-sm bg-white"><button type="button" onclick="this.closest(\'.yan-otel-row\').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>';
        c.appendChild(d);
    }
    function addKayitTurRow() {
        var c = document.getElementById('kayit-tur-container');
        var d = document.createElement('div'); d.className = 'kayit-tur-row flex gap-2 items-center';
        var odaOpts = document.querySelector('#kayit-tur-container .kayit-tur-row:first-child select[name="kayit_tur_oda[]"]');
        var otelOpts = document.querySelector('#kayit-tur-container .kayit-tur-row:first-child select[name="kayit_tur_otel[]"]');
        var odaHTML = odaOpts ? odaOpts.innerHTML : '<option value="">-- Oda Sec --</option>';
        var otelHTML = otelOpts ? otelOpts.innerHTML : '<option value="">-- Otel Sec --</option>';
        d.innerHTML = '<input type="text" name="kayit_tur_adi[]" placeholder="Orn: Gec Kayit" class="w-36 p-2 border rounded text-sm bg-white"><select name="kayit_tur_otel[]" onchange="otelDegisti(this)" class="w-28 p-2 border rounded text-sm bg-white font-mono">' + otelHTML + '</select><select name="kayit_tur_oda[]" class="w-36 p-2 border rounded text-sm bg-white font-mono">' + odaHTML + '</select><input type="number" step="0.01" name="kayit_tur_erken_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono"><input type="number" step="0.01" name="kayit_tur_standart_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono"><input type="number" step="0.01" name="kayit_tur_gec_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono"><input type="date" name="kayit_tur_baslangic[]" class="w-28 p-2 border rounded text-sm font-mono"><input type="date" name="kayit_tur_bitis[]" class="w-28 p-2 border rounded text-sm font-mono"><button type="button" onclick="this.closest(\'.kayit-tur-row\').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>';
        c.appendChild(d);
    }
    function addOdaRow() {
        var c = document.getElementById('oda-container');
        var d = document.createElement('div'); d.className = 'oda-row flex gap-2 items-center';
        var html = '<input type="text" name="oda_adi[]" placeholder="Orn: Deluxe Single" class="w-40 p-2 border rounded text-sm bg-white"><input type="number" min="1" name="oda_kisi[]" value="1" class="w-16 p-2 border rounded text-sm text-center font-mono"><input type="number" step="0.01" name="oda_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono">';
        for (var h = 0; h < hotelCount; h++) {
            html += '<input type="number" name="oda_kont_' + h + '[]" class="w-24 p-2 border rounded text-sm text-center font-mono">';
        }
        html += '<button type="button" onclick="this.closest(\'.oda-row\').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>';
        d.innerHTML = html;
        c.appendChild(d);
    }
    function addTransferRow() {
        var c = document.getElementById('transfer-container');
        var d = document.createElement('div'); d.className = 'transfer-row flex gap-2 items-center';
        d.innerHTML = '<input type="text" name="arac_turu[]" placeholder="Orn: VIP Minibus" class="flex-1 p-2 border rounded text-sm bg-white"><input type="number" name="arac_kapasite[]" class="w-20 p-2 border rounded text-sm text-center font-mono"><input type="number" step="0.01" name="arac_fiyat[]" class="w-24 p-2 border rounded text-sm text-right font-mono"><input type="text" name="arac_aciklama[]" placeholder="Aciklama" class="w-40 p-2 border rounded text-sm bg-white"><button type="button" onclick="this.closest(\'.transfer-row\').remove()" class="bg-red-500 text-white px-3 py-2 rounded text-sm font-bold hover:bg-red-600">Sil</button>';
        c.appendChild(d);
    }
    function otelDegisti(sel) {
        var row = sel.closest('.kayit-tur-row');
        var odaSelect = row.querySelector('select[name="kayit_tur_oda[]"]');
        var selectedOtel = sel.value;
        var currentVal = odaSelect.value;
        odaSelect.innerHTML = '<option value="">-- Oda Sec --</option>';
        for (var odaAdi in odaKontenjanData) {
            var kontInfo = odaKontenjanData[odaAdi];
            var kont = 0;
            if (kontInfo && typeof kontInfo === 'object' && kontInfo.kontenjanlar && kontInfo.kontenjanlar[selectedOtel] !== undefined) {
                kont = kontInfo.kontenjanlar[selectedOtel];
            } else if (kontInfo && typeof kontInfo === 'object' && kontInfo.kontenjan !== undefined) {
                kont = kontInfo.kontenjan;
            }
            if (kont > 0) {
                var opt = document.createElement('option');
                opt.value = odaAdi;
                opt.textContent = odaAdi + ' (' + kont + ')';
                if (odaAdi === currentVal) opt.selected = true;
                odaSelect.appendChild(opt);
            }
        }
        if (odaSelect.options.length === 1) {
            var opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Uygun Oda Yok --';
            odaSelect.appendChild(opt);
        }
    }
    function ozelFiyatPopup() {
        document.getElementById('ozelFiyatModal').classList.remove('hidden');
        document.getElementById('ozelFiyatModal').classList.add('flex');
    }
    function ozelFiyatPopupClose() {
        document.getElementById('ozelFiyatModal').classList.add('hidden');
        document.getElementById('ozelFiyatModal').classList.remove('flex');
    }
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.kayit-tur-row select[name="kayit_tur_otel[]"]').forEach(function(sel) {
            otelDegisti(sel);
        });
    });
    </script>
</body>
</html>
