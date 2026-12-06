<?php

/**
 * The school's end-of-term report: a cover page with the school's cover art and mark, a page of
 * figures, and one row per class. The table heading repeats on every page it runs over.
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
        body { font-family: "DejaVu Sans", "Noto Sans", sans-serif; color: #1d2b1f; font-size: 9.5pt; }
        .cover { page: cover; position: relative; width: 210mm; height: 297mm;
                 page-break-after: always; }
        .cover .art { position: absolute; top: 0; left: 0; width: 210mm; height: 297mm;
                      object-fit: cover; }
        .cover .panel { position: absolute; top: 92mm; left: 20mm; right: 34mm;
                        background: rgba(255, 255, 255, 0.93); border-left: 6px solid #1f7a3d;
                        padding: 12mm 11mm; }
        .cover .mark { height: 30mm; margin-bottom: 6mm; }
        .cover h1 { color: #1f7a3d; font-size: 22pt; margin: 0 0 2mm; }
        .cover h2 { color: #41604b; font-size: 12pt; font-weight: normal; margin: 0 0 6mm; }
        .cover .cover-foot { position: absolute; bottom: 30mm; left: 20mm; right: 34mm;
                             color: #41604b; font-size: 8.5pt; line-height: 1.5; }
        .meta { color: #35503c; font-size: 10pt; line-height: 1.6; }
        .meta strong { color: #1d2b1f; }
        h3 { color: #1f7a3d; font-size: 13pt; margin: 0 0 4mm; }
        .figures { width: 100%; border-collapse: collapse; margin-bottom: 8mm; }
        .figures td { width: 25%; border: 1px solid #d6e3d9; padding: 4mm; vertical-align: top; }
        .figures .value { color: #1f7a3d; font-size: 16pt; font-weight: bold; }
        .figures .label { color: #4f6a57; font-size: 8.5pt; }
        table.rows { width: 100%; border-collapse: collapse; }
        table.rows thead { display: table-header-group; }
        table.rows th { background: #1f7a3d; color: #fff; text-align: left; padding: 2.4mm 2.6mm;
                        font-size: 9pt; }
        table.rows td { padding: 2.2mm 2.6mm; border-bottom: 1px solid #e3eae5;
                        word-wrap: break-word; }
        table.rows tr { page-break-inside: avoid; }
        .total { margin-top: 5mm; font-weight: bold; color: #1f7a3d; }
        .note, .confidential { margin-top: 5mm; color: #4f6a57; font-size: 8.5pt; line-height: 1.5; }
    </style>
</head>
<body>
    <div class="cover">
        <img class="art" src="<?= $context->asset('school-cover.png') ?>" alt="">
        <div class="panel">
            <img class="mark" src="<?= $context->asset('school-logo.png') ?>" alt="">
            <h1><?= $context->variable('title') ?></h1>
            <h2><?= $context->variable('subtitle') ?></h2>
            <div class="meta">
                <strong><?= $context->variable('organisation') ?></strong><br>
                <?= $context->variable('term') ?> · <?= $context->variable('period') ?><br>
                Lập bởi: <?= $context->variable('prepared_by') ?><br>
                Lập lúc: <?= $context->variable('prepared_on') ?>
            </div>
        </div>
        <div class="cover-foot"><?= $context->variable('confidentiality') ?></div>
    </div>

    <h3>Tổng quan học kỳ</h3>
    <table class="figures">
        <tr>
            <td><div class="value"><?= $context->variable('students') ?></div>
                <div class="label">Học sinh đang học</div></td>
            <td><div class="value"><?= $context->variable('classes') ?></div>
                <div class="label">Lớp</div></td>
            <td><div class="value"><?= $context->variable('present') ?>/<?= $context->variable('sessions') ?></div>
                <div class="label">Buổi có mặt trên tổng buổi</div></td>
            <td><div class="value"><?= $context->variable('attendance_rate') ?></div>
                <div class="label">Tỷ lệ đi học</div></td>
        </tr>
        <tr>
            <td><div class="value"><?= $context->variable('billed') ?></div>
                <div class="label">Học phí phải thu (VND)</div></td>
            <td><div class="value"><?= $context->variable('paid') ?></div>
                <div class="label">Học phí đã thu (VND)</div></td>
            <td><div class="value"><?= $context->variable('withdrawn') ?></div>
                <div class="label">Học sinh nghỉ giữa kỳ</div></td>
            <td><div class="value"><?= $context->variable('timezone') ?></div>
                <div class="label">Múi giờ của số liệu</div></td>
        </tr>
    </table>

    <h3>Kết quả theo lớp</h3>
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
    <p class="note">Phương pháp tính: <?= $context->variable('method') ?></p>
    <p class="confidential"><?= $context->variable('confidentiality') ?></p>
</body>
</html>
