<?php
// core/db.php : connexion PDO unique (TS-04)
// Utilisation : $stmt = db()->prepare('SELECT * FROM mission WHERE id = ?');
//               $stmt->execute([$id]);  $mission = $stmt->fetch();

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = require __DIR__ . '/../config/config.php';
        $dsn = "mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // vraies requêtes préparées
        ]);
    }
    return $pdo;
}
