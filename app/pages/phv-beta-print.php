<?php
/**
 * PHV bêta : document client imprimable (Imprimer > Enregistrer en PDF).
 * Mise en forme « document cabinet » avec photos et liens produits cliquables.
 */
require_once __DIR__ . '/../data/phv-beta.php';
require_once __DIR__ . '/../data/phv-style.php';

$db = getDB();
if (isset($apercuDemo)) {
    // Aperçu de la mise en page (pages/phv-style-apercu.php) : exemple fictif
    $userId = currentUserId();
    $consultId = 0;
} elseif (isset($programmePartage)) {
    // Programme ouvert par la cliente depuis son lien (pages/programme.php)
    $userId = (int)$programmePartage['user_id'];
    $consultId = (int)$programmePartage['consultation_id'];
} else {
    $userId = currentUserId();
    $consultId = (int)getGet('id');
}
$style = isset($apercuStyle) ? $apercuStyle : phvStyleCharger($db, $userId);
$praticien = phvStylePraticien($db, $userId, $style);
$titres = $style['titres'];

$produits = [];
if (isset($apercuDemo)) {
    $consultation = $apercuDemo['consultation'];
    $contenu = $apercuDemo['contenu'];
    $produits = $apercuDemo['produits'];
} else {
    $consultation = phvBetaConsultation($db, $consultId, $userId);
    if (!$consultation) {
        redirect('consultations');
    }
    $contenu = phvBetaContenu($db, $consultId);
}
$sec = $contenu['sections'];

if ($contenu['produits'] && !isset($apercuDemo)) {
    $ids = array_map(fn($p) => (int)$p['id'], $contenu['produits']);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $st = $db->prepare("SELECT * FROM produits WHERE user_id = ? AND id IN ($in)");
    $st->execute(array_merge([$userId], $ids));
    $parId = [];
    foreach ($st->fetchAll() as $r) {
        $parId[(int)$r['id']] = $r;
    }
    foreach ($contenu['produits'] as $p) {
        if (isset($parId[(int)$p['id']])) {
            $produits[$parId[(int)$p['id']]['categorie']][] = $p + ['row' => $parId[(int)$p['id']]];
        }
    }
}

$age = phvBetaAge($consultation['client_dob'] ?? null);
$entete = array_filter([
    $consultation['client_prenom'],
    $age ? $age . ' ans' : null,
    $consultation['client_profession'] ?: null,
]);

/** Une ligne = une puce ; une ligne finissant par « : » = petit titre. */
function pbListe(string $texte): string
{
    $lignes = array_filter(array_map('trim', preg_split('/\R/u', $texte)), 'strlen');
    if (!$lignes) {
        return '';
    }
    $html = '';
    $ouvert = false;
    foreach ($lignes as $l) {
        $l = ltrim($l, "-•* \t");
        if (mb_substr($l, -1) === ':') {
            if ($ouvert) { $html .= '</ul>'; $ouvert = false; }
            $html .= '<p class="st">' . e($l) . '</p>';
            continue;
        }
        if (!$ouvert) { $html .= '<ul>'; $ouvert = true; }
        $html .= '<li>' . e($l) . '</li>';
    }
    return $html . ($ouvert ? '</ul>' : '');
}
function pbVide(array $sec, array $cles): bool
{
    foreach ($cles as $k) {
        if (trim($sec[$k] ?? '') !== '') {
            return false;
        }
    }
    return true;
}
$titresProduits = ['aroma' => 'Aromathérapie', 'complement' => 'Compléments alimentaires', 'phyto' => 'Phytologie', 'autre' => 'Autres produits'];
$avecProduits = array_filter(array_intersect_key($produits, $titresProduits));
?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>PHV — <?= e($consultation['client_prenom']) ?></title>
<style>
<?= phvStyleCss($style) ?>
</style>
</head>
<body class="m-<?= e($style['modele']) ?> logo-<?= e($style['logo_position']) ?> logo-<?= e($style['logo_taille']) ?>">
<?php if (!isset($apercuDemo)): ?><div class="barre">
    <?php if (!isset($programmePartage) && !isset($apercuDemo)): ?><a href="<?= url('phv-style', ['retour' => $consultId]) ?>">Mise en page</a><a href="<?= url('phv-beta', ['id' => $consultId]) ?>">Modifier</a><?php endif; ?>
    <button type="button" onclick="window.print()">Imprimer / enregistrer en PDF</button>
</div><?php endif; ?>
<?php if (!empty($contenu['ia']['a_verifier'])): ?>
<div style="max-width:210mm;margin:0 auto 1rem;background:#fdecea;border:2px solid #c62828;color:#7f1d1d;padding:.75rem 1rem;border-radius:8px;font-family:sans-serif">
    <strong>BROUILLON RÉDIGÉ PAR L'IA — NON VALIDÉ.</strong> Relisez-le et cochez « J'ai relu et validé » dans le PHV avant de le remettre à la cliente.
</div>
<?php endif; ?>
<div class="page">
    <?= phvStyleEntete($style, $praticien) ?>
    <?php if ($style['citation_afficher'] && $style['citation'] !== ''): ?>
        <p class="citation">« <?= e(preg_replace('/^[\s«»"“”]+|[\s«»"“”]+$/u', '', $style['citation'])) ?> »</p>
        <?php if ($style['citation_auteur'] !== ''): ?><p class="auteur">— <?= e($style['citation_auteur']) ?></p><?php endif; ?>
    <?php endif; ?>
    <p class="cliente">Consultant(e) : <?= e(implode(' — ', $entete)) ?></p>
    <p class="date">Consultation du <?= e(date('d/m/Y', strtotime($consultation['date_consultation']))) ?></p>

    <?php if (!pbVide($sec, ['objectifs'])): ?>
        <h2><?= e($titres['objectifs']) ?></h2><?= pbListe($sec['objectifs']) ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['rappels', 'limiter', 'privilegier'])): ?>
        <h2><?= e($titres['alimentation']) ?></h2>
        <?php if (!pbVide($sec, ['rappels'])): ?><h3>Petit rappel :</h3><?= pbListe($sec['rappels']) ?><?php endif; ?>
        <?php if (!pbVide($sec, ['limiter'])): ?><h3>Aliments à limiter / éviter :</h3><?= pbListe($sec['limiter']) ?><?php endif; ?>
        <?php if (!pbVide($sec, ['privilegier'])): ?><h3>Aliments à privilégier :</h3><?= pbListe($sec['privilegier']) ?><?php endif; ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['menu_petitdej', 'menu_dejeuner', 'menu_collation', 'menu_diner'])): ?>
        <h2><?= e($titres['menu']) ?></h2>
        <?php foreach (['menu_petitdej' => 'Petit-déjeuner', 'menu_dejeuner' => 'Déjeuner', 'menu_collation' => 'Collation', 'menu_diner' => 'Dîner'] as $k => $t): ?>
            <?php if (!pbVide($sec, [$k])): ?><h3><?= e($t) ?> :</h3><?= pbListe($sec[$k]) ?><?php endif; ?>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['activite'])): ?>
        <h2><?= e($titres['activite']) ?></h2><?= pbListe($sec['activite']) ?>
    <?php endif; ?>

    <?php if (!pbVide($sec, ['stress', 'routine_soir'])): ?>
        <h2><?= e($titres['stress']) ?></h2>
        <?= pbListe($sec['stress']) ?>
        <?php if (!pbVide($sec, ['routine_soir'])): ?><h3>Routine du soir :</h3><?= pbListe($sec['routine_soir']) ?><?php endif; ?>
    <?php endif; ?>

    <?php if ($avecProduits): ?><h2><?= e($titres['produits']) ?></h2><?php endif; ?>
    <?php foreach ($titresProduits as $cat => $titre): if (empty($produits[$cat])) { continue; } ?>
        <h3><?= e($titre) ?> :</h3>
        <table>
            <thead><tr><th></th><th>PRODUIT</th><th>POSOLOGIE</th><th>DURÉE / REMARQUES</th></tr></thead>
            <tbody>
            <?php foreach ($produits[$cat] as $p): $r = $p['row']; $img = produitPhotoUrl($r['photo']); ?>
                <tr>
                    <td class="photo"><?php if ($img): ?><img src="<?= e($img) ?>" alt=""><?php endif; ?></td>
                    <td><strong><?= e($r['nom']) ?></strong>
                        <?php if ($r['laboratoire']): ?><br>(<?= e($r['laboratoire']) ?>)<?php endif; ?>
                        <?php if ($r['lien']): ?><br><a href="<?= e($r['lien']) ?>">Voir le produit</a><?php endif; ?>
                    </td>
                    <td><?= nl2br(e($p['posologie'])) ?></td>
                    <td><?= nl2br(e($p['remarques'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endforeach; ?>

    <?php if (!pbVide($sec, ['autres'])): ?>
        <h2><?= e($titres['autres']) ?></h2><?= pbListe($sec['autres']) ?>
    <?php endif; ?>

    <?php if ($style['mot_fin'] !== '' || $style['signature'] !== ''): ?>
        <div class="fin">
            <?php if ($style['mot_fin'] !== ''): ?><p><?= e($style['mot_fin']) ?></p><?php endif; ?>
            <?php if ($style['signature'] !== ''): ?><p class="sign"><?= e($style['signature']) ?></p><?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($style['pied'] !== ''): ?><p class="pied"><?= e($style['pied']) ?></p><?php endif; ?>

    <p class="avert">Ces conseils d'hygiène de vie ne remplacent pas un avis, un diagnostic ou un traitement médical. Ne modifiez jamais un traitement sans l'accord de votre médecin.</p>
</div>
</body>
</html>
