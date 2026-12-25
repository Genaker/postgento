<?php
/**
 * Print the totals and the failed tests of all JUnit files in a directory as Markdown.
 */
declare(strict_types=1);

$total = $skipped = 0;
$failed = [];
$files = new RegexIterator(
    new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1], FilesystemIterator::SKIP_DOTS)),
    '~\.xml$~'
);
$reports = 0;
foreach ($files as $file) {
    $xml = simplexml_load_file($file->getPathname(), SimpleXMLElement::class, LIBXML_PARSEHUGE);
    $reports++;
    foreach ($xml->xpath('//testcase') as $case) {
        $total++;
        $skipped += isset($case->skipped) ? 1 : 0;
        $problem = $case->error[0] ?? $case->failure[0] ?? null;
        if ($problem !== null) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", (string)$problem))));
            $failed[$case['class'] . '::' . $case['name']] = mb_substr($lines[1] ?? $lines[0] ?? '', 0, 200);
        }
    }
}
ksort($failed);
echo "## Integration tests on Postgres\n\n";
echo "$reports reports, $total tests, $skipped skipped, " . count($failed) . " failed.\n\n";
foreach ($failed as $name => $message) {
    echo '- `' . $name . '`: ' . strtr($message, ['`' => "'", '<' => '&lt;']) . "\n";
}
