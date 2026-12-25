<?php
/**
 * Print the totals and the failed tests of all JUnit files in a directory as Markdown.
 * Exit with an error if a test failed that is not in known-failures.txt, or if a report is missing.
 * A test that passes in the second report of its part (*-again.xml), without its neighbours, is only mentioned.
 *
 *   php summary.php <directory> [<number of reports>]
 */
declare(strict_types=1);

$total = $skipped = 0;
$failed = $passedAgain = [];
$files = new RegexIterator(
    new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[1], FilesystemIterator::SKIP_DOTS)),
    '~\.xml$~'
);
$reports = 0;
foreach ($files as $file) {
    $xml = simplexml_load_file($file->getPathname(), SimpleXMLElement::class, LIBXML_PARSEHUGE);
    if (str_ends_with($file->getFilename(), '-again.xml')) {
        foreach ($xml ? $xml->xpath('//testcase[not(error) and not(failure) and not(skipped)]') : [] as $case) {
            $passedAgain[$case['class'] . '::' . $case['name']] = true;
        }
        continue;
    }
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
$disturbed = array_intersect_key($failed, $passedAgain);
$failed = array_diff_key($failed, $passedAgain);
$known = array_filter(
    file(__DIR__ . '/known-failures.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
    fn ($line) => $line[0] !== '#'
);
$isKnown = fn (string $test): bool => (bool)array_filter($known, fn ($prefix) => str_starts_with($test, $prefix));
$new = array_filter($failed, fn ($test) => !$isKnown($test), ARRAY_FILTER_USE_KEY);
echo '## ' . (getenv('TESTS') === 'api' ? 'API' : 'Integration') . " tests\n\n";
echo "$reports reports, $total tests, $skipped skipped, " . count($failed) . " failed, " . count($new)
    . " of them are new.\n\n";
$lists = [
    'New failures' => $new,
    'Passed when run again without the tests before them' => $disturbed,
    'Known failures' => array_diff_key($failed, $new),
];
foreach ($lists as $title => $tests) {
    echo $tests ? "### $title\n\n" : '';
    foreach ($tests as $name => $message) {
        echo '- `' . $name . '`: ' . strtr($message, ['`' => "'", '<' => '&lt;']) . "\n";
    }
    echo $tests ? "\n" : '';
}
$missing = isset($argv[2]) && $reports < (int)$argv[2];
echo $missing ? "Reports of $argv[2] parts were expected.\n" : '';
exit($new || $missing ? 1 : 0);
