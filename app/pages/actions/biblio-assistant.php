<?php
/**
 * Action : assistant de la bibliothèque (question, préparer un PHV,
 * langage simple, appliquer ou écarter une proposition).
 */
require_once __DIR__ . '/../../data/biblio-assistant.php';

$db = getDB();
$userId = (int)currentUserId();
if (!baAcces($userId)) {
    redirect('dashboard');
}
$phv = brPhvEnCours($db, $userId);
$op = (string)getPost('op');

try {
    switch ($op) {
        case 'question':
            $r = baQuestion($db, $userId, (string)getPost('question'), $phv);
            $_SESSION['ba_resultat'] = ['type' => 'question', 'question' => trim(mb_substr((string)getPost('question'), 0, 600))] + $r;
            break;

        case 'preparer':
        case 'simple':
            if (!$phv) {
                throw new RuntimeException('Ouvrez d\'abord le PHV de votre cliente.');
            }
            $r = $op === 'preparer' ? baPreparerPhv($db, $userId, $phv, (string)getPost('notes')) : baLangageSimple($db, $userId, $phv);
            $_SESSION['ba_proposition'] = ['type' => $op, 'consultation_id' => $phv['consultation_id']] + $r;
            break;

        case 'appliquer':
            $prop = $_SESSION['ba_proposition'] ?? null;
            if (!$prop || !$phv || (int)$prop['consultation_id'] !== $phv['consultation_id']) {
                throw new RuntimeException('Proposition expirée : relancez-la.');
            }
            $contenu = phvBetaContenu($db, $phv['consultation_id']);
            $sections = $contenu['sections'];
            foreach ($prop['sections'] as $k => $t) {
                if (!array_key_exists($k, $sections)) {
                    continue;
                }
                if ($prop['type'] === 'simple') {
                    $sections[$k] = $t;  // même contenu, mots plus simples
                } elseif (trim($t) !== '' && !str_contains((string)$sections[$k], trim($t))) {
                    $sections[$k] = trim($sections[$k] . "\n" . trim($t));
                }
            }
            phvBetaEnregistrer($db, $phv['consultation_id'], $userId, ['sections' => $sections, 'produits' => $contenu['produits'], 'fiches' => $contenu['fiches']]);
            unset($_SESSION['ba_proposition']);
            flashSet('success', $prop['type'] === 'simple'
                ? 'Le PHV de ' . rtrim(brNomCliente($phv), '.') . ' est réécrit en langage simple. Relisez-le avant de le partager.'
                : 'Proposition ajoutée au PHV de ' . rtrim(brNomCliente($phv), '.') . '. Relisez et ajustez avant de le partager.');
            redirect('phv-beta', ['id' => $phv['consultation_id']]);
            break;

        case 'ecarter':
            unset($_SESSION['ba_proposition']);
            break;
    }
} catch (RuntimeException $e) {
    flashSet('error', $e->getMessage());
}
redirect('biblio-assistant');
