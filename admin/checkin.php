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
$error = '';
$success = '';
$order_search = trim($_GET['order_search'] ?? '');

// معالجة إرجاع معدات بناءً على رقم الأوردر المحدد في النموذج
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['return_order'])) {
    $order_id = (int)$_POST['return_order'];
    $statuses = $_POST['status'] ?? [];
    $notes = trim($_POST['notes'] ?? '');
    $equipment_photos = $_POST['equipment_photos'] ?? [];

    // تحقق من أن لكل معدة حالة وصور
    $stmtEquipments = $pdo->prepare("SELECT id, equipment_id FROM equipment_history WHERE order_id = ? AND check_in_date IS NULL");
    $stmtEquipments->execute([$order_id]);
    $equipmentsToReturn = $stmtEquipments->fetchAll();

    $missingPhotosEquipments = [];
    $missingStatusEquipments = [];

    foreach ($equipmentsToReturn as $eq) {
        if (empty($statuses[$eq['equipment_id']])) {
            $missingStatusEquipments[] = $eq['equipment_id'];
        }
        if (empty($equipment_photos[$eq['equipment_id']]) || !is_array($equipment_photos[$eq['equipment_id']]) || count($equipment_photos[$eq['equipment_id']]) === 0) {
            $missingPhotosEquipments[] = $eq['equipment_id'];
        }
    }

    if (!empty($missingStatusEquipments) || !empty($missingPhotosEquipments)) {
        // أسماء المعدات المفقودة للحالات أو الصور
        $missingEquipments = [];
        if (!empty($missingStatusEquipments) || !empty($missingPhotosEquipments)) {
            $idsToCheck = array_unique(array_merge($missingStatusEquipments, $missingPhotosEquipments));
            $placeholders = implode(',', array_fill(0, count($idsToCheck), '?'));
            $stmtNames = $pdo->prepare("SELECT name FROM equipment WHERE id IN ($placeholders)");
            $stmtNames->execute($idsToCheck);
            $names = $stmtNames->fetchAll(PDO::FETCH_COLUMN);
            $missingEquipments = $names ?: [];
        }
        $error = "يجب تحديد حالة والتقاط صورة واحدة على الأقل لكل معدة: " . implode(', ', $missingEquipments);
    } else {
        try {
            $pdo->beginTransaction();

            $stmtUpdateHistory = $pdo->prepare("UPDATE equipment_history SET check_in_date = NOW(), status = ?, notes = ?, image = ? WHERE id = ?");
            $stmtUpdateEquipment = $pdo->prepare("UPDATE equipment SET status = ? WHERE id = ?");

            $uploadDir = '../warehouse/return_images/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            foreach ($equipmentsToReturn as $eq) {
                $equipment_id = $eq['equipment_id'];
                $history_id = $eq['id'];
                $currentStatus = $statuses[$equipment_id] ?? 'سليم';
                $photosData = $equipment_photos[$equipment_id];

                // رفع الصور وحفظ أسمائها
                $savedFilenames = [];
                foreach ($photosData as $index => $imgData) {
                    if (preg_match('/^data:image\/(\w+);base64,/', $imgData, $type)) {
                        $imgBase64 = substr($imgData, strpos($imgData, ',') + 1);
                        $imgBinary = base64_decode($imgBase64);
                        $ext = strtolower($type[1]);
                        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif'])) continue;
                        $fileName = 'return_' . $equipment_id . '_' . time() . "_{$index}." . $ext;
                        file_put_contents($uploadDir . $fileName, $imgBinary);
                        $savedFilenames[] = $fileName;
                    }
                }

                $imageDB = implode(',', $savedFilenames);
                $notesToSave = !empty($notes) ? $notes : null;

                $stmtUpdateHistory->execute([$currentStatus, $notesToSave, $imageDB, $history_id]);

                // تحديث حالة المعدة بناءً على حالة الإرجاع
                $newEquipStatus = ($currentStatus === 'سليم') ? 'متوفرة' : 'تحت الصيانة';
                $stmtUpdateEquipment->execute([$newEquipStatus, $equipment_id]);
            }

            $pdo->commit();
            $success = "تم تسجيل إرجاع المعدات المرتبطة بالأوردر بنجاح.";
            header("Location: checkin.php?success=1");
            exit;
        } catch (Exception $ex) {
            $pdo->rollBack();
            $error = "حدث خطأ أثناء عملية الإرجاع: " . $ex->getMessage();
        }
    }
}

if (isset($_GET['success'])) {
    $success = "تم تسجيل إرجاع المعدات بنجاح.";
}

$sqlBorrowed = "
    SELECT 
        eh.order_id,
        o.order_number,
        GROUP_CONCAT(CONCAT(e.name, ' (', e.serial_number, ')') SEPARATOR ', ') AS equipment_names,
        MIN(eh.check_out_date) AS earliest_check_out,
        u.name AS responsible_name
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN users u ON eh.user_id = u.id
    WHERE eh.check_in_date IS NULL
";

$params = [];
if ($order_search) {
    $sqlBorrowed .= " AND o.order_number LIKE ?";
    $params[] = "%" . $order_search . "%";
}

$sqlBorrowed .= "
    GROUP BY eh.order_id, o.order_number, u.name
    ORDER BY earliest_check_out DESC
";
$stmtBorrowed = $pdo->prepare($sqlBorrowed);
$stmtBorrowed->execute($params);
$borrowedOrders = $stmtBorrowed->fetchAll();

$sqlReturnHistory = "
    SELECT eh.id, e.name, e.serial_number, o.order_number, u.name AS user_name, eh.check_out_date, eh.check_in_date, eh.status, eh.notes, eh.image
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN users u ON eh.user_id = u.id
    WHERE eh.check_in_date IS NOT NULL
    ORDER BY eh.check_in_date DESC
    LIMIT 20
";
$stmtReturnHistory = $pdo->query($sqlReturnHistory);
$returnHistory = $stmtReturnHistory->fetchAll();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>إرجاع المعدات - إدارة المعدات</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />

<style>
body {
    background: white;
    font-family: "Rubik", sans-serif;
    color: #333;
    padding: 15px;
    min-height: 100vh;
}
.container { max-width: 1100px; margin: auto; }
h1 { text-align: center; margin-bottom: 25px; font-weight: 700; }
.card {
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 0 12px rgba(0,0,0,0.15);
    margin-bottom: 20px;
    padding: 20px;
}
.form-label { font-weight: 600; }
.error-msg {
    color: #b02a37;
    font-weight: 700;
    margin-bottom: 1rem;
    background: #f8d7da;
    padding: 10px;
    border-radius: 5px;
    border: 1px solid #f5c6cb;
}
.success-msg {
    color: #155724;
    font-weight: 700;
    margin-bottom: 1rem;
    background: #d4edda;
    padding: 10px;
    border-radius: 5px;
    border: 1px solid #c3e6cb;
}
.image-preview {
    max-width: 200px;
    margin-top: 10px;
    border-radius: 8px;
    box-shadow: 0 0 6px rgba(0,0,0,0.1);
}
table th, table td {
    text-align: center;
    vertical-align: middle !important;
}
table th {
    background: #f9cb08;
    font-weight: 700;
    color: #000;
}
#camera-container { margin-bottom: 15px; }
#photos-preview { display: flex; flex-wrap: wrap; gap: 10px; }
#photos-preview div {
    position: relative;
    width: 120px;
    height: 90px;
    border: 1px solid #ccc;
    border-radius: 6px;
    overflow: hidden;
    cursor: pointer;
}
#photos-preview img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
#photos-preview button {
    position: absolute;
    top: 2px;
    right: 4px;
    background: #dc3545;
    color: white;
    border: none;
    border-radius: 50%;
    width: 22px;
    height: 22px;
    font-size: 18px;
    cursor: pointer;
    line-height: 0;
}
.btn-primary {
    background-color: #f9cb08;
    border-color: #f9cb08;
    color: black;
    font-weight: 600;
}
.btn-primary:hover {
    background-color: #e6b800;
    border-color: #e6b800;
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
.equipment-section {
    margin-bottom: 20px;
    padding: 15px;
    border: 2px solid #ddd;
    border-radius: 10px;
}
.equipment-section.active {
    border-color: #f9cb08;
    background: #fff9db;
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
          <li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
          <li class="nav-item"><a class="nav-link" href="notifications.php"><i class='bx bx-bell'></i> التنبيهات</a></li>
          <li class="nav-item"><a class="nav-link active" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
          <li class="nav-item"><a class="nav-link" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
        </ul>
        <span class="navbar-text me-3">مرحبا، <?= $userName ?></span>
        <a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
      </div>
  </div>
</nav>

<div class="container mt-4">

<h1>إرجاع المعدات</h1>

<?php if ($error): ?>
    <div class="error-msg"><?= e($error) ?></div>
<?php elseif ($success): ?>
    <div class="success-msg"><?= e($success) ?></div>
<?php endif; ?>

<!-- نموذج البحث -->
<div class="card mb-4 p-3">
  <form method="GET" class="d-flex gap-2">
    <input type="text" name="order_search" class="form-control" placeholder="ابحث برقم الأوردر" value="<?= e($order_search) ?>">
    <button type="submit" class="btn btn-primary"><i class='bx bx-search'></i> بحث</button>
  </form>
</div>

<?php if ($borrowedOrders): ?>
    <?php foreach ($borrowedOrders as $order): ?>
        <div class="card mb-4">
            <h5>رقم الأوردر: <?= e($order['order_number'] ?: '-') ?></h5>
            <p>المعدات: <?= e($order['equipment_names'] ?: '-') ?></p>
            <p>تاريخ الإعارة: <?= e(date('Y-m-d H:i', strtotime($order['earliest_check_out']))) ?></p>
            <p>مسؤول الإعارة: <?= e($order['responsible_name'] ?: '-') ?></p>

            <?php
                // جلب المعدات المفتوحة (غير معادة) في هذا الأوردر للمستخدم الحالي
                $stmtEqCheck = $pdo->prepare("SELECT eh.id AS hist_id, e.id AS equipment_id, e.name, e.serial_number FROM equipment_history eh JOIN equipment e ON eh.equipment_id = e.id WHERE eh.order_id = ? AND eh.check_in_date IS NULL");
                $stmtEqCheck->execute([$order['order_id'] ?? $order['order_id']]);
                $undoneEquipments = $stmtEqCheck->fetchAll();
            ?>

            <form method="post" enctype="multipart/form-data" id="return-form-<?= e($order['order_id']) ?>">
                <input type="hidden" name="return_order" value="<?= (int)($order['order_id'] ?? 0) ?>" />
                
                <?php foreach ($undoneEquipments as $eq): ?>
                <div class="equipment-section" data-eqid="<?= e($eq['equipment_id']) ?>" data-histid="<?= e($eq['hist_id']) ?>">
                    <h6><?= e($eq['name']) ?> (<?= e($eq['serial_number']) ?>)</h6>
                    <div class="mb-3">
                        <label class="form-label">حالة الإرجاع</label>
                        <select class="form-select status-select" name="status[<?= e($eq['equipment_id']) ?>]" required>
                            <option value="">اختر الحالة</option>
                            <option value="سليم">سليم</option>
                            <option value="ناقص">ناقص</option>
                            <option value="تالف">تالف</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">التقاط صور الإرجاع</label>
                        <div class="camera-container">
                            <video id="video-<?= e($eq['equipment_id']) ?>" width="320" height="240" autoplay muted playsinline style="border-radius:8px;border:1px solid #ccc;display:none;"></video>
                            <button type="button" class="btn btn-outline-primary start-camera-btn" data-eqid="<?= e($eq['equipment_id']) ?>">تشغيل الكاميرا</button>
                            <button type="button" class="btn btn-success capture-photo-btn" data-eqid="<?= e($eq['equipment_id']) ?>" disabled>التقاط صورة</button>
                        </div>
                        <div id="photos-preview-<?= e($eq['equipment_id']) ?>" class="photos-preview d-flex flex-wrap gap-2 mt-2"></div>
                        <div id="photos-inputs-<?= e($eq['equipment_id']) ?>"></div>
                    </div>
                </div>
                <?php endforeach; ?>

                <div class="mb-3">
                    <label for="notes-<?= e($order['order_id']) ?>" class="form-label">ملاحظات عامّة (اختياري)</label>
                    <textarea name="notes" id="notes-<?= e($order['order_id']) ?>" rows="3" class="form-control"></textarea>
                </div>

                <button type="submit" class="btn btn-primary">تسجيل إرجاع الأوردر</button>
            </form>
        </div>
    <?php endforeach; ?>
<?php else: ?>
    <p class="text-center fs-5 mt-4">لا توجد معدات معارة حالياً.</p>
<?php endif; ?>

<!-- سجل إرجاع المعدات -->
<div class="card mt-5">
    <h2>سجل إرجاع المعدات (آخر 20)</h2>
    <?php if ($returnHistory): ?>
    <div class="table-responsive">
        <table class="table table-bordered table-striped text-center align-middle">
          <thead>
            <tr>
              <th>اسم المعدة</th>
              <th>الرقم التسلسلي</th>
              <th>رقم الأوردر</th>
              <th>المستلم</th>
              <th>تاريخ الإعارة</th>
              <th>تاريخ الإرجاع</th>
              <th>حالة الإرجاع</th>
              <th>ملاحظات</th>
              <th>صور الإرجاع</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($returnHistory as $rec): ?>
            <tr>
              <td><?= e($rec['name']) ?></td>
              <td><?= e($rec['serial_number']) ?></td>
              <td><?= e($rec['order_number'] ?: '-') ?></td>
              <td><?= e($rec['user_name'] ?: '-') ?></td>
              <td><?= e(date('Y-m-d H:i', strtotime($rec['check_out_date']))) ?></td>
              <td><?= e(date('Y-m-d H:i', strtotime($rec['check_in_date']))) ?></td>
              <td><?= e($rec['status']) ?></td>
              <td><?= nl2br(e($rec['notes'])) ?></td>
             <td>
<?php if (!empty($rec['image'])):
    $photos = explode(',', $rec['image']);
    foreach ($photos as $photo):
        $filename = trim($photo);
        $webPath = '/Adaramodat/warehouse/return_images/' . htmlspecialchars(basename($filename));
?>
    <a href="<?= $webPath ?>" target="_blank">
        <img src="<?= $webPath ?>" alt="صورة حالة المعدة" style="max-height: 60px; margin: 2px; border-radius: 4px;" />
    </a>
<?php endforeach; else: ?>
    -
<?php endif; ?>
</td>

            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
    </div>
    <?php else: ?>
      <p class="text-center fs-5 mt-3">لا توجد سجلات إرجاع حتى الآن.</p>
    <?php endif; ?>
</div>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const forms = document.querySelectorAll('form[id^="return-form-"]');

    forms.forEach(form => {
        let streams = {};
        
        // بدء الكاميرا لكل معدة
        form.querySelectorAll('.start-camera-btn').forEach(button => {
            button.addEventListener('click', async () => {
                let equipId = button.getAttribute('data-eqid');
                let video = form.querySelector(`#video-${equipId}`);
                let captureBtn = form.querySelector(`.capture-photo-btn[data-eqid='${equipId}']`);

                try {
                    if (!streams[equipId]) {
                        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { exact: "environment" } } });
                        streams[equipId] = stream;
                        video.srcObject = stream;
                        video.style.display = 'block';
                        captureBtn.disabled = false;
                        button.textContent = 'إيقاف الكاميرا';
                    } else {
                        // إيقاف الكاميرا
                        streams[equipId].getTracks().forEach(track => track.stop());
                        streams[equipId] = null;
                        video.style.display = 'none';
                        captureBtn.disabled = true;
                        button.textContent = 'تشغيل الكاميرا';
                    }
                } catch (err) {
                    alert('تعذّر تشغيل الكاميرا: ' + err);
                }
            });
        });

        // التقاط صورة لكل معدة
        form.querySelectorAll('.capture-photo-btn').forEach(button => {
            button.addEventListener('click', () => {
                let equipId = button.getAttribute('data-eqid');
                let video = form.querySelector(`#video-${equipId}`);
                const photosPreview = form.querySelector(`#photos-preview-${equipId}`);
                const photosInputs = form.querySelector(`#photos-inputs-${equipId}`);

                if (!streams[equipId]) {
                    alert('يرجى تشغيل الكاميرا أولاً لكل معدة.');
                    return;
                }
                if (!video) return;

                const canvas = document.createElement('canvas');
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                const ctx = canvas.getContext('2d');
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                const dataUrl = canvas.toDataURL('image/png');

                // إنشاء عنصر الصورة مع زر الحذف
                const container = document.createElement('div');
                container.className = 'photo-item';

                const img = document.createElement('img');
                img.src = dataUrl;
                container.appendChild(img);

                const delBtn = document.createElement('button');
                delBtn.type = 'button';
                delBtn.textContent = '×';
                delBtn.className = 'delete-btn';
                delBtn.addEventListener('click', () => {
                    photosPreview.removeChild(container);
                    photosInputs.removeChild(hiddenInput);
                });
                container.appendChild(delBtn);

                photosPreview.appendChild(container);

                let hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = `equipment_photos[${equipId}][]`;
                hiddenInput.value = dataUrl;
                photosInputs.appendChild(hiddenInput);
            });
        });

        // منع الإرسال إن لم تكن كل معدة تحتوي على صورة وحالة
        form.addEventListener('submit', e => {
            const missing = [];
            form.querySelectorAll('.equipment-section').forEach(section => {
                const equipId = section.getAttribute('data-eqid');
                const statusSelect = section.querySelector('.status-select');
                const photosInputs = section.querySelector(`#photos-inputs-${equipId}`);

                if (!statusSelect.value) {
                    missing.push(`حالة المعدة ${section.querySelector('h6').innerText}`);
                }
                if (!photosInputs || photosInputs.children.length === 0) {
                    missing.push(`صور المعدة ${section.querySelector('h6').innerText}`);
                }
            });
            if (missing.length > 0) {
                e.preventDefault();
                alert("يجب تعبئة الحقول التالية:\n" + missing.join("\n"));
                return false;
            }
            return true;
        });
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
