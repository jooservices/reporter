<?php

/**
 * The clinic's outpatient report: a cover page with the institution's cover art and mark, a page of
 * figures, and the encounter table whose heading repeats on every page it runs over.
 *
 * @var \JOOservices\Reporter\Template\TemplateContext $context
 */

declare(strict_types=1);

?>
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title><?= $context->variable('title') ?></title>
    <style>
        @page { size: A4; margin: 16mm 14mm; }
        /* The cover is full bleed: the artwork is drawn to the paper edge, with no page margin. */
        @page cover { size: A4; margin: 0; }
        html, body { margin: 0; padding: 0; }
        body { font-family: "DejaVu Sans", "Noto Sans", sans-serif; color: #15202b; font-size: 9.5pt; }
        .cover { page: cover; position: relative; width: 210mm; height: 297mm;
                 page-break-after: always; }
        .cover .art { position: absolute; top: 0; left: 0; width: 210mm; height: 297mm;
                      object-fit: cover; }
        .cover .panel { position: absolute; top: 92mm; left: 20mm; right: 34mm;
                        background: rgba(255, 255, 255, 0.93); border-left: 6px solid #10528c;
                        padding: 12mm 11mm; }
        .cover .mark { height: 30mm; margin-bottom: 6mm; }
        .cover h1 { color: #10528c; font-size: 22pt; margin: 0 0 2mm; }
        .cover h2 { color: #3d5a73; font-size: 12pt; font-weight: normal; margin: 0 0 6mm; }
        .cover .cover-foot { position: absolute; bottom: 30mm; left: 20mm; right: 34mm;
                             color: #3d5a73; font-size: 8.5pt; line-height: 1.5; }
        .meta { color: #33465c; font-size: 10pt; line-height: 1.6; }
        .meta strong { color: #15202b; }
        h3 { color: #10528c; font-size: 13pt; margin: 0 0 4mm; }
        .figures { width: 100%; border-collapse: collapse; margin-bottom: 8mm; }
        .figures td { width: 25%; border: 1px solid #d4dde7; padding: 4mm; vertical-align: top; }
        .figures .value { color: #10528c; font-size: 16pt; font-weight: bold; }
        .figures .label { color: #51657a; font-size: 8.5pt; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows thead { display: table-header-group; }
        table.rows th { background: #10528c; color: #fff; text-align: left; padding: 2.4mm 2.6mm;
                        font-size: 9pt; }
        table.rows td { padding: 2.2mm 2.6mm; border-bottom: 1px solid #e2e8ee;
                        word-wrap: break-word; }
        table.rows tr { page-break-inside: avoid; }
        table.rows td.number { text-align: right; }
        .total { margin-top: 5mm; font-weight: bold; color: #10528c; }
        .note, .confidential { margin-top: 5mm; color: #51657a; font-size: 8.5pt; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="cover">
        <img class="art" src="<?= $context->asset('hospital-cover.png') ?>" alt="">
        <div class="panel">
            <img class="mark" src="<?= $context->asset('hospital-logo.png') ?>" alt="">
            <h1><?= $context->variable('title') ?></h1>
            <h2><?= $context->variable('subtitle') ?></h2>
            <div class="meta">
                <strong><?= $context->variable('organisation') ?></strong><br>
                Kỳ báo cáo: <?= $context->variable('period') ?><br>
                Lập bởi: <?= $context->variable('prepared_by') ?><br>
                Lập lúc: <?= $context->variable('prepared_on') ?>
            </div>
        </div>
        <div class="cover-foot"><?= $context->variable('confidentiality') ?></div>
    </div>

    <h3>Tổng quan kỳ báo cáo</h3>
    <table class="figures">
        <tr>
            <td><div class="value"><?= $context->variable('encounters') ?></div>
                <div class="label">Lượt khám</div></td>
            <td><div class="value"><?= $context->variable('patients') ?></div>
                <div class="label">Bệnh nhân</div></td>
            <td><div class="value"><?= $context->variable('departments') ?></div>
                <div class="label">Khoa tham gia</div></td>
            <td><div class="value"><?= $context->variable('services') ?></div>
                <div class="label">Dịch vụ đã thực hiện</div></td>
        </tr>
        <tr>
            <td><div class="value"><?= $context->variable('invoiced') ?></div>
                <div class="label">Giá trị hóa đơn (VND)</div></td>
            <td><div class="value"><?= $context->variable('net_insurer') ?></div>
                <div class="label">Thực thu từ bảo hiểm (VND)</div></td>
            <td><div class="value"><?= $context->variable('net_self') ?></div>
                <div class="label">Thực thu từ người bệnh (VND)</div></td>
            <td><div class="value"><?= $context->variable('cancelled') ?></div>
                <div class="label">Lịch hẹn bị hủy</div></td>
        </tr>
    </table>

    <h3>Chi tiết lượt khám</h3>
    <table class="rows">
        <thead>
            <tr><?php foreach ($context->headers as $header): ?><th><?= $context->cell($header) ?></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
            <?php foreach ($context->rows as $row): ?>
            <tr><?php foreach ($row as $value): ?><td><?= $context->cell($value) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <p class="total"><?= $context->variable('total_label') ?>: <?= $context->rowCount() ?></p>
    <p class="note">Phương pháp tính: <?= $context->variable('method') ?>
        Số lượt khám chưa kết thúc tại thời điểm lập báo cáo: <?= $context->variable('open_encounters') ?>.</p>
    <p class="confidential"><?= $context->variable('confidentiality') ?></p>
</body>
</html>
