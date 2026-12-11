<?php

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$currentUser = require_auth('MANAGER', '../index.php');
