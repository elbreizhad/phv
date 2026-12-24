<?php
/**
 * Agenda - Vue calendrier des rendez-vous
 */
$db = getDB();
$userId = currentUserId();
require_once __DIR__ . '/../data/formules.php';
$visioPossible = formuleAuMoins($userId, 'pro'); // visio intégrée : Pro et Premium

$lecture = !empty($lectureSeule); // abonnement terminé : l'agenda se consulte, sans modification

// Rendez-vous à fixer depuis une demande de la page publique
$demandeRdv = null;
if (!$lecture && (int)getGet('demande') > 0) {
    require_once __DIR__ . '/../data/demandes.php';
    $demandeRdv = demandeLire($db, (int)$userId, (int)getGet('demande'));
}

// Paramètres de vue
$vue = getGet('vue', 'semaine'); // jour, semaine, mois
$vue = in_array($vue, ['jour', 'semaine', 'mois'], true) ? $vue : 'semaine';
$dateParam = dateSaisie(getGet('date')) ? getGet('date') : date('Y-m-d');
$dateActuelle = new DateTime($dateParam);

// Calcul des bornes selon la vue
switch ($vue) {
    case 'jour':
        $dateDebut = clone $dateActuelle;
        $dateFin = clone $dateActuelle;
        break;
    case 'mois':
        $dateDebut = new DateTime($dateActuelle->format('Y-m-01'));
        $dateFin = new DateTime($dateActuelle->format('Y-m-t'));
        break;
    case 'semaine':
    default:
        $jourSemaine = (int)$dateActuelle->format('N');
        $dateDebut = clone $dateActuelle;
        $dateDebut->modify('-' . ($jourSemaine - 1) . ' days');
        $dateFin = clone $dateDebut;
        $dateFin->modify('+6 days');
        break;
}

// Séances et tarifs du praticien, proposés dans le formulaire
require_once __DIR__ . '/../data/agenda.php';
rdvCloturer($db, (int)$userId); // séances passées : « Terminé »
$seancesRdv = [];
try {
    foreach (resaPrestations($db, (int)$userId, false) as $p) {
        $seancesRdv[] = ['id' => (int)$p['id'], 'nom' => $p['nom'], 'duree' => (int)$p['duree_minutes'], 'tarif' => $p['tarif'] !== null ? (float)$p['tarif'] : null, 'public' => resaPublic($p),
            'lieux' => array_values(array_filter($p['lieux'], static fn($l) => $l !== 'visio' || $visioPossible)) ?: ['cabinet']];
    }
} catch (PDOException $e) {
    // colonnes créées à la prochaine mise à niveau
}

// Récupérer les rendez-vous
$stmt = $db->prepare("
    SELECT r.*, c.nom AS client_nom, c.prenom AS client_prenom, c.telephone AS client_tel
    FROM rendez_vous r
    LEFT JOIN clients c ON r.client_id = c.id
    WHERE r.user_id = ? AND r.date_rdv BETWEEN ? AND ?
    ORDER BY r.date_rdv, r.heure_debut
");
$stmt->execute([$userId, $dateDebut->format('Y-m-d'), $dateFin->format('Y-m-d')]);
$rdvs = $stmt->fetchAll();

// Organiser par date
$rdvParDate = [];
foreach ($rdvs as $rdv) {
    $rdvParDate[$rdv['date_rdv']][] = $rdv;
}

// Liste des clients pour le formulaire
$clientsStmt = $db->prepare("SELECT id, nom, prenom, EXISTS (SELECT 1 FROM consultations s WHERE s.client_id = clients.id AND s.date_consultation < CURDATE()) AS vu FROM clients WHERE user_id = ? AND archive_at IS NULL ORDER BY nom, prenom");
$clientsStmt->execute([$userId]);
$clients = $clientsStmt->fetchAll();

// Stats du jour
$today = date('Y-m-d');
$stmtToday = $db->prepare("SELECT COUNT(*) FROM rendez_vous WHERE user_id = ? AND date_rdv = ? AND statut <> 'annule'");
$stmtToday->execute([$userId, $today]);
$rdvAujourdhui = $stmtToday->fetchColumn();

// Navigation
$prevDate = clone $dateActuelle;
$nextDate = clone $dateActuelle;
switch ($vue) {
    case 'jour':
        $prevDate->modify('-1 day');
        $nextDate->modify('+1 day');
        break;
    case 'mois':
        $prevDate->modify('first day of -1 month'); // le 31 janvier + 1 mois sauterait février
        $nextDate->modify('first day of +1 month');
        break;
    default:
        $prevDate->modify('-1 week');
        $nextDate->modify('+1 week');
        break;
}

$dureeHabituelle = reglagesDureeRdv($db, $userId);
// Heures affichées : celles des Réglages, élargies si un rendez-vous est plus tôt ou plus tard
$horStmt = $db->prepare("SELECT HOUR(premiere_heure_agenda), HOUR(derniere_heure_agenda) FROM user_settings WHERE user_id = ?");
$horStmt->execute([$userId]);
[$heureDebut, $heureFin] = $horStmt->fetch(PDO::FETCH_NUM) ?: [8, 20];
$heureDebut = (int)($heureDebut ?? 8);
$heureFin = (int)($heureFin ?? 20);
if ($heureFin <= $heureDebut) {
    [$heureDebut, $heureFin] = [8, 20];
}
foreach ($rdvs as $rdv) {
    $heureDebut = min($heureDebut, (int)substr($rdv['heure_debut'], 0, 2));
    $heureFin = max($heureFin, (int)substr($rdv['heure_debut'], 0, 2));
}

// Jours de la semaine
$joursSemaine = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
$joursSemaineComplet = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'];
$mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
?>

<div class="page-header">
    <div>
        <h1>Agenda</h1>
        <p class="subtitle">
            <?php if ($vue === 'jour'): ?>
                <?= $joursSemaineComplet[(int)$dateActuelle->format('N') - 1] ?> <?= $dateActuelle->format('j') ?> <?= $mois[(int)$dateActuelle->format('n') - 1] ?> <?= $dateActuelle->format('Y') ?>
            <?php elseif ($vue === 'mois'): ?>
                <?= ucfirst($mois[(int)$dateActuelle->format('n') - 1]) ?> <?= $dateActuelle->format('Y') ?>
            <?php else: ?>
                Semaine du <?= $dateDebut->format('j') ?> au <?= $dateFin->format('j') ?> <?= $mois[(int)$dateFin->format('n') - 1] ?> <?= $dateFin->format('Y') ?>
            <?php endif; ?>
        </p>
    </div>
    <?php if (!$lecture): ?><div class="d-flex gap-1">
        <button type="button" class="btn btn-primary" onclick="openRdvModal()">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Nouveau RDV
        </button>
    </div><?php endif; ?>
</div>

<div class="page-body animate-in">
    <?php $ongletAgenda = 'agenda'; include __DIR__ . '/partials/onglets-agenda.php'; ?>
    <!-- Stats rapides -->
    <div class="stats-grid" style="margin-bottom: 1.5rem;">
        <div class="stat-card">
            <div class="stat-icon green">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
            </div>
            <div class="stat-info">
                <h3><?= $rdvAujourdhui ?></h3>
                <p>RDV aujourd'hui</p>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-icon terra">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            </div>
            <div class="stat-info">
                <h3><?= count($rdvs) ?></h3>
                <p>RDV <?= ['jour' => 'ce jour', 'semaine' => 'cette semaine', 'mois' => 'ce mois'][$vue] ?></p>
            </div>
        </div>
    </div>

    <!-- Navigation calendrier -->
    <div class="calendar-nav card" style="margin-bottom: 1.5rem;">
        <div class="card-body d-flex justify-between align-center" style="padding: 0.8rem 1.2rem;">
            <div class="d-flex gap-1">
                <a href="<?= url('agenda', ['vue' => $vue, 'date' => $prevDate->format('Y-m-d')]) ?>" aria-label="Période précédente" class="btn btn-secondary btn-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><polyline points="15 18 9 12 15 6"/></svg>
                </a>
                <a href="<?= url('agenda', ['vue' => $vue, 'date' => date('Y-m-d')]) ?>" class="btn btn-outline btn-sm">Aujourd'hui</a>
                <a href="<?= url('agenda', ['vue' => $vue, 'date' => $nextDate->format('Y-m-d')]) ?>" aria-label="Période suivante" class="btn btn-secondary btn-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><polyline points="9 18 15 12 9 6"/></svg>
                </a>
            </div>
            <div class="vue-selector d-flex gap-1">
                <a href="<?= url('agenda', ['vue' => 'jour', 'date' => $dateParam]) ?>" class="btn btn-sm <?= $vue === 'jour' ? 'btn-primary' : 'btn-secondary' ?>">Jour</a>
                <a href="<?= url('agenda', ['vue' => 'semaine', 'date' => $dateParam]) ?>" class="btn btn-sm <?= $vue === 'semaine' ? 'btn-primary' : 'btn-secondary' ?>">Semaine</a>
                <a href="<?= url('agenda', ['vue' => 'mois', 'date' => $dateParam]) ?>" class="btn btn-sm <?= $vue === 'mois' ? 'btn-primary' : 'btn-secondary' ?>">Mois</a>
            </div>
        </div>
    </div>

    <!-- Calendrier -->
    <div class="card">
        <?php if ($vue === 'mois'): ?>
            <!-- Vue Mois -->
            <div class="calendar-month">
                <div class="calendar-header-row">
                    <?php foreach ($joursSemaine as $jour): ?>
                        <div class="calendar-header-cell"><?= $jour ?></div>
                    <?php endforeach; ?>
                </div>
                <div class="calendar-body">
                    <?php
                    $premierJourMois = new DateTime($dateActuelle->format('Y-m-01'));
                    $premierJourSemaine = (int)$premierJourMois->format('N');
                    $joursTotal = (int)$dateActuelle->format('t');
                    $cellule = 1;
                    ?>
                    <div class="calendar-week">
                        <?php for ($i = 1; $i < $premierJourSemaine; $i++): ?>
                            <div class="calendar-day empty"></div>
                            <?php $cellule++; ?>
                        <?php endfor; ?>

                        <?php for ($jour = 1; $jour <= $joursTotal; $jour++): ?>
                            <?php
                            $dateJour = $dateActuelle->format('Y-m-') . str_pad($jour, 2, '0', STR_PAD_LEFT);
                            $isToday = $dateJour === $today;
                            $rdvJour = $rdvParDate[$dateJour] ?? [];
                            ?>
                            <div class="calendar-day <?= $isToday ? 'today' : '' ?>">
                                <div class="day-number"><?= $jour ?></div>
                                <?php foreach (array_slice($rdvJour, 0, 3) as $rdv): ?>
                                    <div class="day-event<?= $rdv['statut'] === 'annule' ? ' rdv-annule' : '' ?>" style="background-color: <?= e($rdv['couleur'] ?? '#4a6741') ?>20; border-left-color: <?= e($rdv['couleur'] ?? '#4a6741') ?>;" onclick="viewRdv(<?= $rdv['id'] ?>)">
                                        <span class="event-time"><?= substr($rdv['heure_debut'], 0, 5) ?></span>
                                        <span class="event-title"><?= e($rdv['client_prenom'] ?? $rdv['titre']) ?></span>
                                    </div>
                                <?php endforeach; ?>
                                <?php if (count($rdvJour) > 3): ?>
                                    <a class="day-more" href="<?= url('agenda', ['vue' => 'jour', 'date' => $dateJour]) ?>">+<?= count($rdvJour) - 3 ?> autre<?= count($rdvJour) > 4 ? 's' : '' ?></a>
                                <?php endif; ?>
                            </div>
                            <?php
                            $cellule++;
                            if ($cellule > 7 && $jour < $joursTotal):
                                $cellule = 1;
                            ?>
                    </div><div class="calendar-week">
                            <?php endif; ?>
                        <?php endfor; ?>

                        <?php while ($cellule <= 7 && $cellule > 1): ?>
                            <div class="calendar-day empty"></div>
                            <?php $cellule++; ?>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
        <?php elseif ($vue === 'jour'): ?>
            <!-- Vue Jour -->
            <div class="calendar-day-view">
                <div class="day-header">
                    <h3><?= $joursSemaineComplet[(int)$dateActuelle->format('N') - 1] ?> <?= $dateActuelle->format('j/m/Y') ?></h3>
                </div>
                <div class="day-timeline">
                    <?php for ($h = $heureDebut; $h <= $heureFin; $h++): ?>
                        <div class="timeline-hour">
                            <div class="hour-label"><?= str_pad($h, 2, '0', STR_PAD_LEFT) ?>:00</div>
                            <div class="hour-slot" data-date="<?= $dateActuelle->format('Y-m-d') ?>" data-hour="<?= $h ?>">
                                <?php
                                $dateJour = $dateActuelle->format('Y-m-d');
                                if (isset($rdvParDate[$dateJour])) {
                                    foreach ($rdvParDate[$dateJour] as $rdv) {
                                        $heureRdv = (int)substr($rdv['heure_debut'], 0, 2);
                                        if ($heureRdv === $h) {
                                            $duree = $rdv['duree_minutes'] ?? 60;
                                            $hauteur = ($duree / 60) * 100;
                                            ?>
                                            <div class="timeline-event<?= $rdv['statut'] === 'annule' ? ' rdv-annule' : '' ?>" style="height: <?= $hauteur ?>%; background-color: <?= e($rdv['couleur'] ?? '#4a6741') ?>;" onclick="viewRdv(<?= $rdv['id'] ?>)">
                                                <div class="event-content">
                                                    <strong><?= e($rdv['client_prenom'] ? $rdv['client_prenom'] . ' ' . $rdv['client_nom'] : $rdv['titre']) ?></strong>
                                                    <span><?= substr($rdv['heure_debut'], 0, 5) ?> - <?= substr($rdv['heure_fin'], 0, 5) ?></span>
                                                    <span class="badge <?= RDV_STATUTS[$rdv['statut']]['badge'] ?? 'badge-info' ?>"><?= RDV_STATUTS[$rdv['statut']]['label'] ?? $rdv['statut'] ?></span>
                                                </div>
                                            </div>
                                            <?php
                                        }
                                    }
                                }
                                ?>
                            </div>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        <?php else: ?>
            <!-- Vue Semaine -->
            <div class="calendar-week-view">
                <div class="week-header">
                    <div class="week-time-col"></div>
                    <?php
                    $jourCourant = clone $dateDebut;
                    for ($i = 0; $i < 7; $i++):
                        $isToday = $jourCourant->format('Y-m-d') === $today;
                    ?>
                        <div class="week-day-header <?= $isToday ? 'today' : '' ?>">
                            <span class="day-name"><?= $joursSemaine[$i] ?></span>
                            <span class="day-num"><?= $jourCourant->format('j') ?></span>
                        </div>
                    <?php
                        $jourCourant->modify('+1 day');
                    endfor;
                    ?>
                </div>
                <div class="week-body">
                    <?php for ($h = $heureDebut; $h <= $heureFin; $h++): ?>
                        <div class="week-row">
                            <div class="week-time-col"><?= str_pad($h, 2, '0', STR_PAD_LEFT) ?>:00</div>
                            <?php
                            $jourCourant = clone $dateDebut;
                            for ($j = 0; $j < 7; $j++):
                                $dateJour = $jourCourant->format('Y-m-d');
                                $isToday = $dateJour === $today;
                            ?>
                                <div class="week-cell <?= $isToday ? 'today' : '' ?>" data-date="<?= $dateJour ?>" data-hour="<?= $h ?>">
                                    <?php
                                    if (isset($rdvParDate[$dateJour])) {
                                        foreach ($rdvParDate[$dateJour] as $rdv) {
                                            $heureRdv = (int)substr($rdv['heure_debut'], 0, 2);
                                            if ($heureRdv === $h) {
                                                ?>
                                                <div class="week-event<?= $rdv['statut'] === 'annule' ? ' rdv-annule' : '' ?>" style="background-color: <?= e($rdv['couleur'] ?? '#4a6741') ?>;" onclick="viewRdv(<?= $rdv['id'] ?>)">
                                                    <span class="event-time"><?= substr($rdv['heure_debut'], 0, 5) ?></span>
                                                    <span class="event-client"><?= e($rdv['client_prenom'] ?? $rdv['titre']) ?></span>
                                                </div>
                                                <?php
                                            }
                                        }
                                    }
                                    ?>
                                </div>
                            <?php
                                $jourCourant->modify('+1 day');
                            endfor;
                            ?>
                        </div>
                    <?php endfor; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Liste des RDV du jour (si vue jour) -->
    <?php if ($vue === 'jour' && !empty($rdvParDate[$dateActuelle->format('Y-m-d')])): ?>
    <div class="card mt-3">
        <div class="card-header">
            <h3>Rendez-vous du jour</h3>
        </div>
        <div class="card-body" style="padding: 0;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Heure</th>
                        <th>Client</th>
                        <th>Type</th>
                        <th>Statut</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rdvParDate[$dateActuelle->format('Y-m-d')] as $rdv): ?>
                    <tr>
                        <td><strong><?= substr($rdv['heure_debut'], 0, 5) ?> - <?= substr($rdv['heure_fin'], 0, 5) ?></strong></td>
                        <td>
                            <?php if ($rdv['client_id']): ?>
                                <a href="<?= url('client-view', ['id' => $rdv['client_id']]) ?>"><?= e($rdv['client_prenom'] . ' ' . $rdv['client_nom']) ?></a>
                                <?php if ($rdv['client_tel']): ?>
                                    <br><span class="text-sm text-muted"><?= e($rdv['client_tel']) ?></span>
                                <?php endif; ?>
                            <?php else: ?>
                                <?= e($rdv['titre']) ?>
                            <?php endif; ?>
                        </td>
                        <td><?= RDV_TYPES[$rdv['type_rdv']]['label'] ?? $rdv['type_rdv'] ?></td>
                        <td><span class="badge <?= RDV_STATUTS[$rdv['statut']]['badge'] ?? 'badge-info' ?>"><?= RDV_STATUTS[$rdv['statut']]['label'] ?? $rdv['statut'] ?></span></td>
                        <td class="actions">
                            <button type="button" class="btn btn-outline btn-sm" onclick="viewRdv(<?= $rdv['id'] ?>)">Voir</button>
                            <?php if (!$lecture && $rdv['client_id'] && ($rdv['statut'] === 'planifie' || $rdv['statut'] === 'confirme')): ?>
                                <?php if ($visioPossible && (!empty($rdv['visio_enabled']) || $rdv['type_rdv'] === 'visio')): // la séance où le client attend ?>
                                    <form method="POST" style="display:inline"><input type="hidden" name="action" value="rdv-visio"><input type="hidden" name="rdv_id" value="<?= (int)$rdv['id'] ?>"><input type="hidden" name="quoi" value="ouvrir"><button type="submit" class="btn btn-primary btn-sm">Lancer la visio</button></form>
                                <?php elseif (!empty($rdv['consultation_id'])): ?>
                                    <a href="<?= url('consultation-beta', ['id' => $rdv['consultation_id']]) ?>" class="btn btn-primary btn-sm">Ouvrir la séance</a>
                                <?php else: ?>
                                    <a href="<?= url('consultation-new', ['client_id' => $rdv['client_id'], 'rdv_id' => $rdv['id']]) ?>" class="btn btn-primary btn-sm">Démarrer</a>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Modal Nouveau RDV -->
<div id="rdv-modal" class="modal" style="display: none;">
    <div class="modal-backdrop" onclick="if(!rdvModifie()||confirm('Fermer sans enregistrer ce rendez-vous ?'))closeRdvModal()"></div>
    <div class="modal-content">
        <div class="modal-header">
            <h3 id="modal-title">Nouveau rendez-vous</h3>
            <button type="button" class="modal-close" onclick="closeRdvModal()">&times;</button>
        </div>
        <form id="rdv-form" method="POST" action="<?= url('agenda') ?>">
            <input type="hidden" name="action" value="rdv-save">
            <input type="hidden" name="rdv_id" id="rdv_id" value="">
            <?php if ($demandeRdv): ?><input type="hidden" name="demande_id" id="rdv_demande" value="<?= (int)$demandeRdv['id'] ?>"><?php endif; ?>
            <div class="modal-body">
                <?php if ($demandeRdv): ?>
                <div class="alert alert-info" id="rdv_demande_info" style="margin-bottom:1rem"><span><strong>Demande de <?= e($demandeRdv['prenom'] . ' ' . $demandeRdv['nom']) ?></strong> :
                    <?= e(implode(' · ', array_filter([($demandeRdv['offre'] ?? '') ?: ($demandeRdv['type_seance'] === 'suivi' ? 'suivi' : 'première séance'), ($demandeRdv['lieu'] ?? '') === 'cabinet' ? 'au cabinet' : (($demandeRdv['lieu'] ?? '') === 'visio' ? 'en visio' : null)]))) ?>.
                    Disponibilités : <strong><?= e($demandeRdv['disponibilites']) ?></strong></span></div>
                <?php endif; ?>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Client</label>
                        <select name="client_id" id="rdv_client_id" class="form-control">
                            <option value="">-- Sans client --</option>
                            <?php foreach ($clients as $c): ?>
                                <option value="<?= $c['id'] ?>" data-vu="<?= (int)($c['vu'] ?? 0) ?>"><?= e($c['prenom'] . ' ' . $c['nom']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php if ($seancesRdv): ?>
                    <div class="form-group">
                        <label class="form-label" for="rdv_prestation">Séance</label>
                        <select name="prestation_id" id="rdv_prestation" class="form-control" onchange="choisirSeance()">
                            <?php foreach ($seancesRdv as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['nom'] . ' · ' . resaDuree($s['duree']) . ($s['tarif'] !== null ? ' · ' . resaPrix($s['tarif']) : '')) ?></option><?php endforeach; ?>
                            <option value="0">Autre (durée et tarif libres)</option>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="rdv_lieu">Où</label>
                        <select name="lieu_rdv" id="rdv_lieu" class="form-control">
                            <?php foreach (RESA_LIEUX as $k => $l): if ($k !== 'visio' || $visioPossible): ?><option value="<?= $k ?>"><?= e($l) ?></option><?php endif; endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="rdv_type">Type</label>
                        <select name="type_rdv" id="rdv_type" class="form-control" onchange="updateDuree()">
                            <?php foreach (array_diff_key(RDV_TYPES, ['visio' => 1, 'telephone' => 1]) as $key => $type): ?>
                                <option value="<?= $key ?>" data-duree="<?= in_array($key, ['suivi', 'visio', 'autre'], true) ? $dureeHabituelle : $type['duree'] ?>" data-couleur="<?= $type['couleur'] ?>"><?= $type['label'] ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-group" id="titre-group" style="display: none;">
                    <label class="form-label">Titre</label>
                    <input type="text" name="titre" id="rdv_titre" class="form-control" maxlength="200" placeholder="Titre du rendez-vous">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Date <span class="required">*</span></label>
                        <input type="date" name="date_rdv" id="rdv_date" class="form-control" required value="<?= $dateActuelle->format('Y-m-d') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Heure début <span class="required">*</span></label>
                        <input type="time" name="heure_debut" id="rdv_heure_debut" class="form-control" required value="09:00" onchange="updateHeureFin()">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Heure fin</label>
                        <input type="time" name="heure_fin" id="rdv_heure_fin" class="form-control" value="10:30">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Durée (min)</label>
                        <input type="number" name="duree_minutes" id="rdv_duree" class="form-control" value="90" min="5" max="1080" step="1">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Tarif (€)</label>
                        <input type="number" name="tarif" id="rdv_tarif" class="form-control" step="0.01" placeholder="70.00">
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" id="rdv_notes" class="form-control" rows="2" placeholder="Notes internes..."></textarea>
                </div>
                <div class="form-group" id="rdv_conf_bloc">
                    <label class="form-check">
                        <input type="checkbox" name="envoyer_confirmation" id="rdv_confirmation" value="1">
                        <span class="form-check-label">Envoyer une confirmation par e-mail au client<?= $visioPossible ? ' (avec le lien de visio si le rendez-vous est en visio)' : '' ?></span>
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeRdvModal()">Annuler</button>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Vue RDV -->
<div id="rdv-view-modal" class="modal" style="display: none;">
    <div class="modal-backdrop" onclick="closeViewModal()"></div>
    <div class="modal-content">
        <div class="modal-header">
            <h3>Détails du rendez-vous</h3>
            <button type="button" class="modal-close" onclick="closeViewModal()">&times;</button>
        </div>
        <div class="modal-body" id="rdv-view-content">
            <!-- Contenu chargé en AJAX -->
        </div>
        <div class="modal-footer" id="rdv-view-actions">
            <!-- Actions chargées en AJAX -->
        </div>
    </div>
</div>

<script>
const AGENDA_LECTURE = <?= $lecture ? 'true' : 'false' ?>;
function openRdvModal(date = null, hour = null) {
    document.getElementById('rdv-modal').style.display = 'flex';
    document.getElementById('modal-title').textContent = 'Nouveau rendez-vous';
    demandeAffichee(false);
    document.getElementById('rdv_id').value = '';
    document.getElementById('rdv-form').reset();

    if (date) {
        document.getElementById('rdv_date').value = date;
    }
    if (hour) {
        document.getElementById('rdv_heure_debut').value = hour.toString().padStart(2, '0') + ':00';
    }
    seancePourClient();
    updateTitreVisibility();
    rdvDepart = rdvSaisie();
}

const SEANCES = <?= json_encode($seancesRdv, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
/* La séance choisie remplit la durée, le tarif, le type et le lieu */
function choisirSeance() {
    const sel = document.getElementById('rdv_prestation');
    const s = sel && SEANCES.find(x => x.id === +sel.value);
    if (!s) { updateDuree(); document.getElementById('rdv_tarif').value = ''; return; }
    document.getElementById('rdv_type').value = s.public === 'nouveau' || (s.public === 'tous' && !clientVu()) ? 'premiere_consultation' : 'suivi';
    document.getElementById('rdv_duree').value = s.duree;
    document.getElementById('rdv_tarif').value = s.tarif === null ? '' : s.tarif;
    const lieu = document.getElementById('rdv_lieu');
    if (!s.lieux.includes(lieu.value)) lieu.value = s.lieux[0];
    updateHeureFin();
}
function clientVu() {
    const o = document.getElementById('rdv_client_id').selectedOptions[0];
    return !!o && +(o.dataset.vu || 0) > 0;
}
/* Première séance pour un nouveau client, suivi pour un client déjà vu */
function seancePourClient() {
    const sel = document.getElementById('rdv_prestation');
    if (!sel) { document.getElementById('rdv_type').value = clientVu() ? 'suivi' : 'premiere_consultation'; updateDuree(); return; }
    const veut = clientVu() ? 'suivi' : 'nouveau';
    const s = SEANCES.find(x => x.public === veut) || SEANCES.find(x => x.public === 'tous') || SEANCES[0];
    if (s) sel.value = s.id;
    choisirSeance();
}

/* La demande de la page publique n'accompagne que le rendez-vous ouvert depuis elle */
function demandeAffichee(oui) {
    const info = document.getElementById('rdv_demande_info'), champ = document.getElementById('rdv_demande');
    if (info) info.hidden = !oui;
    if (info) info.style.display = oui ? '' : 'none';
    if (champ) champ.disabled = !oui;
}

// Saisie du rendez-vous à l'ouverture de la fenêtre : un clic à côté ne l'efface pas sans demander
let rdvDepart = '';
const rdvSaisie = () => new URLSearchParams(new FormData(document.getElementById('rdv-form'))).toString();
const rdvModifie = () => rdvSaisie() !== rdvDepart;

function closeRdvModal() {
    document.getElementById('rdv-modal').style.display = 'none';
}

function closeViewModal() {
    document.getElementById('rdv-view-modal').style.display = 'none';
}

function updateDuree() {
    const select = document.getElementById('rdv_type');
    const option = select.options[select.selectedIndex];
    const duree = option.dataset.duree || 60;
    document.getElementById('rdv_duree').value = duree;
    updateHeureFin();
    updateTitreVisibility();
}

function updateHeureFin() {
    const debut = document.getElementById('rdv_heure_debut').value;
    const duree = parseInt(document.getElementById('rdv_duree').value) || 60;

    if (debut) {
        const [h, m] = debut.split(':').map(Number);
        const totalMin = h * 60 + m + duree;
        const finH = Math.floor(totalMin / 60);
        const finM = totalMin % 60;
        document.getElementById('rdv_heure_fin').value =
            finH.toString().padStart(2, '0') + ':' + finM.toString().padStart(2, '0');
    }
}

function updateTitreVisibility() {
    const clientSelect = document.getElementById('rdv_client_id');
    const titreGroup = document.getElementById('titre-group');
    titreGroup.style.display = clientSelect.value ? 'none' : 'block';
    // la confirmation par e-mail suppose une cliente choisie
    document.getElementById('rdv_conf_bloc').style.display = clientSelect.value ? '' : 'none';
}

document.getElementById('rdv_client_id').addEventListener('change', () => {
    updateTitreVisibility();
    if (!document.getElementById('rdv_id').value) seancePourClient();
});
document.getElementById('rdv_duree').addEventListener('change', updateHeureFin);
// Rendez-vous déplacé : le client est prévenu par défaut (la case reste modifiable)
['rdv_date', 'rdv_heure_debut'].forEach(id => document.getElementById(id).addEventListener('change', () => {
    if (document.getElementById('rdv_id').value && document.getElementById('rdv_client_id').value) document.getElementById('rdv_confirmation').checked = true;
}));

function escHtml(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]));
}
const AGENDA_URL = <?= json_encode(APP_URL . '/index.php') ?>;

function viewRdv(id) {
    fetch(AGENDA_URL + '?page=agenda-api&action=get&id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            if (!data.success) {
                return;
            }
            const rdv = data.rdv;
            const rid = parseInt(rdv.id, 10);
            const cid = parseInt(rdv.client_id, 10) || 0;
            const ouvert = rdv.statut === 'planifie' || rdv.statut === 'confirme' || rdv.statut === 'en_cours';
            let html = `
                <div class="rdv-detail">
                    <p><strong>Date :</strong> ${escHtml(rdv.date_rdv_formatted)}</p>
                    <p><strong>Horaire :</strong> ${escHtml(String(rdv.heure_debut).substring(0,5))} - ${escHtml(String(rdv.heure_fin).substring(0,5))}</p>
                    <p><strong>Type :</strong> ${escHtml(rdv.prestation_nom || rdv.type_label)}${rdv.en_ligne ? ' <span class="badge badge-info">Pris en ligne</span>' : ''}</p>
                    <p><strong>Statut :</strong> <span class="badge ${escHtml(rdv.statut_badge)}">${escHtml(rdv.statut_label)}</span></p>
            `;
            if (rdv.client_nom) {
                html += `<p><strong>Client :</strong> <a href="${AGENDA_URL}?page=client-view&id=${cid}">${escHtml(rdv.client_prenom)} ${escHtml(rdv.client_nom)}</a></p>`;
                if (rdv.client_tel) {
                    html += `<p><strong>Téléphone :</strong> ${escHtml(rdv.client_tel)}</p>`;
                }
            }
            if (!rdv.client_nom && rdv.resa_email) {
                html += `<p><strong>Client :</strong> ${escHtml(rdv.resa_prenom)} ${escHtml(rdv.resa_nom)}<br>${escHtml(rdv.resa_email)}${rdv.resa_telephone ? ' · ' + escHtml(rdv.resa_telephone) : ''}</p>`;
            }
            if (rdv.tarif) {
                html += `<p><strong>Tarif :</strong> ${parseFloat(rdv.tarif).toFixed(2)} €</p>`;
            }
            if (rdv.reglement) {
                html += `<p><strong>Règlement :</strong> ${escHtml(rdv.reglement)}</p>`;
            }
            if (rdv.questionnaire) {
                html += `<p><strong>Questionnaire avant la séance :</strong> ${escHtml(rdv.questionnaire)}</p>`;
            }
            if (rdv.notes) {
                html += `<p><strong>Notes :</strong> ${escHtml(rdv.notes)}</p>`;
            }
            if (rdv.visio_possible && ouvert && (rdv.visio_enabled == 1 || rdv.type_rdv === 'visio')) {
                if (rdv.visio_url) {
                    html += `<div class="rdv-visio-lien"><p><strong>Lien de visio pour le client :</strong></p>
                        <div style="display:flex;gap:.4rem"><input type="text" class="form-control" readonly id="rdv-visio-url" value="${escHtml(rdv.visio_url)}">
                        <button type="button" class="btn btn-outline" onclick="copierLienVisio(this)">Copier</button></div>
                        <p class="text-muted" style="font-size:.85em">Sans compte : il ouvre le lien et attend que vous le fassiez entrer. Valable jusqu'au lendemain du rendez-vous.</p></div>`;
                } else if (!cid) {
                    html += `<p class="text-muted">Appel vidéo : choisissez le client du rendez-vous (Modifier) pour préparer son lien.</p>`;
                }
            }
            html += '</div>';
            document.getElementById('rdv-view-content').innerHTML = html;

            const champ = (nom, val) => `<input type="hidden" name="${nom}" value="${escHtml(val)}">`;
            let actions = `<button type="button" class="btn btn-secondary" onclick="closeViewModal()">Fermer</button>`;
            if (AGENDA_LECTURE) {
                document.getElementById('rdv-view-actions').innerHTML = actions;
                document.getElementById('rdv-view-modal').style.display = 'flex';
                return;
            }
            actions += `<button type="button" class="btn btn-outline" onclick="editRdv(${rid})">${rdv.statut === 'annule' ? 'Replanifier' : 'Modifier'}</button>`;
            if (rdv.statut === 'planifie') {
                actions += `<form method="POST" style="display:inline;">${champ('action', 'rdv-confirm')}${champ('rdv_id', rid)}<button type="submit" class="btn btn-success">Confirmer</button></form>`;
            }
            if (!['termine', 'annule', 'no_show'].includes(rdv.statut)) {
                actions += `<form method="POST" style="display:inline;" onsubmit="return confirm('${rdv.en_ligne ? (rdv.commence ? 'Annuler ce rendez-vous ? Son heure est passée : le client ne sera pas prévenu.' : 'Annuler ce rendez-vous ? Le client sera prévenu par e-mail.') : 'Annuler ce rendez-vous ? Aucun e-mail ne part : prévenez le client.'}');">${champ('action', 'rdv-cancel')}${champ('rdv_id', rid)}<button type="submit" class="btn btn-danger">Annuler</button></form>`;
            }
            if (rdv.commence && cid && rdv.statut !== 'annule') {
                const absent = rdv.statut === 'no_show';
                actions += `<form method="POST" style="display:inline;">${champ('action', 'rdv-statut')}${champ('rdv_id', rid)}${champ('statut', absent ? 'termine' : 'no_show')}<button type="submit" class="btn btn-outline">${absent ? 'Séance faite' : 'Client absent'}</button></form>`;
            } else if (cid && ouvert && rdv.client_email && !rdv.questionnaire_rempli) {
                actions += `<form method="POST" style="display:inline;">${champ('action', 'rdv-questionnaire')}${champ('rdv_id', rid)}<button type="submit" class="btn btn-outline">${rdv.questionnaire ? 'Renvoyer' : 'Envoyer'} le questionnaire</button></form>`;
            }
            const enVisio = rdv.visio_possible && (rdv.visio_enabled == 1 || rdv.type_rdv === 'visio');
            if (cid && ouvert && enVisio) {
                if (!rdv.visio_url) {
                    actions += `<form method="POST" style="display:inline;">${champ('action', 'rdv-visio')}${champ('rdv_id', rid)}${champ('quoi', 'lien')}<button type="submit" class="btn btn-outline">Préparer le lien client</button></form>`;
                }
                actions += `<form method="POST" style="display:inline;">${champ('action', 'rdv-visio')}${champ('rdv_id', rid)}${champ('quoi', 'ouvrir')}<button type="submit" class="btn btn-primary" style="background:#6b4a9b;">Ouvrir la séance en visio</button></form>`;
            } else if (cid && ouvert && rdv.consultation_id) {
                actions += `<a href="${AGENDA_URL}?page=consultation-beta&id=${encodeURIComponent(rdv.consultation_id)}" class="btn btn-primary">Ouvrir la séance</a>`;
            } else if (cid && ouvert) {
                actions += `<a href="${AGENDA_URL}?page=consultation-new&client_id=${cid}&rdv_id=${rid}" class="btn btn-primary">Démarrer consultation</a>`;
            }

            document.getElementById('rdv-view-actions').innerHTML = actions;
            document.getElementById('rdv-view-modal').style.display = 'flex';
        });
}

function copierLienVisio(bouton) {
    const champ = document.getElementById('rdv-visio-url');
    champ.select();
    (navigator.clipboard ? navigator.clipboard.writeText(champ.value) : Promise.reject())
        .catch(() => document.execCommand('copy'))
        .finally(() => { bouton.textContent = 'Copié'; });
}

function editRdv(id) {
    closeViewModal();
    fetch(AGENDA_URL + '?page=agenda-api&action=get&id=' + encodeURIComponent(id))
        .then(r => r.json())
        .then(data => {
            if (data.success) {
                const rdv = data.rdv;
                document.getElementById('modal-title').textContent = 'Modifier le rendez-vous';
                document.getElementById('rdv_id').value = rdv.id;
                document.getElementById('rdv_client_id').value = rdv.client_id || '';
                document.getElementById('rdv_type').value = ['visio', 'telephone'].includes(rdv.type_rdv) ? (rdv.consultation_type === 'premiere' ? 'premiere_consultation' : 'suivi') : rdv.type_rdv;
                const lieu = document.getElementById('rdv_lieu');
                lieu.value = rdv.type_rdv === 'telephone' ? 'telephone' : (rdv.visio_enabled == 1 || rdv.type_rdv === 'visio' ? 'visio' : 'cabinet');
                if (!lieu.value) lieu.selectedIndex = 0;
                const seance = document.getElementById('rdv_prestation');
                if (seance) {
                    const pid = parseInt(rdv.prestation_id, 10) || 0;
                    // Séance retirée des tarifs depuis : gardée pour ce rendez-vous
                    if (pid && ![...seance.options].some(o => +o.value === pid)) seance.add(new Option(rdv.prestation_nom || 'Séance', pid), 0);
                    seance.value = pid;
                }
                document.getElementById('rdv_confirmation').checked = false;
                demandeAffichee(false);
                document.getElementById('rdv_titre').value = rdv.titre || '';
                document.getElementById('rdv_date').value = rdv.date_rdv;
                document.getElementById('rdv_heure_debut').value = rdv.heure_debut.substring(0, 5);
                document.getElementById('rdv_heure_fin').value = rdv.heure_fin.substring(0, 5);
                document.getElementById('rdv_duree').value = rdv.duree_minutes;
                document.getElementById('rdv_tarif').value = rdv.tarif || '';
                document.getElementById('rdv_notes').value = rdv.notes || '';
                updateTitreVisibility();
                rdvDepart = rdvSaisie();
                document.getElementById('rdv-modal').style.display = 'flex';
            }
        });
}

<?php if (!$lecture && ($saisieRdv = saisieReprise('rdv'))): // saisie refusée : remise telle quelle ?>
openRdvModal();
(() => {
    const s = <?= json_encode(array_filter($saisieRdv, 'is_scalar'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>, f = document.getElementById('rdv-form');
    Object.entries(s).forEach(([k, v]) => { const c = f.elements[k]; if (c) { if (c.type === 'checkbox') c.checked = v === '1'; else c.value = v; } });
    if (s.rdv_id) document.getElementById('modal-title').textContent = 'Modifier le rendez-vous';
    if (s.demande_id) demandeAffichee(true);
    updateTitreVisibility();
})();
<?php endif; ?>
// Retour d'une action sur un rendez-vous : on le rouvre
<?php if ((int)getGet('voir') > 0): ?>viewRdv(<?= (int)getGet('voir') ?>);<?php endif; ?>
<?php if (!$lecture && (int)getGet('nouveau') > 0): // depuis la fiche d'un client ?>
openRdvModal();
document.getElementById('rdv_client_id').value = '<?= (int)getGet('nouveau') ?>';
seancePourClient();
updateTitreVisibility();
<?php if ($demandeRdv): ?>
(() => {
    const d = <?= json_encode(['offre' => (string)($demandeRdv['offre'] ?? ''), 'type' => $demandeRdv['type_seance'] === 'suivi' ? 'suivi' : 'nouveau', 'lieu' => (string)($demandeRdv['lieu'] ?? '')], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const sel = document.getElementById('rdv_prestation'), lieu = document.getElementById('rdv_lieu');
    const s = SEANCES.find(x => x.nom === d.offre) || SEANCES.find(x => x.public === d.type);
    if (sel && s) { sel.value = s.id; choisirSeance(); }
    if ([...lieu.options].some(o => o.value === d.lieu)) lieu.value = d.lieu;
    document.getElementById('rdv_confirmation').checked = true;
    demandeAffichee(true);
})();
<?php endif; ?>
<?php endif; ?>

// Click sur cellule pour créer RDV
document.querySelectorAll('.week-cell, .hour-slot').forEach(cell => {
    cell.addEventListener('dblclick', function(e) {
        if (AGENDA_LECTURE || e.target.closest('.week-event, .timeline-event')) return;
        const date = this.dataset.date;
        const hour = this.dataset.hour;
        openRdvModal(date, hour);
    });
});
</script>
