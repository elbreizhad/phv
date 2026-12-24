<?php
/**
 * Page publique de règlement d'une séance (lien envoyé à la cliente, ou
 * ouvert depuis la salle d'attente de la visio). Sans compte.
 * Moyens proposés selon les choix du praticien : carte (Stripe, sur son
 * propre compte), son lien de paiement, virement, règlement au cabinet.
 */
require_once __DIR__ . '/../data/paiements.php';
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$db = getDB();
$token = (string)getGet('t', '');
$erreur = null;
$info = null;
try {
    $pay = paySeanceParToken($db, $token);
} catch (PDOException $e) {
    $pay = null;
}

if ($pay) {
    $p = payPraticien($db, (int)$pay['user_id']);
    $carte = $pay['statut'] === 'a_payer' && payCarteOfferte($p, $pay['contexte']);

    // « Payer par carte » : on ouvre la page de paiement Stripe
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['faire'] ?? '') === 'carte' && $carte) {
        try {
            // page de paiement restée ouverte dans un autre onglet : fermée, jamais deux paiements
            if (payFermerSession($db, $pay)) {
                header('Location: ' . url('payer', ['t' => $token]), true, 303);
                exit;
            }
            header('Location: ' . stripeCheckout($db, $pay), true, 303);
            exit;
        } catch (RuntimeException $e) {
            $erreur = "Le paiement par carte n'a pas pu s'ouvrir. Réessayez dans un instant, ou choisissez un autre moyen.";
        }
    }
    // Retour de Stripe : on vérifie auprès de Stripe avant d'afficher « payé »
    if (getGet('retour') === 'ok' && $pay['statut'] === 'a_payer') {
        try {
            if (stripeVerifierSession($db, $pay, (string)getGet('session', ''))) {
                $pay = paySeanceParToken($db, $token);
            } else {
                $info = 'Votre paiement est en cours de confirmation. Cette page se mettra à jour d\'ici quelques minutes.';
            }
        } catch (RuntimeException $e) {
            $info = 'Votre paiement est en cours de confirmation. Cette page se mettra à jour d\'ici quelques minutes.';
        }
    } elseif (getGet('retour') === 'annule' && $pay['statut'] === 'a_payer') {
        $info = "Paiement non effectué : vous pouvez réessayer ou choisir un autre moyen.";
    }
    $carte = $pay['statut'] === 'a_payer' && payCarteOfferte($p, $pay['contexte']);
    $praticien = trim($pay['praticien_prenom'] . ' ' . $pay['praticien_nom']);
    $modes = array_intersect($p['modes'], payConfig()['modes_autorises']);
    $reference = 'NV-' . str_pad((string)$pay['id'], 5, '0', STR_PAD_LEFT);
    $statuts = payStatuts();
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<title>Régler ma séance</title>
<style>
:root{color-scheme:light dark;--bg:#f4f7f2;--carte:#fff;--txt:#1e2b1b;--doux:#5b6553;--ligne:#e4ebe0;--vert:#4a6741;--vert-txt:#fff;--ok:#2e7d32;--alerte:#a85a3a;--fond-doux:#f8faf7}
@media (prefers-color-scheme:dark){:root{--bg:#141a16;--carte:#202a24;--txt:#e9ede6;--doux:#aab6ac;--ligne:#334038;--vert:#8fc3a0;--vert-txt:#10170f;--ok:#8fc3a0;--alerte:#e3936f;--fond-doux:#1b231e}}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--txt);font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",Inter,sans-serif;padding:24px 16px 40px}
main{max-width:520px;margin:0 auto}
h1{font-family:"Playfair Display",Georgia,serif;font-size:26px;margin:0 0 4px}
.sous{color:var(--doux);margin:0 0 16px}
.carte{background:var(--carte);border:1px solid var(--ligne);border-radius:16px;padding:18px;margin:12px 0}
.montant{font:700 34px/1.1 "Playfair Display",Georgia,serif;margin:6px 0 2px}
.lib{color:var(--doux)}
.badge{display:inline-block;font-size:13px;font-weight:700;padding:3px 10px;border-radius:999px;background:var(--fond-doux)}
.badge.ok{color:var(--ok)}
h2{font-size:17px;margin:0 0 8px}
p{margin:0 0 8px}
.btn{display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-height:50px;border:0;border-radius:12px;font:inherit;font-weight:700;cursor:pointer;text-decoration:none;background:var(--vert);color:var(--vert-txt)}
.btn.sec{background:var(--fond-doux);color:var(--txt);border:1px solid var(--ligne)}
.petit{font-size:13px;color:var(--doux);margin-top:8px}
dl{display:grid;grid-template-columns:auto 1fr;gap:4px 12px;margin:0}
dt{color:var(--doux)}dd{margin:0;font-weight:600;word-break:break-all}
.copier{font:inherit;font-size:13px;border:1px solid var(--ligne);background:none;color:var(--vert);border-radius:8px;padding:2px 8px;margin-left:6px;cursor:pointer}
.msg{border-radius:12px;padding:12px 14px;margin:12px 0;background:var(--fond-doux);border:1px solid var(--ligne)}
.msg.err{border-color:var(--alerte);color:var(--alerte)}
.instr{white-space:pre-wrap}
</style>
</head>
<body>
<main>
<?php if (!$pay): ?>
    <h1>Lien inconnu</h1>
    <p class="sous">Ce lien de règlement n'existe pas ou n'est plus valable. Demandez un nouveau lien à votre naturopathe.</p>
<?php else: ?>
    <h1><?= ['a_payer' => 'Régler ma séance', 'paye' => 'Séance réglée', 'rembourse' => 'Séance remboursée'][$pay['statut']] ?? 'Rien à régler' ?></h1>
    <p class="sous">avec <?= e($praticien) ?>, naturopathe</p>

    <?php if ($erreur): ?><div class="msg err" role="alert"><?= e($erreur) ?></div><?php endif; ?>
    <?php if ($info): ?><div class="msg" role="status"><?= e($info) ?></div><?php endif; ?>

    <div class="carte">
        <div class="lib"><?= e($pay['libelle']) ?></div>
        <div class="montant"><?= e(payEuros((int)$pay['montant_cents'])) ?></div>
        <span class="badge<?= $pay['statut'] === 'paye' ? ' ok' : '' ?>"><?= $pay['statut'] === 'paye' ? '✓ ' : '' ?><?= e($statuts[$pay['statut']][0] ?? $pay['statut']) ?></span>
        <?php if ($pay['statut'] === 'annule'): ?>
            <p style="margin-top:12px">Cette demande de règlement est annulée : vous n'avez rien à régler ici. En cas de doute, contactez votre naturopathe.</p>
        <?php endif; ?>
        <?php if ($pay['statut'] === 'paye'): ?>
            <p style="margin-top:12px">Merci ! Votre règlement est bien reçu<?= $pay['payee_at'] ? ' le ' . e(date('d/m/Y', strtotime($pay['payee_at']))) : '' ?>. <?= $pay['contexte'] === 'avant_visio' ? 'Vous pouvez revenir à la salle d\'attente.' : 'Vous pouvez fermer cette page.' ?></p>
        <?php endif; ?>
    </div>

    <?php if ($pay['statut'] === 'a_payer'): ?>
        <?php if (!$modes && !$carte): ?>
            <div class="carte"><p>Votre naturopathe vous indiquera comment régler la séance.</p></div>
        <?php endif; ?>

        <?php if ($carte): ?>
        <div class="carte">
            <h2>💳 Carte bancaire</h2>
            <form method="POST" action="<?= e(url('payer', ['t' => $pay['token']])) ?>">
                <input type="hidden" name="faire" value="carte">
                <button type="submit" class="btn">Payer <?= e(payEuros((int)$pay['montant_cents'])) ?> par carte</button>
            </form>
            <p class="petit">Paiement sécurisé par Stripe, directement à votre naturopathe. Apple Pay et Google Pay acceptés selon votre appareil.</p>
        </div>
        <?php endif; ?>

        <?php if (in_array('lien', $modes, true) && $p['lien']): ?>
        <div class="carte">
            <h2>🔗 Paiement en ligne</h2>
            <a class="btn<?= $carte ? ' sec' : '' ?>" href="<?= e($p['lien']) ?>" target="_blank" rel="noopener noreferrer">Ouvrir la page de paiement</a>
            <p class="petit">Indiquez la référence <strong><?= e($reference) ?></strong> si on vous la demande.</p>
        </div>
        <?php endif; ?>

        <?php if (in_array('virement', $modes, true) && $p['iban']): ?>
        <div class="carte">
            <h2>🏦 Virement</h2>
            <dl>
                <dt>Bénéficiaire</dt><dd><?= e($p['titulaire']) ?></dd>
                <dt>IBAN</dt><dd><span id="iban"><?= e(trim(chunk_split($p['iban'], 4, ' '))) ?></span><button type="button" class="copier" data-copier="<?= e($p['iban']) ?>">Copier</button></dd>
                <?php if ($p['bic']): ?><dt>BIC</dt><dd><?= e($p['bic']) ?></dd><?php endif; ?>
                <dt>Montant</dt><dd><?= e(payEuros((int)$pay['montant_cents'])) ?></dd>
                <dt>Référence</dt><dd><?= e($reference) ?><button type="button" class="copier" data-copier="<?= e($reference) ?>">Copier</button></dd>
            </dl>
            <p class="petit">Votre naturopathe confirmera la réception du virement.</p>
        </div>
        <?php endif; ?>

        <?php if (in_array('sur_place', $modes, true)): ?>
        <div class="carte">
            <h2>🏠 Au cabinet</h2>
            <p>Vous pouvez aussi régler lors d'une séance au cabinet<?php
                $moy = array_map(fn($k) => mb_strtolower(payMoyensCabinet()[$k] ?? $k), $p['cabinet']);
                echo $moy ? ' : ' . e(implode(', ', $moy)) : ''; ?>.</p>
        </div>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($p['instructions'] !== ''): ?>
        <div class="carte"><p class="instr"><?= e($p['instructions']) ?></p></div>
    <?php endif; ?>
<?php endif; ?>
<p style="text-align:center;font-size:.85rem;margin:1.2rem 0"><?= lienDonneesClient('color:inherit') ?></p>
</main>
<script>
document.querySelectorAll('[data-copier]').forEach(b=>b.addEventListener('click',()=>{
  const t=b.dataset.copier;
  (navigator.clipboard?navigator.clipboard.writeText(t):Promise.reject()).then(()=>{b.textContent='Copié ✓'},()=>{prompt('À copier :',t)});
}));
<?php if ($pay && $pay['statut'] === 'a_payer' && getGet('retour') === 'ok'): ?>
setTimeout(()=>location.replace(<?= json_encode(url('payer', ['t' => $pay['token']])) ?>),15000);
<?php endif; ?>
</script>
</body>
</html>
