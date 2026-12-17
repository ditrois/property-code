<?php

namespace App\BuildSafe\Recurring;

use RuntimeException;

/** Takes a server-selected fixture directory or the default private catalogue. */
final class RecurringTaskSource
{
    public function __construct(private readonly ?string $directory = null) {}

    public function manifest(string $name): array
    {
        if (! in_array($name, ['admin', 'products', 'web'], true)) {
            throw new RuntimeException('Unknown recurring task manifest.');
        }

        $decoded = json_decode($this->read($name.'.json'), true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($decoded) || ! is_array($decoded['tasks'] ?? null) || ! array_is_list($decoded['tasks'])) {
            throw new RuntimeException('Recurring manifest must provide a task list.');
        }

        return $decoded['tasks'];
    }

    public function template(string $relative): string
    {
        if (! preg_match('~\A(?:[a-zA-Z0-9_-]+/)*[a-zA-Z0-9_-]+\.md\z~D', $relative)) {
            throw new RuntimeException('Invalid recurring issue template path.');
        }

        return $this->read('templates/'.$relative);
    }

    private function read(string $relative): string
    {
        // An explicit build/fixture directory is authoritative. A missing file
        // must not cause a fallback to the private application catalogue.
        $base = realpath($this->directory ?? throw new RuntimeException('An explicit synthetic catalogue directory is required.'));
        $path = $base === false ? false : realpath($base.DIRECTORY_SEPARATOR.$relative);
        if ($path === false || ! str_starts_with($path, $base.DIRECTORY_SEPARATOR) || ! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Cannot read recurring task input '.$relative);
        }
        $bytes = file_get_contents($path);
        if ($bytes === false) {
            throw new RuntimeException('Cannot read recurring task input '.$relative);
        }

        return $bytes;
    }
}
