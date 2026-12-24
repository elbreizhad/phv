<?php
/**
 * Inscription à la liste d'attente (POST depuis listeAttenteForm()).
 * Toujours la même réponse, que l'adresse soit nouvelle ou déjà inscrite.
 */
$retour = (string) ($_POST['retour'] ?? '/');
if (!preg_match('#^/[a-z0-9/-]*$#', $retour)) {
    $retour = '/';
}
$aller = fn(string $etat) => header('Location: ' . siteUrl($retour) . '?attente=' . $etat . '#liste-attente', true, 303);

// Robot (champ piège rempli) : on répond « ok » sans rien enregistrer.
if (($_POST['site_web'] ?? '') !== '') {
    $aller('ok');
    exit;
}
// Page ouverte depuis des heures : une vraie personne doit savoir que rien n'est parti.
if (!formJetonValide((string) ($_POST['jeton'] ?? ''))) {
    $aller('renvoyer');
    exit;
}

$email = mb_substr(trim((string) ($_POST['email'] ?? '')), 0, 255, 'UTF-8');
$theme = (string) ($_POST['theme'] ?? '');
if (!isset(siteCategories()[$theme]) || $theme === 'naturo') {
    $theme = 'autre';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || empty($_POST['ok_rgpd'])) {
    $aller('erreur');
    exit;
}

try {
    $ip = ipHash();
    $n = db()->prepare('SELECT COUNT(*) FROM liste_attente WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
    $n->execute([$ip]);
    if ((int) $n->fetchColumn() < 10) {
        db()->prepare('INSERT INTO liste_attente (email, theme, ip_hash) VALUES (?, ?, ?)
                       ON DUPLICATE KEY UPDATE theme = VALUES(theme)')
            ->execute([mb_strtolower($email, 'UTF-8'), $theme, $ip]);
    }
} catch (Throwable $e) {
    error_log('Liste d\'attente : ' . $e->getMessage());
    $aller('erreur');
    exit;
}
$aller('ok');
exit;
