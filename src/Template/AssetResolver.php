<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Template;

use JOOservices\Reporter\Exception\CapabilityException;

/**
 * Finds the files a template references. Only files inside directories the consumer allowed can be
 * used, and a path that tries to leave them is refused: a template is data, and data must not be able
 * to read the filesystem.
 */
final readonly class AssetResolver
{
    /**
     * @param list<string> $allowedDirectories
     */
    public function __construct(private array $allowedDirectories, private bool $allowRemote = false)
    {
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string> asset name to the file that holds it
     */
    public function resolve(array $names): array
    {
        $resolved = [];

        foreach ($names as $name) {
            $resolved[$name] = $this->locate($name);
        }

        return $resolved;
    }

    public function allowsRemote(): bool
    {
        return $this->allowRemote;
    }

    private function locate(string $name): string
    {
        if (str_contains($name, '://')) {
            return $this->remote($name);
        }

        foreach ($this->allowedDirectories as $directory) {
            $candidate = $this->inside($directory, $name);

            if ($candidate !== null) {
                return $candidate;
            }
        }

        throw new CapabilityException('This asset is not inside an allowed directory.', [
            'asset' => $name,
            'allowed' => implode(', ', $this->allowedDirectories),
        ]);
    }

    /**
     * The file this name points at inside that directory, or null when it is not there or when it
     * resolves outside it, which is how a path that tries to climb out is refused.
     */
    private function inside(string $directory, string $name): ?string
    {
        $candidate = realpath($directory . '/' . $name);
        $root = realpath($directory);

        if (!is_string($candidate) || !is_string($root)) {
            return null;
        }

        if (!str_starts_with($candidate, $root)) {
            return null;
        }

        return is_file($candidate) ? $candidate : null;
    }

    private function remote(string $name): string
    {
        if (!$this->allowRemote) {
            throw new CapabilityException('Remote assets are not allowed for this export.', [
                'asset' => $name,
            ]);
        }

        return $name;
    }
}
