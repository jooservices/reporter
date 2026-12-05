<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Template;

use JOOservices\Reporter\Exception\CapabilityException;
use JOOservices\Reporter\Exception\MappingException;
use Throwable;

/**
 * The default renderer: a plain PHP template file. It needs no third-party template engine, and the
 * template receives one context object rather than loose variables, so a template cannot reach into
 * the renderer's own scope.
 */
final readonly class PhpTemplateRenderer implements TemplateRenderer
{
    public function id(): string
    {
        return 'php';
    }

    /**
     * @param array<string, scalar|null> $variables
     * @param list<list<string|int|bool|null>> $rows
     * @param list<string> $headers
     * @param array<string, string> $assets
     */
    public function render(
        TemplateDefinition $template,
        array $headers,
        array $rows,
        array $variables,
        array $assets,
    ): string {
        if (!is_file($template->path)) {
            throw new CapabilityException('The template file does not exist.', [
                'template' => $template->id,
                'path' => $template->path,
            ]);
        }

        $missing = array_diff($template->variables, array_keys($variables));

        if ($missing !== []) {
            throw new MappingException('The template expects variables the report did not fill.', [
                'template' => $template->id,
                'missing' => implode(', ', $missing),
            ]);
        }

        $context = new TemplateContext($headers, $rows, $variables, $assets);

        ob_start();

        try {
            (static function (string $path, TemplateContext $context): void {
                require $path;
            })($template->path, $context);
        } catch (Throwable $failure) {
            ob_end_clean();

            throw $failure;
        }

        return (string) ob_get_clean();
    }
}
