#!/usr/bin/env php
<?php

declare(strict_types=1);

function fail(string $message, int $code = 1): never
{
    fwrite(STDERR, $message . PHP_EOL);
    exit($code);
}

function out(string $message): void
{
    fwrite(STDOUT, $message . PHP_EOL);
}

function isInteractiveInput(): bool
{
    if (function_exists('posix_isatty')) {
        return posix_isatty(STDIN);
    }

    if (function_exists('stream_isatty')) {
        return stream_isatty(STDIN);
    }

    return false;
}

function normalizeTargetPath(string $target): string
{
    $normalized = rtrim($target, DIRECTORY_SEPARATOR);
    if ($normalized === '') {
        $normalized = DIRECTORY_SEPARATOR;
    }

    if (basename($normalized) === '.agents') {
        return $normalized;
    }

    if (isInteractiveInput()) {
        fwrite(STDERR, 'Target does not end with ".agents/". Append ".agents/"? [Y/n] ');
        $answer = fgets(STDIN);
        if ($answer === false) {
            fail('Unable to read confirmation.');
        }
        $answer = strtolower(trim($answer));
        if ($answer === '' || $answer === 'y' || $answer === 'yes') {
            return $normalized . DIRECTORY_SEPARATOR . '.agents';
        }
        if ($answer === 'n' || $answer === 'no') {
            return $normalized;
        }

        fail('Invalid answer. Expected "y" or "n".');
    }

    fwrite(STDERR, 'Notice: target does not end with ".agents/"; appending ".agents/".' . PHP_EOL);

    return $normalized . DIRECTORY_SEPARATOR . '.agents';
}

function relativePath(string $fromDirectory, string $toPath): string
{
    $fromParts = preg_split('#[/\\\\]+#', $fromDirectory);
    $toParts = preg_split('#[/\\\\]+#', $toPath);
    if ($fromParts === false || $toParts === false) {
        fail('Unable to compute relative path.');
    }

    $from = array_values(array_filter($fromParts, static fn(string $part) => $part !== ''));
    $to = array_values(array_filter($toParts, static fn(string $part) => $part !== ''));

    $common = 0;
    $max = min(count($from), count($to));
    while ($common < $max && $from[$common] === $to[$common]) {
        $common++;
    }

    $parts = array_fill(0, count($from) - $common, '..');
    $parts = array_merge($parts, array_slice($to, $common));

    return $parts === [] ? '.' : implode('/', $parts);
}

function usage(): string
{
    return 'Usage: distribute.php <target-dir>';
}

if (PHP_SAPI !== 'cli') {
    fail('This script must be run from the command line.');
}

$args = array_slice($argv, 1);
if (count($args) !== 1 || $args[0] === '-h' || $args[0] === '--help') {
    if (count($args) === 1 && ($args[0] === '-h' || $args[0] === '--help')) {
        out(usage());
        exit(0);
    }
    fail(usage());
}

$sourceDir = realpath(__DIR__ . '/../src');
if ($sourceDir === false || !is_dir($sourceDir)) {
    fail('Source directory not found: ' . __DIR__ . '/../src');
}

$target = normalizeTargetPath($args[0]);
if (!is_dir($target)) {
    if (!mkdir($target, 0777, true) && !is_dir($target)) {
        fail('Unable to create target directory: ' . $target);
    }
}

$targetDir = realpath($target);
if ($targetDir === false || !is_dir($targetDir)) {
    fail('Unable to resolve target directory: ' . $target);
}

$entries = scandir($sourceDir);
if ($entries === false) {
    fail('Unable to read source directory: ' . $sourceDir);
}

$files = [];
foreach ($entries as $entry) {
    if ($entry === '.' || $entry === '..') {
        continue;
    }
    $path = $sourceDir . DIRECTORY_SEPARATOR . $entry;
    if (is_file($path)) {
        $files[] = $entry;
    }
}
sort($files);

if ($files === []) {
    out('No files to distribute from ' . $sourceDir);
    exit(0);
}

$linked = 0;
$replaced = 0;
$conflicts = 0;

foreach ($files as $file) {
    $sourcePath = $sourceDir . DIRECTORY_SEPARATOR . $file;
    $destination = $targetDir . DIRECTORY_SEPARATOR . $file;
    $relativeTarget = relativePath($targetDir, $sourcePath);

    if (is_link($destination)) {
        if (!unlink($destination)) {
            fwrite(STDERR, "conflict: $destination (unable to replace symlink)" . PHP_EOL);
            $conflicts++;
            continue;
        }
        if (!symlink($relativeTarget, $destination)) {
            fwrite(STDERR, "conflict: $destination (unable to create symlink)" . PHP_EOL);
            $conflicts++;
            continue;
        }
        out("replaced: $destination -> $relativeTarget");
        $replaced++;
        continue;
    }

    if (file_exists($destination) || is_dir($destination)) {
        fwrite(STDERR, "conflict: $destination (exists and is not a symlink)" . PHP_EOL);
        $conflicts++;
        continue;
    }

    if (!symlink($relativeTarget, $destination)) {
        fwrite(STDERR, "conflict: $destination (unable to create symlink)" . PHP_EOL);
        $conflicts++;
        continue;
    }

    out("linked: $destination -> $relativeTarget");
    $linked++;
}

out("Done: $linked linked, $replaced replaced, $conflicts conflicts.");

exit($conflicts > 0 ? 1 : 0);
