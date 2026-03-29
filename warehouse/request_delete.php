<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'warehouse') {
    header('Location: ../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $equipmentId = (int)$_POST['equipment_id'];

    // تحقق من وجود طلب حذف سابق
    $stmtCheck = $pdo->prepare("
        SELECT id FROM equipment_delete_requests 
        WHERE equipment_id = ? AND request_status = 'pending'
    ");
    $stmtCheck->execute([$equipmentId]);

    if ($stmtCheck->fetch()) {
        $_SESSION['error'] = "هناك طلب حذف سابق لهذه المعدة ما زال قيد الانتظار.";
    } else {
        $stmt = $pdo->prepare("INSERT INTO equipment_delete_requests 
            (equipment_id, request_status, created_at) 
            VALUES (?, 'pending', NOW())"
        );
        if ($stmt->execute([$equipmentId])) {
            $_SESSION['success'] = "تم إرسال طلب الحذف للمراجعة من قبل الأدمن.";
        } else {
            $_SESSION['error'] = "فشل إرسال طلب الحذف.";
        }
    }

    header("Location: equipment.php");
    exit;
}