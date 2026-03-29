<?php
session_start();
require_once '../config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'warehouse') {
    header('Location: ../login.php');
    exit;
}

$order_id = isset($_GET['order_id']) ? (int)$_GET['order_id'] : 0;
if ($order_id <= 0) {
    die("الأوردر غير محدد.");
}

// جلب بيانات الأوردر مع المصور من جدول photographers
$stmtOrder = $pdo->prepare("
    SELECT o.*, p.name AS photographer_name
    FROM orders o
    LEFT JOIN photographers p ON o.photographer_id = p.id
    WHERE o.id = ?
");
$stmtOrder->execute([$order_id]);
$order = $stmtOrder->fetch();
if (!$order) {
    die("الأوردر غير موجود.");
}

// جلب المعدات المرتبطة بالأوردر
$stmtEquipments = $pdo->prepare("
    SELECT e.name, e.serial_number
    FROM order_equipment oe
    JOIN equipment e ON oe.equipment_id = e.id
    WHERE oe.order_id = ?
");
$stmtEquipments->execute([$order_id]);
$equipments = $stmtEquipments->fetchAll();

function e($str) {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8" />
    <title>وصل استلام - <?= e($order['order_number']) ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <style>
        body {
            font-family: "Segoe UI", Tahoma, Geneva, Verdana, sans-serif;
            margin: 20px;
            color: #333;
            direction: rtl;
            background: #fff;
        }
        h1, h2 {
            text-align: center;
            margin: 0;
        }
        h1 { font-size: 28pt; font-weight: bold; }
        h2 { font-size: 18pt; margin-bottom: 20px; }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 15px;
            margin-bottom: 20px;
        }
        th, td {
            border: 1px solid #000;
            padding: 8px;
            text-align: center;
        }
        th {
            background-color: #f9cb08;
            font-weight: bold;
        }
        .footer {
            margin-top: 40px;
            text-align: center;
            font-size: 12pt;
            color: #666;
        }
        .section-title {
            background-color: #f9cb08;
            padding: 10px;
            font-size: 16pt;
            font-weight: bold;
            text-align: center;
            margin-top: 20px;
        }
        .buttons {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 30px;
        }
        .buttons button {
            background-color: #f9cb08;
            border: none;
            padding: 10px 25px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            border-radius: 8px;
            transition: background-color 0.3s ease;
        }
        .buttons button:hover {
            background-color: #c4c4c4;
        }
        /* إخفاء الأزرار وقت الطباعة */
        @media print {
            .buttons { display: none !important; }
        }
    </style>
</head>
<body>
    <h1>MODERN ART</h1>
    <h2>PRODUCTION</h2>

    <div class="section-title">وصل استلام معدات</div>

    <table>
        <tr><th>رقم الأوردر</th><td><?= e($order['order_number']) ?></td></tr>
        <tr><th>العميل / المشروع</th><td><?= e($order['client_name']) ?></td></tr>
        <tr><th>المصور المسؤول</th><td><?= e($order['photographer_name'] ?? '-') ?></td></tr>
        <tr><th>التاريخ والوقت (من)</th><td><?= date('Y-m-d H:i', strtotime($order['start_date'])) ?></td></tr>
        <tr><th>التاريخ والوقت (إلى)</th><td><?= date('Y-m-d H:i', strtotime($order['end_date'])) ?></td></tr>
    </table>

    <div class="section-title">المعدات المستلمة</div>

    <table>
        <thead>
            <tr><th>اسم المعدة</th><th>الرقم التسلسلي</th></tr>
        </thead>
        <tbody>
            <?php if ($equipments): ?>
                <?php foreach ($equipments as $eq): ?>
                    <tr><td><?= e($eq['name']) ?></td><td><?= e($eq['serial_number']) ?></td></tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="2">لا توجد معدات مضافة لهذا الأوردر</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="footer">
        توقيع المستلم: ______________<br><br>
        توقيع مسؤول المعدات: ______________<br><br>
        تاريخ الطباعة: <?= date('Y-m-d H:i') ?>
    </div>

    <div class="buttons">
        <button onclick="window.print()">🖨️ طباعة مباشرة</button>
        <button onclick="generatePDF()">📄 تنزيل نسخة PDF</button>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

    <script>
        function generatePDF() {
            const { jsPDF } = window.jspdf;
            const buttons = document.querySelector('.buttons');
            buttons.style.display = 'none'; // إخفاء الأزرار مؤقتًا

            html2canvas(document.body, { scale: 2 }).then(canvas => {
                const imgData = canvas.toDataURL("image/png");
                const pdf = new jsPDF("p", "mm", "a4");

                const pageWidth = pdf.internal.pageSize.getWidth();
                const pageHeight = pdf.internal.pageSize.getHeight();

                pdf.addImage(imgData, "PNG", 0, 0, pageWidth, pageHeight);

                pdf.save("MODERN_ART_RECEIPT_<?= preg_replace('/[^a-zA-Z0-9]/', '_', $order['order_number']) ?>.pdf");
                buttons.style.display = 'flex'; // إرجاع الأزرار
            });
        }
    </script>
</body>
</html>
