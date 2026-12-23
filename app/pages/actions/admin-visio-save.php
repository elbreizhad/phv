<?php
/**
 * Action admin : clé du relais de la visio (Cloudflare), et accès de courte
 * durée pour le test fait par le navigateur (réponse JSON).
 * (requireAdmin() est appelé par le routeur avant d'inclure ce fichier.)
 */
require_once __DIR__ . '/../../data/visio.php';

$quoi = (string)getPost('quoi');
if ($quoi === 'test') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    try {
        echo json_encode(['ok' => true, 'ice' => visioRelaisAcces(visioRelaisConfig(), 600)]);
    } catch (RuntimeException $e) {
        echo json_encode(['ok' => false, 'erreur' => messageErreur($e)], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

try {
    if ($quoi === 'retirer') {
        visioRelaisEnregistrer(['cle_id' => '', 'secret' => '']);
        flashSet('success', 'Relais retiré. Vous pouvez aussi supprimer la clé chez Cloudflare.');
    } elseif ($quoi === 'cle') {
        $cfg = visioRelaisConfig();
        $id = trim((string)getPost('cle_id'));
        $secret = trim((string)($_POST['secret'] ?? ''));
        if (!preg_match('/^[A-Za-z0-9_-]{16,64}$/', $id)) {
            throw new RuntimeException("L'identifiant ne semble pas valide. Rien n'a été modifié.");
        }
        if ($secret !== '' && !preg_match('/^[A-Za-z0-9_.\-]{20,300}$/', $secret)) {
            throw new RuntimeException("Le code secret ne semble pas valide. Rien n'a été modifié.");
        }
        $cfg = ['cle_id' => $id, 'secret' => $secret !== '' ? $secret : $cfg['secret']];
        if ($cfg['secret'] === '') {
            throw new RuntimeException('Collez aussi le code secret.');
        }
        visioRelaisAcces($cfg, 60); // une clé refusée n'est pas enregistrée
        visioRelaisEnregistrer($cfg);
        flashSet('success', 'Relais enregistré, Cloudflare accepte la clé. Touchez « Tester le relais » pour finir.');
    }
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
}
redirect('admin-visio');
