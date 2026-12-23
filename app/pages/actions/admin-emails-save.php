<?php
/**
 * Action admin : réglages d'envoi des e-mails, ou envoi d'un message de test.
 * (requireAdmin() est appelé par le routeur avant d'inclure ce fichier.)
 */
require_once __DIR__ . '/../../data/email.php';

if (getPost('lancer_auto') === '1') {
    require_once __DIR__ . '/../../data/automatismes.php';
    try {
        $cr = autoExecuter(getDB(), true);
        flashSet('success', isset($cr['saute']) ? 'Rien lancé : ' . $cr['saute'] . '.'
            : 'Passage effectué : ' . $cr['rappels'] . ' rappel(s), ' . $cr['suivis'] . ' suivi(s), ' . $cr['essais'] . ' rappel(s) de fin d\'essai, ' . $cr['liens'] . ' lien(s) créé(s), ' . $cr['echecs'] . ' échec(s).');
    } catch (PDOException $e) {
        flashSet('error', 'Relancez le déploiement pour activer les envois automatiques.');
    }
    redirect('admin-emails');
}

if (getPost('test') === '1') {
    $a = trim((string)getPost('test_a'));
    if (!emailAdresseValide($a)) {
        flashSet('error', 'Adresse de test invalide.');
    } elseif (emailEnvoyer($a, 'Test d\'envoi ' . APP_NAME, emailGabarit('L\'envoi fonctionne', [
        'Ce message confirme que ' . APP_NAME . ' peut envoyer des e-mails.',
        'Envoyé le ' . date('d/m/Y à H:i') . '.',
    ]))) {
        flashSet('success', 'Message de test envoyé à ' . $a . '. Regardez aussi dans les indésirables.');
    } else {
        flashSet('error', 'L\'envoi a échoué : vérifiez la clé Brevo et que l\'adresse d\'envoi est validée chez Brevo (ou existe chez l\'hébergeur).');
    }
    redirect('admin-emails');
}

$cfg = emailConfig();
$erreurs = [];
$cfg['transport'] = getPost('transport') === 'brevo' ? 'brevo' : 'mail';
foreach (['expediteur' => 'L\'adresse d\'envoi', 'repondre_a' => 'L\'adresse de réponse', 'admin_notif' => 'L\'adresse des avis'] as $k => $lib) {
    $v = trim((string)getPost($k));
    if ($v !== '' && !emailAdresseValide($v)) {
        $erreurs[] = $lib . ' est invalide.';
        continue;
    }
    $cfg[$k] = $v;
}
$cfg['nom_expediteur'] = mb_substr(emailSansSautDeLigne((string)getPost('nom_expediteur')), 0, 70) ?: 'NaturoVisio';
$cle = trim((string)getPost('brevo_cle'));
if (getPost('brevo_cle_effacer') === '1') {
    $cfg['brevo_cle'] = '';
} elseif ($cle !== '') {
    if (!preg_match('/^[A-Za-z0-9_\-]{20,200}$/', $cle)) {
        $erreurs[] = 'La clé API Brevo ne semble pas valide (elle commence en général par xkeysib-).';
    } else {
        $cfg['brevo_cle'] = $cle;
    }
}
if ($cfg['transport'] === 'brevo' && $cfg['brevo_cle'] === '') {
    $erreurs[] = 'Brevo choisi : collez la clé API.';
}

try {
    emailEnregistrerConfig($cfg);
    flashSet($erreurs ? 'warning' : 'success', $erreurs ? 'Enregistré, sauf : ' . implode(' ', $erreurs) : 'Réglages des e-mails enregistrés.');
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
}
redirect('admin-emails');
