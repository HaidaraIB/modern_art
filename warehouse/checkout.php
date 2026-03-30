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
$user_id = (int)$_SESSION['user_id'];
$error = '';
$success = '';

// معالجة طلب AJAX لجلب بيانات الأوردر
if (isset($_GET['get_order_data']) && !empty($_GET['order_number'])) {
    $order_number = trim($_GET['order_number']);
    
    $stmt = $pdo->prepare("
        SELECT o.*, p.name as photographer_name, p.id as photographer_id,
               GROUP_CONCAT(oe.equipment_id) as equipment_ids,
               GROUP_CONCAT(CONCAT(e.name, ' (', e.serial_number, ')') SEPARATOR ', ') as equipment_names
        FROM orders o 
        LEFT JOIN photographers p ON o.photographer_id = p.id
        LEFT JOIN order_equipment oe ON o.id = oe.order_id
        LEFT JOIN equipment e ON oe.equipment_id = e.id
        WHERE o.order_number = ?
        GROUP BY o.id
    ");
    $stmt->execute([$order_number]);
    $orderData = $stmt->fetch();
    
    header('Content-Type: application/json');
    echo json_encode($orderData ?: []);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['equipment_ids']) && isset($_POST['order_number']) && isset($_POST['user_id'])) {
    $equipment_ids = $_POST['equipment_ids'];
    $order_number = trim($_POST['order_number']);
    $photographer_id = (int)$_POST['user_id'];
    $notes = trim($_POST['notes'] ?? '');
    $equipment_photos = $_POST['equipment_photos'] ?? [];

    if (!$photographer_id || !$order_number || empty($equipment_ids)) {
        $error = "يرجى تعبئة جميع الحقول المطلوبة.";
    } else {
        // تحقق من وجود صور لكل معدة
        $missingPhotos = [];
        foreach ($equipment_ids as $eqId) {
            if (empty($equipment_photos[$eqId])) {
                // اسم المعدات
                $stmtEqName = $pdo->prepare("SELECT name FROM equipment WHERE id = ?");
                $stmtEqName->execute([$eqId]);
                $eqData = $stmtEqName->fetch();
                $missingPhotos[] = $eqData['name'] ?? "معدة رقم $eqId";
            }
        }
        if (!empty($missingPhotos)) {
            $error = "يجب التقاط صور للمعدات التالية: " . implode(', ', $missingPhotos);
        } else {
            try {
                $pdo->beginTransaction();

                $stmtOrder = $pdo->prepare("SELECT id FROM orders WHERE order_number = ?");
                $stmtOrder->execute([$order_number]);
                $order = $stmtOrder->fetch();
                if ($order) {
                    $order_id = $order['id'];
                } else {
                    $stmtInsertOrder = $pdo->prepare("INSERT INTO orders (order_number, client_name, start_date, end_date, photographer_id, created_at) VALUES (?, ?, NOW(), NOW(), ?, NOW())");
                    $stmtInsertOrder->execute([$order_number, '', $photographer_id]);
                    $order_id = $pdo->lastInsertId();
                }

                $uploadDir = '../assets/checkout_photos/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

                $stmtUpdateEq = $pdo->prepare("UPDATE equipment SET status = 'معارة' WHERE id = ?");
                $stmtInsertHistory = $pdo->prepare("
                    INSERT INTO equipment_history 
                    (equipment_id, order_id, user_id, photographer_id, check_out_date, status, notes, delivery_photo) 
                    VALUES (?, ?, ?, ?, NOW(), 'سليم', ?, ?)
                ");

                foreach ($equipment_ids as $eqId) {
                    $eqIdInt = (int)$eqId;
                    $stmtUpdateEq->execute([$eqIdInt]);
                    
                    $photoFiles = [];
                    if (!empty($equipment_photos[$eqId])) {
                        foreach ($equipment_photos[$eqId] as $index => $imgData) {
                            if (preg_match('/^data:image\/(\w+);base64,/', $imgData, $type)) {
                                $imgData = substr($imgData, strpos($imgData, ',') + 1);
                                $imgData = base64_decode($imgData);
                                $ext = strtolower($type[1]);
                                if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif'])) {
                                    $fileName = 'checkout_' . $order_id . '_eq_' . $eqIdInt . '_' . time() . "_{$index}." . $ext;
                                    file_put_contents($uploadDir . $fileName, $imgData);
                                    $photoFiles[] = $fileName;
                                }
                            }
                        }
                    }
                    
                    $photoString = implode(',', $photoFiles);
                    $stmtInsertHistory->execute([$eqIdInt, $order_id, $user_id, $photographer_id, $notes, $photoString]);
                }

                $pdo->commit();
                $success = "تم استلام وتسليم المعدات بنجاح.";
                header("Location: checkout.php?success=1");
                exit;

            } catch (Exception $ex) {
                $pdo->rollBack();
                $error = "حدث خطأ أثناء عملية التسليم: " . $ex->getMessage();
            }
        }
    }
}

if (isset($_GET['success'])) {
    $success = "تم استلام وتسليم المعدات بنجاح.";
}

$sqlAllEquipments = "SELECT id, name, serial_number, status FROM equipment ORDER BY name ASC";
$stmtAllEq = $pdo->query($sqlAllEquipments);
$allEquipments = $stmtAllEq->fetchAll();

$stmtPhotographers = $pdo->query("SELECT id, name FROM photographers WHERE status='نشط' ORDER BY name ASC");
$photographers = $stmtPhotographers->fetchAll();

$stmtOrdersList = $pdo->query("SELECT id, order_number, client_name FROM orders ORDER BY id DESC");
$ordersList = $stmtOrdersList->fetchAll();

$sqlHistory = "
    SELECT eh.id, e.name, e.serial_number, o.order_number, 
           u.name AS user_name, 
           p.name AS photographer_name, 
           eh.check_out_date, eh.status, eh.notes, eh.delivery_photo
    FROM equipment_history eh
    JOIN equipment e ON eh.equipment_id = e.id
    LEFT JOIN orders o ON eh.order_id = o.id
    LEFT JOIN users u ON eh.user_id = u.id
    LEFT JOIN photographers p ON eh.photographer_id = p.id
    ORDER BY eh.check_out_date DESC
    LIMIT 20
";
$stmtHistory = $pdo->query($sqlHistory);
$historyRecords = $stmtHistory->fetchAll();
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>استلام/تسليم المعدات - مسؤول المخزن</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="../assets/app-global.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="https://fonts.googleapis.com/css2?family=Rubik:wght@300;400;500;600;700&display=swap" rel="stylesheet" />
<script src="https://unpkg.com/html5-qrcode"></script>

<style>
    body {
        background: white;
        font-family: "Rubik", sans-serif;
        color: #333;
        padding: 15px;
        min-height: 100vh;
    }
    .container { max-width: 900px; margin: auto; }
    h1 { text-align: center; margin-bottom: 30px; font-weight: 700; }
    .card { background: #fff; border-radius: 12px; box-shadow: 0 0 12px rgba(0,0,0,0.15); padding: 20px; margin-bottom: 30px; }
    .form-label { font-weight: 600; }
    .error-msg { color: #b02a37; font-weight: 700; margin-bottom: 1rem; }
    .success-msg { color: #155724; font-weight: 700; margin-bottom: 1rem; }
    table { width: 100%; background: #fff; border-radius: 12px; box-shadow: 0 0 12px rgba(0,0,0,0.15); overflow: hidden; }
    th { background-color: #f9cb08 !important; text-align: center; }
    td { text-align: center; vertical-align: middle; }
    #camera-container { margin-bottom: 15px; }
    .photos-preview { display: flex; flex-wrap: wrap; gap: 10px; margin-top:10px; }
    .photo-item {
        position: relative;
        width: 120px;
        height: 90px;
        border: 1px solid #ccc;
        border-radius: 6px;
        overflow: hidden;
        cursor: pointer;
    }
    .photo-item img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }
    .photo-item .delete-btn {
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
    .equipment-photo-section {
        border: 2px solid #e9ecef;
        border-radius: 10px;
        padding: 15px 20px;
        margin-bottom: 15px;
        background: #f8f9fa;
    }
    .equipment-photo-section.has-photos {
        border-color: #28a745;
        background: #f8fff9;
    }
    .equipment-photo-section h5 {
        color: #495057;
        margin-bottom: 15px;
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
          <li class="nav-item"><a class="nav-link" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
          <li class="nav-item"><a class="nav-link active" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
          <li class="nav-item"><a class="nav-link" href="maintenance.php"><i class='bx bx-wrench'></i> الصيانة</a></li>
          <li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
        </ul>
        <span class="navbar-text me-3">مرحبا، <?= $userName ?></span>
        <a href="../logout.php" class="btn btn-outline-danger"><i class='bx bx-power-off'></i> تسجيل خروج</a>
      </div>
  </div>
</nav>

<div class="container mt-4">
    <h1>شاشة استلام/تسليم المعدات</h1>

    <?php if ($error): ?>
        <div class="error-msg"><?= e($error) ?></div>
    <?php elseif ($success): ?>
        <div class="success-msg"><?= e($success) ?></div>
    <?php endif; ?>

    <div class="card">
        <form method="post" novalidate id="checkoutForm">
            <div class="mb-3">
                <label for="order_number" class="form-label">رقم الأوردر</label>
                <select id="order_number" name="order_number" required class="form-select">
                    <option value="">— اختر رقم الأوردر —</option>
                    <?php foreach ($ordersList as $ord): ?>
                    <option value="<?= e($ord['order_number']) ?>">
                        <?= e($ord['order_number']) ?><?= $ord['client_name'] !== '' && $ord['client_name'] !== null ? ' — ' . e($ord['client_name']) : '' ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">اختر الأوردر لجلب المصور والمعدات المرتبطة به تلقائياً.</div>
            </div>

            <div class="mb-3">
                <label for="equipment_ids" class="form-label">المعدات</label>
                <select id="equipment_ids" name="equipment_ids[]" multiple class="form-select" size="6" required>
                    <?php foreach ($allEquipments as $eq): ?>
                    <option value="<?= $eq['id'] ?>" data-name="<?= e($eq['name']) ?>" data-serial="<?= e($eq['serial_number']) ?>" data-status="<?= e($eq['status']) ?>">
                        <?= e($eq['name']) ?> (<?= e($eq['serial_number']) ?>) - الحالة: <?= e($eq['status']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text">يمكن تعديل اختيار المعدات بعد اختيار الأوردر، أو اختيارها يدوياً.</div>
            </div>

            <div class="mb-3">
                <label for="user_id" class="form-label">المصور المستلم</label>
                <select id="user_id" name="user_id" required class="form-select">
                    <option value="">اختر المصور</option>
                    <?php foreach ($photographers as $ph): ?>
                    <option value="<?= $ph['id'] ?>"><?= e($ph['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label for="notes" class="form-label">ملاحظات (اختياري)</label>
                <textarea name="notes" id="notes" rows="3" class="form-control" placeholder="أدخل أي ملاحظات هنا"></textarea>
            </div>

            <div id="equipment-photos-sections"></div>

            <div class="mb-3">
                <label class="form-label">كاميرا خلفية لالتقاط صور المعدات</label><br />
                <button type="button" id="start-camera" class="btn btn-outline-primary me-2 mb-2">تشغيل الكاميرا الخلفية</button>
                <button type="button" id="capture-photo" class="btn btn-success mb-2" disabled>التقاط صورة</button>
                <video id="video" width="400" height="300" autoplay muted playsinline style="border-radius:8px; border:1px solid #ccc; display:none;"></video>
            </div>

            <button type="submit" class="btn btn-primary">تسليم المعدات</button>
        </form>
    </div>

    <div class="card mt-5">
        <h2>سجل الاستلامات الأخيرة</h2>
        <?php if ($historyRecords): ?>
        <div class="table-responsive">
            <table class="table table-striped table-bordered">
                <thead>
                    <tr>
                        <th>اسم المعدة</th>
                        <th>الرقم التسلسلي</th>
                        <th>رقم الأوردر</th>
                        <th>الموظف المسؤول عن التسليم</th>
                        <th>المصور المستلم</th>
                        <th>تاريخ الاستلام</th>
                        <th>حالة الإرجاع</th>
                        <th>ملاحظات</th>
                        <th>صور التسليم</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($historyRecords as $rec): ?>
                    <tr>
                        <td><?= e($rec['name']) ?></td>
                        <td><?= e($rec['serial_number']) ?></td>
                        <td><?= e($rec['order_number'] ?: '-') ?></td>
                        <td><?= e($rec['user_name'] ?: '-') ?></td>
                        <td><?= e($rec['photographer_name'] ?: '-') ?></td>
                        <td><?= e(date('Y-m-d H:i', strtotime($rec['check_out_date']))) ?></td>
                        <td><?= e($rec['status']) ?></td>
                        <td><?= nl2br(e($rec['notes'])) ?></td>
                        <td>
                            <?php if (!empty($rec['delivery_photo'])):
                                $photos = explode(',', $rec['delivery_photo']);
                                foreach ($photos as $photo): ?>
                                    <img src="../assets/checkout_photos/<?= e($photo) ?>" alt="صورة تسليم" style="max-height: 60px; margin: 2px; border-radius: 4px;">
                                <?php endforeach;
                            else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
            <p class="text-center mt-3">لا توجد سجلات استلام حالياً.</p>
        <?php endif; ?>
    </div>
</div>

<script>
const orderSelect = document.getElementById('order_number');
const equipmentSelect = document.getElementById('equipment_ids');
const photographerSelect = document.getElementById('user_id');
const equipmentPhotosSections = document.getElementById('equipment-photos-sections');
const video = document.getElementById('video');
const startCameraBtn = document.getElementById('start-camera');
const capturePhotoBtn = document.getElementById('capture-photo');
const checkoutForm = document.getElementById('checkoutForm');

let stream = null;
let photosByEquipment = {};
let currentEquipmentId = null;

// تحديث اقسام الصور حسب المعدات المحددة
function updateEquipmentPhotoSections() {
    equipmentPhotosSections.innerHTML = '';
    photosByEquipment = {}; // إعادة تعيين الصور لكل معدة
    
    const selectedOptions = Array.from(equipmentSelect.selectedOptions);
    if(selectedOptions.length === 0) {
        currentEquipmentId = null;
        return;
    }

    selectedOptions.forEach((option, index) => {
        const equipId = option.value;
        const equipName = option.getAttribute('data-name');
        const equipSerial = option.getAttribute('data-serial');

        const section = document.createElement('div');
        section.className = 'equipment-photo-section';
        section.dataset.equipId = equipId;
        section.innerHTML = `
            <h5>
                <input type="radio" name="equipment_current" value="${equipId}" ${index === 0 ? 'checked' : ''}> 
                ${equipName} (${equipSerial})
                <span class="badge bg-secondary ms-2" id="photo-count-${equipId}">0 صور</span>
            </h5>
            <div class="photos-preview" id="photos-preview-${equipId}"></div>
        `;
        equipmentPhotosSections.appendChild(section);
        photosByEquipment[equipId] = [];

        if(index === 0) currentEquipmentId = equipId;
    });

    const radios = document.getElementsByName('equipment_current');
    radios.forEach(radio => radio.addEventListener('change', (e) => currentEquipmentId = e.target.value));
}

// تحديث عرض الصور لمعدة معينة
function updatePhotosPreview(equipId) {
    const previewDiv = document.getElementById(`photos-preview-${equipId}`);
    const countSpan = document.getElementById(`photo-count-${equipId}`);
    previewDiv.innerHTML = '';

    const photos = photosByEquipment[equipId] || [];
    photos.forEach((dataUrl, idx) => {
        const div = document.createElement('div');
        div.className = 'photo-item';

        const img = document.createElement('img');
        img.src = dataUrl;

        const btnDel = document.createElement('button');
        btnDel.className = 'delete-btn';
        btnDel.textContent = '×';
        btnDel.addEventListener('click', () => {
            photosByEquipment[equipId].splice(idx, 1);
            updatePhotosPreview(equipId);
        });

        div.appendChild(img);
        div.appendChild(btnDel);
        previewDiv.appendChild(div);
    });

    countSpan.textContent = `${photos.length} صور`;
    // تلوين القسم بناءً على وجود صور
    const section = previewDiv.closest('.equipment-photo-section');
    if (photos.length > 0) {
        section.classList.add('has-photos');
    } else {
        section.classList.remove('has-photos');
    }
}

// بدء الكاميرا الخلفية
startCameraBtn.addEventListener('click', async () => {
    if (!stream) {
        try {
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { exact: "environment" } }, audio: false });
            video.srcObject = stream;
            video.style.display = 'block';
            capturePhotoBtn.disabled = false;
            startCameraBtn.textContent = "إيقاف الكاميرا الخلفية";
        } catch (err) {
            alert("تعذر الوصول إلى الكاميرا الخلفية: " + err);
        }
    } else {
        stopCamera();
    }
});

// إيقاف الكاميرا
function stopCamera() {
    if (stream) {
        stream.getTracks().forEach(track => track.stop());
        stream = null;
        video.style.display = 'none';
        capturePhotoBtn.disabled = true;
        startCameraBtn.textContent = "تشغيل الكاميرا الخلفية";
    }
}

// التقاط صورة وإضافتها للمعدة المحددة
capturePhotoBtn.addEventListener('click', () => {
    if (!stream) return alert("شغّل الكاميرا أولا");

    if (!currentEquipmentId) {
        alert("يرجى اختيار معدة لالتقاط الصورة");
        return;
    }

    const canvas = document.createElement('canvas');
    canvas.width = video.videoWidth;
    canvas.height = video.videoHeight;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    const dataUrl = canvas.toDataURL('image/png');

    photosByEquipment[currentEquipmentId].push(dataUrl);
    updatePhotosPreview(currentEquipmentId);
});

// عند تغيير تحديد المعدات نحدث الأقسام والصور
equipmentSelect.addEventListener('change', () => updateEquipmentPhotoSections());

// عند إرسال النموذج نضيف حقول الصور المخفية لكل معدة وصورها
checkoutForm.addEventListener('submit', e => {
    // التحقق من وجود صور لكل معدة مختارة
    const selectedEquipmentIds = Array.from(equipmentSelect.selectedOptions).map(o => o.value);
    let missingPhotos = [];
    selectedEquipmentIds.forEach(id => {
        if (!photosByEquipment[id] || photosByEquipment[id].length === 0) {
            const option = equipmentSelect.querySelector(`option[value="${id}"]`);
            missingPhotos.push(option ? option.getAttribute('data-name') : 'معدة رقم ' + id);
        }
    });
    if (missingPhotos.length > 0) {
        e.preventDefault();
        alert('يجب التقاط صور للمعدات التالية: ' + missingPhotos.join(', '));
        return false;
    }

    // إزالة الحقول القديمة إذا وجدت
    document.querySelectorAll('input.name-hidden-photo').forEach(el => el.remove());

    // إضافة الصور كمداخل مخفية مرتبطة بكل معدة
    Object.entries(photosByEquipment).forEach(([equipId, photos]) => {
        photos.forEach(photoDataUrl => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = `equipment_photos[${equipId}][]`;
            input.value = photoDataUrl;
            input.classList.add('name-hidden-photo');
            checkoutForm.appendChild(input);
        });
    });
});

// جلب بيانات الأوردر عند الاختيار من القائمة
orderSelect.addEventListener('change', async () => {
    const orderNumber = orderSelect.value.trim();
    if (!orderNumber) return;

    try {
        const response = await fetch(`checkout.php?get_order_data=1&order_number=${encodeURIComponent(orderNumber)}`);
        const data = await response.json();

        if (data && Object.keys(data).length > 0) {
            if (data.photographer_id) {
                photographerSelect.value = data.photographer_id;
            }
            Array.from(equipmentSelect.options).forEach(option => {
                option.selected = false;
            });
            if (data.equipment_ids) {
                const ids = String(data.equipment_ids).split(',');
                ids.forEach(id => {
                    const option = equipmentSelect.querySelector(`option[value="${id.trim()}"]`);
                    if (option) option.selected = true;
                });
            }
            updateEquipmentPhotoSections();
        }
    } catch {
        console.warn('فشل جلب بيانات الأوردر');
    }
});

// تحميل معطيات مبدئية
updateEquipmentPhotoSections();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/app-global.js"></script>
</body>
</html>
