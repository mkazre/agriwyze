<?php
// Parses every PHP file in one process. Usage: php lint.php
$bad = 0;
foreach (['app', 'config', 'routes', 'database', 'tests', 'bootstrap/app.php'] as $root) {
    $files = is_file($root) ? [new SplFileInfo($root)] : new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $f) {
        if ($f->getExtension() !== 'php') continue;
        try { token_get_all(file_get_contents($f->getPathname()), TOKEN_PARSE); }
        catch (ParseError $e) { $bad++; echo "{$f->getPathname()}:{$e->getLine()} {$e->getMessage()}\n"; }
    }
}
echo $bad ? "$bad file(s) with errors\n" : "All files parse\n";
exit($bad ? 1 : 0);
