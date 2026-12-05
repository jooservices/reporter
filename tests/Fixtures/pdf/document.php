<?php

/**
 * The document layout: a cover with the institution's mark, the reporting period, a summary and a
 * method note. It is a plain PHP template; it reads everything from the context, which escapes.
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
        @page { size: A4; margin: 18mm 16mm; }
        body { font-family: "DejaVu Sans", "Noto Sans", sans-serif; color: #1a1a1a; font-size: 10pt; }
        .cover { border-bottom: 3px solid #10528c; padding-bottom: 12px; margin-bottom: 18px; }
        .cover img { height: 64px; }
        h1 { color: #10528c; font-size: 18pt; margin: 8px 0 2px; }
        .period { color: #555; font-size: 10pt; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th { background: #dce6f1; text-align: left; padding: 5px 6px; border-bottom: 1px solid #10528c; }
        td { padding: 4px 6px; border-bottom: 1px solid #e6e6e6; }
        .note { margin-top: 16px; color: #444; font-size: 9pt; }
    </style>
</head>
<body>
    <div class="cover">
        <img src="<?= $context->asset('hospital-logo.png') ?>" alt="">
        <h1><?= $context->variable('title') ?></h1>
        <div class="period">
            <?= $context->variable('organisation') ?> · <?= $context->variable('period') ?>
            · <?= $context->variable('timezone') ?>
        </div>
    </div>

    <p><?= $context->variable('summary') ?></p>

    <table>
        <thead>
            <tr><?php foreach ($context->headers as $header): ?><th><?= $context->cell($header) ?></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
            <?php foreach ($context->rows as $row): ?>
            <tr><?php foreach ($row as $value): ?><td><?= $context->cell($value) ?></td><?php endforeach; ?></tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <p class="note">
        <?= $context->variable('method') ?>
        (<?= $context->rowCount() ?>)
    </p>
</body>
</html>
