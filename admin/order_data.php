<?php
require_once '../config.php';

header('Content-Type: application/json; charset=utf-8');

$order_number = $_GET['order_number'] ?? '';
if (!$order_number) {
    echo json_encode(['error' => 'رقم الأوردر غير محدد']);
    exit;
}

// جلب معلومات الأوردر
$stmtOrder = $pdo->prepare("SELECT id, photographer_id FROM orders WHERE order_number = ?");
$stmtOrder->execute([$order_number]);
$order = $stmtOrder->fetch(PDO::FETCH_ASSOC);

if (!$order) {
    echo json_encode(['error' => 'الأوردر غير موجود']);
    exit;
}

// جلب معدات الأوردر
$stmtEq = $pdo->prepare("
    SELECT e.id, e.name, e.serial_number
    FROM order_equipment oe
    JOIN equipment e ON oe.equipment_id = e.id
    WHERE oe.order_id = ?
");
$stmtEq->execute([$order['id']]);
$equipments = $stmtEq->fetchAll(PDO::FETCH_ASSOC);

// جلب جميع المصورين النشطين
$stmtPhotographers = $pdo->query("SELECT id, name FROM photographers WHERE status='نشط' ORDER BY name ASC");
$photographers = $stmtPhotographers->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'order' => $order,
    'equipments' => $equipments,
    'photographers' => $photographers
], JSON_UNESCAPED_UNICODE);
