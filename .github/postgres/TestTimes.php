<?php
declare(strict_types=1);

namespace PostGento;

use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Writes for each test how long PHP worked and how long it waited, to the file in TEST_TIMES
 *
 * The operating system counts the time of the processor. While PHP waits for the database, for the search or in sleep(),
 * it uses none. PHP does the same work on every database, so the difference in waiting is the difference of the databases.
 * The time of a test goes on until the next one starts, because Magento removes the fixtures after the test.
 */
class TestTimes implements Extension
{
    private static string $test = '';
    private static float $time = 0;
    private static float $processor = 0;
    /** @var resource|null */
    private static $file;

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        if (!getenv('TEST_TIMES')) {
            return;
        }
        self::$file = fopen(getenv('TEST_TIMES'), 'wb');
        $facade->registerSubscribers(
            new class implements PreparationStartedSubscriber {
                public function notify(PreparationStarted $event): void
                {
                    TestTimes::next($event->test()->id());
                }
            },
            new class implements ExecutionFinishedSubscriber {
                public function notify(ExecutionFinished $event): void
                {
                    TestTimes::next('');
                }
            }
        );
    }

    /**
     * End the test before and start this one
     */
    public static function next(string $test): void
    {
        $usage = getrusage();
        $processor = $usage['ru_utime.tv_sec'] + $usage['ru_stime.tv_sec']
            + ($usage['ru_utime.tv_usec'] + $usage['ru_stime.tv_usec']) / 1e6;
        $time = hrtime(true) / 1e9;
        if (self::$test !== '') {
            $worked = $processor - self::$processor;
            fprintf(self::$file, "%.3f %.3f %s\n", $worked, max(0, $time - self::$time - $worked), strtr(self::$test, "\n", ' '));
        }
        [self::$test, self::$time, self::$processor] = [$test, $time, $processor];
    }
}
