<?php
require 'db.php';
$id = (int)($_GET['id'] ?? 0);
$katilimcilar = verileriGetir();
$k = null;

foreach ($katilimcilar as $item) {
    if ($item['id'] == $id) { $k = $item; break; }
}
if (!$k) { die("Katılımcı bulunamadı."); }

// =======================================================
// 📐 YAKA KARTI BOYUT AYARLARI
// =======================================================
$kart_genislik  = "105";  // mm cinsinden genişlik
$kart_yukseklik = "140";  // mm cinsinden yükseklik
$ust_bosluk      = "70";  // İsimlerin yukarıdan boşluğu (mm)

// =======================================================
// 🔳 KAREKOD (QR CODE) AYARLARI
// =======================================================
$karekod_aktif = true; // Karekod görünsün mü? (true: Evet, false: Hayır)

/**
 * Karekodun ne olarak çalışmasını istiyorsanız aşağıdaki seçeneklerden BİRİNİ aktif edin, 
 * diğerlerinin başına // koyarak pasif yapın.
 */

// Seçenek A: Bir web sitesi linkine gitsin (Örn: Dijital Program veya Anket)
//$qr_icerik = "https://www.egekongre.com/program.html?user=" . $id;

// Seçenek B: Okutan kişinin telefonuna direkt Kartvizit / Rehbere Kaydetme bilgisi gelsin (vCard)
// $qr_icerik = "BEGIN:VCARD\nVERSION:3.0\nN:" . $k['ad_soyad'] . "\nORG:" . $k['firma_kurum'] . "\nTITLE:" . $k['unvan'] . "\nEMAIL:" . $k['eposta'] . "\nEND:VCARD";

// Seçenek C: Sadece Katılımcının ID numarasını veya Durumunu içersin (Kapı kontrolü için)
// $qr_icerik = "KONGRE2026-ID-" . $k['id'];

// Karekod okutulduğunda kişinin Adını, Firmasını ve Unvanını düz metin olarak gösterir
//$qr_icerik = $k['ad_soyad'] . " - " . $k['firma_kurum'] . " - " . $k['unvan'];
$qr_icerik = $k['ad_soyad'];

// Türkçe karakterleri ve boşlukları URL formatına güvenli şekilde çeviren yeni satır:
$qr_url = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qr_icerik) . "&choe=UTF-8";
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Yaka Kartı Baskı - <?php echo htmlspecialchars($k['ad_soyad']); ?></title>
    <style>
        body { 
            background: #f3f4f6; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; 
            margin: 0; padding: 40px 20px; display: flex; flex-direction: column; align-items: center; justify-content: center;
        }
        .no-print-container {
            background: white; padding: 30px; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1);
            text-align: center; margin-bottom: 20px; max-width: 420px; width: 100%;
        }
        .btn {
            background: #2563eb; color: white; border: none; padding: 10px 20px; 
            font-weight: bold; border-radius: 6px; cursor: pointer; text-decoration: none; display: inline-block; margin: 5px;
        }
        .btn-secondary { background: #4b5563; }
        .badge-preview-title { color: #4b5563; font-size: 14px; margin-top: 10px; font-weight: bold; margin-bottom: 5px;}

        /* =======================================================
           📐 DİNAMİK KART VE KAREKOD YERLEŞİMİ
           ======================================================= */
        .badge-box { 
            width: <?php echo $kart_genislik; ?>mm; 
            height: <?php echo $kart_yukseklik; ?>mm; 
            background: white; border: 2px dashed #3b82f6; border-radius: 4px; box-sizing: border-box;
            padding-top: <?php echo $ust_bosluk; ?>mm; text-align: center; overflow: hidden;
            position: relative; /* Karekodu konumlandırmak için */
        }

       .name { font-size: 34pt; font-weight: bold; text-transform: uppercase; margin-bottom: 1mm; color: #000; padding: 0 5mm; }
        .unvan { font-size: 18pt; color: #444; margin-bottom: 1mm; }
        .firma { font-size: 12pt; font-weight: bold; color: #000; }

        /* Karekodun Kart Üzerindeki Konumu (Sağ Alt Köşe) */
        .qr-code {
            position: absolute;
            bottom: 10mm;
            right: 10mm;
            width: 18mm;
            height: 18mm;
        }

        @media print {
            body, .no-print-container, .badge-preview-title { background: none !important; padding: 0 !important; margin: 0 !important; }
            .no-print-container, .badge-preview-title { display: none !important; }
            .badge-box { 
                display: block !important; border: none !important;
                width: <?php echo $kart_genislik; ?>mm !important; height: <?php echo $kart_yukseklik; ?>mm !important;
                position: absolute; top: 0; left: 0; background: transparent !important;
            }
            @page { size: <?php echo $kart_genislik; ?>mm <?php echo $kart_yukseklik; ?>mm; margin: 0 !important; }
        }
    </style>
</head>
<body>

    <div class="no-print-container">
        <h2 style="margin-top:0; color:#1f2937;">Yaka Kartı Basılıyor</h2>
        <p style="color:#4b5563; font-size: 14px;">Karekod Modu: <strong>Aktif</strong></p>
        <button onclick="window.print()" class="btn">Yazdır</button> 
        <a href="index.php" class="btn btn-secondary">Masa Listesine Dön</a>
    </div>

    <div class="badge-preview-title">Baskı Önizlemesi</div>
    
    <div class="badge-box">
        <div class="name"><?php echo htmlspecialchars($k['ad_soyad']); ?></div>
        <div class="unvan"><?php echo htmlspecialchars($k['unvan'] ?: 'Katılımcı'); ?></div>
        <div class="firma"><?php echo htmlspecialchars($k['firma_kurum']); ?></div>
        
        <?php if ($karekod_aktif): ?>
            <img class="qr-code" src="<?php echo $qr_url; ?>" alt="QR Code">
        <?php endif; ?>
    </div>

    <script>
    window.onload = function() { 
        // Süreyi 1500ms (1.5 saniye) yaparak karekodun yüklenmesini garanti altına alıyoruz
        setTimeout(function(){ window.print(); }, 1500); 
    };
    window.onafterprint = function() { 
        window.location.href = 'index.php'; 
    };
</script>
</body>
</html>