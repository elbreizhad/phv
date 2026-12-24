<?php
/**
 * Ma page publique : constructeur par modules (comme le PHV), avec aperçu en direct.
 * Modules, champs et nettoyage : includes/page-praticien.php du site.
 */
require_once __DIR__ . '/../data/site-schema.php';
require_once __DIR__ . '/../data/site-public.php';

$db = getDB();
$userId = (int) currentUserId();
$dossierSite = siteDossierPublic();
if (!$dossierSite || !is_file($dossierSite . '/includes/page-praticien.php')) {
    echo '<div class="page-body"><div class="alert alert-warning">Le site public est introuvable depuis l\'appli : réglez SITE_TARGET_DIR.</div></div>';
    return;
}
require_once $dossierSite . '/includes/page-praticien.php';

$userStmt = $db->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$user = $userStmt->fetch();

try {
    $nouvelle = false;
    $pp = pagePubliqueObtenir($db, $userId, $nouvelle);
} catch (PDOException $e) {
    echo '<div class="page-body"><div class="card"><div class="card-body">Le constructeur de page sera disponible après le prochain déploiement (colonnes à créer).</div></div></div>';
    return;
}

$val = $pp;
$blocs = ppBlocs($pp);
$brouillon = $_SESSION['page_publique_brouillon'] ?? null;
unset($_SESSION['page_publique_brouillon']);
if ($brouillon) {
    // Enregistrement refusé : on rend ce qui avait été saisi
    $val = array_merge($pp, array_intersect_key($brouillon['post'], array_flip(['slug', 'nom_affiche', 'titre', 'accroche', 'ville', 'modalites', 'email_public', 'telephone_public', 'certification', 'siret', 'photo', 'publie'])));
    $val['themes'] = implode(',', (array) ($brouillon['post']['themes'] ?? []));
    $val['apparence'] = json_encode(['couleur' => $brouillon['post']['couleur'] ?? '', 'entete' => $brouillon['post']['entete'] ?? '', 'police' => $brouillon['post']['police'] ?? '']);
    $blocs = $brouillon['blocs'];
}
$app = ppApparenceNettoyer(json_decode((string) ($val['apparence'] ?? ''), true));
$themesChoisis = array_filter(explode(',', (string) $val['themes']));

require_once __DIR__ . '/../data/factures.php';
$siretCabinet = factureEmetteur($db, $userId)['siret'] ?: (string)$pp['siret'];
$urlPublique = pagePubliqueUrl($pp['slug']);
$aboOk = isAdmin() || hasActiveSubscription($userId);

$modeles = [];
foreach (array_keys(ppModules()) as $t) {
    $modeles[$t] = ppBlocNouveau($t, $val);
}
require_once __DIR__ . '/../data/reservation.php';
try {
    $resaEtat = ['active' => resaOuverte($db, (int)$userId), 'seances' => array_map(fn($p) => $p['nom'] . ' · ' . resaDuree((int)$p['duree_minutes']) . ' · ' . resaPrix($p['tarif']), resaPrestations($db, (int)$userId, false))];
} catch (PDOException $e) {
    $resaEtat = ['active' => false, 'seances' => []]; // tables créées à la prochaine mise à niveau
}
$photoUrl = fn(?string $f) => $f ? APP_URL . '/uploads/' . $f : '';
$conf = [
    'modules' => ppModules(),
    'champs' => ppChamps(),
    'modeles' => $modeles,
    'blocs' => $blocs,
    'uploads' => APP_URL . '/uploads/',
    'photoApi' => url('page-publique-photo'),
    'resa' => $resaEtat,
    'lienResa' => url('reservation'),
    'lienSeances' => url('parametres', ['rub' => 'seances']),
];
?>
<div class="page-header">
    <div>
        <?= reglagesRetour() ?>
        <h1>Ma page publique</h1>
        <p class="subtitle">Composez votre page module par module : l'aperçu se met à jour pendant que vous écrivez.</p>
    </div>
    <div class="d-flex" style="gap:.5rem;flex-wrap:wrap">
        <?php if ($pp['publie'] && $aboOk): ?>
            <a href="<?= e($urlPublique) ?>" target="_blank" rel="noopener" class="btn btn-secondary">Voir ma page en ligne</a>
        <?php endif; ?>
        <button type="submit" form="ppb-form" class="btn btn-primary">Enregistrer</button>
    </div>
</div>

<div class="page-body animate-in">
    <?php if ($pp['publie'] && $aboOk): ?>
        <p class="ppb-etat"><span class="badge badge-success">En ligne</span> <?= e($urlPublique) ?></p>
    <?php elseif ($pp['publie']): ?>
        <p class="ppb-etat"><span class="badge badge-warning">Masquée</span> Votre page est prête mais n'est pas visible : un abonnement actif est nécessaire.</p>
    <?php else: ?>
        <p class="ppb-etat"><span class="badge badge-secondary">Brouillon</span> Pas encore publiée : cochez « Publier ma page » en bas à gauche quand elle est prête.</p>
    <?php endif; ?>

    <div class="ppb">
        <form method="POST" id="ppb-form" class="ppb-editeur" autocomplete="off">
            <input type="hidden" name="action" value="page-publique-save">
            <input type="hidden" name="blocs_json" id="ppb-blocs-json">

            <details class="ppb-panneau" <?= !empty($nouvelle) || $brouillon ? 'open' : '' ?>>
                <summary>1. En-tête : vous en une phrase</summary>
                <div class="ppb-corps">
                    <div class="ppb-photo" data-photo-cible="photo">
                        <img src="<?= e($photoUrl(ppPhotoValide($val['photo'] ?? null))) ?>" alt="" <?= ppPhotoValide($val['photo'] ?? null) ? '' : 'hidden' ?>>
                        <div>
                            <strong>Votre photo</strong>
                            <p class="form-hint">Un visage souriant inspire confiance. JPEG, PNG ou WebP.</p>
                            <input type="hidden" name="photo" value="<?= e(ppPhotoValide($val['photo'] ?? null) ?? '') ?>">
                            <label class="btn btn-outline btn-sm">Choisir une photo<input type="file" accept="image/jpeg,image/png,image/webp" hidden></label>
                            <button type="button" class="btn btn-outline btn-sm" data-retirer <?= ppPhotoValide($val['photo'] ?? null) ? '' : 'hidden' ?>>Retirer</button>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group"><label class="form-label">Nom affiché *</label><input type="text" name="nom_affiche" class="form-control" required maxlength="150" value="<?= e($val['nom_affiche']) ?>"></div>
                        <div class="form-group"><label class="form-label">Titre</label><input type="text" name="titre" class="form-control" maxlength="150" value="<?= e($val['titre']) ?>" placeholder="Naturopathe certifiée"></div>
                    </div>
                    <div class="form-group"><label class="form-label">Accroche</label><input type="text" name="accroche" class="form-control" maxlength="255" value="<?= e($val['accroche']) ?>" placeholder="Ex. : J'accompagne les femmes en préménopause et les troubles digestifs.">
                        <p class="form-hint">Une phrase : elle apparaît sous votre nom et dans les résultats Google.</p></div>
                    <div class="form-row">
                        <div class="form-group"><label class="form-label">Où consultez-vous ?</label>
                            <select name="modalites" class="form-control">
                                <?php foreach (ppModalites() as $k => $l): ?><option value="<?= e($k) ?>" <?= ($val['modalites'] ?? 'visio') === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
                            </select></div>
                        <div class="form-group"><label class="form-label">Ville</label><input type="text" name="ville" class="form-control" maxlength="100" value="<?= e($val['ville']) ?>" placeholder="Si vous recevez au cabinet"></div>
                    </div>
                    <div class="form-group"><label class="form-label">Certification / école</label><input type="text" name="certification" class="form-control" maxlength="255" value="<?= e($val['certification']) ?>"></div>
                    <div class="form-group"><label class="form-label">Thèmes</label>
                        <div class="d-flex" style="flex-wrap:wrap;gap:.4rem 1rem">
                            <?php foreach (siteThemes() as $k => $label): ?>
                                <label class="form-check" style="margin:0"><input type="checkbox" name="themes[]" value="<?= e($k) ?>" <?= in_array($k, $themesChoisis, true) ? 'checked' : '' ?>> <span><?= e($label) ?></span></label>
                            <?php endforeach; ?>
                        </div>
                        <p class="form-hint">Votre page est proposée aux visiteurs qui lisent les articles de ces thèmes.</p></div>
                    <div class="form-row">
                        <div class="form-group"><label class="form-label">E-mail affiché</label><input type="email" name="email_public" class="form-control" maxlength="255" value="<?= e($val['email_public']) ?>"></div>
                        <div class="form-group"><label class="form-label">Téléphone affiché</label><input type="tel" name="telephone_public" class="form-control" maxlength="30" value="<?= e($val['telephone_public']) ?>"></div>
                    </div>
                </div>
            </details>

            <details class="ppb-panneau">
                <summary>2. Apparence : votre style</summary>
                <div class="ppb-corps">
                    <p class="form-label">Couleur</p>
                    <div class="ppb-couleurs">
                        <?php foreach (ppCouleurs() as $k => $c): ?>
                            <label title="<?= e($c['label']) ?>"><input type="radio" name="couleur" value="<?= e($k) ?>" <?= $app['couleur'] === $k ? 'checked' : '' ?>><span style="background:<?= e($c['a'][0]) ?>"></span><small><?= e($c['label']) ?></small></label>
                        <?php endforeach; ?>
                    </div>
                    <p class="form-label" style="margin-top:1rem">En-tête</p>
                    <div class="ppb-choix">
                        <?php foreach (ppEntetes() as $k => $l): ?><label><input type="radio" name="entete" value="<?= e($k) ?>" <?= $app['entete'] === $k ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?>
                    </div>
                    <p class="form-label" style="margin-top:1rem">Titres</p>
                    <div class="ppb-choix">
                        <?php foreach (ppPolices() as $k => $l): ?><label><input type="radio" name="police" value="<?= e($k) ?>" <?= $app['police'] === $k ? 'checked' : '' ?>> <?= e($l) ?></label><?php endforeach; ?>
                    </div>
                </div>
            </details>

            <div class="ppb-panneau ppb-panneau-ouvert">
                <div class="ppb-titre-modules"><strong>3. Modules de la page</strong><span class="text-muted text-sm">dans l'ordre d'affichage</span></div>
                <div id="ppb-blocs"></div>
                <div class="ppb-ajout">
                    <p class="form-label">Ajouter un module</p>
                    <div id="ppb-palette"></div>
                </div>
            </div>

            <details class="ppb-panneau" <?= $brouillon ? 'open' : '' ?>>
                <summary>4. Adresse et publication</summary>
                <div class="ppb-corps">
                    <div class="form-group"><label class="form-label">Adresse de la page *</label>
                        <input type="text" name="slug" class="form-control" required pattern="[a-z0-9\-]{3,60}" maxlength="60" value="<?= e($val['slug']) ?>">
                        <p class="form-hint">Lettres minuscules, chiffres et tirets. Évitez de la changer une fois publiée (Google l'aura référencée).</p></div>
                    <p class="form-hint">SIRET affiché : <?= e($siretCabinet) ?: 'non renseigné' ?> (<a href="<?= url('parametres', ['rub' => 'cabinet']) ?>">Réglages › Cabinet et factures</a>).</p>
                    <label class="form-check" style="margin:0"><input type="checkbox" name="publie" value="1" <?= !empty($val['publie']) ? 'checked' : '' ?>> <span><strong>Publier ma page</strong> (visible par le public et par Google)</span></label>
                    <p class="form-hint" style="margin-top:.6rem">Rappel : pas de promesse de guérison, pas de témoignage inventé, pas d'arrêt de traitement.</p>
                </div>
            </details>

            <div class="ppb-barre">
                <span id="ppb-modifie" class="text-sm text-muted"></span>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    <script>
    // Un champ à corriger dans un panneau replié : on ouvre le panneau, sinon « Enregistrer » semble ne rien faire
    document.getElementById('ppb-form').addEventListener('invalid', e => { const d = e.target.closest('details'); if (d) d.open = true; }, true);
    </script>

        <div class="ppb-apercu">
            <div class="ppb-apercu-outils">
                <div class="ppb-taille" role="group" aria-label="Taille de l'aperçu">
                    <button type="button" class="actif" data-taille="ordi">Ordinateur</button>
                    <button type="button" data-taille="mobile">Téléphone</button>
                </div>
                <button type="button" class="btn btn-outline btn-sm" id="ppb-onglet">Ouvrir dans un onglet</button>
            </div>
            <div class="ppb-cadre"><iframe name="ppb-apercu" title="Aperçu de ma page" id="ppb-iframe"></iframe></div>
        </div>
    </div>

    <form id="ppb-apercu-form" method="POST" action="<?= e(SITE_PUBLIC_URL . '/apercu-praticien') ?>" target="ppb-apercu" hidden>
        <input type="hidden" name="id" value="<?= (int) $pp['id'] ?>">
        <input type="hidden" name="jeton" value="<?= e($pp['apercu_jeton']) ?>">
        <input type="hidden" name="identite"><input type="hidden" name="apparence"><input type="hidden" name="blocs">
    </form>
</div>

<style>
.ppb-etat{margin:0 0 1rem}
.ppb{display:grid;grid-template-columns:minmax(380px,520px) 1fr;gap:1.4rem;align-items:start}
.ppb-editeur{display:flex;flex-direction:column;gap:.8rem}
.ppb-panneau{background:#fff;border:1px solid var(--cream-300,#ebe3d5);border-radius:12px}
.ppb-panneau>summary{cursor:pointer;padding:.85rem 1rem;font-weight:700}
.ppb-corps{padding:0 1rem 1rem}
.ppb-panneau-ouvert{padding:.85rem 1rem}
.ppb-titre-modules{display:flex;justify-content:space-between;align-items:baseline;margin-bottom:.6rem}
.ppb-photo{display:flex;gap:1rem;align-items:center;margin-bottom:1rem}
.ppb-photo img{width:84px;height:84px;object-fit:cover;border-radius:14px;border:1px solid var(--cream-300,#ebe3d5)}
.ppb-photo .form-hint{margin:.1rem 0 .4rem}
.ppb-couleurs{display:flex;flex-wrap:wrap;gap:.6rem}
.ppb-couleurs label{display:flex;flex-direction:column;align-items:center;gap:.2rem;cursor:pointer}
.ppb-couleurs input{position:absolute;opacity:0}
.ppb-couleurs span{width:38px;height:38px;border-radius:50%;border:3px solid #fff;box-shadow:0 0 0 1px var(--cream-400,#d9cebc)}
.ppb-couleurs input:checked+span{box-shadow:0 0 0 3px var(--sage-700,#3b5234)}
.ppb-couleurs input:focus-visible+span{outline:2px solid var(--terra-500,#c4704b);outline-offset:3px}
.ppb-choix{display:flex;flex-direction:column;gap:.3rem}
.ppb-bloc{border:1px solid var(--cream-300,#ebe3d5);border-radius:10px;margin-bottom:.5rem;background:var(--cream-50,#fefdfb)}
.ppb-bloc.cache{opacity:.55}
.ppb-bloc-tete{display:flex;align-items:center;gap:.4rem;padding:.45rem .5rem}
.ppb-bloc-tete .ico{width:1.6rem;text-align:center}
.ppb-bloc-tete .nom{flex:1;font-weight:600;cursor:pointer;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;background:none;border:0;text-align:left;padding:.3rem 0;color:inherit;font-size:inherit}
.ppb-bloc-tete .nom small{font-weight:400;color:var(--text-muted,#7a7468)}
.ppb-ic{border:0;background:none;cursor:pointer;padding:.25rem .4rem;border-radius:6px;font-size:.95rem;line-height:1;color:inherit}
.ppb-ic:hover{background:var(--cream-200,#f5f0e8)}
.ppb-ic:disabled{opacity:.3;cursor:default}
.ppb-bloc-corps{padding:.2rem .8rem .8rem;border-top:1px solid var(--cream-200,#f5f0e8)}
.ppb-bloc-corps .form-group{margin-bottom:.6rem}
.ppb-liste-el{border:1px dashed var(--cream-400,#d9cebc);border-radius:8px;padding:.6rem .7rem .2rem;margin-bottom:.5rem;position:relative;background:#fff}
.ppb-liste-el .ppb-el-outils{position:absolute;top:.2rem;right:.2rem}
.ppb-palette{display:grid;grid-template-columns:repeat(2,1fr);gap:.4rem}
#ppb-palette{display:grid;grid-template-columns:repeat(2,1fr);gap:.4rem}
#ppb-palette button{display:flex;gap:.5rem;align-items:flex-start;text-align:left;border:1px solid var(--cream-300,#ebe3d5);background:#fff;border-radius:8px;padding:.5rem .6rem;cursor:pointer;font-size:.88rem;line-height:1.3;color:inherit}
#ppb-palette button:hover:not(:disabled){border-color:var(--sage-400,#7d9b6f)}
#ppb-palette button:disabled{opacity:.45;cursor:default}
#ppb-palette small{display:block;color:var(--text-muted,#7a7468);font-size:.78rem}
.ppb-ajout{margin-top:.9rem}
.ppb-barre{position:sticky;bottom:0;background:var(--cream-100,#fcf9f3);padding:.7rem 0;display:flex;justify-content:space-between;align-items:center;gap:1rem;border-top:1px solid var(--cream-300,#ebe3d5)}
.ppb-apercu{position:sticky;top:1rem}
.ppb-apercu-outils{display:flex;justify-content:space-between;align-items:center;margin-bottom:.5rem;gap:.5rem}
.ppb-taille{display:inline-flex;border:1px solid var(--cream-400,#d9cebc);border-radius:8px;overflow:hidden}
.ppb-taille button{border:0;background:#fff;padding:.35rem .8rem;cursor:pointer;font-size:.85rem}
.ppb-taille button.actif{background:var(--sage-600,#4a6741);color:#fff}
.ppb-cadre{height:calc(100vh - 9rem);min-height:520px;border:1px solid var(--cream-300,#ebe3d5);border-radius:12px;overflow:hidden;background:#fff;display:flex;justify-content:center}
.ppb-cadre iframe{width:100%;height:100%;border:0;transition:width .2s}
.ppb-cadre.mobile iframe{width:390px;border-left:1px solid var(--cream-300,#ebe3d5);border-right:1px solid var(--cream-300,#ebe3d5)}
@media (max-width:1100px){.ppb{grid-template-columns:minmax(0,1fr)}.ppb-apercu{position:static}.ppb-cadre{height:70vh}}
</style>

<script>
(function () {
  var C = <?= json_encode($conf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var blocs = C.blocs;
  var ouverts = {};
  var form = document.getElementById('ppb-form');
  var zone = document.getElementById('ppb-blocs');
  var palette = document.getElementById('ppb-palette');
  var modifie = false, minuteur = null;

  function el(tag, attrs, enfants) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'texte') n.textContent = attrs[k];
      else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), attrs[k]);
      else if (attrs[k] === true) n.setAttribute(k, '');
      else if (attrs[k] !== false && attrs[k] != null) n.setAttribute(k, attrs[k]);
    });
    (enfants || []).forEach(function (e) { if (e) n.appendChild(e); });
    return n;
  }
  function nouvelId() { return Math.random().toString(36).slice(2, 10); }
  function copie(o) { return JSON.parse(JSON.stringify(o)); }

  function changement() {
    modifie = true;
    document.getElementById('ppb-modifie').textContent = 'Modifications non enregistrées';
    clearTimeout(minuteur);
    minuteur = setTimeout(apercu, 600);
  }

  /** Envoi d'une photo : renvoie le chemin enregistré. */
  function envoyerPhoto(fichier, fin) {
    var fd = new FormData();
    fd.append('photo', fichier);
    fetch(C.photoApi, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) { if (j.chemin) fin(j.chemin); else alert(j.erreur || 'Photo refusée.'); })
      .catch(function () { alert('La photo n\'a pas pu être envoyée. Vérifiez la connexion.'); });
  }

  function champ(def, valeur, maj) {
    var g = el('div', { class: 'form-group' });
    if (def.t === 'case') {
      var cb = el('input', { type: 'checkbox' });
      cb.checked = !!valeur;
      cb.addEventListener('change', function () { maj(cb.checked); });
      g.appendChild(el('label', { class: 'form-check', style: 'margin:0' }, [cb, el('span', { texte: ' ' + def.label })]));
      return g;
    }
    g.appendChild(el('label', { class: 'form-label', texte: def.label }));
    var input;
    if (def.t === 'textarea') {
      input = el('textarea', { class: 'form-control', rows: def.lignes || 3, maxlength: def.max });
      input.value = valeur || '';
    } else if (def.t === 'select') {
      input = el('select', { class: 'form-control' });
      Object.keys(def.choix).forEach(function (k) {
        var o = el('option', { value: k, texte: def.choix[k] });
        if (k === valeur) o.selected = true;
        input.appendChild(o);
      });
    } else if (def.t === 'photo') {
      var img = el('img', { src: valeur ? C.uploads + valeur : '', alt: '', style: 'width:96px;height:72px;object-fit:cover;border-radius:8px;' + (valeur ? '' : 'display:none') });
      var fichier = el('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', hidden: true });
      var retirer = el('button', { type: 'button', class: 'btn btn-outline btn-sm', texte: 'Retirer', style: valeur ? '' : 'display:none' });
      fichier.addEventListener('change', function () {
        if (!fichier.files[0]) return;
        envoyerPhoto(fichier.files[0], function (chemin) { maj(chemin); img.src = C.uploads + chemin; img.style.display = ''; retirer.style.display = ''; });
      });
      retirer.addEventListener('click', function () { maj(''); img.style.display = 'none'; retirer.style.display = 'none'; });
      g.appendChild(el('div', { style: 'display:flex;gap:.6rem;align-items:center;flex-wrap:wrap' }, [img, el('label', { class: 'btn btn-outline btn-sm', texte: 'Choisir une photo' }, [fichier]), retirer]));
      return g;
    } else {
      input = el('input', { type: def.t === 'url' ? 'url' : 'text', class: 'form-control', maxlength: def.max, placeholder: def.t === 'url' ? 'https://…' : '' });
      input.value = valeur || '';
    }
    input.addEventListener(def.t === 'select' ? 'change' : 'input', function () { maj(input.value); });
    g.appendChild(input);
    if (def.aide) g.appendChild(el('p', { class: 'form-hint', texte: def.aide }));
    return g;
  }

  function liste(def, valeurs, maj) {
    var boite = el('div', { class: 'form-group' }, [el('label', { class: 'form-label', texte: def.label })]);
    var cont = el('div');
    boite.appendChild(cont);
    function dessiner() {
      cont.innerHTML = '';
      valeurs.forEach(function (v, i) {
        var outils = el('div', { class: 'ppb-el-outils' }, [
          el('button', { type: 'button', class: 'ppb-ic', title: 'Monter', texte: '↑', disabled: i === 0, onclick: function () { valeurs.splice(i - 1, 0, valeurs.splice(i, 1)[0]); maj(valeurs); dessiner(); } }),
          el('button', { type: 'button', class: 'ppb-ic', title: 'Descendre', texte: '↓', disabled: i === valeurs.length - 1, onclick: function () { valeurs.splice(i + 1, 0, valeurs.splice(i, 1)[0]); maj(valeurs); dessiner(); } }),
          el('button', { type: 'button', class: 'ppb-ic', title: 'Supprimer', texte: '✕', onclick: function () { valeurs.splice(i, 1); maj(valeurs); dessiner(); } })
        ]);
        var carte = el('div', { class: 'ppb-liste-el' }, [outils]);
        Object.keys(def.champs).forEach(function (k) {
          carte.appendChild(champ(def.champs[k], v[k], function (x) { v[k] = x; maj(valeurs); }));
        });
        cont.appendChild(carte);
      });
      if (valeurs.length < def.max) {
        cont.appendChild(el('button', { type: 'button', class: 'btn btn-outline btn-sm', texte: '+ ' + def.ajout, onclick: function () {
          var n = {};
          Object.keys(def.champs).forEach(function (k) { var t = def.champs[k].t; n[k] = t === 'case' ? false : (t === 'select' ? Object.keys(def.champs[k].choix)[0] : ''); });
          valeurs.push(n); maj(valeurs); dessiner();
        } }));
      }
    }
    dessiner();
    return boite;
  }

  function dessinerBlocs() {
    zone.innerHTML = '';
    blocs.forEach(function (b, i) {
      var m = C.modules[b.type];
      var ouvert = !!ouverts[b.id];
      var tete = el('div', { class: 'ppb-bloc-tete' }, [
        el('span', { class: 'ico', 'aria-hidden': 'true', texte: m.icone }),
        el('button', { type: 'button', class: 'nom', 'aria-expanded': ouvert ? 'true' : 'false', onclick: function () { ouverts[b.id] = !ouvert; dessinerBlocs(); } }, [
          document.createTextNode(b.titre || m.label), el('small', { texte: b.titre && b.titre !== m.label ? '  · ' + m.label : '' })
        ]),
        el('button', { type: 'button', class: 'ppb-ic', title: 'Monter', texte: '↑', disabled: i === 0, onclick: function () { blocs.splice(i - 1, 0, blocs.splice(i, 1)[0]); changement(); dessinerBlocs(); } }),
        el('button', { type: 'button', class: 'ppb-ic', title: 'Descendre', texte: '↓', disabled: i === blocs.length - 1, onclick: function () { blocs.splice(i + 1, 0, blocs.splice(i, 1)[0]); changement(); dessinerBlocs(); } }),
        m.fixe ? null : el('button', { type: 'button', class: 'ppb-ic', title: b.visible ? 'Masquer (le contenu est gardé)' : 'Afficher', texte: b.visible ? '👁' : '🚫', onclick: function () { b.visible = !b.visible; changement(); dessinerBlocs(); } }),
        m.fixe ? null : el('button', { type: 'button', class: 'ppb-ic', title: 'Supprimer le module', texte: '🗑', onclick: function () {
          if (!confirm('Supprimer le module « ' + (b.titre || m.label) + ' » et son contenu ?')) return;
          blocs.splice(i, 1); changement(); dessinerBlocs(); dessinerPalette();
        } })
      ]);
      var carte = el('div', { class: 'ppb-bloc' + (b.visible ? '' : ' cache') }, [tete]);
      if (ouvert) {
        var corps = el('div', { class: 'ppb-bloc-corps' });
        corps.appendChild(champ({ t: 'text', label: 'Titre affiché', max: 100 }, b.titre, function (v) { b.titre = v; changement(); tete.querySelector('.nom').firstChild.textContent = v || m.label; }));
        var defs = C.champs[b.type];
        Object.keys(defs).forEach(function (k) {
          var d = defs[k];
          if (b.type === 'seances' && k === 'offres' && b.source === 'prestations' && C.resa.seances.length) return; // rempli par les Réglages
          corps.appendChild(d.t === 'liste'
            ? liste(d, b[k], function (v) { b[k] = v; changement(); })
            : champ(d, b[k], function (v) { b[k] = v; changement(); if (k === 'source' || k === 'mode') dessinerBlocs(); }));
        });
        if (b.type === 'seances' && b.source === 'prestations') corps.appendChild(el('div', { class: 'form-hint' }, C.resa.seances.length
          ? [el('ul', { style: 'margin:.2rem 0 .5rem;padding-left:1.2rem' }, C.resa.seances.map(function (s) { return el('li', { texte: s }); })), el('a', { href: C.lienSeances, target: '_blank', texte: 'Modifier mes séances' })]
          : [document.createTextNode('Aucune séance dans vos Réglages : les formats ci-dessus sont affichés. '), el('a', { href: C.lienSeances, target: '_blank', texte: 'Ajouter mes séances' })]));
        if (b.type === 'articles') corps.appendChild(el('p', { class: 'form-hint', texte: 'Rempli automatiquement avec les articles NaturoVisio que vous avez relus. Masqué tant qu\'il n\'y en a pas.' }));
        if (b.type === 'rdv') corps.appendChild(el('p', { class: 'form-hint', }, b.mode === 'demande'
          ? [document.createTextNode('Le visiteur écrit ses disponibilités, vous le recontactez. Les demandes arrivent dans « Demandes de RDV ».')]
          : [document.createTextNode(C.resa.active ? 'Réservation en ligne activée : le visiteur choisit sa séance et son créneau. Le formulaire reste proposé si aucun créneau ne lui convient. ' : 'Réservation en ligne pas encore activée : le formulaire de demande est affiché en attendant. '),
             el('a', { href: C.lienResa, target: '_blank', texte: C.resa.active ? 'Horaires et règles' : 'Préparer mes créneaux' })]));
        carte.appendChild(corps);
      }
      zone.appendChild(carte);
    });
  }

  function dessinerPalette() {
    palette.innerHTML = '';
    Object.keys(C.modules).forEach(function (t) {
      var m = C.modules[t];
      if (m.fixe) return;
      var pris = m.unique && blocs.some(function (b) { return b.type === t; });
      palette.appendChild(el('button', { type: 'button', disabled: pris, title: pris ? 'Déjà sur la page' : 'Ajouter', onclick: function () {
        var n = copie(C.modeles[t]); n.id = nouvelId();
        var posRdv = blocs.findIndex(function (b) { return b.type === 'rdv'; });
        blocs.splice(posRdv >= 0 ? posRdv : blocs.length, 0, n);
        ouverts[n.id] = true; changement(); dessinerBlocs(); dessinerPalette();
      } }, [el('span', { 'aria-hidden': 'true', texte: m.icone }), el('span', {}, [document.createTextNode(m.label), el('small', { texte: m.desc })])]));
    });
  }

  function identite() {
    var fd = new FormData(form), o = { themes: fd.getAll('themes[]') };
    ['nom_affiche', 'titre', 'accroche', 'ville', 'modalites', 'email_public', 'telephone_public', 'certification', 'photo'].forEach(function (k) { o[k] = fd.get(k) || ''; });
    return o;
  }
  function apparence() {
    var fd = new FormData(form);
    return { couleur: fd.get('couleur'), entete: fd.get('entete'), police: fd.get('police') };
  }
  function remplirApercu(f) {
    f.elements.identite.value = JSON.stringify(identite());
    f.elements.apparence.value = JSON.stringify(apparence());
    f.elements.blocs.value = JSON.stringify(blocs);
  }
  function apercu() {
    var f = document.getElementById('ppb-apercu-form');
    remplirApercu(f);
    f.target = 'ppb-apercu';
    f.submit();
  }
  document.getElementById('ppb-onglet').addEventListener('click', function () {
    var f = document.getElementById('ppb-apercu-form');
    remplirApercu(f);
    f.target = '_blank';
    f.submit();
    f.target = 'ppb-apercu';
  });
  document.querySelectorAll('[data-taille]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('[data-taille]').forEach(function (x) { x.classList.toggle('actif', x === b); });
      document.querySelector('.ppb-cadre').classList.toggle('mobile', b.getAttribute('data-taille') === 'mobile');
    });
  });

  // Portrait
  var cible = document.querySelector('[data-photo-cible]');
  var champPhoto = cible.querySelector('input[name=photo]'), imgPhoto = cible.querySelector('img'), retirerPhoto = cible.querySelector('[data-retirer]');
  cible.querySelector('input[type=file]').addEventListener('change', function (e) {
    if (!e.target.files[0]) return;
    envoyerPhoto(e.target.files[0], function (chemin) { champPhoto.value = chemin; imgPhoto.src = C.uploads + chemin; imgPhoto.hidden = false; retirerPhoto.hidden = false; changement(); });
  });
  retirerPhoto.addEventListener('click', function () { champPhoto.value = ''; imgPhoto.hidden = true; retirerPhoto.hidden = true; changement(); });

  form.addEventListener('input', function (e) { if (!zone.contains(e.target)) changement(); });
  form.addEventListener('change', function (e) { if (!zone.contains(e.target)) changement(); });
  form.addEventListener('submit', function () { document.getElementById('ppb-blocs-json').value = JSON.stringify(blocs); modifie = false; });
  window.addEventListener('beforeunload', function (e) { if (modifie) { e.preventDefault(); e.returnValue = ''; } });

  dessinerBlocs();
  dessinerPalette();
  apercu();
})();
</script>
