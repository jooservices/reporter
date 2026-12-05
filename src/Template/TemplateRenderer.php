<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Template;

/**
 * Turns a template and its context into the HTML a PDF engine renders. A renderer only produces
 * markup; it opens no file of its own and talks to no engine.
 */
interface TemplateRenderer
{
    public function id(): string;

    /**
     * @param array<string, scalar|null> $variables
     * @param list<list<string|int|bool|null>> $rows
     * @param list<string> $headers
     * @param array<string, string> $assets asset name to the file that holds it
     */
    public function render(
        TemplateDefinition $template,
        array $headers,
        array $rows,
        array $variables,
        array $assets,
    ): string;
}
