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

// إحصائيات المعدات
$totalEq = $pdo->query("SELECT COUNT(*) FROM equipment")->fetchColumn();
$availableCount = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE status=?");
$availableCount->execute(['متوفرة']);
$availableCount = $availableCount->fetchColumn();

$borrowedCount = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE status=?");
$borrowedCount->execute(['معارة']);
$borrowedCount = $borrowedCount->fetchColumn();

$brokenCount = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE status=?");
$brokenCount->execute(['تالفة']);
$brokenCount = $brokenCount->fetchColumn();

$maintenanceCount = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE status=?");
$maintenanceCount->execute(['تحت الصيانة']);
$maintenanceCount = $maintenanceCount->fetchColumn();

// آخر 10 عمليات إعارة/إرجاع
$opsStmt = $pdo->prepare("
    SELECT eh.id, e.name AS equipment_name, e.serial_number, u.name AS user_name, eh.check_out_date, eh.check_in_date, eh.status, o.order_number
    FROM equipment_history eh
    LEFT JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN users u ON eh.user_id = u.id
    LEFT JOIN orders o ON eh.order_id = o.id
    ORDER BY eh.check_out_date DESC
    LIMIT 10
");
$opsStmt->execute();
$operations = $opsStmt->fetchAll();

// المعدات المتأخرة في الإرجاع (للتنبيه)
$delayedEquipment = $pdo->prepare("
    SELECT COUNT(*) 
    FROM equipment_history eh
    JOIN orders o ON eh.order_id = o.id
    WHERE eh.check_in_date IS NULL AND o.end_date < NOW()
");
$delayedEquipment->execute();
$delayedCount = $delayedEquipment->fetchColumn();

// المعدات التالفة/الناقصة في آخر 7 أيام
$recentDamaged = $pdo->prepare("
    SELECT COUNT(*) 
    FROM equipment_history 
    WHERE status IN ('تالف', 'ناقص') AND check_in_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");
$recentDamaged->execute();
$recentDamagedCount = $recentDamaged->fetchColumn();

$page = basename($_SERVER['PHP_SELF']);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>لوحة تحكم مسؤول المخزن - إدارة معدات التصوير</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="../assets/app-global.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
<style>
body { 
    font-family: "Rubik", sans-serif; 
    background: white; 
    color: #333; 
    padding: 15px; 
    min-height: 100vh;
}
.container { 
    max-width: 1200px; 
    margin: auto; 
}
.stats-card { 
    background: white; 
    padding: 20px; 
    border-radius: 12px; 
    box-shadow: 0 0 12px rgba(0,0,0,0.15); 
    text-align: center; 
    color: #444; 
    margin-bottom: 15px; 
    transition: all 0.3s ease;
    position: relative;
}
.stats-card:hover { 
    background: #f8f9fa; 
    color: #000; 
    transform: translateY(-2px);
}
.stats-card i { 
    font-size: 42px; 
    margin-bottom: 10px; 
    color: #f9cb08; 
}
.stats-card h3 {
    font-size: 2.2rem;
    font-weight: 700;
    margin: 10px 0;
}
table { 
    background: white; 
    border-radius: 12px; 
    box-shadow: 0 0 12px rgba(0,0,0,0.15); 
    overflow: hidden; 
}
th, td { 
    text-align: center; 
    vertical-align: middle !important; 
    padding: 12px 8px;
}
th { 
    background: #f9cb08; 
    font-weight: 700; 
    color: #000; 
}
.section-title {
    background: white;
    padding: 15px 20px;
    border-radius: 12px;
    margin: 20px 0;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
}
.section-title h1, .section-title h2 {
    font-weight: 700;
    margin: 0;
}
.alert-badge {
    position: absolute;
    top: 10px;
    right: 10px;
    background: #dc3545;
    color: white;
    border-radius: 50%;
    width: 25px;
    height: 25px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: bold;
}
.alert {
    border-radius: 12px;
    box-shadow: 0 0 8px rgba(0,0,0,0.1);
}
.navbar {
    background: white !important;
}
.navbar .btn-outline-danger {
    color: black !important;
    border-color: black !important;
}
.navbar .btn-outline-danger:hover {
    background-color: black !important;
    color: white !important;
}
.navbar-brand {
    padding: 0;
}
.navbar-brand img {
    height: 60px;
    max-width: 250px;
    object-fit: contain;
}
.navbar-nav .nav-link i {
    color: #f9cb08;
    font-size: 1.3rem;
}
.navbar-toggler {
    border-color: black;
}
.navbar-toggler-icon {
    filter: invert(1);
}
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-light">
    <div class="container-fluid">
        <a class="navbar-brand text-dark fw-bold" href="dashboard.php">
            <img src="../assets/logo.png" alt="شعار الجهاز" />
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
            aria-controls="navbarNav" aria-expanded="false" aria-label="تبديل التنقل">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link <?= $page == 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة تحكم</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'equipment.php' ? 'active' : '' ?>" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'orders.php' ? 'active' : '' ?>" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'checkin.php' ? 'active' : '' ?>" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'checkout.php' ? 'active' : '' ?>" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'maintenance.php' ? 'active' : '' ?>" href="maintenance.php"><i class='bx bx-wrench'></i> الصيانة</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'reports.php' ? 'active' : '' ?>" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
            </ul>
            <span class="navbar-text me-3">مرحبا، <?= $userName ?></span>
            <a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
        </div>
    </div>
</nav>

<div class="container mt-4">

<div class="section-title">
    <h1 class="mb-0">لوحة تحكم مسؤول المخزن</h1>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-2">
        <div class="stats-card">
            <i class='bx bx-package'></i>
            <h3><?= $totalEq ?></h3>
            <p>إجمالي المعدات</p>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="stats-card">
            <i class='bx bx-check-square'></i>
            <h3><?= $availableCount ?></h3>
            <p>المعدات المتوفرة</p>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="stats-card">
            <?php if ($delayedCount > 0): ?>
                <span class="alert-badge"><?= $delayedCount ?></span>
            <?php endif; ?>
            <i class='bx bx-time'></i>
            <h3><?= $borrowedCount ?></h3>
            <p>المعدات المعارة</p>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="stats-card">
            <?php if ($recentDamagedCount > 0): ?>
                <span class="alert-badge"><?= $recentDamagedCount ?></span>
            <?php endif; ?>
            <i class='bx bx-error-circle'></i>
            <h3><?= $brokenCount ?></h3>
            <p>المعدات التالفة</p>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="stats-card">
            <i class='bx bx-wrench'></i>
            <h3><?= $maintenanceCount ?></h3>
            <p>تحت الصيانة</p>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="stats-card">
            <i class='bx bx-bell'></i>
            <h3><?= $delayedCount + $recentDamagedCount ?></h3>
            <p>التنبيهات</p>
        </div>
    </div>
</div>

<!-- تنبيهات سريعة -->
<?php if ($delayedCount > 0 || $recentDamagedCount > 0): ?>
<div class="row mb-4">
    <div class="col-12">
        <div class="alert alert-warning">
            <h5><i class='bx bx-bell'></i> تنبيهات هامة</h5>
            <?php if ($delayedCount > 0): ?>
                <p class="mb-1"><strong><?= $delayedCount ?></strong> معدة متأخرة في الإرجاع تحتاج متابعة</p>
            <?php endif; ?>
            <?php if ($recentDamagedCount > 0): ?>
                <p class="mb-1"><strong><?= $recentDamagedCount ?></strong> معدة تم تسجيلها كتالفة/ناقصة في آخر 7 أيام</p>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<section>
<div class="section-title">
    <h2 class="mb-0">آخر عمليات الاستلام والإرجاع</h2>
</div>
<div class="table-responsive">
<table class="table table-striped table-hover align-middle">
<thead>
<tr>
<th>المعدة</th>
<th>الرقم التسلسلي</th>
<th>رقم الأوردر</th>
<th>المسؤول/المستخدم</th>
<th>تاريخ الاستلام</th>
<th>تاريخ الإرجاع</th>
<th>الحالة</th>
</tr>
</thead>
<tbody>
<?php if ($operations): ?>
    <?php foreach ($operations as $op): ?>
        <tr>
            <td><?= e($op['equipment_name']) ?></td>
            <td><?= e($op['serial_number']) ?></td>
            <td><?= e($op['order_number'] ?? '-') ?></td>
            <td><?= e($op['user_name'] ?? 'غير معروف') ?></td>
            <td><?= e($op['check_out_date'] ? date('Y-m-d H:i', strtotime($op['check_out_date'])) : '-') ?></td>
            <td><?= e($op['check_in_date'] ? date('Y-m-d H:i', strtotime($op['check_in_date'])) : 'لم يُرجع بعد') ?></td>
            <td>
                <?php if ($op['status'] == 'تالف'): ?>
                    <span class="badge bg-danger"><?= e($op['status']) ?></span>
                <?php elseif ($op['status'] == 'ناقص'): ?>
                    <span class="badge bg-warning"><?= e($op['status']) ?></span>
                <?php else: ?>
                    <span class="badge bg-success"><?= e($op['status']) ?></span>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
<?php else: ?>
<tr><td colspan="7">لا توجد عمليات حتى الآن</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</section>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/app-global.js"></script>
</body>
</html>
