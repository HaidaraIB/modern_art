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
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $equipment_id = (int)($_POST['equipment_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $notes = trim($_POST['notes'] ?? '');

    if ($equipment_id <= 0) {
        $error = 'لم يتم اختيار المعدة.';
    } else {
        try {
            if ($action === 'start') {
                // تحديث حالة المعدة إلى 'تحت الصيانة' مع ملاحظات الصيانة
                $stmt = $pdo->prepare("UPDATE equipment SET status = 'تحت الصيانة', notes = ? WHERE id = ?");
                $stmt->execute([$notes, $equipment_id]);
                $success = 'تم بدء الصيانة بنجاح.';
            } elseif ($action === 'complete') {
                // تحديث حالة المعدة إلى 'متوفرة' ومسح أو تعديل الملاحظات
                $stmt = $pdo->prepare("UPDATE equipment SET status = 'متوفرة', notes = ? WHERE id = ?");
                $stmt->execute([$notes, $equipment_id]);
                $success = 'تم إكمال الصيانة بنجاح.';
            } else {
                $error = 'عملية غير معروفة.';
            }
        } catch (Exception $ex) {
            $error = 'حدث خطأ: ' . $ex->getMessage();
        }
    }
}

$maintenanceEquipment = $pdo->query("SELECT * FROM equipment WHERE status = 'تحت الصيانة' ORDER BY created_at DESC")->fetchAll();
$availableForMaintenance = $pdo->query("SELECT * FROM equipment WHERE status IN ('متوفرة', 'تالفة') ORDER BY name ASC")->fetchAll();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>إدارة الصيانة - مسؤول المخزن</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="../assets/app-global.css" rel="stylesheet" />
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
.card {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
    margin-bottom: 25px;
    padding: 20px;
}
.error-msg {
    background: #f8d7da;
    color: #842029;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 20px;
    font-weight: bold;
    text-align: center;
}
.success-msg {
    background: #d1e7dd;
    color: #0f5132;
    padding: 10px;
    border-radius: 5px;
    margin-bottom: 20px;
    text-align: center;
    font-weight: bold;
}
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
.form-label {
    font-weight: 600;
}
/* تعديلات الـ nav لإضافة الشعار ولون خلفية أبيض */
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
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
        <span class="navbar-toggler-icon"></span>
    </button>
    <div class="collapse navbar-collapse" id="navbarNav">
        <ul class="navbar-nav me-auto mb-2 mb-lg-0">
            <li class="nav-item"><a class="nav-link" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة التحكم</a></li>
            <li class="nav-item"><a class="nav-link" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
            <li class="nav-item"><a class="nav-link" href="orders.php"><i class='bx bx-file'></i> الأوردرات</i></a></li> <!-- تم إضافة الاردورات هنا -->
            <li class="nav-item"><a class="nav-link" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
            <li class="nav-item"><a class="nav-link" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
            <li class="nav-item"><a class="nav-link active" href="maintenance.php"><i class='bx bx-wrench'></i> الصيانة</a></li>
            <li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
        </ul>
        <span class="navbar-text me-3">مرحبا، <?= $userName ?></span>
        <a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
    </div>
</div>
</nav>

<div class="container mt-4">

<h1 class="text-center mb-4">إدارة الصيانة</h1>

<?php if ($error): ?>
<div class="error-msg"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="success-msg"><?= e($success) ?></div>
<?php endif; ?>

<div class="card mb-4">
    <h3>بدء صيانة جديدة</h3>
    <form method="post" class="row g-3 align-items-end">
        <input type="hidden" name="action" value="start" />
        <div class="col-md-6">
            <label for="equipment_id" class="form-label">اختر المعدة</label>
            <select name="equipment_id" id="equipment_id" class="form-select" required>
                <option value="">اختر المعدة</option>
                <?php foreach ($availableForMaintenance as $eq): ?>
                <option value="<?= e($eq['id']) ?>">
                    <?= e($eq['name']) ?> (<?= e($eq['serial_number']) ?>) - الحالة: <?= e($eq['status']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-6">
            <label for="notes" class="form-label">ملاحظات الصيانة</label>
            <textarea name="notes" id="notes" class="form-control" rows="3" placeholder="اكتب ملاحظات أو أسباب الصيانة"></textarea>
        </div>
        <div class="col-12">
            <button type="submit" class="btn btn-primary">بدء الصيانة</button>
        </div>
    </form>
</div>

<div class="card mb-4">
    <h3>المعدات تحت الصيانة حالياً (<?= count($maintenanceEquipment) ?>)</h3>
    <?php if ($maintenanceEquipment): ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover text-center">
            <thead>
                <tr>
                    <th>اسم المعدة</th>
                    <th>الرقم التسلسلي</th>
                    <th>النوع</th>
                    <th>الماركة</th>
                    <th>ملاحظات الصيانة</th>
                    <th>تاريخ الإضافة</th>
                    <th>إكمال الصيانة</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($maintenanceEquipment as $eq): ?>
                <tr>
                    <td><?= e($eq['name']) ?></td>
                    <td><?= e($eq['serial_number']) ?></td>
                    <td><?= e($eq['type']) ?></td>
                    <td><?= e($eq['brand']) ?></td>
                    <td><?= nl2br(e($eq['notes'])) ?: '-' ?></td>
                    <td><?= date('Y-m-d H:i', strtotime($eq['created_at'])) ?></td>
                    <td>
                        <form method="post" class="d-flex flex-column align-items-center" onsubmit="return confirm('هل أنت متأكد من إكمال الصيانة؟');">
                            <input type="hidden" name="equipment_id" value="<?= e($eq['id']) ?>" />
                            <input type="hidden" name="action" value="complete" />
                            <textarea name="notes" class="form-control mb-2" rows="2" placeholder="ملاحظات الإكمال (اختياري)"></textarea>
                            <button type="submit" class="btn btn-success btn-sm w-100">إكمال الصيانة</button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد معدات تحت الصيانة حالياً</p>
    <?php endif; ?>
</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/app-global.js"></script>

</body>
</html>
