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

// معالجة الحذف
if (isset($_GET['delete'])) {
    $idToDelete = (int)$_GET['delete'];
    $type = $_GET['type'] ?? '';
    
    if ($type === 'photographer') {
        $stmtDelete = $pdo->prepare("DELETE FROM photographers WHERE id = ?");
        if ($stmtDelete->execute([$idToDelete])) {
            $success = "تم حذف المصور بنجاح.";
        } else {
            $error = "حدث خطأ أثناء حذف المصور.";
        }
    } else {
        if ($idToDelete === 1) {
            $error = "لا يمكن حذف هذا المستخدم.";
        } else {
            $stmtDelete = $pdo->prepare("DELETE FROM users WHERE id = ?");
            if ($stmtDelete->execute([$idToDelete])) {
                $success = "تم حذف المستخدم بنجاح.";
            } else {
                $error = "حدث خطأ أثناء الحذف.";
            }
        }
    }
    header("Location: users.php");
    exit;
}

// معالجة الإضافة والتعديل
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type = $_POST['type'] ?? 'user';
    
    if ($type === 'photographer') {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $specialization = $_POST['specialization'] ?? 'متعدد التخصصات';
        $experience_years = (int)($_POST['experience_years'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if (!$name || !$email) {
            $error = "يرجى ملء الحقول المطلوبة: الاسم والبريد الإلكتروني.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "البريد الإلكتروني غير صالح.";
        } else {
            $stmtCheck = $pdo->prepare("SELECT id FROM photographers WHERE email = ? AND id != ?");
            $stmtCheck->execute([$email, $id]);
            if ($stmtCheck->fetch()) {
                $error = "البريد الإلكتروني مستخدم من قبل.";
            } else {
                if ($id > 0) {
                    $stmtUpdate = $pdo->prepare("UPDATE photographers SET name=?, email=?, phone=?, specialization=?, experience_years=?, notes=? WHERE id=?");
                    if ($stmtUpdate->execute([$name, $email, $phone, $specialization, $experience_years, $notes, $id])) {
                        $success = "تم تحديث المصور بنجاح.";
                    } else {
                        $error = "فشل تحديث المصور.";
                    }
                } else {
                    $stmtInsert = $pdo->prepare("INSERT INTO photographers (name, email, phone, specialization, experience_years, notes) VALUES (?, ?, ?, ?, ?, ?)");
                    if ($stmtInsert->execute([$name, $email, $phone, $specialization, $experience_years, $notes])) {
                        $success = "تم إضافة المصور بنجاح.";
                    } else {
                        $error = "فشل إضافة المصور.";
                    }
                }
            }
        }
    } else {
        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role = $_POST['role'] ?? '';
        $password = $_POST['password'] ?? '';
        $passwordConfirm = $_POST['password_confirm'] ?? '';

        $requirePassword = in_array($role, ['admin', 'warehouse']);

        if (!$name || !$email || !$role) {
            $error = "يرجى ملء الحقول المطلوبة: الاسم، البريد الإلكتروني، والدور.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "البريد الإلكتروني غير صالح.";
        } elseif ($requirePassword && !$id && !$password) {
            $error = "يرجى إدخال كلمة المرور للمستخدم الجديد.";
        } elseif ($password && $password !== $passwordConfirm) {
            $error = "كلمتا المرور غير متطابقتين.";
        } else {
            $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmtCheck->execute([$email, $id]);
            if ($stmtCheck->fetch()) {
                $error = "البريد الإلكتروني مستخدم من قبل.";
            } else {
                if ($password) {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                }
                if ($id > 0) {
                    if ($password && $requirePassword) {
                        $stmtUpdate = $pdo->prepare("UPDATE users SET name=?, email=?, role=?, password=? WHERE id=?");
                        $updated = $stmtUpdate->execute([$name, $email, $role, $hash, $id]);
                    } else {
                        $stmtUpdate = $pdo->prepare("UPDATE users SET name=?, email=?, role=? WHERE id=?");
                        $updated = $stmtUpdate->execute([$name, $email, $role, $id]);
                    }
                    if ($updated) {
                        $success = "تم تحديث المستخدم بنجاح.";
                    } else {
                        $error = "فشل تحديث المستخدم.";
                    }
                } else {
                    if ($requirePassword) {
                        $stmtInsert = $pdo->prepare("INSERT INTO users (name, email, role, password) VALUES (?, ?, ?, ?)");
                        $successAdd = $stmtInsert->execute([$name, $email, $role, $hash]);
                    } else {
                        $emptyPassHash = password_hash('', PASSWORD_DEFAULT);
                        $stmtInsert = $pdo->prepare("INSERT INTO users (name, email, role, password) VALUES (?, ?, ?, ?)");
                        $successAdd = $stmtInsert->execute([$name, $email, $role, $emptyPassHash]);
                    }
                    if ($successAdd) {
                        $success = "تم إضافة المستخدم بنجاح.";
                    } else {
                        $error = "فشل إضافة المستخدم.";
                    }
                }
            }
        }
    }
    if (!$error) {
        header("Location: users.php?success=1");
        exit;
    }
}

// جلب المستخدمين
$stmtUsers = $pdo->prepare("SELECT id, name, email, role, created_at FROM users ORDER BY created_at DESC");
$stmtUsers->execute();
$users = $stmtUsers->fetchAll();

// جلب المصورين
$stmtPhotographers = $pdo->prepare("SELECT id, name, email, phone, specialization, experience_years, created_at FROM photographers ORDER BY created_at DESC");
$stmtPhotographers->execute();
$photographers = $stmtPhotographers->fetchAll();

// تعديل المستخدم والمصور
$editUser = null;
$editPhotographer = null;
if (isset($_GET['edit'])) {
    $editId = (int)$_GET['edit'];
    $editType = $_GET['type'] ?? 'user';
    
    if ($editType === 'photographer') {
        $stmtEdit = $pdo->prepare("SELECT * FROM photographers WHERE id = ?");
        $stmtEdit->execute([$editId]);
        $editPhotographer = $stmtEdit->fetch();
    } else {
        $stmtEdit = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmtEdit->execute([$editId]);
        $editUser = $stmtEdit->fetch();
    }
}

$userName = e($_SESSION['user_name']);
$roles = ['admin' => 'أدمن', 'warehouse' => 'مسؤول مخزن'];

$specializations = [
    'تصوير الأفراح' => 'تصوير الأفراح',
    'تصوير المناسبات' => 'تصوير المناسبات',
    'تصوير المنتجات' => 'تصوير المنتجات',
    'تصوير الطبيعة' => 'تصوير الطبيعة',
    'متعدد التخصصات' => 'متعدد التخصصات'
];

if (isset($_GET['success'])) {
    $success = "تمت العملية بنجاح.";
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title>المصورون والمستخدمون - إدارة المعدات</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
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
        background: white;
        margin-bottom: 20px;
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
        color: #b02a37;
        background: #f8d7da;
        padding: 10px;
        border-radius: 6px;
        margin-bottom: 15px;
        font-weight: bold;
    }
    .success-msg {
        color: #0f5132;
        background: #d1e7dd;
        padding: 10px;
        border-radius: 6px;
        margin-bottom: 15px;
        font-weight: bold;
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
    .nav-pills .nav-link.active {
        background-color: #f9cb08;
        color: #000;
    }
    @media (max-width: 767px) {
        label, input, select, button, table th, table td {
            font-size: 14px;
        }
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
          <li class="nav-item"><a class="nav-link active" href="users.php"><i class='bx bx-user'></i> المصورون والمستخدمون</a></li>
          <li class="nav-item"><a class="nav-link" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a></li>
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

    <?php if ($error): ?>
        <div class="error-msg"><?= e($error) ?></div>
    <?php elseif ($success): ?>
        <div class="success-msg"><?= e($success) ?></div>
    <?php endif; ?>

    <ul class="nav nav-pills mb-3" id="pills-tab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="pills-users-tab" data-bs-toggle="pill" data-bs-target="#pills-users" type="button" role="tab">المستخدمون</button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="pills-photographers-tab" data-bs-toggle="pill" data-bs-target="#pills-photographers" type="button" role="tab">المصورون</button>
        </li>
    </ul>

    <div class="tab-content" id="pills-tabContent">

        <!-- تبويب المستخدمين -->
        <div class="tab-pane fade show active" id="pills-users" role="tabpanel" aria-labelledby="pills-users-tab">
            <div class="card">
                <h2><?= $editUser ? "تعديل مستخدم" : "إضافة مستخدم جديد (أدمن أو مسؤول مخزن)" ?></h2>
                <form method="post" novalidate>
                    <input type="hidden" name="type" value="user" />
                    <input type="hidden" name="id" value="<?= e($editUser['id'] ?? '') ?>" />

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="name" class="form-label">الاسم *</label>
                            <input type="text" id="name" name="name" required class="form-control" value="<?= e($editUser['name'] ?? '') ?>" />
                        </div>

                        <div class="col-md-6">
                            <label for="email" class="form-label">البريد الإلكتروني *</label>
                            <input type="email" id="email" name="email" required class="form-control" value="<?= e($editUser['email'] ?? '') ?>" />
                        </div>

                        <div class="col-md-6">
                            <label for="role" class="form-label">الدور *</label>
                            <select id="role" name="role" required class="form-select">
                                <?php foreach ($roles as $val => $label): ?>
                                    <option value="<?= $val ?>" <?= (isset($editUser['role']) && $editUser['role'] === $val) ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="password" class="form-label">كلمة المرور<?= $editUser ? "" : " *" ?></label>
                            <input type="password" id="password" name="password" <?= $editUser ? "" : "required" ?> class="form-control" />
                        </div>

                        <div class="col-md-6">
                            <label for="password_confirm" class="form-label">تأكيد كلمة المرور<?= $editUser ? "" : " *" ?></label>
                            <input type="password" id="password_confirm" name="password_confirm" <?= $editUser ? "" : "required" ?> class="form-control" />
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn-primary"><?= $editUser ? "تحديث المستخدم" : "إضافة المستخدم" ?></button>
                            <?php if ($editUser): ?>
                                <a href="users.php" class="btn btn-secondary ms-2">إلغاء</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>

            <div class="card mt-4">
                <h3>قائمة المستخدمين</h3>
                <?php if ($users): ?>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle text-center">
                            <thead>
                                <tr>
                                    <th>الاسم</th>
                                    <th>البريد الإلكتروني</th>
                                    <th>الدور</th>
                                    <th>تاريخ الإنشاء</th>
                                    <th>عمليات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $u): ?>
                                    <tr>
                                        <td><?= e($u['name']) ?></td>
                                        <td><?= e($u['email']) ?></td>
                                        <td><?= isset($roles[$u['role']]) ? e($roles[$u['role']]) : 'غير معرف' ?></td>
                                        <td><?= date('Y-m-d H:i', strtotime($u['created_at'])) ?></td>
                                        <td>
                                            <a href="?edit=<?= $u['id'] ?>&type=user" class="btn btn-sm btn-warning" title="تعديل"><i class='bx bx-edit'></i></a>
                                            <?php if ($u['id'] !== 1): ?>
                                            <a href="?delete=<?= $u['id'] ?>&type=user" onclick="return confirm('هل أنت متأكد من حذف هذا المستخدم؟');" class="btn btn-sm btn-danger" title="حذف"><i class='bx bx-trash'></i></a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p>لا توجد مستخدمين حتى الآن.</p>
                <?php endif; ?>
            </div>
        </div>

        <!-- تبويب المصورين -->
        <div class="tab-pane fade" id="pills-photographers" role="tabpanel" aria-labelledby="pills-photographers-tab">
            <div class="card">
                <h2><?= $editPhotographer ? "تعديل مصور" : "إضافة مصور جديد" ?></h2>
                <form method="post" novalidate>
                    <input type="hidden" name="type" value="photographer" />
                    <input type="hidden" name="id" value="<?= e($editPhotographer['id'] ?? '') ?>" />

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label for="photographer_name" class="form-label">الاسم *</label>
                            <input type="text" id="photographer_name" name="name" required class="form-control" value="<?= e($editPhotographer['name'] ?? '') ?>" />
                        </div>

                        <div class="col-md-6">
                            <label for="photographer_email" class="form-label">البريد الإلكتروني *</label>
                            <input type="email" id="photographer_email" name="email" required class="form-control" value="<?= e($editPhotographer['email'] ?? '') ?>" />
                        </div>

                        <div class="col-md-6">
                            <label for="phone" class="form-label">رقم الهاتف</label>
                            <input type="text" id="phone" name="phone" class="form-control" value="<?= e($editPhotographer['phone'] ?? '') ?>" />
                        </div>

                        <div class="col-md-6">
                            <label for="specialization" class="form-label">التخصص</label>
                            <select id="specialization" name="specialization" class="form-select">
                                <?php foreach ($specializations as $val => $label): ?>
                                <option value="<?= $val ?>" <?= (isset($editPhotographer['specialization']) && $editPhotographer['specialization'] === $val) ? 'selected' : '' ?>><?= $label ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label for="experience_years" class="form-label">سنوات الخبرة</label>
                            <input type="number" id="experience_years" name="experience_years" min="0" class="form-control" value="<?= e($editPhotographer['experience_years'] ?? 0) ?>" />
                        </div>

                        <div class="col-md-6">
                            <label for="notes" class="form-label">ملاحظات</label>
                            <textarea id="notes" name="notes" class="form-control" rows="3"><?= e($editPhotographer['notes'] ?? '') ?></textarea>
                        </div>

                        <div class="col-12">
                            <button type="submit" class="btn btn-primary"><?= $editPhotographer ? "تحديث المصور" : "إضافة المصور" ?></button>
                            <?php if ($editPhotographer): ?>
                                <a href="users.php" class="btn btn-secondary ms-2">إلغاء</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>

            <div class="card mt-4">
                <h3>قائمة المصورين</h3>
                <?php if ($photographers): ?>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle text-center">
                            <thead>
                                <tr>
                                    <th>الاسم</th>
                                    <th>البريد الإلكتروني</th>
                                    <th>الهاتف</th>
                                    <th>التخصص</th>
                                    <th>سنوات الخبرة</th>
                                    <th>تاريخ الإنشاء</th>
                                    <th>عمليات</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($photographers as $p): ?>
                                    <tr>
                                        <td><?= e($p['name']) ?></td>
                                        <td><?= e($p['email']) ?></td>
                                        <td><?= e($p['phone'] ?: '-') ?></td>
                                        <td><?= e($p['specialization']) ?></td>
                                        <td><?= e($p['experience_years']) ?> سنة</td>
                                        <td><?= date('Y-m-d H:i', strtotime($p['created_at'])) ?></td>
                                        <td>
                                            <a href="?edit=<?= $p['id'] ?>&type=photographer" class="btn btn-sm btn-warning" title="تعديل"><i class='bx bx-edit'></i></a>
                                            <a href="?delete=<?= $p['id'] ?>&type=photographer" onclick="return confirm('هل أنت متأكد من حذف هذا المصور؟');" class="btn btn-sm btn-danger" title="حذف"><i class='bx bx-trash'></i></a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p>لا توجد مصورين حتى الآن.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
<?php if ($editPhotographer): ?>
document.addEventListener('DOMContentLoaded', function() {
    var photographersTab = new bootstrap.Tab(document.getElementById('pills-photographers-tab'));
    photographersTab.show();
});
<?php endif; ?>
</script>

</body>
</html>
