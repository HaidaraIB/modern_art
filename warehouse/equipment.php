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

$uploadDir = '../assets/images/';

if (isset($_SESSION['error'])) {
    $error = $_SESSION['error'];
    unset($_SESSION['error']);
}
if (isset($_SESSION['success'])) {
    $success = $_SESSION['success'];
    unset($_SESSION['success']);
}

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
                    $stmtInsertRequest = $pdo->prepare("INSERT INTO equipment_edit_requests (equipment_id, name, type, brand, serial_number, status, notes, image, request_type, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'edit', NOW())");
                    $stmtInsertRequest->execute([
                        $id, $name, $type, $brand, $serial, $status, $notes, $imageName
                    ]);
                    $success = "تم إرسال طلب التعديل للمراجعة من قبل الأدمن.";
                } else {
                    $stmtInsert = $pdo->prepare("INSERT INTO equipment (name, type, brand, serial_number, status, notes, image, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                    if ($stmtInsert->execute([$name, $type, $brand, $serial, $status, $notes, $imageName])) {
                        $success = "تمت إضافة المعدة بنجاح.";
                    } else {
                        $error = "فشل الإضافة.";
                    }
                }
                header("Location: equipment.php");
                exit;
            }
        }
    }
}

$whereParts = [];
$params = [];
if (!empty($_GET['filter_type'])) {
    $whereParts[] = "type = ?";
    $params[] = $_GET['filter_type'];
}
if (!empty($_GET['filter_status'])) {
    $whereParts[] = "status = ?";
    $params[] = $_GET['filter_status'];
}
$whereSql = $whereParts ? "WHERE " . implode(' AND ', $whereParts) : "";

$stmt = $pdo->prepare("SELECT * FROM equipment $whereSql ORDER BY created_at DESC");
$stmt->execute($params);
$equipments = $stmt->fetchAll();

$editEquip = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $stmtEdit = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
    $stmtEdit->execute([$editId]);
    $editEquip = $stmtEdit->fetch();
}

$userName = e($_SESSION['user_name']);
$filterType = $_GET['filter_type'] ?? '';
$filterStatus = $_GET['filter_status'] ?? '';

$stmtRequests = $pdo->prepare("
    SELECT r.*, e.name AS current_name 
    FROM equipment_edit_requests r 
    LEFT JOIN equipment e ON r.equipment_id = e.id 
    WHERE r.equipment_id IS NOT NULL 
    ORDER BY r.created_at DESC
");
$stmtRequests->execute();
$requests = $stmtRequests->fetchAll();

$stmtDeleteRequests = $pdo->prepare("
    SELECT d.*, e.name AS equipment_name 
    FROM equipment_delete_requests d 
    LEFT JOIN equipment e ON d.equipment_id = e.id 
    ORDER BY d.created_at DESC
");
$stmtDeleteRequests->execute();
$deleteRequests = $stmtDeleteRequests->fetchAll();

$status_ar = [
    'pending' => 'قيد الانتظار',
    'approved' => 'موافق عليه',
    'rejected' => 'مرفوض',
];
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>إدارة المعدات - مسؤول المخزن</title>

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
    max-width: 1200px;
    margin: auto;
}
.card {
    border-radius: 12px;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
    margin-bottom: 25px;
    background: white;
    padding: 25px;
}
.form-label {
    font-weight: 600;
    margin-bottom: 8px;
}
.error-msg {
    color: #b02a37;
    font-weight: 700;
    margin-bottom: 1rem;
}
.success-msg {
    background-color: #d1e7dd;
    color: #0f5132;
    border: 1px solid #badbcc;
    padding: 15px;
    border-radius: 8px;
    font-weight: 700;
    margin-bottom: 1rem;
    max-width: 600px;
    margin-left: auto;
    margin-right: auto;
    opacity: 1;
    transition: opacity 0.5s ease;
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
.request-status {
    font-weight: 700;
    padding: 4px 12px;
    border-radius: 20px;
    display: inline-block;
    min-width: 80px;
}
.status-pending {
    background-color: #fff3cd;
    color: #664d03;
}
.status-approved {
    background-color: #d1e7dd;
    color: #0f5132;
}
.status-rejected {
    background-color: #f8d7da;
    color: #842029;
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

<nav class="navbar navbar-expand-lg navbar-light" style="background-color:#f9cb08;">
  <div class="container-fluid">
      <!-- الشعار هنا -->
      <a class="navbar-brand text-dark fw-bold" href="dashboard.php">
          <img src="../assets/logo.png" alt="شعار الجهاز" style="height: 60px; max-width: 250px; object-fit: contain;" />
      </a>
      <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
          <span class="navbar-toggler-icon"></span>
      </button>
      <div class="collapse navbar-collapse" id="navbarNav">
          <ul class="navbar-nav me-auto mb-2 mb-lg-0">
              <li class="nav-item"><a class="nav-link <?= ($_SERVER['PHP_SELF'] ?? '') === '/warehouse/dashboard.php' ? 'active' : '' ?>" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة تحكم</a></li>
              <li class="nav-item"><a class="nav-link active" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a></li>
              <li class="nav-item"><a class="nav-link" href="orders.php"><i class='bx bx-file'></i> الاردورات</a></li>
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
    <h2><?= $editEquip ? "طلب تعديل المعدة" : "إضافة معدة جديدة" ?></h2>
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
                    foreach($types as $type):
                    ?>
                        <option value="<?= $type ?>" <?= ($type === $selectedType) ? 'selected' : '' ?>><?= $type ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label for="brand" class="form-label">الماركة</label>
                <input type="text" id="brand" name="brand" class="form-control" value="<?= e($editEquip['brand'] ?? '') ?>" />
            </div>
            <div class="col-md-6">
                <label for="serial_number" class="form-label">الرقم التسلسلي / الكود *</label>
                <input type="text" id="serial_number" name="serial_number" <?= $editEquip ? '' : 'readonly' ?> required class="form-control" value="<?= e($editEquip['serial_number'] ?? '') ?>" />
                <?php if (!$editEquip): ?>
                <small class="form-text text-muted">سيتم توليد الرقم التسلسلي تلقائياً عند اختيار نوع المعدة.</small>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label for="status" class="form-label">الحالة</label>
                <select id="status" name="status" class="form-select">
                    <?php
                    $statuses = ['متوفرة', 'معارة', 'تحت الصيانة', 'تالفة'];
                    $selectedStatus = $editEquip['status'] ?? 'متوفرة';
                    foreach ($statuses as $status):
                    ?>
                    <option value="<?= $status ?>" <?= ($status === $selectedStatus) ? 'selected' : '' ?>><?= $status ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label for="notes" class="form-label">ملاحظات</label>
                <textarea id="notes" name="notes" rows="3" class="form-control"><?= e($editEquip['notes'] ?? '') ?></textarea>
            </div>
            <div class="col-md-6">
                <label for="image" class="form-label">صورة أساسية للمعدة</label>
                <input type="file" id="image" name="image" class="form-control" accept=".jpg,.jpeg,.png,.gif" />
                <?php if ($editEquip && $editEquip['image'] && file_exists($uploadDir . $editEquip['image'])): ?>
                    <img src="../assets/images/<?= e($editEquip['image']) ?>" alt="صورة المعدة" style="max-width: 120px; margin-top: 8px; border-radius: 6px;">
                <?php endif; ?>
            </div>
        </div>
        <div class="mt-3">
            <button type="submit" class="btn btn-primary"><?= $editEquip ? "طلب تعديل" : "إضافة" ?></button>
            <?php if($editEquip): ?>
                <a href="equipment.php" class="btn btn-secondary ms-2">إلغاء</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<section class="mt-4">
    <h2>قائمة المعدات</h2>
    <?php if ($equipments): ?>
        <div class="mb-3 d-flex flex-wrap gap-2 align-items-center justify-content-between">
            <div class="input-group" style="max-width: min(100%, 32rem);">
                <span class="input-group-text bg-white" aria-hidden="true"><i class='bx bx-search'></i></span>
                <input type="search" id="equipmentListSearch" class="form-control" placeholder="ابحث بالاسم، النوع، الماركة، الرقم التسلسلي، الحالة أو الملاحظات…" autocomplete="off" aria-label="بحث في قائمة المعدات" />
            </div>
            <span id="equipmentSearchCount" class="text-muted small"></span>
        </div>
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle" id="equipmentListTable">
                <thead>
                <tr>
                    <th>الصور</th>
                    <th>الاسم</th>
                    <th>نوع المعدة</th>
                    <th>الماركة</th>
                    <th>الرقم التسلسلي</th>
                    <th>الحالة</th>
                    <th>ملاحظات</th>
                    <th>تاريخ الإضافة</th>
                    <th>طلب تعديل</th>
                    <th>طلب حذف</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($equipments as $eq): ?>
                    <?php
                    $eqSearchBlob = mb_strtolower(
                        trim(
                            ($eq['name'] ?? '') . ' ' .
                            ($eq['type'] ?? '') . ' ' .
                            ($eq['brand'] ?? '') . ' ' .
                            ($eq['serial_number'] ?? '') . ' ' .
                            ($eq['status'] ?? '') . ' ' .
                            ($eq['notes'] ?? '')
                        ),
                        'UTF-8'
                    );
                    ?>
                    <tr data-equipment-search="<?= e($eqSearchBlob) ?>">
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
                        <td><?= date('Y-m-d', strtotime($eq['created_at'])) ?></td>
                        <td>
                            <a href="?edit=<?= $eq['id'] ?>" class="btn btn-sm btn-warning" title="طلب تعديل"><i class='bx bx-edit'></i></a>
                        </td>
                        <td>
                            <form method="post" action="request_delete.php" style="display:inline;" onsubmit="return confirm('هل أنت متأكد من طلب حذف هذه المعدة؟');">
                                <input type="hidden" name="equipment_id" value="<?= $eq['id'] ?>" />
                                <button type="submit" class="btn btn-sm btn-danger" title="طلب حذف">
                                    <i class='bx bx-trash'></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p id="equipmentListNoResults" class="text-center text-muted py-3 d-none">لا توجد معدات تطابق البحث.</p>
    <?php else: ?>
        <p class="text-center fs-5 mt-4 text-muted">لا توجد معدات مضافة بعد.</p>
    <?php endif; ?>
</section>

<section class="mt-5">
    <h2>سجل طلبات التعديل والحذف</h2>
    <?php if ($requests || $deleteRequests): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle text-center">
                <thead>
                    <tr>
                        <th>نوع الطلب</th>
                        <th>اسم المعدة</th>
                        <th>النوع</th>
                        <th>الماركة</th>
                        <th>الرقم التسلسلي</th>
                        <th>الحالة</th>
                        <th>ملاحظات</th>
                        <th>حالة الطلب</th>
                        <th>تاريخ الطلب</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $r): ?>
                    <tr>
                        <td><?= ucfirst(e($r['request_type'])) ?></td>
                        <td><?= e($r['current_name'] ?? '-') ?></td>
                        <td><?= e($r['type']) ?></td>
                        <td><?= e($r['brand']) ?></td>
                        <td><?= e($r['serial_number']) ?></td>
                        <td><?= e($r['status']) ?></td>
                        <td title="<?= e($r['notes']) ?>"><?= nl2br(e($r['notes'])) ?></td>
                        <?php $cls = 'status-' . $r['request_status']; ?>
                        <td class="request-status <?= $cls ?>"><?= e($status_ar[$r['request_status']] ?? $r['request_status']) ?></td>
                        <td><?= date('Y-m-d H:i', strtotime($r['created_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php foreach ($deleteRequests as $d): 
                        $stmtEq = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
                        $stmtEq->execute([$d['equipment_id']]);
                        $eqInfo = $stmtEq->fetch();
                    ?>
                    <tr>
                        <td>حذف</td>
                        <td><?= e($d['equipment_name'] ?? ($eqInfo['name'] ?? '-')) ?></td>
                        <td><?= e($eqInfo['type'] ?? '-') ?></td>
                        <td><?= e($eqInfo['brand'] ?? '-') ?></td>
                        <td><?= e($eqInfo['serial_number'] ?? '-') ?></td>
                        <td><?= e($eqInfo['status'] ?? '-') ?></td>
                        <td>-</td>
                        <?php $clsDel = 'status-' . $d['request_status']; ?>
                        <td class="request-status <?= $clsDel ?>"><?= e($status_ar[$d['request_status']] ?? $d['request_status']) ?></td>
                        <td><?= date('Y-m-d H:i', strtotime($d['created_at'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <p class="text-center text-muted">لا توجد طلبات تعديل أو حذف سابقة.</p>
    <?php endif; ?>
</section>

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

// توليد الرقم التسلسلي تلقائياً عند اختيار نوع المعدة (مأخوذ من admin/equipment.php مع تعديل المسار)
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
            const response = await fetch('../admin/generate_serial.php?type=' + encodeURIComponent(type));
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

(function () {
    const input = document.getElementById('equipmentListSearch');
    const table = document.getElementById('equipmentListTable');
    const noResults = document.getElementById('equipmentListNoResults');
    const countEl = document.getElementById('equipmentSearchCount');
    if (!input || !table) return;
    const rows = table.querySelectorAll('tbody tr[data-equipment-search]');
    const total = rows.length;
    function filterEquipmentList() {
        const raw = input.value.trim();
        const q = raw.toLocaleLowerCase('ar');
        let visible = 0;
        rows.forEach((tr) => {
            const hay = (tr.getAttribute('data-equipment-search') || '').toLocaleLowerCase('ar');
            const show = !raw || hay.includes(q);
            tr.classList.toggle('d-none', !show);
            if (show) visible++;
        });
        if (noResults) {
            noResults.classList.toggle('d-none', !(raw && visible === 0 && total > 0));
        }
        if (countEl) {
            countEl.textContent = raw ? ('عرض ' + visible + ' من ' + total) : '';
        }
    }
    input.addEventListener('input', filterEquipmentList);
})();
</script>

</body>
</html>
