<?php
session_start();

// التأكد من تسجيل الدخول
if (isset($_SESSION['user_role'])) {
    if ($_SESSION['user_role'] === 'admin') {
        header('Location: admin/dashboard.php');
        exit;
    } elseif ($_SESSION['user_role'] === 'warehouse') {
        header('Location: warehouse/dashboard.php');
        exit;
    }
}

// إذا لم يكن مسجلاً يتم إعادة التوجيه إلى صفحة تسجيل الدخول
header('Location: login.php');
exit;
