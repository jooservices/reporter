<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Target;

use JOOservices\Reporter\Exception\StoreException;

/**
 * A destination that keeps the artifact in this process: an HTTP download, a mail attachment, a
 * test. It behaves exactly like any other target - nothing is readable until the export finished,
 * and a failed export leaves nothing to read - so a consumer can swap it for a file without
 * learning anything new.
 */
final class MemoryTarget implements Target
{
    /** @var resource */
    private $stream;

    private ?string $artifact = null;

    public function __construct()
    {
        // php://temp is PHP's own in-process buffer: it needs no filesystem, no permission and no
        // name, and opening it cannot fail. The annotation states that instead of a branch nothing
        // could ever reach or test.
        /** @var resource $buffer */
        $buffer = fopen('php://temp', 'w+b');
        $this->stream = $buffer;
    }

    /**
     * @return resource
     */
    public function stream()
    {
        return $this->stream;
    }

    public function isSeekable(): bool
    {
        return true;
    }

    public function describe(): string
    {
        return 'memory';
    }

    /**
     * Called by the sink when the export is complete, and only then.
     */
    public function keep(string $artifact): void
    {
        $this->artifact = $artifact;
    }

    /**
     * The finished artifact. Reading it before the export finished, or after one that failed, is a
     * store failure rather than a partial document.
     */
    public function artifact(): string
    {
        return $this->artifact ?? throw new StoreException('This export published no artifact.', [
            'target' => $this->describe(),
        ]);
    }

    public function hasArtifact(): bool
    {
        return $this->artifact !== null;
    }
}
