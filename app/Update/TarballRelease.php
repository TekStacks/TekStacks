<?php

namespace App\Update;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/** The tarball holds one top folder with the release's code and its VERSION file. */
class TarballRelease implements ReleaseSource
{
    private ?string $top = null;

    public function __construct(private readonly string $path, private readonly string $tarball) {}

    public function fetch(?string $version): string
    {
        if (! is_file($this->tarball) || ! is_readable($this->tarball)) {
            throw new RuntimeException("The tarball {$this->tarball} is not a readable file.");
        }

        $this->top = $this->topFolder();
        $found = trim($this->tar(['-xzOf', $this->tarball, $this->top.'/VERSION']));

        if (! preg_match('/^\d+\.\d+\.\d+$/', $found)) {
            throw new RuntimeException('The tarball\'s VERSION file does not hold a plain X.Y.Z version.');
        }
        if ($version !== null && $version !== $found) {
            throw new RuntimeException("The tarball holds TekStacks {$found}, not {$version}.");
        }

        return $found;
    }

    public function install(string $version): void
    {
        $top = $this->top ?? throw new RuntimeException('The tarball was not fetched first.');

        $this->tar(['-xzf', $this->tarball, '-C', $this->path, '--strip-components=1', '--no-same-owner', '--exclude='.$top.'/.env', '--exclude='.$top.'/storage']);
    }

    private function topFolder(): string
    {
        $tops = [];
        foreach (array_filter(explode("\n", $this->tar(['-tvzf', $this->tarball]))) as $line) {
            [$name, $target] = $this->nameAndLinkTarget($line);

            if ($this->escapes($name) || ($target !== null && $this->escapes($target))) {
                throw new RuntimeException("The tarball holds {$name}, which would land outside the TekStacks folder.");
            }
            $tops[strtok($name, '/')] = true;
        }

        if (count($tops) !== 1) {
            throw new RuntimeException('The tarball must hold one top folder with the release inside it.');
        }

        $top = (string) array_key_first($tops);
        if (! preg_match('/^[A-Za-z0-9._][A-Za-z0-9._-]*$/', $top)) {
            throw new RuntimeException('The tarball\'s top folder must be a plain folder name of letters, digits, dots, dashes and underscores.');
        }

        return $top;
    }

    /** @return array{0: string, 1: string|null} */
    private function nameAndLinkTarget(string $verboseListingLine): array
    {
        [, , , , , $nameField] = array_pad(preg_split('/\s+/', $verboseListingLine, 6), 6, '');

        return array_pad(preg_split('/ (?:->|link to) /', $nameField), 2, null);
    }

    private function escapes(string $path): bool
    {
        return $path === '' || str_starts_with($path, '/') || in_array('..', explode('/', $path), true);
    }

    /** @param list<string> $arguments */
    private function tar(array $arguments): string
    {
        $result = Process::timeout(600)->run(['tar', ...$arguments]);
        if ($result->failed()) {
            throw new RuntimeException('tar could not read the tarball: '.trim($result->errorOutput()));
        }

        return $result->output();
    }
}
