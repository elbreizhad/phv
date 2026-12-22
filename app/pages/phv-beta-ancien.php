<?php
/**
 * PHV : ancienne présentation de la page d'édition, gardée quelques semaines
 * le temps de s'habituer à la nouvelle (modes classique et constructeur).
 * L'ordre des blocs et les blocs libres ne sont pas modifiés depuis cette page.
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
$titreCourant = null;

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
        <a href="<?= url('phv-beta', ['id' => $consultId, 'onglet' => 'style']) ?>" class="btn btn-outline" title="Modèle, logo, couleurs du document remis à la cliente">Mise en page</a>
    </div>
</div>

<div class="page-body animate-in">
    <div class="alert alert-info mb-2">Ancienne présentation, gardée quelques semaines. Les blocs ajoutés en mode constructeur ne s'affichent pas ici mais restent dans le document. <a href="<?= url('phv-beta', ['id' => $consultId]) ?>">Revenir à la nouvelle présentation</a></div>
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
                    <span class="text-sm text-muted"> · validé le <?= e(date('d/m/Y à H:i', strtotime((string)$partage["partage_at"]))) ?> · elle voit toujours la dernière version enregistrée</span>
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
    <?php if (!empty($contenu['ia'])): $ia = $contenu['ia']; ?>
        <div class="card mb-2" style="border:2px solid <?= !empty($ia['a_verifier']) ? '#e08a00' : '#2d5a3d' ?>"><div class="card-body">
            <strong><?= !empty($ia['a_verifier']) ? "✨ Brouillon rédigé par l'IA — à vérifier" : "✨ Brouillon IA relu et validé" ?></strong>
            <span class="text-sm text-muted"> · rédigé le <?= e(date('d/m/Y à H:i', strtotime($ia['genere_at'] ?? 'now'))) ?></span>
            <?php if (!empty($ia['points'])): ?>
                <p style="margin:.5rem 0 .25rem;font-weight:600">Points à vérifier :</p>
                <ul style="margin:0 0 .5rem 1.2rem"><?php foreach ($ia['points'] as $pt): ?><li><?= e($pt) ?></li><?php endforeach; ?></ul>
            <?php endif; ?>
            <p class="text-sm text-muted" style="margin:.25rem 0 .5rem">L'IA ne pose pas de diagnostic et peut se tromper : relisez chaque section, les produits et leurs posologies.</p>
            <label style="display:flex;gap:.5rem;align-items:center;font-weight:600;cursor:pointer">
                <input type="checkbox" name="ia_valide" value="1" form="pbForm" style="width:20px;height:20px" <?= empty($ia['a_verifier']) ? 'checked' : '' ?>>
                J'ai relu et validé ce brouillon
            </label>
        </div></div>
    <?php endif; ?>
    <?php if ($contenu['nouveau']): ?>
        <div class="alert alert-info mb-2">
            <?= !empty($contenu['repris']) ? 'Les textes de l\'ancien PHV ont été repris pour démarrer.' : '' ?>
            Choisissez les fiches, vos modèles ou vos protocoles à droite pour insérer leurs conseils, puis ajoutez vos produits.
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= url('phv-beta', ['id' => $consultId]) ?>" id="pbForm">
        <input type="hidden" name="action" value="phv-beta-save">
        <input type="hidden" name="consultation_id" value="<?= $consultId ?>">
        <input type="hidden" name="apres" id="pbApres" value="">
        <input type="hidden" name="retour" value="ancien">

        <div class="pb-grid">
            <div>
                <div class="card mb-2 pb-sec"><div class="card-body">
                    <p class="text-sm text-muted" style="margin-top:0">Une ligne = une puce dans le document. Une ligne qui finit par « : » devient un petit titre.</p>
                    <?php foreach (phvBetaSections() as $k => [$titre, $sous, $aide]): ?>
                        <?php if ($titre !== $titreCourant): $titreCourant = $titre; ?>
                            <h3 style="margin:1.25rem 0 .25rem;color:var(--primary,#2d5a3d)"><?= e($titre) ?></h3>
                        <?php endif; ?>
                        <?php if ($sous): ?><h4><?= e($sous) ?></h4><?php endif; ?>
                        <textarea class="form-control" name="sec[<?= $k ?>]" id="sec-<?= $k ?>" placeholder="<?= e($aide) ?>"><?= e($contenu['sections'][$k] ?? '') ?></textarea>
                    <?php endforeach; ?>
                </div></div>

                <div class="card mb-2"><div class="card-header"><h3>Produits conseillés</h3></div><div class="card-body">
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
/* ---- matière médicale : insertion et contrôle du programme ---- */
window.mmTextePhv=()=>[...document.querySelectorAll('textarea[id^="sec-"]')].map(t=>t.value).join('\n')+'\n'+($('#pbProds')?.innerText||'');
})();
</script>
