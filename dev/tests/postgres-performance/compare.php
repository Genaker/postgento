<?php
/**
 * Print two results of scenarios.php side by side as Markdown:
 *   php compare.php mysql.jsonl postgres.jsonl
 */
declare(strict_types=1);

// phpcs:disable Magento2.Security.LanguageConstruct,Magento2.Functions.DiscouragedFunction

$read = function (string $file): array {
    $rows = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $row = json_decode($line, true);
        if (isset($row['scenario'])) {
            $rows[$row['scenario']] = $row;
        } elseif (isset($row['database'])) {
            $rows[''] = $row;
        }
    }
    return $rows;
};
$first = $read($argv[1]);
$second = $read($argv[2]);
$name = fn (array $row): string => preg_match('~PostgreSQL [\d.]+~', $row['database'], $match)
    ? $match[0]
    : (str_contains($row['database'], 'MariaDB') ? '' : 'MySQL ') . strtok($row['database'], '-');

printf("%d products. Milliseconds, median.\n\n", $first['']['products']);
printf("| Scenario | %s | %s | Ratio |\n|---|---|---|---|\n", $name($first['']), $name($second['']));
$different = [];
foreach ($first as $scenario => $row) {
    if ($scenario === '') {
        continue;
    }
    $other = $second[$scenario] ?? ['error' => 'not run'];
    if (isset($row['error']) || isset($other['error'])) {
        printf("| %s | %s | %s | |\n", $scenario, $row['error'] ?? $row['median'], $other['error'] ?? $other['median']);
        continue;
    }
    printf("| %s | %s | %s | %.2f |\n", $scenario, $row['median'], $other['median'], $other['median'] / $row['median']);
    if ($row['result'] !== $other['result']) {
        $different[] = $scenario;
    }
}
echo "\nRatio under 1: the second database is faster.\n";
if ($different) {
    echo "\nThe two databases gave different results in: ", implode('; ', $different), ".\n";
}
