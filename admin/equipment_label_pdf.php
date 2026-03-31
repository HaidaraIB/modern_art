<?php
/**
 * توليد ملصق معدة واحدة بصيغة PDF.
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
require_once __DIR__ . '/../includes/equipment_label_pdf_render.php';
$logo = equipment_label_resolve_logo_path($label, $root);

$tcpdf = __DIR__ . '/../lib/tcpdf/tcpdf.php';
if (!is_file($tcpdf)) {
    header('HTTP/1.1 500 Internal Server Error');
    exit('مكتبة TCPDF غير مثبتة في lib/tcpdf');
}

require_once $tcpdf;

$w = (float) ($label['label_width_mm'] ?? 101.6);
$h = (float) ($label['label_height_mm'] ?? 12.954);

$pdf = new TCPDF('L', 'mm', [$w, $h], true, 'UTF-8', false);
$pdf->setCreator('Adara');
$pdf->setAuthor($label['company_name']);
$pdf->setTitle('ملصق معدة');
$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
/* صفر: حجم الصفحة = حجم الملصق بالضبط (افتراضي 4″×0.51″ من الإعدادات) */
$pdf->SetMargins(0, 0, 0);
$pdf->SetAutoPageBreak(false, 0);
$pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
$pdf->AddPage();

equipment_label_render_strip($pdf, $row, $label, $logo, 0.0, 0.0);

$serial = (string) $row['serial_number'];
$safe = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $serial);
$filename = 'label_' . ($safe !== '' ? $safe : (string) $id) . '.pdf';
$pdf->Output($filename, 'D');
exit;
