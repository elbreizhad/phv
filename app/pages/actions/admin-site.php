<?php
/**
 * Actions admin « Site public » : liste d'attente, candidatures, relecteurs, tchat.
 * @var string $action
 */
$db = getDB();
switch ($action) {
    case 'admin-attente-supprimer':
        $db->prepare("DELETE FROM liste_attente WHERE id = ?")->execute([(int) getPost('id')]);
        flashSet('success', 'Adresse supprimée de la liste d\'attente.');
        redirect('admin-site', ['onglet' => 'attente']);
        break;

    case 'admin-attente-prevenue':
        $n = $db->exec("UPDATE liste_attente SET prevenu_at = NOW() WHERE prevenu_at IS NULL");
        flashSet('success', "$n adresse(s) marquée(s) : elles s'effaceront seules dans 3 mois.");
        redirect('admin-site', ['onglet' => 'attente']);
        break;

    case 'admin-candidature-statut':
        $statut = getPost('statut');
        if (in_array($statut, ['nouvelle', 'contactee', 'acceptee', 'refusee'], true)) {
            $db->prepare("UPDATE candidatures_fondateurs SET statut = ? WHERE id = ?")->execute([$statut, (int) getPost('id')]);
            flashSet('success', 'Candidature mise à jour.');
        }
        redirect('admin-site', ['onglet' => 'candidatures']);
        break;

    case 'admin-relecteurs-save':
        require_once __DIR__ . '/../../data/site-public.php';
        $articles = siteArticlesPublic();
        $choix = (array) ($_POST['relecteur'] ?? []);
        $dates = (array) ($_POST['relu_le'] ?? []);
        $valides = $db->query("SELECT user_id FROM praticien_pages")->fetchAll(PDO::FETCH_COLUMN);
        $set = $db->prepare("INSERT INTO article_relecteurs (slug, user_id, relu_le) VALUES (?, ?, ?)
                             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), relu_le = VALUES(relu_le)");
        $del = $db->prepare("DELETE FROM article_relecteurs WHERE slug = ?");
        $n = 0;
        $db->beginTransaction();
        foreach ($choix as $slug => $uid) {
            $slug = (string) $slug;
            if (!isset($articles[$slug])) {
                continue;
            }
            $uid = (int) $uid;
            if ($uid && in_array($uid, array_map('intval', $valides), true)) {
                $d = (string) ($dates[$slug] ?? '');
                $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : date('Y-m-d');
                $set->execute([$slug, $uid, $d]);
                $n++;
            } else {
                $del->execute([$slug]);
            }
        }
        $db->commit();
        flashSet('success', $n ? "$n article(s) avec relecteur." : 'Aucun relecteur associé.');
        redirect('admin-site', ['onglet' => 'relecteurs']);
        break;
    case 'admin-tchat-reglages':
        require_once __DIR__ . '/../../data/site-public.php';
        $dossierSite = siteDossierPublic();
        if (!$dossierSite) {
            flashSet('error', 'Dossier du site public introuvable.');
            redirect('admin-site', ['onglet' => 'tchat']);
        }
        require_once $dossierSite . '/includes/tchat.php';
        $token = trim((string) getPost('telegram_token'));
        $chat = trim((string) getPost('telegram_chat_id'));
        $op = (string) getPost('op');
        $msg = 'Réglages enregistrés.';
        $type = 'success';
        if ($op === 'trouver') {
            $siteW = (defined('SITE_PUBLIC_URL') ? rtrim(SITE_PUBLIC_URL, '/') : 'https://naturovisio.fr') . '/telegram-webhook';
            $trouve = $token !== '' ? telegramTrouverChat($token, $siteW) : ['erreur' => 'Collez d\'abord la clé du bot.'];
            if (isset($trouve['id'])) {
                $chat = $trouve['id'];
                $msg = 'Discussion trouvée' . ($trouve['nom'] !== '' ? ' (' . $trouve['nom'] . ')' : '') . ' : identifiant enregistré. Envoyez un test pour vérifier.';
            } else {
                $msg = 'Aucune discussion trouvée. ' . $trouve['erreur'];
                $type = 'error';
            }
        }
        tchatReglageEcrire($db, 'telegram_token', $token);
        tchatReglageEcrire($db, 'telegram_chat_id', $chat);
        tchatReglageEcrire($db, 'tchat_actif', getPost('tchat_actif') ? '1' : '0');
        foreach (['tchat_appli', 'tchat_ia_site', 'tchat_ia_appli'] as $cle) {
            tchatReglageEcrire($db, $cle, getPost($cle) ? '1' : '0');
        }
        // Réponses depuis Telegram : Telegram appelle le site avec un secret partagé.
        if ($token !== '' && $chat !== '' && $type !== 'error') {
            $secret = (string) ($db->query("SELECT valeur FROM site_reglages WHERE cle = 'telegram_secret'")->fetchColumn() ?: '');
            if ($secret === '') {
                $secret = bin2hex(random_bytes(24));
                tchatReglageEcrire($db, 'telegram_secret', $secret);
            }
            $site = defined('SITE_PUBLIC_URL') ? rtrim(SITE_PUBLIC_URL, '/') : 'https://naturovisio.fr';
            if (!telegramBrancher($token, $site . '/telegram-webhook', $secret) && $type === 'success') {
                $msg .= ' Attention : le branchement des réponses Telegram a échoué (clé du bot ?).';
                $type = 'warning';
            }
            if ($op === 'tester' && $type !== 'error') {
                $ok = telegramEnvoyer($db, '✅ Test NaturoVisio : les questions posées dans la bulle du site arriveront ici.', 0, ['token' => $token, 'chat' => $chat]);
                $msg = $ok ? 'Message de test envoyé : regardez Telegram.' : 'Le test n\'est pas parti : vérifiez la clé et l\'identifiant.';
                $type = $ok ? 'success' : 'error';
            }
        } elseif ($op === 'tester') {
            $msg = 'Renseignez d\'abord la clé du bot et l\'identifiant de discussion.';
            $type = 'error';
        }
        if ($type === 'success' && getPost('tchat_actif') && ($token === '' || $chat === '')) {
            $msg .= ' La bulle du site reste cachée tant que Telegram n\'est pas branché : clé du bot et identifiant de discussion.';
            $type = 'warning';
        }
        flashSet($type, $msg);
        redirect('admin-site', ['onglet' => 'tchat']);
        break;

    case 'admin-tchat-repondre':
        $fil = (string) getPost('fil');
        $texte = trim(mb_substr((string) getPost('texte'), 0, 2000));
        $existe = $db->prepare("SELECT id FROM tchat_fils WHERE id = ?");
        $existe->execute([$fil]);
        if ($texte !== '' && $existe->fetchColumn()) {
            $db->prepare("INSERT INTO tchat_messages (fil_id, de, texte) VALUES (?, 'equipe', ?)")->execute([$fil, $texte]);
            $db->prepare("UPDATE tchat_fils SET maj_at = NOW(), equipe_at = NOW(), lu = 1 WHERE id = ?")->execute([$fil]);
            flashSet('success', 'Réponse envoyée : elle s\'affiche dans la bulle du visiteur.');
        }
        redirect('admin-site', ['onglet' => 'tchat', 'fil' => $fil]);
        break;

    case 'admin-tchat-supprimer':
        $db->prepare("DELETE FROM tchat_fils WHERE id = ?")->execute([(string) getPost('fil')]);
        flashSet('success', 'Discussion supprimée.');
        redirect('admin-site', ['onglet' => 'tchat']);
        break;
}
