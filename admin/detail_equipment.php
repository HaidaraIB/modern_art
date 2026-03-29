<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['user_role']) || !in_array($_SESSION['user_role'], ['admin', 'warehouse'])) {
    header('Location: ../login.php');
    exit;
}

function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    die("المعدة غير محددة.");
}

$stmtEquip = $pdo->prepare("SELECT * FROM equipment WHERE id = ?");
$stmtEquip->execute([$id]);
$equipment = $stmtEquip->fetch();
if (!$equipment) {
    die("المعدة غير موجودة.");
}

$stmtHistory = $pdo->prepare("
    SELECT eh.*, u.name AS user_name, o.order_number 
    FROM equipment_history eh
    LEFT JOIN users u ON eh.user_id = u.id
    LEFT JOIN orders o ON eh.order_id = o.id
    WHERE eh.equipment_id = ?
    ORDER BY eh.check_out_date DESC
");
$stmtHistory->execute([$id]);
$historyRecords = $stmtHistory->fetchAll();

$userName = e($_SESSION['user_name']);

// مسارات الصور داخل مجلد warehouse/return_images/
$baseImagePath = $_SERVER['DOCUMENT_ROOT'] . '/Adaramodat/warehouse/return_images/';
$baseWebPath = '/Adaramodat/warehouse/return_images/';
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>تفاصيل المعدة - <?= e($equipment['name']) ?></title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
<link href="../assets/app-global.css" rel="stylesheet" />
<link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />
<link href="css/app-navbar.css" rel="stylesheet" />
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
        max-width: 1000px;
        margin: auto;
    }
    .card {
        border-radius: 12px;
        box-shadow: 0 0 12px rgba(0,0,0,0.15);
        background: white;
        margin-bottom: 20px;
        padding: 20px;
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
    a.btn-back {
        margin-bottom: 20px;
    }
    .equipment-image {
        max-width: 250px;
        border-radius: 10px;
        box-shadow: 0 0 10px rgba(0,0,0,0.15);
    }
    .history-img {
        max-width: 100px;
        border-radius: 5px;
    }
    .status-badge {
        padding: .4em .8em;
        border-radius: 12px;
        font-weight: 500;
        color: white;
        display: inline-block;
        min-width: 80px;
    }
    .status-سليم {
        background-color: #198754; /* أخضر */
    }
    .status-ناقص {
        background-color: #ffc107; /* أصفر */
        color: #212529;
    }
    .status-تالف {
        background-color: #dc3545; /* أحمر */
    }
    .status-other {
        background-color: #6c757d; /* رمادي */
    }
    @media (max-width: 767px) {
        .equipment-image {
            max-width: 100%;
            margin-bottom: 20px;
        }
        table th, table td {
            font-size: 12px;
            padding: 0.3rem !important;
        }
    }

</style>
</head>
<body>

<?php
$navbarActive = 'equipment';
require __DIR__ . '/includes/app_navbar.php';
?>

<div class="container mt-4">

  <a href="equipment.php" class="btn btn-secondary btn-back"><i class='bx bx-arrow-back'></i> العودة لقائمة المعدات</a>

  <div class="card p-4">
    <h2>تفاصيل المعدة: <?= e($equipment['name']) ?></h2>
    <div class="row g-4 mt-3">
      <div class="col-md-4 text-center">
        <?php if ($equipment['image'] && file_exists("../assets/images/" . $equipment['image'])): ?>
          <img src="../assets/images/<?= e($equipment['image']) ?>" alt="صورة المعدة" class="equipment-image" />
        <?php else: ?>
          <i class='bx bx-image' style="font-size:150px; color:#c4c4c4;"></i>
          <p>لا توجد صورة متاحة</p>
        <?php endif; ?>
      </div>
      <div class="col-md-8">
        <table class="table table-borderless text-center">
          <tr><th>النوع:</th><td><?= e($equipment['type']) ?></td></tr>
          <tr><th>الماركة:</th><td><?= e($equipment['brand']) ?></td></tr>
          <tr><th>الرقم التسلسلي:</th><td><?= e($equipment['serial_number']) ?></td></tr>
          <tr><th>الحالة الحالية:</th><td><?= e($equipment['status']) ?></td></tr>
          <tr><th>ملاحظات:</th><td><?= nl2br(e($equipment['notes'])) ?></td></tr>
          <tr><th>تاريخ الإضافة:</th><td><?= date('Y-m-d H:i', strtotime($equipment['created_at'])) ?></td></tr>
        </table>
      </div>
    </div>
  </div>

  <div class="card p-4">
    <h3>سجل العمليات المرتبطة بالمعدة</h3>
    <?php if ($historyRecords): ?>
      <div class="table-responsive">
        <table class="table table-striped align-middle text-center">
          <thead>
            <tr>
              <th>رقم الأوردر</th>
              <th>المسؤول/المستخدم</th>
              <th>تاريخ الاستلام</th>
              <th>تاريخ الإرجاع</th>
              <th>الحالة عند الإرجاع</th>
              <th>الملاحظات</th>
              <th>صورة حالة التسليم</th>
              <th>صورة حالة الإرجاع</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($historyRecords as $rec): ?>
              <tr>
                <td><?= e($rec['order_number'] ?? 'بدون') ?></td>
                <td><?= e($rec['user_name'] ?? 'غير معروف') ?></td>
                <td><?= $rec['check_out_date'] ? date('Y-m-d H:i', strtotime($rec['check_out_date'])) : '-' ?></td>
                <td><?= $rec['check_in_date'] ? date('Y-m-d H:i', strtotime($rec['check_in_date'])) : '-' ?></td>
                <td>
                  <?php
                    $statusClass = 'status-other';
                    if ($rec['status'] === 'سليم') $statusClass = 'status-سليم';
                    elseif ($rec['status'] === 'ناقص') $statusClass = 'status-ناقص';
                    elseif ($rec['status'] === 'تالف') $statusClass = 'status-تالف';
                  ?>
                  <span class="status-badge <?= $statusClass ?>"><?= e($rec['status']) ?></span>
                </td>
                <td title="<?= e($rec['notes']) ?>"><?= mb_strlen($rec['notes']) > 30 ? e(mb_substr($rec['notes'], 0, 30)) . '...' : e($rec['notes']) ?></td>
                <td>
                  <?php 
                  if (!empty($rec['delivery_photo'])) {
                      $photos = explode(',', $rec['delivery_photo']);
                      foreach ($photos as $photo) {
                          $photoPath = "../assets/checkout_photos/" . trim($photo);
                          if (file_exists($photoPath)) {
                              echo '<a href="' . e($photoPath) . '" target="_blank"><img src="' . e($photoPath) . '" alt="صورة حالة التسليم" class="history-img" /></a> ';
                          }
                      }
                  } else {
                      echo '-';
                  }
                  ?>
                </td>
                <td>
                  <?php 
                  if (!empty($rec['image'])) {
                      $photos = explode(',', $rec['image']);
                      foreach ($photos as $photo) {
                          $photo = trim($photo);
                          $photoFilename = basename($photo);
                          $fullFilePath = $baseImagePath . $photoFilename;
                          $webPath = $baseWebPath . $photoFilename;

                          if (file_exists($fullFilePath)): ?>
                              <a href="<?= e($webPath) ?>" target="_blank">
                                <img src="<?= e($webPath) ?>" alt="صورة حالة الإرجاع" class="history-img" />
                              </a>
                          <?php else: ?>
                              <span style="color:red;">الصورة "<?= e($webPath) ?>" غير موجودة على الخادم</span>
                          <?php endif;
                      }
                  } else {
                      echo '-';
                  }
                  ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php else: ?>
      <p>لا توجد عمليات مسجلة لهذا المعدة حتى الآن.</p>
    <?php endif; ?>
  </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
