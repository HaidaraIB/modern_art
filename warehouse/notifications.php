<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'warehouse') {
  header('Location: ../login.php');
  exit;
}

function e($str) {
  return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

$userName = e($_SESSION['user_name']);
$page = basename($_SERVER['PHP_SELF']);

$notifications = [];

// - تجهيز التنبيهات (مثل سابقًا) --
$stmtDamaged = $pdo->prepare("SELECT COUNT(*) as count FROM equipment WHERE status = 'تالفة'");
$stmtDamaged->execute();
$damagedCount = $stmtDamaged->fetchColumn();
if ($damagedCount > 0) {
  $notifications[] = [
    'type' => 'warning',
    'icon' => 'bx-error-circle',
    'title' => 'معدات تالفة',
    'message' => "يوجد {$damagedCount} معدة تالفة تحتاج إلى صيانة.",
    'time' => date('Y-m-d H:i')
  ];
}

$stmtMaintenance = $pdo->prepare("SELECT COUNT(*) as count FROM equipment WHERE status = 'تحت الصيانة'");
$stmtMaintenance->execute();
$maintenanceCount = $stmtMaintenance->fetchColumn();
if ($maintenanceCount > 0) {
  $notifications[] = [
    'type' => 'info',
    'icon' => 'bx-wrench',
    'title' => 'معدات تحت الصيانة',
    'message' => "يوجد {$maintenanceCount} معدة تحت الصيانة حالياً.",
    'time' => date('Y-m-d H:i')
  ];
}

$stmtUpcoming = $pdo->prepare("SELECT COUNT(*) as count FROM orders WHERE start_date BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 24 HOUR)");
$stmtUpcoming->execute();
$upcomingCount = $stmtUpcoming->fetchColumn();
if ($upcomingCount > 0) {
  $notifications[] = [
    'type' => 'success',
    'icon' => 'bx-calendar-check',
    'title' => 'أوردرات قادمة',
    'message' => "يوجد {$upcomingCount} أوردر مجدول خلال 24 ساعة القادمة.",
    'time' => date('Y-m-d H:i')
  ];
}

$stmtPendingEdits = $pdo->prepare("SELECT COUNT(*) as count FROM order_edit_requests WHERE user_id = ? AND request_status = 'pending'");
$stmtPendingEdits->execute([$_SESSION['user_id']]);
$pendingEditsCount = $stmtPendingEdits->fetchColumn();

$stmtPendingDeletes = $pdo->prepare("SELECT COUNT(*) as count FROM order_delete_requests WHERE user_id = ? AND request_status = 'pending'");
$stmtPendingDeletes->execute([$_SESSION['user_id']]);
$pendingDeletesCount = $stmtPendingDeletes->fetchColumn();

$totalPending = $pendingEditsCount + $pendingDeletesCount;
if ($totalPending > 0) {
  $notifications[] = [
    'type' => 'primary',
    'icon' => 'bx-time-five',
    'title' => 'طلبات معلقة',
    'message' => "لديك {$totalPending} طلب(ات) تعديل أو حذف معلقة في انتظار موافقة الإدارة.",
    'time' => date('Y-m-d H:i')
  ];
}

if (empty($notifications)) {
  $notifications[] = [
    'type' => 'success',
    'icon' => 'bx-check-circle',
    'title' => 'كل شيء على ما يرام',
    'message' => 'لا توجد تنبيهات جديدة في الوقت الحالي.',
    'time' => date('Y-m-d H:i')
  ];
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>التنبيهات - مسؤول المخزن</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="../assets/app-global.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />

<style>
  body {
    background: #f9cb08;
    min-height: 100vh;
    font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
    color: #333;
    padding: 15px;
  }
  .container {
    max-width: 1100px;
    margin: auto;
  }
  .card {
    border-radius: 12px;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
    background: white;
    padding: 20px;
    margin-bottom: 25px;
  }
  .notification-item {
    border-left: 5px solid;
    padding: 15px;
    margin-bottom: 15px;
    border-radius: 8px;
    background: #fff;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
  }
  .notification-warning { border-color: #ffc107; }
  .notification-info { border-color: #0dcaf0; }
  .notification-success { border-color: #198754; }
  .notification-primary { border-color: #0d6efd; }
  .notification-icon {
    font-size: 28px;
    margin-left: 10px;
    float: right;
    color: inherit;
  }
  .notification-title {
    font-weight: 700;
    font-size: 1.3rem;
    margin-bottom: 5px;
  }
  .notification-message {
    margin-bottom: 5px;
    font-size: 1.1rem;
  }
  .notification-time {
    font-size: 0.85rem;
    color: #666;
  }
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-light" style="background-color:#f9cb08;">
  <div class="container-fluid">
    <a class="navbar-brand text-dark fw-bold" href="dashboard.php"><i class='bx bx-store'></i> مسؤول المخزن</a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
      <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
      <ul class="navbar-nav me-auto mb-2 mb-lg-0">
        <li class="nav-item"><a class="nav-link <?= $page == 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة تحكم</a></li>
        <li class="nav-item"><a class="nav-link <?= $page == 'equipment.php' ? 'active' : '' ?>" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
        <li class="nav-item"><a class="nav-link <?= $page == 'orders.php' ? 'active' : '' ?>" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a></li>
        <li class="nav-item"><a class="nav-link <?= $page == 'checkin.php' ? 'active' : '' ?>" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
        <li class="nav-item"><a class="nav-link <?= $page == 'checkout.php' ? 'active' : '' ?>" href="checkout.php"><i class='bx bx-log-out'></i> استلام المعدات</a></li>
        <li class="nav-item"><a class="nav-link <?= $page == 'maintenance.php' ? 'active' : '' ?>" href="maintenance.php"><i class='bx bx-wrench'></i> الصيانة</a></li>
        <li class="nav-item"><a class="nav-link active" href="notifications.php"><i class='bx bx-bell'></i> التنبيهات</a></li>
        <li class="nav-item"><a class="nav-link <?= $page == 'reports.php' ? 'active' : '' ?>" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
      </ul>
      <span class="navbar-text me-3"><?= $userName ?></span>
      <a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
    </div>
  </div>
</nav>

<div class="container mt-4">
  <h2 class="mb-4">التنبيهات والإشعارات</h2>

  <?php foreach ($notifications as $note): ?>
  <div class="notification-item notification-<?= $note['type'] ?>" >
    <i class="bx <?= $note['icon'] ?> notification-icon"></i>
    <div>
      <div class="notification-title"><?= e($note['title']) ?></div>
      <div class="notification-message"><?= e($note['message']) ?></div>
      <div class="notification-time"><?= e($note['time']) ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/app-global.js"></script>

</body>
</html>
