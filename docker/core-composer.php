<?php

// Rewrites composer.json for the Community image (#539), in the build only: no tekstacks/* package (they are the
// private packages under packages/, which the build context leaves out, and the test fixture) and no repository but
// Packagist, so the build never asks for the Satis login. Prints the names it took out, for `composer update` to drop
// them and the libraries only they need from composer.lock, as bin/core-suite does.

$json = json_decode(file_get_contents('composer.json'), true, flags: JSON_THROW_ON_ERROR);
$removed = [];

foreach (['require', 'require-dev'] as $section) {
    foreach (array_keys($json[$section] ?? []) as $name) {
        if (str_starts_with($name, 'tekstacks/')) {
            unset($json[$section][$name]);
            $removed[] = $name;
        }
    }
}
unset($json['repositories']);

file_put_contents('composer.json', json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
echo implode(' ', $removed), "\n";
