<?php
require_once __DIR__ . '/../data/consultation-beta.php';
$db = getDB();
$userId = currentUserId();
$betaIds = consultBetaIds($db, $userId);

// Stats
$totalClients = $db->prepare('SELECT COUNT(*) FROM clients WHERE user_id = ? AND archive_at IS NULL');
$totalClients->execute([$userId]);
$nbClients = $totalClients->fetchColumn();

$totalConsultations = $db->prepare('SELECT COUNT(*) FROM consultations WHERE user_id = ?');
$totalConsultations->execute([$userId]);
$nbConsultations = $totalConsultations->fetchColumn();

$enCours = $db->prepare("SELECT COUNT(*) FROM consultations WHERE user_id = ? AND statut != 'terminee'");
$enCours->execute([$userId]);
$nbEnCours = $enCours->fetchColumn();

$terminees = $db->prepare("SELECT COUNT(*) FROM consultations WHERE user_id = ? AND statut = 'terminee'");
$terminees->execute([$userId]);
$nbTerminees = $terminees->fetchColumn();

// Dernières consultations avec détection V2 (trame_version OU présence v2_step%)
try {
    $recentConsult = $db->prepare("
        SELECT c.*, cl.nom AS client_nom, cl.prenom AS client_prenom,
            CASE WHEN c.trame_version = 'v2'
                 OR EXISTS (SELECT 1 FROM consultation_reponses r WHERE r.consultation_id = c.id AND r.section LIKE 'v2_step%')
            THEN 'v2' ELSE 'v1' END AS resolved_trame
        FROM consultations c
        JOIN clients cl ON c.client_id = cl.id
        WHERE c.user_id = ?
        ORDER BY c.updated_at DESC
        LIMIT 5
    ");
    $recentConsult->execute([$userId]);
    $dernieres = $recentConsult->fetchAll();
} catch (PDOException $e) {
    $fallback = $db->prepare("SELECT c.*, cl.nom AS client_nom, cl.prenom AS client_prenom, 'v1' AS resolved_trame FROM consultations c JOIN clients cl ON c.client_id = cl.id WHERE c.user_id = ? ORDER BY c.updated_at DESC LIMIT 5");
    $fallback->execute([$userId]);
    $dernieres = $fallback->fetchAll();
}

require_once __DIR__ . '/../data/demarrage.php';
$etapesConfig = demarrageEtapes($db, $userId);
$resteConfig = array_column(array_filter($etapesConfig, fn($e) => !$e['fait'] && !$e['facultatif']), 'titre');

require_once __DIR__ . '/../data/formules.php';
$premiersPas = [
    ['done' => !$resteConfig, 'titre' => 'Configurer votre cabinet', 'texte' => $resteConfig ? 'Il reste : ' . mb_strtolower(implode(', ', $resteConfig)) . '. Quelques minutes, étape par étape.' : 'Cabinet, séances et règlement sont prêts.', 'lien' => url('demarrage'), 'bouton' => 'Continuer'],
    ['done' => $nbClients > 0, 'titre' => 'Ajouter votre premier client', 'texte' => "Sa fiche regroupe ensuite toutes ses consultations, mesures et factures.", 'lien' => url('client-new'), 'bouton' => 'Nouveau client'],
    ['done' => $nbConsultations > 0, 'titre' => 'Démarrer une séance', 'texte' => "Prenez vos notes pendant l'échange" . (formuleAuMoins($userId, 'pro') ? " (à la main ou avec l'aide de l'IA)" : '') . ", et retenez les fiches utiles.", 'lien' => url('consultation-new'), 'bouton' => 'Nouvelle séance'],
    ['done' => $nbTerminees > 0, 'titre' => 'Rédiger et partager le PHV', 'texte' => "Cliquez sur « Rédiger le PHV » : le programme d'hygiène vitale est préparé à partir de vos notes. Relisez-le, puis « Valider et partager » pour l'envoyer à votre client.", 'lien' => null, 'bouton' => null],
];
require_once __DIR__ . '/../data/formules.php';
if (formuleAuMoins($userId, 'pro')) { // page publique et réservation : Pro et Premium
    require_once __DIR__ . '/../data/reservation.php';
    try {
        $resaPrete = resaOuverte($db, (int)$userId);
    } catch (PDOException $e) {
        $resaPrete = false; // tables créées à la prochaine mise à niveau
    }
    array_splice($premiersPas, 1, 0, [['done' => $resaPrete, 'titre' => 'Ouvrir la réservation en ligne', 'texte' => 'Facultatif : indiquez vos horaires, vos clients choisissent leur créneau sur votre page publique.', 'lien' => url('reservation'), 'bouton' => 'Régler mes horaires']]);
}
$afficherPremiersPas = (int) $nbTerminees === 0;

// Derniers clients
$recentClients = $db->prepare("SELECT * FROM clients WHERE user_id = ? AND archive_at IS NULL ORDER BY created_at DESC LIMIT 5");
$recentClients->execute([$userId]);
$dernClients = $recentClients->fetchAll();

$aVenir = consultBetaAVenir($db, (int)$userId);

// La journée, « À faire » et chiffres clés (data/tableau.php)
require_once __DIR__ . '/../data/tableau.php';
require_once __DIR__ . '/../data/formules.php';
$jour = tdbAujourdhui($db, (int)$userId, isAdmin() || formuleAuMoins((int)$userId, 'pro'));
$taches = tdbTaches($db, (int)$userId);
$chiffres = tdbChiffres($db, (int)$userId, count(array_filter($taches, fn($t) => $t['t'] === 'phv')));
$joursFr = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
$moisFr = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
$dateFr = ucfirst($joursFr[(int)date('w')]) . ' ' . (int)date('j') . ' ' . $moisFr[(int)date('n') - 1];
$prenomPrat = trim((string)($_SESSION['user_prenom'] ?? '')) ?: trim(currentUserName());
$nbJour = count($jour);
$nbTaches = count($taches);
// Frise de la journée : de 8 h à 19 h au moins, élargie aux rendez-vous plus tôt ou plus tard
$min = fn(string $h) => (int)substr($h, 0, 2) * 60 + (int)substr($h, 3, 2);
$friseDebut = 8 * 60;
$friseFin = 19 * 60;
foreach ($jour as $r) {
    $friseDebut = min($friseDebut, intdiv($min($r['debut']), 60) * 60);
    $friseFin = max($friseFin, (intdiv($min($r['fin'] ?: $r['debut']), 60) + 1) * 60);
}
$pos = fn(string $h) => round(100 * ($min($h) - $friseDebut) / ($friseFin - $friseDebut), 2);
$jsonTdb = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<div class="page-header tdb-tete">
    <div>
        <h1>Bonjour <?= e($prenomPrat) ?></h1>
        <p class="subtitle"><?= e($dateFr) ?> · <?= $nbJour ? $nbJour . ' rendez-vous aujourd\'hui' : 'aucun rendez-vous aujourd\'hui' ?> · <span id="tdbResume"><?= $nbTaches ? $nbTaches . ' chose' . ($nbTaches > 1 ? 's' : '') . ' à traiter' : ($resteConfig ? 'configuration à terminer' : 'tout est à jour') ?></span></p>
    </div>
    <div class="tdb-actions">
    <div class="tdb-cherche" id="tdbCherche">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.6" y2="16.6"/></svg>
        <input type="search" id="tdbQ" placeholder="Client, fiche, produit, modèle de PHV…" autocomplete="off" aria-label="Recherche rapide (touche /)" aria-controls="tdbRes">
        <kbd title="Touche / pour chercher">/</kbd>
        <div class="tdb-res" id="tdbRes" role="listbox" hidden></div>
    </div>
    <a href="<?= url('client-new') ?>" class="btn btn-primary">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="16" height="16"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
        Nouveau client
    </a>
    </div>
</div>

<div class="page-body animate-in">
    <?php
    require_once __DIR__ . '/../data/ia.php';
    if (empty($lectureSeule) && !isAdmin() && iaAccesBrouillon($userId) && iaCreditsMois($userId) > 0):
        require_once __DIR__ . '/../data/ia-credits.php';
        $dbS = iaSolde($db, $userId); $dbQuota = $dbS['mois']; $dbUtil = $dbS['utilises']; $dbReste = (int)$dbS['reste_mois']; $dbCredits = $dbS['achetes'];
        $dbBas = $dbReste <= max(10, (int)round($dbQuota * 0.15));
        $dbCouleur = $dbReste <= 0 ? '#c0392b' : ($dbBas ? '#c4704b' : 'var(--sage-500, #6b8f5e)');
    ?>
    <div class="card mb-3">
        <div class="card-body" style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap">
            <div style="flex:1;min-width:220px">
                <strong>Crédits IA : <?= (int)$dbReste ?> sur <?= (int)$dbQuota ?> restants ce mois-ci</strong>
                <div style="height:10px;background:#eef1ec;border-radius:999px;margin:.5rem 0 .3rem;overflow:hidden" role="progressbar" aria-label="Crédits IA utilisés ce mois-ci" aria-valuemin="0" aria-valuemax="<?= (int)$dbQuota ?>" aria-valuenow="<?= (int)$dbUtil ?>">
                    <div style="height:100%;width:<?= min(100, (int)round(100 * $dbUtil / $dbQuota)) ?>%;background:<?= $dbCouleur ?>"></div>
                </div>
                <p class="text-sm text-muted" style="margin:0"><?= $dbReste > 0 ? '' : ($dbCredits > 0 ? 'Crédits du mois utilisés : vos crédits achetés prennent le relais. ' : 'Crédits du mois utilisés : vos séances continuent sans IA. ') ?>Les crédits de votre formule repartent le 1er du mois.<?= $dbCredits > 0 ? ' Crédits achetés disponibles : <strong>' . (int)$dbCredits . '</strong>.' : '' ?></p>
            </div>
            <?php if ($dbBas): ?><div class="d-flex gap-1" style="flex-wrap:wrap">
                <?php if (iaCreditsDispo()): ?><a href="<?= url('abonnement') ?>#ia-credits" class="btn btn-primary btn-sm">Ajouter des crédits</a><?php endif; ?>
                <?php if (formuleDe($userId) === 'pro'): ?><a href="<?= url('abonnement') ?>" class="btn btn-outline btn-sm">Passer en Premium (<?= (int)iaConfig()['credits_mois'] ?> crédits)</a><?php endif; ?>
            </div><?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php
    // Dernière semaine d'essai : la fin ne doit pas être une surprise
    $subTdb = isAdmin() ? null : getSubscription($userId);
    $finEssai = !$subTdb || $subTdb['statut'] !== 'essai' ? null : (($subTdb['stripe_statut'] ?? '') === 'trialing' ? $subTdb['prochain_prelevement'] : $subTdb['date_fin']);
    if ($finEssai && strtotime($finEssai) <= strtotime('+7 days')): ?>
    <div class="alert alert-warning mb-3"><span>Votre essai se termine le <strong><?= formatDate($finEssai) ?></strong>. <a href="<?= url('abonnement') ?>">Voir mon abonnement</a></span></div>
    <?php endif; ?>
    <?php if ($afficherPremiersPas): ?>
    <div class="card mb-3">
        <div class="card-header">
            <h3>Premiers pas</h3>
            <span class="text-sm text-muted"><?= count(array_filter($premiersPas, fn($p) => $p['done'])) ?> / <?= count($premiersPas) ?> étapes</span>
        </div>
        <div class="card-body">
            <p class="text-muted mb-2">Le parcours type : <strong>client → séance (vos notes) → Rédiger le PHV → Valider et partager</strong>. Ce guide disparaît dès votre premier PHV finalisé.</p>
            <ol style="list-style:none;padding:0;margin:0;display:flex;flex-direction:column;gap:.8rem;">
                <?php foreach ($premiersPas as $i => $etape): ?>
                <li style="display:flex;gap:.8rem;align-items:flex-start;">
                    <span style="flex:0 0 28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:.85rem;<?= $etape['done'] ? 'background:var(--sage-500, #6b8f5e);color:#fff;' : 'background:var(--cream-100, #f3efe6);color:var(--text-muted, #777);' ?>">
                        <?= $etape['done'] ? '✓' : $i + 1 ?>
                    </span>
                    <div style="flex:1;min-width:0;">
                        <strong><?= e($etape['titre']) ?></strong>
                        <p class="text-sm text-muted" style="margin:.15rem 0 0;"><?= e($etape['texte']) ?></p>
                    </div>
                    <?php if (!$etape['done'] && $etape['lien']): ?>
                        <a href="<?= $etape['lien'] ?>" class="btn btn-outline btn-sm"><?= e($etape['bouton']) ?></a>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
    <?php endif; ?>

    <div class="tdb-grille">
        <!-- Aujourd'hui -->
        <section class="card tdb-jour" aria-labelledby="tdbJourT">
            <div class="card-header"><h3 id="tdbJourT">Aujourd'hui</h3><a class="text-sm" href="<?= url('agenda') ?>">Agenda →</a></div>
            <div class="card-body">
                <?php if (!$jour): ?>
                    <p class="tdb-vide">Aucun rendez-vous aujourd'hui. <a href="<?= url('agenda') ?>">Ouvrir l'agenda</a></p>
                <?php else: ?>
                <div class="tdb-frise" aria-hidden="true" data-debut="<?= $friseDebut ?>" data-fin="<?= $friseFin ?>">
                    <div class="tdb-heures"><?php for ($h = $friseDebut / 60; $h <= $friseFin / 60; $h += 2): ?><span style="left:<?= round(100 * ($h * 60 - $friseDebut) / ($friseFin - $friseDebut), 2) ?>%"><?= (int)$h ?>h</span><?php endfor; ?></div>
                    <div class="tdb-piste">
                        <?php foreach ($jour as $r): $l = $pos($r['debut']); $w = max(2, $pos($r['fin'] ?: $r['debut']) - $l); ?>
                            <i class="tdb-bloc<?= $r['fini'] ? ' fini' : '' ?><?= $r['visio'] ? ' visio' : '' ?>" data-rdv="<?= $r['id'] ?>" style="left:<?= $l ?>%;width:<?= $w ?>%" title="<?= e($r['heure'] . ' · ' . $r['nom']) ?>"></i>
                        <?php endforeach; ?>
                        <b class="tdb-maintenant" id="tdbNow" hidden></b>
                    </div>
                </div>
                <ul class="tdb-rdvs">
                    <?php foreach ($jour as $r): ?>
                    <li class="<?= $r['fini'] ? 'fini' : '' ?>" data-rdv="<?= $r['id'] ?>" data-debut="<?= e($r['debut']) ?>" data-fin="<?= e($r['fin']) ?>">
                        <time><?= e($r['heure']) ?></time>
                        <div>
                            <?php if ($r['fiche']): ?><a href="<?= e($r['fiche']['url']) ?>" class="tdb-client" data-fiche="<?= e(json_encode($r['fiche'], $jsonTdb)) ?>"><?= e($r['nom']) ?></a><?php else: ?><strong><?= e($r['nom']) ?></strong><?php endif; ?>
                            <small><?= e($r['details']) ?></small>
                        </div>
                        <span class="tdb-etat"><?php if ($r['fini']): ?><span class="tdb-ok">Séance faite</span><?php else: ?><span class="tdb-compte"></span><?= $r['etat'] !== '' ? '<span class="text-muted">' . e($r['etat']) . '</span>' : '' ?><?php endif; ?></span>
                        <?php $a = $r['action']; if (isset($a['post'])): ?>
                            <form method="POST" action="<?= url('agenda') ?>" class="tdb-act"><?php foreach ($a['post'] as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e((string)$v) ?>"><?php endforeach; ?><button class="btn btn-outline btn-sm"><?= e($a['libelle']) ?></button></form>
                        <?php else: ?>
                            <a class="btn btn-outline btn-sm tdb-act" href="<?= e($a['url']) ?>"><?= e($a['libelle']) ?></a>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <?php if ($prochains = tdbProchains($db, (int)$userId)): ?>
                <h4 class="tdb-suite">Les jours suivants</h4>
                <ul class="tdb-prochains">
                    <?php foreach ($prochains as $r): ?>
                    <li><a href="<?= url('agenda', ['date' => $r['date'], 'vue' => 'jour']) ?>"><b><?= e($r['quand']) ?></b> <span><?= e($r['nom']) ?></span> <small><?= e($r['quoi']) ?></small></a></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </section>

        <!-- À faire -->
        <section class="card tdb-faire" aria-labelledby="tdbFaireT">
            <div class="card-header"><h3 id="tdbFaireT">À faire <span class="tdb-nb<?= $nbTaches ? '' : ' zero' ?>" id="tdbNb"><?= $nbTaches ?></span></h3>
                <?php $parType = array_count_values(array_column($taches, 't')); if ($nbTaches): ?>
                <div class="tdb-filtres" role="group" aria-label="Filtrer">
                    <button type="button" class="on" aria-pressed="true" data-f="tout">Tout</button>
                    <?php foreach (['rdv' => 'Demandes', 'phv' => 'PHV', 'suivi' => 'Suivis', 'fact' => 'Factures'] as $k => $lib): if (!empty($parType[$k])): ?><button type="button" aria-pressed="false" data-f="<?= $k ?>"><?= $lib ?></button><?php endif; endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <ul class="tdb-taches" id="tdbTaches">
                    <?php foreach ($taches as $t): ?>
                    <li data-t="<?= e($t['t']) ?>">
                        <span class="tdb-ic" aria-hidden="true"><?= $t['ic'] ?></span>
                        <div><b><?= e($t['titre']) ?></b><small><?= e($t['detail']) ?></small></div>
                        <div class="tdb-b">
                            <?php foreach ($t['actions'] as $a): $cls = 'btn btn-sm ' . (!empty($a['principal']) ? 'btn-primary' : 'btn-outline'); ?>
                                <?php if (isset($a['api'])): ?>
                                    <button type="button" class="<?= $cls ?>" data-api="<?= e(json_encode($a['api'], $jsonTdb)) ?>" data-annuler="<?= e(json_encode($a['annuler'] ?? null, $jsonTdb)) ?>" data-fait="<?= e($a['fait'] ?? 'Fait.') ?>"><?= e($a['libelle']) ?></button>
                                <?php else: ?>
                                    <a class="<?= $cls ?>" href="<?= e($a['url'] ?? $a['mailto']) ?>"><?= e($a['libelle']) ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <p class="tdb-vide tdb-ajour" id="tdbVide"<?= $nbTaches ? ' hidden' : '' ?>><?= $resteConfig ? 'Rien à traiter. Il reste à configurer : ' . e(mb_strtolower(implode(', ', $resteConfig))) . '. <a href="' . url('demarrage') . '">Terminer</a>' : '🌿 Tout est à jour. Belle journée !' ?></p>
            </div>
        </section>
    </div>

    <!-- Chiffres clés -->
    <div class="stats-grid">
        <a class="stat-card tdb-stat" href="<?= url('clients') ?>">
            <div class="stat-icon green"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg></div>
            <div class="stat-info"><h3><?= $chiffres['clients'] ?></h3><p>Clients</p></div>
        </a>
        <a class="stat-card tdb-stat" href="<?= url('consultations') ?>">
            <div class="stat-icon terra"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></div>
            <div class="stat-info"><h3><?= $chiffres['semaine'] ?></h3><p>Séance<?= $chiffres['semaine'] > 1 ? 's' : '' ?> cette semaine</p></div>
        </a>
        <a class="stat-card tdb-stat" href="#tdbTaches" data-filtre="phv">
            <div class="stat-icon gold"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
            <div class="stat-info"><h3><?= $chiffres['attente'] ?></h3><p>PHV en attente</p></div>
        </a>
        <a class="stat-card tdb-stat" href="<?= url('consultations') ?>">
            <div class="stat-icon brun"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="20 6 9 17 4 12"/></svg></div>
            <div class="stat-info"><h3><?= $chiffres['envoyes'] ?></h3><p>PHV envoyé<?= $chiffres['envoyes'] > 1 ? 's' : '' ?></p></div>
        </a>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
        <!-- Dernières consultations -->
        <div class="card">
            <div class="card-header">
                <h3>Consultations récentes</h3>
            </div>
            <div class="card-body" style="padding: 0; overflow-x: auto;">
                <?php if (empty($dernieres)): ?>
                    <div class="empty-state" style="padding: 2rem;">
                        <p>Aucune consultation pour le moment.</p>
                        <a href="<?= url('clients') ?>" class="btn btn-outline btn-sm">Voir les clients</a>
                    </div>
                <?php else: ?>
                    <style>.dash-recentes th,.dash-recentes td{word-break:normal;overflow-wrap:normal;padding-left:.7rem;padding-right:.7rem}</style>
                    <table class="table dash-recentes">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Motif</th>
                                <th>Statut</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dernieres as $c): ?>
                            <?php
                            $stepPage = 'consultation-step' . $c['current_step'];
                            [$statusLabel, $statusBadge, $statusBouton] = consultStatut((string)$c['statut'], $aVenir[(int)$c['id']] ?? false);
                            ?>
                            <tr>
                                <td><strong><?= e($c['client_prenom'] . ' ' . $c['client_nom']) ?></strong></td>
                                <td class="text-sm text-muted"><?= e(mb_strimwidth($c['motif'], 0, 40, '...')) ?></td>
                                <td><span class="badge <?= $statusBadge ?>"><?= $statusLabel ?></span></td>
                                <td style="display:flex;gap:.3rem;">
                                    <?php
                                    $isV2 = ($c['resolved_trame'] ?? 'v1') === 'v2';
                                    if ($isV2) {
                                        if ($c['statut'] === 'phv' || $c['statut'] === 'terminee') {
                                            $continueUrl = url('consultation-step6', ['id' => $c['id']]);
                                        } else {
                                            $continueUrl = url('consultation-v2', ['id' => $c['id'], 'step' => max(1, min(15, (int)$c['current_step']))]);
                                        }
                                    } else {
                                        $continueUrl = url($stepPage, ['id' => $c['id']]);
                                    }
                                    if (isset($betaIds[(int)$c['id']])) {
                                        $continueUrl = url(in_array($c['statut'], ['terminee', 'phv'], true) ? 'phv-beta' : 'consultation-beta', ['id' => $c['id']]);
                                    }
                                    ?>
                                    <a href="<?= $continueUrl ?>" class="btn btn-outline btn-sm"><?= $statusBouton ?></a>
                                    <form method="POST" action="<?= url('dashboard') ?>" style="display:inline;" onsubmit="return confirm('Supprimer cette consultation ?');">
                                        <input type="hidden" name="action" value="consultation-delete">
                                        <input type="hidden" name="consultation_id" value="<?= $c['id'] ?>">
                                        <input type="hidden" name="return_to" value="dashboard">
                                        <button type="submit" class="btn btn-sm" style="background:#fee;color:#a83a20;border:1px solid #f5c5b8;" title="Supprimer">🗑</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <!-- Derniers clients -->
        <div class="card">
            <div class="card-header">
                <h3>Derniers clients</h3>
                <a href="<?= url('client-new') ?>" class="btn btn-outline btn-sm">Ajouter</a>
            </div>
            <div class="card-body" style="padding: 0;">
                <?php if (empty($dernClients)): ?>
                    <div class="empty-state" style="padding: 2rem;">
                        <p>Aucun client enregistré.</p>
                        <a href="<?= url('client-new') ?>" class="btn btn-primary btn-sm">Ajouter un client</a>
                    </div>
                <?php else: ?>
                    <table class="table dash-recentes">
                        <thead>
                            <tr>
                                <th>Nom</th>
                                <th>Profession</th>
                                <th>Ajouté</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dernClients as $cl): ?>
                            <tr>
                                <td><strong><?= e($cl['prenom'] . ' ' . $cl['nom']) ?></strong></td>
                                <td class="text-sm text-muted"><?= e($cl['profession'] ?: '-') ?></td>
                                <td class="text-sm text-muted"><?= timeAgo($cl['created_at']) ?></td>
                                <td>
                                    <a href="<?= url('client-view', ['id' => $cl['id']]) ?>" class="btn btn-outline btn-sm">Voir</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<div class="tdb-pop" id="tdbPop" hidden></div>
<div class="tdb-toast" id="tdbToast" role="status" aria-live="polite" hidden></div>
<style>
.tdb-tete{align-items:flex-start;gap:1rem;flex-wrap:wrap}
.tdb-actions{display:flex;gap:.7rem;align-items:center;flex-wrap:wrap}
.tdb-cherche{position:relative;display:flex;align-items:center;gap:.5rem;background:#fff;border:1px solid var(--brun-200);border-radius:12px;padding:.1rem .6rem;width:360px;max-width:100%;color:var(--brun-500);box-shadow:var(--shadow-sm)}
.tdb-cherche:focus-within{border-color:var(--brun-400);box-shadow:0 0 0 3px rgba(165,126,87,.15)}
.tdb-cherche input{border:0;outline:0;flex:1;min-width:0;font:inherit;padding:.6rem 0;background:none}
.tdb-cherche kbd{font:600 .75rem system-ui;border:1px solid var(--brun-200);border-bottom-width:2px;border-radius:5px;padding:.05rem .4rem;color:var(--brun-500)}
.tdb-res{position:absolute;top:calc(100% + 6px);left:0;right:0;background:#fff;border:1px solid var(--brun-100);border-radius:12px;box-shadow:0 14px 40px rgba(60,40,20,.15);z-index:60;padding:.4rem;max-height:420px;overflow:auto;color:var(--text-primary,#222)}
.tdb-res[hidden]{display:none}
.tdb-res h4{font:600 .7rem system-ui;text-transform:uppercase;letter-spacing:.08em;color:var(--brun-500);margin:.5rem .5rem .2rem}
.tdb-res a{display:flex;gap:.6rem;align-items:center;padding:.5rem;border-radius:8px;color:inherit;text-decoration:none}
.tdb-res a small{color:var(--text-muted);margin-left:auto;font-size:.78rem;text-align:right}
.tdb-res a.sel,.tdb-res a:hover{background:var(--brun-50)}
.tdb-res mark{background:#fbe7c6;border-radius:3px;padding:0 1px;color:inherit}
.tdb-res p{margin:.6rem;color:var(--text-muted);font-size:.9rem}
.tdb-grille{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);gap:1.5rem;margin-bottom:1.5rem}
@media(max-width:1100px){.tdb-grille{grid-template-columns:1fr}}
.tdb-vide{color:var(--text-muted);margin:0}.tdb-vide a{text-decoration:underline}
.tdb-suite{margin:1.1rem 0 .3rem;font-size:.85rem;color:var(--text-muted);font-weight:600}
.tdb-prochains{list-style:none;margin:0;padding:0}
.tdb-prochains a{display:flex;flex-wrap:wrap;gap:.15rem .6rem;padding:.45rem 0;border-top:1px solid #eee7da;color:inherit;text-decoration:none;font-size:.9rem}
.tdb-prochains a:hover span{text-decoration:underline}
.tdb-prochains small{color:var(--text-muted)}
.tdb-ajour{text-align:center;color:var(--sage-600);font-weight:600;padding:1.5rem 0}
.tdb-frise{margin-bottom:1rem}
.tdb-heures{position:relative;height:1.1rem;font-size:.72rem;color:var(--text-muted);margin-bottom:.2rem}
.tdb-heures span{position:absolute;transform:translateX(-50%)}
.tdb-heures span:first-child{transform:none}.tdb-heures span:last-child{transform:translateX(-100%)}
.tdb-piste{position:relative;height:16px;background:var(--cream-200);border-radius:99px}
.tdb-bloc{position:absolute;top:2px;bottom:2px;border-radius:99px;background:var(--sage-400);min-width:8px}
.tdb-bloc.fini{background:var(--sage-200)}.tdb-bloc.visio{background:var(--brun-400)}.tdb-bloc.proche{background:var(--terra-400)}
.tdb-maintenant{position:absolute;top:-5px;bottom:-5px;width:2px;background:var(--terra-600);border-radius:2px}
.tdb-maintenant::before{content:"";position:absolute;top:-4px;left:-3px;width:8px;height:8px;border-radius:50%;background:var(--terra-600)}
.tdb-rdvs{list-style:none;margin:0;padding:0}
.tdb-rdvs li{display:grid;grid-template-columns:56px minmax(0,1fr) auto;gap:.15rem .8rem;align-items:center;padding:.7rem .6rem;border-radius:10px;border-bottom:1px solid var(--cream-200)}
.tdb-rdvs li:last-child{border-bottom:0}
.tdb-rdvs li.fini{opacity:.65}
.tdb-rdvs li.prochain{background:linear-gradient(90deg,var(--terra-50),#fff);border:1px solid var(--terra-100)}
.tdb-rdvs li.prochain .tdb-act .btn,.tdb-rdvs li.prochain a.tdb-act{background:var(--sage-600);border-color:var(--sage-600);color:#fff}
.tdb-rdvs time{grid-row:1/3;white-space:nowrap;font-weight:700;color:var(--brun-600)}
.tdb-rdvs small{display:block;color:var(--text-muted);font-size:.8rem}
.tdb-rdvs .tdb-etat{grid-column:2;grid-row:2;display:flex;gap:.6rem;flex-wrap:wrap;font-size:.85rem;margin-top:.2rem}
.tdb-rdvs .tdb-etat:empty{display:none}
.tdb-rdvs .tdb-act{grid-column:3;grid-row:1/3;margin:0}
.tdb-client{font-weight:600;color:var(--sage-800);text-decoration:none;border-bottom:1px dashed var(--brun-200)}
.tdb-compte{font-weight:600;color:var(--terra-600);white-space:nowrap}
.tdb-compte:empty{display:none}
.tdb-compte::before{content:"● ";animation:tdbPulse 1.4s infinite}
@keyframes tdbPulse{50%{opacity:.25}}
.tdb-ok{color:var(--sage-600);background:var(--sage-50);border-radius:99px;padding:.15rem .6rem;font-size:.78rem}
.tdb-nb{display:inline-grid;place-items:center;min-width:24px;height:24px;padding:0 6px;border-radius:99px;background:#a8552f;color:#fff;font:700 .78rem system-ui;margin-left:.4rem;vertical-align:2px;transition:transform .2s,background .3s}
.tdb-nb.zero{background:var(--sage-500)}.tdb-nb.bump{transform:scale(1.3)}
.tdb-faire .card-header{flex-wrap:wrap;gap:.6rem}
.tdb-filtres{display:flex;gap:.25rem;background:var(--cream-200);padding:3px;border-radius:9px;overflow-x:auto;max-width:100%}
.tdb-filtres button{border:0;background:none;padding:.3rem .6rem;border-radius:7px;font:600 .78rem system-ui;color:var(--brun-600);cursor:pointer;white-space:nowrap}
.tdb-filtres button.on{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.08)}
.tdb-taches{list-style:none;margin:0;padding:0;max-height:640px;overflow:auto}
.tdb-taches li{display:grid;grid-template-columns:34px minmax(0,1fr);gap:.2rem .7rem;padding:.75rem .4rem;border-bottom:1px solid var(--cream-200);transition:opacity .35s,transform .35s,max-height .35s .2s,padding .35s .2s;max-height:240px;overflow:hidden}
.tdb-taches li.part{opacity:0;transform:translateX(40px);max-height:0;padding-top:0;padding-bottom:0;border-color:transparent}
.tdb-taches li[hidden]{display:none}
.tdb-ic{font-size:1.2rem;width:34px;height:34px;display:grid;place-items:center;background:var(--brun-50);border-radius:10px}
.tdb-taches b{font-weight:600;font-size:.92rem}
.tdb-taches small{display:block;color:var(--text-muted);font-size:.8rem;margin-top:.1rem}
.tdb-b{grid-column:2;display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.4rem}
.tdb-stat{text-decoration:none;color:inherit}
.tdb-stat:hover{transform:translateY(-2px)}
.tdb-pop{position:fixed;z-index:70;width:290px;background:#fff;border:1px solid var(--brun-100);border-radius:12px;box-shadow:0 14px 40px rgba(60,40,20,.18);padding:.9rem 1rem;font-size:.85rem;pointer-events:none}
.tdb-pop[hidden]{display:none}
.tdb-pop h4{margin:0 0 .2rem;font-size:1rem;color:var(--brun-700)}
.tdb-pop p{margin:.25rem 0;color:var(--text-muted)}
.tdb-pop .alerte{color:#a43b2b;background:#fdecea;border-radius:8px;padding:.35rem .5rem;margin-top:.4rem}
.tdb-toast{position:fixed;left:50%;bottom:28px;transform:translateX(-50%);background:var(--sage-900);color:#fff;border-radius:12px;padding:.7rem 1rem;display:flex;gap:1rem;align-items:center;box-shadow:0 10px 30px rgba(0,0,0,.25);z-index:80;font-size:.9rem;max-width:min(560px,calc(100% - 32px))}
.tdb-toast[hidden]{display:none}
.tdb-toast button{background:none;border:0;color:var(--brun-200);font-weight:700;cursor:pointer;white-space:nowrap}
@media(max-width:640px){.tdb-actions{width:100%;flex-direction:column;align-items:stretch}.tdb-cherche{width:auto}.tdb-cherche kbd{display:none}
  .tdb-rdvs li{grid-template-columns:52px minmax(0,1fr)}.tdb-rdvs .tdb-act{grid-column:2;grid-row:3;justify-self:start;margin-top:.4rem}}
@media (prefers-reduced-motion:reduce){.tdb-taches li,.tdb-compte::before{transition:none;animation:none}}
</style>
<script>
(function(){
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
const API=<?= json_encode(url('tableau-api')) ?>;

/* ---- la journée : trait « maintenant », prochain rendez-vous, compte à rebours ---- */
const frise=$('.tdb-frise');
const enMin=h=>{const[a,b]=h.split(':').map(Number);return a*60+b};
function journee(){
  const d=new Date(),now=d.getHours()*60+d.getMinutes();
  if(frise){const deb=+frise.dataset.debut,fin=+frise.dataset.fin,n=$('#tdbNow');n.hidden=now<deb||now>fin;n.style.left=(100*(now-deb)/(fin-deb))+'%'}
  let prochain=null;
  $$('.tdb-rdvs li').forEach(li=>{li.classList.remove('prochain');const c=li.querySelector('.tdb-compte');if(!c)return;c.textContent='';
    if(li.classList.contains('fini'))return;const deb=enMin(li.dataset.debut),fin=li.dataset.fin?enMin(li.dataset.fin):deb+60;
    if(now>=deb&&now<fin){c.textContent='en cours';if(!prochain)prochain=li}
    else if(deb>now&&!prochain){prochain=li;const r=deb-now;c.textContent=r<=120?'dans '+r+' min':''}});
  $$('.tdb-bloc').forEach(b=>b.classList.toggle('proche',!!prochain&&b.dataset.rdv===prochain.dataset.rdv));
  if(prochain)prochain.classList.add('prochain');
}
journee();setInterval(journee,30000);

/* ---- fiche de la cliente au survol ---- */
const pop=$('#tdbPop');
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
$$('.tdb-client').forEach(a=>{
  const montrer=()=>{const f=JSON.parse(a.dataset.fiche),r=a.getBoundingClientRect();
    pop.innerHTML='<h4>'+esc(f.nom)+'</h4>'+(f.infos?'<p>'+esc(f.infos)+'</p>':'')+'<p>'+esc(f.histo)+'</p>'+(f.motif?'<p>'+esc(f.motif)+'</p>':'')+f.alertes.map(x=>'<p class="alerte">⚠ '+esc(x)+'</p>').join('');
    pop.hidden=false;pop.style.left=Math.max(8,Math.min(r.left,innerWidth-300))+'px';const h=pop.offsetHeight;pop.style.top=(r.bottom+8+h>innerHeight?r.top-h-8:r.bottom+8)+'px'};
  a.addEventListener('mouseenter',montrer);a.addEventListener('focus',montrer);
  a.addEventListener('mouseleave',()=>pop.hidden=true);a.addEventListener('blur',()=>pop.hidden=true);
});

/* ---- message en bas, avec « Annuler » ---- */
let tMin;
function toast(msg,annuler){const t=$('#tdbToast');t.innerHTML='<span>'+esc(msg)+'</span>'+(annuler?'<button type="button">Annuler</button>':'');t.hidden=false;
  if(annuler)t.querySelector('button').onclick=()=>{t.hidden=true;annuler()};clearTimeout(tMin);tMin=setTimeout(()=>t.hidden=true,6000)}
async function appel(corps){const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(corps)});
  const d=await r.json().catch(()=>({}));if(!r.ok||!d.ok)throw new Error(d.erreur||"L'action n'a pas pu être enregistrée.");}

/* ---- À faire : traiter sur place ---- */
function compter(){const n=$$('#tdbTaches li:not(.fini)').length,b=$('#tdbNb');b.textContent=n;b.classList.toggle('zero',!n);b.classList.add('bump');setTimeout(()=>b.classList.remove('bump'),200);
  $('#tdbVide').hidden=n>0;const r=$('#tdbResume');if(r)r.textContent=n?n+' chose'+(n>1?'s':'')+' à traiter':<?= json_encode($resteConfig ? 'configuration à terminer' : 'tout est à jour') ?>}
$('#tdbTaches')?.addEventListener('click',async e=>{
  const b=e.target.closest('[data-api]');if(!b)return;const li=b.closest('li');b.disabled=true;
  try{await appel(JSON.parse(b.dataset.api))}catch(err){b.disabled=false;toast(err.message);return}
  li.classList.add('part');setTimeout(()=>{li.classList.add('fini');li.hidden=true;compter()},550);
  const ann=JSON.parse(b.dataset.annuler||'null');
  toast(b.dataset.fait,ann?async()=>{try{await appel(ann)}catch(err){toast(err.message);return}b.disabled=false;li.hidden=false;li.classList.remove('fini');requestAnimationFrame(()=>li.classList.remove('part'));setTimeout(compter,60)}:null);
});
function filtrer(f){$$('.tdb-filtres button').forEach(x=>{x.classList.toggle('on',x.dataset.f===f);x.setAttribute('aria-pressed',x.dataset.f===f)});
  $$('#tdbTaches li').forEach(li=>{if(!li.classList.contains('fini'))li.hidden=!(f==='tout'||li.dataset.t===f)})}
$$('.tdb-filtres button').forEach(b=>b.addEventListener('click',()=>filtrer(b.dataset.f)));
$$('[data-filtre]').forEach(a=>a.addEventListener('click',e=>{e.preventDefault();if($('.tdb-filtres button[data-f="'+a.dataset.filtre+'"]'))filtrer(a.dataset.filtre);$('.tdb-faire').scrollIntoView({behavior:'smooth',block:'start'})}));

/* ---- recherche rapide (touche « / ») ---- */
const q=$('#tdbQ'),res=$('#tdbRes');let sel=0,minut,derniere='';
const norm=s=>s.normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
function surligner(nom,v){const i=norm(nom).indexOf(v);return i<0?esc(nom):esc(nom.slice(0,i))+'<mark>'+esc(nom.slice(i,i+v.length))+'</mark>'+esc(nom.slice(i+v.length))}
async function chercher(){const brut=q.value.trim();if(brut.length<2){res.hidden=true;return}derniere=brut;
  let d;try{const r=await fetch(API+'&q='+encodeURIComponent(brut),{credentials:'same-origin'});d=await r.json()}catch(e){return}
  if(brut!==derniere)return;const l=d.resultats||[];sel=0;
  if(!l.length){res.innerHTML='<p>Rien trouvé pour « '+esc(brut)+' ».</p>';res.hidden=false;return}
  let h='',g='';const v=norm(brut);
  l.forEach((x,i)=>{if(x.g!==g){g=x.g;h+='<h4>'+esc(g)+'</h4>'}h+='<a href="'+esc(x.url)+'" role="option"'+(i===0?' class="sel"':'')+'><span aria-hidden="true">'+x.ic+'</span><span>'+surligner(x.nom,v)+'</span><small>'+esc(x.info)+'</small></a>'});
  res.innerHTML=h;res.hidden=false}
q.addEventListener('input',()=>{clearTimeout(minut);minut=setTimeout(chercher,180)});
q.addEventListener('focus',()=>{if(q.value.trim().length>1)res.hidden=false});
q.addEventListener('keydown',e=>{const l=[...res.querySelectorAll('a')];
  if(e.key==='Escape'){res.hidden=true;q.blur();return}if(!l.length||res.hidden)return;
  if(e.key==='ArrowDown'||e.key==='ArrowUp'){e.preventDefault();sel=(sel+(e.key==='ArrowDown'?1:-1)+l.length)%l.length;l.forEach((a,i)=>a.classList.toggle('sel',i===sel));l[sel].scrollIntoView({block:'nearest'})}
  if(e.key==='Enter'){e.preventDefault();location.href=l[sel].href}});
document.addEventListener('keydown',e=>{if(e.key==='/'&&!e.ctrlKey&&!e.metaKey&&!e.target.closest('input,textarea,select,[contenteditable]')){e.preventDefault();q.focus();q.select()}});
document.addEventListener('click',e=>{if(!e.target.closest('#tdbCherche'))res.hidden=true});
})();
</script>
