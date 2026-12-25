<?php
/**
 * Prepare the integration tests to run on Postgres, or on MySQL with DATABASE=mysql:
 *   php prepare-integration.php <magento root> <part> <parts>   one part of Magento's own tests
 *   php prepare-integration.php <magento root> modules <engine> the tests of the Postgres modules
 */
declare(strict_types=1);

[, $root, $part, $option] = $argv + [3 => ''];
chdir($root . '/dev/tests/integration');

$suite = '';
$engine = 'opensearch';
if ($part === 'modules') {
    $engine = $option;
    $directories = $engine === 'postgres'
        ? ['postgento-search/Test/Integration']
        : ['postgento-compatibility/Test/Integration/DB'];
    foreach ($directories as $directory) {
        $suite .= '<directory suffix="Test.php">../../../vendor/genaker/' . $directory . '</directory>';
    }
} else {
    $files = [];
    foreach (['testsuite', ...glob('../../../app/code/Magento/*/Test/Integration', GLOB_ONLYDIR)] as $directory) {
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
                ], true)
            ) {
                $files[] = $file->getPathname();
            }
        }
    }
    sort($files);
    $times = [];
    foreach (file(__DIR__ . '/test-times.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$seconds, $file] = explode(' ', $line, 2);
        $times[$file] = (int)$seconds;
    }
    // Neighbours stay together: some tests of Magento rely on what the test before them left. All parts are equally long.
    // The tests of Csp are never cut in two: started in the middle, they break the tests after them.
    $blocks = [];
    foreach ($files as $file) {
        $blocks[str_contains($file, '/Magento/Csp/') ? 'Csp' : $file][] = $file;
    }
    $weights = array_map(
        fn (array $block) => array_sum(array_map(fn (string $file) => $times[$file] ?? 1, $block)),
        $blocks
    );
    $size = array_sum($weights) / (int)$option;
    $before = 0;
    foreach ($blocks as $name => $block) {
        $middle = $before + $weights[$name] / 2;
        $before += $weights[$name];
        if ((int)floor($middle / $size) === (int)$part - 1) {
            $suite .= '<file>' . implode('</file><file>', $block) . '</file>';
        }
    }
}

$xml = file_get_contents('phpunit.xml.dist');
$xml = preg_replace_callback(
    '~<testsuites>.*?</testsuites>~s',
    fn () => '<testsuites><testsuite name="Postgres">' . $suite . '</testsuite></testsuites>'
        . '<groups><exclude><group>integrationIgnore</group></exclude></groups>',
    $xml
);
file_put_contents('phpunit-postgres.xml', $xml);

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
file_put_contents('etc/install-config-mysql.php', '<?php return ' . var_export($config, true) . ';');
echo substr_count($suite, '<file>') . " test files\n";
