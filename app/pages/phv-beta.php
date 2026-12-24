<?php
/**
 * PHV : édition au format « document cabinet » (remplace l'ancien PHV de l'étape 6).
 */
require_once __DIR__ . '/../data/phv-beta.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getGet('id');
// Atelier : préparer un modèle de PHV hors consultation (Mon compte › Modèles de PHV).
// ?modele=ID modifie un modèle ; ?modele=nouveau&depuis=base|vide|ID en crée un.
$atelier = getGet('modele') !== '';
$modeleId = 0;
$modeleNom = '';

try {
  if ($atelier) {
    $consultId = 0;
    $modeleId = ctype_digit(getGet('modele')) ? (int)getGet('modele') : 0;
    $depuis = getGet('depuis', 'base');
    $source = phvModeleCharger($db, $userId, $modeleId ? (string)$modeleId : (preg_match('/^(base|vide|\d{1,10})$/', $depuis) ? $depuis : 'base'));
    if (!$source) {
        flashSet('error', 'Modèle introuvable.');
        redirect('phv-modeles');
    }
    $modeleNom = $modeleId ? $source['nom'] : (ctype_digit($depuis) ? $source['nom'] . ' (copie)' : '');
    $consultation = ['id' => 0, 'client_id' => 0, 'client_prenom' => 'Prénom du client', 'client_nom' => '', 'client_dob' => null,
        'client_profession' => null, 'date_consultation' => date('Y-m-d'), 'motif' => ''];
    $contenu = array_merge(phvModeleAppliquer(['sections' => [], 'produits' => []], $source, false), ['fiches' => [], 'nouveau' => !$modeleId]);
    $partage = false;
  } else {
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
        $st = $db->prepare("SELECT * FROM phv_beta WHERE consultation_id = ? AND user_id = ?");
        $st->execute([$consultId, $userId]);
        $partage = $st->fetch() ?: null;
    } catch (PDOException $e) {
        $partage = false; // colonnes créées au prochain déploiement
    }
  }
} catch (PDOException $e) {
    echo '<div class="page-body"><div class="card"><div class="card-body">Le PHV sera disponible après le prochain déploiement (tables à créer).</div></div></div>';
    return;
}

// Suivi : le PHV précédent du client peut servir de départ
$phvAvant = $atelier ? null : phvBetaPrecedent($db, $userId, $consultation);
// Adresse du client, pour l'envoi du programme
require_once __DIR__ . '/../data/email.php';
$coord = [];
if (!$atelier) {
    $stc = $db->prepare("SELECT email, telephone FROM clients WHERE id = ? AND user_id = ?");
    $stc->execute([(int)$consultation['client_id'], $userId]);
    $coord = $stc->fetch() ?: [];
}
$envoiPossible = !$atelier && emailPret() && emailAdresseValide((string)($coord['email'] ?? ''));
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
$style = phvStyleCharger($db, $userId);
$titresStyle = $style['titres'];
$groupes = phvBetaGroupes();
$icones = ['objectifs' => '🎯', 'alimentation' => '🥗', 'menu' => '🍽️', 'activite' => '🚶', 'stress' => '🌿', 'produits' => '💊', 'autres' => '✨'];
$modulesStd = [];
foreach ($groupes as $cle => $_) {
    $modulesStd[$cle] = ['titre' => $titresStyle[$cle] ?? $cle, 'ico' => $icones[$cle] ?? '•'];
}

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

// Jamais composé : le modèle de départ (réglage « Modèles de PHV ») s'applique ; enregistré au premier « Enregistrer »
if (!empty($contenu['sans_modules'])) {
    $modeleDepart = phvModeleCharger($db, $userId, phvModeleDefaut($db, $userId));
    if ($modeleDepart) {
        $contenu = array_merge($contenu, phvModeleAppliquer($contenu, $modeleDepart, false));
    }
}
$modules = $contenu['modules'];
$mesModeles = phvModeles($db, $userId);
$rdvAgenda = phvBetaProchainRdv($db, $userId, (int)$consultation['client_id']);
$aVerifierIa = !empty($contenu['ia']['a_verifier']);

// Générateur IA : formules Pro et Premium (rien n'apparaît en Essentiel)
require_once __DIR__ . '/../data/ia.php';
require_once __DIR__ . '/../data/consultation-beta.php';
$iaDispo = !$atelier && iaAccesBrouillon($userId) || (isAdmin() && iaCle() !== null && iaConfig()['active']);
$iaRefus = null;
$iaCout = '';
if ($iaDispo) {
    $seanceIa = consultBetaCharger($db, $consultId, $userId);
    $iaRefus = iaRefusSeance($seanceIa);
    $soldeIa = iaSolde($db, $userId)['disponibles'];
    $iaCout = iaSeanceDejaComptee($db, $userId, $consultId) || isAdmin()
        ? 'Compris dans les crédits déjà comptés pour cette séance.'
        : iaPrixAction('seance') . ' crédits (comptés une fois pour la séance)' . ($soldeIa !== null ? ', il vous en reste ' . $soldeIa : '') . '.';
}
$flashPage = flashGet();

// Données des blocs pour le constructeur
$palette = phvBetaPalette();
$typesLibres = phvBetaTypesLibres();
$defauts = [];
foreach ($typesLibres as $t => $_) {
    $defauts[$t] = phvBetaDonneesDefaut($t);
}
$retourQuitter = $atelier ? url('phv-modeles') : ($seance ? url('consultation-beta', ['id' => $consultId]) : url('consultations'));
$polices = phvStylePolices();
// Mise en page (réglages communs à tous les PHV) : le document du constructeur a le même rendu que le PDF
$praticienDoc = phvStylePraticien($db, $userId, $style);
$ageDoc = phvBetaAge($consultation['client_dob'] ?? null);
$consultantDoc = implode(' — ', array_filter([$consultation['client_prenom'], $ageDoc ? $ageDoc . ' ans' : null, $consultation['client_profession'] ?: null]));
$ouvrirStyle = getGet('onglet') === 'style';
?>
<style>
/* ---- Constructeur de PHV en plein écran : blocs | document | réglages ---- */
body.plein-ecran .sidebar,body.plein-ecran .mobile-topbar,body.plein-ecran .sidebar-overlay{display:none!important}
body.plein-ecran .main-content{margin-left:0!important}
.pc{position:fixed;inset:0;z-index:40;display:grid;grid-template-rows:auto minmax(0,1fr);background:#f3efe7;color:#1f2a1c}
.pc *{box-sizing:border-box}
.pc-top{display:flex;align-items:center;gap:.6rem;padding:.55rem 1rem;background:#fffdf9;border-bottom:1px solid #e6dfd2;flex-wrap:wrap}
.pc-quitter{display:inline-flex;align-items:center;gap:.3rem;color:#3b5234;text-decoration:none;font-weight:600;min-height:40px;padding:0 .4rem;border-radius:8px}
.pc-quitter:hover{background:#eef2ea}
.pc-titre{flex:1 1 220px;min-width:0}
.pc-titre h1{font:700 1.15rem/1.2 Georgia,serif;margin:0;color:#2f4129;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pc-titre p{margin:0;font-size:.8rem;color:#6b7280;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pc-top .btn{min-height:40px;white-space:nowrap}
.pc-top select{min-height:40px;max-width:190px;border:1px solid #d6cfc1;border-radius:8px;padding:0 .5rem;background:#fff;font:inherit}
.btn-ia{border:1px solid #b9a6ec!important;color:#5b3fb0!important;background:#fff!important}
.btn-ia:hover{background:#f5f1fd!important}
.pc-etat{font-size:.78rem;color:#6b7280;min-width:7.5em;text-align:right}
.pc-etat.modif{color:#a85a3a}
.pc-vues{display:none}
.pc-form{display:contents}
.pc-cols{display:grid;grid-template-columns:300px minmax(0,1fr) 330px;min-height:0}
.pc-g,.pc-d{overflow:auto;background:#fffdf9;padding:.9rem}
.pc-g{border-right:1px solid #e6dfd2}.pc-d{border-left:1px solid #e6dfd2}
.pc-c{overflow:auto;padding:1.25rem 1.25rem 4rem;scroll-padding:1rem}
.pc h2.pc-h{font:600 .72rem/1 system-ui,sans-serif;text-transform:uppercase;letter-spacing:.06em;color:#5f6459;margin:1.1rem 0 .5rem}
.pc h2.pc-h:first-child{margin-top:.2rem}
.pc-onglets{display:flex;background:#efe9de;border-radius:10px;padding:3px;margin-bottom:.4rem}
.pc-onglets button{flex:1;border:0;background:none;border-radius:8px;padding:.45rem .3rem;font-size:.82rem;white-space:nowrap;font-weight:600;cursor:pointer;color:#4a5240;min-height:38px}
.pc-onglets button[aria-selected=true]{background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.1);color:#2f4129}
.pc-tuile{display:flex;align-items:center;gap:.6rem;border:1px solid #e6dfd2;background:#fff;border-radius:10px;padding:.5rem .55rem;margin-bottom:.4rem;cursor:grab;user-select:none}
.pc-tuile:hover{border-color:#a6bc9b}
.pc-tuile .ic{width:30px;height:30px;border-radius:8px;background:#eef2ea;display:grid;place-items:center;flex:none;font-size:1rem}
.pc-tuile b{display:block;font-size:.88rem}
.pc-tuile small{display:block;color:#4b5563;font-size:.74rem;line-height:1.25}
.pc-tuile .t{flex:1;min-width:0}
.pc-tuile .plus{border:0;background:#eef2ea;color:#2f4129;border-radius:8px;width:34px;height:34px;font-size:1.2rem;cursor:pointer;flex:none}
.pc-tuile .plus:hover{background:#2f4129;color:#fff}
.pc-tuile.dans{cursor:default;opacity:.9}
.pc-tuile.dans .plus{background:none;font-size:.95rem;color:#5a7a4c}
.pc-note{font-size:.78rem;color:#5b6270;margin:.3rem 0}
.pc-note a{text-decoration:underline}
/* document */
.pc-page{max-width:820px;margin:0 auto;background:#fff;border-radius:6px;box-shadow:0 1px 2px rgba(0,0,0,.06),0 12px 40px rgba(60,45,20,.10);padding:2.2rem 2.4rem 3rem;min-height:70vh}
.pc-page{font-size:1rem}
#pcEntete,#pcFin{cursor:pointer;border-radius:8px;outline:1.5px dashed transparent;outline-offset:6px;transition:outline-color .15s}
#pcEntete:hover,#pcEntete:focus-visible,#pcFin:hover,#pcFin:focus-visible{outline-color:#d8cfbd}
#pcFin{margin-top:1rem}
/* mise en page (onglet de gauche) */
.pc-st fieldset{border:0;border-top:1px solid #e6dfd2;padding:.7rem 0 .2rem;margin:0}
.pc-st legend{font:700 .78rem/1 system-ui,sans-serif;text-transform:uppercase;letter-spacing:.05em;color:#7a6f5a;padding:0 .4rem 0 0}
.pc-st .pc-champ textarea{width:100%;border:1px solid #d6cfc1;border-radius:8px;padding:.45rem .55rem;font:inherit;min-height:60px;resize:vertical}
.pc-st .pc-2{display:grid;grid-template-columns:1fr 1fr;gap:.5rem}
.pc-st input[type=color]{width:100%;height:40px;border:1px solid #d6cfc1;border-radius:8px;padding:2px;background:#fff}
.pc-st .pc-coche{display:flex;gap:.45rem;align-items:center;font-size:.85rem;margin:.2rem 0;cursor:pointer}
.pc-st .pc-coche input{width:18px;height:18px;flex:none}
.pc-st .pc-mods{display:grid;grid-template-columns:repeat(auto-fill,minmax(110px,1fr));gap:.35rem}
.pc-st .pc-mods label{border:1.5px solid #e1d9c9;border-radius:10px;padding:.45rem .5rem;cursor:pointer;font-size:.8rem;background:#fff}
.pc-st .pc-mods label:has(input:checked){border-color:#2f4129;background:#f2f6ef}
.pc-st .pc-mods input{position:absolute;opacity:0;pointer-events:none}
.pc-st .pc-mods b{display:block;font-size:.85rem}
.pc-st .pc-logo{display:flex;gap:.5rem;align-items:center;flex-wrap:wrap}
.pc-st .pc-logo img{max-height:44px;max-width:120px;object-fit:contain;border:1px solid #eee;border-radius:6px;background:#fff}
.pc-st-etat{font-size:.78rem;color:#5a7a4c;min-height:1.2em;margin:.2rem 0 .4rem}
.pc-st-etat.err{color:#b3261e}
.pc-st .pc-mesmod{list-style:none;margin:.3rem 0 0;padding:0}
.pc-st .pc-mesmod li{display:flex;align-items:center;gap:.3rem;padding:.25rem 0;border-bottom:1px solid #f0ebe1;font-size:.85rem}
.pc-st .pc-mesmod span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.pc-st .pc-mesmod button{border:0;background:none;cursor:pointer;border-radius:6px;padding:.3rem .4rem;color:#5a5446}
.pc-st .pc-mesmod button:hover{background:#f1ece2}
<?= phvBetaCssBlocs() ?>
.pb-mod{position:relative;border:1.5px dashed transparent;border-radius:10px;padding:.55rem .7rem .7rem 2rem;margin:0 -.7rem .35rem -2rem;transition:border-color .15s,background .15s}
.pb-mod:hover{border-color:#e3dccd}
.pb-mod.sel{border:1.5px solid var(--c2);background:#fffcf8}
.pb-mod.pb-masque{display:none}
.pb-mod.flash{animation:pcFlash 1.2s}
@keyframes pcFlash{0%{background:#fff3c4}100%{background:transparent}}
.pb-mod.glisse{opacity:.4}
.pb-poignee{position:absolute;left:.3rem;top:.55rem;width:24px;height:30px;display:grid;place-items:center;color:#b5ad9c;cursor:grab;border-radius:6px;font-size:1rem;line-height:1;user-select:none}
.pb-poignee:hover,.pb-poignee:focus-visible{background:#f1ece2;color:#4a5240}
.pb-tete{display:flex;align-items:center;gap:.5rem;min-height:30px}
.pb-tete h3{font:700 1.15rem/1.25 var(--ft);color:var(--c1);margin:0}
.pb-tete .pb-t-libre{flex:1;font:700 1.1rem var(--ft);color:var(--c1);border:1px solid transparent;border-radius:6px;padding:.15rem .35rem;background:none;margin-left:-.35rem}
.pb-tete .pb-t-libre:hover,.pb-tete .pb-t-libre:focus{border-color:#ddd;background:#fff}
.pb-badge-ia{font:600 .65rem/1 system-ui,sans-serif;color:#6b4fb0;background:#efe9fb;border-radius:99px;padding:.3rem .5rem}
.pc-sans-ia .pb-badge-ia{display:none}
.pb-mod.ia-v{background:#fbf9fe}
.pc-sans-ia .pb-mod.ia-v{background:none}
.pb-corps h4{margin:.7rem 0 .2rem;font-size:.92rem;color:#3b3b36;font-family:inherit}
.pb-lignes{width:100%;border:1px solid transparent;border-radius:8px;padding:.35rem .5rem;font:inherit;font-size:.95rem;line-height:1.55;resize:none;background:#fbfaf7;min-height:2.6rem;overflow:hidden;color:inherit}
.pb-lignes:hover{border-color:#e6dfd2}
.pb-lignes:focus{outline:none;border-color:var(--c2);background:#fff}
.pb-lignes::placeholder{color:#a8a294}
.pb-citation{font-style:italic;text-align:center}
[data-p]{border-radius:4px;outline:none;min-width:1.5em;display:inline-block}
[data-p]:hover{background:#f6f3ec}[data-p]:focus{background:#fff6e8;box-shadow:0 0 0 2px #f3ccb0}
[data-p]:empty::before{content:attr(data-vide);color:#b5ad9c}
.pb-x{border:0;background:none;color:#b5ad9c;cursor:pointer;width:26px;height:26px;border-radius:6px;opacity:0;flex:none;font-size:.95rem;vertical-align:middle}
.pb-mod:hover .pb-x,.pb-x:focus{opacity:1}.pb-x:hover{background:#fdecea;color:#c62828}
@media (hover:none){.pb-x{opacity:.6}}
.pb-ajout-ligne{border:0;background:none;color:#5a7a4c;cursor:pointer;font-size:.85rem;padding:.3rem 0;margin-top:.2rem}
.pb-ajout-ligne:hover{text-decoration:underline}
.b-crs li{display:flex;align-items:center}.b-crs li::before{flex:none}
.pc-marque{height:4px;border-radius:4px;background:var(--c2);margin:.2rem 0;box-shadow:0 0 0 3px rgba(196,112,75,.15)}
.pc-vide-doc{border:2px dashed #ddd5c4;border-radius:12px;padding:2rem;text-align:center;color:#8a8577}
/* produits */
.pb-table{width:100%;border-collapse:collapse;font-size:.9rem}
.pb-table td,.pb-table th{border-bottom:1px solid #eef0ee;padding:.45rem;vertical-align:top;text-align:left}
.pb-table img{width:44px;height:44px;object-fit:contain;border-radius:6px;background:#f5f7f4}
.pb-table input{width:100%}
/* fiches (bibliothèque) */
.pb-fiche{border:1px solid #e5e7eb;border-radius:10px;padding:.6rem .75rem;margin-bottom:.5rem;background:#fff}
.pb-fiche.on{border-color:#2d5a3d;box-shadow:0 0 0 1px #2d5a3d inset}
.pb-fiche label{display:flex;gap:.5rem;align-items:flex-start;font-weight:600;font-size:.9rem;cursor:pointer}
.pb-fiche small{display:block;color:#6b7280;font-weight:400}
.pb-fiche .pb-acts{display:flex;gap:.4rem;flex-wrap:wrap;margin-top:.4rem}
.pb-prodsugg{display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.35rem}
.pb-chip{font-size:.78rem;border:1px solid #d1d5db;background:#f6f8f5;border-radius:999px;padding:.15rem .6rem;cursor:pointer}
.pb-idees{white-space:pre-wrap;font-size:.8rem;color:#4b5563;background:#f8faf7;border-radius:8px;padding:.5rem;margin-top:.4rem;max-height:180px;overflow:auto}
.pc-g .card{box-shadow:none;border:1px solid #e6dfd2}
/* colonne de droite */
.pc-carte{border:1px solid #e6dfd2;border-radius:12px;padding:.8rem;margin-bottom:.8rem;background:#fff;font-size:.88rem}
.pc-champ{display:grid;gap:.25rem;margin-bottom:.6rem}
.pc-champ label{font-size:.8rem;font-weight:600;color:#4a5240}
.pc-champ input[type=text],.pc-champ select{width:100%;border:1px solid #d6cfc1;border-radius:8px;padding:.45rem .55rem;font:inherit;background:#fff;min-height:40px}
.pc-champ input[type=range]{width:100%}
.pc-btns{display:flex;flex-wrap:wrap;gap:.35rem}
.pc-btns .btn{min-height:38px}
.pc-plan{list-style:none;margin:0;padding:0;counter-reset:p}
.pc-plan li{counter-increment:p}
.pc-plan button{display:flex;gap:.5rem;width:100%;text-align:left;border:0;background:none;padding:.4rem .5rem;border-radius:8px;cursor:pointer;font:inherit;font-size:.86rem;color:inherit}
.pc-plan button::before{content:counter(p);color:#9a9486;width:1.2em;text-align:right;flex:none}
.pc-plan button:hover{background:#f3efe7}.pc-plan .on button{background:#eef2ea;font-weight:600}
.pc-ia{border:2px solid #e08a00;border-radius:12px;background:#fff;margin-bottom:.8rem;font-size:.86rem}
.pc-ia>summary{list-style:none;cursor:pointer;padding:.7rem .8rem;font-weight:700}
.pc-ia>summary::-webkit-details-marker{display:none}
.pc-ia .corps{padding:0 .8rem .8rem}
.pc-ia ul{margin:.3rem 0 .6rem;padding-left:1.1rem}
.pc-ia.ok{border:1px solid #a6bc9b;background:#f4f7f2}
.pc-ia.ok>summary{font-weight:600;color:#2f4129;padding:.5rem .8rem}
.pc-ia label{display:flex;gap:.5rem;align-items:center;font-weight:600;cursor:pointer}
.pc-ia input[type=checkbox]{width:20px;height:20px;flex:none}
.pc-flash{margin:0 auto 1rem;max-width:820px}
.pc-liens a{display:block;padding:.35rem 0;color:#3b5234}
/* fenêtres */
.pc-dlg{margin:auto;border:0;border-radius:16px;padding:1.3rem;width:min(620px,calc(100% - 24px));max-height:calc(100% - 24px);box-shadow:0 30px 80px rgba(0,0,0,.3)}
.pc-dlg .btn:disabled{opacity:.45;cursor:not-allowed}
.pc-dlg::backdrop{background:rgba(20,25,18,.45)}
.pc-dlg h3{font:700 1.3rem/1.2 Georgia,serif;margin:0 0 .3rem;color:#2f4129}
.pc-dlg .m{color:#6b7280;font-size:.88rem;margin:0 0 .8rem}
.pc-dlg textarea{width:100%;min-height:90px;border:1px solid #d6cfc1;border-radius:10px;padding:.6rem;font:inherit}
.pc-opts{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.6rem;margin:.7rem 0}
.pc-opts label{font-size:.78rem;font-weight:600;color:#4a5240;display:grid;gap:.25rem}
.pc-opts select{border:1px solid #d6cfc1;border-radius:8px;padding:.45rem;font:inherit;background:#fff;min-height:40px}
.pc-garde{display:grid;gap:.25rem;font-size:.85rem;background:#f4f7f2;border-radius:10px;padding:.6rem .8rem;margin:.6rem 0}
.pc-garde .non{color:#a85a3a}
.pc-act{display:flex;gap:.5rem;justify-content:flex-end;flex-wrap:wrap;margin-top:.8rem}
.pc-prog{position:fixed;inset:0;z-index:60;background:rgba(255,253,249,.94);display:grid;place-items:center;padding:16px}
.pc-prog[hidden]{display:none}
.pc-prog div{max-width:420px;font-size:.95rem}
.pc-prog h3{font:700 1.3rem Georgia,serif;color:#2f4129}
.pc-prog p{margin:.5rem 0;color:#6b7280;display:flex;gap:.6rem;align-items:center}
.pc-prog p.f{color:#1f2a1c}.pc-prog p.f::before{content:"✓";color:#5a7a4c;font-weight:700;width:14px}
.pc-prog p:not(.f)::before{content:"";width:12px;height:12px;border:2px solid #ddd;border-top-color:#c4704b;border-radius:50%;animation:pcTour .8s linear infinite}
@keyframes pcTour{to{transform:rotate(1turn)}}
@media (prefers-reduced-motion:reduce){.pc *{transition:none!important;animation:none!important}}
/* écrans moyens et petits : une colonne à la fois */
@media (max-width:1100px){
  .pc-cols{grid-template-columns:minmax(0,1fr)}
  .pc-vues{display:flex;gap:4px;padding:.35rem .6rem;background:#fffdf9;border-bottom:1px solid #e6dfd2}
  .pc-vues button{flex:1;border:0;border-radius:8px;background:none;min-height:40px;font-weight:600;color:#4a5240}
  .pc-vues button[aria-selected=true]{background:#eef2ea;color:#2f4129}
  .pc{grid-template-rows:auto auto minmax(0,1fr)}
  .pc:not([data-vue=g]) .pc-g,.pc:not([data-vue=c]) .pc-c,.pc:not([data-vue=d]) .pc-d{display:none}
  .pc-g,.pc-d{border:0}
}
@media (max-width:1400px){.pc-titre{flex-basis:170px}.pc-top select{max-width:140px}.pc-top .btn{padding-left:.9rem;padding-right:.9rem}}
@media (max-width:640px){
  .pc-top{padding:.45rem .6rem;gap:.4rem}
  .pc-cache-m{display:none}
  .pc-titre{flex-basis:100%;order:-1}
  .pc-top select{max-width:130px}
  .pc-etat{display:none}
  .pc-c{padding:.6rem .5rem 3rem}
  .pc-page{padding:1.2rem 1rem 2rem}
  .pb-mod{padding-left:1.8rem;margin-left:-.4rem;margin-right:-.4rem}
  .pc-opts{grid-template-columns:minmax(0,1fr)}
}
</style>
<style id="pcStyleDoc"><?= phvStyleCssPortee($style) ?></style>

<div class="pc" id="pc" data-vue="<?= $ouvrirStyle ? 'g' : 'c' ?>">
<form method="POST" action="<?= $atelier ? url('phv-beta', ['modele' => $modeleId ?: 'nouveau']) : url('phv-beta', ['id' => $consultId]) ?>" id="pbForm" class="pc-form">
    <input type="hidden" name="action" value="<?= $atelier ? 'phv-modele-save' : 'phv-beta-save' ?>">
    <?php if ($atelier): ?><input type="hidden" name="modele_id" value="<?= $modeleId ?>"><?php endif; ?>
    <input type="hidden" name="consultation_id" value="<?= $consultId ?>">
    <?php if (!$atelier): ?><input type="hidden" name="version" value="<?= phvBetaVersion($db, $consultId) ?>"><?php endif; ?>
    <input type="hidden" name="apres" id="pbApres" value="">
    <input type="hidden" name="modules_json" id="pbModulesJson" value="">
    <input type="hidden" name="modele_op" id="pcModeleOp" value="">
    <input type="hidden" name="modele_cle" id="pcModeleCle" value="">
    <input type="hidden" name="ia_generer" id="pcIaGenerer" value="">

    <header class="pc-top">
        <a class="pc-quitter" href="<?= e($retourQuitter) ?>" title="<?= $atelier ? 'Retour à mes modèles' : ($seance ? 'Retour aux notes de séance' : 'Retour aux consultations') ?>">← <span class="pc-cache-m">Quitter</span></a>
        <?php if ($atelier): ?>
        <div class="pc-titre">
            <h1>Modèle de PHV</h1>
            <input type="text" name="modele_nom" id="pcAtelierNom" required maxlength="120" value="<?= e($modeleNom) ?>" placeholder="Nom du modèle (ex. : Sommeil et stress)" aria-label="Nom du modèle" style="width:100%;max-width:340px;border:1px solid #d6cfc1;border-radius:8px;padding:.3rem .5rem;font:inherit;font-size:.85rem;margin-top:.15rem">
        </div>
        <?php else: ?>
        <div class="pc-titre">
            <h1>Programme d'hygiène vitale</h1>
            <p><?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?> · consultation du <?= e(date('d/m/Y', strtotime($consultation['date_consultation']))) ?></p>
        </div>
        <?php endif; ?>
        <?php if (!$atelier): ?>
        <select id="pcModele" aria-label="Repartir d'un modèle" title="Repartir d'un modèle">
            <option value="">Modèle…</option>
            <?php if ($phvAvant): ?><optgroup label="Ce client"><option value="seance-<?= (int)$phvAvant['id'] ?>">PHV du <?= e(date('d/m/Y', strtotime($phvAvant['date']))) ?></option></optgroup><?php endif; ?>
            <optgroup label="Modèles"><?php foreach (phvModelesFixes() as $k => $lib): ?><option value="<?= $k ?>"><?= e($lib) ?></option><?php endforeach; ?></optgroup>
            <?php if ($mesModeles): ?><optgroup label="Mes modèles"><?php foreach ($mesModeles as $id => $nom): ?><option value="<?= (int)$id ?>"><?= e($nom) ?></option><?php endforeach; ?></optgroup><?php endif; ?>
        </select>
        <?php endif; ?>
        <?php if ($iaDispo): ?>
            <button type="button" class="btn btn-ia" id="pcIaOuvrir">✨ <span class="pc-cache-m">Générer avec l'IA</span></button>
        <?php endif; ?>
        <span class="pc-etat" id="pcEtat" aria-live="polite"><?= $contenu['nouveau'] ? '' : 'Enregistré' ?></span>
        <?php if (!$atelier): ?><button type="submit" class="btn btn-secondary" id="pcApercu">Aperçu<span class="pc-cache-m"> / PDF</span></button><?php endif; ?>
        <button type="submit" class="btn btn-primary"><?= $atelier ? 'Enregistrer le modèle' : 'Enregistrer' ?></button>
        <?php if ($partage !== false): ?>
            <button type="button" class="btn btn-terra" id="pbPartager"><?= !empty($partage['partage_token']) ? 'Valider' : 'Valider<span class="pc-cache-m"> et partager</span>' ?></button>
        <?php endif; ?>
    </header>

    <nav class="pc-vues" role="tablist" aria-label="Partie de l'écran">
        <button type="button" role="tab" data-vue="g" aria-selected="<?= $ouvrirStyle ? 'true' : 'false' ?>">Blocs</button>
        <button type="button" role="tab" data-vue="c" aria-selected="<?= $ouvrirStyle ? 'false' : 'true' ?>">Document</button>
        <button type="button" role="tab" data-vue="d" aria-selected="false">Réglages</button>
    </nav>

    <div class="pc-cols">
        <aside class="pc-g" aria-label="Blocs et bibliothèque">
            <div class="pc-onglets" role="tablist">
                <button type="button" role="tab" aria-selected="true" data-onglet="pcTabBlocs">Blocs</button>
                <button type="button" role="tab" aria-selected="false" data-onglet="pcTabBiblio">Bibliothèque</button>
                <button type="button" role="tab" aria-selected="false" data-onglet="pcTabStyle">Mise en page</button>
            </div>
            <div id="pcTabBlocs">
                <p class="pc-note">Glissez un bloc dans le document, ou cliquez sur +.</p>
                <h2 class="pc-h">Parties habituelles</h2>
                <div id="pcPalStd"></div>
                <?php $icTypes = ['journee' => '🕒', 'assiette' => '🥗', 'eau' => '💧', 'cure' => '📅', 'priorites' => '⭐', 'suivi' => '☑️', 'remplacer' => '🔁', 'courses' => '🛒', 'rdv' => '📌', 'texte' => '📝', 'citation' => '❝', 'sep' => '❦'];
                foreach ($palette as $groupe => $types): ?>
                    <h2 class="pc-h"><?= e($groupe) ?></h2>
                    <?php foreach ($types as $t => $desc): ?>
                        <div class="pc-tuile" draggable="true" data-src="<?= e($t) ?>">
                            <span class="ic" aria-hidden="true"><?= $icTypes[$t] ?? '•' ?></span>
                            <span class="t"><b><?= e($typesLibres[$t]) ?></b><small><?= e($desc) ?></small></span>
                            <button type="button" class="plus" data-plus="<?= e($t) ?>" aria-label="Ajouter « <?= e($typesLibres[$t]) ?> »">+</button>
                        </div>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
            <div id="pcTabBiblio" hidden>
                <?php $rqConsultId = $consultId; include __DIR__ . '/partials/recherche-phv.php'; ?>
                <?php if ($seance && $seance['notes']): ?>
                <div class="card mb-2"><div class="card-header"><h3>Notes de séance</h3></div><div class="card-body">
                    <div style="max-height:260px;overflow:auto;font-size:.85rem;line-height:1.45">
                        <?php foreach ($seance['notes'] as $n): ?>
                            <p style="margin:0 0 .45rem;white-space:pre-wrap"><span class="text-muted"><?= e(substr((string)($n['t'] ?? ''), 11, 5)) ?></span> <?php if (($n['source'] ?? '') === 'voix'): ?><strong class="text-muted"><?= ($n['qui'] ?? '') === 'naturo' ? 'Vous :' : 'Client :' ?></strong> <?php endif; ?><?= e((string)($n['texte'] ?? '')) ?></p>
                        <?php endforeach; ?>
                    </div>
                </div></div>
                <?php endif; ?>
                <div class="card mb-2"><div class="card-header"><h3>Fiches pathologies</h3></div><div class="card-body">
                    <p class="text-sm text-muted" style="margin-top:0">Proposées d'après le motif, les réponses et la synthèse. Cochez celles qui servent de base au PHV.</p>
                    <div id="pbFiches">
                        <?php
                        $affichees = [];
                        foreach ($suggestions as $s) { $affichees[$s['fiche']['nom']] = $s['score'] >= 100 ? 'Reliée au motif' : 'Repéré : ' . implode(', ', $s['mots']); }
                        foreach ($contenu['fiches'] as $n) { if (!isset($affichees[$n]) && isset($fichesJs[$n])) { $affichees[$n] = in_array($n, $seance['fiches'] ?? [], true) ? 'Retenue en séance' : 'Ajoutée'; } }
                        ?>
                        <?php if (!$affichees): ?><p class="text-sm text-muted" id="pbAucune">Aucune fiche repérée : ajoutez-en une avec la recherche ci-dessus.</p><?php endif; ?>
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
                </div></div>
                <?php $mmConsultId = $consultId; $mmInsertion = false; $mmVerifier = true; $mmRecherche = false; include __DIR__ . '/partials/matiere-medicale.php'; ?>
            </div>
            <div id="pcTabStyle" class="pc-st" hidden>
                <p class="pc-note" style="margin-top:0">Votre préconfiguration : elle s'applique à <strong>tous vos PHV</strong>, au PDF et au programme en ligne du client. Enregistrée à chaque changement.</p>
                <p class="pc-st-etat" id="pcStEtat" aria-live="polite"></p>
                <fieldset><legend>Style du document</legend>
                    <div class="pc-mods">
                        <?php foreach (phvStyleModeles() as $k => $mod): ?>
                            <label title="<?= e($mod['desc']) ?>"><input type="radio" name="st_modele" data-st="modele" value="<?= e($k) ?>" <?= $style['modele'] === $k ? 'checked' : '' ?>><b><?= e($mod['nom']) ?></b><small class="text-muted"><?= e($mod['desc']) ?></small></label>
                        <?php endforeach; ?>
                    </div>
                    <div class="pc-2" style="margin-top:.6rem">
                        <div class="pc-champ"><label for="stC1">Couleur principale</label><input type="color" id="stC1" data-st="couleur" value="<?= e($style['couleur']) ?>"></div>
                        <div class="pc-champ"><label for="stC2">Couleur d'accent</label><input type="color" id="stC2" data-st="couleur2" value="<?= e($style['couleur2']) ?>"></div>
                    </div>
                    <div class="pc-2">
                        <div class="pc-champ"><label for="stPt">Police des titres</label><select id="stPt" data-st="police_titres"><?php foreach ($polices as $k => [$nomP]): ?><option value="<?= e($k) ?>" <?= $style['police_titres'] === $k ? 'selected' : '' ?>><?= e($nomP) ?></option><?php endforeach; ?></select></div>
                        <div class="pc-champ"><label for="stPx">Police du texte</label><select id="stPx" data-st="police_texte"><?php foreach ($polices as $k => [$nomP]): ?><option value="<?= e($k) ?>" <?= $style['police_texte'] === $k ? 'selected' : '' ?>><?= e($nomP) ?></option><?php endforeach; ?></select></div>
                    </div>
                </fieldset>
                <fieldset><legend>En-tête</legend>
                    <div class="pc-champ"><label>Logo</label>
                        <div class="pc-logo">
                            <img id="stLogoImg" alt="Votre logo" src="<?= e((string)phvStyleLogoUrl($style['logo'])) ?>"<?= $style['logo'] ? '' : ' hidden' ?>>
                            <label class="btn btn-secondary btn-sm" style="cursor:pointer"><input type="file" id="stLogo" accept="image/jpeg,image/png,image/webp" hidden><span id="stLogoTxt"><?= $style['logo'] ? 'Changer' : 'Ajouter un logo' ?></span></label>
                            <button type="button" class="btn btn-secondary btn-sm" id="stLogoRetirer"<?= $style['logo'] ? '' : ' hidden' ?>>Retirer</button>
                        </div>
                        <small class="text-muted">JPEG, PNG ou WebP, 2 Mo maximum.</small>
                    </div>
                    <div class="pc-2">
                        <div class="pc-champ"><label for="stLp">Position du logo</label><select id="stLp" data-st="logo_position"><?php foreach (['gauche' => 'À gauche', 'centre' => 'Au centre', 'droite' => 'À droite'] as $k => $l): ?><option value="<?= $k ?>" <?= $style['logo_position'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
                        <div class="pc-champ"><label for="stLt">Taille du logo</label><select id="stLt" data-st="logo_taille"><?php foreach (['s' => 'Petit', 'm' => 'Moyen', 'l' => 'Grand'] as $k => $l): ?><option value="<?= $k ?>" <?= $style['logo_taille'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
                    </div>
                    <div class="pc-champ"><label for="stTitre">Titre du document</label><input type="text" id="stTitre" data-st="titre" maxlength="120" value="<?= e($style['titre']) ?>"></div>
                    <div class="pc-champ"><label for="stSous">Sous-titre</label><input type="text" id="stSous" data-st="sous_titre" maxlength="160" value="<?= e($style['sous_titre']) ?>"></div>
                </fieldset>
                <fieldset><legend>Vos coordonnées</legend>
                    <?php foreach (phvStyleInfos() as $k => $l): ?>
                        <label class="pc-coche"><input type="checkbox" data-st-info="<?= e($k) ?>" <?= in_array($k, $style['infos'], true) ? 'checked' : '' ?>> <?= e($l) ?></label>
                    <?php endforeach; ?>
                    <div class="pc-champ" style="margin-top:.4rem"><label for="stMention">Ma mention</label><input type="text" id="stMention" data-st="mention" maxlength="120" value="<?= e($style['mention']) ?>" placeholder="Ex. : Naturopathe certifiée"></div>
                    <p class="pc-note">Nom, adresse, téléphone, e-mail et site viennent de <a href="<?= url('parametres', ['rub' => 'cabinet']) ?>">Réglages › Cabinet</a>.</p>
                </fieldset>
                <fieldset><legend>Citation d'ouverture</legend>
                    <label class="pc-coche"><input type="checkbox" data-st="citation_afficher" <?= $style['citation_afficher'] ? 'checked' : '' ?>> Afficher une citation sous l'en-tête</label>
                    <div class="pc-champ"><label for="stCit">Citation</label><textarea id="stCit" data-st="citation" maxlength="300"><?= e($style['citation']) ?></textarea></div>
                    <div class="pc-champ"><label for="stCitA">Auteur</label><input type="text" id="stCitA" data-st="citation_auteur" maxlength="80" value="<?= e($style['citation_auteur']) ?>"></div>
                </fieldset>
                <fieldset><legend>Titres des parties</legend>
                    <p class="pc-note" style="margin-top:0">Titres par défaut de tous vos PHV. Pour un seul PHV, cliquez sur la partie dans le document.</p>
                    <?php foreach (phvStyleTitresDefaut() as $k => $defT): ?>
                        <div class="pc-champ"><label for="stT-<?= e($k) ?>"><?= e($icones[$k] ?? '') ?> <?= e($defT) ?></label><input type="text" id="stT-<?= e($k) ?>" data-st-titre="<?= e($k) ?>" maxlength="80" value="<?= e($style['titres'][$k] ?? $defT) ?>" placeholder="<?= e($defT) ?>"></div>
                    <?php endforeach; ?>
                </fieldset>
                <fieldset><legend>Fin du document</legend>
                    <div class="pc-champ"><label for="stFin">Mot de fin</label><textarea id="stFin" data-st="mot_fin" maxlength="400" placeholder="Ex. : Prenez soin de vous, je reste disponible entre deux séances."><?= e($style['mot_fin']) ?></textarea></div>
                    <div class="pc-champ"><label for="stSign">Signature</label><input type="text" id="stSign" data-st="signature" maxlength="120" value="<?= e($style['signature']) ?>"></div>
                    <div class="pc-champ"><label for="stPied">Pied de page</label><textarea id="stPied" data-st="pied" maxlength="300" placeholder="Ex. : numéro SIRET, adresse du cabinet"><?= e($style['pied']) ?></textarea></div>
                </fieldset>
                <fieldset><legend>Modèle de départ</legend>
                    <div class="pc-champ"><label for="stDepart">Un nouveau PHV commence avec</label>
                        <select id="stDepart" data-st="modele_defaut">
                            <?php foreach (phvModelesFixes() as $k => $lib): ?><option value="<?= $k ?>" <?= $style['modele_defaut'] === $k ? 'selected' : '' ?>><?= e($lib) ?></option><?php endforeach; ?>
                            <?php foreach ($mesModeles as $id => $nom): ?><option value="<?= (int)$id ?>" <?= $style['modele_defaut'] === (string)$id ? 'selected' : '' ?>><?= e($nom) ?></option><?php endforeach; ?>
                        </select></div>
                    <?php if ($mesModeles): ?>
                        <strong style="font-size:.82rem">Mes modèles</strong>
                        <ul class="pc-mesmod">
                            <?php foreach ($mesModeles as $id => $nom): ?>
                                <li><span><?= e($nom) ?></span>
                                    <button type="button" data-mod-renommer="<?= (int)$id ?>" data-nom="<?= e($nom) ?>" title="Renommer" aria-label="Renommer « <?= e($nom) ?> »">✏️</button>
                                    <button type="button" data-mod-supprimer="<?= (int)$id ?>" data-nom="<?= e($nom) ?>" title="Supprimer" aria-label="Supprimer « <?= e($nom) ?> »">🗑</button></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                    <p class="pc-note">Pour créer un modèle : composez un PHV puis « Enregistrer comme modèle » (colonne de droite).</p>
                </fieldset>
            </div>
        </aside>

        <main class="pc-c" id="pcCentre" aria-label="Document">
            <?php if ($flashPage): ?>
                <div class="alert alert-<?= e($flashPage['type']) ?> pc-flash" data-flash role="status"><span style="white-space:pre-line"><?= e(trim($flashPage['message'])) ?></span></div>
            <?php endif; ?>
            <?php if ($contenu['nouveau'] && !empty($contenu['repris'])): ?>
                <div class="alert alert-info pc-flash">Les textes de l'ancien PHV ont été repris pour démarrer.</div>
            <?php endif; ?>
            <div class="pc-page <?= e(phvStyleClasses($style)) ?>" id="pcPage">
                <div id="pcEntete" role="button" tabindex="0" title="Modifier la mise en page : logo, titre, coordonnées, citation"><?= phvStyleRenduEntete($style, $praticienDoc) ?></div>
                <p class="cliente">Consultant(e) : <?= e($consultantDoc) ?></p>
                <p class="date">Consultation du <?= e(date('d/m/Y', strtotime($consultation['date_consultation']))) ?></p>
                <div id="pbMods">
                <?php foreach ($modules as $m):
                    if ($m['type'] !== 'std'): ?>
                    <section class="pb-mod" data-id="<?= e($m['id']) ?>" data-type="<?= e($m['type']) ?>"></section>
                    <?php continue; endif;
                    $info = $modulesStd[$m['cle']]; $titreAff = $m['titre'] !== '' ? $m['titre'] : $info['titre']; ?>
                    <section class="pb-mod<?= !empty($m['masque']) ? ' pb-masque' : '' ?><?= !empty($m['ia']) ? ' ia-v' : '' ?>" data-id="<?= e($m['id']) ?>" data-type="std" data-cle="<?= e($m['cle']) ?>">
                        <span class="pb-poignee" role="button" tabindex="0" draggable="true" aria-label="Déplacer « <?= e($titreAff) ?> » (flèches haut et bas)">⋮⋮</span>
                        <div class="pb-tete"><h3><?= e($titreAff) ?></h3><?php if (!empty($m['ia'])): ?><span class="pb-badge-ia">IA</span><?php endif; ?></div>
                        <div class="pb-corps">
                        <?php if ($m['cle'] === 'produits'): ?>
                            <?php if (!$catalogue): ?>
                                <p class="text-muted pb-catvide">Votre catalogue est vide. <a href="<?= url('produit-edit') ?>">Ajoutez vos produits</a> (photo, lien, posologie) pour les insérer ici.</p>
                            <?php else: ?>
                                <div class="d-flex gap-1 flex-wrap align-center mb-2">
                                    <select id="pbAddSel" class="form-control" style="flex:1;min-width:200px" aria-label="Produit de votre catalogue">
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
                            <?php require_once __DIR__ . '/../data/catalogue-complements.php';
                            if (catNombre($db) > 0): ?>
                                <details class="mb-2">
                                    <summary style="cursor:pointer;font-weight:600">Idées et recherche dans le catalogue officiel des compléments</summary>
                                    <p class="text-sm text-muted" style="margin:.3rem 0">Les vigilances tiennent compte de la fiche du client (grossesse, allaitement, âge, traitements) et des médicaments cités en séance. Le produit choisi est copié dans vos produits : ajoutez-y ensuite photo et lien.</p>
                                    <?php $catMode = 'phv'; $catConsultId = $consultId; include __DIR__ . '/../includes/catalogue-recherche.php'; ?>
                                </details>
                            <?php endif; ?>
                            <div style="overflow-x:auto">
                                <table class="pb-table"><thead><tr><th></th><th>Produit</th><th>Posologie</th><th>Durée / remarques</th><th></th></tr></thead>
                                    <tbody id="pbProds"></tbody></table>
                            </div>
                            <p class="text-sm text-muted" id="pbProdsVide">Aucun produit pour l'instant.</p>
                        <?php else: foreach ($groupes[$m['cle']] as $k => $st): [, $sous, $aide] = phvBetaSections()[$k]; ?>
                            <?php if ($sous): ?><h4><?= e($sous) ?></h4><?php endif; ?>
                            <textarea class="pb-lignes" rows="1" name="sec[<?= $k ?>]" id="sec-<?= $k ?>" placeholder="<?= e(($aide ? $aide . ' — ' : '') . 'une ligne = une puce') ?>" aria-label="<?= e($rqSections[$k]) ?>"><?= e($contenu['sections'][$k] ?? '') ?></textarea>
                        <?php endforeach; endif; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
                </div>
                <div class="pc-vide-doc" id="pcVide" hidden>Document vide : glissez des blocs depuis la colonne de gauche, ou choisissez un modèle en haut.</div>
                <div id="pcFin" role="button" tabindex="0" title="Modifier le mot de fin, la signature et le pied de page"><?= phvStyleRenduFin($style) ?></div>
            </div>
        </main>

        <aside class="pc-d" aria-label="Réglages du document">
            <?php if (!empty($contenu['ia'])): $ia = $contenu['ia']; ?>
                <details class="pc-ia<?= $aVerifierIa ? '' : ' ok' ?>" id="pbIa"<?= $aVerifierIa ? ' open' : '' ?>>
                    <summary class="pb-ia-titre"><?= $aVerifierIa ? "✨ Brouillon IA à vérifier" : '✓ Brouillon IA relu et validé' ?></summary>
                    <div class="corps">
                        <p class="text-sm text-muted" style="margin:0 0 .4rem">Rédigé le <?= e(date('d/m/Y à H:i', strtotime($ia['genere_at'] ?? 'now'))) ?>. L'IA ne pose pas de diagnostic et peut se tromper : relisez chaque bloc, les produits et leurs posologies.</p>
                        <?php if (!empty($ia['points'])): ?>
                            <strong>Points à vérifier :</strong>
                            <ul><?php foreach ($ia['points'] as $pt): ?><li><?= e($pt) ?></li><?php endforeach; ?></ul>
                        <?php endif; ?>
                        <label><input type="checkbox" name="ia_valide" value="1" <?= $aVerifierIa ? '' : 'checked' ?>> J'ai relu et validé ce brouillon</label>
                    </div>
                </details>
            <?php endif; ?>

            <?php if (!$contenu['nouveau'] && $partage !== false && !empty($partage['partage_token'])):
                require_once __DIR__ . '/../data/questionnaires.php'; // appUrlAbsolue()
                $lienProg = appUrlAbsolue() . '/index.php?page=programme&t=' . $partage['partage_token'];
                $message = 'Bonjour ' . $consultation['client_prenom'] . ", voici votre programme d'hygiène vitale, à garder sous la main :\n" . $lienProg; ?>
                <div class="pc-carte" style="border:2px solid #7d9b6f">
                    <strong><?= !empty($partage['envoye_at']) ? 'Programme envoyé au client' : 'Programme prêt à envoyer' ?></strong>
                    <p class="text-sm text-muted" style="margin:.2rem 0 .5rem"><?= !empty($partage['partage_at']) ? 'Validé le ' . e(date('d/m/Y à H:i', strtotime($partage['partage_at']))) . '. ' : '' ?><?= !empty($partage['envoye_at']) ? 'Envoyé par e-mail le ' . e(date('d/m/Y à H:i', strtotime($partage['envoye_at']))) . '. ' : '' ?>Le lien montre toujours la dernière version enregistrée.</p>
                    <?php if ($envoiPossible): ?><button type="submit" form="pbEnvoyer" class="btn btn-primary btn-sm" id="pbEnvoyerBtn" style="margin-bottom:.6rem"><?= !empty($partage['envoye_at']) ? 'Renvoyer' : 'Envoyer' ?> à <?= e($coord['email']) ?></button><?php endif; ?>
                    <div class="d-flex gap-1"><input class="form-control" readonly value="<?= e($lienProg) ?>" id="pbLienProg" style="flex:1;min-width:0;font-size:.8rem" aria-label="Lien du programme">
                        <button type="button" class="btn btn-secondary btn-sm" id="pbCopierProg" data-message="<?= e($message) ?>">Copier</button></div>
                    <div class="text-sm" style="margin-top:.4rem;display:flex;gap:.8rem;flex-wrap:wrap">
                        <?php if (!empty($coord['email']) && !$envoiPossible): ?><a href="mailto:<?= e($coord['email']) ?>?subject=<?= rawurlencode("Votre programme d'hygiène vitale") ?>&body=<?= rawurlencode($message) ?>">Par e-mail</a><?php endif; ?>
                        <?php if (!empty($coord['telephone'])): ?><a href="sms:<?= e(preg_replace('/[^0-9+]/', '', $coord['telephone'])) ?>?&body=<?= rawurlencode($message) ?>">Par SMS</a><?php endif; ?>
                        <button type="submit" form="pbRetirer" class="btn btn-secondary btn-sm" onclick="return confirm('Le lien ne fonctionnera plus. Continuer ?')">Retirer le partage</button>
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($phvAvant && $contenu['nouveau']): ?>
                <div class="pc-carte" style="border:1px solid #c9d6c0">
                    <strong>Repartir du PHV précédent ?</strong>
                    <p class="text-sm text-muted" style="margin:.2rem 0 .5rem">Celui du <?= e(date('d/m/Y', strtotime($phvAvant['date']))) ?> : vous gardez ce qui marche et adaptez le reste.</p>
                    <button type="button" class="btn btn-secondary btn-sm" id="pcReprendre" data-cle="seance-<?= (int)$phvAvant['id'] ?>">Reprendre ce PHV</button>
                </div>
            <?php endif; ?>
            <?php if (!empty($contenu['precedent'])): ?>
                <div class="pc-carte">
                    <strong>Version d'avant gardée</strong>
                    <p class="text-sm text-muted" style="margin:.2rem 0 .5rem">Celle d'avant le dernier modèle appliqué ou le brouillon de l'IA (<?= e(date('d/m à H:i', strtotime($contenu['precedent']['le'] ?? 'now'))) ?>).</p>
                    <button type="button" class="btn btn-secondary btn-sm" id="pcRevenir">Revenir à la version d'avant</button>
                </div>
            <?php endif; ?>

            <h2 class="pc-h">Bloc sélectionné</h2>
            <div id="pcInsp"><p class="pc-note">Cliquez sur un bloc du document pour le régler.</p></div>

            <h2 class="pc-h">Plan du document</h2>
            <ol class="pc-plan" id="pcPlan"></ol>

            <?php if ($atelier): ?>
            <div class="pc-carte">
                <strong>Vous préparez un modèle</strong>
                <p class="text-sm text-muted" style="margin:.3rem 0 0">Composition, textes et produits seront proposés dans la liste « Modèle… » de tous vos PHV. « Prénom du client » et la date sont des exemples : ils seront remplacés dans chaque PHV.</p>
            </div>
            <?php else: ?>
            <h2 class="pc-h">Modèle</h2>
            <button type="button" class="btn btn-secondary" id="pcGarderModele" style="width:100%">Enregistrer comme modèle</button>
            <p class="pc-note">Réutilisez cette composition pour vos prochains clients. Le modèle de départ se choisit dans l'onglet <a href="#" data-ouvrir-style>Mise en page</a>.</p>

            <h2 class="pc-h">Aussi</h2>
            <div class="pc-liens text-sm">
                <a href="#" data-ouvrir-style>Mise en page (logo, couleurs, titres)</a>
                <?php require_once __DIR__ . '/../data/formules.php'; if (!$contenu['nouveau'] && (isAdmin() || formuleAuMoins((int)$userId, 'pro'))): ?>
                    <a href="<?= url('ressources', ['tiroir' => 1]) ?>" title="Contre-indications selon la fiche du client, posologies, formulations. Enregistrez d'abord vos modifications.">Vérifier le programme</a>
                <?php endif; ?>
                <?php if (!$seance): ?><a href="<?= url('consultation-step6', ['id' => $consultId]) ?>">Ancien PHV</a><?php endif; ?>
            </div>
            <?php endif; ?>
        </aside>
    </div>

    <?php if (!$atelier): ?>
    <?php if ($partage !== false && !$atelier): ?>
    <input type="hidden" name="envoyer" id="pbEnvoyerOui" value="">
    <dialog class="pc-dlg" id="pbDlgPartage" aria-labelledby="pbDlgPartageT">
        <h3 id="pbDlgPartageT">Valider ce programme</h3>
        <?php if ($envoiPossible): ?>
        <p class="m"><?= e($consultation['client_prenom']) ?> reçoit par e-mail (<?= e($coord['email']) ?>) un lien vers son programme, sans compte. Les questionnaires de suivi partent ensuite selon vos réglages.</p>
        <?php elseif (emailPret()): ?>
        <p class="m">Ce client n'a pas d'adresse e-mail dans sa fiche : vous copierez le lien pour le lui transmettre.</p>
        <?php else: ?>
        <p class="m">L'envoi d'e-mails n'est pas configuré : vous copierez le lien pour le transmettre au client.</p>
        <?php endif; ?>
        <div class="alert alert-warning" id="pbProvisoires" role="alert" hidden style="margin:.8rem 0 0;display:block"></div>
        <div class="d-flex gap-1" style="flex-wrap:wrap;justify-content:flex-end;margin-top:1rem">
            <button type="button" class="btn btn-secondary" data-fermer>Annuler</button>
            <button type="button" class="btn <?= $envoiPossible ? 'btn-secondary' : 'btn-primary' ?>" data-partager="0"><?= $envoiPossible ? 'Valider sans envoyer' : 'Valider et créer le lien' ?></button>
            <?php if ($envoiPossible): ?><button type="button" class="btn btn-primary" data-partager="1">Valider et envoyer</button><?php endif; ?>
        </div>
    </dialog>
    <?php endif; ?>
    <dialog class="pc-dlg" id="pcDlgModele" aria-labelledby="pcDlgModeleT">
        <h3 id="pcDlgModeleT">Enregistrer comme modèle</h3>
        <p class="m">La composition du document (ordre, titres, blocs visuels) sera proposée dans la liste « Modèle » de tous vos PHV.</p>
        <div class="pc-champ"><label for="pcModeleNom">Nom du modèle</label><input type="text" name="modele_nom" id="pcModeleNom" maxlength="120" placeholder="Ex. : Sommeil et stress"></div>
        <label style="display:flex;gap:.5rem;align-items:flex-start;font-size:.9rem;margin:.4rem 0"><input type="checkbox" name="modele_textes" value="1" checked style="width:18px;height:18px;margin-top:.15rem"> <span>Garder aussi les textes et les produits<br><small class="text-muted">Décochez pour ne garder que la mise en page. Si vous gardez les textes, vérifiez qu'ils ne contiennent rien de personnel à ce client.</small></span></label>
        <?php if ($mesModeles): ?>
            <div class="pc-champ"><label for="pcModeleRemplacer">Ou remplacer un modèle existant</label>
                <select name="modele_remplacer" id="pcModeleRemplacer"><option value="">— Nouveau modèle —</option><?php foreach ($mesModeles as $id => $nom): ?><option value="<?= (int)$id ?>"><?= e($nom) ?></option><?php endforeach; ?></select></div>
        <?php endif; ?>
        <div class="pc-act"><button type="button" class="btn btn-secondary" data-fermer>Annuler</button><button type="button" class="btn btn-primary" id="pcModeleOk">Enregistrer le modèle</button></div>
    </dialog>
    <?php endif; ?>

    <?php if ($iaDispo): ?>
    <dialog class="pc-dlg" id="pcDlgIa" aria-labelledby="pcDlgIaT">
        <h3 id="pcDlgIaT">Générer le PHV avec l'IA</h3>
        <p class="m">Un brouillon complet, composé avec votre bibliothèque et les blocs visuels utiles. Vous relisez et modifiez tout avant de valider.</p>
        <label for="pcIaNotes" style="font-size:.85rem;font-weight:600">Précisions pour ce programme (facultatif)</label>
        <textarea name="ia_notes" id="pcIaNotes" maxlength="3000" placeholder="Ex. : aime cuisiner, peu de temps le matin, insister sur le sommeil. Les notes de séance sont déjà prises en compte."></textarea>
        <div class="pc-opts">
            <label>Style<select name="ia_style"><option value="illustre">Illustré (blocs visuels)</option><option value="sobre">Sobre (texte)</option></select></label>
            <label>Longueur<select name="ia_longueur"><option value="complet">Complet</option><option value="essentiel">Essentiel</option></select></label>
            <label>Ton<select name="ia_ton"><option value="vous">Vouvoiement</option><option value="tu">Tutoiement</option></select></label>
        </div>
        <div class="pc-garde">
            <?php if ($iaRefus === null): ?><span>✓ Accord du client recueilli en séance</span><?php else: ?><span class="non">✗ <?= e($iaRefus) ?> Recueillez-le sur l'écran de séance.</span><?php endif; ?>
            <span>✓ Nom et prénom remplacés par « le client » avant l'envoi</span>
            <span>✓ Uniquement vos fiches, votre matière médicale et votre catalogue de produits</span>
            <span>✓ Contre-indications vérifiées avec la fiche du client</span>
        </div>
        <p class="m" style="margin:0">Le brouillon remplace le document actuel (vos modifications sont enregistrées avant, et la version d'avant reste récupérable). Coût : <?= e($iaCout) ?></p>
        <div class="pc-act"><button type="button" class="btn btn-secondary" data-fermer>Annuler</button>
            <button type="button" class="btn btn-primary" id="pcIaGo"<?= $iaRefus !== null ? ' disabled' : '' ?>>Générer le brouillon</button></div>
    </dialog>
    <?php endif; ?>
</form>
</div>
<?php if (!empty($partage['partage_token'])): ?>
<form method="POST" id="pbEnvoyer" action="<?= url('phv-beta', ['id' => $consultId]) ?>" hidden><input type="hidden" name="action" value="phv-beta-partager"><input type="hidden" name="consultation_id" value="<?= $consultId ?>"><input type="hidden" name="op" value="envoyer"></form>
<form method="POST" id="pbRetirer" action="<?= url('phv-beta', ['id' => $consultId]) ?>" hidden><input type="hidden" name="action" value="phv-beta-partager"><input type="hidden" name="consultation_id" value="<?= $consultId ?>"><input type="hidden" name="op" value="retirer"></form>
<?php endif; ?>
<form method="POST" id="pcModGerer" action="<?= url('phv-beta', ['id' => $consultId]) ?>" hidden><input type="hidden" name="action" value="phv-modele"><input type="hidden" name="retour" value="<?= $consultId ?>"><input type="hidden" name="retour_page" value="<?= $atelier ? 'phv-modeles' : '' ?>"><input type="hidden" name="op"><input type="hidden" name="id"><input type="hidden" name="nom"></form>
<div class="pc-prog" id="pcProg" hidden role="status" aria-live="polite"><div><h3>Rédaction du brouillon…</h3><div id="pcProgEtapes"></div><p class="text-sm" style="display:block">Cela peut prendre jusqu'à une minute. Ne fermez pas la page.</p></div></div>

<script>
document.body.classList.add('plein-ecran');
(function(){
const FICHES=<?= json_encode($fichesJs, $jsonOpts) ?>;
const CATALOGUE=<?= json_encode((object)$catalogue, $jsonOpts) ?>;
const INITIAL=<?= json_encode(array_values($contenu['produits']), $jsonOpts) ?>;
const BLOCS=<?= json_encode(array_values($modules), $jsonOpts) ?>;
const TYPES=<?= json_encode($typesLibres, $jsonOpts) ?>;
const DEFAUTS=<?= json_encode($defauts, $jsonOpts) ?>;
const STD=<?= json_encode($modulesStd, $jsonOpts) ?>;
const RDV_AGENDA=<?= json_encode($rdvAgenda, $jsonOpts) ?>;
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const clone=o=>JSON.parse(JSON.stringify(o));
const form=$('#pbForm'),zone=$('#pbMods'),pc=$('#pc');
const S={};BLOCS.forEach(b=>S[b.id]=b);
let sel=null,modifie=false,nId=0;

/* Entrée dans un champ d'une ligne : ne lance ni l'aperçu ni l'enregistrement */
form.addEventListener('keydown',e=>{
  if(e.key!=='Enter'||e.defaultPrevented||!e.target.matches('input:not([type=checkbox]):not([type=radio]):not([type=button])'))return;
  e.preventDefault();if(e.target.id==='pcModeleNom')$('#pcModeleOk').click();
});
/* ---- état « enregistré / modifications » ---- */
function marquer(){if(modifie)return;modifie=true;const e=$('#pcEtat');e.textContent='Non enregistré';e.title='Modifications non enregistrées';e.classList.add('modif')}
form.addEventListener('input',e=>{const t=e.target;if(t.closest('#pcDlgIa,#pcDlgModele,#pcModele,#pcTabStyle')||(t.closest('#pcTabBiblio')&&t.type!=='checkbox'))return;marquer()});
window.addEventListener('beforeunload',e=>{if(modifie){e.preventDefault();e.returnValue=''}});

/* ---- produits ---- */
function addProduit(id,poso,rem){
  const p=CATALOGUE[id];if(!p)return;
  if(document.querySelector(`#pbProds tr[data-id="${p.id}"]`))return;
  const tr=document.createElement('tr');tr.dataset.id=p.id;
  tr.innerHTML=`<td>${p.img?`<img src="${esc(p.img)}" alt="">`:''}</td>
   <td><strong>${esc(p.nom)}</strong>${p.labo?`<br><small>${esc(p.labo)}</small>`:''}<input type="hidden" name="prod_id[]" value="${p.id}"></td>
   <td><input class="form-control" name="prod_poso[]" value="${esc(poso??p.poso)}" aria-label="Posologie"></td>
   <td><input class="form-control" name="prod_rem[]" value="${esc(rem??p.duree)}" aria-label="Durée ou remarques"></td>
   <td><button type="button" class="btn btn-secondary btn-sm" title="Retirer" aria-label="Retirer ${esc(p.nom)}" data-retirer>✕</button></td>`;
  $('#pbProds').appendChild(tr);majVide();
}
function majVide(){const v=$('#pbProdsVide');if(v)v.hidden=!!$('#pbProds tr')}
if($('#pbProds')){
  INITIAL.forEach(p=>addProduit(p.id,p.posologie,p.remarques));majVide();
  $('#pbProds').addEventListener('click',e=>{if(e.target.closest('[data-retirer]')){e.target.closest('tr').remove();majVide();marquer()}});
}
$('#pbAddBtn')?.addEventListener('click',()=>{addProduit($('#pbAddSel').value);montrer('produits');marquer()});
window.phvAjouterProduitCatalogue=p=>{
  CATALOGUE[p.id]=p;
  const s=$('#pbAddSel');
  if(s&&!s.querySelector(`option[value="${p.id}"]`)){const o=document.createElement('option');o.value=p.id;o.textContent=p.nom+(p.labo?' ('+p.labo+')':'');s.appendChild(o)}
  addProduit(p.id);montrer('produits');marquer();
  const vide=document.querySelector('.pb-catvide');if(vide)vide.hidden=true;
};

/* ---- fiches (colonne Bibliothèque) ---- */
const decouper=t=>t.split(/(?<=[.;!?])\s+(?=[A-ZÀ-ÖØ-Þ0-9])/u).map(s=>s.trim().replace(/[.;]$/,'')).filter(Boolean);
function produitsDeFiche(nom){return Object.values(CATALOGUE).filter(p=>(p.fiches||[]).includes(nom))}
function initFiche(div){div.querySelector('.pb-prodsugg').innerHTML=produitsDeFiche(div.dataset.nom).map(p=>`<button type="button" class="pb-chip" data-prod="${p.id}">+ ${esc(p.nom)}</button>`).join('')}
$$('.pb-fiche').forEach(initFiche);
$('#pbFiches').addEventListener('click',e=>{
  const div=e.target.closest('.pb-fiche');if(!div)return;const f=FICHES[div.dataset.nom];
  if(e.target.closest('[data-prod]')){addProduit(e.target.closest('[data-prod]').dataset.prod);montrer('produits');marquer();return}
  if(e.target.closest('[data-idees]')){const b=div.querySelector('.pb-idees');b.textContent=f?.idees||'Pas d\'idées produits dans cette fiche.';b.hidden=!b.hidden;return}
  if(e.target.closest('[data-inserer]')&&f){
    let n=0;
    for(const k of ['rappels','limiter','privilegier','activite','stress','routine_soir'])if(f[k])n+=insererLignes(k,f[k],true);
    const cb=div.querySelector('input[type=checkbox]');cb.checked=true;div.classList.add('on');
    e.target.closest('[data-inserer]').textContent=n?`${n} conseil${n>1?'s':''} insérés`:'Déjà insérés';
  }
});
$('#pbFiches').addEventListener('change',e=>{const d=e.target.closest('.pb-fiche');if(d)d.classList.toggle('on',e.target.checked)});
function ajouterFiche(nom){
  if(!nom)return;
  const deja=$$('.pb-fiche').find(d=>d.dataset.nom===nom);
  if(deja){const cb=deja.querySelector('input[type=checkbox]');cb.checked=true;deja.classList.add('on');return}
  $('#pbAucune')?.remove();
  const div=document.createElement('div');div.className='pb-fiche on';div.dataset.nom=nom;
  div.innerHTML=`<label><input type="checkbox" name="fiches[]" value="${esc(nom)}" checked> <span>${esc(nom)}<small>Ajoutée</small></span></label>
   <div class="pb-acts"><button type="button" class="btn btn-secondary btn-sm" data-inserer>Insérer ses conseils</button><button type="button" class="btn btn-secondary btn-sm" data-idees>Idées produits</button></div>
   <div class="pb-idees" hidden></div><div class="pb-prodsugg"></div>`;
  $('#pbFiches').appendChild(div);initFiche(div);marquer();
}
/* ---- insertion de lignes dans une partie (la partie réapparaît si elle était retirée) ---- */
function insererLignes(k,texte,parPhrases){
  const ta=document.getElementById('sec-'+k);if(!ta||!texte)return 0;
  let lignes=parPhrases?decouper(texte):texte.split(/\n+/).map(s=>s.trim().replace(/^[-•*]\s*/,'')).filter(Boolean);
  if(!parPhrases&&lignes.length===1&&lignes[0].length>160)lignes=decouper(lignes[0]);
  const deja=new Set(ta.value.split('\n').map(s=>s.trim()));
  const ajout=lignes.filter(l=>!deja.has(l));
  if(ajout.length){ta.value=(ta.value.trim()?ta.value.trim()+'\n':'')+ajout.join('\n');taille(ta);montrer(ta.closest('.pb-mod').dataset.id);marquer()}
  return ajout.length;
}
window.phvAjouterFiche=ajouterFiche;
window.phvInserer=(k,t)=>insererLignes(k,t,false);
window.phvAjouterProduit=id=>{if(!CATALOGUE[id])return false;addProduit(id);montrer('produits');marquer();return true};
const normTxt=t=>String(t||'').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g,'').replace(/\s+/g,' ');
window.phvDejaDansPhv=(type,nom)=>{
  const txt=normTxt(window.mmTextePhv());
  if(type==='fiche'){
    const f=FICHES[nom];if(!f)return false;
    return ['rappels','limiter','privilegier','activite','stress','routine_soir'].some(k=>decouper(f[k]||'').map(normTxt).some(x=>x.length>12&&txt.includes(x)));
  }
  const court=normTxt(nom.replace(/\s*\(.*$/,'').replace(/^he\s+(d[e'’]\s*)?/i,''));
  return court.length>1&&txt.includes(court);
};
const textesBloc=d=>JSON.stringify(d||{}).replace(/[{}\[\]"]/g,' ').replace(/\b[a-z]+:/g,' ');
window.mmTextePhv=()=>[...$$('textarea[id^="sec-"]'),...$$('.pb-mod [data-champ]')].map(t=>t.value).join('\n')+'\n'
  +Object.values(S).filter(b=>b.d).map(b=>textesBloc(b.d)).join('\n')+'\n'+($('#pbProds')?.innerText||'');

/* ---- zones de texte : hauteur automatique ---- */
function taille(t){t.style.height='auto';t.style.height=(t.scrollHeight+2)+'px'}
document.addEventListener('input',e=>{if(e.target.matches('.pb-lignes'))taille(e.target)});
const toutesTailles=()=>$$('.pb-lignes').forEach(t=>{if(t.offsetParent)taille(t)});

/* ---- rendu des blocs ajoutés ---- */
const COUL=['var(--c1)','var(--c2)','#d9a441','#7c9cbf','#b08bbb'];
const LISTES={journee:'items',priorites:'items',suivi:'items',remplacer:'items',courses:'items',assiette:'parts',cure:'items'};
const titreDe=b=>b.type==='std'?(b.titre||STD[b.cle].titre):(b.titre||TYPES[b.type]);
const ce=(p,v,vide,tag)=>`<${tag||'span'} contenteditable="true" data-p="${p}" data-vide="${esc(vide||'…')}">${esc(v)}</${tag||'span'}>`;
const x=(i)=>`<button type="button" class="pb-x" data-suppr-ligne="${i}" aria-label="Retirer cette ligne">✕</button>`;
function camembert(parts){
  const t=parts.reduce((s,p)=>s+(+p.p||0),0)||1;let a=-Math.PI/2,h='';
  parts.forEach((p,i)=>{const v=+p.p||0;const b=a+2*Math.PI*v/t;
    if(v>=t)h+=`<circle cx="50" cy="50" r="46" fill="${COUL[i%5]}"/>`;
    else if(v>0)h+=`<path d="M50 50L${(50+46*Math.cos(a)).toFixed(2)} ${(50+46*Math.sin(a)).toFixed(2)}A46 46 0 ${b-a>Math.PI?1:0} 1 ${(50+46*Math.cos(b)).toFixed(2)} ${(50+46*Math.sin(b)).toFixed(2)}Z" fill="${COUL[i%5]}" stroke="#fff" stroke-width="1.5"/>`;a=b});
  return `<svg viewBox="0 0 100 100" role="img" aria-label="Assiette">${h}</svg>`;
}
function corps(b){
  const d=b.d||{},aj=LISTES[b.type]?`<button type="button" class="pb-ajout-ligne" data-ajout-ligne>+ Ajouter une ligne</button>`:'';
  switch(b.type){
    case 'texte':return `<textarea class="pb-lignes" rows="2" data-champ="texte" placeholder="Votre texte. Une ligne qui commence par « - » devient une puce." aria-label="Texte du bloc">${esc(b.texte)}</textarea>`;
    case 'citation':return `<textarea class="pb-lignes pb-citation" rows="1" data-champ="texte" placeholder="La citation" aria-label="Citation">${esc(b.texte)}</textarea><input class="form-control" data-champ="auteur" value="${esc(b.auteur)}" placeholder="Auteur (facultatif)" aria-label="Auteur" style="margin-top:.4rem;max-width:280px">`;
    case 'sep':return `<div class="b-sep" aria-hidden="true"><span>❦</span></div>`;
    case 'journee':return `<div class="b-jt">${d.items.map((it,i)=>`<div>${ce(`items.${i}.h`,it.h,'heure','b')}<i></i><span style="display:flex;gap:.3rem;align-items:center">${ce(`items.${i}.t`,it.t,'à faire')}${x(i)}</span></div>`).join('')}</div>`+aj;
    case 'assiette':return `<div class="b-ass">${camembert(d.parts)}<ul>${d.parts.map((p,i)=>`<li><span class="pt" style="background:${COUL[i%5]}"></span>${ce(`parts.${i}.n`,p.n,'aliments')} · <b>${ce(`parts.${i}.p`,p.p,'0')} %</b>${x(i)}</li>`).join('')}</ul></div>`+aj;
    case 'eau':{const v='<svg viewBox="0 0 24 30" aria-hidden="true"><path d="M4 2h16l-2 25H6z" fill="#e3effa" stroke="#5b9bd5" stroke-width="1.5" stroke-linejoin="round"/><path d="M5.2 11h13.6l-1.3 15H6.5z" fill="#8dbbe6"/></svg>';
      return `<div class="b-eau">${v.repeat(d.verres)}</div>${ce('note',d.note,'conseil (facultatif)','p')}`}
    case 'cure':{const n=d.semaines,col=`grid-template-columns:repeat(${n},minmax(0,1fr))`;
      return `<div class="b-cure"><div class="r h"><span></span><div class="g" style="${col}">${Array.from({length:n},(_,i)=>`<span>S${i+1}</span>`).join('')}</div></div>`+
      d.items.map((it,i)=>`<div class="r"><span style="display:flex;align-items:center">${ce(`items.${i}.n`,it.n,'produit')}${x(i)}</span><div class="g" style="${col}">${'<span></span>'.repeat(n)}<em class="${it.n.toLowerCase()==='pause'?'pause':''}" style="left:${(it.de-1)/n*100}%;right:${(n-it.a)/n*100}%">S${it.de}${it.a>it.de?' → S'+it.a:''}</em></div></div>`).join('')+'</div>'+aj+'<p class="pc-note">Semaines de début et de fin : dans « Bloc sélectionné », à droite.</p>'}
    case 'priorites':return `<div class="b-prio">${d.items.map((t,i)=>`<div><b>${i+1}</b>${ce(`items.${i}`,t,'priorité')}${x(i)}</div>`).join('')}</div>`+aj;
    case 'suivi':return `<div style="overflow-x:auto"><table class="b-suivi"><tr><th></th>${Array.from({length:d.semaines},(_,i)=>`<th>Semaine ${i+1}</th>`).join('')}</tr>${d.items.map((t,i)=>`<tr><td><span style="display:flex;align-items:center">${ce(`items.${i}`,t,'habitude')}${x(i)}</span></td>${`<td><span class="dots">${'<i></i>'.repeat(7)}</span></td>`.repeat(d.semaines)}</tr>`).join('')}</table></div>`+aj;
    case 'remplacer':return `<div class="b-rpl">${d.items.map((p,i)=>`<div><s>${ce(`items.${i}.0`,p[0],'habitude')}</s><span>→</span><span style="display:flex;align-items:center;justify-content:space-between;text-align:left;color:inherit;font-weight:inherit;font-size:inherit"><b>${ce(`items.${i}.1`,p[1],'remplacement')}</b>${x(i)}</span></div>`).join('')}</div>`+aj;
    case 'courses':return `<ul class="b-crs">${d.items.map((t,i)=>`<li>${ce(`items.${i}`,t,'article')}${x(i)}</li>`).join('')}</ul>`+aj;
    case 'rdv':return `<div class="b-rdv"><div class="cal"><small>${ce('mois',d.mois,'mois')}</small><b>${ce('jour',d.jour,'jj')}</b></div><div>${ce('quand',d.quand,'Mardi 20 janvier · 18 h','b')}<br>${ce('note',d.note,'au cabinet, en visio…')}</div></div>`;
  }
  return '';
}
function teteHtml(b){
  const badge=b.ia?'<span class="pb-badge-ia">IA</span>':'';
  if(b.type==='sep')return '';
  if(b.type==='texte')return `<div class="pb-tete"><input class="pb-t-libre" data-champ="titre" value="${esc(b.titre)}" placeholder="Titre (facultatif)" aria-label="Titre du bloc">${badge}</div>`;
  return `<div class="pb-tete"><h3>${esc(titreDe(b))}</h3>${badge}</div>`;
}
function remplir(sec){
  const b=S[sec.dataset.id];
  sec.classList.toggle('ia-v',!!b.ia);
  sec.innerHTML=`<span class="pb-poignee" role="button" tabindex="0" draggable="true" aria-label="Déplacer « ${esc(titreDe(b))} » (flèches haut et bas)">⋮⋮</span>${teteHtml(b)}<div class="pb-corps">${corps(b)}</div>`;
  sec.querySelectorAll('.pb-lignes').forEach(taille);
}
function rendreCorps(id){const sec=secDe(id);if(!sec)return;remplir(sec);if(id===sel)sec.classList.add('sel')}
const secDe=id=>zone.querySelector(`.pb-mod[data-id="${CSS.escape(id)}"]`);
zone.querySelectorAll('.pb-mod:not([data-type=std])').forEach(remplir);

/* ---- palette ---- */
function rPalStd(){
  $('#pcPalStd').innerHTML=Object.entries(STD).map(([cle,s])=>{
    const dans=!secDe(cle)?.classList.contains('pb-masque');
    return `<div class="pc-tuile${dans?' dans':''}" draggable="${dans?'false':'true'}" data-src="std:${cle}"><span class="ic" aria-hidden="true">${s.ico}</span><span class="t"><b>${esc(titreDe(S[cle]))}</b><small>${dans?'Dans le document':'Retirée : le texte est gardé'}</small></span>`+
      (dans?`<button type="button" class="plus" data-aller="${cle}" aria-label="Aller à « ${esc(titreDe(S[cle]))} »">✓</button>`:`<button type="button" class="plus" data-plus="std:${cle}" aria-label="Remettre « ${esc(titreDe(S[cle]))} »">+</button>`)+'</div>';
  }).join('');
}

/* ---- insertion, déplacement, suppression ---- */
const visibles=()=>[...zone.children].filter(s=>s.classList.contains('pb-mod')&&!s.classList.contains('pb-masque'));
function placerA(sec,index){const v=visibles().filter(s=>s!==sec);const ref=v[index];if(ref)zone.insertBefore(sec,ref);else if(v.length)v[v.length-1].after(sec);else zone.prepend(sec)}
function indexApresSel(){const v=visibles();const i=v.findIndex(s=>s.dataset.id===sel);return i<0?v.length:i+1}
function nouveauBloc(type){
  const id='n'+Date.now().toString(36)+(nId++);
  const b={id,type,titre:'',texte:'',auteur:'',d:clone(DEFAUTS[type]||{}),masque:false,ia:false};
  if(type==='rdv'&&RDV_AGENDA.quand)b.d=clone(RDV_AGENDA);
  S[id]=b;const sec=document.createElement('section');sec.className='pb-mod';sec.dataset.id=id;sec.dataset.type=type;remplir(sec);return sec;
}
function inserer(src,index){
  let sec;
  if(src.startsWith('std:')){sec=secDe(src.slice(4));if(!sec)return;sec.classList.remove('pb-masque');S[sec.dataset.id].masque=false}
  else if(src.startsWith('move:')){sec=secDe(src.slice(5));if(!sec)return}
  else if(TYPES[src])sec=nouveauBloc(src);else return;
  placerA(sec,index);selectionner(sec.dataset.id,true);marquer();apresChangement();
  if(!src.startsWith('move:')){sec.classList.remove('flash');void sec.offsetWidth;sec.classList.add('flash')}
  const champ=sec.querySelector('[data-p],textarea,input');if(champ&&!src.startsWith('move:'))champ.focus({preventScroll:true});
}
function montrer(id){
  const sec=secDe(id);if(!sec)return;
  if(sec.classList.contains('pb-masque')){sec.classList.remove('pb-masque');S[id].masque=false;apresChangement()}
  sec.classList.remove('flash');void sec.offsetWidth;sec.classList.add('flash');
}
function deplacer(id,sens){
  const v=visibles(),i=v.findIndex(s=>s.dataset.id===id),j=i+sens;if(i<0||j<0||j>=v.length)return;
  if(sens<0)v[j].before(v[i]);else v[j].after(v[i]);marquer();apresChangement();
}
function retirer(id){
  const b=S[id],sec=secDe(id);if(!sec)return;
  if(b.type==='std'){sec.classList.add('pb-masque');b.masque=true}
  else{
    const plein=b.type==='texte'||b.type==='citation'?[...sec.querySelectorAll('[data-champ]')].some(c=>c.value.trim()):b.type!=='sep';
    if(plein&&!confirm('Retirer ce bloc « '+titreDe(b)+' » et son contenu ?'))return;
    sec.remove();delete S[id];
  }
  if(sel===id)sel=null;marquer();apresChangement();
}
function dupliquer(id){
  const b=S[id];if(!b||b.type==='std')return;lireLibre(id);
  const sec=nouveauBloc(b.type),n=S[sec.dataset.id];Object.assign(n,clone({titre:b.titre,texte:b.texte,auteur:b.auteur,d:b.d}));remplir(sec);
  secDe(id).after(sec);selectionner(sec.dataset.id,true);marquer();apresChangement();
}
function lireLibre(id){const sec=secDe(id),b=S[id];if(!sec||!b)return;sec.querySelectorAll('[data-champ]').forEach(c=>b[c.dataset.champ]=c.value)}

/* ---- sélection, réglages du bloc, plan ---- */
function selectionner(id,defiler){
  sel=id;$$('.pb-mod.sel').forEach(s=>s.classList.remove('sel'));
  const sec=secDe(id);if(sec){sec.classList.add('sel');if(defiler)sec.scrollIntoView({block:'nearest',behavior:'smooth'})}
  rInsp();rPlan();
}
function rInsp(){
  const z=$('#pcInsp'),b=S[sel];
  if(!b||!secDe(sel)||secDe(sel).classList.contains('pb-masque')){z.innerHTML='<p class="pc-note">Cliquez sur un bloc du document pour le régler.</p>';return}
  const d=b.d||{};let h='';
  if(b.type!=='sep'&&b.type!=='texte'&&b.type!=='citation')h+=`<div class="pc-champ"><label for="fTitre">Titre imprimé</label><input type="text" id="fTitre" value="${esc(b.titre)}" placeholder="${esc(b.type==='std'?STD[b.cle].titre:TYPES[b.type])}" maxlength="150"></div>`;
  if(b.type==='eau')h+=`<div class="pc-champ"><label for="fVerres">Verres par jour : <b id="vVerres">${d.verres}</b></label><input type="range" id="fVerres" min="1" max="15" value="${d.verres}"></div>`;
  if(b.type==='cure'||b.type==='suivi')h+=`<div class="pc-champ"><label for="fSem">Nombre de semaines : <b id="vSem">${d.semaines}</b></label><input type="range" id="fSem" min="1" max="${b.type==='cure'?16:8}" value="${d.semaines}"></div>`;
  if(b.type==='cure')h+=d.items.map((it,i)=>`<div class="pc-champ"><label>${esc(it.n||'Ligne '+(i+1))}</label><span style="display:flex;gap:.4rem;align-items:center;font-size:.85rem">de S<input type="number" min="1" max="${d.semaines}" value="${it.de}" data-cure="${i}.de" style="width:4.2em" aria-label="Semaine de début"> à S<input type="number" min="1" max="${d.semaines}" value="${it.a}" data-cure="${i}.a" style="width:4.2em" aria-label="Semaine de fin"></span></div>`).join('');
  if(b.type==='assiette')h+=`<div class="pc-champ"><label for="fAss">Répartition</label><select id="fAss"><option value="">Choisir…</option><option value="50,25,25">½ légumes · ¼ protéines · ¼ féculents</option><option value="60,25,15">Allégée en féculents</option><option value="40,30,30">Sportive</option></select></div><p class="pc-note">Les pourcentages se modifient aussi dans le document.</p>`;
  if(b.type==='rdv'&&RDV_AGENDA.quand)h+=`<p><button type="button" class="btn btn-secondary btn-sm" id="fRdv">Reprendre le prochain rendez-vous de l'agenda</button></p>`;
  if(b.type==='rdv'&&!RDV_AGENDA.quand)h+=`<p class="pc-note">Aucun rendez-vous à venir dans l'agenda pour ce client : écrivez la date dans le document.</p>`;
  if(LISTES[b.type])h+=`<p class="pc-note">Entrée ajoute une ligne. Coller plusieurs lignes crée une ligne par élément.</p>`;
  if(b.type==='std'&&b.cle!=='produits')h+=`<p class="pc-note">Une ligne = une puce ; une ligne qui finit par « : » devient un petit titre.</p>`;
  h+=`<div class="pc-btns"><button type="button" class="btn btn-secondary btn-sm" data-op="haut">↑ Monter</button><button type="button" class="btn btn-secondary btn-sm" data-op="bas">↓ Descendre</button>`+
     (b.type!=='std'?`<button type="button" class="btn btn-secondary btn-sm" data-op="dupliquer">Dupliquer</button>`:'')+
     `<button type="button" class="btn btn-secondary btn-sm" data-op="retirer">${b.type==='std'?'Retirer du document':'Supprimer'}</button></div>`;
  if(b.type==='std')h+=`<p class="pc-note">Une partie retirée garde son texte et revient d'un clic depuis la colonne de gauche.</p>`;
  z.innerHTML=h;
}
function rPlan(){
  $('#pcPlan').innerHTML=visibles().map(s=>{const b=S[s.dataset.id];return `<li class="${b.id===sel?'on':''}"><button type="button" data-plan="${esc(b.id)}">${esc(b.type==='sep'?'— séparateur —':titreDe(b))}</button></li>`}).join('');
  $('#pcVide').hidden=visibles().length>0;
}
function apresChangement(){rPalStd();rPlan();rInsp()}

/* ---- clics ---- */
document.addEventListener('click',e=>{
  const t=e.target;
  const plus=t.closest('[data-plus]');if(plus){inserer(plus.dataset.plus,indexApresSel());vue('c');return}
  const aller=t.closest('[data-aller]');if(aller){selectionner(aller.dataset.aller,true);vue('c');return}
  const plan=t.closest('[data-plan]');if(plan){selectionner(plan.dataset.plan,true);vue('c');return}
  const op=t.closest('#pcInsp [data-op]');
  if(op&&sel){const o=op.dataset.op;if(o==='haut')deplacer(sel,-1);else if(o==='bas')deplacer(sel,1);else if(o==='dupliquer')dupliquer(sel);else if(o==='retirer')retirer(sel);return}
  if(t.closest('#fRdv')){const b=S[sel];b.d=clone(RDV_AGENDA);rendreCorps(sel);marquer();return}
  const sec=t.closest('#pbMods .pb-mod');
  if(sec){
    const id=sec.dataset.id,b=S[id];
    if(t.closest('[data-ajout-ligne]')){ajouterLigne(id,LISTES[b.type]==='parts'?b.d.parts.length-1:b.d.items.length-1,true);return}
    const sup=t.closest('[data-suppr-ligne]');if(sup){const l=b.d[LISTES[b.type]];l.splice(+sup.dataset.supprLigne,1);rendreCorps(id);marquer();rInsp();return}
    if(sel!==id)selectionner(id,false);
  }
});
function ajouterLigne(id,apres,focus){
  const b=S[id],cle=LISTES[b.type],l=b.d[cle];
  const vide={journee:{h:'',t:''},assiette:{n:'',p:0},cure:{n:'',de:1,a:Math.min(4,b.d.semaines||4)},remplacer:['','']}[b.type]??'';
  l.splice(apres+1,0,clone(vide));rendreCorps(id);marquer();rInsp();
  if(focus){const c=secDe(id).querySelector(`[data-p^="${cle}.${apres+1}"]`);c?.focus()}
}
/* ---- édition directe dans le document (champs « contenteditable ») ---- */
function ecrire(id,chemin,v){
  const b=S[id],ks=chemin.split('.');let o=b.d;for(const k of ks.slice(0,-1))o=o[k];
  const der=ks.at(-1);o[der]=der==='p'?Math.max(0,Math.min(100,parseInt(v,10)||0)):v;
}
zone.addEventListener('input',e=>{const c=e.target.closest('[data-p]');if(!c)return;const sec=c.closest('.pb-mod');ecrire(sec.dataset.id,c.dataset.p,c.innerText.replace(/\s+/g,' ').trim());marquer()});
zone.addEventListener('focusout',e=>{
  const c=e.target.closest('[data-p]');if(!c)return;const sec=c.closest('.pb-mod'),b=S[sec.dataset.id];
  if(b.type==='assiette'||b.type==='cure'){setTimeout(()=>{if(!sec.contains(document.activeElement))rendreCorps(b.id)},0)}
  if(b.type==='cure'&&sel===b.id)rInsp();
});
zone.addEventListener('keydown',e=>{
  const c=e.target.closest('[data-p]');if(!c||e.key!=='Enter')return;e.preventDefault();
  const sec=c.closest('.pb-mod'),b=S[sec.dataset.id],cle=LISTES[b.type],m=c.dataset.p.match(/^(items|parts)\.(\d+)/);
  if(cle&&m)ajouterLigne(b.id,+m[2],true);else c.blur();
});
zone.addEventListener('paste',e=>{
  const c=e.target.closest('[data-p]');if(!c)return;e.preventDefault();
  const txt=(e.clipboardData||window.clipboardData).getData('text');
  const lignes=txt.split(/\r?\n/).map(s=>s.trim().replace(/^[-•*▪◦]\s*/,'')).filter(Boolean);
  const sec=c.closest('.pb-mod'),b=S[sec.dataset.id],cle=LISTES[b.type],m=c.dataset.p.match(/^(items|parts)\.(\d+)/);
  if(lignes.length>1&&cle&&m&&['priorites','suivi','courses'].includes(b.type)){
    const i=+m[2],l=b.d.items;const debut=l[i]?.trim()?[l[i]]:[];
    l.splice(i,1,...debut,...lignes);rendreCorps(b.id);marquer();rInsp();return;
  }
  if(lignes.length>1&&b.type==='journee'&&m){
    const i=+m[2];const items=lignes.map(s=>{const r=s.match(/^(\d{1,2}\s*(?:h|:)\s*\d{0,2})\s*[-–:]?\s*(.*)$/i);return r?{h:r[1].trim(),t:r[2]}:{h:'',t:s}});
    b.d.items.splice(i,b.d.items[i]&&(b.d.items[i].h||b.d.items[i].t)?0:1,...items);rendreCorps(b.id);marquer();return;
  }
  document.execCommand('insertText',false,lignes.join(' '));
});
/* ---- réglages du bloc (colonne de droite) ---- */
$('#pcInsp').addEventListener('input',e=>{
  const b=S[sel];if(!b)return;const t=e.target;
  if(t.id==='fTitre'){b.titre=t.value;const h=secDe(sel).querySelector('.pb-tete h3');if(h)h.textContent=t.value.trim()||titreDe(b);rPlan();if(b.type==='std')rPalStd()}
  if(t.id==='fVerres'){b.d.verres=+t.value;$('#vVerres').textContent=t.value;rendreCorps(sel)}
  if(t.id==='fSem'){b.d.semaines=+t.value;$('#vSem').textContent=t.value;if(b.type==='cure')b.d.items.forEach(it=>{it.a=Math.min(it.a,b.d.semaines);it.de=Math.min(it.de,it.a)});rendreCorps(sel)}
  if(t.dataset.cure){const [i,k]=t.dataset.cure.split('.'),it=b.d.items[+i];it[k]=Math.max(1,Math.min(b.d.semaines,parseInt(t.value,10)||1));if(it.a<it.de){if(k==='de')it.a=it.de;else it.de=it.a}rendreCorps(sel)}
  marquer();
});
$('#pcInsp').addEventListener('change',e=>{
  const b=S[sel];if(!b)return;
  if(e.target.id==='fAss'&&e.target.value){const v=e.target.value.split(',').map(Number);b.d.parts=[{n:'Légumes',p:v[0]},{n:'Protéines',p:v[1]},{n:'Féculents complets',p:v[2]}];rendreCorps(sel);marquer()}
  if(e.target.dataset.cure)rInsp();
});

/* ---- glisser-déposer : tuiles de la palette et poignées des blocs ---- */
let source=null;const marque=document.createElement('div');marque.className='pc-marque';
document.addEventListener('dragstart',e=>{
  const tuile=e.target.closest?.('.pc-tuile[draggable=true]'),poi=e.target.closest?.('.pb-poignee');
  if(tuile){source=tuile.dataset.src}
  else if(poi){const sec=poi.closest('.pb-mod');source='move:'+sec.dataset.id;sec.classList.add('glisse');try{e.dataTransfer.setDragImage(sec,20,20)}catch(_){}}
  else return;
  e.dataTransfer.effectAllowed='copyMove';e.dataTransfer.setData('text/plain',source);
});
document.addEventListener('dragend',()=>{source=null;marque.remove();$$('.pb-mod.glisse').forEach(s=>s.classList.remove('glisse'))});
function indexSouris(y){const v=visibles();for(let i=0;i<v.length;i++){const r=v[i].getBoundingClientRect();if(y<r.top+r.height/2)return i}return v.length}
const centre=$('#pcCentre');
centre.addEventListener('dragover',e=>{
  if(!source)return;e.preventDefault();
  const i=indexSouris(e.clientY),v=visibles();
  if(v[i])zone.insertBefore(marque,v[i]);else zone.appendChild(marque);
});
centre.addEventListener('drop',e=>{
  if(!source)return;e.preventDefault();
  const v=visibles();const apres=[...zone.children];const posM=apres.indexOf(marque);
  let i=v.filter(s=>apres.indexOf(s)<posM).length;
  if(source.startsWith('move:')){const id=source.slice(5),j=v.findIndex(s=>s.dataset.id===id);if(j>=0&&j<i)i--}
  marque.remove();inserer(source,i);source=null;
});
zone.addEventListener('keydown',e=>{
  const poi=e.target.closest('.pb-poignee');if(!poi||!['ArrowUp','ArrowDown'].includes(e.key))return;
  e.preventDefault();const id=poi.closest('.pb-mod').dataset.id;deplacer(id,e.key==='ArrowUp'?-1:1);secDe(id)?.querySelector('.pb-poignee')?.focus();
});

/* ---- onglets (gauche) et vues (petits écrans) ---- */
$$('.pc-onglets [data-onglet]').forEach(b=>b.addEventListener('click',()=>{
  $$('.pc-onglets [data-onglet]').forEach(x=>{x.setAttribute('aria-selected',x===b);document.getElementById(x.dataset.onglet).hidden=x!==b});
}));
function vue(v){if(!matchMedia('(max-width:1100px)').matches)return;pc.dataset.vue=v;$$('.pc-vues [data-vue]').forEach(b=>b.setAttribute('aria-selected',b.dataset.vue===v));if(v==='c')setTimeout(toutesTailles,0)}
$$('.pc-vues [data-vue]').forEach(b=>b.addEventListener('click',()=>{pc.dataset.vue=b.dataset.vue;$$('.pc-vues [data-vue]').forEach(x=>x.setAttribute('aria-selected',x===b));if(b.dataset.vue==='c')setTimeout(toutesTailles,0)}));


/* ---- mise en page : préconfiguration de tous les PHV, enregistrée à chaque changement ---- */
const ST_API=<?= json_encode(url('phv-style-api'), $jsonOpts) ?>;
const ST_MODELES=<?= json_encode(phvStyleModeles(), $jsonOpts) ?>;
const stTab=$('#pcTabStyle'),stEtat=$('#pcStEtat');
let stMinut=null,stEnCours=0;
function ouvrirStyle(){const b=document.querySelector('.pc-onglets [data-onglet=pcTabStyle]');b.click();vue('g');stTab.scrollIntoView({block:'start'})}
$$('[data-ouvrir-style]').forEach(a=>a.addEventListener('click',e=>{e.preventDefault();ouvrirStyle()}));
['#pcEntete','#pcFin'].forEach(s=>{const el=$(s);el.addEventListener('click',e=>{if(!e.target.closest('a'))ouvrirStyle()});el.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();ouvrirStyle()}})});
function stValeurs(){
  const r={infos:[],titres:{}};
  stTab.querySelectorAll('[data-st]').forEach(el=>{
    if(el.type==='radio'){if(el.checked)r[el.dataset.st]=el.value}
    else if(el.type==='checkbox')r[el.dataset.st]=el.checked?1:0;
    else r[el.dataset.st]=el.value;
  });
  stTab.querySelectorAll('[data-st-info]').forEach(el=>{if(el.checked)r.infos.push(el.dataset.stInfo)});
  stTab.querySelectorAll('[data-st-titre]').forEach(el=>r.titres[el.dataset.stTitre]=el.value);
  return r;
}
function stAppliquer(d){
  $('#pcStyleDoc').textContent=d.css;
  const page=$('#pcPage');page.className='pc-page '+d.classes;
  $('#pcEntete').innerHTML=d.entete;$('#pcFin').innerHTML=d.fin;
  const img=$('#stLogoImg');img.hidden=!d.logo;if(d.logo)img.src=d.logo;
  $('#stLogoRetirer').hidden=!d.logo;$('#stLogoTxt').textContent=d.logo?'Changer':'Ajouter un logo';
  // titres par défaut des parties : ceux des parties sans titre propre à ce PHV changent tout de suite
  Object.entries(d.style.titres||{}).forEach(([cle,t])=>{if(!STD[cle])return;STD[cle].titre=t;
    const b=S[cle];const h=b&&!b.titre?secDe(cle)?.querySelector('.pb-tete h3'):null;if(h)h.textContent=t});
  rPlan();rPalStd();
}
function stDire(t,err){stEtat.textContent=t;stEtat.classList.toggle('err',!!err)}
async function stEnvoyer(corps,json){
  const n=++stEnCours;stDire('Enregistrement…');
  try{
    const r=await fetch(ST_API,{method:'POST',credentials:'same-origin',headers:json?{'Content-Type':'application/json'}:{},body:json?JSON.stringify(corps):corps});
    const d=await r.json().catch(()=>({erreur:'Réponse illisible du serveur.'}));
    if(!r.ok||!d.ok)throw new Error(d.erreur||'Enregistrement impossible.');
    if(n===stEnCours){stAppliquer(d);stDire('✓ Enregistré pour tous vos PHV')}
  }catch(e){if(n===stEnCours)stDire(e.message,true)}
}
function stPlanifier(){clearTimeout(stMinut);stDire('…');stMinut=setTimeout(()=>stEnvoyer({op:'reglages',reglages:stValeurs()},true),500)}
stTab.addEventListener('input',e=>{if(e.target.matches('[data-st],[data-st-info],[data-st-titre]')&&e.target.type!=='file')stPlanifier()});
stTab.addEventListener('change',e=>{
  const t=e.target;
  if(t.dataset.st==='modele'&&ST_MODELES[t.value]){const m=ST_MODELES[t.value];
    $('#stC1').value=m.couleur;$('#stC2').value=m.couleur2;$('#stPt').value=m.police_titres;$('#stPx').value=m.police_texte;stPlanifier()}
  else if(t.type==='checkbox'||t.type==='radio'||t.tagName==='SELECT')stPlanifier();
});
$('#stLogo').addEventListener('change',e=>{const f=e.target.files[0];if(!f)return;
  if(f.size>2*1024*1024){stDire('Logo trop lourd : 2 Mo maximum.',true);e.target.value='';return}
  const fd=new FormData();fd.append('op','logo');fd.append('logo',f);e.target.value='';stEnvoyer(fd,false)});
$('#stLogoRetirer').addEventListener('click',()=>stEnvoyer({op:'logo_retirer'},true));
function stGerer(op,id,nom){const f=$('#pcModGerer');f.op.value=op;f.id.value=id;f.nom.value=nom||'';
  if(modifie&&!confirm('Vos modifications de ce PHV ne sont pas enregistrées. Continuer quand même ?'))return;modifie=false;f.dispatchEvent(new CustomEvent('envoi-direct'));f.submit()}
stTab.addEventListener('click',e=>{
  const r=e.target.closest('[data-mod-renommer]'),s=e.target.closest('[data-mod-supprimer]');
  if(r){const nom=prompt('Nouveau nom du modèle',r.dataset.nom);if(nom&&nom.trim())stGerer('renommer',r.dataset.modRenommer,nom.trim())}
  if(s&&confirm('Supprimer le modèle « '+s.dataset.nom+' » ? Les PHV déjà faits ne changent pas.'))stGerer('supprimer',s.dataset.modSupprimer);
});
<?php if ($ouvrirStyle): ?>document.querySelector('.pc-onglets [data-onglet=pcTabStyle]').click();<?php endif; ?>

/* ---- brouillon IA : valider retire les marques « IA » ---- */
const cbIa=document.querySelector('input[name=ia_valide]');
function majIa(){const ok=!cbIa||cbIa.checked;pc.classList.toggle('pc-sans-ia',ok);const d=$('#pbIa');if(d){d.classList.toggle('ok',ok);d.querySelector('summary').textContent=ok?'✓ Brouillon IA relu et validé':'✨ Brouillon IA à vérifier';if(ok)d.open=false}}
cbIa?.addEventListener('change',()=>{majIa();if(!cbIa.checked)$('#pbIa').open=true;marquer()});
majIa();

/* ---- enregistrement ---- */
form.addEventListener('submit',e=>{
  if(e.defaultPrevented)return;
  const ok=!cbIa||cbIa.checked;
  $('#pbModulesJson').value=JSON.stringify([...zone.children].filter(s=>s.classList.contains('pb-mod')).map(sec=>{
    const id=sec.dataset.id,b=S[id];if(!b)return null;
    if(b.type==='std')return {type:'std',cle:b.cle,titre:b.titre||'',masque:sec.classList.contains('pb-masque'),ia:!!b.ia&&!ok};
    lireLibre(id);
    return {id:/^n/.test(id)?'':id,type:b.type,titre:b.titre||'',texte:b.texte||'',auteur:b.auteur||'',d:b.d||{},ia:!!b.ia&&!ok};
  }).filter(Boolean));
  modifie=false;
});
$('#pcApercu')?.addEventListener('click',()=>{$('#pbApres').value='apercu'});
$('#pbPartager')?.addEventListener('click',()=>{
  if(cbIa&&!cbIa.checked){if(!confirm("Confirmez-vous avoir relu et validé le brouillon rédigé par l'IA ?"))return;cbIa.checked=true;majIa()}
  majProvisoires();
  $('#pbDlgPartage').showModal();
});
/* Textes d'exemple (bloquants) et passages encore « à préciser » (simple rappel) */
function majProvisoires(){
  const bloc=[],rappel=[];
  [...zone.children].filter(s=>s.classList.contains('pb-mod')&&!s.classList.contains('pb-masque')).forEach(sec=>{
    const t=sec.innerText+'\n'+[...sec.querySelectorAll('textarea,input:not([type=hidden])')].map(i=>i.value).join('\n');
    const nom=(S[sec.dataset.id]?.titre||sec.querySelector('h2,h3,[data-titre]')?.innerText||'un bloc').trim();
    if(/(Première|Deuxième|Troisième) priorité|Habitude [123](?!\d)|Produit 1(?!\d)/.test(t))bloc.push(nom);
    else if(/à préciser/i.test(t))rappel.push(nom);
  });
  const z=$('#pbProvisoires');z.hidden=!bloc.length&&!rappel.length;z.style.display=z.hidden?'none':'block';z.replaceChildren();
  const ligne=t=>{const p=document.createElement('p');p.style.margin='.2rem 0';p.textContent=t;z.append(p)};
  if(bloc.length)ligne('Il reste des textes d\'exemple dans : '+bloc.join(', ')+'. Remplacez-les ou retirez le bloc avant de valider.');
  if(rappel.length)ligne('Encore « à préciser » dans : '+rappel.join(', ')+'. Votre client le lira tel quel.');
  $$('[data-partager]').forEach(b=>b.disabled=bloc.length>0);
}
$$('[data-partager]').forEach(b=>b.addEventListener('click',()=>{
  $('#pbApres').value='partager';$('#pbEnvoyerOui').value=b.dataset.partager;$('#pbDlgPartage').close();form.requestSubmit();
}));
$('#pcReprendre')?.addEventListener('click',e=>{$('#pcModeleOp').value='appliquer';$('#pcModeleCle').value=e.currentTarget.dataset.cle;form.requestSubmit()});
$('#pbCopierProg')?.addEventListener('click',async e=>{const b=e.currentTarget;try{await navigator.clipboard.writeText(b.dataset.message)}catch(_){const i=$('#pbLienProg');i.select();document.execCommand('copy')}b.textContent='Copié ✓';setTimeout(()=>b.textContent='Copier',2000)});

/* ---- modèles ---- */
$('#pcModele')?.addEventListener('change',e=>{
  const s=e.target,cle=s.value;if(!cle)return;const nom=s.selectedOptions[0].textContent;s.value='';
  if(!confirm(`Appliquer « ${nom} » ?\n\nLe modèle remplace la composition, les textes et les produits de ce document. Vos modifications sont enregistrées avant, et vous pourrez revenir à la version d'avant.`))return;
  $('#pcModeleOp').value='appliquer';$('#pcModeleCle').value=cle;form.requestSubmit();
});
const dlgM=$('#pcDlgModele'),dlgIa=$('#pcDlgIa');
$('#pcGarderModele')?.addEventListener('click',()=>{dlgM.showModal();$('#pcModeleNom').focus()});
$('#pcModeleOk')?.addEventListener('click',()=>{
  if(!$('#pcModeleNom').value.trim()&&!$('#pcModeleRemplacer')?.value){$('#pcModeleNom').focus();$('#pcModeleNom').setCustomValidity('Donnez un nom au modèle');$('#pcModeleNom').reportValidity();return}
  $('#pcModeleOp').value='enregistrer';dlgM.close();form.requestSubmit();
});
$('#pcModeleNom')?.addEventListener('input',e=>e.target.setCustomValidity(''));
$('#pcRevenir')?.addEventListener('click',()=>{if(!confirm("Revenir à la version d'avant ? La version actuelle sera remplacée."))return;$('#pcModeleOp').value='revenir';form.requestSubmit()});
$$('[data-fermer]').forEach(b=>b.addEventListener('click',()=>b.closest('dialog').close()));
/* ---- générateur IA ---- */
$('#pcIaOuvrir')?.addEventListener('click',()=>dlgIa.showModal());
$('#pcIaGo')?.addEventListener('click',()=>{
  $('#pcIaGenerer').value='1';dlgIa.close();
  const etapes=['Enregistrement de vos modifications','Nom et prénom remplacés par « le client »','Lecture de vos fiches et de votre catalogue','Rédaction des conseils et choix des blocs','Contrôle des contre-indications'];
  const z=$('#pcProgEtapes');z.innerHTML='';$('#pcProg').hidden=false;let i=0;
  (function pas(){z.querySelectorAll('p').forEach(p=>p.classList.add('f'));if(i<etapes.length){const p=document.createElement('p');p.textContent=etapes[i++];z.append(p);if(i<etapes.length)setTimeout(pas,i<2?500:4000)}})();
  form.requestSubmit();
});

/* ---- démarrage ---- */
toutesTailles();apresChangement();
})();
</script>
