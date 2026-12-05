<?php

/**
 * The paginated table layout: the heading repeats on every page, long values wrap, and the page
 * number is drawn by the renderer in the page margin.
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
        @page { size: A4; margin: 16mm 14mm 20mm; }
        body { font-family: "DejaVu Sans", "Noto Sans", sans-serif; font-size: 9pt; }
        h1 { font-size: 14pt; color: #10528c; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        th { background: #dce6f1; text-align: left; padding: 4px 5px; border-bottom: 1px solid #10528c; }
        td { padding: 3px 5px; border-bottom: 1px solid #eee; word-wrap: break-word; }
        td.wide { max-width: 120px; }
        tfoot td { font-weight: bold; border-top: 2px solid #10528c; }
    </style>
</head>
<body>
    <h1><?= $context->variable('title') ?> — <?= $context->variable('period') ?></h1>
    <table>
        <thead>
            <tr><?php foreach ($context->headers as $header): ?><th><?= $context->cell($header) ?></th><?php endforeach; ?></tr>
        </thead>
        <tbody>
            <?php foreach ($context->rows as $row): ?>
            <tr>
                <?php foreach ($row as $index => $value): ?>
                <td class="<?= $index === 0 ? 'wide' : '' ?>"><?= $context->cell($value) ?></td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="<?= count($context->headers) ?>">
                    <?= $context->variable('total_label') ?>: <?= $context->rowCount() ?>
                </td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
