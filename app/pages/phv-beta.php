<?php
/**
 * PHV : édition au format « document cabinet » (remplace l'ancien PHV de l'étape 6).
 */
require_once __DIR__ . '/../data/phv-beta.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getGet('id');

try {
    $consultation = phvBetaConsultation($db, $consultId, $userId);
    if (!$consultation) {
        flashSet('error', 'Consultation introuvable.');
        redirect('consultations');
    }
    // La bibliothèque se relie à ce PHV (bandeau, alertes selon la cliente, « Ajouter au PHV »)
    require_once __DIR__ . '/../data/biblio-reliee.php';
    brDefinirPhvEnCours($consultId);
    $contenu = phvBetaContenu($db, $consultId);
    $partage = null;
    try {
        $st = $db->prepare("SELECT partage_token, partage_at FROM phv_beta WHERE consultation_id = ? AND user_id = ?");
        $st->execute([$consultId, $userId]);
        $partage = $st->fetch() ?: null;
    } catch (PDOException $e) {
        $partage = false; // colonnes créées au prochain déploiement
    }
} catch (PDOException $e) {
    echo '<div class="page-body"><div class="card"><div class="card-body">Le PHV sera disponible après le prochain déploiement (tables à créer).</div></div></div>';
    return;
}

[$texte, $liees] = phvBetaTexteConsultation($db, $consultation);
$suggestions = phvBetaSuggestFiches($texte, $liees);
$toutesFiches = getFichesPathologies();
$categories = produitCategories();

$catalogue = [];
try {
    $st = $db->prepare("SELECT id, nom, laboratoire, categorie, posologie, duree, photo, fiches FROM produits WHERE user_id = ? AND actif = 1 ORDER BY categorie, nom");
    $st->execute([$userId]);
    foreach ($st->fetchAll() as $p) {
        $catalogue[(int)$p['id']] = [
            'id' => (int)$p['id'], 'nom' => $p['nom'], 'labo' => (string)$p['laboratoire'], 'cat' => $p['categorie'],
            'poso' => (string)$p['posologie'], 'duree' => (string)$p['duree'], 'img' => produitPhotoUrl($p['photo']),
            'fiches' => $p['fiches'] ? (json_decode($p['fiches'], true) ?: []) : [],
        ];
    }
} catch (PDOException $e) {
}

// Données des fiches utiles au navigateur (insertion dans les sections)
$fichesJs = [];
foreach ($toutesFiches as $f) {
    $d = ['nom' => $f['nom'], 'idees' => trim(($f['complements'] ? 'Compléments : ' . $f['complements'] . "\n" : '') . ($f['phytotherapie'] ? 'Phyto : ' . $f['phytotherapie'] . "\n" : '') . ($f['aromatherapie'] ? 'Aroma : ' . $f['aromatherapie'] . "\n" : '') . ($f['notes'] ? 'Notes : ' . $f['notes'] : ''))];
    foreach (phvBetaFicheMap() as $champ => $sec) {
        $d[$sec] = (string)($f[$champ] ?? '');
    }
    $fichesJs[$f['nom']] = $d;
}
$jsonOpts = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

require_once __DIR__ . '/../data/recherche.php';
$rqSections = [];
foreach (phvBetaSections() as $k => [$titre, $sous]) {
    $rqSections[$k] = $sous ? $titre . ' — ' . $sous : $titre;
}

// Modules du document (ordre, titres, blocs libres) et façon de rédiger
require_once __DIR__ . '/../data/phv-style.php';
$titresStyle = phvStyleCharger($db, $userId)['titres'];
$groupes = phvBetaGroupes();
$icones = ['objectifs' => '🎯', 'alimentation' => '🥗', 'menu' => '🍽️', 'activite' => '🚶', 'stress' => '🌿', 'produits' => '💊', 'autres' => '✨'];
$modulesStd = [];
foreach ($groupes as $cle => $_) {
    $modulesStd[$cle] = ['titre' => $titresStyle[$cle] ?? $cle, 'ico' => $icones[$cle] ?? '•'];
}
$modules = $contenu['modules'];
$modeEditeur = in_array($contenu['mode'] ?? '', ['classique', 'constructeur'], true) ? $contenu['mode'] : phvBetaModeDefaut($db, $userId);

// Notes et fiches de la consultation bêta (écran de séance), s'il y en a une
$seance = null;
try {
    $st = $db->prepare("SELECT * FROM consultation_beta WHERE consultation_id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    if ($row = $st->fetch()) {
        $seance = ['notes' => json_decode((string)$row['notes'], true) ?: [], 'fiches' => json_decode((string)$row['fiches_retenues'], true) ?: [],
            'ressources' => json_decode((string)($row['ressources_retenues'] ?? ''), true) ?: []];
    }
} catch (PDOException $e) {
}
// Notés en séance (« Retenir ») : rappelés dans la recherche du PHV tant qu'ils n'y sont pas
$rqRappels = [];
if ($seance) {
    $clesFiches = [];
    foreach (fbListe('pathologie', $userId) as $cleF => $f) {
        $clesFiches[$f['nom']] = $cleF;
    }
    foreach ($seance['fiches'] as $nomF) {
        if (isset($clesFiches[$nomF])) {
            $rqRappels[] = ['type' => 'fiche', 'cle' => $clesFiches[$nomF], 'nom' => $nomF];
        }
    }
    $mmToutes = mmListe();
    foreach ($seance['ressources'] as $r) {
        if (isset($mmToutes[$r['cle'] ?? ''])) {
            $rqRappels[] = ['type' => 'ressource', 'cle' => $r['cle'], 'nom' => $mmToutes[$r['cle']]['nom']];
        }
    }
}
?>
<style>
.pb-grid{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:1.25rem;align-items:start}
@media(max-width:1100px){.pb-grid{grid-template-columns:minmax(0,1fr)}}
.pb-side{position:sticky;top:1rem;display:flex;flex-direction:column;gap:1rem}
@media(max-width:1100px){.pb-side{position:static}}
.pb-sec textarea{min-height:90px;font-size:.95rem;line-height:1.5}
.pb-sec h4{margin:1rem 0 .35rem;font-size:.95rem}
.pb-fiche{border:1px solid var(--border-color,#e5e7eb);border-radius:10px;padding:.6rem .75rem;margin-bottom:.5rem}
.pb-fiche.on{border-color:var(--primary,#2d5a3d);box-shadow:0 0 0 1px var(--primary,#2d5a3d) inset}
.pb-fiche label{display:flex;gap:.5rem;align-items:flex-start;font-weight:600;font-size:.9rem;cursor:pointer}
.pb-fiche small{display:block;color:#6b7280;font-weight:400}
.pb-fiche .pb-acts{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.4rem}
.pb-prodsugg{display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.35rem}
.pb-chip{font-size:.78rem;border:1px solid #d1d5db;background:#f6f8f5;border-radius:999px;padding:.15rem .6rem;cursor:pointer}
.pb-table{width:100%;border-collapse:collapse;font-size:.9rem}
.pb-table td,.pb-table th{border-bottom:1px solid #eef0ee;padding:.45rem;vertical-align:top;text-align:left}
.pb-table img{width:44px;height:44px;object-fit:contain;border-radius:6px;background:#f5f7f4}
.pb-table input{width:100%}
.pb-idees{white-space:pre-wrap;font-size:.8rem;color:#4b5563;background:#f8faf7;border-radius:8px;padding:.5rem;margin-top:.4rem;max-height:180px;overflow:auto}
/* ---- blocs du document : mode classique / constructeur ---- */
.pb-barre-mode .card-body{display:flex;flex-wrap:wrap;gap:.5rem 1rem;align-items:center}
.pb-seg{display:inline-flex;border:1px solid #cfd8cc;border-radius:10px;overflow:hidden;flex:none}
.pb-seg button{border:0;background:#fff;padding:.5rem .9rem;min-height:44px;font-weight:600;cursor:pointer;color:inherit}
.pb-seg button+button{border-left:1px solid #cfd8cc}
.pb-seg button[aria-pressed=true]{background:var(--primary,#2d5a3d);color:#fff}
.pb-expl{flex:1 1 260px;margin:0}
.pb-mod .card-body,.pb-mod-corps{padding:0 1.1rem 1rem}
.pb-mod-tete{display:flex;flex-wrap:wrap;align-items:center;gap:.4rem .6rem;padding:.8rem 1.1rem .4rem}
.pb-mod-tete h3{margin:0;color:var(--primary,#2d5a3d);font-size:1.1rem;flex:1 1 auto}
.pb-ico{font-size:1.15rem;flex:none}
.pb-t-edit,.pb-t-libre{flex:1 1 200px;font-weight:600}
h3.pb-t-libre{flex:1 1 auto}
.pb-mod-corps h4{margin:.8rem 0 .3rem;font-size:.95rem}
.pb-mod-corps textarea{min-height:90px;font-size:.95rem;line-height:1.5}
.pb-outils{display:none;gap:.3rem;flex-wrap:wrap}
.pb-note-masque{display:none;font-size:.8rem;font-weight:700;background:#f1f1ef;color:#555;border-radius:999px;padding:.1rem .6rem}
.pb-masque .pb-note-masque{display:inline-block}
.pb-masque{opacity:.7}
.pb-masque .pb-mod-corps{display:none}
.pb-l-afficher{display:none}.pb-masque .pb-l-afficher{display:inline}.pb-masque .pb-l-masquer{display:none}
.pb-expl[data-pour]{display:none}
.pb-palette{display:none}
.pb-palette [hidden]{display:none!important}
.pb-palette .card-body{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center}
/* classique : parties fixes, titre non modifiable, blocs libres en bas */
.pb-m-classique .pb-expl[data-pour=classique]{display:block}
.pb-m-classique .pb-t-edit{display:none}
.pb-m-classique .pb-libre .pb-outils{display:flex}
.pb-m-classique .pb-libre .pb-o-dep{display:none}
.pb-m-classique .pb-masque .pb-outils{display:flex}
.pb-m-classique .pb-masque .pb-o-dep{display:none}
.pb-m-classique .pb-autres .pb-mod{box-shadow:none;border:1px solid #e5e7eb}
/* constructeur : le document se compose bloc par bloc */
.pb-m-constructeur .pb-expl[data-pour=constructeur]{display:block}
.pb-m-constructeur .pb-palette{display:block}
.pb-m-constructeur .pb-autres{display:none}
.pb-m-constructeur .pb-t-fixe{display:none}
.pb-m-constructeur .pb-outils{display:flex}
.pb-m-constructeur #pbMods{background:#fffdf9;border:1px solid #e8e1d2;border-radius:12px;padding:.8rem;box-shadow:0 8px 30px rgba(60,45,20,.08)}
.pb-m-constructeur .pb-mod{border:1.5px dashed transparent;box-shadow:none;background:transparent;margin-bottom:.4rem}
.pb-m-constructeur .pb-mod:hover,.pb-m-constructeur .pb-mod:focus-within{border-color:#d9cfbb;background:#fff}
.pb-m-constructeur .pb-mod.pb-flash{animation:pbFlash 1.2s}
@keyframes pbFlash{0%{background:#fff3c4}100%{background:#fff}}
.pb-autres:not(:has(#pbAutresListe .pb-mod)) #pbAutresListe{display:none}
.pb-beta{display:inline-block;font-size:.72rem;font-weight:700;background:#fff1e3;color:#8a3a0f;border-radius:999px;padding:.1rem .55rem;vertical-align:middle;margin-left:.4rem}
</style>

<div class="page-header">
    <div>
        <h1>Programme d'hygiène de vie</h1>
        <p class="subtitle"><?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?> · consultation du <?= e(date('d/m/Y', strtotime($consultation['date_consultation']))) ?></p>
    </div>
    <div class="d-flex gap-1" style="flex-wrap:wrap">
        <?php if ($seance): ?>
            <a href="<?= url('consultation-beta', ['id' => $consultId]) ?>" class="btn btn-secondary">← Notes de séance</a>
        <?php else: ?>
            <a href="<?= url('consultation-step6', ['id' => $consultId]) ?>" class="btn btn-secondary">Ancien PHV</a>
        <?php endif; ?>
        <?php if (!$contenu['nouveau']): ?>
            <a href="<?= url('phv-beta-print', ['id' => $consultId]) ?>" class="btn btn-terra" target="_blank" rel="noopener">Aperçu / PDF</a>
        <?php endif; ?>
        <a href="<?= url('phv-style', ['retour' => $consultId]) ?>" class="btn btn-outline" title="Modèle, logo, couleurs du document remis à la cliente">Mise en page</a>
        <?php require_once __DIR__ . '/../data/formules.php'; if (!$contenu['nouveau'] && (isAdmin() || formuleAuMoins((int)$userId, 'pro'))): ?>
            <a href="<?= url('ressources', ['tiroir' => 1]) ?>" class="btn btn-outline" title="Contre-indications selon la fiche de la cliente, posologies, formulations. Enregistrez d'abord vos modifications.">Vérifier</a>
        <?php endif; ?>
    </div>
</div>

<div class="page-body animate-in">
    <?php if (!$contenu['nouveau'] && $partage !== false):
        require_once __DIR__ . '/../data/questionnaires.php'; // appUrlAbsolue()
        $stc = $db->prepare("SELECT email, telephone FROM clients WHERE id = ? AND user_id = ?");
        $stc->execute([(int)$consultation['client_id'], $userId]);
        $coord = $stc->fetch() ?: [];
        $lienProg = !empty($partage['partage_token']) ? appUrlAbsolue() . '/index.php?page=programme&t=' . $partage['partage_token'] : '';
        $message = 'Bonjour ' . $consultation['client_prenom'] . ", voici votre programme d'hygiène de vie, à garder sous la main :\n" . $lienProg;
        $aVerifier = !empty($contenu['ia']['a_verifier']); ?>
        <div class="card mb-2" style="border:2px solid <?= $lienProg ? '#7d9b6f' : '#e5a87a' ?>"><div class="card-body" style="display:flex;flex-wrap:wrap;gap:.6rem 1rem;align-items:center">
            <?php if ($lienProg): ?>
                <div style="flex:1;min-width:240px"><strong>Programme envoyable à la cliente</strong>
                    <span class="text-sm text-muted"> · validé le <?= e(date('d/m/Y à H:i', strtotime($partage['partage_at']))) ?> · elle voit toujours la dernière version enregistrée</span>
                    <div class="d-flex gap-1" style="margin-top:.45rem"><input class="form-control" readonly value="<?= e($lienProg) ?>" id="pbLienProg" style="flex:1;min-width:0;font-size:.85rem">
                        <button type="button" class="btn btn-secondary btn-sm" id="pbCopierProg" data-message="<?= e($message) ?>">Copier</button></div>
                    <div class="text-sm" style="margin-top:.35rem;display:flex;gap:1rem;flex-wrap:wrap">
                        <?php if (!empty($coord['email'])): ?><a href="mailto:<?= e($coord['email']) ?>?subject=<?= rawurlencode("Votre programme d'hygiène de vie") ?>&body=<?= rawurlencode($message) ?>">Envoyer par e-mail</a><?php endif; ?>
                        <?php if (!empty($coord['telephone'])): ?><a href="sms:<?= e(preg_replace('/[^0-9+]/', '', $coord['telephone'])) ?>?&body=<?= rawurlencode($message) ?>">Envoyer par SMS</a><?php endif; ?>
                    </div></div>
                <form method="POST" action="<?= url('phv-beta', ['id' => $consultId]) ?>"><input type="hidden" name="action" value="phv-beta-partager"><input type="hidden" name="consultation_id" value="<?= $consultId ?>"><input type="hidden" name="op" value="retirer">
                    <button type="submit" class="btn btn-secondary btn-sm" onclick="return confirm('Le lien ne fonctionnera plus. Continuer ?')">Retirer le partage</button></form>
            <?php else: ?>
                <div style="flex:1;min-width:240px"><strong>Envoyer le programme à la cliente</strong>
                    <span class="text-sm text-muted"> · un lien vers ce document, lisible sur téléphone. Le bouton enregistre vos modifications<?= !empty($contenu['ia']) ? ', valide le brouillon de l\'IA' : '' ?> et crée le lien.</span></div>
                <button type="button" class="btn btn-terra" id="pbPartager">J'ai relu : valider et partager</button>
            <?php endif; ?>
        </div></div>
        <script>
        // « Valider et partager » : enregistre le PHV (brouillon IA validé) puis crée le lien, en une fois
        document.getElementById('pbPartager')?.addEventListener('click',()=>{
          const cb=document.querySelector('input[name=ia_valide]');
          if(cb&&!cb.checked){if(!confirm("Confirmez-vous avoir relu et validé le brouillon rédigé par l'IA ?"))return;cb.checked=true}
          document.getElementById('pbApres').value='partager';document.getElementById('pbForm').requestSubmit();
        });
        document.getElementById('pbCopierProg')?.addEventListener('click',async e=>{const b=e.currentTarget;try{await navigator.clipboard.writeText(b.dataset.message)}catch(_){const i=document.getElementById('pbLienProg');i.select();document.execCommand('copy')}b.textContent='Copié ✓';setTimeout(()=>b.textContent='Copier',2000)});</script>
    <?php endif; ?>
    <?php if (!empty($contenu['ia'])): $ia = $contenu['ia']; $iaAVerif = !empty($ia['a_verifier']); ?>
        <details class="card mb-2 pb-ia<?= $iaAVerif ? '' : ' pb-ia-ok' ?>" id="pbIa"<?= $iaAVerif ? ' open' : '' ?>>
            <summary>
                <strong class="pb-ia-titre"><?= $iaAVerif ? "✨ Brouillon rédigé par l'IA — à vérifier" : '✓ Brouillon IA relu et validé' ?></strong>
                <span class="text-sm text-muted"> · rédigé le <?= e(date('d/m/Y à H:i', strtotime($ia['genere_at'] ?? 'now'))) ?></span>
                <span class="pb-ia-voir text-sm"><?= !empty($ia['points']) ? 'Revoir les ' . count($ia['points']) . ' points' : 'Détails' ?></span>
            </summary>
            <div class="pb-ia-corps">
            <?php if (!empty($ia['points'])): ?>
                <p style="margin:.5rem 0 .25rem;font-weight:600">Points à vérifier :</p>
                <ul style="margin:0 0 .5rem 1.2rem"><?php foreach ($ia['points'] as $pt): ?><li><?= e($pt) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <p class="text-sm text-muted" style="margin:.25rem 0 .5rem">L'IA ne pose pas de diagnostic et peut se tromper : relisez chaque section, les produits et leurs posologies.</p>
            <label style="display:flex;gap:.5rem;align-items:center;font-weight:600;cursor:pointer">
                <input type="checkbox" name="ia_valide" value="1" form="pbForm" style="width:20px;height:20px" <?= $iaAVerif ? '' : 'checked' ?>>
                J'ai relu et validé ce brouillon
            </label>
            </div>
        </details>
        <style>
        .pb-ia, .pb-ia:hover { border:2px solid #e08a00; }
        .pb-ia > summary { list-style:none; cursor:pointer; padding:1rem 1.25rem; display:flex; flex-wrap:wrap; align-items:baseline; gap:.25rem; }
        .pb-ia > summary::-webkit-details-marker { display:none; }
        .pb-ia-voir { margin-left:auto; color:var(--sage-700, #48663f); text-decoration:underline; }
        .pb-ia[open] .pb-ia-voir { display:none; }
        .pb-ia-corps { padding:0 1.25rem 1rem; }
        .pb-ia.pb-ia-ok, .pb-ia.pb-ia-ok:hover { border:1px solid var(--sage-300, #a6bc9b); background:var(--sage-50, #f4f7f2); }
        .pb-ia-ok > summary { padding:.55rem 1.25rem; }
        .pb-ia-ok .pb-ia-titre { color:var(--sage-800, #2f4a2a); font-weight:600; }
        </style>
        <script>
        // Cocher « relu et validé » replie l'encadré sur une ligne ; décocher le rouvre
        (()=>{const d=document.getElementById('pbIa'),cb=d?.querySelector('input[name=ia_valide]'),t=d?.querySelector('.pb-ia-titre');if(!cb)return;
          cb.addEventListener('change',()=>{d.classList.toggle('pb-ia-ok',cb.checked);t.textContent=cb.checked?'✓ Brouillon IA relu et validé':"✨ Brouillon rédigé par l'IA — à vérifier";d.open=!cb.checked;});})();
        </script>
    <?php endif; ?>
    <?php if ($contenu['nouveau']): ?>
        <div class="alert alert-info mb-2">
            <?= !empty($contenu['repris']) ? 'Les textes de l\'ancien PHV ont été repris pour démarrer.' : '' ?>
            Choisissez les fiches, vos modèles ou vos protocoles à droite pour insérer leurs conseils, puis ajoutez vos produits.
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= url('phv-beta', ['id' => $consultId]) ?>" id="pbForm" class="pb-m-<?= e($modeEditeur) ?>">
        <input type="hidden" name="action" value="phv-beta-save">
        <input type="hidden" name="consultation_id" value="<?= $consultId ?>">
        <input type="hidden" name="apres" id="pbApres" value="">

        <div class="pb-grid">
            <div>
                <div class="pb-barre-mode card mb-2"><div class="card-body">
                    <div class="pb-seg" role="group" aria-label="Façon de rédiger">
                        <button type="button" data-mode="classique" aria-pressed="<?= $modeEditeur === 'classique' ? 'true' : 'false' ?>">📋 Classique</button>
                        <button type="button" data-mode="constructeur" aria-pressed="<?= $modeEditeur === 'constructeur' ? 'true' : 'false' ?>">🧩 Constructeur</button>
                    </div>
                    <p class="text-sm text-muted pb-expl" data-pour="classique">Les parties habituelles, dans l'ordre habituel. Une ligne = une puce dans le document ; une ligne qui finit par « : » devient un petit titre.</p>
                    <p class="text-sm text-muted pb-expl" data-pour="constructeur">Composez le document comme vous voulez : ajoutez des blocs, montez-les ou descendez-les, renommez-les, masquez ceux qui ne servent pas. Rien n'est perdu si vous revenez en classique.</p>
                    <a class="text-sm" href="<?= url('phv-beta-ancien', ['id' => $consultId]) ?>" style="flex:none">Ancienne présentation</a>
                    <input type="hidden" name="mode" id="pbMode" value="<?= e($modeEditeur) ?>">
                    <input type="hidden" name="modules_json" id="pbModulesJson" value="">
                </div></div>

                <div class="pb-palette card mb-2"><div class="card-body">
                    <strong>Ajouter un bloc :</strong>
                    <button type="button" class="btn btn-secondary btn-sm" data-ajout="texte">📝 Texte libre</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-ajout="citation">❝ Citation</button>
                    <?php foreach ($modulesStd as $cle => $info): ?>
                        <button type="button" class="btn btn-secondary btn-sm" data-reafficher="<?= e($cle) ?>" hidden><?= $info['ico'] ?> <?= e($info['titre']) ?></button>
                    <?php endforeach; ?>
                </div></div>

                <div id="pbMods">
                <?php foreach ($modules as $m):
                    $estStd = $m['type'] === 'std';
                    $info = $estStd ? $modulesStd[$m['cle']] : null; ?>
                    <section class="pb-mod card mb-2<?= $estStd ? '' : ' pb-libre' ?><?= !empty($m['masque']) ? ' pb-masque' : '' ?>" data-id="<?= e($m['id']) ?>" data-type="<?= e($m['type']) ?>"<?= $estStd ? ' data-cle="' . e($m['cle']) . '"' : '' ?>>
                        <div class="pb-mod-tete">
                            <span class="pb-ico" aria-hidden="true"><?= $estStd ? $info['ico'] : ($m['type'] === 'citation' ? '❝' : '📝') ?></span>
                            <?php if ($estStd): ?>
                                <h3 class="pb-t-fixe"><?= e($m['titre'] !== '' ? $m['titre'] : $info['titre']) ?></h3>
                                <input class="form-control pb-t-edit" data-champ="titre" value="<?= e($m['titre']) ?>" placeholder="<?= e($info['titre']) ?>" aria-label="Titre de la partie dans le document">
                            <?php elseif ($m['type'] === 'citation'): ?>
                                <h3 class="pb-t-libre">Citation</h3>
                            <?php else: ?>
                                <input class="form-control pb-t-libre" data-champ="titre" value="<?= e($m['titre']) ?>" placeholder="Titre (facultatif)" aria-label="Titre du bloc">
                            <?php endif; ?>
                            <span class="pb-note-masque">Masqué dans le document</span>
                            <span class="pb-outils">
                                <button type="button" class="btn btn-secondary btn-sm pb-o-dep" data-op="haut" title="Monter" aria-label="Monter">↑</button>
                                <button type="button" class="btn btn-secondary btn-sm pb-o-dep" data-op="bas" title="Descendre" aria-label="Descendre">↓</button>
                                <?php if ($estStd): ?>
                                    <button type="button" class="btn btn-secondary btn-sm" data-op="masquer"><span class="pb-l-masquer">Masquer</span><span class="pb-l-afficher">Afficher</span></button>
                                <?php else: ?>
                                    <button type="button" class="btn btn-secondary btn-sm pb-o-dep" data-op="dupliquer" title="Dupliquer">Dupliquer</button>
                                    <button type="button" class="btn btn-secondary btn-sm" data-op="supprimer" title="Supprimer ce bloc">Supprimer</button>
                                <?php endif; ?>
                            </span>
                        </div>
                        <div class="pb-mod-corps">
                        <?php if ($estStd && $m['cle'] === 'produits'): ?>

                            <?php if (!$catalogue): ?>
                                <p class="text-muted pb-catvide">Votre catalogue est vide. <a href="<?= url('produit-edit') ?>">Ajoutez vos produits</a> (photo, lien, posologie) pour les insérer ici.</p>
                            <?php else: ?>
                                <div class="d-flex gap-1 flex-wrap align-center mb-2">
                                    <select id="pbAddSel" class="form-control" style="flex:1;min-width:220px">
                                        <?php foreach ($categories as $ck => $cl): ?>
                                            <optgroup label="<?= e($cl) ?>">
                                                <?php foreach ($catalogue as $p): if ($p['cat'] !== $ck) { continue; } ?>
                                                    <option value="<?= $p['id'] ?>"><?= e($p['nom'] . ($p['labo'] ? ' (' . $p['labo'] . ')' : '')) ?></option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                        <?php endforeach; ?>
                                    </select>
                                    <button type="button" class="btn btn-secondary" id="pbAddBtn">Ajouter</button>
                                </div>
                            <?php endif; ?>
                            <?php
                            require_once __DIR__ . '/../data/catalogue-complements.php';
                            if (catNombre($db) > 0):
                            ?>
                                <details class="mb-2" open>
                                    <summary style="cursor:pointer;font-weight:600">Idées et recherche dans le catalogue officiel des compléments</summary>
                                    <p class="text-sm text-muted" style="margin:.3rem 0">Les vigilances tiennent compte de la fiche de la cliente (grossesse, allaitement, âge, traitements) et des médicaments cités en séance. Le produit choisi est copié dans vos produits : ajoutez-y ensuite photo et lien.</p>
                                    <?php $catMode = 'phv'; $catConsultId = $consultId; include __DIR__ . '/../includes/catalogue-recherche.php'; ?>
                                </details>
                            <?php endif; ?>
                            <div style="overflow-x:auto">
                                <table class="pb-table"><thead><tr><th></th><th>Produit</th><th>Posologie</th><th>Durée / remarques</th><th></th></tr></thead>
                                    <tbody id="pbProds"></tbody></table>
                            </div>
                            <p class="text-sm text-muted" id="pbProdsVide">Aucun produit pour l'instant.</p>
                
                        <?php elseif ($estStd): ?>
                            <?php foreach ($groupes[$m['cle']] as $k => $st): [, $sous, $aide] = phvBetaSections()[$k]; ?>
                                <?php if ($sous): ?><h4><?= e($sous) ?></h4><?php endif; ?>
                                <textarea class="form-control" name="sec[<?= $k ?>]" id="sec-<?= $k ?>" placeholder="<?= e($aide) ?>" aria-label="<?= e($rqSections[$k]) ?>"><?= e($contenu['sections'][$k] ?? '') ?></textarea>
                            <?php endforeach; ?>
                        <?php elseif ($m['type'] === 'citation'): ?>
                            <textarea class="form-control" data-champ="texte" rows="2" placeholder="La citation" aria-label="Citation"><?= e($m['texte']) ?></textarea>
                            <input class="form-control" data-champ="auteur" value="<?= e($m['auteur']) ?>" placeholder="Auteur (facultatif)" aria-label="Auteur" style="margin-top:.4rem">
                        <?php else: ?>
                            <textarea class="form-control" data-champ="texte" placeholder="Votre texte. Une ligne qui commence par « - » devient une puce." aria-label="Texte du bloc"><?= e($m['texte']) ?></textarea>
                        <?php endif; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
                </div>

                <div class="card mb-2 pb-autres"><div class="card-body">
                    <h3 style="margin:0 0 .25rem">Autres blocs</h3>
                    <p class="text-sm text-muted" style="margin:0 0 .6rem">Textes libres et citations, imprimés à l'endroit choisi en mode constructeur.</p>
                    <div id="pbAutresListe"></div>
                    <button type="button" class="btn btn-secondary btn-sm" data-ajout="texte">📝 Ajouter un texte libre</button>
                    <button type="button" class="btn btn-secondary btn-sm" data-ajout="citation">❝ Ajouter une citation</button>
                </div></div>

                <div class="d-flex gap-1 flex-wrap mb-2">
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                    <button type="submit" class="btn btn-terra" onclick="document.getElementById('pbApres').value='apercu'">Enregistrer et voir le document</button>
                </div>
            </div>

            <aside class="pb-side">
                <?php $rqConsultId = $consultId; include __DIR__ . '/partials/recherche-phv.php'; ?>
                <?php if ($seance && $seance['notes']): ?>
                <div class="card"><div class="card-header"><h3>Notes de séance</h3></div><div class="card-body">
                    <div style="max-height:260px;overflow:auto;font-size:.85rem;line-height:1.45">
                        <?php foreach ($seance['notes'] as $n): ?>
                            <p style="margin:0 0 .45rem;white-space:pre-wrap"><span class="text-muted"><?= e(substr((string)($n['t'] ?? ''), 11, 5)) ?></span> <?php if (($n['source'] ?? '') === 'voix'): ?><strong class="text-muted"><?= ($n['qui'] ?? '') === 'naturo' ? 'Vous :' : 'Cliente :' ?></strong> <?php endif; ?><?= e((string)($n['texte'] ?? '')) ?></p>
                        <?php endforeach; ?>
                    </div>
                </div></div>
                <?php endif; ?>
                <div class="card"><div class="card-header"><h3>Fiches pathologies</h3></div><div class="card-body">
                    <p class="text-sm text-muted" style="margin-top:0">Proposées d'après le motif, les réponses et la synthèse. Cochez celles qui servent de base au PHV.</p>
                    <div id="pbFiches">
                        <?php
                        $affichees = [];
                        foreach ($suggestions as $s) { $affichees[$s['fiche']['nom']] = $s['score'] >= 100 ? 'Reliée au motif' : 'Repéré : ' . implode(', ', $s['mots']); }
                        foreach ($contenu['fiches'] as $n) { if (!isset($affichees[$n]) && isset($fichesJs[$n])) { $affichees[$n] = in_array($n, $seance['fiches'] ?? [], true) ? 'Retenue en séance' : 'Ajoutée'; } }
                        ?>
                        <?php if (!$affichees): ?><p class="text-sm text-muted" id="pbAucune">Aucune fiche repérée : ajoutez-en une ci-dessous.</p><?php endif; ?>
                        <?php foreach ($affichees as $nom => $pourquoi): ?>
                            <div class="pb-fiche<?= in_array($nom, $contenu['fiches'], true) ? ' on' : '' ?>" data-nom="<?= e($nom) ?>">
                                <label><input type="checkbox" name="fiches[]" value="<?= e($nom) ?>" <?= in_array($nom, $contenu['fiches'], true) ? 'checked' : '' ?>> <span><?= e($nom) ?><small><?= e($pourquoi) ?></small></span></label>
                                <div class="pb-acts">
                                    <button type="button" class="btn btn-secondary btn-sm" data-inserer>Insérer ses conseils</button>
                                    <button type="button" class="btn btn-secondary btn-sm" data-idees>Idées produits</button>
                                </div>
                                <div class="pb-idees" hidden></div>
                                <div class="pb-prodsugg"></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="text-sm text-muted" style="margin:.5rem 0 0">Une autre fiche ? Cherchez-la dans « Rechercher et insérer » ci-dessus.</p>
                </div></div>
                <?php $mmConsultId = $consultId; $mmInsertion = false; $mmVerifier = true; $mmRecherche = false; include __DIR__ . '/partials/matiere-medicale.php'; ?>
            </aside>
        </div>
    </form>
</div>

<script>
(function(){
const FICHES=<?= json_encode($fichesJs, $jsonOpts) ?>;
const CATALOGUE=<?= json_encode((object)$catalogue, $jsonOpts) ?>;
const INITIAL=<?= json_encode(array_values($contenu['produits']), $jsonOpts) ?>;
const $=s=>document.querySelector(s);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

/* ---- produits ---- */
function addProduit(id,poso,rem){
  const p=CATALOGUE[id];if(!p)return;
  if(document.querySelector(`#pbProds tr[data-id="${p.id}"]`))return;
  const tr=document.createElement('tr');tr.dataset.id=p.id;
  tr.innerHTML=`<td>${p.img?`<img src="${esc(p.img)}" alt="">`:''}</td>
   <td><strong>${esc(p.nom)}</strong>${p.labo?`<br><small>${esc(p.labo)}</small>`:''}<input type="hidden" name="prod_id[]" value="${p.id}"></td>
   <td><input class="form-control" name="prod_poso[]" value="${esc(poso??p.poso)}"></td>
   <td><input class="form-control" name="prod_rem[]" value="${esc(rem??p.duree)}"></td>
   <td><button type="button" class="btn btn-secondary btn-sm" title="Retirer" data-retirer>✕</button></td>`;
  $('#pbProds').appendChild(tr);majVide();
}
function majVide(){$('#pbProdsVide').hidden=!!$('#pbProds tr')}
INITIAL.forEach(p=>addProduit(p.id,p.posologie,p.remarques));majVide();
$('#pbProds').addEventListener('click',e=>{if(e.target.closest('[data-retirer]')){e.target.closest('tr').remove();majVide()}});
$('#pbAddBtn')?.addEventListener('click',()=>addProduit($('#pbAddSel').value));
window.phvAjouterProduitCatalogue=p=>{
  CATALOGUE[p.id]=p;
  const sel=$('#pbAddSel');
  if(sel&&!sel.querySelector(`option[value="${p.id}"]`)){const o=document.createElement('option');o.value=p.id;o.textContent=p.nom+(p.labo?' ('+p.labo+')':'');sel.appendChild(o)}
  addProduit(p.id);
  const vide=document.querySelector('.pb-catvide');if(vide)vide.hidden=true;
};

/* ---- fiches ---- */
function produitsDeFiche(nom){return Object.values(CATALOGUE).filter(p=>(p.fiches||[]).includes(nom))}
function initFiche(div){
  const nom=div.dataset.nom,sugg=div.querySelector('.pb-prodsugg');
  sugg.innerHTML=produitsDeFiche(nom).map(p=>`<button type="button" class="pb-chip" data-prod="${p.id}">+ ${esc(p.nom)}</button>`).join('');
}
document.querySelectorAll('.pb-fiche').forEach(initFiche);
$('#pbFiches').addEventListener('click',e=>{
  const div=e.target.closest('.pb-fiche');if(!div)return;const f=FICHES[div.dataset.nom];
  if(e.target.closest('[data-prod]')){addProduit(e.target.closest('[data-prod]').dataset.prod);return}
  if(e.target.closest('[data-idees]')){const b=div.querySelector('.pb-idees');b.textContent=f?.idees||'Pas d\'idées produits dans cette fiche.';b.hidden=!b.hidden;return}
  if(e.target.closest('[data-inserer]')&&f){
    let n=0;
    for(const k of ['rappels','limiter','privilegier','activite','stress','routine_soir']){
      if(!f[k])continue;
      const ta=document.getElementById('sec-'+k);
      const lignes=f[k].split(/(?<=[.;!?])\s+(?=[A-ZÀ-ÖØ-Þ0-9])/u).map(s=>s.trim().replace(/[.;]$/,'')).filter(Boolean);
      const deja=new Set(ta.value.split('\n').map(s=>s.trim()));
      const ajout=lignes.filter(l=>!deja.has(l));
      if(ajout.length){ta.value=(ta.value.trim()?ta.value.trim()+'\n':'')+ajout.join('\n');n+=ajout.length}
    }
    const cb=div.querySelector('input[type=checkbox]');cb.checked=true;div.classList.add('on');
    e.target.closest('[data-inserer]').textContent=n?`${n} conseil${n>1?'s':''} insérés`:'Déjà insérés';
  }
});
/* ---- insertion dans les sections ---- */
function insererLignes(k,texte){
  const ta=document.getElementById('sec-'+k);if(!ta||!texte)return 0;
  let lignes=texte.split(/\n+/).map(s=>s.trim().replace(/^[-•*]\s*/,'')).filter(Boolean);
  if(lignes.length===1&&lignes[0].length>160)lignes=lignes[0].split(/(?<=[.;!?])\s+(?=[A-ZÀ-ÖØ-Þ0-9])/u).map(s=>s.trim().replace(/[.;]$/,'')).filter(Boolean);
  const deja=new Set(ta.value.split('\n').map(s=>s.trim()));
  const ajout=lignes.filter(l=>!deja.has(l));
  if(ajout.length)ta.value=(ta.value.trim()?ta.value.trim()+'\n':'')+ajout.join('\n');
  return ajout.length;
}
$('#pbFiches').addEventListener('change',e=>{const d=e.target.closest('.pb-fiche');if(d)d.classList.toggle('on',e.target.checked)});
function ajouterFiche(nom){
  if(!nom)return;
  const deja=[...document.querySelectorAll('.pb-fiche')].find(d=>d.dataset.nom===nom);
  if(deja){const cb=deja.querySelector('input[type=checkbox]');cb.checked=true;deja.classList.add('on');return}
  $('#pbAucune')?.remove();
  const div=document.createElement('div');div.className='pb-fiche on';div.dataset.nom=nom;
  div.innerHTML=`<label><input type="checkbox" name="fiches[]" value="${esc(nom)}" checked> <span>${esc(nom)}<small>Ajoutée</small></span></label>
   <div class="pb-acts"><button type="button" class="btn btn-secondary btn-sm" data-inserer>Insérer ses conseils</button><button type="button" class="btn btn-secondary btn-sm" data-idees>Idées produits</button></div>
   <div class="pb-idees" hidden></div><div class="pb-prodsugg"></div>`;
  $('#pbFiches').appendChild(div);initFiche(div);
}
window.phvAjouterFiche=ajouterFiche;
window.phvInserer=insererLignes;
window.phvAjouterProduit=id=>{if(!CATALOGUE[id])return false;addProduit(id);return true};
// Déjà dans le PHV ? fiche : au moins un de ses conseils présent ; ressource : son nom cité
const normTxt=t=>String(t||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/\s+/g,' ');
window.phvDejaDansPhv=(type,nom)=>{
  const txt=normTxt(window.mmTextePhv());
  if(type==='fiche'){
    const f=FICHES[nom];if(!f)return false;
    return ['rappels','limiter','privilegier','activite','stress','routine_soir'].some(k=>(f[k]||'').split(/(?<=[.;!?])\s+(?=[A-ZÀ-ÖØ-Þ0-9])/u).map(x=>normTxt(x.trim().replace(/[.;]$/,''))).some(x=>x.length>12&&txt.includes(x)));
  }
  const court=normTxt(nom.replace(/\s*\(.*$/,'').replace(/^he\s+(d[e'’]\s*)?/i,''));
  return court.length>1&&txt.includes(court);
};
/* ---- blocs : ordre, modes classique / constructeur ---- */
const form=$('#pbForm'),zone=$('#pbMods'),autres=$('#pbAutresListe');
let ordre=[...zone.querySelectorAll('.pb-mod')].map(m=>m.dataset.id);
const STD_ORDRE=<?= json_encode(array_keys($groupes)) ?>;
const mode=()=>$('#pbMode').value;
const modEl=id=>document.querySelector(`.pb-mod[data-id="${CSS.escape(id)}"]`);
function placer(){
  if(mode()==='constructeur'){ordre.forEach(id=>{const m=modEl(id);if(m)zone.appendChild(m)})}
  else{
    STD_ORDRE.forEach(c=>{const m=modEl(c);if(m)zone.appendChild(m)});
    ordre.forEach(id=>{const m=modEl(id);if(m&&m.classList.contains('pb-libre'))autres.appendChild(m)});
  }
  majPalette();
}
function majPalette(){
  document.querySelectorAll('[data-reafficher]').forEach(b=>{const m=modEl(b.dataset.reafficher);b.hidden=!(m&&m.classList.contains('pb-masque'))});
}
function changerMode(md){
  $('#pbMode').value=md;form.className='pb-m-'+md;
  document.querySelectorAll('.pb-seg [data-mode]').forEach(b=>b.setAttribute('aria-pressed',b.dataset.mode===md?'true':'false'));
  placer();
}
document.querySelectorAll('.pb-seg [data-mode]').forEach(b=>b.addEventListener('click',()=>changerMode(b.dataset.mode)));
// titre d'une partie : l'en-tête classique suit le titre choisi
document.addEventListener('input',e=>{if(e.target.matches('.pb-t-edit')){const h=e.target.closest('.pb-mod').querySelector('.pb-t-fixe');h.textContent=e.target.value.trim()||e.target.placeholder}});
let nId=0;
function nouveauBloc(type,src){
  const id='n'+Date.now().toString(36)+(nId++);
  const sec=document.createElement('section');
  sec.className='pb-mod card mb-2 pb-libre';sec.dataset.id=id;sec.dataset.type=type;
  const outils=`<span class="pb-note-masque">Masqué dans le document</span><span class="pb-outils"><button type="button" class="btn btn-secondary btn-sm pb-o-dep" data-op="haut" title="Monter" aria-label="Monter">↑</button><button type="button" class="btn btn-secondary btn-sm pb-o-dep" data-op="bas" title="Descendre" aria-label="Descendre">↓</button><button type="button" class="btn btn-secondary btn-sm pb-o-dep" data-op="dupliquer">Dupliquer</button><button type="button" class="btn btn-secondary btn-sm" data-op="supprimer">Supprimer</button></span>`;
  sec.innerHTML=type==='citation'
    ?`<div class="pb-mod-tete"><span class="pb-ico" aria-hidden="true">❝</span><h3 class="pb-t-libre">Citation</h3>${outils}</div><div class="pb-mod-corps"><textarea class="form-control" data-champ="texte" rows="2" placeholder="La citation" aria-label="Citation"></textarea><input class="form-control" data-champ="auteur" placeholder="Auteur (facultatif)" aria-label="Auteur" style="margin-top:.4rem"></div>`
    :`<div class="pb-mod-tete"><span class="pb-ico" aria-hidden="true">📝</span><input class="form-control pb-t-libre" data-champ="titre" placeholder="Titre (facultatif)" aria-label="Titre du bloc">${outils}</div><div class="pb-mod-corps"><textarea class="form-control" data-champ="texte" placeholder="Votre texte. Une ligne qui commence par « - » devient une puce." aria-label="Texte du bloc"></textarea></div>`;
  if(src)src.querySelectorAll('[data-champ]').forEach(c=>{const d=sec.querySelector(`[data-champ="${c.dataset.champ}"]`);if(d)d.value=c.value});
  return sec;
}
function ajouterBloc(type,apres){
  const sec=nouveauBloc(type,apres);
  const i=apres?ordre.indexOf(apres.dataset.id)+1:ordre.length;
  ordre.splice(i,0,sec.dataset.id);
  (mode()==='constructeur'?zone:autres).appendChild(sec);placer();
  sec.classList.add('pb-flash');sec.scrollIntoView({behavior:'smooth',block:'center'});
  sec.querySelector('textarea,input')?.focus({preventScroll:true});
  window.relierLibelles?.(sec);
}
document.querySelectorAll('[data-ajout]').forEach(b=>b.addEventListener('click',()=>ajouterBloc(b.dataset.ajout)));
document.querySelectorAll('[data-reafficher]').forEach(b=>b.addEventListener('click',()=>{const m=modEl(b.dataset.reafficher);m.classList.remove('pb-masque');m.classList.add('pb-flash');m.scrollIntoView({behavior:'smooth',block:'center'});majPalette()}));
form.addEventListener('click',e=>{
  const b=e.target.closest('[data-op]');if(!b)return;
  const m=b.closest('.pb-mod'),id=m.dataset.id,i=ordre.indexOf(id),op=b.dataset.op;
  if(op==='haut'||op==='bas'){
    const j=op==='haut'?i-1:i+1;if(j<0||j>=ordre.length)return;
    [ordre[i],ordre[j]]=[ordre[j],ordre[i]];placer();b.focus();
    m.classList.remove('pb-flash');void m.offsetWidth;m.classList.add('pb-flash');
  }else if(op==='masquer'){m.classList.toggle('pb-masque');majPalette()}
  else if(op==='dupliquer'){ajouterBloc(m.dataset.type,m)}
  else if(op==='supprimer'){
    const vide=[...m.querySelectorAll('[data-champ]')].every(c=>!c.value.trim());
    if(!vide&&!confirm('Supprimer ce bloc et son texte ?'))return;
    ordre.splice(i,1);m.remove();
  }
});
form.addEventListener('submit',()=>{
  $('#pbModulesJson').value=JSON.stringify(ordre.map(id=>{
    const m=modEl(id);if(!m)return null;
    const val=c=>m.querySelector(`[data-champ="${c}"]`)?.value||'';
    if(m.dataset.cle)return {type:'std',cle:m.dataset.cle,titre:val('titre'),masque:m.classList.contains('pb-masque')};
    return {id:/^n/.test(id)?'':id,type:m.dataset.type,titre:val('titre'),texte:val('texte'),auteur:val('auteur')};
  }).filter(Boolean));
});
placer();
/* ---- matière médicale : insertion et contrôle du programme ---- */
window.mmTextePhv=()=>[...document.querySelectorAll('textarea[id^="sec-"],.pb-libre [data-champ]')].map(t=>t.value).join('\n')+'\n'+($('#pbProds')?.innerText||'');
})();
</script>
