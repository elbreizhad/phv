<?php
/**
 * Réception d'une demande de rendez-vous depuis une page praticien.
 * Protections : jeton CSRF, champ piège, délai minimal de saisie,
 * limite de 5 demandes par heure et par adresse IP (stockée hachée).
 */
startSession();

$slug = (string) ($_POST['slug'] ?? '');
$p = preg_match('/^[a-z0-9-]{1,80}$/', $slug) ? getPraticien($slug) : null;
if (!$p) {
    notFound();
}

$back = praticienUrl($p['slug']) . '#demande';
if (!rdvOuvert()) {
    header('Location: ' . $back, true, 303);
    exit;
}
$fail = function (string $msg) use ($back): void {
    $_SESSION['demande_flash'] = ['ok' => false, 'msg' => $msg];
    $_SESSION['demande_old'] = array_intersect_key($_POST, array_flip(['prenom', 'nom', 'email', 'telephone', 'type_seance', 'offre', 'lieu', 'theme', 'disponibilites', 'message']));
    header('Location: ' . $back, true, 303);
    exit;
};

// Robots : on fait comme si tout s'était bien passé, sans rien enregistrer.
if (($_POST['site_web'] ?? '') !== '') {
    $_SESSION['demande_flash'] = ['ok' => true, 'msg' => 'Votre demande a bien été envoyée.'];
    header('Location: ' . $back, true, 303);
    exit;
}

if ((time() - (int) ($_POST['t'] ?? 0)) < 3) {
    $fail('Votre demande n\'est pas encore partie. Merci de l\'envoyer de nouveau.');
}

if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
    $fail("La page a expiré. Merci de renvoyer le formulaire.");
}

$clean = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST[$k] ?? ''))), 0, $max, 'UTF-8');
$prenom = $clean('prenom', 100);
$nom = $clean('nom', 100);
$email = $clean('email', 255);
$tel = $clean('telephone', 30);
$dispo = $clean('disponibilites', 255);
$message = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 400, 'UTF-8');
$type = ($_POST['type_seance'] ?? '') === 'suivi' ? 'suivi' : 'premiere';
// Séances proposées par le praticien (module « Séances et tarifs ») et lieu si visio + cabinet
require_once __DIR__ . '/../includes/page-praticien.php';
$offreNom = null;
foreach (ppBlocs($p) as $b) {
    if ($b['type'] === 'seances' && $b['visible'] && isset($_POST['offre'])) {
        $i = (int) $_POST['offre'];
        $offresPage = siteOffres($b, (int) $p['user_id']);
        if (isset($offresPage[$i]) && $offresPage[$i]['nom'] !== '') {
            $offreNom = mb_substr($offresPage[$i]['nom'], 0, 80);
            $type = $i === 0 ? 'premiere' : 'suivi';
        }
    }
}
$lieu = ($p['modalites'] ?? 'visio') === 'mixte' ? ((($_POST['lieu'] ?? '') === 'cabinet') ? 'cabinet' : 'visio') : ($p['modalites'] ?? 'visio');
if (!in_array($lieu, ['visio', 'cabinet'], true)) {
    $lieu = null;
}
$themeKeys = array_merge(array_keys(siteThemes()), ['general', 'autre']);
$theme = in_array($_POST['theme'] ?? '', $themeKeys, true) ? $_POST['theme'] : 'autre';

$manque = [];
if ($prenom === '') $manque[] = 'prénom';
if ($nom === '') $manque[] = 'nom';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $manque[] = 'e-mail valide';
if ($dispo === '') $manque[] = 'disponibilités';
if (empty($_POST['ok_medical']) || empty($_POST['ok_rgpd'])) $manque[] = 'cases de confirmation';
if ($manque) {
    $fail('Merci de compléter : ' . implode(', ', $manque) . '.');
}

$ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . SITE_DB_NAME);
$recent = db()->prepare("SELECT COUNT(*) FROM demandes_rdv WHERE ip_hash = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
$recent->execute([$ipHash]);
if ((int) $recent->fetchColumn() >= 5) {
    $fail("Trop de demandes envoyées depuis cette connexion. Merci de réessayer dans une heure.");
}

db()->prepare("INSERT INTO demandes_rdv (user_id, prenom, nom, email, telephone, type_seance, offre, lieu, theme, disponibilites, message, ip_hash)
               VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
    ->execute([$p['user_id'], $prenom, $nom, $email, $tel ?: null, $type, $offreNom, $lieu, $theme, $dispo, $message ?: null, $ipHash]);

// Notification au praticien : aucune coordonnée du demandeur dans l'e-mail,
// il consulte la demande dans son espace.
try {
    $to = db()->prepare("SELECT email FROM users WHERE id = ?");
    $to->execute([$p['user_id']]);
    $dest = $to->fetchColumn() ?: $p['email_public'];
    $sujet = 'Nouvelle demande de rendez-vous';
    $espace = rtrim(SITE_APP_URL, '/') . '/index.php?page=demandes';
    if ($dest && filter_var($dest, FILTER_VALIDATE_EMAIL) && !siteEmail($dest, $sujet, ['Bonjour,',
        'Vous avez reçu une nouvelle demande de rendez-vous via votre page NaturoVisio.',
        'Elle vous attend dans votre espace praticien, menu « Agenda », onglet « Demandes de RDV ».'], ['texte' => 'Voir la demande', 'url' => $espace])) {
        $body = "Bonjour,\n\nVous avez reçu une nouvelle demande de rendez-vous via votre page NaturoVisio.\n\n"
              . "Consultez-la dans votre espace praticien, menu « Agenda », onglet « Demandes de RDV » :\n" . $espace . "\n\n"
              . "-- \nNaturoVisio";
        @mail($dest, '=?UTF-8?B?' . base64_encode($sujet) . '?=', $body,
              "From: " . SITE_MAIL_FROM . "\r\nContent-Type: text/plain; charset=UTF-8");
    }
    // Accusé de réception au demandeur : texte fixe (rien de ce qui a été saisi, le
    // formulaire ne peut donc pas servir à écrire à quelqu'un d'autre).
    siteEmail($email, 'Votre demande de rendez-vous est bien partie', ['Bonjour,',
        'Votre demande a été transmise à ' . $p['nom_affiche'] . ', naturopathe, qui vous recontactera pour fixer le créneau.',
        "Ce n'est pas encore un rendez-vous confirmé. Vous n'êtes pas à l'origine de cette demande ? Ignorez ce message."],
        ['texte' => 'Revoir sa page', 'url' => praticienUrl($p['slug'])]);
} catch (Throwable $e) {
    // La demande est enregistrée : un échec d'e-mail ne doit pas la faire échouer.
}

$_SESSION['demande_flash'] = ['ok' => true, 'msg' => 'Votre demande a bien été envoyée à ' . $p['nom_affiche'] . '. Vous serez recontacté(e) par e-mail pour confirmer le créneau.'];
header('Location: ' . $back, true, 303);
exit;
