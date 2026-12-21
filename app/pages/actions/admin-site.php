<?php
/**
 * Actions admin « Site public » : liste d'attente, candidatures, relecteurs.
 * @var string $action
 */
$db = getDB();
switch ($action) {
    case 'admin-attente-supprimer':
        $db->prepare("DELETE FROM liste_attente WHERE id = ?")->execute([(int) getPost('id')]);
        flashSet('success', 'Adresse supprimée de la liste d\'attente.');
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
}
