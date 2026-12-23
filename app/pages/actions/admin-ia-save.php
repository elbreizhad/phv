<?php
require_once __DIR__ . '/../../data/fiches-import.php';
/**
 * Action admin : réglages de l'IA, test de la clé, accès des praticiens.
 * (requireAdmin() est appelé par le routeur avant d'inclure ce fichier.)
 */
require_once __DIR__ . '/../../data/transcription.php';

$db = getDB();
$quoi = getPost('quoi');

try {
    $cfg = iaConfig(); // chaque rubrique ne modifie que ses propres champs
    $ent = fn($k, $max) => max(0, min($max, (int)getPost($k)));
    if ($quoi === 'active') {
        $cfg['active'] = getPost('active') === '1';
        iaEnregistrerConfig($cfg);
        flashSet('success', $cfg['active'] ? 'IA activée.' : 'IA coupée pour tout le monde.');
    } elseif ($quoi === 'cle') {
        $nouvelleCle = trim((string)($_POST['cle'] ?? ''));
        if ($nouvelleCle !== '') {
            if (!preg_match('/^sk-ant-[A-Za-z0-9_-]{20,}$/', $nouvelleCle)) {
                throw new RuntimeException("Cette clé ne ressemble pas à une clé API Anthropic (elle commence par « sk-ant- »). Rien n'a été modifié.");
            }
            $cfg['cle'] = $nouvelleCle;
            iaEnregistrerConfig($cfg);
        }
        if ($cfg['cle'] === '') {
            throw new RuntimeException('Collez une clé pour la tester.');
        }
        try {
            flashSet('success', 'Clé enregistrée. ' . iaTesterCle($cfg['cle']));
        } catch (RuntimeException $e) {
            throw new RuntimeException('Clé enregistrée, mais le test a échoué : ' . messageErreur($e));
        }
    } elseif ($quoi === 'modeles') {
        foreach (['modele_questions', 'modele_brouillon', 'modele_corrections', 'modele_import', 'modele_import_long'] as $k) {
            if (isset(iaModeles()[getPost($k)])) {
                $cfg[$k] = getPost($k);
            }
        }
        $cfg['import_seuil_pages'] = max(1, $ent('import_seuil_pages', FI_PAGES_MAX));
        iaEnregistrerConfig($cfg);
        flashSet('success', 'Modèles enregistrés.');
    } elseif ($quoi === 'credits') {
        $eur = fn($k) => max(0, min(500, round((float)str_replace(',', '.', (string)getPost($k)), 2)));
        $cfg['credits_mois'] = $ent('credits_mois', 100000);
        $cfg['credits_mois_pro'] = $ent('credits_mois_pro', 100000);
        foreach (['cout_seance', 'cout_biblio_question', 'cout_biblio_phv', 'cout_langage_simple', 'cout_reservation'] as $k) {
            $cfg[$k] = $ent($k, 1000);
        }
        $cfg['import_pages_par_credit'] = max(1, $ent('import_pages_par_credit', 40));
        $cfg['credit_prix_eur'] = $eur('credit_prix_eur');
        $cfg['credit_min_achat'] = max(1, $ent('credit_min_achat', 1000));
        $cfg['credit_pack_credits'] = $ent('credit_pack_credits', 10000);
        $cfg['credit_pack_eur'] = $eur('credit_pack_eur');
        iaEnregistrerConfig($cfg);
        flashSet('success', 'Crédits enregistrés.');
    } elseif ($quoi === 'limites') {
        $cfg['plafond_brouillons'] = max(0, (int)getPost('plafond_brouillons'));
        $cfg['plafond_questions'] = max(0, (int)getPost('plafond_questions'));
        $taux = (float)str_replace(',', '.', (string)getPost('taux_eur'));
        $cfg['taux_eur'] = ($taux >= 0.1 && $taux <= 5) ? $taux : 0.92;
        iaEnregistrerConfig($cfg);
        flashSet('success', 'Limites enregistrées.');
    } elseif ($quoi === 'transcription') {
        $nouvelleCle = trim((string)($_POST['cle_mistral'] ?? ''));
        if ($nouvelleCle !== '') {
            if (!preg_match('/^[A-Za-z0-9_-]{20,100}$/', $nouvelleCle)) {
                throw new RuntimeException("Cette clé ne ressemble pas à une clé API Mistral. Rien n'a été modifié.");
            }
            $cfg['cle_mistral'] = $nouvelleCle;
        }
        $cfg['transcription'] = getPost('transcription') === 'voxtral' ? 'voxtral' : 'navigateur';
        if (isset(voxModeles()[getPost('modele_transcription')])) {
            $cfg['modele_transcription'] = getPost('modele_transcription');
        }
        $cfg['plafond_minutes'] = max(0, (int)getPost('plafond_minutes'));
        iaEnregistrerConfig($cfg);
        if (getPost('tester') === '1') {
            if ($cfg['cle_mistral'] === '') {
                flashSet('error', 'Réglages enregistrés, mais aucune clé Mistral à tester.');
            } else {
                try {
                    flashSet('success', 'Réglages enregistrés. ' . voxTesterCle($cfg['cle_mistral']));
                } catch (RuntimeException $e) {
                    flashSet('error', 'Réglages enregistrés, mais le test a échoué : ' . messageErreur($e));
                }
            }
        } else {
            flashSet('success', 'Réglages de la transcription enregistrés.'
                . ($cfg['transcription'] === 'voxtral' && $cfg['cle_mistral'] === '' ? ' Ajoutez la clé Mistral pour activer Voxtral.' : ''));
        }
    } elseif ($quoi === 'supprimer-cle-mistral') {
        $cfg['cle_mistral'] = '';
        iaEnregistrerConfig($cfg);
        flashSet('success', 'Clé Mistral supprimée : la transcription repasse par le navigateur.');
    } elseif ($quoi === 'supprimer-cle') {
        $cfg['cle'] = '';
        iaEnregistrerConfig($cfg);
        flashSet('success', "Clé API supprimée : l'IA est coupée.");
    } elseif ($quoi === 'acces') {
        $avecIa = array_map('intval', (array)($_POST['ia'] ?? []));
        $st = $db->prepare("UPDATE users SET ia_premium = ? WHERE id = ? AND role <> 'admin'");
        $n = 0;
        foreach (array_map('intval', (array)($_POST['praticiens'] ?? [])) as $id) {
            $st->execute([in_array($id, $avecIa, true) ? 1 : 0, $id]);
            $n++;
        }
        flashSet('success', "Accès à l'IA enregistrés ($n praticien" . ($n > 1 ? 's' : '') . ').');
    }
} catch (PDOException $e) {
    flashSet('error', "Tables de l'IA absentes : lancez le déploiement (deux fois).");
} catch (RuntimeException $e) {
    flashSet('error', messageErreur($e));
    redirect('admin-ia', in_array($quoi, ['cle', 'transcription'], true) ? ['rub' => $quoi] : []); // on reste où il faut corriger
}
redirect('admin-ia');
