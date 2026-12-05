<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Format\Csv;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * How a CSV is written. The defaults follow RFC 4180 with CRLF line endings; the byte-order mark is
 * off unless a consumer needs spreadsheet software to detect UTF-8 on its own.
 */
final readonly class CsvOptions
{
    public function __construct(
        public string $delimiter = ',',
        public string $enclosure = '"',
        public string $lineEnding = "\r\n",
        public bool $byteOrderMark = false,
        public bool $sanitizeFormulas = true,
    ) {
        if (strlen($delimiter) !== 1) {
            throw new ConfigurationException('A CSV delimiter is exactly one byte.', ['delimiter' => $delimiter]);
        }

        if (strlen($enclosure) !== 1) {
            throw new ConfigurationException('A CSV enclosure is exactly one byte.', ['enclosure' => $enclosure]);
        }

        if ($lineEnding !== "\r\n" && $lineEnding !== "\n") {
            throw new ConfigurationException('A CSV line ending is CRLF or LF.', [
                'lineEnding' => bin2hex($lineEnding),
            ]);
        }
    }
}
