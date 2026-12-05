<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter;

use JOOservices\Reporter\Diagnostics\RowCounts;
use JOOservices\Reporter\Files\FileResult;

/**
 * What an exporter produced: the artifact and the rows it really moved.
 */
final readonly class ExportOutcome
{
    /**
     * @param string|null $engineId the engine that produced the artifact, when a format selects one
     * @param bool|null $engineIsRemote whether that engine ran outside this process, which decides
     *                                  whether the PHP memory figure describes the rendering at all
     */
    public function __construct(
        public FileResult $file,
        public RowCounts $rows,
        public int $sanitizedCells = 0,
        public ?string $engineId = null,
        public ?bool $engineIsRemote = null,
    ) {
    }
}
