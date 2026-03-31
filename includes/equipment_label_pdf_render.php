<?php
/**
 * رسم شريط ملصق معدة واحد على كائن TCPDF.
 * تخطيط LTR: [هامش] [QR] [فجوة] [المعدة] [فجوة] [الشركة] [فجوة اختيارية] [شعار؟] [فراغ حتى اليمين]
 */
declare(strict_types=1);

/**
 * @param array{name: string, serial_number: string} $row
 * @param array{
 *   company_name: string,
 *   company_tagline: string,
 *   company_phone: string,
 *   logo_relative: string,
 *   label_width_mm?: float,
 *   label_height_mm?: float,
 *   equipment_text_col_mm?: float,
 *   company_block_width_mm?: float,
 *   edge_padding_mm?: float,
 *   block_gap_mm?: float,
 *   show_logo?: bool
 * } $label
 */
function equipment_label_resolve_logo_path(array $label, string $root): string
{
    $path = $root . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $label['logo_relative']);

    return is_file($path) ? $path : '';
}

/**
 * @param array{name: string, serial_number: string} $row
 */
function equipment_label_render_strip(TCPDF $pdf, array $row, array $label, string $logoPath, float $x0, float $y0): void
{
    $lw = (float) ($label['label_width_mm'] ?? 101.6);
    $lh = (float) ($label['label_height_mm'] ?? 12.954);
    $equipTextW = (float) ($label['equipment_text_col_mm'] ?? 24.0);
    $companyTextW = (float) ($label['company_block_width_mm'] ?? 28.0);
    $padH = max(0.5, (float) ($label['edge_padding_mm'] ?? 2.5));
    /** فجوة موحّدة بين QR والمعدة، المعدة والشركة، الشركة والشعار */
    $gap = max(0.4, (float) ($label['block_gap_mm'] ?? 1.2));
    $padV = 0.72;
    $showLogo = (bool) ($label['show_logo'] ?? true);

    $logoW = 11.0;

    $pdf->setRTL(false);
    $pdf->setCellPaddings(0, 0, 0, 0);
    $pdf->setCellMargins(0, 0, 0, 0);

    $qrSize = min(10.5, $lh - 2.0 * $padV);
    $qrX = $x0 + $padH;
    $qrY = $y0 + ($lh - $qrSize) / 2.0;

    $equipX = $qrX + $qrSize + $gap;
    $companyTextX = $equipX + $equipTextW + $gap;
    $logoX = $showLogo ? ($companyTextX + $companyTextW + $gap) : 0.0;

    $serial = (string) $row['serial_number'];
    $name = (string) $row['name'];

    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetLineWidth(0.2);
    $rectInset = 0.2;
    $pdf->Rect($x0 + $rectInset, $y0 + $rectInset, $lw - 2.0 * $rectInset, $lh - 2.0 * $rectInset, 'D');

    $style = [
        'border'   => 0,
        'vpadding' => 'auto',
        'hpadding' => 'auto',
        'fgcolor'  => [0, 0, 0],
        'bgcolor'  => false,
    ];
    $pdf->write2DBarcode($serial, 'QRCODE,H', $qrX, $qrY, $qrSize, $qrSize, $style, 'N');

    /* --- عمود المعدة --- */
    $pdf->SetFont('dejavusans', '', 4.2);
    $lineName = 1.9;
    $nameH = $pdf->getStringHeight($equipTextW, $name);
    if ($nameH > 5.5) {
        $nameH = 5.5;
    }
    $serialH = 3.0;
    $gapNameSerial = 0.35;
    $leftBlockH = $nameH + $gapNameSerial + $serialH;
    $yLeft = $y0 + ($lh - $leftBlockH) / 2.0;

    $pdf->SetTextColor(0, 0, 0);
    $pdf->setXY($equipX, $yLeft);
    $pdf->MultiCell(
        $equipTextW,
        $lineName,
        $name,
        0,
        'C',
        false,
        0,
        $equipX,
        $yLeft,
        true,
        0,
        false,
        true,
        0,
        'T',
        false
    );

    $ySerial = $yLeft + $nameH + $gapNameSerial;
    $pdf->SetFont('dejavusans', 'B', 6.0);
    $pdf->setXY($equipX, $ySerial);
    $pdf->Cell($equipTextW, $serialH, $serial, 0, 0, 'C', false, '', 0, false, 'T', 'M');

    /* --- عمود الشركة ثم (اختياري) الشعار يسار الفراغ الكبير --- */
    $logoH = 0.0;
    if ($showLogo) {
        $logoH = min(10.5, $lh - 2.0 * $padV);
        if ($logoPath !== '' && is_file($logoPath)) {
            $info = @getimagesize($logoPath);
            if ($info !== false && ($info[0] ?? 0) > 0) {
                $logoH = min(($logoW * (float) $info[1]) / (float) $info[0], $lh - 2.0 * $padV);
            }
        }
    }

    $gapLine = 0.25;
    $pdf->SetFont('dejavusans', 'B', 4.6);
    $hName = min($pdf->getStringHeight($companyTextW, $label['company_name']), 2.6);

    $pdf->SetFont('dejavusans', '', 3.4);
    $hTag = min($pdf->getStringHeight($companyTextW, $label['company_tagline']), 2.4);

    $pdf->SetFont('dejavusans', 'B', 5.0);
    $hPhone = 2.8;

    $textBlockH = $hName + $gapLine + $hTag + $gapLine + $hPhone;
    $blockHRight = $showLogo ? max($textBlockH, $logoH) : $textBlockH;
    $yBand = $y0 + ($lh - $blockHRight) / 2.0;
    $yText = $yBand + ($blockHRight - $textBlockH) / 2.0;
    $yLogo = $showLogo ? ($yBand + ($blockHRight - $logoH) / 2.0) : 0.0;

    $pdf->SetTextColor(38, 38, 38);

    $pdf->SetFont('dejavusans', 'B', 4.6);
    $pdf->setXY($companyTextX, $yText);
    $pdf->MultiCell(
        $companyTextW,
        2.2,
        $label['company_name'],
        0,
        'C',
        false,
        0,
        $companyTextX,
        $yText,
        true,
        0,
        false,
        true,
        0,
        'T',
        false
    );

    $yTag = $yText + $hName + $gapLine;
    $pdf->SetFont('dejavusans', '', 3.4);
    $pdf->setXY($companyTextX, $yTag);
    $pdf->MultiCell(
        $companyTextW,
        1.7,
        $label['company_tagline'],
        0,
        'C',
        false,
        0,
        $companyTextX,
        $yTag,
        true,
        0,
        false,
        true,
        0,
        'T',
        false
    );

    $yPhone = $yTag + $hTag + $gapLine;
    $pdf->SetFont('dejavusans', 'B', 5.0);
    $pdf->setXY($companyTextX, $yPhone);
    $pdf->Cell($companyTextW, $hPhone, $label['company_phone'], 0, 0, 'C', false, '', 0, false, 'T', 'M');

    $pdf->SetTextColor(0, 0, 0);

    if ($showLogo && $logoPath !== '') {
        try {
            $pdf->Image($logoPath, $logoX, $yLogo, $logoW, 0, '', '', '', false, 300, '', false, false, 0, false, false, false);
        } catch (Throwable $e) {
            // تجاهل
        }
    }
}
