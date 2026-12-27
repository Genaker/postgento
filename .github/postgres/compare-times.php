<?php
/**
 * Compare how long the same tests take on several databases, as a table in Markdown:
 *   php compare-times.php <rows> <name>=<directory> <name>=<directory>...
 * The directories have the files times-*.txt that TestTimes.php writes. Only tests that ran everywhere are counted.
 */
declare(strict_types=1);

$rows = (int)$argv[1];
$times = [];
foreach (array_slice($argv, 2) as $argument) {
    [$name, $directory] = explode('=', $argument, 2);
    $times[$name] = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (preg_match('/^times-\d+\.txt$/', $file->getFilename())) {
            foreach (file($file->getPathname(), FILE_IGNORE_NEW_LINES) as $line) {
                [$worked, $waited, $test] = explode(' ', $line, 3);
                $times[$name][$test] = [(float)$worked, (float)$waited];
            }
        }
    }
}
$same = array_intersect_key(...array_values($times));
$count = count($same);
$sum = function (callable $group) use ($times, $same): array {
    $result = [];
    foreach ($times as $name => $tests) {
        foreach (array_intersect_key($tests, $same) as $test => [$worked, $waited]) {
            $result[$group($test)][$name][0] = ($result[$group($test)][$name][0] ?? 0) + $worked;
            $result[$group($test)][$name][1] = ($result[$group($test)][$name][1] ?? 0) + $waited;
        }
    }
    uasort($result, fn (array $a, array $b): int => max(array_column($b, 1)) <=> max(array_column($a, 1)));
    return $result;
};
$print = function (string $title, array $groups) use ($times): void {
    $names = array_keys($times);
    echo "\n| $title | ", implode(' | ', array_map(fn (string $name): string => "$name: waiting", $names)), ' | ',
        implode(' | ', array_map(fn (string $name): string => "$name: PHP", $names)), " |\n|---|",
        str_repeat('---:|', 2 * count($names)), "\n";
    foreach ($groups as $group => $values) {
        $cells = [];
        foreach ([1, 0] as $part) {
            foreach ($names as $name) {
                $cells[] = sprintf('%.0f s', $values[$name][$part]);
            }
        }
        echo "| $group | ", implode(' | ', $cells), " |\n";
    }
};
echo "$count tests that ran on every database. Waiting is the database, the search and pauses in the tests.\n";
$print('All', $sum(fn (): string => 'All tests'));
$print('Module', array_slice($sum(fn (string $test): string => explode('\\', $test)[1] ?? $test), 0, $rows));
$print('Test', array_slice($sum(fn (string $test): string => preg_replace('/^Magento\\\\|::.*$/', '', $test)), 0, $rows));
