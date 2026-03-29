<?php
session_start();
require_once '../config.php';

$type = $_GET['type'] ?? '';
if (!$type) {
    echo json_encode(['next_serial' => '']);
    exit;
}

// عدل المفاتيح لتطابق نص الاختيار بالضبط
$type_prefixes = [
    'كاميرا' => 'CAM',
    'إضاءة' => 'LGH',
    'صوت' => 'SUD',
    'إكسسوار' => 'ACC',
    'عدسة' => 'LNS',
];

$prefix = $type_prefixes[$type] ?? 'OTH';

$stmtLastSerial = $pdo->prepare("SELECT serial_number FROM equipment WHERE type = ? AND serial_number LIKE ? ORDER BY id DESC LIMIT 1");
$like = $prefix . '-%';
$stmtLastSerial->execute([$type, $like]);
$lastSerial = $stmtLastSerial->fetchColumn();

$num = 0;
if ($lastSerial && preg_match('/'.$prefix.'-(\d{4})$/', $lastSerial, $matches)) {
    $num = (int)$matches[1];
}
$num++;

$nextSerial = $prefix . '-' . str_pad($num, 4, '0', STR_PAD_LEFT);

echo json_encode(['next_serial' => $nextSerial]);
