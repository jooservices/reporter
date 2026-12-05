<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Template;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * A named layout: which renderer draws it, which engines can render the result, what it is called, and
 * which variables and assets it expects. A template declares its compatibility so a request for an
 * engine that cannot render it is refused instead of silently falling back.
 */
final readonly class TemplateDefinition
{
    /**
     * @param list<string> $engines engine ids that can render this template
     * @param list<string> $variables variable names the layout expects
     * @param list<string> $assets file names the layout references, each inside a directory the
     *                              consumer allowed, such as hospital-logo.png
     */
    public function __construct(
        public string $id,
        public string $rendererId,
        public TemplateLayout $layout,
        public string $path,
        public array $engines,
        public array $variables = [],
        public array $assets = [],
    ) {
        if ($id === '') {
            throw new ConfigurationException('A template needs an id.');
        }

        if ($engines === []) {
            throw new ConfigurationException('A template must name the engines that can render it.', [
                'template' => $id,
            ]);
        }
    }

    public function supports(string $engineId): bool
    {
        return in_array($engineId, $this->engines, true);
    }
}
