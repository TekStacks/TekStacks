<?php

namespace App\Update;

use Illuminate\Support\Facades\Process;
use RuntimeException;

class GitRelease implements ReleaseSource
{
    public function __construct(private readonly string $path) {}

    public function fetch(?string $version): string
    {
        $this->git(['fetch', '--tags', 'origin']);

        $version ??= collect(explode("\n", $this->git(['tag', '--list', 'v*', '--sort=-v:refname'])))
            ->map(fn (string $tag) => trim($tag))
            ->first(fn (string $tag) => preg_match('/^v\d+\.\d+\.\d+$/', $tag) === 1);

        if ($version === null) {
            throw new RuntimeException('The origin remote has no release tags.');
        }
        $version = ltrim($version, 'v');

        if (Process::path($this->path)->run(['git', 'rev-parse', '--verify', '--quiet', "refs/tags/v{$version}^{commit}"])->failed()) {
            throw new RuntimeException("The origin remote has no release v{$version}.");
        }

        return $version;
    }

    public function install(string $version): void
    {
        $this->git(['-c', 'advice.detachedHead=false', 'checkout', '--quiet', "refs/tags/v{$version}"]);
    }

    /** @param list<string> $arguments */
    private function git(array $arguments): string
    {
        $result = Process::path($this->path)->timeout(600)->run(['git', ...$arguments]);
        if ($result->failed()) {
            throw new RuntimeException('git '.implode(' ', $arguments).' failed: '.trim($result->errorOutput() ?: $result->output()));
        }

        return $result->output();
    }
}
