<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Exporter\Engine\Pdf;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * The PDF engines available, resolved by id. A consumer registers its own engine here and the
 * exporter never learns about it.
 */
final class PdfEngineRegistry
{
    /** @var array<string, PdfEngine> */
    private array $engines = [];

    /**
     * @param iterable<PdfEngine> $engines
     */
    public function __construct(iterable $engines = [])
    {
        foreach ($engines as $engine) {
            $this->register($engine);
        }
    }

    public function register(PdfEngine $engine): void
    {
        if (isset($this->engines[$engine->id()])) {
            throw new ConfigurationException('An engine with this id is already registered.', [
                'engine' => $engine->id(),
            ]);
        }

        $this->engines[$engine->id()] = $engine;
    }

    public function get(string $id): PdfEngine
    {
        if (!isset($this->engines[$id])) {
            throw new ConfigurationException('No PDF engine is registered under this id.', [
                'engine' => $id,
                'registered' => implode(', ', array_keys($this->engines)),
            ]);
        }

        return $this->engines[$id];
    }

    /**
     * The engine a request asked for, or the only sensible default: the first registered one.
     */
    public function resolve(?string $id): PdfEngine
    {
        if ($id !== null) {
            return $this->get($id);
        }

        $first = array_key_first($this->engines);

        if ($first === null) {
            throw new ConfigurationException('No PDF engine is registered.');
        }

        return $this->engines[$first];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->engines);
    }
}
