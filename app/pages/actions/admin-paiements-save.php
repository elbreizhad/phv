<?php
/**
 * Action admin : réglage général des paiements (Stripe).
 * (requireAdmin() est appelé par le routeur avant d'inclure ce fichier.)
 */
require_once __DIR__ . '/../../data/paiements.php';

try {
    $cfg = payConfig();
    $cfg['actif'] = getPost('actif') === '1';
    $cfg['mode'] = getPost('mode') === 'reel' ? 'reel' : 'test';

    $erreurs = [];
    foreach (['test', 'reel'] as $m) {
        foreach (['secrete' => 'cle_secrete_', 'publique' => 'cle_publique_', 'webhook' => 'webhook_'] as $type => $prefixe) {
            $champ = $prefixe . $m;
            $val = trim((string)($_POST[$champ] ?? ''));
            if ($type === 'publique') {
                // champ visible : vide = effacer
                if ($val !== '' && !payFormatCle($val, 'publique', $m)) {
                    $erreurs[] = "La clé publique du mode " . ($m === 'reel' ? 'réel' : 'test') . " doit commencer par pk_" . ($m === 'reel' ? 'live' : 'test') . "_.";
                    continue;
                }
                $cfg[$champ] = $val;
            } elseif ($val !== '') {
                // champs masqués : vide = conserver
                if (!payFormatCle($val, $type, $m)) {
                    $erreurs[] = $type === 'webhook'
                        ? "Le secret du webhook doit commencer par whsec_."
                        : "La clé secrète du mode " . ($m === 'reel' ? 'réel' : 'test') . " doit commencer par sk_" . ($m === 'reel' ? 'live' : 'test') . "_ (ou rk_).";
                    continue;
                }
                $cfg[$champ] = $val;
            }
        }
    }
    if ($erreurs) {
        flashSet('error', implode(' ', $erreurs) . " Rien n'a été modifié.");
        redirect('admin-paiements');
    }

    $cfg['commission_site'] = (float)str_replace(',', '.', getPost('commission_site'));
    $cfg['commission_autres'] = (float)str_replace(',', '.', getPost('commission_autres'));
    $cfg['modes_autorises'] = array_values(array_intersect(array_keys(payModes()), (array)($_POST['modes_autorises'] ?? [])));
    payEnregistrerConfig($cfg);

    if (getPost('tester') === '1') {
        $cle = payCle();
        if ($cle === null) {
            flashSet('error', 'Réglages enregistrés, mais aucune clé secrète pour le mode choisi.');
        } else {
            try {
                flashSet('success', 'Réglages enregistrés. ' . stripeTesterCle($cle));
            } catch (RuntimeException $e) {
                flashSet('error', 'Réglages enregistrés, mais le test a échoué : ' . messageErreur($e));
            }
        }
    } else {
        flashSet('success', 'Réglages des paiements enregistrés.');
    }
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
}
redirect('admin-paiements');
