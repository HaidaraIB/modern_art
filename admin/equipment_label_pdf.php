<?php
/**
 * توليد ملصق معدة بصيغة PDF — تخطيط ثلاثي الأعمدة: QR | المعدة (وسط) | الشركة + الشعار.
 */
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    exit('غير مصرح');
}

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($id <= 0) {
    header('HTTP/1.1 400 Bad Request');
    exit('معرّف المعدة غير صالح');
}

$stmt = $pdo->prepare('SELECT id, name, serial_number FROM equipment WHERE id = ?');
$stmt->execute([$id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    header('HTTP/1.1 404 Not Found');
    exit('المعدة غير موجودة');
}

$label = require __DIR__ . '/../includes/label_config.php';
$root  = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
$logo  = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $label['logo_relative']);
$logo  = is_file($logo) ? $logo : '';

$tcpdf = __DIR__ . '/../lib/tcpdf/tcpdf.php';
if (!is_file($tcpdf)) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('مكتبة TCPDF غير مثبتة في lib/tcpdf');
}

require_once $tcpdf;

/* --- أبعاد الملصق (مم) --- */
$w      = 144;
$h      = 42;
$margin = 2.5;

/* عمود QR (يسار) */
$qrSize = 27;
$qrX    = $margin;
$qrY    = ($h - $qrSize) / 2;

/* فاصل بعد QR */
$gapQrMid = 4;

/* عمود المعدة (وسط) — يبدأ بعد الـ QR */
$midX = $qrX + $qrSize + $gapQrMid;
/* نهاية العمود الأوسط عند بداية منطقة الشركة */
$rightZoneX = 88;
$midW       = $rightZoneX - $midX - 3;

/* منطقة اليمين: عمود نص (محاذاة وسط داخل العمود) + شعار على أقصى اليمين */
$logoW      = 19;
$logoX      = $w - $margin - $logoW;
$gapLogoTxt = 2.5;
$companyTextX = $rightZoneX;
$companyTextW = max(24, $logoX - $gapLogoTxt - $companyTextX);

$serial = (string) $row['serial_number'];
$name   = (string) $row['name'];

$pdf = new TCPDF('L', 'mm', [$w, $h], true, 'UTF-8', false);
$pdf->setCreator('Adara');
$pdf->setAuthor($label['company_name']);
$pdf->setTitle('ملصق معدة');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins($margin, $margin, $margin);
$pdf->SetAutoPageBreak(false);
$pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
$pdf->AddPage();

$pdf->SetDrawColor(0, 0, 0);
$pdf->SetLineWidth(0.25);
$pdf->Rect(0.4, 0.4, $w - 0.8, $h - 0.8, 'D');

$style = [
    'border'   => 0,
    'vpadding' => 'auto',
    'hpadding' => 'auto',
    'fgcolor'  => [0, 0, 0],
    'bgcolor'  => false,
];
$pdf->write2DBarcode($serial, 'QRCODE,H', $qrX, $qrY, $qrSize, $qrSize, $style, 'N');

$pdf->setRTL(false);

/* --- الوسط: اسم المعدة + الكود، محاذاة وسط وعمودياً تقريباً --- */
$pdf->SetFont('dejavusans', '', 9);
$nameH = $pdf->getStringHeight($midW, $name);
$blockH = $nameH + 2 + 8;
$midY   = max($margin, ($h - $blockH) / 2);

$pdf->setXY($midX, $midY);
$pdf->MultiCell($midW, 4.2, $name, 0, 'C', false, 1, '', '', true, 0, false, true, 0, 'T', false);

$pdf->SetFont('dejavusans', 'B', 12);
$pdf->setX($midX);
$pdf->Cell($midW, 8, $serial, 0, 1, 'C', false, '', 0, false, 'T', 'M');

/* --- اليمين: تمركز عمودي لمجموعة (نص + شعار)، النص فقط بمحاذاة وسط داخل عموده --- */
$logoH = 22.0;
if ($logo !== '' && is_file($logo)) {
    $info = @getimagesize($logo);
    if ($info !== false && ($info[0] ?? 0) > 0) {
        $logoH = ($logoW * (float) $info[1]) / (float) $info[0];
    }
}

$gapLine = 0.6;

$pdf->SetFont('dejavusans', 'B', 9);
$hName = $pdf->getStringHeight($companyTextW, $label['company_name']);

$pdf->SetFont('dejavusans', '', 7);
$hTag = $pdf->getStringHeight($companyTextW, $label['company_tagline']);

$pdf->SetFont('dejavusans', 'B', 10.5);
$hPhone = 5.2;

$textBlockH = $hName + $gapLine + $hTag + $gapLine + $hPhone;
$blockH     = max($textBlockH, $logoH);
$yBand      = ($h - $blockH) / 2;
$yText      = $yBand + ($blockH - $textBlockH) / 2;
$yLogo      = $yBand + ($blockH - $logoH) / 2;

/* لون رمادي داكن كالمرفق الأول (نصوص العلامة) */
$pdf->SetTextColor(38, 38, 38);

$pdf->SetFont('dejavusans', 'B', 9);
$pdf->setXY($companyTextX, $yText);
$pdf->MultiCell(
    $companyTextW,
    4,
    $label['company_name'],
    0,
    'C',
    false,
    1,
    '',
    '',
    true,
    0,
    false,
    true,
    0,
    'T',
    false
);

$pdf->setX($companyTextX);
$pdf->SetFont('dejavusans', '', 7);
$pdf->MultiCell(
    $companyTextW,
    3.3,
    $label['company_tagline'],
    0,
    'C',
    false,
    1,
    '',
    '',
    true,
    0,
    false,
    true,
    0,
    'T',
    false
);

$pdf->setX($companyTextX);
$pdf->SetFont('dejavusans', 'B', 10.5);
$pdf->Cell($companyTextW, $hPhone, $label['company_phone'], 0, 1, 'C', false, '', 0, false, 'T', 'M');

$pdf->SetTextColor(0, 0, 0);

if ($logo !== '') {
    try {
        $pdf->Image($logo, $logoX, $yLogo, $logoW, 0, '', '', '', false, 300, '', false, false, 0, false, false, false);
    } catch (Throwable $e) {
        // تجاهل
    }
}

$safe = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $serial);
$filename = 'label_' . ($safe !== '' ? $safe : (string) $id) . '.pdf';
$pdf->Output($filename, 'D');
exit;
