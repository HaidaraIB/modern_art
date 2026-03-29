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
        /* النص في الحقول من اليمين لليسار */
        input[type="email"], input[type="password"] {
            direction: rtl;
            text-align: right;
        }
        .btn-primary {
            background-color: #f9cb08;
            border-color: #f9cb08;
            width: 100%;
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
            margin-top: 10px;
            text-align: center;
            font-weight: bold;
        }
        /* وضع أيقونة العين في وسط الحقل عمودياً وعلى اليسار */
.password-wrapper {
    position: relative;
    text-align: right;
}

.toggle-password {
    position: absolute;
    top: 50%; /* منتصف ارتفاع الحقل */
    left: 10px; /* مسافة من اليسار */
    transform: translateY(-50%); /* تحريك للأعلى نصف ارتفاع الأيقونة للتمركز العمودي */
    cursor: pointer;
    color: #777;
    font-size: 1.2rem;
    user-select: none;
}


    </style>
</head>
<body>
    <div class="login-card shadow">
        <img src="assets/logo.png" alt="شعار الجهاز" class="login-logo" />
        <h2>تسجيل الدخول</h2>

        <?php if ($error): ?>
            <div class="error-msg"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <div class="mb-3 text-start">
                <label for="email" class="form-label">البريد الإلكتروني</label>
                <input type="email" name="email" id="email" class="form-control" required autocomplete="username" />
            </div>
            <div class="mb-4 text-start password-wrapper">
                <label for="password" class="form-label">كلمة المرور</label>
                <input type="password" name="password" id="password" class="form-control" required autocomplete="current-password" />
                <i id="togglePassword" class="bx bx-show toggle-password" title="إظهار/إخفاء كلمة المرور"></i>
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
