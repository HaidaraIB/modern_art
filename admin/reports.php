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
$page = basename($_SERVER['PHP_SELF']);

// جلب بيانات حالة المعدات
$stmt = $pdo->query("SELECT name, serial_number, type, brand, status, created_at FROM equipment ORDER BY created_at DESC");
$equipmentData = $stmt->fetchAll(PDO::FETCH_ASSOC);

// جلب بيانات المعدات المعارة حالياً (لم تُرجع بعد)
$sqlBorrowed = "SELECT e.name, e.serial_number, o.order_number, p.name as photographer_name, eh.check_out_date 
                FROM equipment_history eh 
                JOIN equipment e ON eh.equipment_id = e.id 
                LEFT JOIN orders o ON eh.order_id = o.id 
                LEFT JOIN photographers p ON eh.photographer_id = p.id 
                WHERE eh.check_in_date IS NULL
                ORDER BY eh.check_out_date DESC";
$stmt = $pdo->query($sqlBorrowed);
$borrowedEquipment = $stmt->fetchAll(PDO::FETCH_ASSOC);

// جلب المعدات المتأخرة على الإرجاع الآن (check_in_date IS NULL و end_date < NOW())
$sqlDelayed = "SELECT e.name, e.serial_number, o.order_number, p.name as photographer_name, o.end_date
               FROM equipment_history eh
               JOIN equipment e ON eh.equipment_id = e.id
               JOIN orders o ON eh.order_id = o.id
               LEFT JOIN photographers p ON eh.photographer_id = p.id
               WHERE eh.check_in_date IS NULL AND o.end_date < NOW()
               ORDER BY o.end_date ASC";
$stmt = $pdo->query($sqlDelayed);
$delayedEquipment = $stmt->fetchAll(PDO::FETCH_ASSOC);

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

$typeLabels = [];
$typeCounts = [];
foreach ($equipmentByType as $type) {
    $typeLabels[] = $type['type'];
    $typeCounts[] = (int)$type['count'];
}
$typeLabelsJson = json_encode($typeLabels, JSON_UNESCAPED_UNICODE);
$typeCountsJson = json_encode($typeCounts);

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

// جلب أخصائي المعدات الأكثر استخداما
$topSpecialistsStmt = $pdo->query("
    SELECT p.name, COUNT(eh.equipment_id) as usage_count
    FROM equipment_history eh
    JOIN photographers p ON eh.photographer_id = p.id
    GROUP BY p.id ORDER BY usage_count DESC LIMIT 5
");
$topSpecialists = $topSpecialistsStmt->fetchAll();

// جلب بيانات المعدات المستلمة حالياً (اليوم الحالي)
$currentlyReceivedStmt = $pdo->prepare("
    SELECT e.name, e.serial_number, o.order_number, p.name as photographer_name, eh.check_out_date
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN photographers p ON eh.photographer_id = p.id
    WHERE DATE(eh.check_out_date) = CURDATE()
    ORDER BY eh.check_out_date DESC
");
$currentlyReceivedStmt->execute();
$currentlyReceived = $currentlyReceivedStmt->fetchAll();

// البيانات للرسوم البيانية اليومية والشهرية

// المعدات المعارة يومياً وآخر 30 يوم
$dailyBorrowedStmt = $pdo->prepare("
    SELECT DATE(check_out_date) as date, COUNT(*) as count 
    FROM equipment_history 
    WHERE DATE(check_out_date) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(check_out_date)
    ORDER BY date
");
$dailyBorrowedStmt->execute();
$dailyBorrowedData = $dailyBorrowedStmt->fetchAll(PDO::FETCH_ASSOC);

// المعدات المعارة شهرياً وآخر 12 شهر
$monthlyBorrowedStmt = $pdo->prepare("
    SELECT DATE_FORMAT(check_out_date, '%Y-%m') as month, COUNT(*) as count 
    FROM equipment_history 
    WHERE check_out_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY month
    ORDER BY month
");
$monthlyBorrowedStmt->execute();
$monthlyBorrowedData = $monthlyBorrowedStmt->fetchAll(PDO::FETCH_ASSOC);

// المعدات المتأخرة يومياً وآخر 30 يوم
$dailyDelayedStmt = $pdo->prepare("
    SELECT DATE(o.end_date) as date, COUNT(*) as count 
    FROM equipment_history eh
    JOIN orders o ON eh.order_id = o.id
    WHERE eh.check_in_date IS NULL AND o.end_date < NOW() AND DATE(o.end_date) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(o.end_date)
    ORDER BY date
");
$dailyDelayedStmt->execute();
$dailyDelayedData = $dailyDelayedStmt->fetchAll(PDO::FETCH_ASSOC);

// المعدات المتأخرة شهرياً وآخر 12 شهر
$monthlyDelayedStmt = $pdo->prepare("
    SELECT DATE_FORMAT(o.end_date, '%Y-%m') as month, COUNT(*) as count 
    FROM equipment_history eh
    JOIN orders o ON eh.order_id = o.id
    WHERE eh.check_in_date IS NULL AND o.end_date < NOW() AND o.end_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY month
    ORDER BY month
");
$monthlyDelayedStmt->execute();
$monthlyDelayedData = $monthlyDelayedStmt->fetchAll(PDO::FETCH_ASSOC);

// أخصائي المعدات الأكثر استخداماً يومياً وآخر 30 يوم
$dailySpecialistsStmt = $pdo->prepare("
    SELECT DATE(eh.check_out_date) as date, p.name, COUNT(*) as count
    FROM equipment_history eh
    JOIN photographers p ON eh.photographer_id = p.id
    WHERE DATE(eh.check_out_date) >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY date, p.id
    ORDER BY date, count DESC
");
$dailySpecialistsStmt->execute();
$dailySpecialistsData = $dailySpecialistsStmt->fetchAll(PDO::FETCH_ASSOC);

// أخصائي المعدات الأكثر استخداماً شهرياً وآخر 12 شهر
$monthlySpecialistsStmt = $pdo->prepare("
    SELECT DATE_FORMAT(eh.check_out_date, '%Y-%m') as month, p.name, COUNT(*) as count
    FROM equipment_history eh
    JOIN photographers p ON eh.photographer_id = p.id
    WHERE eh.check_out_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
    GROUP BY month, p.id
    ORDER BY month, count DESC
");
$monthlySpecialistsStmt->execute();
$monthlySpecialistsData = $monthlySpecialistsStmt->fetchAll(PDO::FETCH_ASSOC);

// ترميز البيانات لـ JavaScript
$dailyBorrowedDataJson = json_encode($dailyBorrowedData, JSON_UNESCAPED_UNICODE);
$monthlyBorrowedDataJson = json_encode($monthlyBorrowedData, JSON_UNESCAPED_UNICODE);
$dailyDelayedDataJson = json_encode($dailyDelayedData, JSON_UNESCAPED_UNICODE);
$monthlyDelayedDataJson = json_encode($monthlyDelayedData, JSON_UNESCAPED_UNICODE);
$dailySpecialistsDataJson = json_encode($dailySpecialistsData, JSON_UNESCAPED_UNICODE);
$monthlySpecialistsDataJson = json_encode($monthlySpecialistsData, JSON_UNESCAPED_UNICODE);

$equipmentDataJson = json_encode($equipmentData, JSON_UNESCAPED_UNICODE);
$borrowedEquipmentJson = json_encode($borrowedEquipment, JSON_UNESCAPED_UNICODE);
$maintenanceDataJson = json_encode($maintenanceData, JSON_UNESCAPED_UNICODE);
$currentlyReceivedJson = json_encode($currentlyReceived, JSON_UNESCAPED_UNICODE);
$delayedEquipmentJson = json_encode($delayedEquipment, JSON_UNESCAPED_UNICODE);
$topSpecialistsJson = json_encode($topSpecialists, JSON_UNESCAPED_UNICODE);
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>تقارير الإدارة مع رسوم بيانية - مسؤول الإدارة</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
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
.table-sm td, .table-sm th {
    padding: 0.3rem;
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
            <li class="nav-item"><a class="nav-link" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة التحكم</a></li>
            <li class="nav-item"><a class="nav-link" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
            <li class="nav-item"><a class="nav-link" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a></li>
            <li class="nav-item"><a class="nav-link" href="users.php"><i class='bx bx-user'></i> المصورون والمستخدمون</a></li>
            <li class="nav-item"><a class="nav-link active" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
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

<h1>تقارير الإدارة مع رسوم بيانية</h1>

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
<div class="col-md-2 col-sm-6">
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
<div class="col-md-2 col-sm-6">
    <div class="stat-card bg-secondary" style="background-color:#6c757d;">
        <h3><?= count($currentlyReceived) ?></h3>
        <p>المعدات المستلمة اليوم</p>
    </div>
</div>
</div>

<div class="card mb-4">
<h3>توزيع المعدات حسب النوع</h3>
<div class="row">
    <div class="col-md-6">
        <canvas id="equipmentTypeChart" style="max-height:400px;"></canvas>
    </div>
    <div class="col-md-6">
        <table class="table table-striped text-center table-sm" id="equipmentTypeTable">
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
        <option value="currently_received">المعدات المستلمة اليوم</option>
        <option value="delayed_equipment">المعدات المتأخرة حالياً</option>
     
        <option value="top_specialists">أخصائي المعدات الأكثر استخداماً</option>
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

<div class="card mb-4">
<h3>الرسوم البيانية للتقارير</h3>
<ul class="nav nav-tabs" id="chartsTab" role="tablist">
<li class="nav-item" role="presentation">
    <button class="nav-link active" id="borrowed-tab" data-bs-toggle="tab" data-bs-target="#borrowed" type="button" role="tab" aria-controls="borrowed" aria-selected="true">المعدات المعارة</button>
</li>
<li class="nav-item" role="presentation">
    <button class="nav-link" id="delayed-tab" data-bs-toggle="tab" data-bs-target="#delayed" type="button" role="tab" aria-controls="delayed" aria-selected="false">المعدات المتأخرة</button>
</li>
<li class="nav-item" role="presentation">
    <button class="nav-link" id="specialists-tab" data-bs-toggle="tab" data-bs-target="#specialists" type="button" role="tab" aria-controls="specialists" aria-selected="false">أخصائي المعدات</button>
</li>
</ul>

<div class="tab-content mt-3" id="chartsTabContent">
<div class="tab-pane fade show active" id="borrowed" role="tabpanel" aria-labelledby="borrowed-tab">
    <label>اختر الفترة: 
        <select id="borrowedPeriod" class="form-select w-auto d-inline-block mb-3">
            <option value="daily" selected>يومي</option>
            <option value="monthly">شهري</option>
        </select>
    </label>
    <canvas id="borrowedChart" style="max-height:400px;"></canvas>

    <div class="table-responsive mt-3">
        <table class="table table-bordered table-striped table-sm" id="borrowedDataTable">
            <thead>
                <tr><th>التاريخ</th><th>عدد المعدات المعارة</th></tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<div class="tab-pane fade" id="delayed" role="tabpanel" aria-labelledby="delayed-tab">
    <label>اختر الفترة: 
        <select id="delayedPeriod" class="form-select w-auto d-inline-block mb-3">
            <option value="daily" selected>يومي</option>
            <option value="monthly">شهري</option>
        </select>
    </label>
    <canvas id="delayedChart" style="max-height:400px;"></canvas>

    <div class="table-responsive mt-3">
        <table class="table table-bordered table-striped table-sm" id="delayedDataTable">
            <thead>
                <tr><th>التاريخ</th><th>عدد المعدات المتأخرة</th></tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>

<div class="tab-pane fade" id="specialists" role="tabpanel" aria-labelledby="specialists-tab">
    <label>اختر الفترة: 
        <select id="specialistsPeriod" class="form-select w-auto d-inline-block mb-3">
            <option value="daily" selected>يومي</option>
            <option value="monthly">شهري</option>
        </select>
    </label>
    <canvas id="specialistsChart" style="max-height:400px;"></canvas>

    <div class="table-responsive mt-3">
        <table class="table table-bordered table-striped table-sm" id="specialistsDataTable">
            <thead>
                <tr><th>الأخصائي</th><th>التاريخ</th><th>عدد المعدات المعارة</th></tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
</div>
</div>

</div>

<script>
// البيانات من PHP
const dailyBorrowedData = <?= $dailyBorrowedDataJson ?>;
const monthlyBorrowedData = <?= $monthlyBorrowedDataJson ?>;
const dailyDelayedData = <?= $dailyDelayedDataJson ?>;
const monthlyDelayedData = <?= $monthlyDelayedDataJson ?>;
const dailySpecialistsData = <?= $dailySpecialistsDataJson ?>;
const monthlySpecialistsData = <?= $monthlySpecialistsDataJson ?>;

const equipmentData = <?= $equipmentDataJson ?>;
const borrowedEquipment = <?= $borrowedEquipmentJson ?>;
const maintenanceData = <?= $maintenanceDataJson ?>;
const currentlyReceived = <?= $currentlyReceivedJson ?>;
const delayedEquipment = <?= $delayedEquipmentJson ?>;
const topSpecialists = <?= $topSpecialistsJson ?>;

// Helpers
function parseTimeLabels(data, key) { return [...new Set(data.map(item => item[key]))].sort(); }
function mapCountsToLabels(data, labels, key, countKey) {
    const map = {};
    data.forEach(item => { map[item[key]] = item[countKey]; });
    return labels.map(l => map[l] || 0);
}
function prepareSpecialistsChartData(data, timeKey, timeLabels) {
    const specialists = [...new Set(data.map(d => d.name))];
    const datasets = timeLabels.map(time => ({
        label: time,
        data: specialists.map(spec => {
            const rec = data.find(d => d[timeKey] === time && d.name === spec);
            return rec ? rec.count : 0;
        }),
        fill: false,
        borderColor: getRandomColor(),
        backgroundColor: 'transparent',
        tension: 0.1,
    }));
    return { labels: specialists, datasets };
}
function getRandomColor() {
    const colors = ['#007bff', '#28a745', '#ffc107', '#dc3545', '#17a2b8', '#6f42c1', '#fd7e14'];
    return colors[Math.floor(Math.random() * colors.length)];
}

let borrowedChart, delayedChart, specialistsChart;

function createLineChart(ctx, labels, datasets) {
    return new Chart(ctx, {
        type: 'line',
        data: { labels, datasets },
        options: {
            responsive: true,
            interaction: { mode: 'nearest', axis: 'x', intersect: false },
            plugins: { legend: { position: 'top' }, tooltip: { enabled: true }},
            scales: { y: { beginAtZero: true }}
        }
    });
}

function createBarChart(ctx, labels, datasets) {
    return new Chart(ctx, {
        type: 'bar',
        data: { labels, datasets },
        options: {
            responsive: true,
            interaction: { mode: 'nearest' },
            plugins: { legend: { position: 'top' } },
            scales: { 
                y: { beginAtZero: true },
                x: { stacked: true }
            },
            stacked: true
        }
    });
}

function updateBorrowedChart(period) {
    const ctx = document.getElementById('borrowedChart').getContext('2d');
    const data = period === 'daily' ? dailyBorrowedData : monthlyBorrowedData;
    const timeKey = period === 'daily' ? 'date' : 'month';
    const labels = parseTimeLabels(data, timeKey);
    const counts = mapCountsToLabels(data, labels, timeKey, 'count');

    if(borrowedChart) borrowedChart.destroy();
    borrowedChart = createLineChart(ctx, labels, [{
        label: 'عدد المعدات المعارة',
        data: counts,
        borderColor: '#007bff',
        backgroundColor: 'rgba(0,123,255,0.3)',
        fill: true,
        tension: 0.3,
    }]);

    // تحديث جدول البيانات
    const tbody = document.querySelector('#borrowedDataTable tbody');
    tbody.innerHTML = '';
    labels.forEach((label, i) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td>${label}</td><td>${counts[i]}</td>`;
        tbody.appendChild(tr);
    });
}

function updateDelayedChart(period) {
    const ctx = document.getElementById('delayedChart').getContext('2d');
    const data = period === 'daily' ? dailyDelayedData : monthlyDelayedData;
    const timeKey = period === 'daily' ? 'date' : 'month';
    const labels = parseTimeLabels(data, timeKey);
    const counts = mapCountsToLabels(data, labels, timeKey, 'count');

    if(delayedChart) delayedChart.destroy();
    delayedChart = createLineChart(ctx, labels, [{
        label: 'عدد المعدات المتأخرة',
        data: counts,
        borderColor: '#dc3545',
        backgroundColor: 'rgba(220,53,69,0.3)',
        fill: true,
        tension: 0.3,
    }]);

    // تحديث جدول البيانات
    const tbody = document.querySelector('#delayedDataTable tbody');
    tbody.innerHTML = '';
    labels.forEach((label, i) => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td>${label}</td><td>${counts[i]}</td>`;
        tbody.appendChild(tr);
    });
}

function updateSpecialistsChart(period) {
    const ctx = document.getElementById('specialistsChart').getContext('2d');
    const data = period === 'daily' ? dailySpecialistsData : monthlySpecialistsData;
    const timeKey = period === 'daily' ? 'date' : 'month';
    const timeLabels = parseTimeLabels(data, timeKey);
    const chartData = prepareSpecialistsChartData(data, timeKey, timeLabels);

    if(specialistsChart) specialistsChart.destroy();
    specialistsChart = createBarChart(ctx, chartData.labels, chartData.datasets);

    // تحديث جدول البيانات
    const tbody = document.querySelector('#specialistsDataTable tbody');
    tbody.innerHTML = '';
    data.forEach(d => {
        const tr = document.createElement('tr');
        tr.innerHTML = `<td>${d.name}</td><td>${d[timeKey]}</td><td>${d.count}</td>`;
        tbody.appendChild(tr);
    });
}

document.addEventListener('DOMContentLoaded', () => {
    updateBorrowedChart('daily');
    updateDelayedChart('daily');
    updateSpecialistsChart('daily');

    document.getElementById('borrowedPeriod').addEventListener('change', e => updateBorrowedChart(e.target.value));
    document.getElementById('delayedPeriod').addEventListener('change', e => updateDelayedChart(e.target.value));
    document.getElementById('specialistsPeriod').addEventListener('change', e => updateSpecialistsChart(e.target.value));
});

// رسم بياني لتوزيع المعدات حسب النوع
const ctxType = document.getElementById('equipmentTypeChart').getContext('2d');
const typeLabels = <?= $typeLabelsJson ?>;
const typeCounts = <?= $typeCountsJson ?>;

new Chart(ctxType, {
    type: 'doughnut',
    data: {
        labels: typeLabels,
        datasets: [{
            data: typeCounts,
            backgroundColor: ['#FF6384','#36A2EB','#FFCE56','#4BC0C0','#9966FF','#FF9F40','#6f42c1','#fd7e14','#20c997','#6610f2'],
        }]
    },
    options: {
        responsive: true,
        plugins: { 
            legend: { position: 'bottom', labels: {boxWidth: 20, padding: 15} }
        }
    }
});

// كود التصدير XLSX
const equipmentDataJS = <?= $equipmentDataJson ?>;
const borrowedEquipmentJS = <?= $borrowedEquipmentJson ?>;
const maintenanceDataJS = <?= $maintenanceDataJson ?>;
const currentlyReceivedJS = <?= $currentlyReceivedJson ?>;
const delayedEquipmentJS = <?= $delayedEquipmentJson ?>;
const topSpecialistsJS = <?= $topSpecialistsJson ?>;

document.getElementById('exportBtn').addEventListener('click', () => {
    const reportType = document.getElementById('report_type').value;
    if (!reportType) {
        alert('الرجاء اختيار نوع التقرير.');
        return;
    }

    let ws_data = [];

    if (reportType === 'equipment_status') {
        ws_data.push(["اسم المعدة", "الرقم التسلسلي", "النوع", "الماركة", "الحالة", "تاريخ الإضافة"]);
        equipmentDataJS.forEach(item => {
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
        borrowedEquipmentJS.forEach(item => {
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
        maintenanceDataJS.forEach(item => {
            ws_data.push([
                item.name,
                item.serial_number,
                item.type,
                item.brand,
                item.created_at
            ]);
        });
    } else if (reportType === 'currently_received') {
        ws_data.push(["اسم المعدة", "الرقم التسلسلي", "رقم الأوردر", "المصور", "تاريخ الاستلام"]);
        currentlyReceivedJS.forEach(item => {
            ws_data.push([
                item.name,
                item.serial_number,
                item.order_number,
                item.photographer_name,
                item.check_out_date
            ]);
        });
    } else if (reportType === 'delayed_equipment') {
        ws_data.push(["اسم المعدة", "الرقم التسلسلي", "رقم الأوردر", "المصور", "تاريخ النهاية", "مدة التأخير (أيام)"]);
        delayedEquipmentJS.forEach(item => {
            const delayDays = Math.floor((new Date() - new Date(item.end_date)) / (1000*60*60*24));
            ws_data.push([
                item.name,
                item.serial_number,
                item.order_number,
                item.photographer_name,
                item.end_date,
                delayDays > 0 ? delayDays : 'اليوم'
            ]);
        });
    } else if (reportType === 'top_specialists') {
        ws_data.push(["اسم الأخصائي", "عدد المعدات المعارة"]);
        topSpecialistsJS.forEach(spec => {
            ws_data.push([spec.name, spec.usage_count]);
        });
    } else {
        alert('نوع تقرير غير معروف');
        return;
    }

    const ws = XLSX.utils.aoa_to_sheet(ws_data);
    const wb = XLSX.utils.book_new();
    XLSX.utils.book_append_sheet(wb, ws, "تقرير");

    XLSX.writeFile(wb, `تقرير_الإدارة_${new Date().toISOString().slice(0,10)}.xlsx`);
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
