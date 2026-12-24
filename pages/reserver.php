<?php
/**
 * Prise d'un rendez-vous depuis la page d'un praticien. Mêmes protections que
 * les demandes (pages/demande.php). Le rendez-vous enregistré, le visiteur est
 * envoyé sur sa page de rendez-vous dans l'appli, qui envoie les e-mails.
 */
startSession();

$slug = (string) ($_POST['slug'] ?? '');
$p = preg_match('/^[a-z0-9-]{1,80}$/', $slug) ? getPraticien($slug) : null;
if (!$p) {
    notFound();
}
require_once __DIR__ . '/../includes/page-praticien.php';
$back = praticienUrl($p['slug']) . '#reserver';
$blocRdv = array_values(array_filter(ppBlocs($p), fn($b) => $b['type'] === 'rdv'))[0] ?? [];
if (!rdvOuvert() || !siteCreneaux((int) $p['user_id'], $blocRdv)) {
    header('Location: ' . $back, true, 303);
    exit;
}
$fail = function (string $msg) use ($back): void {
    $_SESSION['demande_flash'] = ['ok' => false, 'resa' => true, 'msg' => $msg];
    $_SESSION['demande_old'] = array_map(fn($v) => is_string($v) ? $v : '', array_intersect_key($_POST, array_flip(['prenom', 'nom', 'email', 'telephone', 'prestation', 'lieu', 'date', 'heure'])));
    header('Location: ' . $back, true, 303);
    exit;
};
if (($_POST['site_web'] ?? '') !== '' || (time() - (int) ($_POST['t'] ?? 0)) < 3) {
    $fail('Votre rendez-vous n\'a pas été enregistré. Merci de recommencer.');
}
if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
    $fail('La page a expiré. Merci de choisir à nouveau votre créneau.');
}
$texte = fn(string $k, int $max) => mb_substr(trim(preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', is_string($_POST[$k] ?? null) ? $_POST[$k] : '') ?? ''), 0, $max, 'UTF-8');
$qui = ['prenom' => $texte('prenom', 100), 'nom' => $texte('nom', 100), 'email' => $texte('email', 255), 'telephone' => $texte('telephone', 20)];
$manque = array_keys(array_filter(['prénom' => $qui['prenom'] === '', 'nom' => $qui['nom'] === '', 'e-mail valide' => !filter_var($qui['email'], FILTER_VALIDATE_EMAIL),
    'cases de confirmation' => empty($_POST['ok_medical']) || empty($_POST['ok_rgpd'])]));
if ($manque) {
    $fail('Merci de compléter : ' . implode(', ', $manque) . '.');
}
try {
    $jeton = resaReserver(db(), (int) $p['user_id'], (int) ($_POST['prestation'] ?? 0), $texte('lieu', 10), $texte('date', 10), $texte('heure', 5), $qui,
        hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . SITE_DB_NAME));
} catch (PDOException $e) {
    error_log('Réservation : ' . $e->getMessage());
    $fail('La réservation ne fonctionne pas pour le moment. Vous pouvez envoyer une demande avec le formulaire plus bas.');
} catch (RuntimeException $e) {
    $fail($e->getMessage());
}
header('Location: ' . rtrim(SITE_APP_URL, '/') . '/index.php?page=rdv-client&t=' . $jeton, true, 303);
exit;
