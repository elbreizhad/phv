<?php
/**
 * Action : assistant de la bibliothèque et tiroir du PHV en cours.
 * op : preparer | envoyer | effacer | question | effacer_q | simple | appliquer | garder | retirer
 * Variables attendues : $validPages.
 */
require_once __DIR__ . '/../../data/biblio-assistant.php';

$db = getDB();
$userId = (int)currentUserId();
parse_str((string)getPost('retour'), $q);
$pageRetour = in_array($q['page'] ?? '', $validPages, true) ? (string)$q['page'] : 'ressources';
$params = array_intersect_key($q, array_flip(['cle', 'id', 'type', 'groupe', 'mes', 'categorie', 'q']));

$phv = brPhvEnCours($db, $userId);
$op = (string)getPost('op');
$pro = baAcces($userId);

try {
    if (!$phv && !in_array($op, ['question', 'effacer_q'], true)) {
        throw new RuntimeException('Aucun PHV en cours : ouvrez d\'abord le PHV de votre cliente.');
    }
    if (!$pro && $op !== 'retirer') {
        redirect($pageRetour, $params);
    }
    switch ($op) {
        case 'preparer':
            $_SESSION['ba_notes'][$phv['consultation_id']] = mb_substr((string)getPost('notes'), 0, 6000);
            $_SESSION['ba_prep'] = baPreparer($db, $userId, $phv, (string)getPost('notes'), getPost('avec_ia') === '1');
            $_SESSION['ba_ouvrir'] = 'assistant';
            break;

        case 'envoyer':
            $prop = $_SESSION['ba_prep'] ?? null;
            if (!$prop || (int)$prop['consultation_id'] !== $phv['consultation_id']) {
                throw new RuntimeException('Proposition expirée : relancez-la.');
            }
            $n = baEnvoyerLignes($db, $userId, $phv, $prop, array_map('intval', (array)($_POST['lignes'] ?? [])));
            unset($_SESSION['ba_prep']);
            flashSet('success', $n . ' ligne' . ($n > 1 ? 's' : '') . ' ajoutée' . ($n > 1 ? 's' : '') . ' au PHV de ' . rtrim(brNomCliente($phv), '.') . '.');
            $_SESSION['ba_ouvrir'] = 'tiroir';
            break;

        case 'effacer':
            unset($_SESSION['ba_prep']);
            $_SESSION['ba_ouvrir'] = 'assistant';
            break;

        case 'question':
            $_SESSION['ba_rep'] = baQuestion($db, $userId, (string)getPost('question'), $phv);
            $_SESSION['ba_ouvrir'] = 'question';
            break;

        case 'effacer_q':
            unset($_SESSION['ba_rep']);
            $_SESSION['ba_ouvrir'] = 'question';
            break;

        case 'simple':
            $_SESSION['ba_simple'] = baLangageSimple($db, $userId, $phv);
            $_SESSION['ba_ouvrir'] = 'tiroir';
            break;

        case 'appliquer':
            $s = $_SESSION['ba_simple'] ?? null;
            if (!$s || (int)$s['consultation_id'] !== $phv['consultation_id']) {
                throw new RuntimeException('Réécriture expirée : relancez-la.');
            }
            $n = baAppliquerSimple($db, $userId, $phv, $s['items']);
            unset($_SESSION['ba_simple']);
            flashSet('success', $n . ' conseil' . ($n > 1 ? 's' : '') . ' réécrit' . ($n > 1 ? 's' : '') . ' pour la cliente.');
            $_SESSION['ba_ouvrir'] = 'tiroir';
            break;

        case 'garder':
            unset($_SESSION['ba_simple']);
            $_SESSION['ba_ouvrir'] = 'tiroir';
            break;

        case 'retirer':
            baRetirer($db, $userId, $phv, (string)getPost('sec'), trim((string)getPost('texte')), (int)getPost('produit_id'));
            unset($_SESSION['ba_simple']);
            $_SESSION['ba_ouvrir'] = 'tiroir';
            break;
    }
} catch (RuntimeException $e) {
    flashSet('error', $e->getMessage());
    if (in_array($op, ['simple', 'appliquer', 'retirer'], true)) {
        $_SESSION['ba_ouvrir'] = 'tiroir';
    } elseif ($op !== '') {
        $_SESSION['ba_ouvrir'] = $op === 'question' ? 'question' : 'assistant';
    }
}
redirect($pageRetour, $params);
