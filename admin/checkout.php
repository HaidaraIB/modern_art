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
$user_id = (int)$_SESSION['user_id'];
$error = '';
$success = '';

// معالجة استلام المعدات (تسليم المعدات)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['equipment_ids']) && isset($_POST['order_number']) && isset($_POST['user_id'])) {
    $equipment_ids = $_POST['equipment_ids'];
    $order_number = trim($_POST['order_number']);
    $photographer_id = (int)$_POST['user_id'];
    $notes = trim($_POST['notes'] ?? '');
    $equipment_photos = $_POST['equipment_photos'] ?? [];

    if (!$photographer_id || !$order_number || empty($equipment_ids)) {
        $error = "يرجى تعبئة جميع الحقول المطلوبة.";
    } else {
        // التحقق من وجود صور لكل معدة
        $missingPhotos = [];
        foreach ($equipment_ids as $eqId) {
            if (empty($equipment_photos[$eqId])) {
                // جلب اسم المعدة للخطأ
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

                // جلب أو إنشاء الأوردر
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
                    
                    // معالجة صور المعدة الحالية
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

// جلب جميع المعدات (للاختيار)
$sqlAllEquipments = "SELECT id, name, serial_number, status FROM equipment ORDER BY name ASC";
$stmtAllEq = $pdo->query($sqlAllEquipments);
$allEquipments = $stmtAllEq->fetchAll();

// جلب المصورين النشطين
$stmtPhotographers = $pdo->query("SELECT id, name FROM photographers WHERE status='نشط' ORDER BY name ASC");
$photographers = $stmtPhotographers->fetchAll();

// جلب سجل الاستلامات (آخر 20 عملية)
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
<title>استلام/تسليم المعدات - إدارة المعدات</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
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
    
    .equipment-photo-section {
        border: 2px solid #e9ecef;
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 20px;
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
    .camera-container { 
        margin-bottom: 15px; 
        text-align: center;
    }
    .photos-preview { 
        display: flex; 
        flex-wrap: wrap; 
        gap: 10px; 
        margin-top: 10px;
    }
    .photo-item {
        position: relative;
        width: 100px;
        height: 80px;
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
        width: 20px;
        height: 20px;
        font-size: 14px;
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
          <li class="nav-item"><a class="nav-link" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a></li>
          <li class="nav-item"><a class="nav-link active" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a></li>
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
                <input type="text" id="order_number" name="order_number" required class="form-control" placeholder="مثال: ORD-12345" autocomplete="off" />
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
                <div class="form-text">اختر المعدات المراد تسليمها، أو أدخل رقم الأوردر لجلب المعدات المختارة تلقائياً.</div>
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

            <!-- الكاميرا المشتركة -->
            <div class="mb-3">
                <label class="form-label">الكاميرا لالتقاط الصور</label>
                <div class="camera-container">
                    <div id="qr-reader" style="width: 100%; max-width: 400px; margin: 0 auto 10px;"></div>
                    <button type="button" id="start-camera" class="btn btn-outline-primary me-2">تشغيل الكاميرا</button>
                    <button type="button" id="capture-photo" class="btn btn-success" disabled>التقاط صورة</button>
                </div>
            </div>

            <!-- قسم صور المعدات -->
            <div id="equipment-photos-sections"></div>

            <button type="submit" class="btn btn-primary">تسليم المعدات</button>
        </form>
    </div>

    <!-- سجل الاستلامات كما هو -->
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

<script src="https://unpkg.com/html5-qrcode"></script>
<script>
const startBtn = document.getElementById('start-camera');
const captureBtn = document.getElementById('capture-photo');
const orderInput = document.getElementById('order_number');
const equipmentSelect = document.getElementById('equipment_ids');
const photographerSelect = document.getElementById('user_id');
const equipmentPhotosSections = document.getElementById('equipment-photos-sections');

let scanner;
let cameraOn = false;
let currentEquipmentId = null;
let equipmentPhotos = {};

// بدء/إيقاف الكاميرا
startBtn.addEventListener('click', () => {
    if (!cameraOn) {
        scanner = new Html5Qrcode("qr-reader");
        Html5Qrcode.getCameras().then(devices => {
            if(devices && devices.length) {
                let chosenCameraId = devices[0].id;
                for (let device of devices) {
                    if (device.label.toLowerCase().includes('back') || device.label.toLowerCase().includes('environment')) {
                        chosenCameraId = device.id;
                        break;
                    }
                }
                scanner.start(
                    chosenCameraId,
                    { fps: 10, qrbox: 250 },
                    (decodedText, decodedResult) => {
                        // لا حاجة لمعالجة QR
                    },
                    (errorMessage) => {
                        // تجاهل الأخطاء الصغيرة
                    }
                ).then(() => {
                    cameraOn = true;
                    startBtn.textContent = "إيقاف الكاميرا";
                    captureBtn.disabled = false;
                }).catch(err => alert("خطأ في تشغيل الكاميرا: " + err));
            } else {
                alert("لا توجد كاميرا متاحة.");
            }
        }).catch(err => alert("خطأ في الحصول على الكاميرات: " + err));
    } else {
        scanner.stop().then(() => {
            scanner.clear();
            cameraOn = false;
            startBtn.textContent = "تشغيل الكاميرا";
            captureBtn.disabled = true;
        }).catch(err => {
            console.error("خطأ في إيقاف الكاميرا: ", err);
        });
    }
});

// التقاط صورة
captureBtn.addEventListener('click', () => {
    if (!cameraOn) return alert("يجب تشغيل الكاميرا أولاً");
    if (!currentEquipmentId) return alert("يجب اختيار معدة أولاً");

    const videoElem = document.querySelector("#qr-reader video");
    if (!videoElem) return alert("فيديو الكاميرا غير موجود");

    const canvas = document.createElement("canvas");
    canvas.width = videoElem.videoWidth;
    canvas.height = videoElem.videoHeight;
    const ctx = canvas.getContext("2d");
    ctx.drawImage(videoElem, 0, 0, canvas.width, canvas.height);
    const dataUrl = canvas.toDataURL("image/png");

    // إضافة الصورة للمعدة المحددة
    if (!equipmentPhotos[currentEquipmentId]) {
        equipmentPhotos[currentEquipmentId] = [];
    }
    equipmentPhotos[currentEquipmentId].push(dataUrl);
    
    updateEquipmentPhotoSection(currentEquipmentId);
});

// تحديث عرض المعدات المختارة وأقسام الصور
function updateEquipmentSections() {
    const selectedOptions = Array.from(equipmentSelect.selectedOptions);
    equipmentPhotosSections.innerHTML = '';

    if (selectedOptions.length === 0) {
        currentEquipmentId = null;
        return;
    }

    selectedOptions.forEach((option, index) => {
        const equipId = option.value;
        const equipName = option.getAttribute('data-name');
        const equipSerial = option.getAttribute('data-serial');
        
        const section = document.createElement('div');
        section.className = 'equipment-photo-section';
        section.id = `equipment-section-${equipId}`;
        section.innerHTML = `
            <h5>
                <input type="radio" name="current_equipment" value="${equipId}" ${index === 0 ? 'checked' : ''}> 
                ${equipName} (${equipSerial})
                <span class="badge bg-secondary ms-2" id="count-${equipId}">0 صور</span>
            </h5>
            <div class="photos-preview" id="photos-preview-${equipId}"></div>
        `;
        equipmentPhotosSections.appendChild(section);
    });

    // تعيين المعدة الحالية للتصوير
    const radios = document.querySelectorAll('input[name="current_equipment"]');
    radios.forEach(radio => {
        radio.addEventListener('change', (e) => {
            currentEquipmentId = e.target.value;
        });
    });
    
    currentEquipmentId = selectedOptions[0].value;
}

// تحديث عرض صور معدة معينة
function updateEquipmentPhotoSection(equipId) {
    const photosContainer = document.getElementById(`photos-preview-${equipId}`);
    const countBadge = document.getElementById(`count-${equipId}`);
    const section = document.getElementById(`equipment-section-${equipId}`);
    
    if (!photosContainer) return;
    
    photosContainer.innerHTML = '';
    const photos = equipmentPhotos[equipId] || [];
    
    photos.forEach((dataUrl, index) => {
        const photoDiv = document.createElement('div');
        photoDiv.className = 'photo-item';
        photoDiv.innerHTML = `
            <img src="${dataUrl}" alt="صورة ${index + 1}">
            <button type="button" class="delete-btn" onclick="deletePhoto('${equipId}', ${index})">×</button>
        `;
        photosContainer.appendChild(photoDiv);
    });
    
    // تحديث العداد والشكل
    countBadge.textContent = `${photos.length} صور`;
    section.className = photos.length > 0 ? 'equipment-photo-section has-photos' : 'equipment-photo-section';
}

// حذف صورة
function deletePhoto(equipId, photoIndex) {
    if (equipmentPhotos[equipId]) {
        equipmentPhotos[equipId].splice(photoIndex, 1);
        updateEquipmentPhotoSection(equipId);
    }
}

// مراقبة تغيير اختيار المعدات
equipmentSelect.addEventListener('change', updateEquipmentSections);

// إضافة الصور كحقول مخفية عند الإرسال
document.getElementById('checkoutForm').addEventListener('submit', function(e) {
    // التحقق من وجود صور لكل معدة
    const selectedOptions = Array.from(equipmentSelect.selectedOptions);
    const missingPhotos = [];
    
    selectedOptions.forEach(option => {
        const equipId = option.value;
        const equipName = option.getAttribute('data-name');
        const photos = equipmentPhotos[equipId] || [];
        
        if (photos.length === 0) {
            missingPhotos.push(equipName);
        }
    });
    
    if (missingPhotos.length > 0) {
        e.preventDefault();
        alert('يجب التقاط صور للمعدات التالية: ' + missingPhotos.join(', '));
        return false;
    }
    
    // إضافة الصور كحقول مخفية
    Object.keys(equipmentPhotos).forEach(equipId => {
        const photos = equipmentPhotos[equipId] || [];
        photos.forEach((dataUrl, index) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = `equipment_photos[${equipId}][]`;
            input.value = dataUrl;
            this.appendChild(input);
        });
    });
});

// جلب البيانات تلقائياً عند إدخال رقم الأوردر
orderInput.addEventListener("blur", () => {
    const orderNum = orderInput.value.trim();
    if (!orderNum) return;

    fetch('/Adaramodat/admin/fetch_order_data.php?order_number=' + encodeURIComponent(orderNum))
        .then(response => response.json())
        .then(data => {
            if (data.error) {
                alert(data.error);
                return;
            }
            if (data.photographer_id) {
                photographerSelect.value = data.photographer_id;
            }
            Array.from(equipmentSelect.options).forEach(option => option.selected = false);
            if (data.equipment_ids && Array.isArray(data.equipment_ids)) {
                data.equipment_ids.forEach(eid => {
                    const option = equipmentSelect.querySelector(`option[value="${eid}"]`);
                    if (option) option.selected = true;
                });
            }
            updateEquipmentSections();
        })
        .catch(() => alert("تعذر جلب بيانات الأوردر."));
});

// تهيئة أولية
updateEquipmentSections();
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
