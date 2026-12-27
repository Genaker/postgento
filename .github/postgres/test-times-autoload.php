<?php
// Goes before PHPUnit as auto_prepend_file: PHPUnit looks for the class of an extension only later
spl_autoload_register(static function (string $class): void {
    if ($class === 'PostGento\TestTimes') {
        require __DIR__ . '/TestTimes.php';
    }
});
