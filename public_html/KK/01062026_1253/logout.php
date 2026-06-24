<?php
require 'db.php';

// Tüm oturum değişkenlerini boşalt
$_SESSION = array();

// Eğer oturum çerezleri varsa tarayıcıdan tamamen sil
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

// Oturumu sunucuda tamamen yok et
session_destroy();

// Kullanıcıyı login.php'ye yönlendir
header("Location: login.php");
exit();