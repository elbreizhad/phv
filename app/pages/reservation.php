<?php
/**
 * Réservation en ligne (Pro et Premium) : interrupteur, horaires, règles,
 * congés, et l'assistant qui prépare le tout. Les séances elles-mêmes se
 * modifient dans Réglages › Séances et tarifs.
 */
require_once __DIR__ . '/../data/reglages.php';
require_once __DIR__ . '/../data/reservation-reglages.php';
require_once __DIR__ . '/../data/site-public.php';
require_once __DIR__ . '/../data/ia.php';
require_once __DIR__ . '/../data/ia-credits.php';

$db = getDB();
$uid = (int)currentUserId();
$rubriques = ['' => 'Réservation en ligne', 'horaires' => 'Horaires', 'regles' => 'Règles', 'conges' => 'Congés', 'assistant' => 'Assistant', 'proposition' => 'Votre proposition'];
$rub = (string)getGet('rub');
$rub = isset($rubriques[$rub]) ? $rub : '';
$erreur = '';
$saisieHoraires = null;
$demande = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $faire = (string)getPost('faire');
    try {
        switch ($faire) {
            case 'actif':
                $actif = getPost('actif') === '1';
                if ($actif && (!resaHoraires($db, $uid) || !resaPrestations($db, $uid))) {
                    throw new RuntimeException('Indiquez d\'abord vos horaires et au moins une séance réservable.');
                }
                resaReglesEnregistrer($db, $uid, ['actif' => $actif ? 1 : 0]);
                redirect('reservation');
                break;
            case 'horaires':
                $saisieHoraires = is_array($_POST['h'] ?? null) ? $_POST['h'] : [];
                $h = resaHorairesLire($saisieHoraires);
                if (!$h && resaReglages($db, $uid)['actif']) {
                    throw new RuntimeException('Gardez au moins une plage, ou fermez d\'abord la réservation en ligne.');
                }
                resaHorairesEnregistrer($db, $uid, $h);
                flashSet('success', 'Horaires enregistrés.');
                redirect('reservation');
                break;
            case 'regles':
                resaReglesEnregistrer($db, $uid, resaReglesLire($_POST));
                flashSet('success', 'Règles enregistrées.');
                redirect('reservation');
                break;
            case 'conge':
                [$d, $f] = [(string)getPost('debut'), (string)getPost('fin') ?: (string)getPost('debut')];
                $ok = static fn(string $x): bool => preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $x, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
                if (!$ok($d) || !$ok($f) || $f < $d) {
                    throw new RuntimeException('Vérifiez les dates : le dernier jour ne peut pas être avant le premier.');
                }
                $db->prepare('INSERT INTO resa_conges (user_id, debut, fin) VALUES (?, ?, ?)')->execute([$uid, $d, $f]);
                $st = $db->prepare("SELECT COUNT(*) FROM rendez_vous WHERE user_id = ? AND date_rdv BETWEEN ? AND ? AND statut IN ('planifie', 'confirme')");
                $st->execute([$uid, $d, $f]);
                $n = (int)$st->fetchColumn();
                flashSet($n ? 'warning' : 'success', $n ? "Congé ajouté. Attention : $n rendez-vous déjà pris pendant cette période. Ils ne sont pas annulés." : 'Congé ajouté : ces jours ne sont plus proposés.');
                redirect('reservation', ['rub' => 'conges']);
                break;
            case 'conge-supprimer':
                $db->prepare('DELETE FROM resa_conges WHERE id = ? AND user_id = ?')->execute([(int)getPost('id'), $uid]);
                redirect('reservation', ['rub' => 'conges']);
                break;
            case 'modele':
                $_SESSION['resa_brouillon'] = resaBrouillonModele($db, $uid, (string)getPost('modele'));
                redirect('reservation', ['rub' => 'proposition']);
                break;
            case 'ia':
                $demande = trim((string)getPost('demande'));
                $_SESSION['resa_brouillon'] = resaBrouillonIa($db, $uid, $demande);
                redirect('reservation', ['rub' => 'proposition']);
                break;
            case 'abandonner':
                unset($_SESSION['resa_brouillon']);
                redirect('reservation');
                break;
            case 'appliquer':
                $b = resaBrouillonSaisi($_POST);
                // Refusé : ce qui a été saisi est rendu, avec les remarques d'origine
                $_SESSION['resa_brouillon'] = ['remarques' => $_SESSION['resa_brouillon']['remarques'] ?? []] + $b;
                $activer = getPost('activer') === '1';
                resaBrouillonAppliquer($db, $uid, $b, $activer);
                unset($_SESSION['resa_brouillon']);
                flashSet('success', $activer ? 'Enregistré : la réservation en ligne est activée.' : 'Enregistré. Activez la réservation quand vous voulez.');
                redirect('reservation');
                break;
        }
    } catch (PDOException $e) {
        error_log('Réservation en ligne : ' . $e->getMessage());
        $erreur = 'Enregistrement impossible pour le moment. Réessayez dans quelques minutes.';
    } catch (RuntimeException $e) {
        $erreur = messageErreur($e);
    }
}

$regles = resaReglages($db, $uid);
$horaires = resaHoraires($db, $uid);
$prestations = resaPrestations($db, $uid);
$toutes = resaPrestations($db, $uid, false);
$pret = $horaires && $prestations;
$iaOk = iaAccesBrouillon($uid);
$b = $_SESSION['resa_brouillon'] ?? null;
if ($rub === 'proposition' && !$b) {
    redirect('reservation', ['rub' => 'assistant']);
}
// Le lieu d'une plage n'a de sens que si l'on reçoit au cabinet ET à distance
$deuxLieux = static function (array $ps) use ($db, $uid): bool {
    $l = array_merge([], ...array_column($ps, 'lieux')) ?: resaLieuxDefaut($db, $uid);
    return in_array('cabinet', $l, true) && array_diff($l, ['cabinet']);
};
$avecLieu = static fn(array $h, array $ps): bool => $deuxLieux($ps) || (bool)array_filter(array_merge([], ...array_values(array_map(static fn($j) => (array)$j, $h))), static fn($p) => ($p['lieu'] ?? 'tous') !== 'tous');
$js = static fn(): string => '<script src="' . APP_URL . '/assets/js/reservation.js?v=' . (@filemtime(__DIR__ . '/../assets/js/reservation.js') ?: 1) . '"></script>';
$form = static fn(string $faire, string $attr = ''): string => '<form method="POST" action="' . e(url('reservation', array_filter(['rub' => (string)getGet('rub')]))) . '" ' . $attr . '><input type="hidden" name="faire" value="' . $faire . '">';
?>
<div class="page-body"><div class="ios">
    <?= $rub === '' ? reglagesRetour() : reglagesLienRetour($rub === 'proposition' ? url('reservation', ['rub' => 'assistant']) : url('reservation'), $rub === 'proposition' ? 'Assistant' : 'Réservation en ligne') ?>
    <h1><?= e($rubriques[$rub]) ?></h1>
    <?php if ($erreur): ?><div class="alert alert-error mb-2" role="alert"><?= e($erreur) ?></div><?php endif; ?>

<?php if ($rub === ''):
    $pp = null;
    try {
        $st = $db->prepare('SELECT slug, publie FROM praticien_pages WHERE user_id = ?');
        $st->execute([$uid]);
        $pp = $st->fetch() ?: null;
    } catch (PDOException $e) {
        // table créée au prochain déploiement
    }
    $enLigne = $pp && (int)$pp['publie'] === 1; ?>
    <?php if (!$pret): ?>
    <div class="ios-groupe rh-accueil">
        <strong>Vos clients choisissent eux-mêmes leur créneau</strong>
        <p>Il faut des séances (durée, tarif, lieu) et vos horaires. L'assistant remplit tout à partir de quelques phrases ; vous relisez et vous validez.</p>
        <a class="btn btn-primary btn-lg" href="<?= url('reservation', ['rub' => 'assistant']) ?>">Commencer avec l'assistant</a>
    </div>
    <?php else: ?>
    <form method="POST" action="<?= url('reservation') ?>" data-inter>
        <input type="hidden" name="faire" value="actif">
        <div class="ios-groupe"><?= reglagesInter('agenda', '#2e7d32', 'Réservation en ligne', 'actif', $regles['actif'] === 1) ?></div>
        <noscript><button type="submit" class="btn btn-secondary btn-sm">Enregistrer</button></noscript>
        <p class="ios-note" role="status">Activée, vos créneaux libres s'affichent sur votre page publique. Désactivée, les visiteurs gardent le formulaire de demande.</p>
    </form>
    <?php if (!$enLigne): ?>
    <div class="alert alert-warning mb-2"><span>Votre page publique n'est pas en ligne : personne ne peut encore réserver. <a href="<?= url('ma-page-publique') ?>">Publier ma page</a></span></div>
    <?php elseif (!siteRdvOuvert()): ?>
    <div class="alert alert-info mb-2"><span>La prise de rendez-vous n'est pas encore ouverte sur naturovisio.fr : vos créneaux s'afficheront dès l'ouverture. Vous les voyez déjà dans l'aperçu de votre page.</span></div>
    <?php endif; ?>
    <?php endif; ?>

    <div class="ios-groupe">
        <?= reglagesLigne('ia', '#c98a1b', $pret ? 'Modifier avec l\'assistant' : 'Assistant', '', url('reservation', ['rub' => 'assistant'])) ?>
    </div>
    <div class="ios-groupe">
        <?= reglagesLigne('seances', '#b8863b', 'Séances réservables', $toutes ? count($prestations) . ' sur ' . count($toutes) : 'À remplir', url('parametres', ['rub' => 'seances']), !$prestations) ?>
        <?= reglagesLigne('agenda', '#b54a3a', 'Horaires', resaHorairesResume($horaires) ?: 'À remplir', url('reservation', ['rub' => 'horaires']), !$horaires) ?>
        <?php $st = $db->prepare('SELECT COUNT(*) FROM resa_conges WHERE user_id = ? AND fin >= ?'); $st->execute([$uid, resaMaintenant()->format('Y-m-d')]); $nc = (int)$st->fetchColumn(); ?>
        <?= reglagesLigne('attente', '#4a7a9b', 'Congés', $nc ? $nc . ' à venir' : 'Aucun', url('reservation', ['rub' => 'conges'])) ?>
        <?= reglagesLigne('guide', '#6b4a9b', 'Règles', $regles['validation'] ? 'Je confirme' : 'Automatique', url('reservation', ['rub' => 'regles'])) ?>
        <?= reglagesLigne('page', '#4a6741', 'Ma page publique', $enLigne ? 'En ligne' : 'Pas en ligne', url('ma-page-publique')) ?>
    </div>

    <?php if ($pret):
        $cap = resaCapacite($prestations, $horaires, $regles); ?>
    <h2>Ce que voient vos clients</h2>
    <div class="ios-groupe">
        <?php foreach ($prestations as $p):
            $prochains = [];
            foreach ($p['lieux'] as $l) {
                foreach (resaCreneaux($db, $uid, $p, $l, resaMaintenant()->format('Y-m-d'), 21) as $d => $hs) {
                    foreach ($hs as $x) {
                        $prochains[$d][$x] = str_replace(':', 'h', $x);
                    }
                }
            }
            ksort($prochains);
            $dits = [];
            foreach (array_slice($prochains, 0, 2, true) as $d => $hs) {
                ksort($hs);
                $dits[] = resaDateFr($d, false) . ' (' . implode(', ', array_slice($hs, 0, 4)) . (count($hs) > 4 ? '…' : '') . ')';
            }
            $nb = $cap[(int)$p['id']]; ?>
        <a class="ios-ligne" href="<?= url('parametres', ['rub' => 'seance', 'id' => $p['id']]) ?>">
            <span class="ios-nom"><?= e($p['nom']) ?>
                <small><?= e(resaDuree((int)$p['duree_minutes']) . ' · ' . resaPrix($p['tarif']) . ' · ' . implode(', ', array_map(fn($l) => mb_strtolower(RESA_LIEUX[$l]), $p['lieux']))) ?></small>
                <small><?= $prochains ? 'Prochains créneaux : ' . e(implode(', ', $dits)) . '<br>' . ($nb ? 'Jusqu\'à ' . $nb . ' par semaine si vous ne faites que celle-ci' : '') : '<b class="ios-alerte">Aucun créneau dans les trois semaines</b>' ?></small></span>
            <i class="ios-fl"></i></a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

<?php elseif ($rub === 'horaires'): ?>
    <?= $form('horaires') ?>
        <?php $h = $saisieHoraires ?? $horaires; ?>
        <?= resaHorairesChamps($h, $avecLieu($h, $prestations)) ?>
        <p class="ios-note">Quand vous acceptez de recevoir. Les rendez-vous déjà dans votre agenda sont retirés tout seuls. « + » ajoute une plage : la pause déjeuner est le trou entre deux plages.</p>
        <div class="ios-groupe"><button type="button" class="ios-ligne ios-action" data-copier hidden>Copier le premier jour ouvert sur lundi à vendredi</button></div>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer</button>
    </form>
    <?= $js() ?>

<?php elseif ($rub === 'regles'): ?>
    <?= $form('regles') ?>
        <?= resaReglesChamps($regles) ?>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Enregistrer</button>
    </form>

<?php elseif ($rub === 'conges'):
    $st = $db->prepare('SELECT * FROM resa_conges WHERE user_id = ? AND fin >= ? ORDER BY debut');
    $st->execute([$uid, resaMaintenant()->format('Y-m-d')]);
    $conges = $st->fetchAll(); ?>
    <?php if ($conges): ?>
    <div class="ios-groupe">
        <?php foreach ($conges as $c): ?>
        <?= $form('conge-supprimer', 'class="ios-ligne"') ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <span class="ios-nom"><?= $c['debut'] === $c['fin'] ? e(ucfirst(resaDateFr($c['debut']))) : 'Du ' . e(resaDateFr($c['debut'])) . ' au ' . e(resaDateFr($c['fin'])) ?></span>
            <button type="submit" class="rh-retirer" aria-label="Retirer ce congé">×</button></form>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?= $form('conge') ?>
        <div class="ios-groupe">
            <?= reglagesChamp('debut', 'Premier jour', $erreur ? (string)getPost('debut') : '', 'required min="' . resaMaintenant()->format('Y-m-d') . '"', 'date') ?>
            <?= reglagesChamp('fin', 'Dernier jour', $erreur ? (string)getPost('fin') : '', 'min="' . resaMaintenant()->format('Y-m-d') . '"', 'date') ?>
        </div>
        <p class="ios-note">Laissez le dernier jour vide pour un seul jour. Aucun créneau n'est proposé sur ces dates, dernier jour compris.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Ajouter ce congé</button>
    </form>

<?php elseif ($rub === 'assistant'): ?>
    <?php if ($iaOk): $cout = iaPrixAction('reservation'); ?>
    <?= $form('ia', 'data-attente') ?>
        <div class="ios-groupe"><label class="ios-ligne ios-champ ios-haut"><span><?= $pret ? 'Que voulez-vous changer ?' : 'Décrivez votre activité comme à un collègue' ?></span>
            <textarea name="demande" rows="6" maxlength="2000" required placeholder="<?= $pret ? 'Ex. : je ferme le mercredi, et j\'ajoute une séance de réflexologie d\'une heure à 65 €.' : 'Ex. : première séance 1 h 30 à 80 €, suivi 45 min à 55 €. Je reçois au cabinet le mardi et le jeudi, en visio le mercredi soir. Il me faut un quart d\'heure entre deux personnes.' ?>"><?= e($demande) ?></textarea></label></div>
        <p class="ios-note">Séances, durées, tarifs, jours, lieux, pauses… Vous pouvez aussi donner un but : « je veux gagner 60 € de l'heure », « trois rendez-vous par jour au plus ». Ne citez aucun client.</p>
        <button type="submit" class="btn btn-primary btn-lg ios-ok">Préparer avec l'IA · <?= $cout ?> crédit<?= $cout > 1 ? 's' : '' ?></button>
        <p class="ios-note" role="status"><?php $dispo = iaSolde($db, $uid)['disponibles']; ?><?= $dispo !== null ? 'Il vous reste ' . (int)$dispo . ' crédits. ' : '' ?>Rien n'est enregistré sans votre accord.</p>
    </form>
    <?php endif; ?>
    <h2><?= $iaOk ? 'Ou partir d\'une semaine toute faite' : 'Partir d\'une semaine toute faite' ?></h2>
    <div class="ios-groupe">
        <?php foreach (resaModeles() as $k => [$nom, $detail]): ?>
        <form method="POST" action="<?= url('reservation', ['rub' => 'assistant']) ?>"><input type="hidden" name="faire" value="modele"><input type="hidden" name="modele" value="<?= $k ?>">
            <button type="submit" class="ios-ligne"><span class="ios-nom"><?= e($nom) ?><small><?= e($detail) ?></small></span><i class="ios-fl"></i></button></form>
        <?php endforeach; ?>
    </div>
    <p class="ios-note">Sans IA et sans crédit : vous ajustez les heures et les séances à l'étape suivante.</p>
    <?= $js() ?>

<?php elseif ($rub === 'proposition'):
    $listeP = $b['prestations'];
    $ligne = static function (string $i, array $p): string {
        $n = static fn(string $c): string => "p[$i][$c]";
        $tarif = is_float($p['tarif']) || is_int($p['tarif']) ? preg_replace('/,00$/', '', number_format((float)$p['tarif'], 2, ',', '')) : (string)$p['tarif'];
        $h = '<div class="ios-groupe rh-seance"><input type="hidden" name="' . $n('id') . '" value="' . (int)$p['id'] . '"><input type="hidden" name="' . $n('description') . '" value="' . e($p['description']) . '">'
            . reglagesChamp($n('nom'), 'Séance', $p['nom'], 'maxlength="255" placeholder="Nom de la séance"')
            . reglagesChamp($n('duree'), 'Durée (min)', (string)$p['duree'], 'min="5" max="480" step="5"', 'number')
            . reglagesChamp($n('pause'), 'Temps après (min)', (string)$p['pause'], 'min="0" max="240" step="5"', 'number')
            . reglagesChamp($n('tarif'), 'Tarif (€)', $tarif, 'inputmode="decimal" maxlength="12" placeholder="À indiquer"')
            . '<div class="ios-ligne rh-lieux" role="group" aria-label="Où"><span class="rh-lib">Où</span><span class="rh-puces">';
        foreach (RESA_LIEUX as $k => $l) {
            $h .= '<label><input type="checkbox" name="' . $n('lieux') . '[]" value="' . $k . '"' . (in_array($k, $p['lieux'], true) ? ' checked' : '') . '> ' . $l . '</label>';
        }
        return $h . '</span></div>' . reglagesListe($n('public'), 'Pour qui', RESA_PUBLICS, $p['public'])
            . '<label class="ios-ligne"><span class="ios-nom">Réservable en ligne</span><input type="checkbox" role="switch" class="ios-inter" name="' . $n('reservable') . '" value="1"' . ($p['reservable'] ? ' checked' : '') . '></label>'
            . ($p['id'] ? '' : '<button type="button" class="ios-ligne ios-action ios-rouge" data-oter>Retirer cette séance</button>') . '</div>';
    }; ?>
    <?php if ($b['remarques']): ?>
    <div class="ios-groupe rh-remarques"><strong>À vérifier</strong><ul><?php foreach ($b['remarques'] as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>
    <form method="POST" action="<?= url('reservation', ['rub' => 'proposition']) ?>" novalidate>
        <input type="hidden" name="faire" value="appliquer">
        <h2>Séances</h2>
        <div id="rhSeances"><?php foreach ($listeP as $i => $p) { echo $ligne((string)$i, $p); } ?></div>
        <template id="rhSeance"><?= $ligne('__s__', ['id' => 0, 'nom' => '', 'description' => '', 'duree' => 60, 'pause' => 15, 'tarif' => '', 'lieux' => resaLieuxDefaut($db, $uid), 'public' => 'tous', 'reservable' => true]) ?></template>
        <div class="ios-groupe"><button type="button" class="ios-ligne ios-action" data-ajout-seance>Ajouter une séance</button></div>
        <p class="ios-note">Le « temps après » (notes, programme à rédiger, aération) est bloqué dans votre agenda sans être montré au client.</p>
        <h2>Horaires</h2>
        <?= resaHorairesChamps($b['horaires'], $avecLieu($b['horaires'], $listeP)) ?>
        <p class="ios-note" id="rhBilan" role="status"></p>
        <details class="rh-regles"><summary>Règles de réservation</summary><?= resaReglesChamps($b['regles'], 'r') ?></details>
        <button type="submit" name="activer" value="1" class="btn btn-primary btn-lg ios-ok">Enregistrer et activer la réservation</button>
        <button type="submit" name="activer" value="0" class="btn btn-secondary btn-lg ios-ok">Enregistrer sans activer</button>
    </form>
    <form method="POST" action="<?= url('reservation') ?>"><input type="hidden" name="faire" value="abandonner">
        <div class="ios-groupe"><button type="submit" class="ios-ligne ios-action ios-rouge">Abandonner cette proposition</button></div></form>
    <?= $js() ?>
<?php endif; ?>
</div></div>
