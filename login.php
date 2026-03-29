<?php
session_start();
require_once 'config.php';

// دالة للحماية من XSS
function cleanInput($data) {
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = cleanInput($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email && $password) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // تسجيل الدخول بنجاح
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_name'] = $user['name'];
            $_SESSION['user_role'] = $user['role'];

            // إعادة التوجيه حسب الصلاحية
            if ($user['role'] === 'admin') {
                header('Location: admin/dashboard.php');
                exit;
            } elseif ($user['role'] === 'warehouse') {
                header('Location: warehouse/dashboard.php');
                exit;
            }
        } else {
            $error = 'البريد الإلكتروني أو كلمة المرور غير صحيحة';
        }
    } else {
        $error = 'يرجى ملء جميع الحقول';
    }
}
?>

<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <title>تسجيل الدخول - إدارة معدات التصوير</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="assets/app-global.css" rel="stylesheet" />
    <link href="https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css" rel="stylesheet" />

    <style>
        body {
            background-color: white;
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            padding: 15px;
        }
        .login-card {
            background: white;
            border-radius: 10px;
            max-width: 400px;
            width: 100%;
            padding: 30px 25px;
            box-shadow: 0 0 15px rgba(0,0,0,0.2);
            text-align: center;
        }
        .login-logo {
            max-width: 180px;
            margin: 0 auto 20px auto;
            display: block;
            object-fit: contain;
            height: 80px;
        }
        .login-card h2 {
            margin-bottom: 25px;
            color: #333;
            font-weight: 700;
        }
        .form-label {
            direction: rtl;
            text-align: right;
            display: block;
            font-weight: 600;
            margin-bottom: .5rem;
        }
        .form-control:focus {
            border-color: #f9cb08;
            box-shadow: 0 0 6px #f9cb08;
        }
        /* النص في الحقول من اليمين لليسار (يشمل حقل كلمة المرور عند التبديل إلى نص) */
        input[type="email"],
        input[type="password"],
        .password-wrapper .form-control {
            direction: rtl;
            text-align: right;
        }
        .btn-primary {
            background-color: #f9cb08;
            border-color: #f9cb08;
            width: 100%;
            font-weight: 600;
            transition: background-color 0.3s ease;
            color: #000;
            --bs-btn-color: #000;
            --bs-btn-hover-color: #000;
            --bs-btn-active-color: #000;
        }
        .btn-primary:hover {
            background-color: #c4c4c4;
            border-color: #c4c4c4;
            color: #000;
        }
        .error-msg {
            color: #b02a37;
            margin-top: 10px;
            text-align: center;
            font-weight: bold;
        }
        /* غلاف نسبي حول حقل كلمة المرور فقط (بدون التسمية) حتى يُحسب التمركز عمودياً بشكل صحيح */
        .password-wrapper {
            position: relative;
        }
        .password-wrapper .form-control {
            padding-left: 2.75rem;
        }
        .toggle-password {
            position: absolute;
            top: 50%;
            left: 12px;
            transform: translateY(-50%);
            line-height: 1;
            cursor: pointer;
            color: #777;
            font-size: 1.25rem;
            user-select: none;
            z-index: 2;
        }


    </style>
</head>
<body>
    <div class="login-card shadow">
        <img src="assets/logo.png" alt="شعار الجهاز" class="login-logo" />
        <h2>تسجيل الدخول</h2>

        <?php if ($error): ?>
            <div class="error-msg"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="mb-3 text-start">
                <label for="email" class="form-label">البريد الإلكتروني</label>
                <input type="email" name="email" id="email" class="form-control" required autocomplete="username" />
            </div>
            <div class="mb-4 text-start">
                <label for="password" class="form-label">كلمة المرور</label>
                <div class="password-wrapper">
                    <input type="password" name="password" id="password" class="form-control" required autocomplete="current-password" />
                    <i id="togglePassword" class="bx bx-show toggle-password" title="إظهار/إخفاء كلمة المرور" role="button" tabindex="0"></i>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">دخول</button>
        </form>
    </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput = document.getElementById('password');

    togglePassword.addEventListener('click', () => {
        const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
        passwordInput.setAttribute('type', type);
        togglePassword.classList.toggle('bx-show');
        togglePassword.classList.toggle('bx-hide');
    });
</script>
</body>
</html>
