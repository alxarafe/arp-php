<?php

declare(strict_types=1);

namespace Alxarafe\Arp\Dictionary\Configuration;

use Alxarafe\Arp\Dictionary\Source;

/** The application must keep its trusted canonical tree stable for the duration of a load. */
final readonly class ApplicationFiles
{
    public function __construct(private string $base)
    {
        if (realpath($base) !== $base || !is_dir($base)) {
            throw new ConfigurationFailure('APPLICATION_ROOT_INVALID');
        }
    }

    private function path(string $relative, bool $optional = false): ?string
    {
        if (
            $relative === '' || str_contains($relative, '\\') || str_starts_with($relative, '/')
            || preg_match('/\A[A-Za-z]:/', $relative) || str_contains($relative, "\0")
        ) {
            throw new ConfigurationFailure('PATH_INVALID');
        }
        $path = $this->base;
        $parts = explode('/', $relative);
        foreach ($parts as $index => $part) {
            if ($part === '..') {
                throw new ConfigurationFailure('PATH_INVALID');
            }
            if ($part === '' || $part === '.') {
                continue;
            }
            $entries = @scandir($path);
            if ($entries === false) {
                throw new ConfigurationFailure('ACCESS_FAILED');
            }
            if (!in_array($part, $entries, true)) {
                if ($optional && $index === count($parts) - 1) {
                    return null;
                }
                throw new ConfigurationFailure('ACCESS_FAILED');
            }
            $path .= '/' . $part;
            $this->stat($path);
        }
        return $path;
    }

    private function stat(string $path): array
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if ($stat === false) {
            throw new ConfigurationFailure('ACCESS_FAILED');
        }
        if (($stat['mode'] & 0170000) === 0120000) {
            throw new ConfigurationFailure('SYMLINK_REJECTED');
        }
        return $stat;
    }

    private function source(string $path): Source
    {
        $stat = $this->stat($path);
        if (($stat['mode'] & 0170000) !== 0100000 || $stat['size'] > 1048576) {
            throw new ConfigurationFailure('SOURCE_INVALID');
        }
        $content = @file_get_contents($path);
        if ($content === false || strlen($content) > 1048576) {
            throw new ConfigurationFailure('ACCESS_FAILED');
        }
        return new Source(
            'application',
            substr($path, strlen($this->base) + 1),
            str_ends_with($path, '.json') ? 'json' : 'yaml',
            $content
        );
    }

    public function config(string $name, bool $optional = false): ?Source
    {
        $path = $this->path('config/' . $name . '.yaml', $optional);
        return $path === null ? null : $this->source($path);
    }

    /** Overlapping roots contribute each canonical file once, including nonstandard module layouts. */
    public function discover(array $roots): array
    {
        $sources = [];
        $visited = [];
        foreach ($roots as $root) {
            $this->walk($this->path($root), $sources, $visited);
        }
        ksort($sources, SORT_STRING);
        return array_values($sources);
    }

    private function walk(string $directory, array &$sources, array &$visited): void
    {
        $stat = $this->stat($directory);
        if (($stat['mode'] & 0170000) !== 0040000) {
            throw new ConfigurationFailure('ROOT_INVALID');
        }
        if (isset($visited[$directory])) {
            return;
        }
        $visited[$directory] = true;
        $entries = @scandir($directory);
        if ($entries === false) {
            throw new ConfigurationFailure('ACCESS_FAILED');
        }
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $directory . '/' . $name;
            $stat = $this->stat($path);
            if (($stat['mode'] & 0170000) === 0040000) {
                $this->walk($path, $sources, $visited);
            } elseif (in_array(pathinfo($name, PATHINFO_EXTENSION), ['yaml','yml','json'], true)) {
                $sources[$path] = $this->source($path);
            }
        }
    }
}
