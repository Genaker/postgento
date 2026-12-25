<?php
/**
 * Find SQL in a Magento module that PostgreSQL does not accept.
 *
 *   php scan.php <file or directory>...
 *
 * It reads the texts in PHP files. A text counts as SQL if it has the words of a statement or is given to an expression
 * of Magento, so look at each result: some are not SQL, and SQL that is put together from pieces can be missed.
 */
declare(strict_types=1);

$rules = [
    '~\bDATE_FORMAT\s*\(~i' => 'getDateFormatSql()',
    '~\bDATE_SUB\s*\(~i' => 'getDateSubSql()',
    '~\b(DATEDIFF|CURDATE|CURTIME|FROM_UNIXTIME|STR_TO_DATE|LAST_DAY|DAYOFWEEK)\s*\(~i' => 'date functions of PostgreSQL',
    '~\b(YEAR|MONTH|DAY|HOUR|WEEK|QUARTER)\s*\(~' => 'getDateExtractSql()',
    '~\bIFNULL\s*\(~i' => 'getIfNullSql(), both values of one type',
    '~\bIF\s*\([^)]*,~' => 'getCheckSql(), both values of one type',
    '~\bGROUP_CONCAT\s*\(~i' => 'getGroupConcatSql()',
    '~\bFIELD\s*\(~i' => 'getFieldSql()',
    '~\bRAND\s*\(~i' => 'orderRand()',
    '~\bSUBSTRING_INDEX\s*\(~i' => 'SPLIT_PART()',
    '~\bJSON_(EXTRACT|UNQUOTE|CONTAINS|OBJECT|ARRAYAGG|SEARCH)\s*\(~i' => 'jsonb operators',
    '~\bAS\s+(UNSIGNED|SIGNED)\b~i' => 'CAST(... AS INTEGER)',
    '~\bLAST_INSERT_ID\s*\(~i' => '$connection->lastInsertId($table)',
    '~\bLIMIT\s+[\d:?%$\w{}]+\s*,~i' => '$select->limit(count, offset)',
    '~^\s*REPLACE\s+INTO\b~i' => 'insertOnDuplicate()',
    '~\bINSERT\s+(IGNORE\s+)?INTO\s+\S+\s+SET\b~i' => 'insert()',
    '~\bON\s+DUPLICATE\s+KEY\b~i' => 'insertOnDuplicate(); simple statements are translated',
    '~^\s*UPDATE\b.*\b(LEFT|RIGHT)\s+JOIN\b~is' => 'updateFromSelect()',
    '~^\s*DELETE\s+(?!FROM\b)\S+\s+FROM\b~i' => 'deleteFromSelect()',
    '~^\s*UPDATE\b.*\bLIMIT\s+\d~is' => 'select the ids first',
    '~SELECT\b.*@\w+\s*:=|^\s*SET\s+@~is' => 'ROW_NUMBER() OVER (...)',
    '~\bSQL_CALC_FOUND_ROWS\b|\bFOUND_ROWS\s*\(~i' => 'a second query with COUNT(*)',
    '~^\s*(SHOW\s+(FULL\s+)?(COLUMNS|INDEX|KEYS|VARIABLES|STATUS|PROCESSLIST|ENGINES)|DESC(RIBE)?\s+[`"\w]+\s*;?\s*$)~i'
        => 'describeTable(), getIndexList()',
    '~\bDATABASE\s*\(\s*\)~i' => 'CURRENT_SCHEMA()',
    '~\bCREATE\s+(TEMPORARY\s+)?TABLE\b|\bALTER\s+TABLE\b|\bENGINE\s*=\s*(InnoDB|MyISAM|MEMORY)~i' => 'db_schema.xml or newTable()',
    '~\bFOREIGN_KEY_CHECKS\b|\bSQL_MODE\b|^\s*SET\s+(SESSION|GLOBAL|NAMES|@@)~i' => 'delete it, or startSetup() and endSetup()',
    '~\b(FORCE|USE|IGNORE)\s+(INDEX|KEY)\b|\bSTRAIGHT_JOIN\b~i' => 'delete it and look at the plan',
    '~[^\s,]\s*<=>\s*[^\s,]~' => 'IS NOT DISTINCT FROM',
    '~\b(WHERE|AND|ON)\b.*\s&&\s~s' => 'AND',
    '~\s+DIV\s+~' => '/ of whole numbers',
    '~\b(WHERE|AND|ORDER\s+BY)\s+BINARY\s~i' => 'delete BINARY; = already sees upper and lower case',
    '~\bLOCK\s+TABLES\b~i' => 'a transaction with forUpdate()',
    '~\bCREATE\s+(DEFINER\s*=\s*\S+\s+)?(TRIGGER|PROCEDURE|FUNCTION|EVENT)\b|^\s*CALL\s+\w+~i' => 'Ddl\Trigger, an observer, or PHP',
    '~^mysql:|^mysqli_~i' => 'ResourceConnection',
];
$looksLikeSql = '~\b(SELECT|INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|SHOW|DESCRIBE|FROM|WHERE|JOIN|LIMIT|ORDER BY|GROUP BY|SET)\b'
    . '|\b[A-Z_]{2,}\s*\(|<=>|^mysql:~';

$files = [];
foreach (array_slice($argv, 1) as $path) {
    if (is_file($path)) {
        $files[] = $path;
        continue;
    }
    if (!is_dir($path)) {
        fwrite(STDERR, "Not found: $path\n");
        exit(2);
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (in_array($file->getExtension(), ['php', 'phtml'], true) && !str_contains($file->getPathname(), '/Test/')) {
            $files[] = $file->getPathname();
        }
    }
}
if (!$files) {
    fwrite(STDERR, "Usage: php scan.php <file or directory>...\n");
    exit(2);
}
sort($files);

$found = 0;
foreach ($files as $file) {
    $line = 0;
    $text = '';
    $inside = false;
    $check = function (string $sql, int $line) use ($rules, $looksLikeSql, $file, &$found): void {
        if (!preg_match($looksLikeSql, $sql)) {
            return;
        }
        foreach ($rules as $pattern => $advice) {
            if (preg_match($pattern, $sql, $match, PREG_OFFSET_CAPTURE)) {
                $found++;
                $at = $line + substr_count($sql, "\n", 0, $match[0][1]);
                $short = preg_replace('~\s+~', ' ', trim(substr($match[0][0], 0, 50)));
                echo "$file:$at  $short  ->  $advice\n";
            }
        }
    };
    // A text with variables comes in pieces; they are put together again, each variable as x.
    foreach (token_get_all((string)file_get_contents($file)) as $token) {
        [$id, $value, $line] = is_array($token) ? $token : [null, $token, $line];
        if ($id === T_CONSTANT_ENCAPSED_STRING) {
            $check(stripslashes(substr($value, 1, -1)), $line);
        } elseif ($id === T_STRING && preg_match('~^mysqli_~i', $value)) {
            $check($value . ' FROM', $line);
        } elseif ($id === T_START_HEREDOC || (!$inside && $value === '"')) {
            [$inside, $text, $start] = [true, '', $line];
        } elseif ($inside && ($id === T_END_HEREDOC || $value === '"')) {
            $inside = false;
            $check($text, $start);
        } elseif ($inside) {
            $text .= $id === T_ENCAPSED_AND_WHITESPACE ? $value : ($id === T_VARIABLE ? 'x' : '');
        }
    }
}
echo $found ? "\n$found places in " . count($files) . " files to look at.\n" : count($files) . " files, nothing found.\n";
exit($found ? 1 : 0);
