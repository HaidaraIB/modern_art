<?php
session_start();
// إفراغ محتويات الجلسة وحذفها
$_SESSION = [];
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
session_destroy();

// إعادة التوجيه لصفحة تسجيل الدخول
header('Location: login.php');
exit;
