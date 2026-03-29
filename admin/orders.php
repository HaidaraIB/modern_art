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

// معالجة الحذف والموافقة والرفض كما في الكود الأصلي
if (isset($_GET['delete'])) {
    $idToDelete = (int)$_GET['delete'];
    $stmtDelete = $pdo->prepare("DELETE FROM orders WHERE id = ?");
    if ($stmtDelete->execute([$idToDelete])) {
        $success = "تم حذف الأوردر بنجاح.";
    } else {
        $error = "حدث خطأ أثناء الحذف.";
    }
    header("Location: orders.php");
    exit;
}

// باقي معالجة الطلبات كما في الكود الأصلي...
if (isset($_GET['approve_edit'])) {
    $editId = (int)$_GET['approve_edit'];
    $stmt = $pdo->prepare("SELECT * FROM order_edit_requests WHERE id = ? AND request_status = 'pending'");
    $stmt->execute([$editId]);
    $req = $stmt->fetch();

    if ($req) {
        $stmtUpdate = $pdo->prepare("UPDATE orders SET order_number=?, client_name=?, start_date=?, end_date=?, photographer_id=? WHERE id=?");
        $updated = $stmtUpdate->execute([
            $req['order_number'], 
            $req['client_name'], 
            $req['start_date'], 
            $req['end_date'], 
            $req['photographer_id'], 
            $req['order_id']
        ]);
        if ($updated) {
            $stmtUpdateReq = $pdo->prepare("UPDATE order_edit_requests SET request_status='approved', processed_at=NOW(), admin_id=? WHERE id=?");
            $stmtUpdateReq->execute([$_SESSION['user_id'], $editId]);
            $success = "تمت الموافقة على تعديل الأوردر.";
        } else {
            $error = "فشل تحديث الأوردر.";
        }
    }
}

if (isset($_GET['reject_edit'])) {
    $editId = (int)$_GET['reject_edit'];
    $stmtReject = $pdo->prepare("UPDATE order_edit_requests SET request_status='rejected', processed_at=NOW(), admin_id=? WHERE id=?");
    if ($stmtReject->execute([$_SESSION['user_id'], $editId])) {
        $success = "تم رفض طلب تعديل الأوردر.";
    }
}

if (isset($_GET['approve_delete'])) {
    $delId = (int)$_GET['approve_delete'];
    $stmtDelReq = $pdo->prepare("SELECT * FROM order_delete_requests WHERE id = ? AND request_status = 'pending'");
    $stmtDelReq->execute([$delId]);
    $req = $stmtDelReq->fetch();
    if ($req) {
        $stmtDelete = $pdo->prepare("DELETE FROM orders WHERE id = ?");
        if ($stmtDelete->execute([$req['order_id']])) {
            $stmtUpdateReq = $pdo->prepare("UPDATE order_delete_requests SET request_status='approved', processed_at=NOW(), admin_id=? WHERE id=?");
            $stmtUpdateReq->execute([$_SESSION['user_id'], $delId]);
            $success = "تمت الموافقة على حذف الأوردر.";
        } else {
            $error = "فشل حذف الأوردر.";
        }
    }
}

if (isset($_GET['reject_delete'])) {
    $delId = (int)$_GET['reject_delete'];
    $stmtReject = $pdo->prepare("UPDATE order_delete_requests SET request_status='rejected', processed_at=NOW(), admin_id=? WHERE id=?");
    if ($stmtReject->execute([$_SESSION['user_id'], $delId])) {
        $success = "تم رفض طلب حذف الأوردر.";
    }
}

// معالجة إضافة/تعديل الأوردر
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['request_edit'])) {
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
                $stmtUpdate = $pdo->prepare("UPDATE orders SET order_number=?, client_name=?, start_date=?, end_date=?, photographer_id=? WHERE id=?");
                $updated = $stmtUpdate->execute([$order_number, $client_name, $start_date, $end_date, $photographer_id, $id]);

                if ($updated) {
                    $pdo->prepare("DELETE FROM order_equipment WHERE order_id = ?")->execute([$id]);
                    $stmtInsertEq = $pdo->prepare("INSERT INTO order_equipment (order_id, equipment_id) VALUES (?, ?)");
                    foreach($equipment_ids as $eqId) {
                        $stmtInsertEq->execute([$id, (int)$eqId]);
                    }
                    $success = "تم تحديث الأوردر بنجاح.";
                } else {
                    $error = "فشل تحديث الأوردر.";
                }
            } else {
                $stmtInsert = $pdo->prepare("INSERT INTO orders (order_number, client_name, start_date, end_date, photographer_id) VALUES (?, ?, ?, ?, ?)");
                if ($stmtInsert->execute([$order_number, $client_name, $start_date, $end_date, $photographer_id])) {
                    $newOrderId = $pdo->lastInsertId();
                    $stmtInsertEq = $pdo->prepare("INSERT INTO order_equipment (order_id, equipment_id) VALUES (?, ?)");
                    foreach($equipment_ids as $eqId) {
                        $stmtInsertEq->execute([$newOrderId, (int)$eqId]);
                    }
                    $success = "تمت إضافة الأوردر بنجاح.";
                } else {
                    $error = "فشل إضافة الأوردر.";
                }
            }
            if (!$error) {
                header("Location: orders.php?success=1");
                exit;
            }
        }
    }
}

// جلب الطلبات والبيانات الأساسية
$stmtEditRequests = $pdo->prepare("
    SELECT er.*, u.name AS requester_name, o.order_number
    FROM order_edit_requests er
    LEFT JOIN users u ON er.user_id = u.id
    LEFT JOIN orders o ON er.order_id = o.id
    WHERE er.request_status = 'pending'
    ORDER BY er.created_at DESC
");
$stmtEditRequests->execute();
$editRequests = $stmtEditRequests->fetchAll();

$stmtDeleteRequests = $pdo->prepare("
    SELECT dr.*, u.name AS requester_name, o.order_number
    FROM order_delete_requests dr
    LEFT JOIN users u ON dr.user_id = u.id
    LEFT JOIN orders o ON dr.order_id = o.id
    WHERE dr.request_status = 'pending'
    ORDER BY dr.created_at DESC
");
$stmtDeleteRequests->execute();
$deleteRequests = $stmtDeleteRequests->fetchAll();

$stmtPhotographers = $pdo->prepare("SELECT id, name, specialization FROM photographers WHERE status = 'نشط' ORDER BY name ASC");
$stmtPhotographers->execute();
$photographers = $stmtPhotographers->fetchAll(PDO::FETCH_ASSOC);

// جلب المعدات المتوفرة مصنفة حسب النوع
$stmtEq = $pdo->prepare("SELECT id, name, serial_number, type FROM equipment WHERE status = 'متوفرة' ORDER BY type, name ASC");
$stmtEq->execute();
$availableEquipments = $stmtEq->fetchAll();

// تصنيف المعدات حسب النوع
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
<title>إدارة الأوردرات - مسح QR متعدد الخيارات</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<script src="https://unpkg.com/html5-qrcode"></script>
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

<style>
body { background: white; font-family: "Rubik", sans-serif; color: #333; padding: 15px; min-height: 100vh; }
.container { max-width: 1200px; margin: auto; }
.card { background: white; padding: 20px; border-radius: 12px; box-shadow: 0 0 12px rgba(0,0,0,0.15); margin-bottom: 20px; }
.form-label { font-weight: 600; }
.btn-primary, .btn-secondary { font-weight: 600;}
.error-msg { color: red; font-weight: 600; margin-bottom: 1rem; }
.success-msg { color: green; font-weight: 600; margin-bottom: 1rem; }
table th, table td { vertical-align: middle !important; text-align: center; }
.navbar { background: white !important; }
.navbar .btn-outline-danger { color: black !important; border-color: black !important; }
.navbar .btn-outline-danger:hover { background-color: black !important; color: white !important; }
.navbar-brand { padding: 0; }
.navbar-brand img { height: 60px; max-width: 250px; object-fit: contain; }
.navbar-nav .nav-link i { color: #f9cb08; font-size: 1.3rem; }
.navbar-toggler { border-color: black; }
.navbar-toggler-icon { filter: invert(1); }
.selected-equipments { margin-top: 10px; }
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
</style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-light">
<div class="container-fluid">
<a class="navbar-brand text-dark fw-bold" href="dashboard.php"><img src="../assets/logo.png" alt="شعار الجهاز" /></a>
<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="تبديل التنقل">
<span class="navbar-toggler-icon"></span>
</button>
<div class="collapse navbar-collapse" id="navbarNav">
<ul class="navbar-nav me-auto mb-2 mb-lg-0">
<li class="nav-item"><a class="nav-link" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة التحكم</a></li>
<li class="nav-item"><a class="nav-link" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
<li class="nav-item"><a class="nav-link active" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a></li>
<li class="nav-item"><a class="nav-link" href="users.php"><i class='bx bx-user'></i> المصورون والمستخدمون</a></li>
<li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
<li class="nav-item"><a class="nav-link" href="notifications.php"><i class='bx bx-bell'></i> التنبيهات</a></li>
<li class="nav-item"><a class="nav-link" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
<li class="nav-item"><a class="nav-link" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
</ul>
<span class="navbar-text me-3"><?= $userName ?></span>
<a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
</div>
</div>
</nav>

<div class="container mt-4">

<?php if ($error): ?>
<div class="error-msg"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($success): ?>
<div class="success-msg"><?= e($success) ?></div>
<?php endif; ?>

<div class="card mb-4">
  <h2><?= $editOrder ? "تعديل أوردر" : "إنشاء أوردر جديد" ?></h2>
  <form method="post" id="orderForm">
    <input type="hidden" name="id" value="<?= e($editOrder['id'] ?? '') ?>" />
    <div class="row g-3 mb-3">
      <div class="col-md-4">
        <label for="order_number" class="form-label">رقم الأوردر *</label>
        <input type="text" id="order_number" name="order_number" required class="form-control" 
          value="<?= e($editOrder['order_number'] ?? $newOrderNumber) ?>" />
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

    <div id="usbScannerDiv" class="mb-3" style="display:none;">
      <label for="barcodeInput" class="form-label">امسح رمز QR بالمعدات:</label>
      <input type="text" id="barcodeInput" autocomplete="off" class="form-control" placeholder="امسح رمز QR هنا" />
      <div class="form-text">بعد المسح، سيتم إضافة المعدة تلقائياً إلى القائمة.</div>
    </div>

    <div id="cameraScannerDiv" class="mb-3">
      <button type="button" class="btn btn-outline-secondary mb-2" id="btnStartCamera"><i class='bx bx-qr-scan'></i> بدء مسح الكاميرا</button>
      <button type="button" class="btn btn-outline-danger mb-2" id="btnStopCamera" style="display:none;">إيقاف المسح</button>
      <div id="qr-reader" style="width: 100%; max-width: 400px; margin-top:10px;"></div>
    </div>

    <h5>المعدات المتوفرة</h5>
    
    <!-- فلتر نوع المعدات -->
    <div class="equipment-type-filter">
      <label class="form-label">فلترة حسب نوع المعدة:</label>
      <select class="form-select" id="equipmentTypeFilter">
        <option value="">جميع الأنواع</option>
        <?php foreach (array_keys($equipmentsByType) as $type): ?>
          <option value="<?= e($type) ?>"><?= e($type) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="mb-3" style="max-height:350px; overflow-y:auto; background:#f8f9fa; padding:10px; border-radius:6px;">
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
    <ul class="list-group" id="selectedEquipmentList" style="min-height: 80px; margin-bottom:15px;">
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

    <button type="submit" class="btn btn-primary"><?= $editOrder ? "تحديث الأوردر" : "إضافة الأوردر" ?></button>
    <?php if($editOrder): ?>
    <a href="orders.php" class="btn btn-secondary ms-2">إلغاء</a>
    <?php endif; ?>
  </form>
</div>

<!-- باقي الجداول للأوردرات والطلبات تبقى كما هي -->
<div class="card mb-4">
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
          <th>عمليات</th>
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
            <a href="?edit=<?= $order['id'] ?>" class="btn btn-sm btn-warning" title="تعديل"><i class='bx bx-edit'></i></a>
            <a href="?delete=<?= $order['id'] ?>" onclick="return confirm('هل أنت متأكد من حذف هذا الأوردر؟');" class="btn btn-sm btn-danger" title="حذف"><i class='bx bx-trash'></i></a>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <p>لا توجد أوردرات مضافة بعد.</p>
  <?php endif; ?>
</div>

<div class="card mb-4">
  <h3>طلبات تعديل الأوردرات المعلقة (<?= count($editRequests) ?>)</h3>
  <?php if ($editRequests): ?>
  <div class="table-responsive">
    <table class="table table-striped table-hover text-center">
      <thead>
        <tr>
          <th>رقم الأوردر</th>
          <th>رقم الأوردر الجديد</th>
          <th>العميل الجديد</th>
          <th>تاريخ البدء الجديد</th>
          <th>تاريخ النهاية الجديد</th>
          <th>المصور الجديد</th>
          <th>مقدم الطلب</th>
          <th>تاريخ الطلب</th>
          <th>إجراءات</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($editRequests as $req): ?>
        <tr>
          <td><?= e($req['order_number']) ?></td>
          <td><?= e($req['order_number']) ?></td>
          <td><?= e($req['client_name']) ?></td>
          <td><?= e($req['start_date']) ?></td>
          <td><?= e($req['end_date']) ?></td>
          <td><?= e($req['photographer_id']) ?></td>
          <td><?= e($req['requester_name'] ?: '-') ?></td>
          <td><?= e($req['created_at']) ?></td>
          <td>
            <a href="?approve_edit=<?= $req['id'] ?>" class="btn btn-sm btn-success" onclick="return confirm('هل تريد الموافقة على هذا الطلب؟');">موافقة</a>
            <a href="?reject_edit=<?= $req['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('هل تريد رفض هذا الطلب؟');">رفض</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <p>لا توجد طلبات تعديل معلقة.</p>
  <?php endif; ?>
</div>

<div class="card mb-4">
  <h3>طلبات حذف الأوردرات المعلقة (<?= count($deleteRequests) ?>)</h3>
  <?php if ($deleteRequests): ?>
  <div class="table-responsive">
    <table class="table table-striped table-hover text-center">
      <thead>
        <tr>
          <th>رقم الأوردر</th>
          <th>مقدم الطلب</th>
          <th>تاريخ الطلب</th>
          <th>إجراءات</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($deleteRequests as $req): ?>
        <tr>
          <td><?= e($req['order_number']) ?></td>
          <td><?= e($req['requester_name'] ?: '-') ?></td>
          <td><?= e($req['created_at']) ?></td>
          <td>
            <a href="?approve_delete=<?= $req['id'] ?>" class="btn btn-sm btn-success" onclick="return confirm('هل تريد الموافقة على حذف هذا الأوردر؟');">موافقة</a>
            <a href="?reject_delete=<?= $req['id'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('هل تريد رفض هذا الطلب؟');">رفض</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
    <p>لا توجد طلبات حذف معلقة.</p>
  <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/html5-qrcode"></script>

<script>
(() => {
  const scanMethod = document.getElementById('scanMethod');
  const usbScannerDiv = document.getElementById('usbScannerDiv');
  const cameraScannerDiv = document.getElementById('cameraScannerDiv');
  const barcodeInput = document.getElementById('barcodeInput');
  const btnStartCamera = document.getElementById('btnStartCamera');
  const btnStopCamera = document.getElementById('btnStopCamera');
  const qrReaderDiv = document.getElementById('qr-reader');
  const availableEquipmentList = document.getElementById('availableEquipmentList');
  const selectedEquipmentList = document.getElementById('selectedEquipmentList');
  const equipmentIdsHidden = document.getElementById('equipment_ids_hidden');
  const equipmentTypeFilter = document.getElementById('equipmentTypeFilter');

  let html5QrcodeScanner = null;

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

  function updateScanMethod() {
    if (scanMethod.value === 'usb') {
      usbScannerDiv.style.display = 'block';
      cameraScannerDiv.style.display = 'none';
      stopCameraScanner();
      barcodeInput.focus();
    } else if (scanMethod.value === 'camera') {
      usbScannerDiv.style.display = 'none';
      cameraScannerDiv.style.display = 'block';
      barcodeInput.blur();
    }
  }

  scanMethod.addEventListener('change', updateScanMethod);
  document.addEventListener('DOMContentLoaded', () => {
    updateScanMethod();
  });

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

  function addEquipmentBySerial(serial) {
    const items = availableEquipmentList.querySelectorAll('.equipment-item');
    let found = false;
    items.forEach(item => {
      if (item.textContent.includes(serial) && !found) {
        const equipId = item.querySelector('button').dataset.eqid;
        const equipText = item.querySelector('button').dataset.eqtext || item.textContent.trim();
        addEquipment(equipId, equipText);
        found = true;
      }
    });
    if (!found) {
      alert('المعدة بالرقم التسلسلي "' + serial + '" غير موجودة أو غير متوفرة.');
    }
  }

  // إضافة أحداث للأزرار الموجودة
  availableEquipmentList.addEventListener('click', function(e) {
    if (e.target.classList.contains('btnAddEquip')) {
      const equipId = e.target.dataset.eqid;
      const equipText = e.target.dataset.eqtext;
      addEquipment(equipId, equipText);
    }
  });

  btnStartCamera.addEventListener('click', () => {
    if (html5QrcodeScanner) return;
    qrReaderDiv.style.display = 'block';
    btnStartCamera.style.display = 'none';
    btnStopCamera.style.display = 'inline-block';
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
        if (!cameraId) {
          cameraId = devices[0].id;
        }
        html5QrcodeScanner.start(cameraId, {fps:10, qrbox:250},
          qrCodeMessage => {
            addEquipmentBySerial(qrCodeMessage);
          },
          errorMessage => {}
        ).catch(err => {
          alert('خطأ بدء الكاميرا: ' + err);
          stopCameraScanner();
        });
      } else {
        alert('لا توجد كاميرات متاحة.');
        stopCameraScanner();
      }
    }).catch(err => {
      alert('خطأ في الحصول على الكاميرات: ' + err);
      stopCameraScanner();
    });
  });

  btnStopCamera.addEventListener('click', () => {
    stopCameraScanner();
  });

  function stopCameraScanner() {
    if (html5QrcodeScanner) {
      html5QrcodeScanner.stop().then(() => {
        html5QrcodeScanner.clear();
        html5QrcodeScanner = null;
        qrReaderDiv.style.display = 'none';
        btnStartCamera.style.display = 'inline-block';
        btnStopCamera.style.display = 'none';
      }).catch(err => {
        console.error('خطأ في إيقاف الكاميرا:', err);
      });
    }
  }

})();
</script>

</body>
</html>
