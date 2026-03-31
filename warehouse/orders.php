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

$error = '';
$success = '';

// توليد رقم الأوردر تلقائياً مثل ORD-0001
$stmtLastOrder = $pdo->query("SELECT order_number FROM orders ORDER BY id DESC LIMIT 1");
$lastOrder = $stmtLastOrder->fetch();
$newOrderNumber = "ORD-0001";
if ($lastOrder && preg_match('/ORD-(\d+)/', $lastOrder['order_number'], $matches)) {
    $num = (int)$matches[1] + 1;
    $newOrderNumber = "ORD-" . str_pad($num, 4, "0", STR_PAD_LEFT);
}

if (isset($_GET['request_delete'])) {
    $orderId = (int)$_GET['request_delete'];

    $stmtCheck = $pdo->prepare("SELECT * FROM order_delete_requests WHERE order_id = ? AND user_id = ? AND request_status = 'pending'");
    $stmtCheck->execute([$orderId, $_SESSION['user_id']]);
    if ($stmtCheck->fetch()) {
        $error = 'لقد أرسلت طلب حذف معلق لهذا الأوردر بالفعل.';
    } else {
        $stmtInsert = $pdo->prepare("INSERT INTO order_delete_requests (order_id, user_id, request_status, created_at) VALUES (?, ?, 'pending', NOW())");
        if ($stmtInsert->execute([$orderId, $_SESSION['user_id']])) {
            $success = "تم إرسال طلب حذف الأوردر للموافقة.";
        } else {
            $error = "فشل إرسال طلب الحذف.";
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $order_number = trim($_POST['order_number'] ?? '');
    $client_name = trim($_POST['client_name'] ?? '');
    $start_date = trim($_POST['start_date'] ?? '');
    $end_date = trim($_POST['end_date'] ?? '');
    $photographer_id = (int)($_POST['photographer_id'] ?? 0);
    $equipment_ids = $_POST['equipment_ids'] ?? [];

    if (!$order_number || !$client_name || !$start_date || !$end_date || !$photographer_id) {
        $error = "يرجى تعبئة جميع الحقول المطلوبة.";
    } else {
        $stmtCheck = $pdo->prepare("SELECT id FROM orders WHERE order_number = ? AND id != ?");
        $stmtCheck->execute([$order_number, $id]);
        if ($stmtCheck->fetch()) {
            $error = "رقم الأوردر مستخدم مسبقًا.";
        } else {
            if ($id > 0) {
                $stmtCheckPending = $pdo->prepare("SELECT 1 FROM order_edit_requests WHERE order_id = ? AND user_id = ? AND request_status = 'pending'");
                $stmtCheckPending->execute([$id, $_SESSION['user_id']]);
                if ($stmtCheckPending->fetch()) {
                    $error = "هناك طلب تعديل معلق لهذا الأوردر، لا يمكن إرسال طلب جديد.";
                } else {
                    $stmtInsertEdit = $pdo->prepare("INSERT INTO order_edit_requests (order_id, user_id, order_number, client_name, start_date, end_date, photographer_id, request_status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");
                    if ($stmtInsertEdit->execute([$id, $_SESSION['user_id'], $order_number, $client_name, $start_date, $end_date, $photographer_id])) {
                        $success = "تم إرسال طلب تعديل الأوردر للموافقة.";
                    } else {
                        $error = "حدث خطأ أثناء إرسال طلب التعديل.";
                    }
                }
            } else {
                $stmtInsert = $pdo->prepare("INSERT INTO orders (order_number, client_name, start_date, end_date, photographer_id) VALUES (?, ?, ?, ?, ?)");
                if ($stmtInsert->execute([$order_number, $client_name, $start_date, $end_date, $photographer_id])) {
                    $newOrderId = $pdo->lastInsertId();
                    $stmtInsertEq = $pdo->prepare("INSERT INTO order_equipment (order_id, equipment_id) VALUES (?, ?)");
                    foreach ($equipment_ids as $eqId) {
                        $stmtInsertEq->execute([$newOrderId, (int)$eqId]);
                    }
                    $success = "تمت إضافة الأوردر بنجاح.";
                } else {
                    $error = "فشل إضافة الأوردر.";
                }
            }
        }
        if (!$error) {
            header("Location: orders.php?success=1");
            exit;
        }
    }
}

$stmtPhotographers = $pdo->prepare("SELECT id, name, specialization FROM photographers WHERE status = 'نشط' ORDER BY name ASC");
$stmtPhotographers->execute();
$photographers = $stmtPhotographers->fetchAll(PDO::FETCH_ASSOC);

$stmtEq = $pdo->prepare("SELECT id, name, serial_number, type FROM equipment WHERE status = 'متوفرة' ORDER BY type, name ASC");
$stmtEq->execute();
$availableEquipments = $stmtEq->fetchAll();

$equipmentsByType = [];
foreach ($availableEquipments as $eq) {
    $type = $eq['type'] ?: 'غير محدد';
    if (!isset($equipmentsByType[$type])) {
        $equipmentsByType[$type] = [];
    }
    $equipmentsByType[$type][] = $eq;
}

$stmtOrders = $pdo->prepare("
    SELECT o.*, p.name AS photographer_name 
    FROM orders o 
    LEFT JOIN photographers p ON o.photographer_id = p.id
    ORDER BY o.created_at DESC
");
$stmtOrders->execute();
$orders = $stmtOrders->fetchAll();

$editOrder = null;
$editOrderEquipments = [];
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmtEdit = $pdo->prepare("SELECT * FROM orders WHERE id = ?");
    $stmtEdit->execute([$editId]);
    $editOrder = $stmtEdit->fetch();

    if ($editOrder) {
        $stmtEqEdit = $pdo->prepare("SELECT equipment_id FROM order_equipment WHERE order_id = ?");
        $stmtEqEdit->execute([$editId]);
        $editOrderEquipments = $stmtEqEdit->fetchAll(PDO::FETCH_COLUMN);
    }
}

$stmtUserEditRequests = $pdo->prepare("
    SELECT er.*, o.order_number, 
    CASE 
        WHEN er.request_status COLLATE utf8mb4_unicode_ci = 'pending' THEN 'معلق' 
        WHEN er.request_status COLLATE utf8mb4_unicode_ci = 'approved' THEN 'موافق' 
        WHEN er.request_status COLLATE utf8mb4_unicode_ci = 'rejected' THEN 'مرفوض' 
        ELSE er.request_status
    END AS status_ar
    FROM order_edit_requests er 
    JOIN orders o ON er.order_id = o.id
    WHERE er.user_id = ?
    ORDER BY er.created_at DESC
");
$stmtUserEditRequests->execute([$_SESSION['user_id']]);
$userEditRequests = $stmtUserEditRequests->fetchAll();

$stmtUserDeleteRequests = $pdo->prepare("
    SELECT dr.*, o.order_number, 
    CASE 
        WHEN dr.request_status COLLATE utf8mb4_unicode_ci = 'pending' THEN 'معلق' 
        WHEN dr.request_status COLLATE utf8mb4_unicode_ci = 'approved' THEN 'موافق' 
        WHEN dr.request_status COLLATE utf8mb4_unicode_ci = 'rejected' THEN 'مرفوض' 
        ELSE dr.request_status
    END AS status_ar
    FROM order_delete_requests dr 
    JOIN orders o ON dr.order_id = o.id
    WHERE dr.user_id = ?
    ORDER BY dr.created_at DESC
");
$stmtUserDeleteRequests->execute([$_SESSION['user_id']]);
$userDeleteRequests = $stmtUserDeleteRequests->fetchAll();

$userName = e($_SESSION['user_name']);
if (isset($_GET['success'])) {
    $success = "تمت العملية بنجاح.";
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>الأوردرات - مسؤول المخزن</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="../assets/app-global.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
<script src="https://unpkg.com/html5-qrcode"></script>

<style>
body {
    background: white;
    min-height: 100vh;
    font-family: "Rubik", sans-serif;
    color: #333;
    padding: 15px;
}
.container {
    max-width: 1200px;
    margin: auto;
}
.card {
    border-radius: 12px;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
    background: white;
    margin-bottom: 25px;
    padding: 20px;
}
.form-label {
    font-weight: 600;
}
.btn-primary {
    background-color: #f9cb08;
    border-color: #f9cb08;
    font-weight: 600;
    transition: background-color 0.3s ease;
}
.btn-primary:hover {
    background-color: #c4c4c4;
    border-color: #c4c4c4;
    color: #000;
}
.error-msg {
    background-color: #f8d7da;
    color: #842029;
    padding: 10px;
    border-radius: 6px;
    margin-bottom: 15px;
    font-weight: bold;
    text-align: center;
}
.success-msg {
    background-color: #d1e7dd;
    color: #0f5132;
    padding: 10px;
    border-radius: 6px;
    margin-bottom: 15px;
    font-weight: bold;
    text-align: center;
}
table th, table td {
    vertical-align: middle !important;
    text-align: center;
}
table th {
    background: #f9cb08;
    font-weight: 700;
    color: #000;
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

.equipment-type-section {
    background: #f8f9fa;
    border: 1px solid #dee2e6; 
    border-radius: 8px; 
    padding: 10px; 
    margin-bottom: 10px; 
}
.equipment-type-header { 
    background: #e9ecef; 
    padding: 8px 12px; 
    border-radius: 6px; 
    font-weight: bold; 
    color: #495057; 
    margin-bottom: 8px;
}
.equipment-item { 
    display: flex; 
    justify-content: space-between; 
    align-items: center; 
    padding: 5px 10px; 
    background: white; 
    border: 1px solid #dee2e6; 
    border-radius: 4px; 
    margin-bottom: 5px;
}
.equipment-type-filter {
    margin-bottom: 15px;
}
.selected-equipments {
    margin-top: 10px;
}
.selected-equipments li {
    cursor: default;
}

/* مسح QR / Barcode controls */
#usbScannerDiv {
    margin-bottom: 15px;
}
#qr-reader {
    width: 100%;
    max-width: 400px;
    margin-top: 10px;
    display: none;
}
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-light" style="background-color:#f9cb08;">
    <div class="container-fluid">
        <a class="navbar-brand text-dark fw-bold" href="dashboard.php">
            <img src="../assets/logo.png" alt="شعار الجهاز" />
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item"><a class="nav-link <?= ($_SERVER['PHP_SELF'] ?? '') === '/warehouse/dashboard.php' ? 'active' : '' ?>" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة تحكم</a></li>
                <li class="nav-item"><a class="nav-link" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
                <li class="nav-item"><a class="nav-link active" href="orders.php"><i class='bx bx-file'></i> الاردورات</a></li>
                <li class="nav-item"><a class="nav-link" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
                <li class="nav-item"><a class="nav-link" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
                <li class="nav-item"><a class="nav-link" href="maintenance.php"><i class='bx bx-wrench'></i> الصيانة</a></li>
                <li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
            </ul>
            <span class="navbar-text me-3">مرحبا، <?= $userName ?></span>
            <a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
        </div>
    </div>
</nav>

<div class="container mt-4">

<?php if ($error): ?>
    <div class="error-msg"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
    <div id="flashSuccess" class="success-msg"><?= e($success) ?></div>
<?php endif; ?>

<div class="card">
    <h2><?= $editOrder ? "تعديل أوردر" : "إنشاء أوردر جديد" ?></h2>
    <form method="post" id="orderForm">
        <input type="hidden" name="id" value="<?= e($editOrder['id'] ?? '') ?>" />
        <div class="row g-3">

            <div class="col-md-4">
                <label for="order_number" class="form-label">رقم الأوردر *</label>
                <input type="text" id="order_number" name="order_number" required class="form-control" value="<?= e($editOrder['order_number'] ?? $newOrderNumber) ?>" />
            </div>
            <div class="col-md-8">
                <label for="client_name" class="form-label">العميل / المشروع *</label>
                <input type="text" id="client_name" name="client_name" required class="form-control" value="<?= e($editOrder['client_name'] ?? '') ?>" />
            </div>
            <div class="col-md-6">
                <label for="start_date" class="form-label">التاريخ والوقت (من) *</label>
                <input type="datetime-local" id="start_date" name="start_date" required class="form-control" value="<?= isset($editOrder['start_date']) ? date('Y-m-d\TH:i', strtotime($editOrder['start_date'])) : '' ?>" />
            </div>
            <div class="col-md-6">
                <label for="end_date" class="form-label">التاريخ والوقت (إلى) *</label>
                <input type="datetime-local" id="end_date" name="end_date" required class="form-control" value="<?= isset($editOrder['end_date']) ? date('Y-m-d\TH:i', strtotime($editOrder['end_date'])) : '' ?>" />
            </div>
            <div class="col-md-6">
                <label for="photographer_id" class="form-label">المصور المسؤول *</label>
                <select id="photographer_id" name="photographer_id" required class="form-select">
                    <option value="">اختر المصور</option>
                    <?php foreach ($photographers as $photographer): ?>
                        <option value="<?= $photographer['id'] ?>" <?= isset($editOrder['photographer_id']) && $editOrder['photographer_id'] == $photographer['id'] ? 'selected' : '' ?>>
                            <?= e($photographer['name']) ?> - <?= e($photographer['specialization']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="mb-3">
          <label class="form-label">طريقة مسح QR/Barcode</label>
          <select class="form-select" id="scanMethod" aria-label="اختر طريقة المسح">
            <option value="camera" selected>كاميرا الويب (مسح QR)</option>
            <option value="usb">الجهاز المادي (USB Barcode Scanner)</option>
          </select>
        </div>

        <div id="usbScannerDiv" style="display:none;" class="mb-3">
          <label for="barcodeInput" class="form-label">امسح رمز QR بالمعدات:</label>
          <input type="text" id="barcodeInput" autocomplete="off" class="form-control" placeholder="امسح رمز QR هنا" />
          <div class="form-text">بعد المسح، سيتم إضافة المعدة تلقائياً إلى القائمة.</div>
        </div>

        <div id="cameraScannerDiv" class="mb-3">
          <button type="button" class="btn btn-outline-secondary mb-2" id="btnStartCamera"><i class='bx bx-qr-scan'></i> بدء مسح الكاميرا</button>
          <button type="button" class="btn btn-outline-danger mb-2" id="btnStopCamera" style="display:none;">إيقاف المسح</button>
          <div id="qr-reader"></div>
        </div>

        <!-- فلتر نوع المعدات -->
        <div class="equipment-type-filter mb-3">
          <label class="form-label">فلترة حسب نوع المعدة:</label>
          <select class="form-select" id="equipmentTypeFilter">
            <option value="">جميع الأنواع</option>
            <?php foreach (array_keys($equipmentsByType) as $type): ?>
              <option value="<?= e($type) ?>"><?= e($type) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div style="max-height: 350px; overflow-y: auto; background: #f8f9fa; padding: 10px; border-radius: 6px; margin-bottom: 15px;">
          <div id="availableEquipmentList">
            <?php foreach ($equipmentsByType as $type => $equipments): ?>
              <div class="equipment-type-section" data-type="<?= e($type) ?>">
                <div class="equipment-type-header">
                  <i class='bx bx-cube'></i> <?= e($type) ?> (<?= count($equipments) ?>)
                </div>
                <?php foreach ($equipments as $eq): ?>
                  <div class="equipment-item">
                    <span><?= e($eq['name']) ?> (<?= e($eq['serial_number']) ?>)</span>
                    <button type="button" class="btn btn-sm btn-success btnAddEquip" 
                            data-eqid="<?= $eq['id'] ?>" 
                            data-eqserial="<?= e($eq['serial_number']) ?>"
                            data-eqtext="<?= e($eq['name'] . " (" . $eq['serial_number'] . ")") ?>">
                      إضافة
                    </button>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <h5>المعدات المختارة</h5>
        <ul class="list-group selected-equipments" id="selectedEquipmentList" style="min-height: 80px; margin-bottom: 15px;">
          <?php 
          if ($editOrderEquipments) {
              $stmtSelectedEq = $pdo->prepare("SELECT id, name, serial_number FROM equipment WHERE id = ?");
              foreach ($editOrderEquipments as $eqId) {
                  $stmtSelectedEq->execute([$eqId]);
                  $eq = $stmtSelectedEq->fetch();
                  if ($eq) {
                      echo '<li class="list-group-item d-flex justify-content-between align-items-center" data-eqid="'.$eq['id'].'">'
                      .e($eq['name']." (".$eq['serial_number'].")").
                      '<button type="button" class="btn btn-sm btn-danger btnRemoveEquip">إزالة</button></li>';
                  }
              }
          }
          ?>
        </ul>

        <select name="equipment_ids[]" id="equipment_ids_hidden" multiple hidden>
          <?php 
          if ($editOrderEquipments) {
              foreach ($editOrderEquipments as $eqId) {
                  echo '<option value="'.e($eqId).'" selected></option>';
              }
          }
          ?>
        </select>

        <button type="submit" class="btn btn-primary"><?= $editOrder ? "إرسال طلب تعديل" : "إضافة الأوردر" ?></button>
        <?php if($editOrder): ?>
            <a href="orders.php" class="btn btn-secondary ms-2">إلغاء</a>
        <?php endif; ?>
    </form>
</div>

<div class="card mt-4">
    <h3>قائمة الأوردرات</h3>
    <?php if ($orders): ?>
    <div class="table-responsive">
        <table class="table table-striped align-middle text-center">
            <thead>
                <tr>
                    <th>رقم الأوردر</th>
                    <th>العميل / المشروع</th>
                    <th>البداية</th>
                    <th>النهاية</th>
                    <th>المصور المسؤول</th>
                    <th>تاريخ الإنشاء</th>
                    <th>وصل استلام</th>
                    <th>إرسال طلب تعديل</th>
                    <th>إرسال طلب حذف</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orders as $order): ?>
                <tr>
                    <td><?= e($order['order_number']) ?></td>
                    <td><?= e($order['client_name']) ?></td>
                    <td><?= e(date('Y-m-d H:i', strtotime($order['start_date']))) ?></td>
                    <td><?= e(date('Y-m-d H:i', strtotime($order['end_date']))) ?></td>
                    <td><?= e($order['photographer_name'] ?: '-') ?></td>
                    <td><?= e(date('Y-m-d H:i', strtotime($order['created_at']))) ?></td>
                    <td>
                        <a href="generate_receipt.php?order_id=<?= $order['id'] ?>" class="btn btn-sm btn-success" target="_blank" title="توليد وصل استلام PDF">
                            <i class='bx bx-file-pdf'></i> وصل استلام
                        </a>
                    </td>
                    <td>
                        <a href="?edit=<?= $order['id'] ?>" class="btn btn-sm btn-warning" title="طلب تعديل"><i class='bx bx-edit'></i></a>
                    </td>
                    <td>
                        <a href="?request_delete=<?= $order['id'] ?>" onclick="return confirm('هل أنت متأكد من إرسال طلب حذف للأوردر؟');" class="btn btn-sm btn-danger" title="طلب حذف"><i class='bx bx-trash'></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد أوردرات مضافة.</p>
    <?php endif; ?>
</div>

<div class="card mt-4">
    <h3>الطلبات المرسلة (تعديل / حذف)</h3>
    <?php if ($userEditRequests || $userDeleteRequests): ?>
    <div class="table-responsive">
        <table class="table table-bordered text-center align-middle">
            <thead>
                <tr>
                    <th>نوع الطلب</th>
                    <th>رقم الأوردر</th>
                    <th>حالة الطلب</th>
                    <th>تاريخ الطلب</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($userEditRequests as $req): ?>
                <tr>
                    <td>طلب تعديل</td>
                    <td><?= e($req['order_number']) ?></td>
                    <td><?= e($req['status_ar']) ?></td>
                    <td><?= e($req['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php foreach ($userDeleteRequests as $req): ?>
                <tr>
                    <td>طلب حذف</td>
                    <td><?= e($req['order_number']) ?></td>
                    <td><?= e($req['status_ar']) ?></td>
                    <td><?= e($req['created_at']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد طلبات تعديل أو حذف مرسلة.</p>
    <?php endif; ?>
</div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/app-global.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function(){
    const flash = document.getElementById('flashSuccess');
    if(flash) {
        setTimeout(() => {
            flash.style.opacity = '0';
            setTimeout(() => flash.remove(), 500);
        }, 3000);
    }
});

const equipmentTypeFilter = document.getElementById('equipmentTypeFilter');
const availableEquipmentList = document.getElementById('availableEquipmentList');
const selectedEquipmentList = document.getElementById('selectedEquipmentList');
const equipmentIdsHidden = document.getElementById('equipment_ids_hidden');
const scanMethod = document.getElementById('scanMethod');
const usbScannerDiv = document.getElementById('usbScannerDiv');
const cameraScannerDiv = document.getElementById('cameraScannerDiv');
const barcodeInput = document.getElementById('barcodeInput');
const btnStartCamera = document.getElementById('btnStartCamera');
const btnStopCamera = document.getElementById('btnStopCamera');
const qrReaderDiv = document.getElementById('qr-reader');
let html5QrcodeScanner = null;
let scanning = false;

/** تطبيع نص المسح/QR ليطابق الرقم المخزّن (فراغات، NFC، شرطات يونيكود، أحرف عرض صفرية) */
function normalizeScanCode(raw) {
    if (raw == null || raw === '') return '';
    let s = String(raw).trim();
    if (typeof s.normalize === 'function') {
        s = s.normalize('NFC');
    }
    s = s.replace(/[\u2010-\u2015\u2212]/g, '-');
    s = s.replace(/[\u200B-\u200D\uFEFF\u00A0]/g, '');
    return s;
}

function findEquipmentButtonByScan(scanned) {
    const want = normalizeScanCode(scanned);
    if (!want) return null;
    const items = availableEquipmentList.querySelectorAll('.equipment-item');
    for (const item of items) {
        const btn = item.querySelector('.btnAddEquip');
        if (!btn || btn.dataset.eqserial === undefined) continue;
        if (normalizeScanCode(btn.dataset.eqserial) === want) return btn;
    }
    for (const item of items) {
        const btn = item.querySelector('.btnAddEquip');
        if (!btn) continue;
        const blob = (btn.dataset.eqtext || '') + ' ' + (item.textContent || '');
        if (normalizeScanCode(blob).indexOf(want) !== -1 || blob.indexOf(String(scanned).trim()) !== -1) {
            return btn;
        }
    }
    return null;
}

// فلترة المعدات حسب النوع
equipmentTypeFilter.addEventListener('change', function() {
    const selectedType = this.value;
    const typeSections = availableEquipmentList.querySelectorAll('.equipment-type-section');
    typeSections.forEach(section => {
        if (selectedType === '' || section.dataset.type === selectedType) {
            section.style.display = 'block';
        } else {
            section.style.display = 'none';
        }
    });
});

function addEquipment(equipId, equipText) {
    if ([...equipmentIdsHidden.options].some(o => o.value == equipId)) {
        alert('المعدة ' + equipText + ' مضافة بالفعل.');
        return;
    }
    let newOption = document.createElement('option');
    newOption.value = equipId;
    newOption.selected = true;
    equipmentIdsHidden.appendChild(newOption);

    let li = document.createElement('li');
    li.className = 'list-group-item d-flex justify-content-between align-items-center';
    li.dataset.eqid = equipId;
    li.textContent = equipText;
    let btnRemove = document.createElement('button');
    btnRemove.type = 'button';
    btnRemove.className = 'btn btn-sm btn-danger btnRemoveEquip';
    btnRemove.textContent = 'إزالة';
    btnRemove.onclick = () => {
        equipmentIdsHidden.querySelector('option[value="'+equipId+'"]').remove();
        li.remove();
    };
    li.appendChild(btnRemove);
    selectedEquipmentList.appendChild(li);
}

// إضافة من قائمة المعدات
availableEquipmentList.addEventListener('click', function(e) {
    if (e.target.classList.contains('btnAddEquip')) {
        const equipId = e.target.dataset.eqid;
        const equipText = e.target.dataset.eqtext;
        addEquipment(equipId, equipText);
    }
});

btnStartCamera.addEventListener('click', () => {
    if (html5QrcodeScanner) return;
    qrReaderDiv.style.display = "block";
    btnStartCamera.style.display = 'none';
    btnStopCamera.style.display = 'inline-block';
    scanning = true;
    html5QrcodeScanner = new Html5Qrcode("qr-reader");
    Html5Qrcode.getCameras().then(devices => {
            if (devices && devices.length) {
                let cameraId = null;
                for (let device of devices) {
                    if (device.label.toLowerCase().includes('back') || device.label.toLowerCase().includes('environment')) {
                        cameraId = device.id;
                        break;
                    }
                }
                if (!cameraId) cameraId = devices[0].id;
                
                html5QrcodeScanner.start(cameraId, { fps: 10, qrbox: 250 },
                qrCodeMessage => {
                    const matched = findEquipmentButtonByScan(qrCodeMessage);
                    if (!matched) {
                        alert('المعدة بالرمز الممسوح "' + qrCodeMessage + '" غير موجودة أو غير متوفرة.');
                        return;
                    }
                    const eqid = String(matched.dataset.eqid);
                    if ([...equipmentIdsHidden.options].some(o => o.value === eqid)) {
                        alert('المعدة بالرمز الممسوح موجودة بالفعل في القائمة.');
                        return;
                    }
                    addEquipment(eqid, matched.dataset.eqtext);
                    alert('تمت إضافة المعدة: ' + matched.dataset.eqtext);
                },
                errorMessage => {}
        ).catch(err => {
          alert("خطأ في تشغيل الكاميرا: " + err);
          stopScanning();
        });
    } else {
        alert("لم يتم العثور على كاميرا.");
        stopScanning();
    }
}).catch(err => {
    alert("خطأ في الحصول على الكاميرا: " + err);
    stopScanning();
});

});

btnStopCamera.addEventListener('click', () => {
    stopScanning();
});

function stopScanning() {
    if (html5QrcodeScanner) {
        html5QrcodeScanner.stop().then(() => {
            html5QrcodeScanner.clear();
            html5QrcodeScanner = null;
            qrReaderDiv.style.display = 'none';
            btnStartCamera.style.display = 'inline-block';
            btnStopCamera.style.display = 'none';
            scanning = false;
        }).catch(err => {
            console.error("خطأ في إيقاف الكاميرا: ", err);
        });
    } else {
        qrReaderDiv.style.display = 'none';
        btnStartCamera.style.display = 'inline-block';
        btnStopCamera.style.display = 'none';
        scanning = false;
    }
}

function addEquipmentBySerial(serial) {
    const btn = findEquipmentButtonByScan(serial);
    if (btn) {
        addEquipment(btn.dataset.eqid, btn.dataset.eqtext);
        return;
    }
    alert('المعدة برمز "' + serial + '" غير موجودة أو غير متوفرة.');
}

// USB Barcode Scanner النص المدخل
barcodeInput.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
        e.preventDefault();
        const scannedCode = barcodeInput.value.trim();
        if (!scannedCode) return;
        addEquipmentBySerial(scannedCode);
        barcodeInput.value = '';
    }
});

barcodeInput.addEventListener('blur', () => {
    if(scanMethod.value === 'usb'){
        setTimeout(() => barcodeInput.focus(), 100);
    }
});

function updateScanMethod() {
    if(scanMethod.value === 'usb'){
        usbScannerDiv.style.display = 'block';
        cameraScannerDiv.style.display = 'none';
        stopScanning();
        barcodeInput.focus();
    } else {
        usbScannerDiv.style.display = 'none';
        cameraScannerDiv.style.display = 'block';
        barcodeInput.blur();
    }
}

scanMethod.addEventListener('change', updateScanMethod);
document.addEventListener('DOMContentLoaded', updateScanMethod);

// إزالة معدات من القائمة المختارة يدويًا
selectedEquipmentList.addEventListener('click', function(e){
    if(e.target.classList.contains('btnRemoveEquip')){
        const li = e.target.closest('li');
        if(li){
            const equipId = li.dataset.eqid;
            const option = equipmentIdsHidden.querySelector(`option[value="${equipId}"]`);
            if(option){
                option.remove();
            }
            li.remove();
        }
    }
});
</script>

</body>
</html>
