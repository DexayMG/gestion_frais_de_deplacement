<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/config/db.php';
require_once __DIR__ . '/../core/securite.php';

deconnecter_utilisateur();

header('Location: index.php');
exit;
