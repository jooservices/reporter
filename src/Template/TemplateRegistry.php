<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Template;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * The templates an application registered, resolved by id. A new layout is registered here and
 * nowhere else.
 */
final class TemplateRegistry
{
    /** @var array<string, TemplateDefinition> */
    private array $templates = [];

    /**
     * @param iterable<TemplateDefinition> $templates
     */
    public function __construct(iterable $templates = [])
    {
        foreach ($templates as $template) {
            $this->register($template);
        }
    }

    public function register(TemplateDefinition $template): void
    {
        if (isset($this->templates[$template->id])) {
            throw new ConfigurationException('A template with this id is already registered.', [
                'template' => $template->id,
            ]);
        }

        $this->templates[$template->id] = $template;
    }

    public function get(string $id): TemplateDefinition
    {
        if (!isset($this->templates[$id])) {
            throw new ConfigurationException('No template is registered under this id.', [
                'template' => $id,
                'registered' => implode(', ', array_keys($this->templates)),
            ]);
        }

        return $this->templates[$id];
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_keys($this->templates);
    }
}
