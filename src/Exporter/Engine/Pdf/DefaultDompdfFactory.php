<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * The real Dompdf.
 */
final class DefaultDompdfFactory implements DompdfFactory
{
    public function create(Options $options): Dompdf
    {
        return new Dompdf($options);
    }
}
