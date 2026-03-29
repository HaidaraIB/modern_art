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

$uploadDir = '../assets/images/';
$adminId = (int)$_SESSION['user_id'];

$type_prefixes = [
    'كاميرا' => 'CAM',
    'الإضاءة' => 'LGH',
    'الصوت' => 'SUD',
    'الاكسوارات' => 'ACC',
    'العدسات' => 'LNS',
];

// حذف معدات
if (isset($_GET['delete'])) {
    $idToDelete = (int)$_GET['delete'];
    $stmtGetImg = $pdo->prepare("SELECT image FROM equipment WHERE id = ?");
    $stmtGetImg->execute([$idToDelete]);
    $imgRow = $stmtGetImg->fetch();
    if ($imgRow && $imgRow['image']) {
        $imgPath = $uploadDir . $imgRow['image'];
        if (file_exists($imgPath)) unlink($imgPath);
    }
    $stmtDelete = $pdo->prepare("DELETE FROM equipment WHERE id = ?");
    if ($stmtDelete->execute([$idToDelete])) {
        $success = "تم حذف المعدة بنجاح.";
    } else {
        $error = "حدث خطأ أثناء الحذف.";
    }
    header("Location: equipment.php");
    exit;
}

// الموافقة أو رفض طلب (تعديل/إضافة/حذف)
if (isset($_GET['request_action'], $_GET['request_id'], $_GET['request_kind'])) {
    $requestId = (int)$_GET['request_id'];
    $action = $_GET['request_action'];
    $kind = $_GET['request_kind'];

    if ($kind === 'edit_add') {
        $stmtReq = $pdo->prepare("SELECT * FROM equipment_edit_requests WHERE id = ? AND request_status='pending'");
        $stmtReq->execute([$requestId]);
        $request = $stmtReq->fetch();

        if ($request) {
            if ($action === 'approve') {
                try {
                    $pdo->beginTransaction();
                    if ($request['request_type'] === 'add') {
                        $stmtAdd = $pdo->prepare("INSERT INTO equipment (name, type, brand, serial_number, status, notes, image, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                        $stmtAdd->execute([
                            $request['name'], $request['type'], $request['brand'], $request['serial_number'], $request['status'], $request['notes'], $request['image']
                        ]);
                    } elseif ($request['request_type'] === 'edit') {
                        $params = [$request['name'], $request['type'], $request['brand'], $request['serial_number'], $request['status'], $request['notes']];
                        $sql = "UPDATE equipment SET name=?, type=?, brand=?, serial_number=?, status=?, notes=?";
                        if ($request['image']) {
                            $sql .= ", image=?";
                            $params[] = $request['image'];
                        }
                        $sql .= " WHERE id=?";
                        $params[] = $request['equipment_id'];
                        $stmtUpdate = $pdo->prepare($sql);
                        $stmtUpdate->execute($params);
                    }
                    $stmtUpdateReq = $pdo->prepare("UPDATE equipment_edit_requests SET request_status='approved', processed_at=NOW(), admin_id=? WHERE id=?");
                    $stmtUpdateReq->execute([$adminId, $requestId]);
                    $pdo->commit();
                    $success = "تمت الموافقة على الطلب بنجاح.";
                } catch (Exception $ex) {
                    $pdo->rollBack();
                    $error = "حدث خطأ أثناء الموافقة: " . $ex->getMessage();
                }
            } elseif ($action === 'reject') {
                $stmtReject = $pdo->prepare("UPDATE equipment_edit_requests SET request_status='rejected', processed_at=NOW(), admin_id=? WHERE id=?");
                if ($stmtReject->execute([$adminId, $requestId])) {
                    $success = "تم رفض الطلب بنجاح.";
                } else {
                    $error = "فشل رفض الطلب.";
                }
            }
        }
    } elseif ($kind === 'delete') {
        $stmtDelReq = $pdo->prepare("SELECT * FROM equipment_delete_requests WHERE id = ? AND request_status='pending'");
        $stmtDelReq->execute([$requestId]);
        $delRequest = $stmtDelReq->fetch();

        if ($delRequest) {
            if ($action === 'approve') {
                try {
                    $pdo->beginTransaction();
                    $stmtDeleteEquip = $pdo->prepare("DELETE FROM equipment WHERE id = ?");
                    $stmtDeleteEquip->execute([$delRequest['equipment_id']]);
                    $stmtUpdateDelReq = $pdo->prepare("UPDATE equipment_delete_requests SET request_status='approved', processed_at=NOW(), admin_id=? WHERE id=?");
                    $stmtUpdateDelReq->execute([$adminId, $requestId]);
                    $pdo->commit();
                    $success = "تمت الموافقة على طلب الحذف وحُذفت المعدة فعلياً.";
                } catch (Exception $e) {
                    $pdo->rollBack();
                    $error = "فشل الموافقة على طلب الحذف: " . $e->getMessage();
                }
            } elseif ($action === 'reject') {
                $stmtRejectDel = $pdo->prepare("UPDATE equipment_delete_requests SET request_status='rejected', processed_at=NOW(), admin_id=? WHERE id=?");
                if ($stmtRejectDel->execute([$adminId, $requestId])) {
                    $success = "تم رفض طلب الحذف بنجاح.";
                } else {
                    $error = "فشل رفض طلب الحذف.";
                }
            }
        }
    }

    header("Location: equipment.php");
    exit;
}

// معالجة إضافة / تعديل معدات مباشرة - الرقم التسلسلي معروض وجاهز من الجافاسكريبت
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['type'] ?? '';
    $brand = trim($_POST['brand'] ?? '');
    $serial = trim($_POST['serial_number'] ?? '');
    $status = $_POST['status'] ?? 'متوفرة';
    $notes = trim($_POST['notes'] ?? '');

    if (!$name || !$type || !$serial) {
        $error = "الرجاء ملء الحقول الأساسية: الاسم، النوع، والرقم التسلسلي.";
    } else {
        $stmtCheck = $pdo->prepare("SELECT id FROM equipment WHERE serial_number = ? AND id != ?");
        $stmtCheck->execute([$serial, $id]);
        if ($stmtCheck->fetch()) {
            $error = "الرقم التسلسلي مستخدم من قبل.";
        } else {
            $imageName = '';
            if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
                $fileTmp = $_FILES['image']['tmp_name'];
                $fileName = basename($_FILES['image']['name']);
                $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                $allowedExt = ['jpg', 'jpeg', 'png', 'gif'];
                if (!in_array($fileExt, $allowedExt)) {
                    $error = "نوع ملف الصورة غير مدعوم. الرجاء رفع jpg, jpeg, png أو gif فقط.";
                } else {
                    $newFileName = uniqid('img_', true) . '.' . $fileExt;
                    $dest = $uploadDir . $newFileName;
                    if (move_uploaded_file($fileTmp, $dest)) {
                        $imageName = $newFileName;
                    } else {
                        $error = "فشل رفع الصورة.";
                    }
                }
            }

            if (!$error) {
                if ($id > 0) {
                    if ($imageName) {
                        $stmtOldImg = $pdo->prepare("SELECT image FROM equipment WHERE id = ?");
                        $stmtOldImg->execute([$id]);
                        $oldImgRow = $stmtOldImg->fetch();
                        if ($oldImgRow && $oldImgRow['image']) {
                            $oldImgPath = $uploadDir . $oldImgRow['image'];
                            if (file_exists($oldImgPath)) unlink($oldImgPath);
                        }
                        $stmtUpdate = $pdo->prepare("UPDATE equipment SET name=?, type=?, brand=?, serial_number=?, status=?, notes=?, image=? WHERE id=?");
                        $updated = $stmtUpdate->execute([$name, $type, $brand, $serial, $status, $notes, $imageName, $id]);
                    } else {
                        $stmtUpdate = $pdo->prepare("UPDATE equipment SET name=?, type=?, brand=?, serial_number=?, status=?, notes=? WHERE id=?");
                        $updated = $stmtUpdate->execute([$name, $type, $brand, $serial, $status, $notes, $id]);
                    }
                    if ($updated) {
                        $success = "تم تحديث المعدة بنجاح.";
                    } else {
                        $error = "فشل التحديث.";
                    }
                } else {
                    $stmtInsert = $pdo->prepare("INSERT INTO equipment (name, type, brand, serial_number, status, notes, image) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if ($stmtInsert->execute([$name, $type, $brand, $serial, $status, $notes, $imageName])) {
                        $success = "تمت إضافة المعدة بنجاح.";
                    } else {
                        $error = "فشل الإضافة.";
                    }
                }
                if (!$error) {
                    header("Location: equipment.php?success=1");
                    exit;
                }
            }
        }
    }
}

$stmtEditAddRequests = $pdo->prepare("SELECT r.*, e.name AS current_name FROM equipment_edit_requests r LEFT JOIN equipment e ON r.equipment_id = e.id WHERE r.request_status = 'pending' ORDER BY r.created_at DESC");
$stmtEditAddRequests->execute();
$editAddRequests = $stmtEditAddRequests->fetchAll();

$stmtDeleteRequests = $pdo->prepare("SELECT d.*, e.name, e.type, e.brand, e.serial_number, e.status, e.notes, e.image FROM equipment_delete_requests d LEFT JOIN equipment e ON d.equipment_id = e.id WHERE d.request_status = 'pending' ORDER BY d.created_at DESC");
$stmtDeleteRequests->execute();
$deleteRequests = $stmtDeleteRequests->fetchAll();

$stmtPhotographers = $pdo->prepare("SELECT id, name, specialization FROM photographers WHERE status='نشط' ORDER BY name ASC");
$stmtPhotographers->execute();
$photographers = $stmtPhotographers->fetchAll(PDO::FETCH_ASSOC);

$stmtEq = $pdo->prepare("SELECT * FROM equipment ORDER BY created_at DESC");
$stmtEq->execute();
$equipments = $stmtEq->fetchAll();

$editEquip = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmtEdit = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
    $stmtEdit->execute([$editId]);
    $editEquip = $stmtEdit->fetch();
}

$userName = e($_SESSION['user_name']);
if (isset($_GET['success'])) $success = "تمت العملية بنجاح.";
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>إدارة المعدات - الرقم التسلسلي التلقائي</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet">

<style>
body {
    background: white;
    font-family: "Rubik", sans-serif;
    color: #333;
    padding: 15px;
    min-height: 100vh;
}
.container {
    max-width: 1200px;
    margin: auto;
}
.card {
    background: white;
    padding: 25px;
    border-radius: 12px;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
    margin-bottom: 20px;
}
.form-label {
    font-weight: 600;
    margin-bottom: 8px;
}
.error-msg {
    background: #f8d7da;
    color: #b02a37;
    padding: 10px;
    border-radius: 6px;
    margin-bottom: 15px;
    font-weight: bold;
}
.success-msg {
    background: #d1e7dd;
    color: #0f5132;
    padding: 10px;
    border-radius: 6px;
    margin-bottom: 15px;
    font-weight: bold;
}
table th, table td {
    text-align: center;
    vertical-align: middle !important;
    padding: 12px 8px;
}
table th {
    background: #f9cb08;
    font-weight: 700;
    color: black;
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

<script>
document.addEventListener('DOMContentLoaded', function() {
    const typeSelect = document.getElementById('type');
    const serialInput = document.getElementById('serial_number');

    const isEdit = <?= $editEquip ? 'true' : 'false' ?>;
    if (!isEdit) {
        fetchSerial(typeSelect.value);
        typeSelect.addEventListener('change', function() {
            fetchSerial(this.value);
        });
    }

    async function fetchSerial(type) {
        if (!type) {
            serialInput.value = '';
            return;
        }
        try {
            const response = await fetch('generate_serial.php?type=' + encodeURIComponent(type));
            const data = await response.json();
            if (data && data.next_serial) {
                serialInput.value = data.next_serial;
            } else {
                serialInput.value = '';
            }
        } catch {
            serialInput.value = '';
        }
    }
});
</script>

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
        <li class="nav-item"><a class="nav-link active" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
        <li class="nav-item"><a class="nav-link" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a></li>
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

<?php if ($error) : ?>
    <div class="error-msg"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($success) : ?>
    <div class="success-msg"><?= e($success) ?></div>
<?php endif; ?>

<div class="card">
    <h2><?= $editEquip ? 'تعديل المعدة' : 'إضافة معدات جديدة' ?></h2>
    <form method="post" enctype="multipart/form-data" novalidate>
        <input type="hidden" name="id" value="<?= e($editEquip['id'] ?? '') ?>" />
        <div class="row g-3">
            <div class="col-md-6">
                <label for="name" class="form-label">اسم المعدة *</label>
                <input type="text" id="name" name="name" required class="form-control" value="<?= e($editEquip['name'] ?? '') ?>" />
            </div>
            <div class="col-md-6">
                <label for="type" class="form-label">نوع المعدة *</label>
                <select id="type" name="type" required class="form-select">
                    <?php 
                    $types = ['كاميرا', 'عدسة', 'إضاءة', 'صوت', 'إكسسوار'];
                    $selectedType = $editEquip['type'] ?? '';
                    foreach ($types as $typeOption): ?>
                        <option value="<?= e($typeOption) ?>" <?= ($typeOption === $selectedType) ? 'selected' : '' ?>><?= $typeOption ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label for="brand" class="form-label">الماركة</label>
                <input type="text" id="brand" name="brand" class="form-control" value="<?= e($editEquip['brand'] ?? '') ?>" />
            </div>
            <div class="col-md-6">
                <label for="serial_number" class="form-label">الرقم التسلسلي / الكود *</label>
                <input type="text" id="serial_number" name="serial_number" readonly required class="form-control" value="<?= e($editEquip['serial_number'] ?? '') ?>" />
                <small class="form-text text-muted">يتم توليد الرقم التسلسلي تلقائيًا حسب النوع.</small>
            </div>
            <div class="col-md-6">
                <label for="status" class="form-label">الحالة</label>
                <select id="status" name="status" class="form-select">
                    <?php 
                    $statuses = ['متوفرة', 'معارة', 'تحت الصيانة', 'تالفة'];
                    $selectedStatus = $editEquip['status'] ?? 'متوفرة';
                    foreach ($statuses as $statusOption): ?>
                        <option value="<?= $statusOption ?>" <?= ($statusOption === $selectedStatus) ? 'selected' : '' ?>><?= $statusOption ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label for="image" class="form-label">صورة أساسية للمعدة</label>
                <input type="file" id="image" name="image" class="form-control" accept=".jpg,.jpeg,.png,.gif" />
                <?php if ($editEquip && $editEquip['image'] && file_exists($uploadDir . $editEquip['image'])): ?>
                    <img src="../assets/images/<?= e($editEquip['image']) ?>" alt="صورة المعدة" style="max-width: 120px; margin-top: 8px; border-radius: 6px;">
                <?php endif; ?>
            </div>
            <div class="col-12">
                <label for="notes" class="form-label">ملاحظات</label>
                <textarea id="notes" name="notes" rows="3" class="form-control"><?= e($editEquip['notes'] ?? '') ?></textarea>
            </div>
        </div>
        <div class="mt-3">
            <button type="submit" class="btn btn-primary"><?= $editEquip ? 'تحديث' : 'إضافة' ?></button>
            <?php if ($editEquip): ?>
                <a href="equipment.php" class="btn btn-secondary ms-2">إلغاء</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="card mt-4">
    <h2>طلبات تعديل وإضافة المعدات المعلقة</h2>
    <?php if ($editAddRequests): ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle text-center">
            <thead>
                <tr>
                    <th>نوع الطلب</th>
                    <th>اسم المعدة</th>
                    <th>النوع</th>
                    <th>الماركة</th>
                    <th>الرقم التسلسلي</th>
                    <th>الحالة</th>
                    <th>ملاحظات</th>
                    <th>صورة</th>
                    <th>تاريخ الطلب</th>
                    <th>إجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($editAddRequests as $req): ?>
                <tr>
                    <td><?= e($req['request_type'] === 'add' ? 'إضافة' : 'تعديل') ?></td>
                    <td><?= e($req['current_name'] ?? $req['name']) ?></td>
                    <td><?= e($req['type']) ?></td>
                    <td><?= e($req['brand']) ?></td>
                    <td><?= e($req['serial_number']) ?></td>
                    <td><?= e($req['status']) ?></td>
                    <td title="<?= e($req['notes']) ?>"><?= mb_strlen($req['notes']) > 25 ? e(mb_substr($req['notes'], 0, 25)) . '...' : e($req['notes']) ?></td>
                    <td>
                        <?php if (!empty($req['image']) && file_exists($uploadDir . $req['image'])): ?>
                        <img src="../assets/images/<?= e($req['image']) ?>" alt="صورة" style="max-height:40px; border-radius:5px;">
                        <?php else: ?> - <?php endif; ?>
                    </td>
                    <td><?= date('Y-m-d H:i', strtotime($req['created_at'])) ?></td>
                    <td>
                        <a href="?request_action=approve&request_id=<?= $req['id'] ?>&request_kind=edit_add" class="btn btn-sm btn-success" onclick="return confirm('هل أنت متأكد من الموافقة على هذا الطلب؟');"><i class='bx bx-check'></i></a>
                        <a href="?request_action=reject&request_id=<?= $req['id'] ?>&request_kind=edit_add" class="btn btn-sm btn-danger" onclick="return confirm('هل أنت متأكد من رفض هذا الطلب؟');"><i class='bx bx-x'></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد طلبات تعديل أو إضافة معلقة.</p>
    <?php endif; ?>
</div>

<div class="card mt-4">
    <h2>طلبات حذف المعدات المعلقة</h2>
    <?php if ($deleteRequests): ?>
    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle text-center">
            <thead>
                <tr>
                    <th>اسم المعدة</th>
                    <th>النوع</th>
                    <th>الماركة</th>
                    <th>الرقم التسلسلي</th>
                    <th>الحالة</th>
                    <th>تاريخ الطلب</th>
                    <th>إجراءات</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($deleteRequests as $dreq): ?>
                <tr>
                    <td><?= e($dreq['name'] ?? '-') ?></td>
                    <td><?= e($dreq['type'] ?? '-') ?></td>
                    <td><?= e($dreq['brand'] ?? '-') ?></td>
                    <td><?= e($dreq['serial_number'] ?? '-') ?></td>
                    <td><?= e($dreq['status'] ?? '-') ?></td>
                    <td><?= date('Y-m-d H:i', strtotime($dreq['created_at'])) ?></td>
                    <td>
                        <a href="?request_action=approve&request_id=<?= $dreq['id'] ?>&request_kind=delete" class="btn btn-sm btn-success" onclick="return confirm('هل أنت متأكد من الموافقة على طلب الحذف هذا؟');"><i class='bx bx-check'></i></a>
                        <a href="?request_action=reject&request_id=<?= $dreq['id'] ?>&request_kind=delete" class="btn btn-sm btn-danger" onclick="return confirm('هل أنت متأكد من رفض طلب الحذف هذا؟');"><i class='bx bx-x'></i></a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <p class="text-center text-muted">لا توجد طلبات حذف معلقة.</p>
    <?php endif; ?>
</div>

<section>
<div class="section-title">
    <h2 class="mb-0">قائمة المعدات</h2>
</div>
<div class="table-responsive">
<table class="table table-striped table-hover align-middle text-center">
<thead>
    <tr>
        <th>الصور</th>
        <th>الاسم</th>
        <th>نوع المعدة</th>
        <th>الماركة</th>
        <th>الرقم التسلسلي</th>
        <th>الحالة</th>
        <th>ملاحظات</th>
        <th>QR Code</th>
        <th>تاريخ الإضافة</th>
        <th>تفاصيل</th>
        <th>عمليات</th>
    </tr>
</thead>
<tbody>
<?php if ($equipments): ?>
<?php foreach ($equipments as $eq): ?>
<tr>
    <td>
    <?php if(!empty($eq['image']) && file_exists($uploadDir . $eq['image'])): ?>
        <img src="../assets/images/<?= e($eq['image']) ?>" alt="صورة المعدة" style="max-height:50px; border-radius:5px;" />
    <?php else: ?>
        <i class='bx bx-image-alt' style="font-size:24px; color:#c4c4c4;"></i>
    <?php endif; ?>
    </td>
    <td><?= e($eq['name']) ?></td>
    <td><?= e($eq['type']) ?></td>
    <td><?= e($eq['brand']) ?></td>
    <td><?= e($eq['serial_number']) ?></td>
    <td><?= e($eq['status']) ?></td>
    <td title="<?= e($eq['notes']) ?>"><?= mb_strlen($eq['notes']) > 30 ? e(mb_substr($eq['notes'], 0, 30)) . '...' : e($eq['notes']) ?></td>
    <td>
        <button type="button" class="btn btn-sm btn-outline-primary w-100" onclick="openQRModal('<?= e($eq['serial_number']) ?>')" title="عرض QR Code">
            <i class='bx bx-qrcode'></i> عرض QR
        </button>
    </td>
    <td><?= date('Y-m-d', strtotime($eq['created_at'])) ?></td>
    <td>
        <a href="detail_equipment.php?id=<?= $eq['id'] ?>" class="btn btn-sm btn-info" title="التفاصيل"><i class='bx bx-info-circle'></i></a>
    </td>
    <td>
        <a href="?edit=<?= $eq['id'] ?>" class="btn btn-sm btn-warning" title="تعديل"><i class='bx bx-edit'></i></a>
        <a href="?delete=<?= $eq['id'] ?>" onclick="return confirm('هل أنت متأكد من حذف هذه المعدة؟');" class="btn btn-sm btn-danger" title="حذف"><i class='bx bx-trash'></i></a>
    </td>
</tr>
<?php endforeach; ?>
<?php else: ?>
<tr><td colspan="11">لا توجد معدات مضافة بعد.</td></tr>
<?php endif; ?>
</tbody>
</table>
</div>
</section>

<!-- مودال عرض QR كود -->
<div class="modal fade" id="qrModal" tabindex="-1" aria-labelledby="qrModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content text-center p-4">
          <div class="modal-header border-0">
              <h5 class="modal-title mx-auto" id="qrModalLabel">عرض QR Code</h5>
              <button type="button" class="btn-close position-absolute top-0 end-0 m-3" data-bs-dismiss="modal" aria-label="إغلاق"></button>
          </div>
          <div class="modal-body">
              <div id="qrCodeContainer" style="width:250px; height:250px; margin:auto;"></div>
              <p id="qrCodeText" class="mt-3"></p>
              <button id="downloadQR" class="btn btn-primary mt-3"><i class='bx bx-download'></i> تحميل QR</button>
          </div>
      </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
const qrModal = new bootstrap.Modal(document.getElementById('qrModal'));
const qrCodeContainer = document.getElementById('qrCodeContainer');
const qrCodeText = document.getElementById('qrCodeText');
const downloadQR = document.getElementById('downloadQR');
let currentQRCode = null;

function openQRModal(serial) {
    qrCodeText.textContent = serial;
    qrCodeContainer.innerHTML = '';
    currentQRCode = new QRCode(qrCodeContainer, {
        text: serial,
        width: 250,
        height: 250,
        colorDark: "#000000",
        colorLight: "#ffffff",
        correctLevel: QRCode.CorrectLevel.H
    });
    qrModal.show();
}

downloadQR.addEventListener('click', () => {
    try {
        let imgSrc = '';
        const imgTag = qrCodeContainer.querySelector('img');
        if (imgTag && imgTag.src) {
            imgSrc = imgTag.src;
        } else {
            const canvas = qrCodeContainer.querySelector('canvas');
            if (canvas) {
                imgSrc = canvas.toDataURL("image/png");
            } else {
                throw new Error('لم يتم العثور على صورة أو canvas لرمز QR.');
            }
        }
        const link = document.createElement('a');
        link.href = imgSrc;
        const filenameSafe = qrCodeText.textContent.replace(/[^a-zA-Z0-9_-]/g, "_");
        link.download = `qr_${filenameSafe}.png`;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    } catch (e) {
        alert('حدث خطأ أثناء تحميل صورة QR: ' + e.message);
    }
});
</script>

</body>
</html>
