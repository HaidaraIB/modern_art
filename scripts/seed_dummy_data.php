<?php
/**
 * تعبئة قاعدة البيانات ببيانات وهمية للتجربة.
 * التشغيل من سطر الأوامر: php scripts/seed_dummy_data.php
 */
if (php_sapi_name() !== 'cli') {
    exit("استخدم: php scripts/seed_dummy_data.php\n");
}

require __DIR__ . '/../config.php';

function countSeedEquipment(PDO $pdo): int
{
    $st = $pdo->query("SELECT COUNT(*) FROM equipment WHERE serial_number LIKE 'SEED-%'");
    return (int) $st->fetchColumn();
}

if (countSeedEquipment($pdo) > 0) {
    echo "البيانات الوهمية موجودة مسبقاً (أرقام تسلسلية تبدأ بـ SEED-). لا شيء للقيام به.\n";
    exit(0);
}

$warehouseId = (int) $pdo->query("SELECT id FROM users WHERE role = 'warehouse' ORDER BY id ASC LIMIT 1")->fetchColumn();
if ($warehouseId < 1) {
    $warehouseId = (int) $pdo->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id ASC LIMIT 1")->fetchColumn();
}

$pdo->beginTransaction();

try {
    $insPh = $pdo->prepare(
        "INSERT INTO photographers (name, email, phone, specialization, experience_years, notes, status)
         VALUES (?, ?, ?, ?, ?, 'بيانات وهمية للتجربة', 'نشط')"
    );
    $photographers = [
        ['سارة الزامل', 'seed.sara@dummy.test', '0591111111', 'تصوير الأفراح', 4],
        ['كريم نوفل', 'seed.karim@dummy.test', '0592222222', 'تصوير المناسبات', 7],
        ['ليان أبو بكر', 'seed.layan@dummy.test', '0593333333', 'تصوير المنتجات', 3],
        ['عمر خطيب', 'seed.omar@dummy.test', '0594444444', 'متعدد التخصصات', 10],
        ['ميساء يوسف', 'seed.maysa@dummy.test', '0595555555', 'تصوير الطبيعة', 2],
        ['يوسف حمدان', 'seed.yousef@dummy.test', '0596666666', 'تصوير الأفراح', 6],
    ];
    $phIds = [];
    foreach ($photographers as $p) {
        $insPh->execute($p);
        $phIds[] = (int) $pdo->lastInsertId();
    }

    $insEq = $pdo->prepare(
        "INSERT INTO equipment (name, type, brand, serial_number, status, notes)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $rowsEq = [
        ['كاميرا Canon EOS R6', 'كاميرا', 'Canon', 'SEED-CAM-001', 'متوفرة', null],
        ['عدسة Canon RF 24-70mm f/2.8', 'عدسة', 'Canon', 'SEED-LENS-001', 'متوفرة', null],
        ['إضاءة LED لوحية', 'إضاءة', 'Godox', 'SEED-LGT-001', 'متوفرة', null],
        ['مايك لاسلكي Rode', 'صوت', 'Rode', 'SEED-MIC-001', 'معارة', null],
        ['حامل ثلاثي', 'إكسسوار', 'Manfrotto', 'SEED-TRI-001', 'معارة', null],
        ['كاميرا Sony A7 IV', 'كاميرا', 'Sony', 'SEED-CAM-002', 'تحت الصيانة', 'فحص الحساس'],
        ['عدسة Sony 85mm f/1.8', 'عدسة', 'Sony', 'SEED-LENS-002', 'متوفرة', null],
        ['فلاش Speedlite', 'إضاءة', 'Canon', 'SEED-FL-001', 'تالفة', 'عطل كهربائي'],
        ['كاميرا Nikon Z6', 'كاميرا', 'Nikon', 'SEED-CAM-003', 'متوفرة', null],
        ['مايك Shotgun', 'صوت', 'Sennheiser', 'SEED-MIC-002', 'متوفرة', null],
        ['سوفت بوكس 120cm', 'إضاءة', 'Godox', 'SEED-SB-001', 'متوفرة', null],
        ['كارت ذاكرة CFexpress', 'إكسسوار', 'SanDisk', 'SEED-CF-001', 'معارة', null],
    ];
    $eqIds = [];
    foreach ($rowsEq as $e) {
        $insEq->execute($e);
        $eqIds[] = (int) $pdo->lastInsertId();
    }

    $insOrder = $pdo->prepare(
        "INSERT INTO orders (order_number, client_name, start_date, end_date, responsible_id, photographer_id)
         VALUES (?, ?, ?, ?, ?, ?)"
    );
    $orderIds = [];
    for ($i = 1; $i <= 5; $i++) {
        $ph = $phIds[($i - 1) % count($phIds)];
        $start = date('Y-m-d H:i:s', strtotime("-{$i} days"));
        $end = date('Y-m-d H:i:s', strtotime('+' . ($i + 3) . ' days'));
        $insOrder->execute([
            'SEED-ORD-2026-' . str_pad((string) $i, 3, '0', STR_PAD_LEFT),
            'عميل تجريبي ' . $i,
            $start,
            $end,
            $warehouseId > 0 ? $warehouseId : null,
            $ph,
        ]);
        $orderIds[] = (int) $pdo->lastInsertId();
    }

    $insOE = $pdo->prepare(
        "INSERT INTO order_equipment (order_id, equipment_id, check_out_status) VALUES (?, ?, 'سليم')"
    );
    $links = [
        [$orderIds[0], $eqIds[3]],
        [$orderIds[0], $eqIds[4]],
        [$orderIds[0], $eqIds[11]],
        [$orderIds[1], $eqIds[0]],
        [$orderIds[1], $eqIds[1]],
        [$orderIds[2], $eqIds[2]],
        [$orderIds[2], $eqIds[6]],
        [$orderIds[3], $eqIds[8]],
        [$orderIds[3], $eqIds[9]],
    ];
    foreach ($links as [$oid, $eid]) {
        $insOE->execute([$oid, $eid]);
    }

    $insHist = $pdo->prepare(
        "INSERT INTO equipment_history
         (equipment_id, order_id, user_id, photographer_id, check_out_date, check_in_date, status, notes)
         VALUES (?, ?, ?, ?, ?, ?, 'سليم', ?)"
    );

    $now = date('Y-m-d H:i:s');
    $ph0 = $phIds[0];
    $uid = $warehouseId > 0 ? $warehouseId : 1;

    $insHist->execute([$eqIds[3], $orderIds[0], $uid, $ph0, $now, null, 'إعارة نشطة — وهمية']);
    $insHist->execute([$eqIds[4], $orderIds[0], $uid, $ph0, $now, null, 'إعارة نشطة — وهمية']);
    $insHist->execute([$eqIds[11], $orderIds[0], $uid, $ph0, $now, null, 'إعارة نشطة — وهمية']);

    $insHist->execute([
        $eqIds[0],
        $orderIds[1],
        $uid,
        $phIds[1],
        date('Y-m-d H:i:s', strtotime('-12 days')),
        date('Y-m-d H:i:s', strtotime('-10 days')),
        'تم الإرجاع — وهمي',
    ]);
    $insHist->execute([
        $eqIds[1],
        $orderIds[1],
        $uid,
        $phIds[1],
        date('Y-m-d H:i:s', strtotime('-12 days')),
        date('Y-m-d H:i:s', strtotime('-10 days')),
        'تم الإرجاع — وهمي',
    ]);

    $insHist->execute([
        $eqIds[2],
        $orderIds[2],
        $uid,
        $phIds[2],
        date('Y-m-d H:i:s', strtotime('-5 days')),
        null,
        'لم يُرجع بعد (تجربة)',
    ]);

    $pdo->prepare("UPDATE equipment SET status = 'معارة' WHERE id = ?")->execute([$eqIds[2]]);

    $pdo->commit();
    echo "تم إدراج البيانات الوهمية بنجاح.\n";
    echo "- مصورون: " . count($phIds) . "\n";
    echo "- معدات: " . count($eqIds) . "\n";
    echo "- طلبات: " . count($orderIds) . "\n";
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'فشل: ' . $e->getMessage() . "\n");
    exit(1);
}
