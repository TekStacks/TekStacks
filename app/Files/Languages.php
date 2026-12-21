<?php

namespace App\Files;

use Filament\Forms\Components\CodeEditor\Enums\Language;

/**
 * The languages a snippet or text file can be highlighted as. Keys are highlight.js names, which the
 * share page and file page use; the code editor highlights the ones Filament's editor knows.
 */
class Languages
{
    public const ALL = [
        'plaintext' => 'Plain text', 'powershell' => 'PowerShell', 'bash' => 'Bash or shell', 'dos' => 'Batch (cmd)',
        'python' => 'Python', 'javascript' => 'JavaScript', 'typescript' => 'TypeScript', 'json' => 'JSON', 'yaml' => 'YAML',
        'xml' => 'XML or HTML', 'ini' => 'INI or config', 'sql' => 'SQL', 'php' => 'PHP', 'css' => 'CSS', 'markdown' => 'Markdown',
        'go' => 'Go', 'java' => 'Java', 'csharp' => 'C#', 'cpp' => 'C or C++', 'ruby' => 'Ruby', 'dockerfile' => 'Dockerfile',
    ];

    private const EXTENSIONS = [
        'ps1' => 'powershell', 'psm1' => 'powershell', 'psd1' => 'powershell', 'sh' => 'bash', 'bash' => 'bash', 'zsh' => 'bash',
        'bat' => 'dos', 'cmd' => 'dos', 'py' => 'python', 'js' => 'javascript', 'ts' => 'typescript', 'json' => 'json',
        'yml' => 'yaml', 'yaml' => 'yaml', 'xml' => 'xml', 'html' => 'xml', 'ini' => 'ini', 'conf' => 'ini', 'cfg' => 'ini',
        'toml' => 'ini', 'reg' => 'ini', 'env' => 'ini', 'sql' => 'sql', 'php' => 'php', 'css' => 'css', 'md' => 'markdown', 'markdown' => 'markdown',
        'go' => 'go', 'java' => 'java', 'cs' => 'csharp', 'c' => 'cpp', 'cpp' => 'cpp', 'h' => 'cpp', 'rb' => 'ruby',
    ];

    private const EDITOR = [
        'python' => Language::Python, 'javascript' => Language::JavaScript, 'typescript' => Language::JavaScript, 'json' => Language::Json,
        'yaml' => Language::Yaml, 'xml' => Language::Xml, 'sql' => Language::Sql, 'php' => Language::Php, 'css' => Language::Css,
        'markdown' => Language::Markdown, 'go' => Language::Go, 'java' => Language::Java, 'cpp' => Language::Cpp,
    ];

    public static function fromName(?string $filename): string
    {
        $base = strtolower(basename((string) $filename));

        return $base === 'dockerfile' ? 'dockerfile' : (self::EXTENSIONS[pathinfo($base, PATHINFO_EXTENSION)] ?? 'plaintext');
    }

    public static function editor(?string $language): ?Language
    {
        return self::EDITOR[$language] ?? null;
    }

    public static function valid(?string $language): string
    {
        return isset(self::ALL[$language]) ? $language : 'plaintext';
    }
}
