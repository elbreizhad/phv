<?php
/**
 * Action admin : réglages des abonnements et de l'inscription des praticiens.
 * (requireAdmin() est appelé par le routeur avant d'inclure ce fichier.)
 */
require_once __DIR__ . '/../../data/abonnements.php';

$quoi = (string)getPost('quoi');
try {
    $cfg = aboConfig(); // chaque rubrique ne modifie que ses propres champs
    $erreurs = [];
    if ($quoi === 'ouverture') {
        $cfg['inscription_ouverte'] = getPost('inscription_ouverte') === '1';
    } elseif ($quoi === 'offre') {
        $cfg['formules'] = array_values(array_intersect(array_keys(formulesListe()), (array)($_POST['formules'] ?? [])));
        $cfg['formule_conseillee'] = (string)getPost('formule_conseillee', 'pro');
        $cfg['periodicites'] = array_values(array_intersect(array_keys(aboPeriodicites()), (array)($_POST['periodicites'] ?? [])));
        $cfg['essai_jours'] = (int)getPost('essai_jours', '0');
        $cfg['carte_a_l_essai'] = getPost('carte_a_l_essai', '1') === '1';
    } elseif ($quoi === 'page') {
        $url = trim((string)getPost('url_conditions'));
        if ($url !== '' && !preg_match('#^https://[^\s<>"]{4,300}$#', $url)) {
            $erreurs[] = 'Le lien des conditions doit commencer par https://.';
        } else {
            $cfg['url_conditions'] = $url;
        }
        $cfg['message_accueil'] = trim((string)getPost('message_accueil'));
    } elseif ($quoi === 'prix') {
        foreach (['test', 'reel'] as $m) {
            $saisis = (array)($_POST['prix_' . $m] ?? []);
            foreach ($cfg['prix_' . $m] as $f => $per) {
                foreach ($per as $p => $_) {
                    $v = trim((string)($saisis[$f][$p] ?? ''));
                    if ($v !== '' && !preg_match('/^price_[A-Za-z0-9]{6,80}$/', $v)) {
                        $erreurs[] = "Prix « $f / $p » (mode $m) : un identifiant price_… est attendu.";
                        continue;
                    }
                    $cfg['prix_' . $m][$f][$p] = $v;
                }
            }
        }
    } elseif ($quoi === 'webhook') {
        foreach (['test', 'reel'] as $m) {
            $wh = trim((string)($_POST['webhook_compte_' . $m] ?? ''));
            if ($wh !== '') {
                if (!payFormatCle($wh, 'webhook', $m)) {
                    $erreurs[] = 'Le secret du webhook doit commencer par whsec_.';
                } else {
                    $cfg['webhook_compte_' . $m] = $wh;
                }
            }
        }
    } else {
        redirect('admin-abonnements');
    }
    if ($erreurs) {
        flashSet('error', implode(' ', $erreurs) . " Rien n'a été modifié.");
        redirect('admin-abonnements', ['rub' => $quoi]);
    }

    // Montants relus chez Stripe (chaque mode avec sa clé) : affichage et contrôle de cohérence
    $avert = [];
    if ($quoi === 'prix') {
        $pay = payConfig();
        $montants = [];
        foreach (['test', 'reel'] as $mode) {
            $cleM = $pay['cle_secrete_' . $mode];
            foreach ($cfg['prix_' . $mode] as $f => $per) {
                foreach ($per as $p => $id) {
                    if ($id === '') {
                        continue;
                    }
                    if ($cleM === '') {
                        continue;
                    }
                    try {
                        $prix = stripeAppel('GET', '/v1/prices/' . rawurlencode($id), [], $cleM);
                        $interv = (string)($prix['recurring']['interval'] ?? '');
                        if (($prix['type'] ?? '') !== 'recurring' || empty($prix['active'])) {
                            $avert[] = "le prix $f / $p (mode $mode) n'est pas un prix récurrent actif";
                        } elseif (($p === 'mensuel' && $interv !== 'month') || ($p === 'annuel' && $interv !== 'year')) {
                            $avert[] = "le prix $f / $p (mode $mode) n'a pas la bonne fréquence (" . ($interv === 'year' ? 'annuel' : 'mensuel') . ')';
                        }
                        $montants[$id] = [(int)($prix['unit_amount'] ?? 0), $interv];
                    } catch (RuntimeException $e) {
                        $avert[] = "prix $f / $p (mode $mode) illisible chez Stripe";
                    }
                }
            }
        }
        $cfg['montants'] = $montants;
    }
    aboEnregistrerConfig($cfg);
    flashSet($avert ? 'warning' : 'success', ($quoi === 'ouverture' ? ($cfg['inscription_ouverte'] ? 'Inscriptions ouvertes.' : 'Inscriptions fermées.') : 'Enregistré.') . ($avert ? ' Attention : ' . implode(' ; ', $avert) . '.' : ''));
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
}
redirect('admin-abonnements');
