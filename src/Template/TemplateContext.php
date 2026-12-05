<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Template;

use JOOservices\Reporter\Exception\MappingException;

/**
 * Everything a template may read, and the escaping it must use. A template never sees raw values: it
 * asks this object, which escapes for HTML, so a report value cannot inject markup into a page.
 */
final readonly class TemplateContext
{
    /**
     * @param list<string> $headers
     * @param list<list<string|int|bool|null>> $rows
     * @param array<string, scalar|null> $variables
     * @param array<string, string> $assets
     */
    public function __construct(
        public array $headers,
        public array $rows,
        private array $variables,
        private array $assets,
    ) {
    }

    /**
     * One variable, escaped for HTML.
     */
    public function variable(string $name): string
    {
        if (!array_key_exists($name, $this->variables)) {
            throw new MappingException('The template asked for a variable that was not filled.', [
                'variable' => $name,
            ]);
        }

        return $this->escape($this->variables[$name]);
    }

    /**
     * One asset, as the renderer must reference it: a file next to the page.
     */
    public function asset(string $name): string
    {
        if (!array_key_exists($name, $this->assets)) {
            throw new MappingException('The template asked for an asset that was not resolved.', [
                'asset' => $name,
            ]);
        }

        return $this->escape(basename($this->assets[$name]));
    }

    /**
     * One cell, escaped for HTML.
     */
    public function cell(string|int|bool|null $value): string
    {
        return $this->escape($value);
    }

    public function rowCount(): int
    {
        return count($this->rows);
    }

    private function escape(string|int|float|bool|null $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return htmlspecialchars(strval($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
