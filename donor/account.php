<?php
require_once __DIR__ . '/../includes/auth.php';
$user    = require_role_page('donor');
$title   = 'My account';
$active  = '';
$scripts = ['donor-common.js', 'donor-account.js'];
require __DIR__ . '/../includes/portal_top.php';
require __DIR__ . '/../includes/account_view.php';
require __DIR__ . '/../includes/portal_bottom.php';
