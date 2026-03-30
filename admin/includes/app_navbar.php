<?php
/**
 * شريط تنقل الإدارة الموحّد.
 * المتوقع قبل التضمين: $userName (نص مُهَرَّب), واختياريًا $navbarActive لمفتاح الصفحة الحالية.
 */
if (!isset($userName)) {
    $userName = '';
}
$navbarActive = $navbarActive ?? '';
$navActive = static function (string $key) use ($navbarActive): string {
    return $navbarActive === $key ? ' active' : '';
};
?>
<nav class="navbar navbar-expand-lg navbar-light app-admin-navbar">
    <div class="container-fluid">
        <a class="navbar-brand text-dark fw-bold" href="dashboard.php">
            <img src="../assets/logo.png" alt="شعار الجهاز" />
        </a>
        <!-- مساحة لشريط البحث العام — أضف الحقول هنا لاحقاً -->
        <div class="app-admin-navbar-search d-none d-lg-flex align-items-center" id="appAdminNavbarSearch" role="search" aria-label="بحث في النظام"></div>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav"
            aria-controls="navbarNav" aria-expanded="false" aria-label="تبديل التنقل">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navbarNav">
            <div class="app-admin-navbar-search d-lg-none w-100 my-2" id="appAdminNavbarSearchMobile" role="search" aria-label="بحث في النظام"></div>
            <div class="app-admin-navbar-inner">
                <ul class="navbar-nav">
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('dashboard') ?>" href="dashboard.php"><i class='bx bx-bar-chart-alt'></i> لوحة التحكم</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('equipment') ?>" href="equipment.php"><i class='bx bx-cube'></i> إدارة المعدات</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('orders') ?>" href="orders.php"><i class='bx bx-file'></i> الأوردرات</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('users') ?>" href="users.php"><i class='bx bx-user'></i> المصورون والمستخدمون</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('reports') ?>" href="reports.php"><i class='bx bx-notepad'></i> التقارير</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('notifications') ?>" href="notifications.php"><i class='bx bx-bell'></i> التنبيهات</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('checkin') ?>" href="checkin.php"><i class='bx bx-log-in'></i> إرجاع المعدات</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= $navActive('checkout') ?>" href="checkout.php"><i class='bx bx-log-out'></i> تسليم المعدات</a>
                    </li>
                </ul>
                <div class="app-admin-navbar-end">
                    <span class="navbar-text text-dark">مرحبا، <?= $userName ?></span>
                    <a href="../logout.php" class="btn btn-outline-danger app-logout-link"><i class='bx bx-power-off'></i> تسجيل خروج</a>
                </div>
            </div>
        </div>
    </div>
</nav>
<script src="../assets/app-global.js" defer></script>
