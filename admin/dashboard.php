<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('Location: ../login.php');
    exit;
}

function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

$userName = e($_SESSION['user_name']);

// معالجة حذف التنبيه
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_alert'])) {
    $alert_id = (int)$_POST['alert_id'];
    $alert_type = $_POST['alert_type'];

    // إدراج التنبيه المحذوف في جدول dismissed_alerts لتجنب إظهاره مرة أخرى
    $stmtDismiss = $pdo->prepare("INSERT INTO dismissed_alerts (alert_type, alert_id, dismissed_at) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE dismissed_at = NOW()");
    $stmtDismiss->execute([$alert_type, $alert_id]);

    header("Location: dashboard.php");
    exit;
}

// إحصائيات المعدات مع دمج التالفة والناقصة في بطاقة واحدة
$totalEq = $pdo->query("SELECT COUNT(*) FROM equipment")->fetchColumn();

$availableCount = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE status=?");
$availableCount->execute(['متوفرة']);
$availableCount = $availableCount->fetchColumn();

$borrowedCount = $pdo->prepare("SELECT COUNT(*) FROM equipment WHERE status=?");
$borrowedCount->execute(['معارة']);
$borrowedCount = $borrowedCount->fetchColumn();

$brokenAndMissingCount = $pdo->prepare("SELECT COUNT(*) FROM equipment_history WHERE status IN ('تالف', 'ناقص')");
$brokenAndMissingCount->execute();
$brokenCount = $brokenAndMissingCount->fetchColumn();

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

// التنبيهات - المعدات المتأخرة في الإرجاع
$delayedAlertsStmt = $pdo->prepare("
    SELECT eh.id, e.name AS equipment_name, o.order_number, o.end_date, 'delayed' as alert_type
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    JOIN orders o ON eh.order_id = o.id
    LEFT JOIN dismissed_alerts da ON da.alert_type = 'delayed' AND da.alert_id = eh.id
    WHERE eh.check_in_date IS NULL AND o.end_date < NOW() AND da.id IS NULL
    ORDER BY o.end_date DESC
");
$delayedAlertsStmt->execute();
$delayedAlerts = $delayedAlertsStmt->fetchAll();

// التنبيهات - المعدات المُرجعة متأخرة
$lateReturnAlertsStmt = $pdo->prepare("
    SELECT eh.id, e.name AS equipment_name, o.order_number, o.end_date, eh.check_in_date, 'late_return' as alert_type
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    JOIN orders o ON eh.order_id = o.id
    LEFT JOIN dismissed_alerts da ON da.alert_type = 'late_return' AND da.alert_id = eh.id
    WHERE eh.check_in_date IS NOT NULL AND eh.check_in_date > o.end_date AND da.id IS NULL
    ORDER BY eh.check_in_date DESC
");
$lateReturnAlertsStmt->execute();
$lateReturnAlerts = $lateReturnAlertsStmt->fetchAll();

// التنبيهات - المعدات التالفة أو الناقصة
$damagedAlertsStmt = $pdo->prepare("
    SELECT eh.id, e.name AS equipment_name, o.order_number, eh.status, eh.check_in_date, 'damaged' as alert_type
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN dismissed_alerts da ON da.alert_type = 'damaged' AND da.alert_id = eh.id
    WHERE eh.status IN ('تالف', 'ناقص') AND da.id IS NULL
    ORDER BY eh.check_in_date DESC
");
$damagedAlertsStmt->execute();
$damagedAlerts = $damagedAlertsStmt->fetchAll();

// جلب عدد المعدات التالفة/الناقصة في آخر 7 أيام (تنبيه هام)
$recentDamagedCountStmt = $pdo->prepare("
    SELECT COUNT(*) 
    FROM equipment_history 
    WHERE status IN ('تالف', 'ناقص') AND check_in_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");
$recentDamagedCountStmt->execute();
$recentDamagedCount = $recentDamagedCountStmt->fetchColumn();

// تنبيهات طلبات تعديل وحذف المعدات مع الربط الصحيح لأوردرات
$editEquipAlertsStmt = $pdo->prepare("
    SELECT r.id, e.name AS equipment_name, o.order_number, 'edit_equipment' AS alert_type
    FROM equipment_edit_requests r
    JOIN equipment e ON r.equipment_id = e.id
    JOIN order_equipment oe ON oe.equipment_id = e.id
    JOIN orders o ON oe.order_id = o.id
    LEFT JOIN dismissed_alerts da ON da.alert_type = 'edit_equipment' AND da.alert_id = r.id
    WHERE r.request_status = 'pending' AND da.id IS NULL
");
$deleteEquipAlertsStmt = $pdo->prepare("
    SELECT r.id, e.name AS equipment_name, o.order_number, 'delete_equipment' AS alert_type
    FROM equipment_delete_requests r
    JOIN equipment e ON r.equipment_id = e.id
    JOIN order_equipment oe ON oe.equipment_id = e.id
    JOIN orders o ON oe.order_id = o.id
    LEFT JOIN dismissed_alerts da ON da.alert_type = 'delete_equipment' AND da.alert_id = r.id
    WHERE r.request_status = 'pending' AND da.id IS NULL
");
$editEquipAlertsStmt->execute();
$deleteEquipAlertsStmt->execute();
$editEquipAlerts = $editEquipAlertsStmt->fetchAll();
$deleteEquipAlerts = $deleteEquipAlertsStmt->fetchAll();

// تنبيهات طلبات تعديل وحذف الأوردرات
$editOrderAlertsStmt = $pdo->prepare("
    SELECT r.id, o.order_number, NULL AS equipment_name, 'edit_order' AS alert_type
    FROM order_edit_requests r
    JOIN orders o ON r.order_id = o.id
    LEFT JOIN dismissed_alerts da ON da.alert_type = 'edit_order' AND da.alert_id = r.id
    WHERE r.request_status = 'pending' AND da.id IS NULL
");
$deleteOrderAlertsStmt = $pdo->prepare("
    SELECT r.id, o.order_number, NULL AS equipment_name, 'delete_order' AS alert_type
    FROM order_delete_requests r
    JOIN orders o ON r.order_id = o.id
    LEFT JOIN dismissed_alerts da ON da.alert_type = 'delete_order' AND da.alert_id = r.id
    WHERE r.request_status = 'pending' AND da.id IS NULL
");
$editOrderAlertsStmt->execute();
$deleteOrderAlertsStmt->execute();
$editOrderAlerts = $editOrderAlertsStmt->fetchAll();
$deleteOrderAlerts = $deleteOrderAlertsStmt->fetchAll();

// عداد التنبيهات المجمعة
$totalPendingRequests = count($delayedAlerts) + count($lateReturnAlerts) + count($damagedAlerts) + count($editEquipAlerts) + count($deleteEquipAlerts) + count($editOrderAlerts) + count($deleteOrderAlerts);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>لوحة التحكم - إدارة معدات التصوير</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

<style>
body { 
    font-family: "Rubik", sans-serif; 
    background: white; 
    color: #333; 
    padding: 15px; 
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
    border-radius: 8px;
    margin: 20px 0;
    box-shadow: 0 0 8px rgba(0,0,0,0.1);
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
.alerts { 
    margin-bottom: 20px; 
}
.alert-item { 
    position: relative; 
    padding-right: 40px;
    margin-bottom: 8px;
    border-radius: 6px;
    padding: 10px 15px;
    box-shadow: 0 0 6px rgba(0,0,0,0.05);
}
.list-group-item-warning.alert-item {
    background-color: #fff3cd;
    color: #856404;
}
.list-group-item-info.alert-item {
    background-color: #d1ecf1;
    color: #0c5460;
}
.list-group-item-danger.alert-item {
    background-color: #f8d7da;
    color: #721c24;
}
.dismiss-btn { 
    position: absolute; 
    top: 10px; 
    left: 10px; 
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
<li class="nav-item"><a class="nav-link active" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة التحكم</a></li>
<li class="nav-item"><a class="nav-link" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
<li class="nav-item"><a class="nav-link" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a></li>
<li class="nav-item"><a class="nav-link" href="users.php"><i class='bx bx-user'></i> المصورون والمستخدمون</a></li>
<li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
<li class="nav-item"><a class="nav-link" href="notifications.php"><i class='bx bx-bell'></i> التنبيهات</a></li>
<li class="nav-item"><a class="nav-link" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
<li class="nav-item"><a class="nav-link" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
</ul>
<span class="navbar-text me-3">مرحبا، <?= $userName ?></span>
<a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
</div>
</div>
</nav>

<div class="container mt-4">

<div class="section-title">
    <h1 class="mb-0">لوحة تحكم الإدارة</h1>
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
            <?php if (count($delayedAlerts) > 0): ?>
                <span class="alert-badge"><?= count($delayedAlerts) ?></span>
            <?php endif; ?>
            <i class='bx bx-time'></i>
            <h3><?= $borrowedCount ?></h3>
            <p>المعدات المعارة</p>
        </div>
    </div>
    <div class="col-6 col-lg-2">
        <div class="stats-card">
            <?php if (count($damagedAlerts) > 0): ?>
                <span class="alert-badge"><?= count($damagedAlerts) ?></span>
            <?php endif; ?>
            <i class='bx bx-error-circle'></i>
            <h3><?= $brokenCount ?></h3>
            <p>المعدات التالفة/الناقصة</p>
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
            <h3><?= $totalPendingRequests ?></h3>
            <p>التنبيهات</p>
        </div>
    </div>
</div>

<?php if ($totalPendingRequests > 0): ?>
<div class="alerts">

    <div class="section-title">
        <h2 class="mb-0">التنبيهات التفصيلية</h2>
    </div>

    <?php if ($recentDamagedCount > 0): ?>
    <div class="alert alert-warning my-3">
        <strong>تنبيهات هامة:</strong>
        <?= $recentDamagedCount ?> معدة تم تسجيلها كتالفة/ناقصة في آخر 7 أيام
    </div>
    <?php endif; ?>

    <div class="list-group">

        <?php foreach ($delayedAlerts as $alert): ?>
            <div class="list-group-item list-group-item-warning alert-item">
                <form method="post" class="dismiss-btn">
                    <input type="hidden" name="alert_id" value="<?= $alert['id'] ?>">
                    <input type="hidden" name="alert_type" value="delayed">
                    <button type="submit" name="dismiss_alert" class="btn btn-sm btn-outline-secondary" title="إزالة التنبيه">
                        <i class='bx bx-x'></i>
                    </button>
                </form>
                <strong><i class='bx bx-time-five'></i> تأخير في الإرجاع:</strong>
                المعدة <?= e($alert['equipment_name']) ?> في الأوردر <?= e($alert['order_number']) ?> لم يتم إرجاعها، انتهت المدة <?= date('Y-m-d H:i', strtotime($alert['end_date'])) ?>
            </div>
        <?php endforeach; ?>

        <?php foreach ($lateReturnAlerts as $alert): ?>
            <div class="list-group-item list-group-item-info alert-item">
                <form method="post" class="dismiss-btn">
                    <input type="hidden" name="alert_id" value="<?= $alert['id'] ?>">
                    <input type="hidden" name="alert_type" value="late_return">
                    <button type="submit" name="dismiss_alert" class="btn btn-sm btn-outline-secondary" title="إزالة التنبيه">
                        <i class='bx bx-x'></i>
                    </button>
                </form>
                <strong><i class='bx bx-alarm'></i> إرجاع متأخر:</strong>
                المعدة <?= e($alert['equipment_name']) ?> في الأوردر <?= e($alert['order_number']) ?> تم إرجاعها متأخرة بتاريخ <?= date('Y-m-d H:i', strtotime($alert['check_in_date'])) ?> (كان مطلوب إرجاعها <?= date('Y-m-d H:i', strtotime($alert['end_date'])) ?>)
            </div>
        <?php endforeach; ?>

        <?php foreach ($damagedAlerts as $alert): ?>
            <div class="list-group-item list-group-item-danger alert-item">
                <form method="post" class="dismiss-btn">
                    <input type="hidden" name="alert_id" value="<?= $alert['id'] ?>">
                    <input type="hidden" name="alert_type" value="damaged">
                    <button type="submit" name="dismiss_alert" class="btn btn-sm btn-outline-secondary" title="إزالة التنبيه">
                        <i class='bx bx-x'></i>
                    </button>
                </form>
                <strong><i class='bx bx-error-circle'></i> معدة <?= e($alert['status']) ?>:</strong>
                المعدة <?= e($alert['equipment_name']) ?> في الأوردر <?= e($alert['order_number'] ?? 'غير محدد') ?> تم تسجيلها كـ "<?= e($alert['status']) ?>" 
                <?php if ($alert['check_in_date']): ?>
                    بتاريخ <?= date('Y-m-d H:i', strtotime($alert['check_in_date'])) ?>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php foreach ($editEquipAlerts as $alert): ?>
            <div class="list-group-item list-group-item-warning alert-item">
                <form method="post" class="dismiss-btn">
                    <input type="hidden" name="alert_id" value="<?= $alert['id'] ?>">
                    <input type="hidden" name="alert_type" value="edit_equipment">
                    <button type="submit" name="dismiss_alert" class="btn btn-sm btn-outline-secondary" title="إزالة التنبيه">
                        <i class='bx bx-x'></i>
                    </button>
                </form>
                <strong><i class='bx bx-pencil'></i> طلب تعديل معدات:</strong>
                المعدة <?= e($alert['equipment_name']) ?> مرتبطة بالأوردر <?= e($alert['order_number'] ?? '-') ?> في انتظار الموافقة
            </div>
        <?php endforeach; ?>

        <?php foreach ($deleteEquipAlerts as $alert): ?>
            <div class="list-group-item list-group-item-danger alert-item">
                <form method="post" class="dismiss-btn">
                    <input type="hidden" name="alert_id" value="<?= $alert['id'] ?>">
                    <input type="hidden" name="alert_type" value="delete_equipment">
                    <button type="submit" name="dismiss_alert" class="btn btn-sm btn-outline-secondary" title="إزالة التنبيه">
                        <i class='bx bx-x'></i>
                    </button>
                </form>
                <strong><i class='bx bx-trash'></i> طلب حذف معدات:</strong>
                المعدة <?= e($alert['equipment_name']) ?> مرتبطة بالأوردر <?= e($alert['order_number'] ?? '-') ?> في انتظار الموافقة
            </div>
        <?php endforeach; ?>

        <?php foreach ($editOrderAlerts as $alert): ?>
            <div class="list-group-item list-group-item-warning alert-item">
                <form method="post" class="dismiss-btn">
                    <input type="hidden" name="alert_id" value="<?= $alert['id'] ?>">
                    <input type="hidden" name="alert_type" value="edit_order">
                    <button type="submit" name="dismiss_alert" class="btn btn-sm btn-outline-secondary" title="إزالة التنبيه">
                        <i class='bx bx-x'></i>
                    </button>
                </form>
                <strong><i class='bx bx-pencil'></i> طلب تعديل أوردر:</strong>
                الأوردر رقم <?= e($alert['order_number']) ?> في انتظار الموافقة
            </div>
        <?php endforeach; ?>

        <?php foreach ($deleteOrderAlerts as $alert): ?>
            <div class="list-group-item list-group-item-danger alert-item">
                <form method="post" class="dismiss-btn">
                    <input type="hidden" name="alert_id" value="<?= $alert['id'] ?>">
                    <input type="hidden" name="alert_type" value="delete_order">
                    <button type="submit" name="dismiss_alert" class="btn btn-sm btn-outline-secondary" title="إزالة التنبيه">
                        <i class='bx bx-x'></i>
                    </button>
                </form>
                <strong><i class='bx bx-trash'></i> طلب حذف أوردر:</strong>
                الأوردر رقم <?= e($alert['order_number']) ?> في انتظار الموافقة
            </div>
        <?php endforeach; ?>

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
                <?php if ($op['status'] == 'تالف' || $op['status'] == 'ناقص'): ?>
                    <span class="badge bg-danger"><?= e($op['status']) ?></span>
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
</body>
</html>
