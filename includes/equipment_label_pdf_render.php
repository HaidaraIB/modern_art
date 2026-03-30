<?php
/**
 * رسم شريط ملصق معدة واحد على كائن TCPDF (إحداثيات مطلقة من أعلى يسار الشريط).
 */
declare(strict_types=1);

/**
 * @param array{name: string, serial_number: string} $row
 * @param array{company_name: string, company_tagline: string, company_phone: string, logo_relative: string} $label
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
    $lw = 144.0;
    $lh = 42.0;
    $margin = 2.5;

    $qrSize = 27.0;
    $qrX = $x0 + $margin;
    $qrY = $y0 + ($lh - $qrSize) / 2;

    $gapQrMid = 4.0;
    $midX = $qrX + $qrSize + $gapQrMid;
    $rightZoneX = $x0 + 88.0;
    $midW = $rightZoneX - $midX - 3.0;

    $logoW = 19.0;
    $logoX = $x0 + $lw - $margin - $logoW;
    $gapLogoTxt = 2.5;
    $companyTextX = $rightZoneX;
    $companyTextW = max(24.0, $logoX - $gapLogoTxt - $companyTextX);

    $serial = (string) $row['serial_number'];
    $name = (string) $row['name'];

    $pdf->SetDrawColor(0, 0, 0);
    $pdf->SetLineWidth(0.25);
    $pdf->Rect($x0 + 0.4, $y0 + 0.4, $lw - 0.8, $lh - 0.8, 'D');

    $style = [
        'border'   => 0,
        'vpadding' => 'auto',
        'hpadding' => 'auto',
        'fgcolor'  => [0, 0, 0],
        'bgcolor'  => false,
    ];
    $pdf->write2DBarcode($serial, 'QRCODE,H', $qrX, $qrY, $qrSize, $qrSize, $style, 'N');

    $pdf->setRTL(false);

    $pdf->SetFont('dejavusans', '', 9);
    $nameH = $pdf->getStringHeight($midW, $name);
    $blockH = $nameH + 2 + 8;
    $midY = max($y0 + $margin, $y0 + ($lh - $blockH) / 2);

    $pdf->setXY($midX, $midY);
    $pdf->MultiCell($midW, 4.2, $name, 0, 'C', false, 1, '', '', true, 0, false, true, 0, 'T', false);

    $pdf->SetFont('dejavusans', 'B', 12);
    $pdf->setX($midX);
    $pdf->Cell($midW, 8, $serial, 0, 1, 'C', false, '', 0, false, 'T', 'M');

    $logoH = 22.0;
    if ($logoPath !== '' && is_file($logoPath)) {
        $info = @getimagesize($logoPath);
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
    $blockHRight = max($textBlockH, $logoH);
    $yBand = $y0 + ($lh - $blockHRight) / 2;
    $yText = $yBand + ($blockHRight - $textBlockH) / 2;
    $yLogo = $yBand + ($blockHRight - $logoH) / 2;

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

    if ($logoPath !== '') {
        try {
            $pdf->Image($logoPath, $logoX, $yLogo, $logoW, 0, '', '', '', false, 300, '', false, false, 0, false, false, false);
        } catch (Throwable $e) {
            // تجاهل
        }
    }
}
