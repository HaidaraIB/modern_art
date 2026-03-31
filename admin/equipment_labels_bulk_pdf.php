<?php
/**
 * ملصقات متعددة في ملف PDF واحد — كل معدة في صفحة مستقلة (نفس أبعاد الملصق المفرد).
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

$label = require __DIR__ . '/../includes/label_config.php';
$root  = realpath(__DIR__ . '/..') ?: dirname(__DIR__);
require_once __DIR__ . '/../includes/equipment_label_pdf_render.php';
$logo = equipment_label_resolve_logo_path($label, $root);

$tcpdf = __DIR__ . '/../lib/tcpdf/tcpdf.php';
if (!is_file($tcpdf)) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('مكتبة TCPDF غير مثبتة في lib/tcpdf');
}
require_once $tcpdf;

$pageFmt = [
    (float) ($label['label_width_mm'] ?? 101.6),
    (float) ($label['label_height_mm'] ?? 12.954),
];
$pdf = new TCPDF('L', 'mm', $pageFmt, true, 'UTF-8', false);
$pdf->setCreator('Adara');
$pdf->setAuthor($label['company_name']);
$pdf->setTitle('ملصقات المعدات');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetMargins(0, 0, 0);
$pdf->SetAutoPageBreak(false, 0);
$pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);

foreach ($rows as $row) {
    $pdf->AddPage('L', $pageFmt);
    equipment_label_render_strip($pdf, $row, $label, $logo, 0.0, 0.0);
}

$pdf->Output('equipment_labels_bulk.pdf', 'D');
exit;
