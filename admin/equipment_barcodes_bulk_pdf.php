<?php
/**
 * QR + باركود CODE128 لعدة معدات — نفس ارتفاع/عرض صفحة الملصق (144×42 مم أفقي)، معدة لكل صفحة.
 */
declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    exit('غير مصرح');
}

$rawIds = $_POST['equipment_ids'] ?? [];
if (!is_array($rawIds)) {
    $rawIds = [];
}
$ids = [];
foreach ($rawIds as $v) {
    $i = (int) $v;
    if ($i > 0) {
        $ids[$i] = true;
    }
}
$idList = array_keys($ids);
$maxBulk = 200;
if (count($idList) > $maxBulk) {
    header('HTTP/1.1 400 Bad Request');
    exit('عدد المحددات كبير جداً (الحد الأقصى ' . $maxBulk . ').');
}
if ($idList === []) {
    header('HTTP/1.1 400 Bad Request');
    exit('لم يُحدد أي معدة.');
}

$placeholders = implode(',', array_fill(0, count($idList), '?'));
$stmt = $pdo->prepare("SELECT id, name, serial_number FROM equipment WHERE id IN ($placeholders)");
$stmt->execute($idList);
$fetched = $stmt->fetchAll(PDO::FETCH_ASSOC);
$byId = [];
foreach ($fetched as $r) {
    $byId[(int) $r['id']] = $r;
}
$rows = [];
foreach ($idList as $id) {
    if (isset($byId[$id])) {
        $rows[] = $byId[$id];
    }
}
if ($rows === []) {
    header('HTTP/1.1 404 Not Found');
    exit('لم يُعثر على معدات مطابقة.');
}

$tcpdf = __DIR__ . '/../lib/tcpdf/tcpdf.php';
if (!is_file($tcpdf)) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('مكتبة TCPDF غير مثبتة في lib/tcpdf');
}
require_once $tcpdf;

/** مطابق لملف الملصق المفرد / الجماعي */
$pageFmt = [144.0, 42.0];
$m = 2.5;
$pageH = 42.0;
$pageW = 144.0;

$pdf = new TCPDF('L', 'mm', $pageFmt, true, 'UTF-8', false);
$pdf->setCreator('Adara');
$pdf->setAuthor('Adara');
$pdf->setTitle('باركود المعدات');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins($m, $m, $m);
$pdf->SetAutoPageBreak(false);
$pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);

foreach ($rows as $row) {
    $pdf->AddPage('L', $pageFmt);

    $serial = (string) $row['serial_number'];
    $name = (string) $row['name'];
    $y = 0.0;
    $x0 = 0.0;
    $lw = $pageW;
    $stripH = $pageH;

    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetLineWidth(0.25);
    $pdf->Rect($x0 + 0.4, $y + 0.4, $lw - 0.8, $stripH - 0.8, 'D');

    /* نفس مقاس QR تقريباً كملصق المعدات */
    $qrSize = 27.0;
    $qrX = $x0 + $m;
    $qrY = $y + ($stripH - $qrSize) / 2;

    $style2d = [
        'border'   => 0,
        'vpadding' => 'auto',
        'hpadding' => 'auto',
        'fgcolor'  => [0, 0, 0],
        'bgcolor'  => false,
    ];
    $pdf->write2DBarcode($serial, 'QRCODE,H', $qrX, $qrY, $qrSize, $qrSize, $style2d, 'N');

    $gapAfterQr = 4.0;
    $midX = $qrX + $qrSize + $gapAfterQr;
    $midW = $pageW - $m - $midX;

    $pdf->setRTL(false);
    $pdf->SetTextColor(0, 0, 0);

    /* باركود في أسفل الشريط (مثل الملصق المرجعي) */
    $barH = 10.0;
    $barBottomMargin = $m + 0.5;
    $barY = $y + $stripH - $barBottomMargin - $barH;

    /* رقم تسلسلي بخط يقارب الملصق */
    $serialH = 7.5;
    $serialY = $barY - $serialH - 0.5;

    /* اسم المعدة فوق الرقم */
    $nameY = $y + $m * 0.6;
    $nameMaxH = max(3.0, $serialY - $nameY - 1.0);

    $pdf->SetFont('dejavusans', '', 8);
    $pdf->setXY($midX, $nameY);
    $pdf->MultiCell(
        $midW,
        3.2,
        $name,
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
        $nameMaxH,
        'T',
        false
    );

    $pdf->SetFont('dejavusans', 'B', 12);
    $pdf->setXY($midX, $serialY);
    $pdf->Cell($midW, $serialH, $serial, 0, 1, 'C', false, '', 0, false, 'T', 'M');

    $barcodeText = preg_replace('/[^\x20-\x7E]+/', '', $serial);
    if ($barcodeText === '') {
        $barcodeText = '0';
    }
    $barW = min(100.0, $midW - 2.0);
    $barX = $midX + ($midW - $barW) / 2;
    $barStyle = [
        'position'     => '',
        'align'        => 'C',
        'stretch'      => true,
        'fitwidth'     => false,
        'border'       => false,
        'padding'      => 0,
        'fgcolor'      => [0, 0, 0],
        'bgcolor'      => false,
        'text'         => true,
        'font'         => 'helvetica',
        'fontsize'     => 6,
        'stretchtext'  => 4,
    ];
    try {
        $pdf->write1DBarcode($barcodeText, 'C128', $barX, $barY, $barW, $barH, 0.32, $barStyle, 'N');
    } catch (Throwable $e) {
        $pdf->SetFont('dejavusans', '', 7);
        $pdf->setXY($midX, $barY);
        $pdf->Cell($midW, $barH, $serial, 0, 1, 'C');
    }
}

$pdf->Output('equipment_barcodes_bulk.pdf', 'D');
exit;
