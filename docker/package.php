<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$out = getenv('PLUGIN_ZIP') ?: '/dist/plg_content_tt_verein.zip';

$outDir = dirname($out);
if (!is_dir($outDir) && !mkdir($outDir, 0777, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Could not create output directory: {$outDir}\n");
    exit(1);
}

if (file_exists($out) && !unlink($out)) {
    fwrite(STDERR, "Could not remove existing zip: {$out}\n");
    exit(1);
}

$zip = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Could not create zip: {$out}\n");
    exit(1);
}

$paths = ['tt_verein.xml', 'services', 'src', 'css'];

$addFile = static function (string $file) use ($zip, $root): void {
    $relative = str_replace('\\', '/', substr($file, strlen($root) + 1));
    $zip->addFile($file, $relative);
};

foreach ($paths as $path) {
    $full = $root . DIRECTORY_SEPARATOR . $path;
    if (is_file($full)) {
        $addFile($full);
        continue;
    }
    if (!is_dir($full)) {
        continue;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $fileInfo) {
        if ($fileInfo->isFile() && $fileInfo->getFilename() !== '.DS_Store') {
            $addFile($fileInfo->getPathname());
        }
    }
}

if (!$zip->close()) {
    fwrite(STDERR, "Could not write zip: {$out}\n");
    exit(1);
}

echo "Created {$out}\n";
