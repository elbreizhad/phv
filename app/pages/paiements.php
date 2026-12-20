<?php
/**
 * Paramètres > Paiements : le praticien choisit comment ses clientes le
 * règlent, et s'inscrit chez Stripe pour la carte en ligne.
 */
require_once __DIR__ . '/../data/paiements.php';

$db = getDB();
$userId = currentUserId();
$cfg = payConfig();
$modes = payModes();
$autorises = $cfg['modes_autorises'];
$stripeDispo = payStripeDispo();
$schemaOk = true;
$p = null;
$msgRetour = null;   // message affiché sur cette page (le flash ne s'afficherait qu'à la suivante)
try {
    // retour de Stripe : on relit l'état du compte tout de suite
    if (in_array(getGet('stripe'), ['retour', 'relancer'], true) && $stripeDispo) {
        try {
            $p = stripeActualiser($db, $userId);
        } catch (RuntimeException $e) {
            $msgRetour = ['error', $e->getMessage()];
        }
        if (getGet('stripe') === 'retour' && $p) {
            $msgRetour = $p['pret'] ? ['success', 'Votre compte Stripe est prêt : vos clientes peuvent payer par carte.']
                : ['info', 'Inscription Stripe enregistrée. Stripe vérifie encore vos informations : l\'état se mettra à jour tout seul.'];
        }
        if (getGet('stripe') === 'relancer') {
            $msgRetour = ['warning', "Le lien d'inscription Stripe a expiré : cliquez sur « Reprendre mon inscription Stripe »."];
        }
    }
    $p ??= payPraticien($db, $userId);
    $st = $db->prepare("SELECT nom, tarif, duree_minutes FROM prestations WHERE user_id = ? AND actif = 1 ORDER BY nom");
    $st->execute([$userId]);
    $prestations = $st->fetchAll();
    $st = $db->prepare("SELECT p.*, c.prenom AS c_prenom, c.nom AS c_nom, d.prenom AS d_prenom, d.nom AS d_nom, COALESCE(c.email, d.email, p.email) AS email_cliente
        FROM paiements_seance p LEFT JOIN clients c ON c.id = p.client_id LEFT JOIN demandes_rdv d ON d.id = p.demande_id
        WHERE p.user_id = ? ORDER BY p.id DESC LIMIT 50");
    $st->execute([$userId]);
    $reglements = $st->fetchAll();
} catch (PDOException $e) {
    $schemaOk = false;
}
$coche = fn(string $m) => in_array($m, $p['modes'] ?? [], true);
$pct = fn(float $v) => str_replace('.', ',', (string)$v) . ' %';
$euros = fn($v) => number_format((float)$v, 2, ',', ' ') . ' €';
?>

<div class="page-header">
    <div>
        <h1>Paiements</h1>
        <p class="subtitle">Choisissez comment vos clientes vous règlent : vous pouvez en proposer plusieurs, elles choisiront</p>
    </div>
</div>

<div class="page-body animate-in">
    <?= aidePage('paiements', 'À quoi sert cette page ?', "<p>Choisissez comment vos clients peuvent vous <strong>régler</strong> : sur place, par virement, ou par carte bancaire en ligne.</p><ul><li>Pour la carte, l'appli vous guide pour ouvrir un compte Stripe (le service de paiement) : l'argent arrive directement sur votre compte bancaire.</li><li>Une fois activé, vous pouvez envoyer une demande de règlement à la fin d'une séance ou avec une facture.</li></ul>") ?>
<?php if ($msgRetour): ?>
    <div class="alert alert-<?= e($msgRetour[0]) ?> mb-2"><?= e($msgRetour[1]) ?></div>
<?php endif; ?>
<?php if (!$schemaOk): ?>
    <div class="alert alert-warning mb-2">Les paiements ne sont pas encore installés sur le serveur : l'administrateur doit lancer le déploiement.</div>
<?php elseif (!$autorises): ?>
    <div class="alert alert-info mb-2">Les paiements ne sont pas encore ouverts par l'administrateur.</div>
<?php else: ?>
    <form method="POST" action="<?= url('paiements') ?>" autocomplete="off">
        <input type="hidden" name="action" value="paiements-save">

        <?php if (in_array('stripe', $autorises, true)): ?>
        <div class="card mb-2" id="stripe">
            <div class="card-header"><h3>💳 <?= e($modes['stripe'][0]) ?></h3></div>
            <div class="card-body">
                <label style="display:flex;gap:.5rem;align-items:flex-start;cursor:pointer;margin-bottom:.75rem">
                    <input type="checkbox" name="modes[]" value="stripe" <?= $coche('stripe') ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                    <span><strong>Proposer le paiement par carte</strong> — <?= e($modes['stripe'][1]) ?></span>
                </label>

                <?php if (!$stripeDispo): ?>
                    <p class="text-muted" style="margin:0">Le paiement par carte n'est pas encore activé par l'administrateur. Vous pouvez déjà le cocher : il apparaîtra dès qu'il le sera.</p>
                <?php else: ?>
                    <div style="background:var(--sage-50,#f4f7f2);border-radius:10px;padding:1rem;margin-bottom:1rem">
                        <?php if ($p['pret']): ?>
                            <p style="margin:0 0 .5rem"><span class="badge badge-success">✓ Prêt à encaisser</span>
                                <?php if ($cfg['mode'] === 'test'): ?><span class="badge badge-info">mode test</span><?php endif; ?></p>
                            <p class="text-sm" style="margin:0">Votre compte Stripe est actif. Les paiements arrivent sur ce compte, puis sur votre banque. Vous gérez vos remboursements et virements depuis <a href="https://dashboard.stripe.com/" target="_blank" rel="noopener">votre tableau de bord Stripe</a>.</p>
                        <?php elseif ($p['compte'] && $p['infos_ok']): ?>
                            <p style="margin:0 0 .5rem"><span class="badge badge-warning">En vérification chez Stripe</span></p>
                            <p class="text-sm" style="margin:0 0 .75rem">Vos informations sont envoyées. Stripe vérifie votre identité (souvent quelques minutes, parfois un ou deux jours).<?= $p['a_fournir'] ? ' Stripe attend encore ' . (int)$p['a_fournir'] . ' information(s).' : '' ?></p>
                        <?php elseif ($p['compte']): ?>
                            <p style="margin:0 0 .5rem"><span class="badge badge-warning">Inscription à terminer</span></p>
                            <p class="text-sm" style="margin:0 0 .75rem">Votre compte Stripe est créé, mais il manque des informations (identité, IBAN…).</p>
                        <?php else: ?>
                            <p class="text-sm" style="margin:0 0 .75rem">Pour encaisser par carte, créez votre compte Stripe (gratuit, environ 10 minutes) : pièce d'identité, numéro SIRET et IBAN à portée de main. Le compte est à votre nom : NaturoVisio n'a jamais accès à votre argent.</p>
                        <?php endif; ?>
                        <?php if (!$p['pret'] || $p['a_fournir']): ?>
                            <button type="submit" class="btn btn-primary btn-sm" name="action" value="stripe-connect" formnovalidate>
                                <?= $p['compte'] ? 'Reprendre mon inscription Stripe' : 'Créer mon compte Stripe' ?></button>
                        <?php endif; ?>
                        <?php if ($p['compte']): ?>
                            <button type="submit" class="btn btn-outline btn-sm" name="action" value="stripe-actualiser" formnovalidate>Actualiser l'état</button>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Quand vos clientes peuvent-elles payer par carte ?</label>
                        <?php foreach (payMoments() as $k => [$lib, $desc]): ?>
                            <label style="display:flex;gap:.5rem;align-items:flex-start;margin:.35rem 0;cursor:pointer">
                                <input type="checkbox" name="moments[]" value="<?= e($k) ?>" <?= in_array($k, $p['moments'], true) ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                                <span><strong><?= e($lib) ?></strong> — <?= e($desc) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="form-hint" style="margin:0">Frais : Stripe prélève environ 1,5 % + 0,25 € par carte européenne<?php if ($cfg['commission_site'] > 0 || $cfg['commission_autres'] > 0): ?>, et NaturoVisio <?= e($pct($cfg['commission_site'])) ?> sur les clientes venues par naturovisio.fr<?= $cfg['commission_autres'] > 0 ? ', ' . e($pct($cfg['commission_autres'])) . ' sur vos autres clientes' : ' (rien sur vos propres clientes)' ?><?php endif; ?>. Le reste arrive sur votre compte.</p>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (in_array('lien', $autorises, true)): ?>
        <div class="card mb-2">
            <div class="card-header"><h3>🔗 <?= e($modes['lien'][0]) ?></h3></div>
            <div class="card-body">
                <label style="display:flex;gap:.5rem;align-items:flex-start;cursor:pointer;margin-bottom:.75rem">
                    <input type="checkbox" name="modes[]" value="lien" <?= $coche('lien') ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                    <span><strong>Proposer mon lien</strong> — <?= e($modes['lien'][1]) ?></span>
                </label>
                <div class="form-group" style="margin:0">
                    <label class="form-label">Adresse du lien</label>
                    <input type="url" name="lien_paiement" class="form-control" style="max-width:520px" value="<?= e($p['lien']) ?>" placeholder="https://…">
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if (in_array('virement', $autorises, true)): ?>
        <div class="card mb-2">
            <div class="card-header"><h3>🏦 <?= e($modes['virement'][0]) ?></h3></div>
            <div class="card-body">
                <label style="display:flex;gap:.5rem;align-items:flex-start;cursor:pointer;margin-bottom:.75rem">
                    <input type="checkbox" name="modes[]" value="virement" <?= $coche('virement') ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                    <span><strong>Proposer le virement</strong> — <?= e($modes['virement'][1]) ?></span>
                </label>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Titulaire du compte</label>
                        <input type="text" name="virement_titulaire" class="form-control" maxlength="140" value="<?= e($p['titulaire']) ?>"></div>
                    <div class="form-group"><label class="form-label">IBAN</label>
                        <input type="text" name="virement_iban" class="form-control" maxlength="42" value="<?= e(trim(chunk_split($p['iban'], 4, ' '))) ?>" placeholder="FR76 …"></div>
                    <div class="form-group"><label class="form-label">BIC <span class="text-muted">(facultatif)</span></label>
                        <input type="text" name="virement_bic" class="form-control" maxlength="11" value="<?= e($p['bic']) ?>"></div>
                </div>
                <p class="form-hint" style="margin:0">Montré à la cliente avec le montant et la référence de sa séance. Pensez à pointer les virements reçus sur vos factures.</p>
            </div>
        </div>
        <?php endif; ?>

        <?php if (in_array('sur_place', $autorises, true)): ?>
        <div class="card mb-2">
            <div class="card-header"><h3>🏠 <?= e($modes['sur_place'][0]) ?></h3></div>
            <div class="card-body">
                <label style="display:flex;gap:.5rem;align-items:flex-start;cursor:pointer;margin-bottom:.75rem">
                    <input type="checkbox" name="modes[]" value="sur_place" <?= $coche('sur_place') ? 'checked' : '' ?> style="width:20px;height:20px;margin-top:.15rem">
                    <span><strong>Accepter le règlement au cabinet</strong> — <?= e($modes['sur_place'][1]) ?></span>
                </label>
                <div class="d-flex gap-1" style="flex-wrap:wrap">
                    <?php foreach (payMoyensCabinet() as $k => $lib): ?>
                        <label style="display:flex;gap:.4rem;align-items:center;cursor:pointer;border:1px solid var(--border,#e2e8f0);border-radius:8px;padding:.4rem .7rem">
                            <input type="checkbox" name="cabinet[]" value="<?= e($k) ?>" <?= in_array($k, $p['cabinet'], true) ? 'checked' : '' ?>> <?= e($lib) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="card mb-2">
            <div class="card-header"><h3>Pour vos clientes</h3></div>
            <div class="card-body">
                <div class="form-group">
                    <label class="form-label">Message affiché avec les moyens de paiement <span class="text-muted">(facultatif)</span></label>
                    <textarea name="instructions" class="form-control" rows="3" maxlength="1000" placeholder="Ex. : le règlement se fait avant la séance. Annulation gratuite jusqu'à 24 h avant."><?= e($p['instructions']) ?></textarea>
                </div>
                <p class="form-label" style="margin-bottom:.35rem">Vos tarifs</p>
                <?php if ($prestations): ?>
                    <ul style="margin:0 0 .5rem;padding-left:1.2rem">
                        <?php foreach ($prestations as $pr): ?>
                            <li><?= e($pr['nom']) ?> — <strong><?= e($euros($pr['tarif'])) ?></strong><?= $pr['duree_minutes'] ? ' (' . (int)$pr['duree_minutes'] . ' min)' : '' ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php else: ?>
                    <p class="text-muted" style="margin:0 0 .5rem">Aucune prestation active : le montant à payer vient de vos prestations.</p>
                <?php endif; ?>
                <p class="form-hint" style="margin:0">Les montants viennent de vos prestations : <a href="<?= e(url('parametres')) ?>">Paramètres › onglet Prestations</a>.</p>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Enregistrer mes moyens de paiement</button>
    </form>

    <div class="card mb-2" id="suivi" style="margin-top:1.5rem">
        <div class="card-header"><h3>Suivi des règlements</h3></div>
        <div class="card-body">
            <?php if (empty($reglements)): ?>
                <p class="text-muted" style="margin:0">Aucun règlement demandé pour l'instant. Vous pouvez en demander un depuis la visio (salle d'attente), une facture ou une demande de rendez-vous.</p>
            <?php else: ?>
                <?php foreach ($reglements as $r):
                    $qui = trim(($r['c_prenom'] ?? $r['d_prenom'] ?? '') . ' ' . ($r['c_nom'] ?? $r['d_nom'] ?? '')); ?>
                    <div style="border-top:1px solid var(--cream-200,#eee);padding:.75rem 0">
                        <p class="text-sm text-muted" style="margin:0 0 .25rem"><?= e(date('d/m/Y', strtotime($r['created_at']))) ?><?= $qui !== '' ? ' · ' . e($qui) : '' ?>
                            · <?= e(payMoments()[$r['contexte']][0] ?? $r['contexte']) ?><?= $r['origine'] === 'site' ? ' · venue par le site' : '' ?>
                            <?= $r['commission_cents'] > 0 && $r['statut'] === 'paye' ? ' · commission ' . e(payEuros((int)$r['commission_cents'])) : '' ?></p>
                        <?= payBlocLien($r, $r['email_cliente'] ?: null, ['retour' => 'paiements']) ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
</div>
