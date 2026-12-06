<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Formatter;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * The formatters an application registered, resolved by the id a column names.
 */
final class FormatterRegistry
{
    /** @var array<string, ValueFormatter> */
    private array $formatters = [];

    /**
     * @param array<string, ValueFormatter> $formatters
     */
    public function __construct(array $formatters = [])
    {
        foreach ($formatters as $id => $formatter) {
            $this->register($id, $formatter);
        }
    }

    public function register(string $id, ValueFormatter $formatter): void
    {
        if ($id === '') {
            throw new ConfigurationException('A formatter needs a non-empty id.');
        }

        if (isset($this->formatters[$id])) {
            throw new ConfigurationException('A formatter with this id is already registered.', [
                'formatter' => $id,
            ]);
        }

        $this->formatters[$id] = $formatter;
    }

    public function get(string $id): ValueFormatter
    {
        if (!isset($this->formatters[$id])) {
            throw new ConfigurationException('No formatter is registered under this id.', [
                'formatter' => $id,
            ]);
        }

        return $this->formatters[$id];
    }

    public function has(string $id): bool
    {
        return isset($this->formatters[$id]);
    }

    /**
     * The ids registered, so an application can show what a column may name, as every other registry
     * in this package allows.
     *
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->formatters);
    }
}
