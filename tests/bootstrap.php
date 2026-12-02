<?php

$prestashopRoot = getenv('PS_ROOT') ?: '/var/www/html';

require_once $prestashopRoot . '/config/config.inc.php';
require_once $prestashopRoot . '/app/AppKernel.php';

global $kernel;
$kernel = new AppKernel(_PS_ENV_, _PS_MODE_DEV_);
$kernel->boot();

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../model/Database.php';
require_once __DIR__ . '/../controllers/front/notification.php';
require_once __DIR__ . '/Support/TestableNotificationController.php';
require_once __DIR__ . '/Support/WebhookTestCase.php';
