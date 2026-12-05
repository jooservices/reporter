<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Builds the Dompdf instance the in-process engine renders with. It is a seam: the library accepts
 * almost any input, so without it the engine's failure path could not be observed in a test.
 */
interface DompdfFactory
{
    public function create(Options $options): Dompdf;
}
