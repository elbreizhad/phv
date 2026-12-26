<?php
/**
 * Action admin : créer un lien d'essai à envoyer à un praticien
 */
require_once __DIR__ . '/../../data/formules.php';
require_once __DIR__ . '/../../data/email.php';
$db = getDB();
$candidature = (int) getPost('candidature');
$prenom = mb_substr(emailSansSautDeLigne((string) getPost('prenom')), 0, 100);
$email = mb_strtolower(trim((string) getPost('email')));
$formule = (string) getPost('formule', 'pro');
$expire = (string) getPost('expires_at', '');
$retour = $candidature ? ['candidature' => $candidature] : [];

if ($email !== '' && !emailAdresseValide($email)) {
    flashSet('error', 'Adresse e-mail invalide.');
    redirect('admin-codes', $retour);
}
if ($expire !== '') {
    $d = DateTime::createFromFormat('!Y-m-d', $expire);
    if (!$d || $d->format('Y-m-d') !== $expire || $expire < date('Y-m-d')) {
        flashSet('error', 'La date limite du lien doit être aujourd\'hui ou plus tard.');
        redirect('admin-codes', $retour);
    }
}
if ($email !== '') {
    $st = $db->prepare('SELECT id, prenom, nom FROM users WHERE LOWER(email) = ?');
    $st->execute([$email]);
    if ($deja = $st->fetch()) {
        flashSet('error', trim($deja['prenom'] . ' ' . $deja['nom']) . ' a déjà un compte avec cette adresse : offrez l\'essai directement ici, sous « Accès au compte ».');
        redirect('admin-user-edit', ['id' => $deja['id']]);
    }
}

$id = essaiCreer(currentUserId(), [
    'duree_jours' => max(1, min(730, (int) getPost('duree_jours', '30'))),
    'usage_max' => max(1, min(500, (int) getPost('usage_max', '1'))),
    'expires_at' => $expire ?: null,
    'formule' => isset(formulesListe()[$formule]) ? $formule : 'pro',
    'prenom' => $prenom,
    'email' => $email,
]);
if ($candidature) {
    $db->prepare("UPDATE candidatures_fondateurs SET statut = 'contactee' WHERE id = ? AND statut = 'nouvelle'")->execute([$candidature]);
}
redirect('admin-codes', ['voir' => $id]);
