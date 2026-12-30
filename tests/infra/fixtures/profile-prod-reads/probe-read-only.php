<?php

declare(strict_types=1);

$pdo = new PDO('pgsql:host=pg;dbname=postgres', 'postgres', 'probe', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$readOnly = $pdo->query('SHOW default_transaction_read_only')->fetchColumn();
$selected = $pdo->query('SELECT 1')->fetchColumn();
$state = 'none';
try {
    $pdo->exec('CREATE TABLE probe (a int)');
} catch (PDOException $error) {
    $state = $error->getCode();
}
echo json_encode([$readOnly, (int) $selected, $state]);
