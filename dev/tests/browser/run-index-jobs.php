<?php

/**
 * What cron does with the indexes every minute: rebuild those that are out of date and add the recorded changes.
 * Run it in the root of a shop that is only for tests: php dev/tests/browser/run-index-jobs.php
 */

declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\State;

require getcwd() . '/app/bootstrap.php';

$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('crontab');
$om->get(\Magento\Indexer\Cron\ReindexAllInvalid::class)->execute();
$om->get(\Magento\Indexer\Cron\UpdateMview::class)->execute();
