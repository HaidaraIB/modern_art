<?php
require_once 'config.php';

// تأكد من عدم إعادة إنشاء المستخدم بعد إنشائه
$adminEmail = 'admin@example.com'; // يمكنك تعديل البريد هنا إذا تريد
$adminName = 'Admin';
$adminPasswordPlain = '12345678';
$adminRole = 'admin';

try {
    // تحقق إذا المستخدم موجود مسبقاً
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$adminEmail]);
    $exists = $stmt->fetch();

    if ($exists) {
        echo "مستخدم الأدمن موجود مسبقًا.";
        exit;
    }

    // تشفير كلمة المرور
    $hashedPassword = password_hash($adminPasswordPlain, PASSWORD_DEFAULT);

    // إضافة المستخدم الأدمن
    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
    $stmt->execute([$adminName, $adminEmail, $hashedPassword, $adminRole]);

    echo "تم إنشاء مستخدم الأدمن بنجاح.<br>";
    echo "البريد: {$adminEmail} <br>";
    echo "كلمة المرور: {$adminPasswordPlain}";

} catch (Exception $e) {
    echo "حدث خطأ: " . $e->getMessage();
}
