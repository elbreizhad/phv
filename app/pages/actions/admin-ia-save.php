<?php
/**
 * Action admin : réglages de l'IA, test de la clé, accès des praticiens.
 * (requireAdmin() est appelé par le routeur avant d'inclure ce fichier.)
 */
require_once __DIR__ . '/../../data/ia.php';

$db = getDB();
$quoi = getPost('quoi');

try {
    if ($quoi === 'reglages') {
        $cfg = iaConfig();
        $nouvelleCle = trim((string)($_POST['cle'] ?? ''));
        if ($nouvelleCle !== '') {
            if (!preg_match('/^sk-ant-[A-Za-z0-9_-]{20,}$/', $nouvelleCle)) {
                flashSet('error', "Cette clé ne ressemble pas à une clé API Anthropic (elle commence par « sk-ant- »). Rien n'a été modifié.");
                redirect('admin-ia');
            }
            $cfg['cle'] = $nouvelleCle;
        }
        $cfg['active'] = getPost('active') === '1';
        $cfg['plafond_brouillons'] = max(0, (int)getPost('plafond_brouillons'));
        $cfg['plafond_questions'] = max(0, (int)getPost('plafond_questions'));
        $taux = (float)str_replace(',', '.', getPost('taux_eur'));
        $cfg['taux_eur'] = ($taux >= 0.1 && $taux <= 5) ? $taux : 0.92;
        foreach (['modele_questions', 'modele_brouillon', 'modele_corrections'] as $k) {
            if (isset(iaModeles()[getPost($k)])) {
                $cfg[$k] = getPost($k);
            }
        }
        iaEnregistrerConfig($cfg);

        if (getPost('tester') === '1') {
            if ($cfg['cle'] === '') {
                flashSet('error', 'Réglages enregistrés, mais aucune clé à tester.');
            } else {
                try {
                    flashSet('success', 'Réglages enregistrés. ' . iaTesterCle($cfg['cle']));
                } catch (RuntimeException $e) {
                    flashSet('error', 'Réglages enregistrés, mais le test a échoué : ' . $e->getMessage());
                }
            }
        } else {
            flashSet('success', 'Réglages de l\'IA enregistrés.');
        }
    } elseif ($quoi === 'supprimer-cle') {
        $cfg = iaConfig();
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
} catch (RuntimeException $e) {
    flashSet('error', $e->getMessage());
} catch (PDOException $e) {
    flashSet('error', "Tables de l'IA absentes : lancez le déploiement (deux fois).");
}
redirect('admin-ia');
