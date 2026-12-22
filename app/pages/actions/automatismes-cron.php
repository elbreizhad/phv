<?php
/**
 * Adresse appelée par la tâche planifiée de l'hébergeur (toutes les heures) :
 * index.php?page=automatismes&cle=… — la clé est affichée dans
 * Administration > E-mails. Répond en JSON, sans aucune donnée de cliente.
 */
require_once __DIR__ . '/../../data/automatismes.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$cle = (string)($_GET['cle'] ?? '');
$attendue = (string)(emailConfig()['cron_cle'] ?? '');
if ($attendue === '' || !hash_equals($attendue, $cle)) {
    http_response_code(403);
    echo json_encode(['ok' => false]);
    exit;
}
ignore_user_abort(true);
set_time_limit(120);
require_once __DIR__ . '/../../data/sauvegardes.php';
sauvegardeSiBesoin();
try {
    $cr = autoExecuter(getDB(), true);
    echo json_encode(['ok' => true] + $cr);
} catch (Throwable $e) {
    http_response_code(500);
    error_log('Envois automatiques (tâche planifiée) : ' . get_class($e));
    echo json_encode(['ok' => false]);
}
