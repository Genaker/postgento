<?php
/**
 * Loaded before each request of the shop that the API tests use: some of them read headers of the developer mode.
 */
$_SERVER['MAGE_MODE'] = 'developer';
