<?php
/**
 * Prepare the integration tests to run on Postgres, or on MySQL with DATABASE=mysql:
 *   php prepare-integration.php <magento root> <part> <parts>   one part of Magento's own tests
 *   php prepare-integration.php <magento root> modules <engine> the tests of the Postgres modules; flat-index is the module
 *                                                               of that name in app/code
 *   php prepare-integration.php <magento root> failed <report>  the tests that failed in a JUnit report, to run them again
 *                                                               without the others. Exits with 1 if there are none
 * TIMES is another file with the seconds of the tests.
 * Tests in without-database.txt are left out, unless ALL_TESTS=true.
 * With TESTS=api it prepares the tests of the REST and GraphQL API instead, for a shop at http://127.0.0.1:8082/.
 */
declare(strict_types=1);

[, $root, $part, $option] = $argv + [3 => ''];
$isApi = getenv('TESTS') === 'api';
chdir($root . ($isApi ? '/dev/tests/api-functional' : '/dev/tests/integration'));

$readList = fn (string $name): array => array_filter(
    file(__DIR__ . '/' . $name, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
    fn (string $line): bool => $line[0] !== '#'
);
$suite = '';
$engine = 'opensearch';
if ($part === 'failed') {
    $report = simplexml_load_file($option, SimpleXMLElement::class, LIBXML_PARSEHUGE);
    $known = $readList('known-failures.txt');
    $files = [];
    foreach ($report->xpath('//testcase[error or failure]') as $case) {
        $test = $case['class'] . '::' . $case['name'];
        if (!array_filter($known, fn (string $prefix): bool => str_starts_with($test, $prefix))) {
            $files[(string)$case['file']] = true;
        }
    }
    foreach (array_keys($files) as $file) {
        $suite .= '<file>' . $file . '</file>';
    }
} elseif ($part === 'modules') {
    $engine = $option === 'postgres' ? 'postgres' : 'opensearch';
    $directory = match ($option) {
        'postgres' => 'vendor/genaker/postgento-search/Test/Integration',
        'flat-index' => 'app/code/Genaker/PgFlatIndex/Test/Integration',
        default => 'vendor/genaker/postgento-compatibility/Test/Integration/DB',
    };
    $suite = '<directory suffix="Test.php">../../../' . $directory . '</directory>';
} else {
    $files = [];
    $without = getenv('ALL_TESTS') === 'true' ? [] : array_map(
        fn (string $path): string => 'testsuite/Magento/' . $path . (str_ends_with($path, '.php') ? '' : '/'),
        $readList('without-database.txt')
    );
    $directories = ['testsuite'];
    if (!$isApi) {
        array_push($directories, ...glob('../../../app/code/Magento/*/Test/Integration', GLOB_ONLYDIR));
    }
    foreach ($directories as $directory) {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            $name = $file->getFilename();
            if (str_ends_with($name, 'Test.php')
                && !str_ends_with($name, 'AbstractTest.php')
                && !str_starts_with($name, 'Abstract')
                && !in_array($file->getPathname(), [
                    'testsuite/Magento/IntegrationTest.php',
                    'testsuite/Magento/MemoryUsageTest.php',
                    'testsuite/Magento/WebApiTest.php',
                ], true)
                && !array_filter($without, fn (string $path): bool => str_starts_with($file->getPathname(), $path))
            ) {
                $files[] = $file->getPathname();
            }
        }
    }
    sort($files);
    $times = [];
    $list = file(getenv('TIMES') ?: __DIR__ . ($isApi ? '/api-test-times.txt' : '/test-times.txt'), FILE_IGNORE_NEW_LINES);
    foreach (preg_grep('/^\d+ /', $list) as $line) {
        [$seconds, $file] = explode(' ', $line, 2);
        $times[$file] = (int)$seconds;
    }
    // Neighbours stay together: some tests of Magento rely on what the test before them left. The longest part is as short
    // as possible.
    $weights = array_map(fn (string $file) => $times[$file] ?? 1, $files);
    $divide = function (int $limit) use ($files, $weights): array {
        $result = [];
        $size = $limit + 1;
        foreach ($files as $number => $file) {
            if ($size + $weights[$number] > $limit) {
                $result[] = [];
                $size = 0;
            }
            $size += $weights[$number];
            $result[array_key_last($result)][] = $file;
        }
        return $result;
    };
    $shortest = max($weights);
    $longest = array_sum($weights);
    while ($shortest < $longest) {
        $middle = intdiv($shortest + $longest, 2);
        if (count($divide($middle)) <= (int)$option) {
            $longest = $middle;
        } else {
            $shortest = $middle + 1;
        }
    }
    $divided = $divide($shortest);
    while (count($divided) < min((int)$option, count($files))) { // no part stays empty
        $most = array_search(max(array_map('count', $divided)), array_map('count', $divided), true);
        array_splice($divided, $most, 1, array_chunk($divided[$most], (int)ceil(count($divided[$most]) / 2)));
    }
    foreach ($divided[(int)$part - 1] ?? [] as $file) {
        $suite .= '<file>' . $file . '</file>';
    }
}

$xml = file_get_contents($isApi ? 'phpunit_rest.xml.dist' : 'phpunit.xml.dist');
$xml = str_replace(
    ['http://magento.url', '"TESTS_MAGENTO_INSTALLATION" value="disabled"'],
    ['http://127.0.0.1:8082', '"TESTS_MAGENTO_INSTALLATION" value="enabled"'],
    $xml
);
$xml = preg_replace_callback(
    '~<testsuites>.*?</testsuites>~s',
    fn () => '<testsuites><testsuite name="Postgres">' . $suite . '</testsuite></testsuites>'
        . '<groups><exclude><group>integrationIgnore</group></exclude></groups>',
    $xml
);
// First, so that the time of a test starts before its fixtures
$xml = str_replace('<extensions>', '<extensions><bootstrap class="PostGento\TestTimes"/>', $xml);
file_put_contents('phpunit-postgres.xml', $xml);
if ($part === 'failed') {
    echo substr_count($suite, '<file>') . " files with failed tests\n";
    exit($suite === '' ? 1 : 0);
}

$mysql = getenv('DATABASE') === 'mysql';
$config = [
    'db-engine' => $mysql ? 'mysql' : 'postgresql',
    'db-host' => $mysql ? '127.0.0.1' : '127.0.0.1:5432',
    'db-user' => $mysql ? 'root' : 'magento',
    'db-password' => 'magento',
    'db-name' => 'magento_integration_tests',
    'db-prefix' => '',
    'backend-frontname' => 'backend',
    'search-engine' => $engine,
    'admin-user' => 'user',
    'admin-password' => 'password1',
    'admin-email' => 'admin@example.com',
    'admin-firstname' => 'firstname',
    'admin-lastname' => 'lastname',
];
if ($engine === 'opensearch') {
    $config += [
        'opensearch-host' => '127.0.0.1',
        'opensearch-port' => '9200',
        'opensearch-index-prefix' => 'integration',
        'amqp-host' => '127.0.0.1',
        'amqp-port' => '5672',
        'amqp-user' => 'guest',
        'amqp-password' => 'guest',
    ];
}
if ($isApi) {
    $config = [
        'base-url' => 'http://127.0.0.1:8082/',
        'use-rewrites' => '1',
        'admin-user' => 'admin',
        'admin-password' => '123123q',
        'cleanup-database' => true,
    ] + $config;
}
file_put_contents(($isApi ? 'config' : 'etc') . '/install-config-mysql.php', '<?php return ' . var_export($config, true) . ';');
echo substr_count($suite, '<file>') . " test files\n";
