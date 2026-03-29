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

// جلب إحصائيات التنبيهات
$totalEquipment = $pdo->query("SELECT COUNT(*) FROM equipment")->fetchColumn();
$availableEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'متوفرة'")->fetchColumn();
$borrowedEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'معارة'")->fetchColumn();
$maintenanceEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'تحت الصيانة'")->fetchColumn();
$damagedEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'تالفة'")->fetchColumn();

// الأجهزة المتأخرة حالياً (أي معدات معارة لم تُرجع حتى الآن بغض النظر عن عدد أيام التأخير)
$delayedEquipment = $pdo->query("
    SELECT e.name, e.serial_number, eh.check_out_date,
           o.order_number, p.name as photographer_name
    FROM equipment e
    JOIN equipment_history eh ON e.id = eh.equipment_id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN photographers p ON eh.photographer_id = p.id
    WHERE eh.check_out_date IS NOT NULL AND eh.check_in_date IS NULL
    ORDER BY eh.check_out_date ASC
")->fetchAll();

// المعدات التي اقتربت من انتهاء فترة الإعارة (يومين)
$soonToExpire = $pdo->query("
    SELECT e.name, e.serial_number, eh.check_out_date, o.end_date, o.order_number, p.name as photographer_name
    FROM equipment e
    JOIN equipment_history eh ON e.id = eh.equipment_id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN photographers p ON eh.photographer_id = p.id
    WHERE eh.check_in_date IS NULL AND o.end_date IS NOT NULL
      AND DATEDIFF(o.end_date, CURRENT_DATE) <= 2
      AND DATEDIFF(o.end_date, CURRENT_DATE) >= 0
    ORDER BY o.end_date ASC
")->fetchAll();

// طلبات التعديل المعلقة
$editRequests = $pdo->query("
    SELECT COUNT(*) FROM order_edit_requests WHERE request_status = 'pending'
")->fetchColumn();

// طلبات الحذف المعلقة
$deleteRequests = $pdo->query("
    SELECT COUNT(*) FROM order_delete_requests WHERE request_status = 'pending'
")->fetchColumn();

// المعدات منخفضة المخزون (أقل من 3 قطع متوفرة لكل نوع)
$lowStockEquipment = $pdo->query("
    SELECT type, COUNT(*) as available_count
    FROM equipment 
    WHERE status = 'متوفرة' 
    GROUP BY type 
    HAVING available_count < 3
    ORDER BY available_count ASC
")->fetchAll();

$userName = e($_SESSION['user_name']);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>التنبيهات - إدارة المعدات</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

<style>
body {
    background: white;
    min-height: 100vh;
    font-family: "Rubik", sans-serif;
    color: #333;
    padding: 15px;
}
.container {
    max-width: 1100px;
    margin: auto;
}
h1 {
    text-align: center;
    margin-bottom: 30px;
    font-weight: 700;
}
.card {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
    margin-bottom: 25px;
    padding: 20px;
}
.stat-card {
    text-align: center;
    padding: 20px;
    border-radius: 10px;
    color: white;
    margin-bottom: 20px;
}
.stat-card h3 {
    font-size: 2rem;
    margin-bottom: 10px;
}
.bg-primary { background-color: #007bff !important; }
.bg-success { background-color: #28a745 !important; }
.bg-warning { background-color: #ffc107 !important; color: #000 !important; }
.bg-danger { background-color: #dc3545 !important; }
.bg-info { background-color: #17a2b8 !important; }
table th {
    background: #f9cb08;
    font-weight: 700;
    color: #000;
    text-align: center;
}
table td {
    text-align: center;
    vertical-align: middle;
}
.alert-icon {
    font-size: 1.5rem;
    margin-left: 10px;
}
.notification-badge {
    padding: .3em .6em;
    border-radius: 10px;
    font-size: 0.9em;
    font-weight: 500;
}
.badge-delayed { background-color: #dc3545; color: white; }
.badge-expiring { background-color: #ffc107; color: #000; }
.badge-low-stock { background-color: #6f42c1; color: white; }

/* شريط التنقل */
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
      <a class="navbar-brand text-dark fw-bold" href="dashboard.php"><img src="../assets/logo.png" alt="شعار الجهاز" /></a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" 
        aria-controls="navbarNav" aria-expanded="false" aria-label="تبديل التنقل">
          <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="navbarNav">
          <ul class="navbar-nav me-auto mb-2 mb-lg-0">
              <li class="nav-item"><a class="nav-link" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة التحكم</a></li>
              <li class="nav-item"><a class="nav-link" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
              <li class="nav-item"><a class="nav-link" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a></li>
              <li class="nav-item"><a class="nav-link" href="users.php"><i class='bx bx-user'></i> المصورون والمستخدمون</a></li>
              <li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
              <li class="nav-item"><a class="nav-link active" href="notifications.php"><i class='bx bx-bell'></i> التنبيهات</a></li>
              <li class="nav-item"><a class="nav-link" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
              <li class="nav-item"><a class="nav-link" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
          </ul>
          <span class="navbar-text me-3">مرحبا، <?= $userName ?></span>
          <a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
      </div>
  </div>
</nav>

<div class="container mt-4">

<h1>التنبيهات والإشعارات</h1>

<div class="row mb-4">
    <div class="col-md-2 col-sm-6">
        <div class="stat-card bg-primary">
            <h3><?= $totalEquipment ?></h3>
            <p>إجمالي المعدات</p>
        </div>
    </div>
    <div class="col-md-2 col-sm-6">
        <div class="stat-card bg-success">
            <h3><?= $availableEquipment ?></h3>
            <p>متوفرة</p>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card bg-warning">
            <h3><?= $borrowedEquipment ?></h3>
            <p>معارة</p>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card bg-info">
            <h3><?= $maintenanceEquipment ?></h3>
            <p>تحت الصيانة</p>
        </div>
    </div>
    <div class="col-md-2 col-sm-6">
        <div class="stat-card bg-danger">
            <h3><?= $damagedEquipment ?></h3>
            <p>تالفة</p>
        </div>
    </div>
</div>

<?php if ($editRequests > 0 || $deleteRequests > 0): ?>
<div class="card mb-4">
    <div class="alert alert-warning" role="alert">
        <i class='bx bx-notification alert-icon'></i>
        <strong>طلبات معلقة تحتاج موافقتك:</strong>
        <?php if ($editRequests > 0): ?>
            <span class="notification-badge badge-expiring"><?= $editRequests ?> طلب تعديل</span>
        <?php endif; ?>
        <?php if ($deleteRequests > 0): ?>
            <span class="notification-badge badge-delayed"><?= $deleteRequests ?> طلب حذف</span>
        <?php endif; ?>
        <a href="orders.php" class="btn btn-sm btn-outline-warning ms-3">مراجعة الطلبات</a>
    </div>
</div>
<?php endif; ?>

<div class="card mb-4">
    <h3>المعدات المتأخرة حالياً</h3>
    <?php if ($delayedEquipment): ?>
        <div class="alert alert-danger" role="alert">
            <i class='bx bx-error-circle alert-icon'></i>
            <strong>تنبيه:</strong> توجد معدات معارة حالياً ولم تُرجع بعد!
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover text-center">
                <thead>
                    <tr>
                        <th>اسم المعدة</th>
                        <th>الرقم التسلسلي</th>
                        <th>رقم الأوردر</th>
                        <th>المصور</th>
                        <th>تاريخ الاستلام</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($delayedEquipment as $item): ?>
                    <tr>
                        <td><?= e($item['name']) ?></td>
                        <td><?= e($item['serial_number']) ?></td>
                        <td><?= e($item['order_number'] ?: '-') ?></td>
                        <td><?= e($item['photographer_name'] ?: '-') ?></td>
                        <td><?= date('Y-m-d', strtotime($item['check_out_date'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-center text-muted">لا توجد معدات معارة حالياً.</p>
    <?php endif; ?>
</div>

<div class="card mb-4">
    <h3>المعدات التي ستنتهي فترة إعارتها قريباً (يومين)</h3>
    <?php if ($soonToExpire): ?>
    <div class="alert alert-warning" role="alert">
        <i class='bx bx-time alert-icon'></i>
        <strong>تنبيه:</strong> معدات ستنتهي فترة إعارتها خلال يومين!
    </div>
    <div class="table-responsive">
        <table class="table table-striped table-hover text-center">
            <thead>
                <tr>
                    <th>اسم المعدة</th>
                    <th>الرقم التسلسلي</th>
                    <th>رقم الأوردر</th>
                    <th>المصور</th>
                    <th>تاريخ الاستلام</th>
                    <th>تاريخ انتهاء الإعارة</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($soonToExpire as $item): ?>
                <tr>
                    <td><?= e($item['name']) ?></td>
                    <td><?= e($item['serial_number']) ?></td>
                    <td><?= e($item['order_number'] ?: '-') ?></td>
                    <td><?= e($item['photographer_name'] ?: '-') ?></td>
                    <td><?= date('Y-m-d', strtotime($item['check_out_date'])) ?></td>
                    <td><span class="notification-badge badge-expiring"><?= date('Y-m-d', strtotime($item['end_date'])) ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد معدات ستنتهي فترة إعارتها قريباً</p>
    <?php endif; ?>
</div>

<div class="card mb-4">
    <h3>المعدات منخفضة المخزون (أقل من 3 قطع لكل نوع)</h3>
    <?php if ($lowStockEquipment): ?>
    <div class="alert alert-info" role="alert">
        <i class='bx bx-package alert-icon'></i>
        <strong>تنبيه:</strong> معدات بمخزون منخفض!
    </div>
    <div class="table-responsive">
        <table class="table table-striped table-hover text-center">
            <thead>
                <tr>
                    <th>نوع المعدة</th>
                    <th>العدد المتوفر</th>
                    <th>الحالة</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lowStockEquipment as $item): ?>
                <tr>
                    <td><?= e($item['type']) ?></td>
                    <td><?= $item['available_count'] ?></td>
                    <td><span class="notification-badge badge-low-stock">مخزون منخفض</span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">جميع المعدات بمخزون كافي</p>
    <?php endif; ?>
</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
