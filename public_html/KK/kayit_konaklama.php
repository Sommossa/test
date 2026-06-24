<?php
require 'db.php';
oturumKontrol();
define('SYS_VERSION', '1.7.1 - Ozel Fiyat & Ek Bilgi & Transfer Not');

$katilimcilar = verileriGetir();
$ayarlar = ayarlariGetir();
$oda_tipleri = odaTipleriniGetir();
$kongreAyarlari = kongreAyarlariniGetir();

$mesaj = "";
$hata_mesaji = "";
$duzenlenecek = null;

$kongre_profilleri = [];
foreach ($katilimcilar as $k) {
    $kongre_adi = trim($k['kongre'] ?? 'Belirtilmedi');
    if (!in_array($kongre_adi, $kongre_profilleri)) $kongre_profilleri[] = $kongre_adi;
}
sort($kongre_profilleri);

if (isset($_GET['profil_ozel']) && trim($_GET['profil_ozel']) !== '') {
    $_SESSION['secili_profil'] = trim($_GET['profil_ozel']);
} elseif (isset($_GET['profil'])) {
    $_SESSION['secili_profil'] = $_GET['profil'];
}
$secili_profil = $_SESSION['secili_profil'] ?? 'Tumu';

$seciliKongreAyar = $kongreAyarlari[$secili_profil] ?? [];
$kayitTurleri = $seciliKongreAyar['kayit_turleri'] ?? [];
$odaKontenjan = $seciliKongreAyar['oda_tipleri_kontenjan'] ?? [];
$transferAraclar = $seciliKongreAyar['transfer_araclar'] ?? [];
$pb = $seciliKongreAyar['otel_finans']['para_birimi'] ?? 'TRY';
$pbSembol = $pb === 'TRY' ? '₺' : ($pb === 'EUR' ? '€' : '$');

if (isset($_POST['yemek_kontenjan_kaydet'])) {
    $target_kongre = trim($_POST['yemek_target_kongre']);
    if (!empty($target_kongre)) {
        $ayarlar['yemek_kontenjan'][$target_kongre] = [
            'limit' => (int)$_POST['yemek_limiti'], 'tarih' => $_POST['gala_tarihi_global'], 'saat' => $_POST['gala_saati_global']
        ];
        ayarlariKaydet($ayarlar);
        $mesaj = "<strong>[" . htmlspecialchars($target_kongre) . "]</strong> Global Gala Zamani ve Kontenjani basariyla kaydedildi!";
    }
}
if (isset($_POST['ayar_kaydet'])) {
    $target_kongre = trim($_POST['target_kongre']);
    if (!empty($target_kongre)) {
        $ayarlar['noshow'][$target_kongre]['tarih'] = $_POST['noshow_tarih'];
        $ayarlar['noshow'][$target_kongre]['saat'] = $_POST['noshow_saat'];
        ayarlariKaydet($ayarlar);
        $mesaj = "<strong>[" . htmlspecialchars($target_kongre) . "]</strong> Kongresi No-Show kurallari basariyla kaydedildi!";
    }
}

if (isset($_POST['ad_soyad'])) {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $kongre_adi = trim($_POST['kongre'] !== '' ? $_POST['kongre'] : 'Belirtilmedi');
    $global_gala_ayari = $ayarlar['yemek_kontenjan'][$kongre_adi] ?? null;
    $gala_tarihi = is_array($global_gala_ayari) ? ($global_gala_ayari['tarih'] ?? '') : '';
    $gala_saat = is_array($global_gala_ayari) ? ($global_gala_ayari['saat'] ?? '20:00') : '20:00';
    $yemek_durumu = $_POST['yemek_durumu'] ?? 'Yok';
    $hatirlatma_tarihi = $_POST['yemek_hatirlatma_tarihi'] ?? '';
    $hatirlatma_saat = $_POST['yemek_hatirlatma_saat'] ?? '12:00';
    if ($yemek_durumu === 'Haber Bekleniyor' && empty($hatirlatma_tarihi)) $hatirlatma_tarihi = date('Y-m-d', strtotime('+1 week'));
    $validasyon_hatasi = false;
    if (!empty($gala_tarihi) && !empty($hatirlatma_tarihi)) {
        $gala_ts = strtotime($gala_tarihi . ' ' . $gala_saat);
        $hatir_ts = strtotime($hatirlatma_tarihi . ' ' . $hatirlatma_saat);
        if ($hatir_ts > $gala_ts) {
            $hata_mesaji = "Hata: Takip hatirlatma zamani, Gala yemegi zamanindan sonra olamaz!";
            $validasyon_hatasi = true; $duzenlenecek = $_POST;
        }
    }
    if (!$validasyon_hatasi) {
        // Oda kontenjan kontrolu
        $secOdaTipi = $_POST['oda_tipi'] ?? '';
        $secOtelAdi = $_POST['otel_adi'] ?? '';
        if (!empty($secOdaTipi) && !empty($secOtelAdi)) {
            $odaKontVeri = $odaKontenjan[$secOdaTipi] ?? [];
            $kisiKapasite = max(1, (int)($odaKontVeri['kisi'] ?? 1));
            $kontenjanlar = $odaKontVeri['kontenjanlar'] ?? [];
            $kontenjan = (int)($kontenjanlar[$secOtelAdi] ?? 0);
            $kullanilan = 0;
            foreach ($katilimcilar as $k) {
                if ((int)$k['id'] !== $id && ($k['kongre'] ?? '') === $kongre_adi && ($k['otel_adi'] ?? '') === $secOtelAdi && ($k['oda_tipi'] ?? '') === $secOdaTipi) {
                    $kullanilan++;
                }
            }
            $maxKisi = $kontenjan * $kisiKapasite;
            $kalanKisi = $maxKisi - $kullanilan;
            if ($kontenjan > 0 && $kalanKisi <= 0) {
                $hata_mesaji = "Hata: Bu otel icin secilen oda tipinde kontenjan kalmamistir! ($secOdaTipi @ $secOtelAdi)";
                $validasyon_hatasi = true; $duzenlenecek = $_POST;
            } elseif ($kontenjan > 0 && $kalanKisi <= $kisiKapasite) {
                $kalanOda = ceil($kalanKisi / $kisiKapasite);
                $mesaj = "Uyari: Bu otel icin secilen oda tipinde son $kalanOda oda kalmistir!";
            }
        }
        $ekBilgiler = [];
        if (isset($_POST['ek_etiket']) && is_array($_POST['ek_etiket'])) {
            foreach ($_POST['ek_etiket'] as $ei => $et) {
                $et = trim($et); $ed = trim($_POST['ek_deger'][$ei] ?? '');
                if (!empty($et)) $ekBilgiler[] = ['etiket' => $et, 'deger' => $ed];
            }
        }
        $yeniVeri = [
            "kongre" => $kongre_adi, "ad_soyad" => trim($_POST['ad_soyad']),
            "firma_kurum" => trim($_POST['firma_kurum']), "unvan" => trim($_POST['unvan']),
            "eposta" => trim($_POST['eposta']), "telefon" => trim($_POST['telefon']),
            "konaklama_durumu" => $_POST['konaklama_durumu'],
            "otel_adi" => $_POST['otel_adi'] ?? "", "oda_tipi" => $_POST['oda_tipi'] ?? "",
            "check_in_tarihi" => $_POST['check_in_tarihi'] ?? "", "check_out_tarihi" => $_POST['check_out_tarihi'] ?? "",
            "refakatci_ad_soyad" => trim($_POST['refakatci_ad_soyad']),
            "kayit_turu" => $_POST['kayit_turu'] ?? '', "kayit_turu_fiyat" => (float)($_POST['kayit_turu_fiyat'] ?? 0),
            "kayit_turu_ozel_fiyat" => isset($_POST['kayit_turu_ozel_fiyat']) ? true : false,
            "toplam_fiyat" => (float)($_POST['toplam_fiyat'] ?? 0), "odenen" => (float)($_POST['odenen'] ?? 0),
            "yemek_durumu" => $yemek_durumu, "yemek_tarihi" => $gala_tarihi, "yemek_saat" => $gala_saat,
            "yemek_hatirlatma_tarihi" => $hatirlatma_tarihi, "yemek_hatirlatma_saat" => $hatirlatma_saat,
            "yemek_tutari" => (float)($_POST['yemek_tutari'] ?? 0), "yemek_odenen" => (float)($_POST['yemek_odenen'] ?? 0),
            "transfer_arac" => $_POST['transfer_arac'] ?? '', "transfer_ucreti" => (float)($_POST['transfer_ucreti'] ?? 0),
            "transfer_notu" => $_POST['transfer_notu'] ?? '',
            "ek_bilgiler" => $ekBilgiler,
            "durum" => "Bekleniyor", "giris_tarihi" => null, "cikis_tarihi" => null
        ];
        if ($id > 0) {
            foreach ($katilimcilar as $key => $k) {
                if ((int)$k['id'] === $id) {
                    $yeniVeri['id'] = $id; $yeniVeri['durum'] = $k['durum'] ?? 'Bekleniyor';
                    $yeniVeri['giris_tarihi'] = $k['giris_tarihi'] ?? null; $yeniVeri['cikis_tarihi'] = $k['cikis_tarihi'] ?? null;
                    $katilimcilar[$key] = $yeniVeri; break;
                }
            }
        } else { $yeniVeri['id'] = time(); $katilimcilar[] = $yeniVeri; }
        verileriKaydet($katilimcilar);
        header("Location: kayit_konaklama.php?basarili=1"); exit;
    }
}

if (isset($_GET['duzenle']) && empty($duzenlenecek)) {
    $id = (int)$_GET['duzenle'];
    foreach ($katilimcilar as $k) { if ((int)$k['id'] === $id) { $duzenlenecek = $k; break; } }
}
if (isset($_GET['basarili'])) $mesaj = "Islem basariyla gerceklestirildi!";

$filtrelenmis_havuz = []; $pool_hotel_fiyat = 0; $pool_hotel_odenen = 0; $pool_yemek_fiyat = 0; $pool_yemek_odenen = 0;
foreach ($katilimcilar as $k) {
    $k_kongre = trim($k['kongre'] ?? 'Belirtilmedi');
    $eslesiyor = ($secili_profil === 'Tumu') ?: ($k_kongre === $secili_profil || stripos($k['ad_soyad'] ?? '', $secili_profil) !== false);
    if ($eslesiyor) {
        $filtrelenmis_havuz[] = $k;
        $pool_hotel_fiyat += (float)($k['toplam_fiyat'] ?? 0); $pool_hotel_odenen += (float)($k['odenen'] ?? 0);
        if (isset($k['yemek_durumu']) && ($k['yemek_durumu'] === 'Var' || $k['yemek_durumu'] === 'Haber Bekleniyor')) {
            $pool_yemek_fiyat += (float)($k['yemek_tutari'] ?? 0); $pool_yemek_odenen += (float)($k['yemek_odenen'] ?? 0);
        }
    }
}
$gala_ayari_aktif = $ayarlar['yemek_kontenjan'][$secili_profil] ?? null;
$global_gala_limit = is_array($gala_ayari_aktif) ? ($gala_ayari_aktif['limit'] ?? 100) : (int)($gala_ayari_aktif ?? 100);
$global_gala_tarih = is_array($gala_ayari_aktif) ? ($gala_ayari_aktif['tarih'] ?? '') : '';
$global_gala_saat = is_array($gala_ayari_aktif) ? ($gala_ayari_aktif['saat'] ?? '20:00') : '20:00';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Kayit & Konaklama Islemleri</title>
    <script src="https://cdn.tailwindcss.com?v=1.7.1"></script>
</head>
<body class="bg-gray-50 p-6 flex flex-col min-h-screen">
    <div class="max-w-7xl mx-auto flex-grow w-full mb-12">
        <div class="flex justify-between items-center mb-6">
            <h1 class="text-2xl font-bold text-gray-800"> Konaklama ve Yemek Operasyon Yonetimi</h1>
            <div class="flex gap-2">
                <a href="kongre_ayarlar.php" class="bg-indigo-600 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-indigo-700">Kongre Ayarlar</a>
                <a href="index.php" class="bg-gray-800 text-white px-4 py-2 rounded text-sm font-semibold hover:bg-gray-900">Resepsiyon</a>
            </div>
        </div>
        <div class="bg-white p-4 rounded-xl shadow-sm border mb-6 flex flex-wrap justify-between items-center gap-4">
            <form method="GET" class="flex flex-wrap items-center gap-3 text-xs w-full sm:w-auto">
                <span class="font-bold text-gray-700 bg-blue-50 text-blue-800 px-3 py-2 rounded-lg border border-blue-200"> Kongre Secimi:</span>
                <select name="profil" onchange="this.form.submit()" class="bg-white border border-gray-300 p-2 rounded-lg text-gray-700 font-bold">
                    <option value="Tumu" <?php echo $secili_profil === 'Tumu' ? 'selected' : ''; ?>> Tum Kongreler</option>
                    <?php foreach($kongre_profilleri as $kongre): ?>
                        <option value="<?php echo htmlspecialchars($kongre); ?>" <?php echo $secili_profil === $kongre ? 'selected' : ''; ?>> <?php echo htmlspecialchars($kongre); ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
        <?php if($mesaj): ?><div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-4 font-medium text-xs"><?php echo $mesaj; ?></div><?php endif; ?>
        <?php if($hata_mesaji): ?><div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-4 font-bold text-xs"><?php echo $hata_mesaji; ?></div><?php endif; ?>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6 text-xs">
            <div class="bg-white p-3 rounded-lg shadow-sm border border-blue-200 grid grid-cols-2 gap-2">
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Otel Toplam</span><span class="text-base font-mono font-bold text-blue-700"><?php echo number_format($pool_hotel_fiyat, 2, ',', '.'); ?> <?php echo $pbSembol; ?></span></div>
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Otel Tahsilat</span><span class="text-base font-mono font-bold text-emerald-700"><?php echo number_format($pool_hotel_odenen, 2, ',', '.'); ?> <?php echo $pbSembol; ?></span></div>
            </div>
            <div class="bg-white p-3 rounded-lg shadow-sm border border-orange-200 grid grid-cols-2 gap-2">
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Yemek Toplam</span><span class="text-base font-mono font-bold text-orange-700"><?php echo number_format($pool_yemek_fiyat, 2, ',', '.'); ?> <?php echo $pbSembol; ?></span></div>
                <div><span class="text-gray-400 font-bold uppercase block text-[10px]">Havuz Yemek Tahsilat</span><span class="text-base font-mono font-bold text-amber-700"><?php echo number_format($pool_yemek_odenen, 2, ',', '.'); ?> <?php echo $pbSembol; ?></span></div>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="space-y-6">

<?php if ($secili_profil === 'Tumu'): ?>
                <div class="bg-yellow-50 border border-yellow-300 p-6 rounded-lg shadow-md text-center">
                    <p class="text-yellow-800 font-bold text-sm">Lutfen yeni katilimci eklemek icin yukaridan bir kongre secin.</p>
                </div>
<?php else:
$duzenlemeVar = isset($duzenlenecek['id']) && $duzenlenecek['id'] > 0;
$formKongre = $duzenlenecek['kongre'] ?? $secili_profil;
$duzenlenecekEkBilgiler = $duzenlenecek['ek_bilgiler'] ?? [];
?>
                <div class="bg-white p-5 rounded-lg shadow-md border">
                    <h2 class="text-sm font-bold mb-3 border-b pb-2 text-blue-600 flex justify-between items-center">
                        <span><?php echo $duzenlemeVar ? ' Katilimci Guncelle' : ' Yeni Katilimci (' . htmlspecialchars($secili_profil) . ')'; ?></span>
                    </h2>
                    <form method="POST" id="katilimciForm">
                        <input type="hidden" name="id" value="<?php echo $duzenlenecek['id'] ?? '0'; ?>">
                        <input type="hidden" name="kongre" value="<?php echo htmlspecialchars($formKongre); ?>">
                        <div class="space-y-3">
                            <div class="bg-blue-100 text-blue-900 p-2 rounded text-xs font-bold"> Kongre: <?php echo htmlspecialchars($formKongre); ?></div>
                            <div><label class="block text-xs font-semibold text-gray-700">Ad Soyad</label><input type="text" name="ad_soyad" required value="<?php echo htmlspecialchars($duzenlenecek['ad_soyad'] ?? ''); ?>" class="w-full p-2 border rounded text-sm"></div>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="hidden" name="unvan" value="">
                                <div><label class="block text-xs font-semibold text-gray-700">E-posta</label><input type="email" name="eposta" required value="<?php echo htmlspecialchars($duzenlenecek['eposta'] ?? ''); ?>" class="w-full p-2 border rounded text-sm"></div>
                                <div><label class="block text-xs font-semibold text-gray-700">Telefon</label><input type="text" name="telefon" value="<?php echo htmlspecialchars($duzenlenecek['telefon'] ?? ''); ?>" class="w-full p-2 border rounded text-sm"></div>
                            </div>
                            <input type="hidden" name="firma_kurum" value="">

                            <!-- Ek Bilgi Dinamik Alan -->
                            <div class="bg-gray-50 p-3 rounded border border-gray-200 space-y-2">
                                <span class="block text-xs font-bold text-gray-700 uppercase"> Ek Bilgiler</span>
                                <div id="ek-bilgi-container" class="space-y-1">
                                    <?php if (!empty($duzenlenecekEkBilgiler)): foreach ($duzenlenecekEkBilgiler as $eb): ?>
                                    <div class="ek-bilgi-row flex gap-1 items-center">
                                        <input type="text" name="ek_etiket[]" value="<?php echo htmlspecialchars($eb['etiket'] ?? ''); ?>" placeholder="Baslik (Orn: Oda No)" class="flex-1 p-1 border text-xs rounded">
                                        <input type="text" name="ek_deger[]" value="<?php echo htmlspecialchars($eb['deger'] ?? ''); ?>" placeholder="Deger" class="flex-1 p-1 border text-xs rounded">
                                        <button type="button" onclick="this.closest('.ek-bilgi-row').remove()" class="text-red-500 font-bold px-1 text-sm">X</button>
                                    </div>
                                    <?php endforeach; else: ?>
                                    <div class="ek-bilgi-row flex gap-1 items-center">
                                        <input type="text" name="ek_etiket[]" placeholder="Baslik (Orn: Oda No)" class="flex-1 p-1 border text-xs rounded">
                                        <input type="text" name="ek_deger[]" placeholder="Deger" class="flex-1 p-1 border text-xs rounded">
                                        <button type="button" onclick="this.closest('.ek-bilgi-row').remove()" class="text-red-500 font-bold px-1 text-sm">X</button>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <button type="button" onclick="addEkBilgiRow()" class="text-blue-600 text-xs font-bold hover:underline">+ Bilgi Ekle</button>
                            </div>

                            <!-- Otel Rezervasyon & Finans + Kayit Turu -->
                            <div class="bg-blue-50/50 p-3 rounded border border-blue-200 space-y-2">
                                <span class="block text-xs font-bold text-blue-900 uppercase"> Otel Rezervasyon & Finans</span>

                                <div class="bg-indigo-50/80 p-2 rounded border border-indigo-200 space-y-1">
                                    <label class="block text-[10px] font-bold text-gray-600">Kayit Turu</label>
                                    <div class="flex gap-1 items-center">
                                        <select name="kayit_turu" onchange="kayitTuruDegisti(this)" class="flex-1 p-1.5 border text-xs bg-white rounded font-mono">
                                            <option value="">-- Secin --</option>
                                            <?php
                                            $bugunKT = date('Y-m-d');
                                            foreach ($kayitTurleri as $kt):
                                                $eskiF = $kt['fiyat'] ?? 0;
                                                $erkenF = $kt['erken_fiyat'] ?? $eskiF;
                                                $standartF = $kt['standart_fiyat'] ?? $eskiF;
                                                $gecF = $kt['gec_fiyat'] ?? $eskiF;
                                                $ktBasla = $kt['baslangic'] ?? '';
                                                $ktBit = $kt['bitis'] ?? '';
                                                if ($ktBasla && $bugunKT < $ktBasla) { $gF = $erkenF; $donem = 'Erken'; }
                                                elseif ($ktBit && $bugunKT > $ktBit) { $gF = $gecF; $donem = 'Gec'; }
                                                else { $gF = $standartF; $donem = 'Standart'; }
                                            ?>
                                            <option value="<?php echo htmlspecialchars($kt['ad']); ?>"
                                                data-erken-fiyat="<?php echo $erkenF; ?>"
                                                data-standart-fiyat="<?php echo $standartF; ?>"
                                                data-gec-fiyat="<?php echo $gecF; ?>"
                                                data-baslangic="<?php echo $ktBasla; ?>"
                                                data-bitis="<?php echo $ktBit; ?>"
                                                data-oda-tipi="<?php echo htmlspecialchars($kt['oda_tipi'] ?? ''); ?>"
                                                data-otel="<?php echo htmlspecialchars($kt['otel_adi'] ?? ''); ?>"
                                                <?php echo ($duzenlenecek['kayit_turu'] ?? '') === $kt['ad'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($kt['ad']); ?> - <?php echo htmlspecialchars($kt['oda_tipi'] ?? ''); ?> - <?php echo htmlspecialchars($kt['otel_adi'] ?? ''); ?> - [<?php echo $donem; ?>] <?php echo number_format($gF, 2, ',', '.'); ?> <?php echo $pbSembol; ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <label class="flex items-center gap-1 text-[10px] cursor-pointer whitespace-nowrap">
                                            <input type="checkbox" name="kayit_turu_ozel_fiyat" onchange="ozellestirToggle(this)" <?php echo ($duzenlenecek['kayit_turu_ozel_fiyat'] ?? false) ? 'checked' : ''; ?>>
                                            Ozellestir
                                        </label>
                                    </div>
                                    <input type="hidden" name="kayit_turu_fiyat" id="kayit_turu_fiyat" value="<?php echo $duzenlenecek['kayit_turu_fiyat'] ?? 0; ?>">
                                </div>

                                <input type="hidden" name="konaklama_durumu" value="Var">
                                <div class="grid grid-cols-3 gap-2">
                                    <div><label class="block text-[11px]">Odeme</label><select name="odeme_tipi" class="w-full p-1 border text-xs"><option>Kredi Karti</option><option>Havale</option><option>Nakit</option></select></div>
                                    <div><label class="block text-[11px]">Otel Toplam (<?php echo $pbSembol; ?>)</label><input type="number" step="0.01" name="toplam_fiyat" id="toplam_fiyat" value="<?php echo $duzenlenecek['toplam_fiyat']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                    <div><label class="block text-[11px]">Odenen (<?php echo $pbSembol; ?>)</label><input type="number" step="0.01" name="odenen" value="<?php echo $duzenlenecek['odenen']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                </div>
                                <div id="otel-detay-alani" class="space-y-2">
                                    <div class="grid grid-cols-2 gap-2">
                                        <div><label class="block text-[11px]">Oda Tipi</label>
                                            <select name="oda_tipi" onchange="odaFiyatGuncelle(this)" class="w-full p-1 border text-xs bg-white rounded font-mono">
                                                <option value="">-- Oda Secin --</option>
                                                <?php
                                                $odaListesi = !empty($odaKontenjan) ? $odaKontenjan : $oda_tipleri;
                                                foreach ($odaListesi as $oAdi => $oData):
                                                    if (is_numeric($oAdi) && is_array($oData)) { $oAdi = $oData['ad'] ?? ''; $oFiyat = $oData['fiyat'] ?? 0; $oKisi = $oData['kisi'] ?? 1; }
                                                    elseif (is_array($oData)) { $oFiyat = $oData['fiyat'] ?? 0; $oKisi = $oData['kisi'] ?? 1; }
                                                    else { $oFiyat = 0; $oKisi = 1; $oAdi = is_string($oData) ? $oData : ($oData['ad'] ?? $oAdi); }
                                                    if (empty($oAdi)) continue;
                                                ?>
                                                <option value="<?php echo htmlspecialchars($oAdi); ?>" data-fiyat="<?php echo $oFiyat; ?>" data-kisi="<?php echo $oKisi; ?>" <?php echo (($duzenlenecek['oda_tipi'] ?? '') === $oAdi) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($oAdi); if ($oFiyat > 0) echo ' - ' . number_format($oFiyat, 2, ',', '.') . ' ' . $pbSembol; ?>
                                                </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div><label class="block text-[11px]">Otel</label>
                                            <select name="otel_adi" id="otel_adi_sec" class="w-full p-1 border text-xs">
                                                <?php $secOtel = $duzenlenecek['otel_adi'] ?? ''; ?>
                                                <option value="<?php echo htmlspecialchars($seciliKongreAyar['otel_adi'] ?? 'Ana Otel'); ?>" <?php echo ($secOtel === ($seciliKongreAyar['otel_adi'] ?? 'Ana Otel')) ? 'selected' : ''; ?>><?php echo htmlspecialchars($seciliKongreAyar['otel_adi'] ?? 'Ana Otel'); ?></option>
                                                <?php foreach (($seciliKongreAyar['yan_oteller'] ?? []) as $yo): ?>
                                                <option value="<?php echo htmlspecialchars($yo['ad']); ?>" <?php echo ($secOtel === $yo['ad']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($yo['ad']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <div><label class="block text-[11px]">Giris Tarihi</label><input type="date" name="check_in_tarihi" value="<?php echo htmlspecialchars($duzenlenecek['check_in_tarihi'] ?? ''); ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                        <div><label class="block text-[11px]">Cikis Tarihi</label><input type="date" name="check_out_tarihi" value="<?php echo htmlspecialchars($duzenlenecek['check_out_tarihi'] ?? ''); ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                    </div>
                                </div>
                                <div id="refakatci-alani" class="hidden">
                                    <label class="block text-[11px]">Refakatci (Odayi Paylasan)</label>
                                    <input type="text" name="refakatci_ad_soyad" value="<?php echo htmlspecialchars($duzenlenecek['refakatci_ad_soyad'] ?? ''); ?>" placeholder="Refakatci ad soyad" class="w-full p-1 border rounded text-xs font-mono">
                                </div>
                            </div>

                            <!-- Transfer -->
                            <div class="bg-teal-50/70 p-3 rounded border border-teal-200 space-y-2">
                                <span class="block text-xs font-bold text-teal-900 uppercase"> Transfer Arac Bilgileri</span>
                                <select name="transfer_arac" onchange="transferFiyatGuncelle(this)" class="w-full p-2 border text-xs bg-white rounded font-mono">
                                    <option value="">-- Transfer Istemiyor --</option>
                                    <?php foreach ($transferAraclar as $ta): ?>
                                    <option value="<?php echo htmlspecialchars($ta['arac_turu']); ?>" data-ucret="<?php echo $ta['fiyat']; ?>" <?php echo ($duzenlenecek['transfer_arac'] ?? '') === $ta['arac_turu'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($ta['arac_turu']); ?> - <?php echo $ta['kapasite']; ?> Kisi - <?php echo number_format($ta['fiyat'], 2, ',', '.'); ?> <?php echo $pbSembol; ?>
                                        <?php if (!empty($ta['aciklama'])): ?>(<?php echo htmlspecialchars($ta['aciklama']); ?>)<?php endif; ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <input type="hidden" name="transfer_ucreti" id="transfer_ucreti" value="<?php echo $duzenlenecek['transfer_ucreti'] ?? 0; ?>">
                                <div>
                                    <label class="block text-[10px] font-bold text-gray-600">Not</label>
                                    <textarea name="transfer_notu" class="w-full p-1.5 border rounded text-xs" rows="1" placeholder="Orn: Ucus TK1234 ile geliyor"><?php echo htmlspecialchars($duzenlenecek['transfer_notu'] ?? ''); ?></textarea>
                                </div>
                            </div>

                            <!-- Yemek -->
                            <div class="bg-orange-50/70 p-3 rounded border border-orange-200 space-y-2">
                                <span class="block text-xs font-bold text-orange-900 uppercase"> Yemek Organizasyon & Finans</span>
                                <div class="bg-amber-100 text-amber-950 p-1.5 rounded border border-amber-300 text-[10px] font-semibold">
                                    Global Gala: <?php echo !empty($global_gala_tarih) ? date('d.m.Y', strtotime($global_gala_tarih)).' - '.$global_gala_saat : '<span class="text-red-600 font-bold">TANIMLANMADI</span>'; ?>
                                </div>
                                <div>
                                    <select name="yemek_durumu" class="bg-white border border-gray-300 p-2 rounded-lg text-sm w-full font-bold">
                                        <option value="Yok" <?php echo (($duzenlenecek['yemek_durumu'] ?? 'Yok') === 'Yok') ? 'selected' : ''; ?>>Yemek Kaydi Yok</option>
                                        <option value="Var" <?php echo (($duzenlenecek['yemek_durumu'] ?? '') === 'Var') ? 'selected' : ''; ?>>Gala Kaydi Var</option>
                                        <option value="Haber Bekleniyor" <?php echo (($duzenlenecek['yemek_durumu'] ?? '') === 'Haber Bekleniyor') ? 'selected' : ''; ?>>Haber Bekleniyor</option>
                                    </select>
                                </div>
                                <div class="bg-white/80 p-2 rounded border border-orange-200 text-[10px] space-y-1">
                                    <span class="font-bold text-purple-900 block"> Takip & Hatirlatma</span>
                                    <div class="flex gap-1">
                                        <div class="w-1/2"><label class="text-[9px] text-gray-500">Tarih</label><input type="date" name="yemek_hatirlatma_tarihi" value="<?php echo $duzenlenecek['yemek_hatirlatma_tarihi']??''; ?>" class="border rounded w-full p-1 font-mono bg-purple-50/30"></div>
                                        <div class="w-1/2"><label class="text-[9px] text-gray-500">Saat</label><input type="time" name="yemek_hatirlatma_saat" value="<?php echo $duzenlenecek['yemek_hatirlatma_saat']??'12:00'; ?>" class="border rounded w-full p-1 font-mono bg-purple-50/30"></div>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 gap-2">
                                    <div><label class="block text-[11px]">Tutar (<?php echo $pbSembol; ?>)</label><input type="number" step="0.01" name="yemek_tutari" value="<?php echo $duzenlenecek['yemek_tutari']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                    <div><label class="block text-[11px]">Odenen (<?php echo $pbSembol; ?>)</label><input type="number" step="0.01" name="yemek_odenen" value="<?php echo $duzenlenecek['yemek_odenen']??0; ?>" class="w-full p-1 border rounded text-xs font-mono"></div>
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="w-full bg-blue-600 text-white font-bold p-2 mt-4 rounded text-sm"> Kaydet</button>
                    </form>
                </div>
<?php endif; ?>

                <div class="bg-gradient-to-br from-red-50 to-rose-50 p-4 rounded-lg shadow-md border border-red-200">
                    <h3 class="text-xs font-bold text-red-900 flex items-center gap-1.5 mb-2"> Kongre No-Show Sinir Ayari</h3>
                    <form method="POST">
                        <input type="hidden" name="ayar_kaydet" value="1">
                        <div class="space-y-2">
                            <div><select name="target_kongre" required class="w-full p-1.5 border rounded text-xs bg-white font-bold text-red-900">
                                <?php if($secili_profil !== 'Tumu'): ?><option value="<?php echo htmlspecialchars($secili_profil); ?>"> <?php echo htmlspecialchars($secili_profil); ?></option><?php endif; ?>
                                <?php foreach($kongre_profilleri as $kng): ?><option value="<?php echo htmlspecialchars($kng); ?>"><?php echo htmlspecialchars($kng); ?></option><?php endforeach; ?>
                            </select></div>
                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div><label class="block text-[10px] font-bold text-gray-600 mb-0.5">Son Check-in</label><input type="date" name="noshow_tarih" required value="<?php echo htmlspecialchars($ayarlar['noshow'][$secili_profil]['tarih'] ?? ''); ?>" class="w-full p-1 border rounded bg-white font-mono"></div>
                                <div><label class="block text-[10px] font-bold text-gray-600 mb-0.5">Son Saat</label><input type="time" name="noshow_saat" required value="<?php echo htmlspecialchars($ayarlar['noshow'][$secili_profil]['saat'] ?? '12:00'); ?>" class="w-full p-1 border rounded bg-white font-mono"></div>
                            </div>
                            <button type="submit" class="w-full bg-red-600 hover:bg-red-700 text-white text-[11px] font-bold py-1.5 rounded shadow-sm"> No-Show Zaman Sinirini Kaydet</button>
                        </div>
                    </form>
                </div>

                <div class="bg-orange-50 p-4 rounded-lg shadow-md border border-orange-300">
                    <h3 class="text-xs font-bold text-orange-900 mb-2"> Global Gala Yonetimi & Kontenjani</h3>
                    <form method="POST">
                        <input type="hidden" name="yemek_kontenjan_kaydet" value="1">
                        <div class="space-y-2">
                            <div><label class="block text-[10px] font-bold text-gray-600">Hedef Kongre</label><select name="yemek_target_kongre" required class="w-full p-1 border text-xs bg-white font-bold"><option value="<?php echo $secili_profil; ?>"><?php echo $secili_profil; ?></option></select></div>
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="block text-[10px] font-bold text-gray-600">Gala Tarihi</label><input type="date" name="gala_tarihi_global" required value="<?php echo htmlspecialchars($global_gala_tarih); ?>" class="w-full p-1 border text-xs font-mono bg-white"></div>
                                <div><label class="block text-[10px] font-bold text-gray-600">Gala Saati</label><input type="time" name="gala_saati_global" required value="<?php echo htmlspecialchars($global_gala_saat); ?>" class="w-full p-1 border text-xs font-mono bg-white"></div>
                            </div>
                            <div><label class="block text-[10px] font-bold text-gray-600">Kontenjan (Kisi)</label><input type="number" name="yemek_limiti" value="<?php echo (int)$global_gala_limit; ?>" class="w-full p-1 border text-xs font-mono bg-white"></div>
                            <button type="submit" class="w-full bg-orange-600 hover:bg-orange-700 font-bold text-white text-xs py-1.5 rounded"> Global Gala Ayarlarini Kaydet</button>
                        </div>
                    </form>
                </div>

            </div>

            <div class="bg-white p-4 rounded-lg shadow-md border lg:col-span-2 overflow-hidden">
                <h2 class="text-sm font-bold mb-4 border-b pb-2 text-gray-700"> Kayitli Katilimci Havuzu (<?php echo htmlspecialchars($secili_profil); ?>)</h2>
                <div class="overflow-x-auto">
                    <table class="w-full text-xs text-left">
                        <thead>
                            <tr class="bg-gray-100 border-b text-gray-600 font-bold">
                                <th class="p-3">Katilimci Ad Soyad</th>
                                <th class="p-3">Konaklama</th>
                                <th class="p-3">Oda Tipi</th>
                                <th class="p-3">Transfer</th>
                                <th class="p-3 font-mono">Finans</th>
                                <th class="p-3 bg-orange-50/50">Yemek</th>
                                <th class="p-3 text-center">Islem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach(array_reverse($filtrelenmis_havuz) as $k):
                                $h_kalan = (float)($k['toplam_fiyat']??0) - (float)($k['odenen']??0);
                                $y_kalan = (float)($k['yemek_tutari']??0) - (float)($k['yemek_odenen']??0);
                                $sure_doldu_mu = false;
                                if (($k['yemek_durumu'] ?? '') === 'Haber Bekleniyor' && !empty($k['yemek_hatirlatma_tarihi'])) {
                                    if (strtotime(date('Y-m-d')) >= strtotime($k['yemek_hatirlatma_tarihi'])) $sure_doldu_mu = true;
                                }
                            ?>
                            <tr class="border-b hover:bg-gray-50 <?php echo $sure_doldu_mu ? 'bg-red-50/50' : ''; ?>">
                                <td class="p-3">
                                    <strong class="text-gray-800 text-sm"><?php echo htmlspecialchars($k['ad_soyad'] ?? ''); ?></strong><br>
                                    <span class="text-[11px] bg-purple-100 text-purple-800 font-bold px-1 rounded"> <?php echo htmlspecialchars($k['kongre'] ?? 'Belirtilmedi'); ?></span>
                                    <?php if (!empty($k['kayit_turu'])): ?><br><span class="text-[10px] text-indigo-600 font-semibold"> <?php echo htmlspecialchars($k['kayit_turu']); ?></span><?php endif; ?>
                                    <?php if (!empty($k['ek_bilgiler'])): foreach ($k['ek_bilgiler'] as $eb): ?>
                                    <br><span class="text-[9px] text-gray-500"><?php echo htmlspecialchars($eb['etiket'] ?? '') . ': ' . htmlspecialchars($eb['deger'] ?? ''); ?></span>
                                    <?php endforeach; endif; ?>
                                </td>
                                <td class="p-3">
                                    <?php echo htmlspecialchars($k['otel_adi'] ?? '-'); ?>
                                </td>
                                <td class="p-3">
                                    <?php echo htmlspecialchars($k['oda_tipi'] ?? '-'); ?>
                                </td>
                                <td class="p-3 text-teal-700 font-semibold text-[10px]">
                                    <?php if (!empty($k['transfer_arac'])): ?>
                                         <?php echo htmlspecialchars($k['transfer_arac']); ?>
                                        <?php if (!empty($k['transfer_ucreti'])): ?><br><span class="font-mono"><?php echo number_format($k['transfer_ucreti'], 2, ',', '.'); ?> <?php echo $pbSembol; ?></span><?php endif; ?>
                                        <?php if (!empty($k['transfer_notu'])): ?><br><span class="text-gray-500 font-normal">Not: <?php echo htmlspecialchars($k['transfer_notu']); ?></span><?php endif; ?>
                                    <?php else: ?><span class="text-gray-400">Yok</span><?php endif; ?>
                                </td>
                                <td class="p-3 font-mono text-[10px] space-y-0.5">
                                    <div class="text-gray-600">Odenen: <strong class="text-emerald-700"><?php echo number_format((float)($k['odenen']??0), 2, ',', '.'); ?> <?php echo $pbSembol; ?></strong></div>
                                    <div class="text-blue-900">Kalan: <strong><?php echo number_format($h_kalan, 2, ',', '.'); ?> <?php echo $pbSembol; ?></strong></div>
                                </td>
                                <td class="p-3 bg-orange-50/30 space-y-1 text-[10px]">
                                    <?php
                                    if (($k['yemek_durumu']??'Yok') == 'Var') {
                                        echo '<span class="bg-green-100 text-green-800 font-bold px-1.5 py-0.5 rounded block w-max"> Kayitli</span>';
                                        if (!empty($k['yemek_tutari'])) echo '<span class="block text-gray-600">Tutar: ' . number_format((float)($k['yemek_tutari']??0), 2, ',', '.') . ' ' . $pbSembol . '</span>';
                                        if (!empty($k['yemek_odenen'])) echo '<span class="block text-emerald-700">Odenen: ' . number_format((float)($k['yemek_odenen']??0), 2, ',', '.') . ' ' . $pbSembol . '</span>';
                                    } elseif (($k['yemek_durumu']??'Yok') == 'Haber Bekleniyor') {
                                        echo '<span class="bg-amber-100 text-amber-800 font-bold px-1.5 py-0.5 rounded block w-max animate-pulse"> Haber Bekleniyor</span>';
                                        if($sure_doldu_mu) echo '<span class="bg-red-600 text-white font-bold text-[9px] px-1 py-0.5 rounded block w-max animate-bounce shadow"> SURESI DOLDU!</span>';
                                    } else echo '<span class="text-gray-400">Yok</span>';
                                    ?>
                                </td>
                                <td class="p-3 text-center">
                                    <a href="kayit_konaklama.php?duzenle=<?php echo $k['id']; ?>" class="bg-amber-500 text-white px-2 py-0.5 rounded font-semibold hover:bg-amber-600">Duzenle</a>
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
    <script>
    function addEkBilgiRow() {
        var c = document.getElementById('ek-bilgi-container');
        var d = document.createElement('div'); d.className = 'ek-bilgi-row flex gap-1 items-center';
        d.innerHTML = '<input type="text" name="ek_etiket[]" placeholder="Baslik" class="flex-1 p-1 border text-xs rounded"><input type="text" name="ek_deger[]" placeholder="Deger" class="flex-1 p-1 border text-xs rounded"><button type="button" onclick="this.closest(\'.ek-bilgi-row\').remove()" class="text-red-500 font-bold px-1 text-sm">X</button>';
        c.appendChild(d);
    }
    function kayitTuruDegisti(sel) {
        var opt = sel.options[sel.selectedIndex];
        var erken = parseFloat(opt.getAttribute('data-erken-fiyat')) || 0;
        var standart = parseFloat(opt.getAttribute('data-standart-fiyat')) || 0;
        var gec = parseFloat(opt.getAttribute('data-gec-fiyat')) || 0;
        var baslangic = opt.getAttribute('data-baslangic') || '';
        var bitis = opt.getAttribute('data-bitis') || '';
        var odaTipi = opt.getAttribute('data-oda-tipi') || '';
        var otelAdi = opt.getAttribute('data-otel') || '';

        var bugun = new Date().toISOString().split('T')[0];
        var fiyat;
        if (baslangic && bugun < baslangic) { fiyat = erken; }
        else if (bitis && bugun > bitis) { fiyat = gec; }
        else { fiyat = standart; }

        document.getElementById('kayit_turu_fiyat').value = fiyat;

        var odaSelect = document.querySelector('select[name="oda_tipi"]');
        var otelSelect = document.getElementById('otel_adi_sec');
        if (odaSelect) {
            for (var i = 0; i < odaSelect.options.length; i++) {
                if (odaSelect.options[i].value === odaTipi) { odaSelect.value = odaTipi; break; }
            }
            odaFiyatGuncelle(odaSelect);
        }
        if (otelSelect) {
            for (var i = 0; i < otelSelect.options.length; i++) {
                if (otelSelect.options[i].value === otelAdi) { otelSelect.value = otelAdi; break; }
            }
        }
        if (!ozellestirAktif()) {
            document.getElementById('toplam_fiyat').value = fiyat;
            alanlariKilitle();
        }
    }
    function alanlariKilitle() {
        var odaS = document.querySelector('select[name="oda_tipi"]');
        var otelS = document.getElementById('otel_adi_sec');
        var fiyatI = document.getElementById('toplam_fiyat');
        if (odaS) odaS.disabled = true;
        if (otelS) otelS.disabled = true;
        if (fiyatI) fiyatI.readOnly = true;
    }
    function alanlariAc() {
        var odaS = document.querySelector('select[name="oda_tipi"]');
        var otelS = document.getElementById('otel_adi_sec');
        var fiyatI = document.getElementById('toplam_fiyat');
        if (odaS) odaS.disabled = false;
        if (otelS) otelS.disabled = false;
        if (fiyatI) fiyatI.readOnly = false;
    }
    function odaFiyatGuncelle(sel) {
        var opt = sel.options[sel.selectedIndex];
        var fiyat = opt.getAttribute('data-fiyat') || 0;
        if (fiyat > 0 && !ozellestirAktif()) document.getElementById('toplam_fiyat').value = fiyat;
        var kisi = parseInt(opt.getAttribute('data-kisi')) || 1;
        var refAlani = document.getElementById('refakatci-alani');
        if (refAlani) {
            if (kisi > 1 && sel.value) { refAlani.classList.remove('hidden'); }
            else { refAlani.classList.add('hidden'); }
        }
    }
    function transferFiyatGuncelle(sel) {
        var opt = sel.options[sel.selectedIndex];
        var ucret = opt.getAttribute('data-ucret') || 0;
        document.getElementById('transfer_ucreti').value = ucret;
    }
    function ozellestirToggle(cb) {
        if (cb.checked) { alanlariAc(); document.getElementById('toplam_fiyat').focus(); }
        else { kayitTuruDegisti(document.querySelector('select[name="kayit_turu"]')); }
    }
    function ozellestirAktif() {
        var cb = document.querySelector('input[name="kayit_turu_ozel_fiyat"]');
        return cb && cb.checked;
    }
    // Sayfa yuklenince ozellestir durumuna gore alanlari kilitle
    document.addEventListener('DOMContentLoaded', function() {
        if (!ozellestirAktif()) alanlariKilitle();
        var ilkOda = document.querySelector('select[name="oda_tipi"]');
        if (ilkOda) odaFiyatGuncelle(ilkOda);
    });
    </script>
</body>
</html>
