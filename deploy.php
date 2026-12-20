<?php
/**
 * Déploiement général : https://naturovisio.fr/deploy.php?key=...
 *
 * Met à jour en une fois l'appli (public_html/app) et le site public
 * (public_html) depuis GitHub, puis enchaîne tout seul le deuxième passage
 * (le premier installe le nouveau script de déploiement, le second l'exécute :
 * nouvelles tables, nouvelles colonnes).
 *
 * Réglages (clé, jeton GitHub, branche) : ceux de l'appli,
 * app/config/deploy-config.php sur le serveur. La logique de déploiement est
 * celle de app/deploy.php : ce fichier ne fait que l'appeler.
 */
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$appDir = __DIR__ . '/app';

function deployGeneralPage(string $titre, string $corps, int $code = 200): void
{
    http_response_code($code);
    echo '<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="robots" content="noindex">'
        . '<meta name="viewport" content="width=device-width,initial-scale=1"><title>' . htmlspecialchars($titre) . '</title>'
        . '<style>body{font-family:system-ui,sans-serif;max-width:900px;margin:2rem auto;padding:0 1rem;color:#1f2937}'
        . 'pre{background:#f6f8f5;border:1px solid #dfe6dc;border-radius:8px;padding:1rem;white-space:pre-wrap;font-size:.85rem}'
        . '.ok{color:#2d5a3d}.err{color:#9b1c1c}</style></head><body><h1>' . htmlspecialchars($titre) . '</h1>' . $corps . '</body></html>';
    exit;
}

if (!is_file($appDir . '/deploy.php') || !is_file($appDir . '/config/deploy-config.php')) {
    deployGeneralPage('Déploiement impossible', '<p class="err">Appli introuvable : elle doit être dans le dossier <code>app/</code> à côté de ce fichier, avec sa configuration <code>app/config/deploy-config.php</code>.</p>', 404);
}

// Charge la configuration et les fonctions de déploiement de l'appli
// (son bloc d'exécution directe est ignoré quand le fichier est inclus).
require $appDir . '/deploy.php';

$cle = (string)($_GET['key'] ?? '');
if (!defined('DEPLOY_KEY') || str_starts_with(DEPLOY_KEY, 'CHANGE_MOI') || !hash_equals(DEPLOY_KEY, $cle)) {
    deployGeneralPage('Accès refusé', '<p class="err">Clé de déploiement absente ou incorrecte.</p>', 403);
}

// Le site public va dans ce dossier (public_html), sauf réglage contraire
if (!defined('SITE_TARGET_DIR')) {
    define('SITE_TARGET_DIR', __DIR__);
}

$passe = ($_GET['passe'] ?? '') === '2' ? 2 : 1;
@set_time_limit(300);
@ignore_user_abort(true);

try {
    $log = deployRun($appDir, ($_GET['complet'] ?? '') === '1');
    $ok = true;
} catch (Throwable $e) {
    $log = ['Erreur : ' . $e->getMessage()];
    $ok = false;
}

$corps = '<p>Passage ' . $passe . ' sur 2 — appli : <code>' . htmlspecialchars($appDir) . '</code>, site : <code>'
    . htmlspecialchars((string)SITE_TARGET_DIR) . '</code></p><pre>' . htmlspecialchars(implode("\n", $log)) . '</pre>';

if (!$ok) {
    deployGeneralPage('Déploiement échoué', $corps . '<p class="err">Rien n\'a été terminé : corrigez l\'erreur ci-dessus puis relancez.</p>', 500);
}
if ($passe === 1) {
    $suite = '?key=' . rawurlencode($cle) . '&passe=2';
    header('Refresh: 2; url=' . $suite);
    deployGeneralPage('Déploiement : deuxième passage…',
        '<meta http-equiv="refresh" content="2;url=' . htmlspecialchars($suite) . '">' . $corps
        . '<p>Le deuxième passage démarre tout seul dans 2 secondes (<a href="' . htmlspecialchars($suite) . '">le lancer maintenant</a>).</p>');
}
deployGeneralPage('Déploiement terminé', $corps . '<p class="ok"><strong>✓ Appli et site public à jour.</strong></p>');
