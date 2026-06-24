<?php
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Güvenli klasör yolları
define('VERI_YOLU', dirname(__DIR__, 2) . '/kk_veri/veriler.json');
define('KULLANICI_YOLU', dirname(__DIR__, 2) . '/kk_veri/kullanicilar.json');
define('AYAR_YOLU', dirname(__DIR__, 2) . '/kk_veri/ayarlar.json');
define('ODA_YOLU', dirname(__DIR__, 2) . '/kk_veri/odalar.json'); // Yeni Oda Tipleri Dosyası

// Katılımcı Verilerini Getir
function verileriGetir() {
    if (!file_exists(VERI_YOLU)) return [];
    $json = file_get_contents(VERI_YOLU);
    return json_decode($json, true) ?: [];
}

// Katılımcı Verilerini Kaydet
function verileriKaydet($data) {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    file_put_contents(VERI_YOLU, $json);
}

// Genel Sistem Ayarlarını Getir
function ayarlariGetir() {
    if (!file_exists(AYAR_YOLU)) {
        return ["global_noshow_tarih" => "", "global_noshow_saat" => "12:00"];
    }
    return json_decode(file_get_contents(AYAR_YOLU), true) ?: ["global_noshow_tarih" => "", "global_noshow_saat" => "12:00"];
}

// Genel Sistem Ayarlarını Kaydet
function ayarlariKaydet($data) {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    file_put_contents(AYAR_YOLU, $json);
}

// Dynamic Oda Tiplerini Getir (Eğer dosya yoksa varsayılanları oluşturur)
function odaTipleriniGetir() {
    if (!file_exists(ODA_YOLU)) {
        $varsayilan = [
            ["id" => 1, "ad" => "Single (Tek Kişilik)"],
            ["id" => 2, "ad" => "Double (Çift Kişilik)"]
        ];
        odaTipleriniKaydet($varsayilan);
        return $varsayilan;
    }
    return json_decode(file_get_contents(ODA_YOLU), true) ?: [];
}

// Dynamic Oda Tiplerini Kaydet
function odaTipleriniKaydet($data) {
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    file_put_contents(ODA_YOLU, $json);
}

// Kongre Genel Ayarlarını Getir
function kongreAyarlariniGetir() {
    $ayarlar = ayarlariGetir();
    return $ayarlar['kongreler'] ?? [];
}

function getKongreAyarlari() {
    $ayarlar = ayarlariGetir();
    $kongreler = $ayarlar['kongreler'] ?? [];
    $aktif = '';
    if (!empty($kongreler)) {
        $keys = array_keys($kongreler);
        $aktif = $keys[0];
    }
    return [
        'aktif_kongre_id' => $aktif,
        'kongreler' => $kongreler
    ];
}

// Kongre Genel Ayarlarını Kaydet
function kongreAyarlariniKaydet($kongre_adi, $data) {
    $ayarlar = ayarlariGetir();
    if (!isset($ayarlar['kongreler'])) $ayarlar['kongreler'] = [];
    $ayarlar['kongreler'][$kongre_adi] = $data;
    ayarlariKaydet($ayarlar);
}

function saveKongreAyarlari($tumAyarlar) {
    $ayarlar = ayarlariGetir();
    $ayarlar['kongreler'] = $tumAyarlar['kongreler'] ?? [];
    $ayarlar['aktif_kongre_id'] = $tumAyarlar['aktif_kongre_id'] ?? '';
    ayarlariKaydet($ayarlar);
    return true;
}

// Kongre Ayarını Sil
function kongreAyariniSil($kongre_adi) {
    $ayarlar = ayarlariGetir();
    if (isset($ayarlar['kongreler'][$kongre_adi])) {
        unset($ayarlar['kongreler'][$kongre_adi]);
        ayarlariKaydet($ayarlar);
    }
}

// Kongre Adlarını Listele (veriler.json'dan dinamik)
function kongreAdlariniListele() {
    $veriler = verileriGetir();
    $kongreler = [];
    foreach ($veriler as $k) {
        $kongre_adi = trim($k['kongre'] ?? 'Belirtilmedi');
        if (!in_array($kongre_adi, $kongreler)) $kongreler[] = $kongre_adi;
    }
    sort($kongreler);
    return $kongreler;
}

// Güvenlik Kilidi
function oturumKontrol() {
    header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
    header("Cache-Control: post-check=0, pre-check=0", false);
    header("Pragma: no-cache");
    header("Expires: Sat, 26 Jul 1997 05:00:00 GMT");

    if (!isset($_SESSION['oturum_acik']) || $_SESSION['oturum_acik'] !== true) {
        header("Location: login.php");
        exit(); 
    }
}
?>
