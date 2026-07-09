<?php
/**
 * Full studio export for Gears Plus migration.
 * Admin-only: downloads a ZIP with data.json + all upload files.
 */
session_start();
require_once __DIR__ . '/../config.php';

if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    http_response_code(403);
    exit('Forbidden');
}

if (!class_exists('ZipArchive')) {
    http_response_code(500);
    exit('ZipArchive extension is required');
}

$tables = [
    'users',
    'photographers',
    'equipment',
    'orders',
    'order_equipment',
    'equipment_history',
    'equipment_edit_requests',
    'equipment_delete_requests',
    'order_edit_requests',
    'order_delete_requests',
    'dismissed_alerts',
];

$tableData = [];
foreach ($tables as $table) {
    $stmt = $pdo->query("SELECT * FROM `{$table}` ORDER BY id ASC");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $tableData[$table] = $rows;
}

$export = [
    'format' => 'gears-plus-modern-art-export',
    'version' => 1,
    'exportedAt' => gmdate('c'),
    'sourceDatabase' => $db ?? 'modern_art',
    'tables' => $tableData,
];

$root = realpath(__DIR__ . '/..');
if ($root === false) {
    http_response_code(500);
    exit('Invalid app root');
}

$fileDirs = [
    'assets/images',
    'assets/checkout_photos',
    'warehouse/return_images',
];

$tmpFile = tempnam(sys_get_temp_dir(), 'gp_export_');
if ($tmpFile === false) {
    http_response_code(500);
    exit('Failed to create temp file');
}

$zipPath = $tmpFile . '.zip';
rename($tmpFile, $zipPath);

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    http_response_code(500);
    exit('Failed to create ZIP');
}

$zip->addFromString('data.json', json_encode($export, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

foreach ($fileDirs as $relativeDir) {
    $absDir = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeDir);
    if (!is_dir($absDir)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($absDir, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $fileInfo) {
        if (!$fileInfo->isFile()) {
            continue;
        }
        $fullPath = $fileInfo->getPathname();
        $zipEntry = 'files/' . $relativeDir . '/' . $fileInfo->getFilename();
        $zip->addFile($fullPath, str_replace('\\', '/', $zipEntry));
    }
}

$zip->close();

$downloadName = 'gears-plus-export-' . date('Y-m-d-His') . '.zip';
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($zipPath));
header('Cache-Control: no-store');

readfile($zipPath);
@unlink($zipPath);
exit;
