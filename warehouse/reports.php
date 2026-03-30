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

// جلب بيانات حالة المعدات
$stmt = $pdo->query("SELECT name, serial_number, type, brand, status, created_at FROM equipment ORDER BY created_at DESC");
$equipmentData = $stmt->fetchAll(PDO::FETCH_ASSOC);

// جلب بيانات المعدات المعارة حالياً
$sqlBorrowed = "SELECT e.name, e.serial_number, o.order_number, p.name as photographer_name, eh.check_out_date 
                FROM equipment_history eh 
                JOIN equipment e ON eh.equipment_id = e.id 
                LEFT JOIN orders o ON eh.order_id = o.id 
                LEFT JOIN photographers p ON eh.photographer_id = p.id 
                WHERE eh.check_in_date IS NULL";
$stmt = $pdo->query($sqlBorrowed);
$borrowedEquipment = $stmt->fetchAll(PDO::FETCH_ASSOC);

// جلب بيانات المعدات تحت الصيانة
$stmt = $pdo->query("SELECT name, serial_number, type, brand, created_at FROM equipment WHERE status = 'تحت الصيانة' ORDER BY created_at DESC");
$maintenanceData = $stmt->fetchAll(PDO::FETCH_ASSOC);

// جلب إحصائيات عامة
$totalEquipment = $pdo->query("SELECT COUNT(*) FROM equipment")->fetchColumn();
$availableEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'متوفرة'")->fetchColumn();
$borrowedEquipmentCount = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'معارة'")->fetchColumn();
$maintenanceEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'تحت الصيانة'")->fetchColumn();
$damagedEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE status = 'تالفة'")->fetchColumn();

// جلب المعدات حسب النوع
$equipmentByType = $pdo->query("SELECT type, COUNT(*) as count FROM equipment GROUP BY type ORDER BY count DESC")->fetchAll();

// جلب آخر العمليات
$recentActivities = $pdo->query("
    SELECT eh.*, e.name as equipment_name, e.serial_number, o.order_number, p.name as photographer_name
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN photographers p ON eh.photographer_id = p.id
    ORDER BY eh.check_out_date DESC
    LIMIT 10
")->fetchAll();

// جلب المعدات المعارة حالياً
$currentlyBorrowed = $pdo->query("
    SELECT e.name, e.serial_number, o.order_number, p.name as photographer_name, eh.check_out_date
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN photographers p ON eh.photographer_id = p.id
    WHERE eh.check_in_date IS NULL
    ORDER BY eh.check_out_date DESC
")->fetchAll();

// جلب المعدات تحت الصيانة
$maintenanceList = $pdo->query("
    SELECT name, serial_number, type, brand, created_at
    FROM equipment
    WHERE status = 'تحت الصيانة'
    ORDER BY created_at DESC
")->fetchAll();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>تقارير المخزن مع تصدير XLSX - مسؤول المخزن</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="../assets/app-global.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.sheetjs.com/xlsx-0.19.0/package/dist/xlsx.full.min.js"></script>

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
                <li class="nav-item"><a class="nav-link <?= $page == 'dashboard.php' ? 'active' : '' ?>" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة تحكم</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'equipment.php' ? 'active' : '' ?>" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
                <li class="nav-item"><a class="nav-link <?= $page == 'orders.php' ? 'active' : '' ?>" href="orders.php"><i class='bx bx-file'></i> الاردورات</a></li>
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

<h1>تقارير المخزن</h1>

<!-- إحصائيات عامة -->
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
    <div class="col-md-2 col-sm-6">
        <div class="stat-card bg-warning">
            <h3><?= $borrowedEquipmentCount ?></h3>
            <p>معارة</p>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card bg-info">
            <h3><?= $maintenanceEquipment ?></h3>
            <p>تحت الصيانة</p>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="stat-card bg-danger">
            <h3><?= $damagedEquipment ?></h3>
            <p>تالفة</p>
        </div>
    </div>
</div>

<!-- نموذج تصدير XLSX -->
<div class="card mb-4">
    <h3>تصدير التقارير إلى Excel</h3>
    <form id="exportForm" method="post" onsubmit="return false;">
        <div class="row g-3 align-items-end">
            <div class="col-md-6">
                <label for="report_type" class="form-label">اختر نوع التقرير</label>
                <select id="report_type" name="report_type" class="form-select" required>
                    <option value="">اختر التقرير</option>
                    <option value="equipment_status">تقرير حالة المعدات</option>
                    <option value="borrowed_equipment">تقرير المعدات المعارة</option>
                    <option value="maintenance">تقرير المعدات تحت الصيانة</option>
                </select>
            </div>
            <div class="col-md-6">
                <button id="exportBtn" class="btn btn-success w-100">
                    <i class="bx bx-download"></i> تصدير XLSX
                </button>
            </div>
        </div>
    </form>
</div>

<!-- توزيع المعدات حسب النوع مع الرسم البياني -->
<div class="card mb-4">
    <h3>توزيع المعدات حسب النوع</h3>
    <div class="row">
        <div class="col-md-6">
            <canvas id="equipmentTypeChart" style="max-height:400px;"></canvas>
        </div>
        <div class="col-md-6">
            <table class="table table-striped text-center">
                <thead>
                    <tr><th>نوع المعدة</th><th>العدد</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($equipmentByType as $type): ?>
                    <tr>
                        <td><?= e($type['type']) ?></td>
                        <td><?= $type['count'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- المعدات المعارة حالياً -->
<div class="card mb-4">
    <h3>المعدات المعارة حالياً (<?= count($currentlyBorrowed) ?>)</h3>
    <?php if ($currentlyBorrowed): ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover text-center">
            <thead>
                <tr><th>اسم المعدة</th><th>الرقم التسلسلي</th><th>رقم الأوردر</th><th>المصور</th><th>تاريخ الإعارة</th><th>المدة</th></tr>
            </thead>
            <tbody>
                <?php foreach ($currentlyBorrowed as $borrowed): ?>
                <tr>
                    <td><?= e($borrowed['name']) ?></td>
                    <td><?= e($borrowed['serial_number']) ?></td>
                    <td><?= e($borrowed['order_number'] ?: '-') ?></td>
                    <td><?= e($borrowed['photographer_name'] ?: '-') ?></td>
                    <td><?= date('Y-m-d H:i', strtotime($borrowed['check_out_date'])) ?></td>
                    <td>
                        <?php
                        $days = floor((time() - strtotime($borrowed['check_out_date'])) / (60 * 60 * 24));
                        echo $days . ' يوم';
                        ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد معدات معارة حالياً</p>
    <?php endif; ?>
</div>

<!-- المعدات تحت الصيانة -->
<div class="card mb-4">
    <h3>المعدات تحت الصيانة (<?= count($maintenanceList) ?>)</h3>
    <?php if ($maintenanceList): ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover text-center">
            <thead><tr><th>اسم المعدة</th><th>الرقم التسلسلي</th><th>النوع</th><th>الماركة</th><th>تاريخ الإضافة</th></tr></thead>
            <tbody>
                <?php foreach ($maintenanceList as $maintenance): ?>
                <tr>
                    <td><?= e($maintenance['name']) ?></td>
                    <td><?= e($maintenance['serial_number']) ?></td>
                    <td><?= e($maintenance['type']) ?></td>
                    <td><?= e($maintenance['brand']) ?></td>
                    <td><?= date('Y-m-d', strtotime($maintenance['created_at'])) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد معدات تحت الصيانة حالياً</p>
    <?php endif; ?>
</div>

<!-- آخر العمليات -->
<div class="card mb-4">
    <h3>آخر العمليات (10)</h3>
    <?php if ($recentActivities): ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover text-center">
            <thead>
                <tr><th>اسم المعدة</th><th>الرقم التسلسلي</th><th>رقم الأوردر</th><th>المصور</th><th>تاريخ الإعارة</th><th>تاريخ الإرجاع</th><th>الحالة</th></tr>
            </thead>
            <tbody>
                <?php foreach ($recentActivities as $activity): ?>
                <tr>
                    <td><?= e($activity['equipment_name']) ?></td>
                    <td><?= e($activity['serial_number']) ?></td>
                    <td><?= e($activity['order_number'] ?: '-') ?></td>
                    <td><?= e($activity['photographer_name'] ?: '-') ?></td>
                    <td><?= date('Y-m-d H:i', strtotime($activity['check_out_date'])) ?></td>
                    <td><?= $activity['check_in_date'] ? date('Y-m-d H:i', strtotime($activity['check_in_date'])) : 'لم يتم الإرجاع' ?></td>
                    <td><?= $activity['check_in_date'] ? "<span class='badge bg-success'>مُرجعة</span>" : "<span class='badge bg-warning'>معارة</span>" ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد عمليات حتى الآن</p>
    <?php endif; ?>
</div>

<script src="https://cdn.sheetjs.com/xlsx-0.19.0/package/dist/xlsx.full.min.js"></script>
<script>
const equipmentData = <?= json_encode($equipmentData ?? [], JSON_UNESCAPED_UNICODE) ?>;
const borrowedEquipment = <?= json_encode($borrowedEquipment ?? [], JSON_UNESCAPED_UNICODE) ?>;
const maintenanceData = <?= json_encode($maintenanceData ?? [], JSON_UNESCAPED_UNICODE) ?>;

document.getElementById('exportBtn').addEventListener('click', () => {
    const reportType = document.getElementById('report_type').value;
    if (!reportType) {
        alert('الرجاء اختيار نوع التقرير.');
        return;
    }

    let ws_data = [];

    if (reportType === 'equipment_status') {
        ws_data.push(["اسم المعدة", "الرقم التسلسلي", "النوع", "الماركة", "الحالة", "تاريخ الإضافة"]);
        equipmentData.forEach(item => {
            ws_data.push([
                item.name,
                item.serial_number,
                item.type,
                item.brand,
                item.status,
                item.created_at
            ]);
        });
    } else if (reportType === 'borrowed_equipment') {
        ws_data.push(["اسم المعدة", "الرقم التسلسلي", "رقم الأوردر", "المصور", "تاريخ الإعارة"]);
        borrowedEquipment.forEach(item => {
            ws_data.push([
                item.name,
                item.serial_number,
                item.order_number,
                item.photographer_name,
                item.check_out_date
            ]);
        });
    } else if (reportType === 'maintenance') {
        ws_data.push(["اسم المعدة", "الرقم التسلسلي", "النوع", "الماركة", "تاريخ الإضافة"]);
        maintenanceData.forEach(item => {
            ws_data.push([
                item.name,
                item.serial_number,
                item.type,
                item.brand,
                item.created_at
            ]);
        });
    } else {
        alert('نوع تقرير غير معروف');
        return;
    }

    const ws = XLSX.utils.aoa_to_sheet(ws_data);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "تقرير");

    XLSX.writeFile(wb, `تقرير_المخزن_${new Date().toISOString().slice(0,10)}.xlsx`);
});
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
const ctx = document.getElementById('equipmentTypeChart').getContext('2d');
const equipmentDataChart = <?= json_encode($equipmentByType) ?>;

new Chart(ctx, {
    type: 'doughnut',
    data: {
        labels: equipmentDataChart.map(item => item.type),
        datasets: [{
            data: equipmentDataChart.map(item => item.count),
            backgroundColor: ['#FF6384','#36A2EB','#FFCE56','#4BC0C0','#9966FF','#FF9F40']
        }]
    },
    options: {
        responsive: true,
        plugins: { 
            legend: { 
                position: 'bottom',
                labels: {boxWidth: 20, padding: 15}
            }
        }
    }
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/app-global.js"></script>

</body>
</html>
