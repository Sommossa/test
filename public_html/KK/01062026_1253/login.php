<?php
require 'db.php';

$hata = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $kullanici = trim($_POST['username']);
    $sifre = trim($_POST['password']);
    
    if (file_exists(KULLANICI_YOLU)) {
        $kullanicilar = json_decode(file_get_contents(KULLANICI_YOLU), true) ?: [];
        $login_basarili = false;
        
        foreach ($kullanicilar as $k) {
            // Kullanıcı adı eşleşmesi ve şifrenin MD5 kontrolü
            if ($k['kullanici_adi'] === $kullanici && $k['sifre'] === md5($sifre)) {
                $_SESSION['oturum_acik'] = true;
                $_SESSION['kullanici'] = $k['kullanici_adi'];
                $_SESSION['isim'] = $k['ad_soyad'];
                $login_basarili = true;
                break;
            }
        }
        
        if ($login_basarili) {
            header("Location: index.php");
            exit;
        } else {
            $hata = "Kullanıcı adı veya şifre hatalı!";
        }
    } else {
        $hata = "Sistem yapılandırma hatası (Kullanıcı dosyası bulunamadı).";
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Giriş Paneli - Kongre Kayıt</title>
    <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-gray-900 h-screen flex items-center justify-center">
    <div class="bg-white p-8 rounded-xl shadow-2xl w-full max-w-md">
        <div class="text-center mb-6">
            <h2 class="text-2xl font-bold text-gray-800">Kongre Yönetim Sistemi</h2>
            <p class="text-gray-500 text-sm mt-1">Lütfen yetkili bilgileri ile giriş yapın.</p>
        </div>
        
        <?php if($hata): ?>
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-2 rounded text-sm mb-4 font-medium text-center">
                ❌ <?php echo $hata; ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="space-y-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Kullanıcı Adı</label>
                <input type="text" name="username" required class="w-full p-2.5 border rounded-lg focus:ring-2 focus:ring-blue-500 outline-none">
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-1">Şifre</label>
                <input type="password" name="password" required class="w-full p-2.5 border rounded-lg focus:ring-2 focus:ring-blue-500 outline-none">
            </div>
            <button type="submit" class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold p-3 rounded-lg transition-colors mt-2">
                Sisteme Giriş Yap
            </button>
        </form>
    </div>
</body>
</html>