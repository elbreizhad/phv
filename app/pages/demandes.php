<?php
/**
 * Demandes de rendez-vous reçues depuis la page publique NaturoVisio.
 */
require_once __DIR__ . '/../data/site-schema.php';
require_once __DIR__ . '/../data/site-public.php';

$db = getDB();
$userId = currentUserId();

require_once __DIR__ . '/../data/reservation-suite.php';
require_once __DIR__ . '/../data/demandes.php';
$siteOuvert = siteRdvOuvert();
$aConfirmer = resaEnAttente($db, (int)$userId);
$resaActive = resaOuverte($db, (int)$userId);

$lecture = !empty($lectureSeule); // abonnement terminé : consultation seulement

// Conservation limitée à 12 mois (engagement de la politique de confidentialité du site).
$db->prepare("DELETE FROM demandes_rdv WHERE user_id = ? AND created_at < (NOW() - INTERVAL 12 MONTH)")->execute([$userId]);

$filtre = getGet('statut', 'nouvelle');
$statuts = ['nouvelle' => 'Nouvelles', 'traitee' => 'Traitées', 'archivee' => 'Archivées'];
if (!isset($statuts[$filtre])) {
    $filtre = 'nouvelle';
}

$counts = array_fill_keys(array_keys($statuts), 0);
$c = $db->prepare("SELECT statut, COUNT(*) n FROM demandes_rdv WHERE user_id = ? GROUP BY statut");
$c->execute([$userId]);
foreach ($c->fetchAll() as $row) {
    $counts[$row['statut']] = (int) $row['n'];
}

$stmt = $db->prepare("SELECT * FROM demandes_rdv WHERE user_id = ? AND statut = ? ORDER BY created_at DESC LIMIT 200");
$stmt->execute([$userId, $filtre]);
$demandes = $stmt->fetchAll();

$themes = siteThemes() + ['general' => 'Hygiène de vie générale', 'autre' => 'Autre'];
$types = ['premiere' => 'Première séance', 'suivi' => 'Suivi'];

// Règlement à la réservation (lien envoyé avec la confirmation du rendez-vous)
require_once __DIR__ . '/../data/paiements.php';
$payActif = false;
$payPrestations = [];
try {
    $payActif = payPraticienActif(payPraticien($db, $userId));
    $ps = $db->prepare("SELECT id, nom, tarif FROM prestations WHERE user_id = ? AND actif = 1 ORDER BY nom");
    $ps->execute([$userId]);
    $payPrestations = $ps->fetchAll();
} catch (PDOException $e) {
}

$pageStmt = $db->prepare("SELECT publie FROM praticien_pages WHERE user_id = ?");
$pageStmt->execute([$userId]);
$pagePubliee = (int) ($pageStmt->fetchColumn() ?: 0);
?>

<div class="page-header">
    <div>
        <h1>Demandes de RDV</h1>
        <p class="subtitle">Demandes envoyées depuis votre page publique NaturoVisio</p>
    </div>
    <a class="btn btn-secondary" href="<?= url($lecture ? 'abonnement' : 'reservation') ?>">Réservation en ligne : <?= $resaActive ? 'activée' : 'désactivée' ?></a>
</div>

<div class="page-body animate-in">
    <?php $ongletAgenda = 'demandes'; include __DIR__ . '/partials/onglets-agenda.php'; ?>
    <?php if (!$siteOuvert): ?>
        <div class="alert alert-info mb-2"><span>La prise de rendez-vous n'est pas encore ouverte sur naturovisio.fr : vous recevrez des demandes ici dès l'ouverture. Préparez votre page en attendant.</span></div>
    <?php endif; ?>
    <?php if (!$pagePubliee): ?>
        <div class="card mb-2"><div class="card-body">
            Votre page publique n'est pas encore en ligne : <a href="<?= url('ma-page-publique') ?>">configurez-la et publiez-la</a> pour recevoir des demandes.
        </div></div>
    <?php endif; ?>

    <?php if ($aConfirmer): ?>
    <h2 style="font-size:1.15rem;margin:0 0 .6rem">Rendez-vous à confirmer</h2>
    <?php foreach ($aConfirmer as $r): ?>
        <div class="card mb-2">
            <div class="card-header"><h3><?= e(trim($r['resa_prenom'] . ' ' . $r['resa_nom'])) ?></h3><span class="text-muted">Reçu <?= e(timeAgo($r['created_at'])) ?></span></div>
            <div class="card-body">
                <p><strong><?= e(ucfirst(resaQuand($r))) ?></strong><br>
                    <?= e($r['prestation_nom'] . ' · ' . resaDuree((int)$r['duree_minutes']) . ' · ' . resaPrix($r['tarif']) . ' · ' . mb_strtolower(RESA_LIEUX[$r['resa_lieu']] ?? '')) ?><br>
                    <a href="mailto:<?= e($r['resa_email']) ?>"><?= e($r['resa_email']) ?></a><?= $r['resa_telephone'] ? ' · ' . e($r['resa_telephone']) : '' ?></p>
                <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                    <?php if (!$lecture): foreach (['resa-accepter' => ['Accepter', 'btn-primary', ''], 'resa-refuser' => ['Refuser', 'btn-secondary', ' onsubmit="return confirm(\'Refuser ce rendez-vous ? Le client sera prévenu par e-mail.\')"']] as $act => [$lib, $cls, $attr]): ?>
                    <form method="POST" style="display:inline"<?= $attr ?>><input type="hidden" name="action" value="<?= $act ?>"><input type="hidden" name="rdv_id" value="<?= (int)$r['id'] ?>"><button type="submit" class="btn <?= $cls ?> btn-sm"><?= $lib ?></button></form>
                    <?php endforeach; endif; ?>
                    <a class="btn btn-secondary btn-sm" href="<?= url('agenda', ['date' => $r['date_rdv'], 'vue' => 'jour']) ?>">Voir la journée</a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
    <h2 style="font-size:1.15rem;margin:1.4rem 0 .6rem">Demandes sans créneau</h2>
    <?php endif; ?>

    <div class="tabs mb-2">
        <?php foreach ($statuts as $k => $label): ?>
            <a class="tab-btn <?= $filtre === $k ? 'active' : '' ?>" href="<?= url('demandes', ['statut' => $k]) ?>" style="text-decoration:none"><?= e($label) ?> (<?= $counts[$k] ?>)</a>
        <?php endforeach; ?>
    </div>

    <?php if (!$demandes): ?>
        <div class="card"><div class="card-body empty-state">
            <p><?= e(['nouvelle' => 'Aucune nouvelle demande.', 'traitee' => 'Aucune demande traitée.', 'archivee' => 'Aucune demande archivée.'][$filtre]) ?></p>
        </div></div>
    <?php endif; ?>

    <?php foreach ($demandes as $d): $dClient = demandeClient($db, (int)$userId, $d); ?>
        <div class="card mb-2" id="dem-<?= (int)$d['id'] ?>">
            <div class="card-header">
                <h3><?= e($d['prenom'] . ' ' . $d['nom']) ?></h3>
                <span class="text-muted">Reçue <?= e(timeAgo($d['created_at'])) ?></span>
            </div>
            <div class="card-body">
                <p>
                    <strong><?= e(!empty($d['offre']) ? $d['offre'] : ($types[$d['type_seance']] ?? $d['type_seance'])) ?></strong>
                    <?= !empty($d['lieu']) ? ' · ' . ($d['lieu'] === 'cabinet' ? 'au cabinet' : 'en visio') : '' ?>
                    · <?= e($themes[$d['theme']] ?? (string) $d['theme']) ?><br>
                    <strong>Disponibilités :</strong> <?= e($d['disponibilites']) ?><br>
                    <strong>E-mail :</strong> <a href="mailto:<?= e($d['email']) ?>?subject=<?= rawurlencode('Votre demande de séance de naturopathie') ?>"><?= e($d['email']) ?></a>
                    <?php if ($d['telephone']): ?><br><strong>Téléphone :</strong> <?= e($d['telephone']) ?><?php endif; ?>
                </p>
                <?php if ($d['message']): ?>
                    <p style="white-space:pre-line;background:var(--cream-100,#f6f6f2);padding:.8rem;border-radius:8px"><?= e($d['message']) ?></p>
                <?php endif; ?>
                <?php if ($payActif && !$lecture):
                    $payLien = paySeanceLiee($db, $userId, 'demande_id', (int)$d['id']); ?>
                    <div style="border:1px solid var(--cream-200,#eee);border-radius:10px;padding:.75rem;margin-bottom:.75rem">
                        <?php if ($payLien && $payLien['statut'] !== 'annule'): ?>
                            <?= payBlocLien($payLien, $d['email'], ['retour' => 'demandes', 'statut_retour' => $filtre]) ?>
                        <?php else: ?>
                            <form method="POST" class="d-flex gap-1" style="flex-wrap:wrap;align-items:center">
                                <input type="hidden" name="action" value="paiement-demander">
                                <input type="hidden" name="demande_id" value="<?= (int)$d['id'] ?>">
                                <input type="hidden" name="retour" value="demandes">
                                <input type="hidden" name="statut_retour" value="<?= e($filtre) ?>">
                                <span class="text-sm">Règlement à la réservation :</span>
                                <?php if ($payPrestations): ?>
                                    <select name="prestation_id" class="form-control" style="width:auto" aria-label="Prestation">
                                        <?php foreach ($payPrestations as $pr): ?><option value="<?= (int)$pr['id'] ?>" <?= stripos($pr['nom'], $d['type_seance'] === 'suivi' ? 'suivi' : 'bilan') !== false ? 'selected' : '' ?>><?= e($pr['nom']) ?> — <?= e(payEuros((int)round((float)$pr['tarif'] * 100))) ?></option><?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="number" name="montant" class="form-control" style="width:7rem" min="1" step="0.01" placeholder="Montant €" required>
                                <?php endif; ?>
                                <button type="submit" class="btn btn-secondary btn-sm">Créer le lien de règlement</button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
                    <?php if (!$lecture && $d['statut'] === 'nouvelle'): ?>
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="action" value="demande-planifier">
                            <input type="hidden" name="demande_id" value="<?= (int) $d['id'] ?>">
                            <button type="submit" class="btn btn-primary btn-sm" title="Ouvre l'agenda avec la séance et le lieu demandés<?= $dClient ? '' : ' ; la fiche client est créée avec ses coordonnées' ?>">Fixer le rendez-vous</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($dClient): ?>
                        <a class="btn btn-secondary btn-sm" href="<?= url('client-view', ['id' => $dClient]) ?>">Voir sa fiche client</a>
                    <?php elseif (!$lecture): ?>
                        <a class="btn btn-secondary btn-sm" href="<?= url('client-new', ['demande' => $d['id']]) ?>">Créer la fiche client</a>
                    <?php endif; ?>
                    <?php if (!$lecture): foreach (['traitee' => 'Marquer traitée', 'archivee' => 'Archiver', 'nouvelle' => 'Remettre en nouvelle'] as $s => $lib): ?>
                        <?php if ($s !== $d['statut']): ?>
                            <form method="POST" style="display:inline">
                                <input type="hidden" name="action" value="demande-statut">
                                <input type="hidden" name="demande_id" value="<?= (int) $d['id'] ?>">
                                <input type="hidden" name="statut" value="<?= $s ?>">
                                <input type="hidden" name="retour" value="<?= e($filtre) ?>">
                                <button type="submit" class="btn btn-secondary btn-sm"><?= $lib ?></button>
                            </form>
                        <?php endif; ?>
                    <?php endforeach; endif; ?>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<style>
.tabs { display: flex; flex-wrap: wrap; gap: 0.5rem; border-bottom: 2px solid var(--cream-200); }
.tab-btn { padding: 0.7rem 1.2rem; font-weight: 500; color: var(--text-muted); border-bottom: 2px solid transparent; margin-bottom: -2px; }
.tab-btn:hover { color: var(--sage-600); }
.tab-btn.active { color: var(--sage-700); border-bottom-color: var(--sage-500); }
</style>
