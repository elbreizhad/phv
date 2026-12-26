<?php
/**
 * Action admin : envoyer un lien d'essai par e-mail (message relu à l'écran)
 */
require_once __DIR__ . '/../../data/email.php';
$db = getDB();
$st = $db->prepare('SELECT * FROM trial_codes WHERE id = ?');
$st->execute([(int) getPost('code_id')]);
$essai = $st->fetch() ?: null;
if (!$essai) {
    flashSet('error', 'Lien introuvable.');
    redirect('admin-codes');
}
$voir = ['voir' => $essai['id']];
if ($refus = essaiRefus($essai)) {
    flashSet('error', $refus . ' Créez un nouveau lien.');
    redirect('admin-codes', $voir);
}
$email = mb_strtolower(trim((string) getPost('email')));
$message = trim(str_replace("\r", '', mb_substr((string) getPost('message'), 0, 3000)));
if (!emailAdresseValide($email) || $message === '') {
    flashSet('error', $message === '' ? 'Le message est vide.' : 'Adresse e-mail invalide.');
    redirect('admin-codes', $voir);
}
// Dans l'e-mail, le lien devient un bouton
$lien = essaiLien($essai['code']);
$paragraphes = array_values(array_filter(array_map('trim', preg_split('/\n{2,}/', str_replace($lien, '', $message)))));
$ok = emailEnvoyer($email, 'Votre essai ' . APP_NAME . ' offert', emailGabarit('Votre essai offert', $paragraphes, ['texte' => 'Commencer mon essai', 'url' => $lien]),
    ['nom_destinataire' => (string) $essai['invite_prenom']]);
if ($ok) {
    $db->prepare('UPDATE trial_codes SET envoye_at = NOW(), invite_email = ? WHERE id = ?')->execute([$email, $essai['id']]);
    flashSet('success', 'E-mail envoyé à ' . $email . '.');
} else {
    flashSet('error', 'L\'e-mail n\'est pas parti. Copiez le message et envoyez-le vous-même, ou vérifiez Administration > E-mails.');
}
redirect('admin-codes', $voir);
