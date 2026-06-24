<?php
require 'db.php';

// Güvenlik Önlemi: Tarayıcıdan birisi kazara bu linke tıklarsa 
// etkinlik ortasında herkesi yanlışlıkla No-Show yapmasın diye gizli bir anahtar (token) ekleyelim.
$gizli_anahtar = "kongre2026"; 

if (!isset($_GET['token']) || $_GET['token'] !== $gizli_anahtar) {
    die("Yetkisiz erişim! Geçerli bir güvenlik tokeni gerekli.");
}

try {
    // Durumu hala 'Bekleniyor' olan (yani kayıt masasına uğramamış) herkesi 'No-Show' yapıyoruz.
    // Konaklama durumu 'Var' olanlar dahil edilir, böylece otelde boşa çıkan oda takibi kolaylaşır.
    $stmt = $pdo->query("UPDATE katilimcilar SET durum = 'No-Show' WHERE durum = 'Bekleniyor'");
    
    echo "Sistem başarıyla güncellendi. Toplam " . $stmt->rowCount() . " kişi No-Show olarak işaretlendi.";
} catch (\PDOException $e) {
    echo "Hata oluştu: " . $e->getMessage();
}
?>