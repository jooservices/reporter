<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Exporter\Engine\Workbook\WorkbookTemplateEngine;
use RuntimeException;

/**
 * A template engine that records what it was asked to do, so the exporter's own rules can be
 * asserted without a workbook on disk.
 */
final class FakeWorkbookTemplateEngine implements WorkbookTemplateEngine
{
    /** @var array<string, scalar|null> */
    public array $variables = [];

    /** @var list<list<string|int|bool|null>> */
    public array $rows = [];

    public bool $saved = false;

    public bool $discarded = false;

    /**
     * @param list<string> $declares
     */
    public function __construct(
        private readonly array $declares = [],
        private readonly int $maxRows = 1000,
        private readonly bool $failOnDiscard = false,
    ) {
    }

    public function id(): string
    {
        return 'fake-template';
    }

    public function maxRows(): int
    {
        return $this->maxRows;
    }

    /**
     * @return list<string>
     */
    public function open(string $templatePath): array
    {
        return $this->declares;
    }

    /**
     * @param array<string, scalar|null> $variables
     */
    public function fillVariables(array $variables): void
    {
        $this->variables = $variables;
    }

    /**
     * @param list<string|int|bool|null> $values
     */
    public function writeRow(array $values): void
    {
        $this->rows[] = $values;
    }

    public function save(string $path): void
    {
        file_put_contents($path, 'filled workbook');
        $this->saved = true;
    }

    public function discard(): void
    {
        $this->discarded = true;

        if ($this->failOnDiscard) {
            throw new RuntimeException('this engine cannot even throw its workbook away');
        }
    }
}
