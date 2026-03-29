<?php
// تفعيل عرض الأخطاء لتشخيص المشاكل أثناء التطوير
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require_once '../config.php';

header('Content-Type: application/json');

// التحقق من صلاحيات المستخدم (تأكد أن الخاصية user_role مخزنة بصحيح في الجلسة)
session_start();
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['error' => 'غير مصرح لك بالوصول']);
    exit;
}

$order_number = $_GET['order_number'] ?? '';

if (!$order_number) {
    echo json_encode(['error' => 'رقم الأوردر فارغ']);
    exit;
}

try {
    // جلب بيانات الأوردر (المصور المرتبط ورقم الأوردر)
    $stmt = $pdo->prepare("SELECT id, photographer_id, client_name FROM orders WHERE order_number = ?");
    $stmt->execute([$order_number]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        echo json_encode(['error' => 'رقم الأوردر غير موجود']);
        exit;
    }

    // جلب المعدات المرتبطة
    $stmtEq = $pdo->prepare("SELECT equipment_id FROM order_equipment WHERE order_id = ?");
    $stmtEq->execute([$order['id']]);
    $equipment_ids = $stmtEq->fetchAll(PDO::FETCH_COLUMN);

    echo json_encode([
        'photographer_id' => $order['photographer_id'],
        'client_name' => $order['client_name'],
        'equipment_ids' => $equipment_ids,
    ]);
} catch (Exception $e) {
    // عند وجود خطأ في الاستعلامات يظهر الرسالة بالتفصيل أثناء التطوير
    echo json_encode(['error' => 'حدث خطأ في جلب البيانات: ' . $e->getMessage()]);
}
