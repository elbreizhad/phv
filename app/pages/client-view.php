<?php
require_once __DIR__ . '/../data/consultation-beta.php';
$db = getDB();
$clientId = (int) getGet('id');
$userId = currentUserId();
$betaIds = consultBetaIds($db, $userId);
$aVenir = consultBetaAVenir($db, (int)$userId);

$stmt = $db->prepare('SELECT * FROM clients WHERE id = ? AND user_id = ?');
$stmt->execute([$clientId, $userId]);
$client = $stmt->fetch();
if (!$client) { redirect('clients'); }
if (!empty($client['archive_at'])) {
    echo '<div class="alert alert-info">Ce dossier a été effacé le ' . e(formatDate($client['archive_at'])) . '. Seules ses factures émises sont conservées (obligation légale). <a href="' . url('clients') . '">Retour aux clients</a></div>';
    return;
}

// Consultations du client + détection V2 (trame_version OU présence de réponses v2_step%)
$cStmt = $db->prepare("
    SELECT c.*,
        CASE WHEN c.trame_version = 'v2'
             OR EXISTS (SELECT 1 FROM consultation_reponses r WHERE r.consultation_id = c.id AND r.section LIKE 'v2_step%')
        THEN 'v2' ELSE 'v1' END AS resolved_trame
    FROM consultations c
    WHERE c.client_id = ?
    ORDER BY c.date_consultation DESC
");
try {
    $cStmt->execute([$clientId]);
    $consultations = $cStmt->fetchAll();
} catch (PDOException $e) {
    // Colonne trame_version absente -> requête simple
    $fallback = $db->prepare("SELECT *, 'v1' AS resolved_trame FROM consultations WHERE client_id = ? ORDER BY date_consultation DESC");
    $fallback->execute([$clientId]);
    $consultations = $fallback->fetchAll();
}

// Séances déjà facturées : [consultation => facture]
$facturees = [];
try {
    $st = $db->prepare("SELECT consultation_id, id FROM factures f WHERE client_id = ? AND user_id = ? AND consultation_id IS NOT NULL AND statut <> 'annulee' AND montant_ttc >= 0
        AND NOT EXISTS (SELECT 1 FROM factures a WHERE a.avoir_de = f.id) ORDER BY id");
    $st->execute([$clientId, $userId]);
    $facturees = $st->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    // colonne créée à la prochaine mise à niveau
}

// Rendez-vous (à venir d'abord) et questionnaires remplis
$rdvs = $quests = [];
require_once __DIR__ . '/../data/agenda.php';
require_once __DIR__ . '/../data/questionnaires.php';
rdvCloturer($db, (int)$userId);
try {
    $st = $db->prepare("SELECT id, date_rdv, heure_debut, type_rdv, statut, lieu, visio_enabled, prestation_nom, resa_etat FROM rendez_vous
        WHERE client_id = ? AND user_id = ? ORDER BY date_rdv < CURDATE(), CASE WHEN date_rdv >= CURDATE() THEN date_rdv END, date_rdv DESC, heure_debut LIMIT 12");
    $st->execute([$clientId, $userId]);
    $rdvs = $st->fetchAll();
    $st = $db->prepare("SELECT type, jour, rempli_at, reponses FROM questionnaires_cliente WHERE client_id = ? AND user_id = ? AND rempli_at IS NOT NULL ORDER BY rempli_at DESC LIMIT 8");
    $st->execute([$clientId, $userId]);
    $quests = $st->fetchAll();
} catch (PDOException $e) {
    // colonnes créées à la prochaine mise à niveau
}
require_once __DIR__ . '/../data/profil-sante.php';
$reprise = santeReprise($db, (int)$userId, $clientId);

// Calcul âge
$age = $client['date_naissance'] ? (new DateTime($client['date_naissance']))->diff(new DateTime())->y : $client['age'];
?>

<div class="page-header">
    <div>
        <h1><?= e($client['prenom'] . ' ' . $client['nom']) ?></h1>
        <p class="subtitle"><?= $age ? $age . ' ans' : '' ?><?= $client['profession'] ? ' - ' . e($client['profession']) : '' ?></p>
    </div>
    <div class="d-flex gap-1 flex-wrap">
        <?php if (empty($lectureSeule)): ?><a href="<?= url('client-edit', ['id' => $clientId]) ?>" class="btn btn-outline">Modifier</a><?php endif; ?>
        <a href="<?= url('client-export', ['id' => $clientId]) ?>" class="btn btn-outline" target="_blank" rel="noopener" title="Toutes ses données dans un fichier, à lui remettre sur demande (RGPD)">Télécharger le dossier</a>
        <?php if (empty($lectureSeule)): ?><a href="<?= url('agenda', ['nouveau' => $clientId]) ?>" class="btn btn-outline">Prendre un rendez-vous</a>
        <a href="<?= url('facture-new', ['client_id' => $clientId]) ?>" class="btn btn-outline">Facturer</a>
        <a href="<?= url('consultation-new', ['client_id' => $clientId]) ?>" class="btn btn-terra">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="16" height="16"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            Nouvelle consultation
        </a><?php endif; ?>
    </div>
</div>

<div class="page-body animate-in">
    <nav class="cv-liens" aria-label="Suivi du client">
        <a href="<?= url('client-evolution', ['id' => $clientId]) ?>">Évolution et mesures</a>
        <?php if (empty($lectureSeule)): ?><a href="<?= url('client-objectifs', ['id' => $clientId]) ?>">Objectifs</a><?php endif; ?>
        <a href="<?= url('client-timeline', ['id' => $clientId]) ?>">Historique complet</a>
    </nav>
    <div style="display: grid; grid-template-columns: minmax(220px, 1fr) minmax(0, 3fr); gap: 1.5rem;">
        <!-- Santé et infos client -->
        <div>
        <div class="card mb-2">
            <div class="card-header"><h3>Santé</h3><?php if (empty($lectureSeule)): ?><a class="text-sm" href="<?= url('client-edit', ['id' => $clientId]) ?>#sante">Modifier</a><?php endif; ?></div>
            <div class="card-body" style="display:grid;gap:.8rem">
                <?php foreach (['traitements_en_cours' => 'Traitements et compléments', 'antecedents_medicaux' => 'Antécédents', 'allergies' => 'Allergies'] as $col => $lib): ?>
                <div><div class="text-sm text-muted"><?= $lib ?></div><div class="text-sm"><?= trim((string)$client[$col]) !== '' ? nl2br(e(trim($client[$col]))) : 'Non renseigné' ?></div></div>
                <?php endforeach; ?>
                <?php if (!empty($client['grossesse']) || !empty($client['allaitement'])): ?>
                <div><span class="badge badge-warning"><?= !empty($client['grossesse']) ? 'Grossesse' : 'Allaitement' ?></span><?= !empty($client['grossesse']) && !empty($client['allaitement']) ? ' <span class="badge badge-warning">Allaitement</span>' : '' ?></div>
                <?php endif; ?>
                <?php if ($reprise): ?>
                <div style="border-top:1px solid #eee7da;padding-top:.7rem"><div class="text-sm text-muted">Noté en séance ou dans un questionnaire</div>
                    <ul class="text-sm" style="margin:.2rem 0 0;padding-left:1.1rem"><?php foreach (array_slice($reprise, 0, 6) as $rp): ?><li><?= e($rp['texte']) ?> <span class="text-muted">(<?= e(date('d/m/Y', strtotime($rp['date']))) ?>)</span></li><?php endforeach; ?></ul>
                    <?php if (empty($lectureSeule)): ?><form method="POST" action="<?= url('client-view', ['id' => $clientId]) ?>" style="margin:.5rem 0 0"><input type="hidden" name="action" value="client-sante-reprendre"><input type="hidden" name="client_id" value="<?= $clientId ?>"><button type="submit" class="btn btn-secondary btn-sm">Ajouter à sa fiche</button></form><?php endif; ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="card">
            <div class="card-header">
                <h3>Informations</h3>
            </div>
            <div class="card-body">
                <div style="display: grid; gap: 0.8rem;">
                    <?php if ($client['sexe']): ?>
                    <div>
                        <div class="text-sm text-muted">Sexe</div>
                        <div><?= e(ucfirst($client['sexe'])) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($client['date_naissance']): ?>
                    <div>
                        <div class="text-sm text-muted">Date de naissance</div>
                        <div><?= formatDate($client['date_naissance']) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($client['lieu_de_vie']): ?>
                    <div>
                        <div class="text-sm text-muted">Lieu de vie</div>
                        <div><?= e($client['lieu_de_vie']) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($client['email']): ?>
                    <div>
                        <div class="text-sm text-muted">Email</div>
                        <div><?= e($client['email']) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($client['telephone']): ?>
                    <div>
                        <div class="text-sm text-muted">Téléphone</div>
                        <div><?= e($client['telephone']) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($client['adresse']): ?>
                    <div>
                        <div class="text-sm text-muted">Adresse</div>
                        <div><?= nl2br(e($client['adresse'])) ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if ($client['taille_cm'] || $client['poids_kg']): ?>
                    <div>
                        <div class="text-sm text-muted">Morphologie</div>
                        <div>
                            <?= $client['taille_cm'] ? $client['taille_cm'] . ' cm' : '' ?>
                            <?= ($client['taille_cm'] && $client['poids_kg']) ? ' / ' : '' ?>
                            <?= $client['poids_kg'] ? $client['poids_kg'] . ' kg' : '' ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($client['notes']): ?>
                    <div>
                        <div class="text-sm text-muted">Notes</div>
                        <div class="text-sm"><?= nl2br(e($client['notes'])) ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        </div>

        <div>
        <!-- Rendez-vous -->
        <div class="card mb-2">
            <div class="card-header"><h3>Rendez-vous</h3><?php if (empty($lectureSeule)): ?><a href="<?= url('agenda', ['nouveau' => $clientId]) ?>" class="btn btn-primary btn-sm">Nouveau</a><?php endif; ?></div>
            <div class="card-body">
                <?php if (!$rdvs): ?><p class="text-muted" style="margin:0">Aucun rendez-vous.</p><?php else: ?>
                <ul class="cv-rdvs">
                    <?php foreach ($rdvs as $r): $attente = in_array($r['resa_etat'], ['nouvelle', 'attente'], true) && $r['statut'] === 'planifie'; ?>
                    <li<?= $r['date_rdv'] < date('Y-m-d') ? ' class="passe"' : '' ?>><a href="<?= url('agenda', ['date' => $r['date_rdv'], 'voir' => (int)$r['id']]) ?>">
                        <b><?= e(formatDate($r['date_rdv'])) ?> à <?= e(str_replace(':', 'h', substr($r['heure_debut'], 0, 5))) ?></b>
                        <span><?= e($r['prestation_nom'] ?: (RDV_TYPES[$r['type_rdv']]['label'] ?? '')) ?><?= !empty($r['visio_enabled']) ? ' · visio' : '' ?></span>
                        <span class="badge <?= $attente ? 'badge-warning' : (RDV_STATUTS[$r['statut']]['badge'] ?? 'badge-info') ?>"><?= e($attente ? 'À confirmer' : (RDV_STATUTS[$r['statut']]['label'] ?? $r['statut'])) ?></span></a></li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($quests): ?>
        <div class="card mb-2">
            <div class="card-header"><h3>Questionnaires reçus</h3></div>
            <div class="card-body">
                <?php foreach ($quests as $i => $q): $rep = json_decode((string)$q['reponses'], true) ?: []; ?>
                <details class="cv-quest"<?= $i === 0 ? ' open' : '' ?>><summary><?= $q['type'] === 'suivi' ? 'Suivi J+' . (int)$q['jour'] : 'Avant la séance' ?> <span class="text-sm text-muted">rempli le <?= e(formatDate($q['rempli_at'])) ?></span></summary>
                    <p class="text-sm"><?php $ech = []; foreach (questEchelles() as $k => [, $l]) { if (!empty($rep[$k])) { $ech[] = $l . ' ' . (int)$rep[$k] . '/10'; } } echo e(implode(' · ', $ech)); ?></p>
                    <?php foreach (questTextes($q['type']) as $k => $def): if (trim((string)($rep[$k] ?? '')) !== ''): ?><p class="text-sm"><span class="text-muted"><?= e($def[0]) ?></span><br><?= nl2br(e($rep[$k])) ?></p><?php endif; endforeach; ?>
                    <?php if (!empty($rep['conseils'])): ?><p class="text-sm"><span class="text-muted">Conseils suivis</span> : <?= e(questSuivi()[$rep['conseils']] ?? '') ?></p><?php endif; ?>
                </details>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <!-- Consultations -->
        <div class="card">
            <div class="card-header">
                <h3>Historique des consultations</h3>
                <?php if (empty($lectureSeule)): ?><a href="<?= url('consultation-new', ['client_id' => $clientId]) ?>" class="btn btn-primary btn-sm">Nouvelle</a><?php endif; ?>
            </div>
            <div class="card-body cv-histo" style="padding:0;">
                <?php if (empty($consultations)): ?>
                    <div class="empty-state" style="padding: 2rem;">
                        <p>Aucune consultation enregistrée.</p>
                        <?php if (empty($lectureSeule)): ?><a href="<?= url('consultation-new', ['client_id' => $clientId]) ?>" class="btn btn-terra btn-sm">Démarrer une consultation</a><?php endif; ?>
                    </div>
                <?php else: ?>
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Type</th>
                                <th>Motif</th>
                                <th>Statut</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($consultations as $c):
                            [$statusLabel, $statusBadge, $statusBouton] = consultStatut((string)$c['statut'], $aVenir[(int)$c['id']] ?? false);
                        ?>
                            <tr>
                                <td class="cv-date"><?= formatDate($c['date_consultation']) ?></td>
                                <td><span class="badge badge-<?= $c['type_seance'] === 'premiere' ? 'terra' : 'sage' ?>"><?= $c['type_seance'] === 'premiere' ? '1ère séance' : 'Suivi' ?></span></td>
                                <td class="text-sm"><?= e(mb_strimwidth($c['motif'], 0, 50, '...')) ?></td>
                                <td><span class="badge <?= $statusBadge ?>"><?= $statusLabel ?></span></td>
                                <td style="display:flex;flex-wrap:wrap;gap:.3rem;">
                                    <?php
                                    $isV2 = ($c['resolved_trame'] ?? 'v1') === 'v2';
                                    if ($isV2) {
                                        // Si statut = phv, on renvoie sur le PHV (step6 réutilisé) ; sinon sur la dernière étape questionnaire/synthèse
                                        if ($c['statut'] === 'phv' || $c['statut'] === 'terminee') {
                                            $continueUrl = url('consultation-step6', ['id' => $c['id']]);
                                        } else {
                                            $vStep = max(1, min(15, (int)$c['current_step']));
                                            $continueUrl = url('consultation-v2', ['id' => $c['id'], 'step' => $vStep]);
                                        }
                                    } else {
                                        $continueUrl = url('consultation-step' . max(1, min(6, (int)$c['current_step'])), ['id' => $c['id']]);
                                    }
                                    if (isset($betaIds[(int)$c['id']])) {
                                        $continueUrl = url(in_array($c['statut'], ['terminee', 'phv'], true) ? 'phv-beta' : 'consultation-beta', ['id' => $c['id']]);
                                    }
                                    ?>
                                    <?php if (!empty($lectureSeule)) { // seul le PHV remis reste consultable
                                        if (isset($betaIds[(int)$c['id']]) && in_array($c['statut'], ['terminee', 'phv'], true)) {
                                            echo '<a href="' . url('phv-beta-print', ['id' => $c['id']]) . '" class="btn btn-outline btn-sm">Voir le PHV</a>';
                                        } else {
                                            echo '<a href="' . url('client-export', ['id' => $clientId]) . '" class="btn btn-outline btn-sm">Voir dans le dossier</a>';
                                        }
                                        echo '</td></tr>';
                                        continue;
                                    } ?>
                                    <a href="<?= $continueUrl ?>" class="btn btn-outline btn-sm">
                                        <?= $statusBouton ?>
                                    </a>
                                    <?php $faite = $facturees[(int)$c['id']] ?? 0; ?>
                                    <a href="<?= $faite ? url('facture-view', ['id' => $faite]) : url('facture-new', ['consultation_id' => $c['id']]) ?>" class="btn btn-outline btn-sm"><?= $faite ? 'Facture' : 'Facturer' ?></a>
                                    <form method="POST" action="<?= url('client-view', ['id' => $clientId]) ?>" style="display:inline;margin-left:.2rem;" onsubmit="return confirm('Supprimer cette consultation du <?= formatDate($c['date_consultation']) ?> ?');">
                                        <input type="hidden" name="action" value="consultation-delete">
                                        <input type="hidden" name="consultation_id" value="<?= $c['id'] ?>">
                                        <input type="hidden" name="return_to" value="client-view">
                                        <button type="submit" class="btn btn-sm" style="background:#fee;color:#a83a20;border:1px solid #f5c5b8;" title="Supprimer cette consultation" aria-label="Supprimer cette consultation">🗑</button>
                                    </form>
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
    <div class="card mt-3" style="border-color:#f5c5b8">
        <div class="card-body" style="display:flex;gap:1rem;align-items:center;justify-content:space-between;flex-wrap:wrap">
            <div>
                <strong>Effacer ce dossier</strong>
                <p class="text-sm text-muted" style="margin:.2rem 0 0">À faire seulement si le client le demande. Les factures sont conservées (obligation légale). Pensez à télécharger son dossier avant.</p>
            </div>
            <form method="POST" action="<?= url('client-view', ['id' => $clientId]) ?>" style="margin:0;" onsubmit="return confirm('Effacer définitivement le dossier de <?= e(addslashes($client['prenom'] . ' ' . $client['nom'])) ?> (<?= count($consultations) ?> consultation<?= count($consultations) > 1 ? 's' : '' ?>, programmes, questionnaires, mesures, rendez-vous) ?\n\nLes factures émises sont conservées 10 ans (obligation légale), avec seulement le nom et l\'adresse.\nPensez à télécharger son dossier avant si le client le demande.\n\nCette action est irréversible.');">
                <input type="hidden" name="action" value="client-delete">
                <input type="hidden" name="client_id" value="<?= $clientId ?>">
                <button type="submit" class="btn btn-sm" style="background:#fee;color:#a83a20;border:1px solid #f5c5b8;">🗑 Effacer le dossier</button>
            </form>
        </div>
    </div>
</div>

<style>
.cv-liens{display:flex;flex-wrap:wrap;gap:.5rem;margin-bottom:1.2rem}
.cv-liens a{padding:.45rem .9rem;border:1px solid var(--sage-300,#c9d6c0);border-radius:999px;font-size:.88rem;text-decoration:none;background:#fff}
.cv-liens a:hover{background:var(--cream-50,#faf7f0)}
.cv-rdvs{list-style:none;margin:0;padding:0}
.cv-rdvs a{display:flex;flex-wrap:wrap;gap:.2rem .8rem;align-items:center;padding:.5rem 0;color:inherit;text-decoration:none;font-size:.92rem}
.cv-rdvs li+li{border-top:1px solid #eee7da}
.cv-rdvs .badge{margin-left:auto}
.cv-rdvs .passe b,.cv-rdvs .passe span:not(.badge){color:var(--text-muted);font-weight:500}
.cv-quest+.cv-quest{margin-top:.6rem;padding-top:.6rem;border-top:1px solid #eee7da}
.cv-quest summary{cursor:pointer;font-weight:600}
.cv-quest p{margin:.4rem 0 0}
@media (min-width: 769px) {
  .cv-histo { overflow-x: auto; }
  .cv-histo .table th, .cv-histo .table td { padding-left: .7rem; padding-right: .7rem; overflow-wrap: normal; word-break: normal; }
  .cv-histo .cv-date, .cv-histo .badge, .cv-histo .btn { white-space: nowrap; }
}
@media (max-width: 768px) { [style*="minmax(220px, 1fr) minmax(0, 3fr)"] { grid-template-columns: minmax(0, 1fr) !important; } }
</style>
