#!/usr/bin/env php
<?php

// Set paths
$jsDir  = __DIR__ . '/com_jdocmanual/media/js';
$cssDir = __DIR__ . '/com_jdocmanual/media/css';

function runCommand(string $cmd): void
{
    echo "[cmd] $cmd\n";

    $exitCode = 0;
    passthru($cmd, $exitCode);

    if ($exitCode !== 0) {
        throw new RuntimeException("Command failed with code $exitCode");
    }
}

/**
 * Determine whether a target file needs updating.
 */
function shouldProcess(string $source, string $target): bool
{
    if (!is_file($source)) {
        throw new RuntimeException("Source file not found: $source");
    }

    if (!is_file($target)) {
        return true;
    }

    return filemtime($source) > filemtime($target);
}

/**
 * Create a gzip-compressed file using PHP.
 */
function gzipFile(string $source, string $target): void
{
    $contents = file_get_contents($source);

    if ($contents === false) {
        throw new RuntimeException("Cannot read: $source");
    }

    $compressed = gzencode($contents, 9);

    if ($compressed === false) {
        throw new RuntimeException("Compression failed: $source");
    }

    // Write to a temporary file before replacing the target.
    $tempFile = tempnam(dirname($target), 'gzip-');

    if ($tempFile === false) {
        throw new RuntimeException("Cannot create temporary file in: " . dirname($target));
    }

    try {
        if (file_put_contents($tempFile, $compressed) === false) {
            throw new RuntimeException("Cannot write: $tempFile");
        }

        if (!rename($tempFile, $target)) {
            throw new RuntimeException("Cannot replace: $target");
        }
    } finally {
        if (file_exists($tempFile)) {
            unlink($tempFile);
        }
    }
}

/**
 * Minify and compress a JavaScript or CSS file.
 */
function minifyAndGzip(string $file, string $type): void
{
    $dir  = dirname($file);
    $ext  = pathinfo($file, PATHINFO_EXTENSION);
    $base = pathinfo($file, PATHINFO_FILENAME);

    $minFile = "$dir/$base.min.$ext";
    $gzFile  = "$minFile.gz";

    $minifiedNow = false;

    if (shouldProcess($file, $minFile)) {
        echo "Minifying: $file → $minFile\n";

        $sourceArg = escapeshellarg($file);
        $targetArg = escapeshellarg($minFile);

        if ($type === 'js') {
            runCommand("uglifyjs $sourceArg -o $targetArg");
        } elseif ($type === 'css') {
            runCommand("cleancss -o $targetArg $sourceArg");
        }

        if (!is_file($minFile)) {
            throw new RuntimeException("Minified file was not created: $minFile");
        }

        $minifiedNow = true;
    }

    // Always regenerate gzip when the minified file has just changed.
    if ($minifiedNow || shouldProcess($minFile, $gzFile)) {
        echo "Gzipping: $minFile → $gzFile\n";
        gzipFile($minFile, $gzFile);
    }
}

/**
 * Process all non-minified files in a directory.
 */
function processDirectory(string $dir, string $type): void
{
    if (!is_dir($dir)) {
        throw new RuntimeException("Directory not found: $dir");
    }

    $files = glob("$dir/*.$type");

    foreach ($files as $file) {
        if (preg_match('/\.min\./', basename($file))) {
            continue;
        }

        minifyAndGzip($file, $type);
    }
}

try {
    processDirectory($jsDir, 'js');
    processDirectory($cssDir, 'css');

    echo "✔ Done\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Error: " . $e->getMessage() . "\n");
    exit(1);
}
