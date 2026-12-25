<?php

/**
 * What PostGento changes in bin/magento setup:install. The classes are in the modules, and Mage-OS has no such file,
 * so an update from Mage-OS does not touch it. The step-by-step installer is changed in app/etc/postgento/di.xml.
 */

declare(strict_types=1);

$types = [
    \Magento\Setup\Model\ConfigOptionsList::class => ['typeOf' => \Morozov\PgCompat\Installer\ConfigOptionsList::class],
    \Magento\Setup\Module\ConnectionFactory::class => ['typeOf' => \Morozov\PgCompat\Installer\ConnectionFactory::class],
];
// The search module can be removed, and then there is no such search engine
if (class_exists(\Genaker\PgSearch\Installer\SearchConfigOptionsList::class)) {
    $types[\Magento\Setup\Model\SearchConfigOptionsList::class] = [
        'typeOf' => \Genaker\PgSearch\Installer\SearchConfigOptionsList::class
    ];
}

return ['dependencies' => ['auto' => ['types' => $types]]];
