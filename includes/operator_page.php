<?php
declare(strict_types=1);

/** First lines of every operator page: login check plus everything the pages draw with. Sets $user. */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/operator.php';
require_once __DIR__ . '/operator_ui.php';
$user = require_role_page('operator');
