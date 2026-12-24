<?php
/**
 * Consultation bêta : écran utilisé PENDANT la séance.
 * Notes rapides horodatées, repères de l'anamnèse, alertes de sécurité et
 * fiches suggérées ; enregistrement automatique (AJAX) avec copie de secours
 * sur l'appareil tant que le serveur n'a pas confirmé.
 */
require_once __DIR__ . '/../data/transcription.php';
require_once __DIR__ . '/../data/visio.php';

$db = getDB();
$userId = currentUserId();
$consultId = (int)getGet('id');

$consultation = phvBetaConsultation($db, $consultId, $userId);
if (!$consultation) {
    // (en-tête de page déjà envoyé : pas de redirection possible ici)
    echo '<div class="page-body"><div class="card"><div class="card-body">Consultation introuvable. <a href="' . e(url('consultations')) . '">Retour aux consultations</a></div></div></div>';
    return;
}
try {
    $seance = consultBetaCharger($db, $consultId, $userId);
    $suggestions = consultBetaSuggestions($db, $consultation);
} catch (PDOException $e) {
    echo '<div class="page-body"><div class="card"><div class="card-body">L\'écran de séance sera disponible après le prochain déploiement (table à créer : lancez le déploiement une seconde fois).</div></div></div>';
    return;
}

try {
    $questionnaires = questPourSeance($db, $userId, (int)$consultation['client_id'], $consultId);
} catch (PDOException $e) {
    $questionnaires = null; // table créée au prochain déploiement
}
require_once __DIR__ . '/../data/formules.php';
try {
    $visioDispo = formuleAuMoins($userId, 'pro'); // visio intégrée : Pro et Premium
    $salle = $visioDispo ? visioSalle($db, $consultId, $userId) : null;
} catch (PDOException $e) {
    $salle = null;
    $visioDispo = false; // tables créées au prochain déploiement
}
$voxDispo = voxAcces($userId);
// Règlement demandé depuis la visio (moyens choisis dans Configuration › Paiements)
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
$precedente = consultBetaPrecedente($db, $userId, $consultation);
$visioInit = $salle && $salle['statut'] === 'ouverte' && $salle['expire_at'] > date('Y-m-d H:i:s');
$stc = $db->prepare("SELECT email, telephone FROM clients WHERE id = ? AND user_id = ?");
$stc->execute([(int)$consultation['client_id'], $userId]);
$coord = $stc->fetch() ?: ['email' => '', 'telephone' => ''];
$age = phvBetaAge($consultation['client_dob'] ?? null);
$iaDispo = iaAcces($userId);               // outils IA complets (Premium)
$iaBrouillon = iaAccesBrouillon($userId);  // brouillon du PHV par l'IA (Pro et Premium)
// Crédits IA, affichés à côté du bouton du brouillon
$iaSolde = (!isAdmin() && $iaBrouillon && iaCreditsMois($userId) > 0) ? iaSolde($db, $userId) : null;
$iaSeanceComptee = $iaSolde ? iaSeanceDejaComptee($db, $userId, (int)$consultation['id']) : false;
$phvExiste = false;
try {
    $st = $db->prepare("SELECT 1 FROM phv_beta WHERE consultation_id = ? AND user_id = ?");
    $st->execute([$consultId, $userId]);
    $phvExiste = (bool)$st->fetchColumn();
} catch (PDOException $e) {
}
$modes = consultBetaModes();
// Transcription : formules Pro et Premium (Essentiel : notes rapides ou sans IA)
// Transcription : par le serveur (Mistral) en Pro ; Premium garde le repli sur le navigateur
if (!formuleAuMoins($userId, 'pro') || (!$voxDispo && !formuleAuMoins($userId, 'premium'))) {
    unset($modes['transcription']);
}
// Sans aucun outil IA (Essentiel, ou IA non réglée) : pas de choix de mode ni d'accord
$sansIa = !$iaBrouillon && !isset($modes['transcription']);
if ($sansIa) {
    $modes = ['sans_ia' => $modes['sans_ia']];
}
if (!isset($modes[$seance['mode']])) {
    $seance['mode'] = isset($modes['notes']) ? 'notes' : 'sans_ia';
}
$phases = consultBetaPhases();
$reperes = consultBetaReperes();
$jsonOpts = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

$reperesJs = [];
foreach ($reperes as $k => [$label, $raccourci, $mots]) {
    $reperesJs[] = ['cle' => $k, 'label' => $label, 'raccourci' => $raccourci, 'mots' => $mots];
}
$interactionsJs = array_map(fn($i) => ['produit' => $i[1], 'mp' => $i[2], 'medic' => $i[3], 'mm' => $i[4], 'risque' => $i[5], 'conduite' => $i[6], 'source' => $i[7]], interactionsBase());
$alertesJs = array_map(fn($a) => ['niveau' => $a[0], 'titre' => $a[1], 'conduite' => $a[2], 'motif' => $a[3]], array_merge(consultBetaAlertes(), consultBetaAlertesFiche()));
// Repères cochés ou décochés à la main (les autres sont recalculés d'après les notes)
$manuels = [];
foreach ($seance['reperes'] as $k => $r) {
    if (($r['source'] ?? '') === 'manuel') {
        $manuels[$k] = !empty($r['coche']);
    }
}
// Réponses écrites des questionnaires des deux derniers mois : lues par les alertes
$texteQuest = '';
foreach (questRemplis($db, (int)$userId, (int)$consultation['client_id']) as $qr) {
    if ($qr['rempli_at'] >= date('Y-m-d', strtotime('-60 days'))) {
        $texteQuest .= questTexteLibre($qr['type'], $qr['reponses']) . "\n";
    }
}
$contexte = trim(implode("\n", array_filter([
    (string)$consultation['motif'],
    (string)$consultation['client_sante'],
    !empty($consultation['client_grossesse']) ? 'Grossesse en cours' : '',
    !empty($consultation['client_allaitement']) ? 'Allaitement en cours' : '',
    // sans dire lesquelles : « aspirine » ferait croire à un traitement (elles sont dans l'encart du dossier)
    trim((string)($consultation['client_allergies'] ?? '')) !== '' ? 'Allergies notées sur la fiche' : '',
])));
?>
<style>
body.cb-focus .sidebar, body.cb-focus .mobile-topbar, body.cb-focus .sidebar-overlay{display:none!important}
body.cb-focus .main-content{margin-left:0!important}
.cb-beta{display:inline-block;font-size:.8rem;font-weight:700;background:#fff1e3;color:#8a3a0f;border-radius:999px;padding:.1rem .55rem;vertical-align:middle;margin-left:.4rem}
.cb-barre{display:flex;flex-wrap:wrap;gap:.75rem 1.25rem;align-items:center;margin-bottom:1rem}
.cb-motif{display:inline-block;max-width:28rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;vertical-align:bottom;background:#f4f7f2;color:#3b5234;border-radius:999px;padding:0 .6rem;margin-left:.3rem}
.cb-accord-zone{display:flex;align-items:center;gap:.5rem;position:relative}
.cb-accord-zone[hidden]{display:none}
.cb-aide summary{list-style:none;cursor:pointer;width:22px;height:22px;border-radius:50%;border:1.5px solid #4a6741;color:#4a6741;font:italic 700 .8rem/19px Georgia,serif;text-align:center}
.cb-aide[open] summary,.cb-aide summary:hover{background:#4a6741;color:#fff}
.cb-aide summary::-webkit-details-marker{display:none}
.cb-aide-pop{position:absolute;z-index:60;top:calc(100% + .4rem);left:0;width:min(440px,88vw);background:#fff;border:1px solid #d9e2d4;border-radius:12px;box-shadow:0 10px 30px rgba(30,43,27,.16);padding:.8rem .9rem;font-size:.88rem;line-height:1.5}
.cb-aide-pop p{margin:0}
.cb-aide-pop .cb-info{margin-top:.6rem}
/* onglets (écran large) : hors de ce mode, les cartes restent empilées */
.cb-tabs{display:contents}
.cb-tablist{display:none}
.cb-modes[hidden],.cb-mode-expl[hidden]{display:none!important}
.cb-quota{align-self:center;font-size:.82rem;color:#4b5563;background:#f3f4f6;border-radius:999px;padding:.25rem .6rem;white-space:nowrap}
.cb-quota.bas{background:#fff1e3;color:#8a3a0f;font-weight:600}
.cb-quota.fini{background:#fdecea;color:#9b1c1c;font-weight:600;text-decoration:none}
a.cb-quota.fini:hover{text-decoration:underline}
.cb-modes{display:inline-flex;border:1px solid #cfd8cc;border-radius:12px;overflow:hidden;background:#fff}
.cb-modes button{border:0;background:none;padding:.65rem 1rem;font-size:.95rem;cursor:pointer;min-height:44px;color:inherit}
.cb-modes button+button{border-left:1px solid #cfd8cc}
.cb-modes button.on{background:var(--primary,#2d5a3d);color:#fff;font-weight:600}
.cb-accord{display:flex;gap:.5rem;align-items:center;font-size:.9rem;cursor:pointer;white-space:nowrap}
.cb-accord input{width:22px;height:22px;flex:none;margin-top:.1rem}
.cb-accord small{display:block;color:#2d5a3d;font-weight:600;font-size:.8rem}
.cb-large .cb-accord small{display:inline;margin-left:.35rem;font-size:0}
.cb-large .cb-accord small:not(:empty)::after{content:"✓";font-size:.85rem}
.cb-statut{font-size:.78rem;padding:.05rem .55rem;margin-left:.3rem;border-radius:999px;background:#eef4ec;color:#2d5a3d;white-space:nowrap;vertical-align:1px}
.cb-statut.attente{background:#f3f4f6;color:#4b5563}
.cb-statut.erreur{background:#fdecea;color:#9b1c1c}
.cb-zone{container:cb/inline-size}
/* 3 colonnes : repères | notes | alertes, IA, fiches */
.cb-grid{display:grid;grid-template-columns:minmax(200px,250px) minmax(0,1fr) minmax(240px,310px);grid-template-areas:"gauche notes droite";gap:1.1rem;align-items:start}
.cb-gauche{grid-area:gauche}.cb-notes-card{grid-area:notes}.cb-side{grid-area:droite}
.cb-notes-card{display:flex;flex-direction:column;min-height:60vh}
.cb-fil{flex:1;overflow-y:auto;max-height:calc(100vh - 330px);min-height:240px;padding:1rem;display:flex;flex-direction:column;gap:.6rem}
@media(max-width:900px){.cb-fil{max-height:55vh}}
.cb-note{display:flex;gap:.6rem;align-items:flex-start;background:#f8faf7;border-radius:10px;padding:.55rem .7rem}
.cb-note time{font-size:.8rem;color:#6b7280;font-variant-numeric:tabular-nums;padding-top:.15rem;flex:none}
.cb-note .cb-txt{flex:1;white-space:pre-wrap;line-height:1.45;word-break:break-word}
.cb-note .cb-tag{display:inline-block;font-size:.8rem;font-weight:600;background:#e3ede0;color:#2d5a3d;border-radius:999px;padding:.05rem .5rem;margin-right:.35rem}
.cb-note .cb-acts{display:flex;gap:.25rem;flex:none}
.cb-note .cb-acts button{border:0;background:none;color:#6b7280;cursor:pointer;font-size:1rem;min-width:36px;min-height:36px;border-radius:8px}
.cb-note .cb-acts button:hover{background:#e9eee7}
.cb-note textarea{width:100%;min-height:70px}
.cb-vide{color:#6b7280;text-align:center;margin:auto;max-width:420px}
.cb-composer{position:sticky;bottom:0;background:#fff;border-top:1px solid #e5e7eb;padding:.75rem 1rem;border-radius:0 0 12px 12px}
.cb-chips{display:flex;gap:.4rem;overflow-x:auto;padding-bottom:.5rem;-webkit-overflow-scrolling:touch}
.cb-chip{flex:none;border:1px solid #cfd8cc;background:#f6f8f5;border-radius:999px;padding:.4rem .85rem;font-size:.88rem;cursor:pointer;min-height:38px;color:inherit}
.cb-chip.on{background:var(--primary,#2d5a3d);border-color:var(--primary,#2d5a3d);color:#fff}
.cb-saisie{display:flex;gap:.5rem;align-items:flex-end}
.cb-saisie textarea{flex:1;resize:none;font-size:1rem;line-height:1.4;min-height:48px;max-height:160px}
.cb-saisie .btn{min-height:48px}
.cb-side,.cb-gauche{display:flex;flex-direction:column;gap:1rem;position:sticky;top:1rem}
.cb-alerte{border-radius:10px;padding:.6rem .75rem;margin-bottom:.5rem;font-size:.88rem;line-height:1.4}
.cb-alerte strong{display:block;font-size:.92rem}
.cb-alerte.medecin{background:#fdecea;border-left:4px solid #c62828}
.cb-alerte.vigilance{background:#fff4e0;border-left:4px solid #e08a00}
.cb-alerte small{display:block;color:#6b7280;margin-top:.2rem}
.cb-reperes{list-style:none;margin:0;padding:0;display:grid;grid-template-columns:1fr;gap:.2rem}
.cb-reperes label{display:flex;gap:.45rem;align-items:center;padding:.4rem .5rem;border-radius:8px;cursor:pointer;font-size:.9rem;min-height:40px}
.cb-reperes label.coche{background:#eef4ec}
.cb-reperes input{width:20px;height:20px;flex:none}
.cb-reperes small{color:#6b7280;font-size:.8rem;margin-left:auto}
.cb-fiche{display:flex;gap:.5rem;align-items:center;justify-content:space-between;border:1px solid #e5e7eb;border-radius:10px;padding:.5rem .6rem;margin-bottom:.45rem}
.cb-fiche.on{border-color:var(--primary,#2d5a3d);background:#f3f8f1}
.cb-fiche span{font-size:.9rem;font-weight:600}
.cb-fiche small{display:block;font-weight:400;color:#6b7280;font-size:.8rem}
.cb-fiche button{flex:none;min-height:38px}
.cb-fautre{margin-top:.75rem;padding-top:.75rem;border-top:1px dashed #e5e7eb}
.cb-fautre-lib{display:block;font-size:.85rem;font-weight:600;margin-bottom:.35rem;color:#374151}
#cbFicheRes{margin-top:.5rem}
#cbFicheRes .cb-fiche{animation:cbApparait .15s ease-out}
#cbFicheRes .cb-vide{font-size:.85rem;color:#6b7280;margin:.25rem 0 0}
.cb-fparcourir{background:none;border:0;padding:.4rem 0 0;color:var(--primary,#2d5a3d);font-weight:600;font-size:.85rem;cursor:pointer;text-decoration:underline;text-underline-offset:3px}
.cb-fdlg{width:min(760px,calc(100vw - 24px));max-height:calc(100vh - 32px);margin:auto;inset:0;border:0;border-radius:16px;padding:0;box-shadow:0 20px 60px #0004;display:none;flex-direction:column}
.cb-fdlg[open]{display:flex}
.cb-fdlg::backdrop{background:#1f2a2299}
.cb-vq{width:min(440px,calc(100vw - 24px));margin:auto;border:0;border-radius:16px;padding:1.2rem 1.3rem;box-shadow:0 20px 60px #0004}
.cb-vq::backdrop{background:#1f2a2299}
.cb-reprise{margin-top:.8rem;padding:.7rem .8rem;border:1px solid #ecd9a8;background:#fdf8ea;border-radius:10px;font-size:.88rem}
.cb-reprise ul{margin:.35rem 0 .6rem;padding-left:1.1rem}
.cb-reprise small{color:#6b7280}
.cb-vq h3{margin:0 0 .4rem;font-size:1.15rem}
.cb-vq p{margin:0 0 1rem;color:#4a5240;line-height:1.5}
.cb-vq-act{display:flex;gap:.5rem;justify-content:flex-end;flex-wrap:wrap}
.cb-fdlg-tete{display:flex;justify-content:space-between;align-items:center;padding:1rem 1.25rem .5rem}
.cb-fdlg-tete h2{margin:0;font-size:1.2rem}
.cb-fdlg-x{border:0;background:#f3f4f6;border-radius:999px;width:36px;height:36px;font-size:1rem;cursor:pointer}
.cb-fdlg>input{margin:0 1.25rem;width:auto;font-size:1rem;min-height:46px}
.cb-fdlg-chips{display:flex;gap:.4rem;flex-wrap:wrap;padding:.75rem 1.25rem 0}
.cb-fdlg-chips button{border:1px solid #d1d5db;background:#fff;border-radius:999px;padding:.3rem .75rem;font-size:.82rem;cursor:pointer}
.cb-fdlg-chips button.on{background:var(--primary,#2d5a3d);border-color:var(--primary,#2d5a3d);color:#fff}
.cb-fdlg-nb{margin:.6rem 1.25rem .3rem;font-size:.82rem;color:#6b7280}
.cb-fdlg-liste{overflow:auto;padding:0 1.25rem;flex:1;min-height:180px}
.cb-fd{display:flex;gap:.75rem;align-items:flex-start;justify-content:space-between;border:1px solid #e5e7eb;border-radius:12px;padding:.7rem .8rem;margin-bottom:.5rem}
.cb-fd.on{border-color:var(--primary,#2d5a3d);background:#f3f8f1}
.cb-fd b{display:block;font-size:.95rem}
.cb-fd em{display:inline-block;font-style:normal;font-size:.8rem;background:#f3f4f6;border-radius:999px;padding:.05rem .5rem;margin:.15rem 0 .25rem;color:#4b5563}
.cb-fd p{margin:0;font-size:.84rem;color:#4b5563;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.cb-fd.ouvert p{display:block}
.cb-fd .cb-fd-plus{background:none;border:0;padding:0;margin-top:.2rem;color:var(--primary,#2d5a3d);font-size:.8rem;cursor:pointer;text-decoration:underline}
.cb-fd>button{flex:none;min-height:38px}
.cb-fdlg-pied{padding:.75rem 1.25rem 1rem;display:flex;justify-content:flex-end;border-top:1px solid #f0f0f0}
@media (max-width:600px){.cb-fdlg{width:100vw;max-width:100vw;height:100dvh;max-height:100dvh;border-radius:0}.cb-fdlg-chips{flex-wrap:nowrap;overflow-x:auto;padding-bottom:.35rem;scrollbar-width:none}.cb-fdlg-chips::-webkit-scrollbar{display:none}.cb-fdlg-chips button{flex:none}.cb-fdlg-tete h2{font-size:1.1rem}.cb-fd{flex-direction:column}.cb-fd>button{align-self:stretch;justify-content:center;text-align:center}}
@keyframes cbApparait{from{opacity:0;transform:translateY(-3px)}to{opacity:1;transform:none}}
.cb-ctx{font-size:.85rem;line-height:1.45}
.cb-ctx dt{font-weight:600;margin-top:.4rem}
.cb-ctx dd{margin:0;white-space:pre-wrap;color:#374151}
.cb-note.voix{background:#f4f1fb}
.cb-note.voix.naturo{background:#f3f4f6;margin-left:2.2rem}
.cb-note.voix.naturo .cb-txt{color:#4b5563}
.cb-qui{flex:none;border:1px solid #cdbfe9;background:#fff;color:#5b3c9b;border-radius:999px;font-size:.8rem;font-weight:700;padding:.15rem .55rem;min-height:30px;cursor:pointer}
.cb-note.naturo .cb-qui{border-color:#d1d5db;color:#4b5563}
.cb-reperes label.entendu{outline:1px dashed #b9a6e3}
.cb-reperes small.cb-entendu{color:#5b3c9b}
.cb-notes-card .card-header{display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex-wrap:wrap}
.cb-micro{min-height:40px;display:inline-flex;align-items:center;gap:.45rem}
.cb-micro[hidden],.cb-direct[hidden],.cb-micro-info[hidden]{display:none}
.cb-micro.on{background:#c62828;border-color:#c62828;color:#fff}
.cb-micro.on::before{content:"";width:9px;height:9px;border-radius:50%;background:#fff;animation:cbPulse 1.2s infinite}
@keyframes cbPulse{50%{opacity:.25}}
.cb-direct{padding:.5rem 1rem;color:#5b3c9b;font-style:italic;border-top:1px dashed #ddd5ee;background:#faf8fd;font-size:.92rem}
.cb-corr{border-top:1px solid #e9e2f6;background:#fbf9fe;padding:.55rem 1rem;max-height:220px;overflow-y:auto}
.cb-corr[hidden]{display:none}
.cb-corr-tete{display:flex;align-items:center;justify-content:space-between;gap:.5rem;font-size:.82rem;font-weight:600;color:#5b3c9b;margin-bottom:.35rem}
.cb-corr-item{display:flex;align-items:center;gap:.5rem;padding:.3rem 0;border-top:1px dashed #e9e2f6;font-size:.9rem}
.cb-corr-item:first-of-type{border-top:0}
.cb-corr-item .cb-corr-txt{flex:1;min-width:0}
.cb-corr-item del{color:#9b1c1c}
.cb-corr-item small{display:block;color:#6b7280;font-size:.8rem}
.cb-corr-item button{min-height:34px}
.cb-micro-info{padding:.45rem 1rem;font-size:.82rem;color:#6b7280;border-top:1px solid #f0f0f0}
/* pas de classe .alert : app.js efface les .alert au bout de 5 s */
.cb-info{padding:.8rem 1.1rem;border-radius:var(--radius-sm,8px);font-size:.88rem;line-height:1.5;background:#e8f0f5;color:#2a5a7a;border:1px solid #c8dce8}
.cb-info[hidden]{display:none}
.cb-non-enr{position:fixed;left:50%;bottom:max(12px,env(safe-area-inset-bottom));transform:translateX(-50%);z-index:60;max-width:min(560px,calc(100vw - 24px));width:max-content;background:#9b1c1c;color:#fff;border-radius:10px;padding:.6rem .9rem;font-size:.88rem;line-height:1.35;box-shadow:0 6px 20px rgba(0,0,0,.25);pointer-events:none}
.cb-avancement{font-size:.8rem;color:#6b7280;font-weight:400}
/* déroulé de la séance */
.cb-deroule{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;flex:1 1 100%}
.cb-phases{display:flex;gap:4px;flex:1;min-width:280px}
.cb-phases button{flex:1;border:0;background:none;padding:0;cursor:pointer;color:#6b7280;font-size:.8rem;text-align:left;min-height:40px;display:flex;flex-direction:column;gap:5px;justify-content:center}
.cb-phases button i{display:block;height:7px;border-radius:4px;background:#e4ebe0}
.cb-phases button.fait i{background:#7d9b6f}
.cb-phases button.on{color:#a85a3a;font-weight:700}
.cb-phases button.on i{background:#c4704b}
.cb-phases button:focus-visible{outline:2px solid #c4704b;outline-offset:2px;border-radius:4px}
.cb-etape{margin:-.4rem 0 .8rem;padding:.45rem .75rem;border-left:3px solid #c4704b;background:#fdf8f4;border-radius:0 8px 8px 0;font-size:.88rem;color:#4a5240;line-height:1.4}
.cb-etape strong{color:#a85a3a;margin-right:.35rem}
.cb-large .cb-etape{margin:0 0 .5rem;padding:.3rem .65rem;font-size:.82rem;flex:none}
@keyframes cbCible{0%{box-shadow:0 0 0 0 rgba(196,112,75,.55)}100%{box-shadow:0 0 0 10px rgba(196,112,75,0)}}
.cb-cible{animation:cbCible 1s ease-out 2}
.cb-chrono{font-variant-numeric:tabular-nums;font-size:.9rem;color:#4a5240;white-space:nowrap}
.cb-chrono.depasse{color:#a85a3a;font-weight:600}
.cb-jauge{height:6px;border-radius:3px;background:#e4ebe0;overflow:hidden;margin:-.2rem 0 .6rem}
.cb-jauge i{display:block;height:100%;background:#7d9b6f;transition:width .3s}
.cb-oublis{background:#fdf5f0;border:1px solid #f3ccb0;border-radius:10px;padding:.65rem .8rem;font-size:.88rem;line-height:1.45}
.cb-oublis[hidden]{display:none}
.cb-oublis strong{display:block;color:#8a4830}
/* questionnaires */
.cb-q h4{font-size:.85rem;margin:.2rem 0 .45rem;color:#4a5240}
.cb-q h4+h4,.cb-q div+h4{margin-top:.9rem}
.cb-q .cb-lien{display:flex;gap:.35rem;margin:.35rem 0}
.cb-q .cb-lien input{flex:1;min-width:0;font-size:.8rem}
.cb-q .cb-envoi{display:flex;flex-wrap:wrap;gap:.35rem;font-size:.85rem}
.cb-q .cb-envoi a{color:#4a6741;font-weight:600}
.cb-q .cb-etat{font-size:.82rem;color:#6b7280}
.cb-q .cb-etat.ok{color:#4a6741;font-weight:600}
.cb-ech{display:grid;grid-template-columns:5.2rem minmax(0,1fr) 2rem;gap:.15rem .4rem;align-items:center;font-size:.82rem;margin:.3rem 0}
.cb-ech u{text-decoration:none;height:7px;border-radius:4px;background:#e4ebe0;overflow:hidden}
.cb-ech u i{display:block;height:100%;background:#7d9b6f}
.cb-ech u i.bas{background:#c4704b}
.cb-qrep{font-size:.85rem;margin:.35rem 0;white-space:pre-wrap}
.cb-qrep b{display:block;font-size:.8rem;color:#6b7280;font-weight:600}
.cb-courbes{display:grid;grid-template-columns:5.2rem minmax(0,1fr);gap:.3rem .4rem;align-items:end;font-size:.8rem}
.cb-courbes .pts{display:flex;gap:3px;align-items:flex-end;height:34px}
.cb-courbes .pts i{flex:1;max-width:34px;background:#a6bc9b;border-radius:3px 3px 0 0;position:relative}
.cb-courbes .pts i:last-child{background:#4a6741}
.cb-courbes .dates{grid-column:2;display:flex;gap:3px;font-size:.8rem;color:#6b7280}
.cb-courbes .dates span{flex:1;max-width:34px;text-align:center;white-space:nowrap;overflow:hidden}
/* visio */
.cb-grid.visio{grid-template-columns:minmax(280px,1.1fr) minmax(0,1.2fr) minmax(240px,.9fr)}
.cb-visio[hidden]{display:none}
.cb-visio .card-body{padding:.75rem}
.cb-ecran{position:relative;border-radius:12px;overflow:hidden;background:#2f4129;aspect-ratio:4/3.3}
.cb-ecran video{width:100%;height:100%;object-fit:cover;display:block}
.cb-ecran #vLocal{position:absolute;right:8px;top:8px;width:26%;height:auto;aspect-ratio:4/3;border-radius:8px;border:2px solid #fff;transform:scaleX(-1);background:#4a6741;z-index:1}
.cb-ecran .cb-vtag{position:absolute;left:8px;top:8px;background:#0008;color:#fff;font-size:.8rem;padding:.15rem .5rem;border-radius:6px}
.cb-ecran .cb-cap{position:absolute;left:8px;right:8px;bottom:58px;background:#000b;color:#fff;font-size:.85rem;padding:.35rem .55rem;border-radius:8px;line-height:1.35}
.cb-ecran .cb-cap[hidden],.cb-ecran .cb-co[hidden],.cb-vpop[hidden],.cb-vb[hidden]{display:none}
.cb-ecran .cb-co{position:absolute;inset:0 0 52px;display:flex;align-items:center;justify-content:center;text-align:center;color:#e4ebe0;padding:1rem;font-size:.9rem}
/* barre de commandes posée sur l'image */
.cb-vcmd{position:absolute;left:0;right:0;bottom:0;display:flex;justify-content:center;gap:.4rem;padding:.5rem;background:linear-gradient(#0000,#000b);z-index:2}
.cb-vb{width:40px;height:40px;border-radius:50%;border:0;background:#ffffff2e;color:#fff;display:grid;place-items:center;cursor:pointer;flex:none;padding:0}
.cb-vb svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
.cb-vb:hover{background:#ffffff4d}
.cb-vb.on,.cb-vb[aria-expanded=true]{background:#fff;color:#2f4129}
.cb-vb[aria-pressed=true]{background:#d9534f;color:#fff}
.cb-vb.rec{background:#4a6741}
.cb-vb.fin{background:#d9534f;width:52px;border-radius:20px}
.cb-vb:focus-visible{outline:3px solid #fae8dc;outline-offset:1px}
@media (max-width:480px){.cb-vcmd{gap:.25rem;padding:.4rem}.cb-vb{width:36px;height:36px}.cb-vb.fin{width:44px}}
.cb-vlib{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.cb-vpop{position:absolute;left:8px;right:8px;bottom:58px;background:#fff;border-radius:12px;box-shadow:0 10px 28px #0006;padding:.6rem .7rem;z-index:3;font-size:.85rem;color:#1f2a1c}
.cb-vpop>strong{display:block;font-size:.85rem;margin-bottom:.1rem}
.cb-vpop .cb-vinfo{margin:.1rem 0 0}
.cb-vinfo{font-size:.85rem;margin:.4rem 0 0;color:#4a5240}
.cb-vinfo:empty{display:none}
.cb-vinfo.ok{color:#4a6741;font-weight:600}
.cb-vfiche{display:flex;gap:.35rem;margin-top:.45rem}
#cbCliente>.card{border:0;border-radius:0;box-shadow:none;border-bottom:1px solid #eef1ea;display:block!important}
#cbCliente>.card:last-child{border-bottom:0}
#cbCliente>.card>.card-header{display:block!important;padding:.55rem .9rem .1rem;border:0}
#cbCliente>.card>.card-header h3{font-size:.9rem}
.cb-vfiche select{flex:1;min-width:0}
.cb-pastille{display:inline-flex;align-items:center;gap:.35rem;font-size:.8rem;font-weight:600;padding:.2rem .6rem;border-radius:99px;background:#e4ebe0;color:#3b5234}
.cb-pastille.rec{background:#fae8dc;color:#8a4830}
.cb-pastille.rec::before{content:"";width:8px;height:8px;border-radius:50%;background:currentColor;animation:cbPulse 1.6s infinite}
/* synthèse d'ouverture */
.cb-prec #cbSynthese{background:#f4f7f2;border-radius:10px;padding:.55rem .7rem;margin-bottom:.6rem}
.cb-prec #cbSynthese ul{margin:0;padding-left:1.1rem}
.cb-prec #cbSynthese small{display:block;color:#6b7280;margin-top:.3rem}
/* moments clés */
.cb-note.cle{background:#fdf5f0;box-shadow:inset 3px 0 0 #c4704b}
.cb-note .cb-acts button.etoile{color:#c4704b}
/* Écran large (classe posée par le script) : toute la séance sur une hauteur d'écran,
   seules les colonnes défilent à l'intérieur */
body.cb-large .main-content{min-height:0}
.cb-large .cb-app{height:calc(100dvh - var(--cb-haut,0px));display:flex;flex-direction:column;overflow:hidden}
.cb-large .cb-page-header{padding:.55rem 1rem .45rem;gap:.6rem;flex-wrap:nowrap}
.cb-large .cb-ident{min-width:0}
.cb-large .cb-page-header h1{font-size:1.4rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cb-large .cb-page-header .subtitle{margin:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.cb-large .cb-actions{flex-wrap:nowrap!important;flex:none}
.cb-large .cb-actions .btn{padding:.4rem .8rem;font-size:.85rem;white-space:nowrap}
.cb-large .cb-ident{flex:1 1 auto;min-width:0;contain:inline-size}.cb-large .cb-deroule{flex:1 1 auto;min-width:0}
@media (max-width:1320px){.cb-large .cb-quota{display:none}.cb-large .cb-actions .btn{padding:.4rem .6rem;font-size:.82rem}}
.cb-large .cb-corps{flex:1;min-height:0;display:flex;flex-direction:column;padding:0 1rem .75rem}
.cb-large .cb-barre{flex-wrap:nowrap;gap:1rem;margin:0 0 .6rem;padding:.35rem 0 .45rem;border-bottom:1px solid #e4ebe0}
.cb-large .cb-deroule{flex:1 1 auto;flex-wrap:nowrap;min-width:0}
.cb-large .cb-phases{min-width:0}
.cb-large .cb-phases button{font-size:.8rem;min-height:32px;gap:3px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
.cb-large .cb-phases button i{height:6px;margin-bottom:3px}
.cb-large .cb-chrono{font-size:.82rem}
.cb-large .cb-modes{flex:none;border-radius:9px}
.cb-large .cb-modes button{min-height:32px;padding:.25rem .7rem;font-size:.82rem}
.cb-large .cb-accord{font-size:.85rem}
.cb-large .cb-accord input{width:18px;height:18px;margin:0}
.cb-large .cb-aide-pop{left:auto;right:0}
.cb-large .cb-statut{margin-left:0;font-size:.8rem}
.cb-large .cb-zone{flex:1;min-height:0}
.cb-large .cb-onglets{display:none}
.cb-large .cb-grid{height:100%;align-items:stretch;gap:.75rem;grid-template-columns:minmax(230px,290px) minmax(0,1.25fr) minmax(320px,1fr);grid-template-areas:"gauche notes droite"}
.cb-large .cb-grid.visio{grid-template-columns:minmax(290px,370px) minmax(0,1.1fr) minmax(320px,1fr)}
.cb-large .cb-gauche,.cb-large .cb-side{position:static;min-height:0;gap:.75rem;overflow-y:auto;overscroll-behavior:contain}
.cb-large .cb-notes-card{min-height:0;height:100%}
.cb-large .cb-notes-card .card-header{padding:.55rem .9rem}
.cb-large .cb-fil{max-height:none;min-height:0;padding:.75rem}
.cb-large .cb-composer{padding:.55rem .8rem}
.cb-large .cb-chip{min-height:30px;padding:.2rem .7rem;font-size:.82rem}
.cb-large .cb-saisie textarea,.cb-large .cb-saisie .btn{min-height:42px}
.cb-large .cb-zone .card-header{padding:.55rem .9rem}
.cb-large .cb-zone .card-header h3{font-size:.95rem}
.cb-large .cb-zone .card-body{padding:.7rem .9rem}
.cb-large .cb-zone .card{flex:none}
.cb-large .cb-tabs{display:flex;flex-direction:column;flex:1 1 0;min-height:170px;background:#fff;border:1px solid var(--cream-300,#ebe3d5);border-radius:var(--radius-lg,16px);box-shadow:var(--shadow-sm);overflow:hidden}
.cb-large .cb-tablist{display:flex;border-bottom:1px solid #e4ebe0;padding:0 .4rem;flex:none;overflow-x:auto}
.cb-tablist button{border:0;background:none;padding:.6rem .55rem .5rem;font-size:.82rem;font-weight:500;color:#6b7280;cursor:pointer;border-bottom:2px solid transparent;white-space:nowrap;min-height:40px}
.cb-tablist button[aria-selected=true]{color:#2f4129;font-weight:600;border-bottom-color:#c4704b}
.cb-tablist button:focus-visible{outline:2px solid #c4704b;outline-offset:-2px}
.cb-tablist b{display:inline-block;background:#c45b4b;color:#fff;border-radius:999px;font-size:.8rem;padding:0 .4rem;margin-left:.3rem;line-height:1.5}
.cb-large .cb-tabs>.card{border:0;border-radius:0;box-shadow:none;flex:1 1 auto;min-height:0;overflow-y:auto}
.cb-large .cb-tabs>.card:not(.actif){display:none}
.cb-large .cb-tabs>.card>.card-header{display:none}
.cb-large #cbReperesCard{flex:0 1 auto;min-height:0;display:flex;flex-direction:column}
.cb-large #cbReperesCard .card-body{overflow-y:auto;min-height:0}
.cb-large .cb-tabs>#cbReperesCard .card-body{overflow:visible}
.cb-large .cb-reperes{grid-template-columns:1fr 1fr;gap:.25rem}
.cb-large .cb-reperes label{font-size:.8rem;padding:.2rem .35rem;min-height:30px;gap:.3rem;border:1px solid #e4ebe0;line-height:1.2;overflow-wrap:anywhere;min-width:0}
.cb-large .cb-reperes label.coche{border-color:#c9d7c1}
.cb-large .cb-reperes input{width:15px;height:15px}
.cb-large .cb-reperes small{font-size:.8rem}
.cb-large .cb-reperes-aide{display:none}
.cb-large .cb-oublis{flex:none;padding:.5rem .7rem;font-size:.82rem}
.cb-large .cb-oublis strong{display:inline;margin-right:.3rem}
.cb-large .cb-visio .card-body{padding:.6rem}
.cb-large .cb-ecran{aspect-ratio:16/11}
/* En visio sur grand écran : carte vidéo compacte, onglets jamais écrasés (la colonne défile) */
.cb-large .cb-visio .card-header{padding:.45rem .8rem}
.cb-large .cb-visio .cb-ecran{aspect-ratio:16/10}
.cb-large .cb-vinfo{font-size:.8rem;margin-top:.3rem}
.cb-large .cb-grid.visio .cb-gauche>.cb-tabs{display:none}
.cb-large .cb-grid.visio #cbReperesCard{flex:1 1 auto;min-height:150px}
/* Vue simple (par défaut) : notes au centre, fiches à droite ; le reste dans « Plus d'outils » */
.cb-outils{white-space:nowrap}
.cb-mode-expl{margin:-.4rem 0 .8rem;font-size:.9rem;color:#4b5563;line-height:1.45}
.cb-mode-expl strong{color:#2d5a3d}
/* grand écran : ces explications passent en infobulle sur les boutons de mode et d'étape */
.cb-large .cb-mode-expl,.cb-large .cb-etape{display:none!important}
.cb-note .cb-acts button{display:inline-flex;flex-direction:column;align-items:center;justify-content:center;line-height:1.05;padding:.2rem .3rem}
.cb-note .cb-acts button small{font-size:.75rem;margin-top:2px;color:#6b7280}
/* Colonnes réduites (placé en dernier pour l'emporter) */
@container cb (max-width:900px){.cb-grid,.cb-grid.visio{grid-template-columns:minmax(0,1fr) 300px;grid-template-areas:"notes droite" "notes gauche"}}
.cb-onglets{display:none}
/* Téléphone : une seule colonne, dans l'ordre d'usage pendant la séance */
body.cb-simple .cb-grid:not(.visio){grid-template-columns:minmax(0,1.25fr) minmax(320px,1fr)!important;grid-template-areas:"notes droite"!important}
body.cb-simple .cb-grid:not(.visio) .cb-gauche{display:none!important}
body.cb-simple .cb-grid.visio .cb-gauche>:not(#cbVisio){display:none!important}
body.cb-simple .cb-onglets a[href="#cbReperesCard"],body.cb-simple .cb-onglets a[href="#cbCtxCard"]{display:none}
@container cb (max-width:640px){
  body.cb-simple .cb-grid:not(.visio){grid-template-columns:minmax(0,1fr)!important;grid-template-areas:none!important}
  .cb-grid,.cb-grid.visio{grid-template-columns:minmax(0,1fr);grid-template-areas:none;gap:.8rem}
  .cb-gauche,.cb-side{display:contents}.cb-notes-card{grid-area:auto;order:0}
  #cbAlertesCard{order:-3}#cbVisio{order:-2}#cbOublis{order:-1}
  #cbReperesCard{order:1}#cbIaCard{order:2}#cbFichesCard{order:3}#cbCtxCard{order:4}.cb-prec{order:5}.cb-gauche>.cb-q{order:6}
  .cb-onglets{display:flex;position:sticky;top:0;z-index:20;gap:.3rem;margin:0 -.25rem .7rem;padding:.4rem .25rem;background:var(--cream-100,#faf8f3);overflow-x:auto}
  .cb-onglets a{flex:1 0 auto;text-align:center;font-size:.85rem;font-weight:600;padding:.45rem .7rem;border-radius:999px;border:1px solid #cfd8cc;background:#fff;color:inherit;text-decoration:none}
  .cb-zone .card{scroll-margin-top:3.4rem}
  .cb-fil{min-height:120px;max-height:45vh;padding:.75rem}
  .cb-vide{font-size:.88rem}
  .cb-composer{padding:.6rem .7rem}
  .cb-saisie textarea{font-size:16px}
  .cb-reperes{grid-template-columns:1fr 1fr}
  .cb-reperes label{font-size:.85rem;padding:.3rem .4rem;min-height:36px}
  .cb-reperes-aide{display:none}
  .cb-ecran{aspect-ratio:4/3}
}
@media(max-width:640px){
  .cb-page-header{gap:.6rem}
  .cb-page-header h1{font-size:1.5rem}
  .cb-actions{width:100%}
  .cb-actions .btn{flex:1 1 auto;padding:.5rem .7rem;font-size:.85rem}
  .cb-barre{gap:.6rem;margin-bottom:.7rem}
  .cb-modes{width:100%}.cb-modes button{flex:1;padding-left:.4rem;padding-right:.4rem}
  .cb-accord{font-size:.85rem}
  .cb-statut{margin-left:0}
  .cb-motif{display:block;max-width:100%;margin:.3rem 0 0;width:fit-content}
  .cb-accord-zone{flex-wrap:wrap}.cb-aide[open]{flex:1 1 100%}
  .cb-aide-pop{position:static;width:auto;margin-top:.4rem}
  .cb-phases{min-width:0;flex:1 1 100%}
  .cb-phases button{font-size:.8rem;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;display:block}
  .cb-phases button i{margin-bottom:5px}
  .cb-chrono{font-size:.82rem}
}
</style>

<div class="cb-app">
<div class="page-header cb-page-header">
    <div class="cb-ident">
        <h1><?= e($consultation['client_prenom'] . ' ' . $consultation['client_nom']) ?></h1>
        <p class="subtitle"><?= in_array($consultation['statut'], ['phv', 'terminee'], true) ? 'Séance terminée' : ($consultation['date_consultation'] > date('Y-m-d') ? 'Séance à venir' : (isset(consultBetaAVenir($db, (int)$userId)[(int)$consultId]) ? 'Séance pas commencée' : 'Séance en cours')) ?><?= $age !== null ? ' · ' . $age . ' ans' : '' ?> · <?= e(date('d/m/Y', strtotime($consultation['date_consultation']))) ?><?php if (!empty($consultation['motif'])): ?> <span class="cb-motif" title="<?= e($consultation['motif']) ?>"><?= e($consultation['motif']) ?></span><?php endif; ?> <span class="cb-statut" id="cbStatut"><?= $seance['existe'] ? '✓ Enregistré' : 'Prêt' ?></span></p>
    </div>
    <div class="d-flex gap-1 cb-actions" style="flex-wrap:wrap">
        <button type="button" class="btn btn-secondary cb-outils" id="cbOutils" aria-pressed="false">Plus d'outils</button>
        <button type="button" class="btn btn-secondary" id="cbFocus">Plein écran</button>
        <?php if ($visioDispo): ?><button type="button" class="btn btn-secondary" id="cbVisioBtn" title="Démarrer l'appel vidéo avec le client">📹 Appel vidéo</button><?php endif; ?>
        <?php if ($iaBrouillon): ?>
            <button type="button" class="btn btn-secondary" id="cbFinirIa" title="Brouillon du PHV rédigé par l'IA, à relire et valider">✨ Brouillon IA du PHV</button>
            <?php if ($iaSolde): $prixS = iaPrixAction('seance'); $dispo = (int)$iaSolde['disponibles']; ?>
            <?php if ($iaSeanceComptee): ?>
            <span class="cb-quota" title="Cette séance est déjà comptée ce mois-ci : l'IA y reste disponible sans nouveau crédit.">Séance comptée · <?= $dispo ?> crédits</span>
            <?php elseif ($dispo < $prixS): ?>
            <a class="cb-quota fini" href="<?= url('abonnement') ?>#ia-credits" target="_blank" rel="noopener" title="Il faut <?= $prixS ?> crédits pour utiliser l'IA dans cette séance. Cliquez pour ajouter des crédits (nouvel onglet : vos notes restent ici).">Crédits insuffisants · Ajouter</a>
            <?php else: ?>
            <span class="cb-quota<?= $dispo < 3 * $prixS ? ' bas' : '' ?>" title="La première utilisation de l'IA dans cette séance coûte <?= $prixS ?> crédits ; ensuite, l'IA y reste disponible sans nouveau crédit. Les crédits de la formule repartent le 1er du mois."><?= $prixS ?> crédits · reste <?= $dispo ?></span>
            <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
        <a class="btn btn-secondary" href="<?= url('facture-new', ['consultation_id' => $consultId]) ?>" target="_blank" rel="noopener" title="Facturer cette séance (nouvel onglet)">Facturer</a>
        <button type="button" class="btn btn-terra" id="cbFinir">Rédiger le PHV →</button>
    </div>
</div>

<div class="page-body animate-in cb-corps">
    <div class="cb-barre">
        <div class="cb-deroule">
            <div class="cb-phases" id="cbPhases" role="group" aria-label="Déroulé de la séance"></div>
            <span class="cb-chrono" id="cbChrono" title="Temps écoulé depuis le début de la séance (temps passé dans l'étape en cours)"></span>
        </div>
        <div class="cb-modes" role="radiogroup" aria-label="Mode de prise de notes" id="cbModes"<?= $sansIa ? ' hidden' : '' ?>>
            <?php foreach ($modes as $k => [$label]): ?>
                <button type="button" role="radio" data-mode="<?= $k ?>"><?= e($label) ?></button>
            <?php endforeach; ?>
        </div>
        <div class="cb-accord-zone" id="cbAccordBox">
            <label class="cb-accord">
                <input type="checkbox" id="cbAccord">
                <span>Accord du client<small id="cbAccordDate"></small></span>
            </label>
            <details class="cb-aide" id="cbAide">
                <summary title="Texte de l'accord à lire au client" aria-label="Texte de l'accord à lire au client">i</summary>
                <div class="cb-aide-pop">
                    <p id="cbAccordTxt"></p>
                    <div class="cb-info" id="cbInfoTranscription" hidden>
                        Touchez « 🎙 Transcrire » au-dessus des notes : le texte s'ajoute au fil pendant que vous parlez, et vous pouvez toujours taper vos propres notes à côté.
                        <?= $voxDispo ? "La voix est transcrite par Mistral, société française : l'audio lui est envoyé pour être converti, puis il n'est pas conservé. Seul le texte est enregistré." : "La reconnaissance vocale est faite par le navigateur (Apple sous Safari, Google sous Chrome) : l'audio part chez eux pour être converti, rien n'est enregistré sur notre serveur à part le texte." ?>
                        <strong id="cbSansAccord" hidden>Sans l'accord du client, ne transcrivez pas la séance.</strong>
                    </div>
                </div>
            </details>
        </div>
    </div>
    <p class="cb-mode-expl" id="cbModeExpl"<?= $sansIa ? ' hidden' : '' ?>></p>
    <p class="cb-etape" id="cbEtape" hidden></p>

    <div class="cb-zone">
        <nav class="cb-onglets" aria-label="Aller à"><a href="#cbNotesCard">Notes</a><a href="#cbReperesCard">Repères</a><a href="#cbFichesCard">Fiches</a><a href="#cbCtxCard">Client</a></nav>
        <div class="cb-grid">
        <aside class="cb-gauche">
            <?php if ($visioDispo): ?>
            <div class="card cb-visio" id="cbVisio" hidden><div class="card-header"><h3>Appel vidéo</h3><span class="cb-pastille" id="vPastille"<?= isset($modes['transcription']) ? '' : ' hidden' ?>>Pas de transcription</span></div>
                <div class="card-body">
                    <div id="vAttente">
                        <p class="cb-vinfo" id="vStatut">Envoyez ce lien au client : il teste sa caméra, donne ses accords et attend dans la salle d'attente.</p>
                        <div class="cb-q"><div id="vLien"></div></div>
                        <button type="button" class="btn btn-primary" id="vAdmettre" hidden style="margin-top:.5rem;width:100%">Faire entrer le client</button>
                    </div>
                    <div class="alert alert-warning" id="vAilleurs" role="status" hidden style="display:block"><span id="vAilleursTxt">Cet appel est ouvert dans un autre onglet ou sur un autre appareil.</span>
                        <button type="button" class="btn btn-primary btn-sm" id="vReprendre" style="margin-top:.5rem">Reprendre l'appel ici</button></div>
                    <div class="cb-ecran"><video id="vDistant" autoplay playsinline></video><video id="vLocal" autoplay playsinline muted></video>
                        <span class="cb-vtag">Client</span><div class="cb-cap" id="vCap" hidden></div><div class="cb-co" id="vCo">En attente du client</div>
                        <div class="cb-vpop" id="vFichePop" hidden><strong>Montrer une fiche au client</strong>
                            <div class="cb-vfiche"><select id="vFicheSel" class="form-control" aria-label="Fiche à montrer"><option value="">Montrer une fiche…</option></select>
                            <button type="button" class="btn btn-primary btn-sm" id="vFicheBtn">Montrer</button></div></div>
                        <?php if ($payActif): ?>
                        <div class="cb-vpop cb-vpaie" id="vPaie" hidden><strong>Demander un règlement</strong>
                            <p class="cb-vinfo" id="vPaieEtat"><?php $payIci = paySeanceReglee($db, (int)$userId, (int)$consultId); ?><?= $payIci ? 'Séance déjà réglée : ' . e(payEuros($payIci)) . '.' : 'Règlement : le client peut payer dans la salle d\'attente.' ?></p>
                            <div class="cb-vfiche">
                                <?php if ($payPrestations): ?>
                                    <select id="vPaieSel" class="form-control" aria-label="Prestation à régler">
                                        <?php foreach ($payPrestations as $pr): ?><option value="<?= (int)$pr['id'] ?>"<?= $pr['nom'] === $consultation['motif'] ? ' selected' : '' ?>><?= e($pr['nom']) ?> — <?= e(payEuros((int)round((float)$pr['tarif'] * 100))) ?></option><?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <input type="number" id="vPaieMontant" class="form-control" min="1" step="0.01" placeholder="Montant en €" aria-label="Montant en euros">
                                <?php endif; ?>
                                <button type="button" class="btn btn-primary btn-sm" id="vPaieBtn">💳 Demander</button>
                            </div></div>
                        <?php endif; ?>
                        <div class="cb-vcmd" role="toolbar" aria-label="Commandes de l'appel">
                            <button type="button" class="cb-vb on" id="vMicro" aria-pressed="false" title="Couper le micro"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg><span class="cb-vlib">Micro</span></button>
                            <button type="button" class="cb-vb on" id="vCam" aria-pressed="false" title="Couper la caméra"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="7" width="13" height="10" rx="2"/><path d="m16 11 5-3v8l-5-3"/></svg><span class="cb-vlib">Caméra</span></button>
                            <button type="button" class="cb-vb rec" id="vTrans" hidden title="Lancer la transcription"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 11h16M4 16h10"/></svg><span class="cb-vlib">Lancer la transcription</span></button>
                            <button type="button" class="cb-vb" id="vPause" aria-pressed="false" hidden title="Pause transcription"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5v14M15 5v14"/></svg><span class="cb-vlib">Pause transcription</span></button>
                            <button type="button" class="cb-vb" id="vFicheOuvrir" aria-expanded="false" aria-controls="vFichePop" title="Montrer une fiche"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4M9 12h6M9 16h6"/></svg><span class="cb-vlib">Montrer une fiche</span></button>
                            <?php if ($payActif): ?><button type="button" class="cb-vb" id="vPaieOuvrir" aria-expanded="false" aria-controls="vPaie" title="Demander un règlement"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17 6.5A7 7 0 1 0 17 17.5M4 10h9M4 14h9"/></svg><span class="cb-vlib">Règlement</span></button><?php endif; ?>
                            <button type="button" class="cb-vb fin" id="vFin" title="Terminer l'appel"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 14c5-5 13-5 18 0l-2 3-4-1v-3a10 10 0 0 0-6 0v3l-4 1z"/></svg><span class="cb-vlib">Terminer</span></button>
                        </div></div>
                    <p class="cb-vinfo" id="vInfo" aria-live="polite"></p>
                    <?php if (isAdmin()): ?>
                    <p class="cb-vinfo" style="font-size:.8rem"><?php if ($voxDispo): ?><a href="<?= e(url('transcription-voxtral')) ?>" target="_blank" rel="noopener">Tester Voxtral</a><?php else: ?><a href="<?= e(url('transcription-test')) ?>" target="_blank" rel="noopener">Tester la transcription sur cet appareil</a><?php endif; ?> · <a href="<?= e(url('consultation-beta', ['id' => $consultId, 'debug' => 1])) ?>">Mode diagnostic</a></p>
                    <?php endif; ?>
                </div></div>
            <?php endif; ?>
            <div class="cb-tabs" data-tabs="gauche">
            <div class="card" id="cbCtxCard" data-onglet="Fiche"><div class="card-header"><h3>Repères client</h3></div>
                <div class="card-body"><dl class="cb-ctx" style="margin:0">
                    <dt>Motif</dt><dd><?= e($consultation['motif'] ?: '—') ?></dd>
                    <?php if (!empty($consultation['client_profession'])): ?><dt>Profession</dt><dd><?= e($consultation['client_profession']) ?></dd><?php endif; ?>
                    <dt>Traitements (fiche client)</dt><dd><?= e(($consultation['client_traitements'] ?? '') ?: '—') ?></dd>
                    <dt>Antécédents (fiche client)</dt><dd><?= e(($consultation['client_antecedents'] ?? '') ?: '—') ?></dd>
                    <?php if (($consultation['client_allergies'] ?? '') !== '' && $consultation['client_allergies'] !== null): ?><dt>Allergies</dt><dd><?= e($consultation['client_allergies']) ?></dd><?php endif; ?>
                    <?php $situation = array_keys(array_filter(['Grossesse' => !empty($consultation['client_grossesse']), 'Allaitement' => !empty($consultation['client_allaitement'])]));
                    if ($situation): ?><dt>Situation</dt><dd><strong><?= e(implode(', ', $situation)) ?></strong></dd><?php endif; ?>
                </dl>
                <?php if ($consultation['client_reprise']): ?>
                <div class="cb-reprise"><strong>Noté aux séances précédentes, absent de sa fiche</strong>
                    <ul><?php foreach (array_slice($consultation['client_reprise'], 0, 6) as $rp): ?><li><?= e($rp['texte']) ?> <small>(<?= e(date('d/m/Y', strtotime($rp['date']))) ?>)</small></li><?php endforeach; ?></ul>
                    <button type="button" class="btn btn-secondary btn-sm" id="cbReprise">Ajouter à sa fiche</button>
                    <p class="text-sm text-muted" style="margin:.4rem 0 0" role="status">Déjà pris en compte dans les alertes.</p></div>
                <?php endif; ?>
                </div></div>
            <?php if ($questionnaires !== null): ?>
            <div class="card cb-q" id="cbQuestCard" data-onglet="Questionnaire"><div class="card-header"><h3>Questionnaires du client</h3></div>
                <div class="card-body" id="cbQuest"></div></div>
            <?php endif; ?>
            <?php if ($precedente): $p = $precedente; ?>
            <div class="card cb-prec" id="cbPrecCard" data-onglet="Séance du <?= e(date('d/m', strtotime($p['date']))) ?>"><div class="card-header"><h3>Depuis la séance du <?= e(date('d/m', strtotime($p['date']))) ?></h3></div>
                <div class="card-body cb-ctx">
                    <div id="cbSynthese" hidden></div>
                    <dl style="margin:0">
                        <dt>Motif</dt><dd><?= e($p['motif'] ?: '—') ?></dd>
                        <?php if ($p['objectifs']): ?><dt>Objectifs fixés</dt><dd><?= e(implode("\n", $p['objectifs'])) ?></dd><?php endif; ?>
                        <?php if ($p['conseils']): ?><dt>Conseils donnés</dt><dd><?= e(implode("\n", $p['conseils'])) ?></dd><?php endif; ?>
                        <?php if ($p['cles']): ?><dt>Moments clés</dt><dd><?= e(implode("\n", $p['cles'])) ?></dd><?php endif; ?>
                        <?php foreach ($p['suivis'] as $q): $rq = $q['reponses']; ?>
                            <dt>Suivi J+<?= (int)$q['jour'] ?></dt><dd><?= e(implode(' · ', array_filter(array_map(fn($k, $l) => !empty($rq[$k]) ? $l[1] . ' ' . $rq[$k] . '/10' : '', array_keys(questEchelles()), questEchelles())))) ?><?= !empty($rq['conseils']) ? "\nConseils suivis : " . e(mb_strtolower(questSuivi()[$rq['conseils']] ?? '')) : '' ?><?= !empty($rq['commentaire']) ? "\n« " . e($rq['commentaire']) . ' »' : '' ?></dd>
                        <?php endforeach; ?>
                    </dl>
                    <?php if ($iaDispo): ?><button type="button" class="btn btn-secondary btn-sm" id="cbSyntheseBtn" style="margin-top:.6rem">✨ Synthèse en 5 lignes</button><?php endif; ?>
                </div></div>
            <?php endif; ?>
            </div>
            <div class="card" id="cbReperesCard" data-onglet="Repères"><div class="card-header"><h3>Repères de l'anamnèse <span class="cb-avancement" id="cbReperesNb"></span></h3></div>
                <div class="card-body"><div class="cb-jauge" aria-hidden="true"><i id="cbJauge"></i></div><ul class="cb-reperes" id="cbReperes"></ul>
                    <p class="text-sm text-muted cb-reperes-aide" style="margin:.6rem 0 0">Cochés d'après vos notes tapées ; à l'oral, ils sont seulement signalés « entendu ? ». Touchez un repère pour le cocher ou le décocher.</p></div></div>

        </aside>

        <div class="card cb-notes-card" id="cbNotesCard">
            <div class="card-header"><h3>Notes de séance <span class="cb-avancement" id="cbNb"></span></h3>
                <span class="d-flex gap-1"><?php if ($iaDispo): ?><button type="button" class="btn btn-secondary btn-sm" id="cbRelire" hidden title="L'IA relit la transcription et propose de corriger les mots mal reconnus">✨ Relire</button><?php endif; ?>
                <button type="button" class="btn btn-secondary btn-sm cb-micro" id="cbMicro" hidden>🎙 Transcrire</button></span></div>
            <div class="cb-fil" id="cbFil" aria-live="polite"></div>
            <div class="cb-direct" id="cbDirect" hidden></div>
            <p class="cb-micro-info" id="cbMicroInfo" hidden></p>
            <div class="cb-corr" id="cbCorr" hidden aria-live="polite"></div>
            <div class="cb-composer">
                <div class="cb-chips" id="cbChips"></div>
                <div class="cb-saisie">
                    <textarea id="cbSaisie" class="form-control" rows="1" placeholder="Note rapide… (Entrée pour ajouter)" title="Maj+Entrée pour aller à la ligne" autocomplete="off" maxlength="4000"></textarea>
                    <button type="button" class="btn btn-primary" id="cbAjouter">Ajouter</button>
                </div>
            </div>
        </div>

        <aside class="cb-side">
            <div class="cb-oublis" id="cbOublis" hidden></div>
            <div class="cb-tabs" data-tabs="droite">
            <div class="card" id="cbAlertesCard" data-onglet="Alertes" hidden><div class="card-header"><h3>Alertes de sécurité</h3></div>
                <div class="card-body" id="cbAlertes"></div></div>

            <?php if ($iaDispo): ?>
            <div class="card" id="cbIaCard" data-onglet="Questions IA"><div class="card-header"><h3>Questions à poser <span class="cb-beta" style="background:#efe9fb;color:#5b3c9b">IA</span></h3></div>
                <div class="card-body">
                    <div id="cbQuestions"><p class="text-sm text-muted" style="margin:0">L'IA propose 2 ou 3 questions d'après vos notes et les repères pas encore abordés.</p></div>
                    <button type="button" class="btn btn-secondary btn-sm" id="cbQuestionsBtn" style="margin-top:.6rem">Suggérer des questions</button>
                    <p class="text-sm text-muted" id="cbIaRaison" style="margin:.5rem 0 0" hidden></p>
                </div></div>
            <?php endif; ?>

            <div class="card" id="cbFichesCard" data-onglet="Fiches"><div class="card-header"><h3>Fiches suggérées</h3></div>
                <div class="card-body">
                    <div id="cbFiches"></div>
                    <div class="cb-fautre">
                        <label for="cbFicheQ" class="cb-fautre-lib">Une autre fiche ?</label>
                        <input type="search" id="cbFicheQ" class="form-control" placeholder="Tapez un mot : migraine, sommeil, ballonnements…" autocomplete="off">
                        <div id="cbFicheRes" aria-live="polite"></div>
                        <button type="button" class="cb-fparcourir" id="cbFicheTout">Parcourir toutes les fiches</button>
                    </div>
                    <dialog id="cbFicheDlg" class="cb-fdlg" aria-labelledby="cbFicheDlgT">
                        <div class="cb-fdlg-tete">
                            <h2 id="cbFicheDlgT">Choisir des fiches</h2>
                            <button type="button" class="cb-fdlg-x" data-fermer aria-label="Fermer">✕</button>
                        </div>
                        <input type="search" id="cbFdQ" class="form-control" placeholder="Symptôme, organe, mot du client : « dors mal », « ventre gonflé »…" autocomplete="off" aria-label="Chercher une fiche">
                        <div class="cb-fdlg-chips" id="cbFdSys" role="group" aria-label="Filtrer par système"></div>
                        <p class="cb-fdlg-nb" id="cbFdNb" aria-live="polite"></p>
                        <div class="cb-fdlg-liste" id="cbFdListe"></div>
                        <div class="cb-fdlg-pied"><button type="button" class="btn btn-primary" data-fermer>Terminé</button></div>
                    </dialog>
                </div></div>
                <?php $mmConsultId = $consultId; $mmInsertion = false; $mmVerifier = false; $mmRetenir = true; include __DIR__ . '/partials/matiere-medicale.php'; ?>
            <div class="card" id="cbClienteCard" data-onglet="Client" hidden><div class="card-header"><h3>Client</h3></div><div class="cb-cliente" id="cbCliente"></div></div>
            </div>

        </aside>
    </div></div>
</div>
</div>

<?php if ($visioDispo): ?>
<dialog id="cbVisioQuitter" class="cb-vq" aria-labelledby="cbVqT">
    <h3 id="cbVqT">Vous êtes encore en visio</h3>
    <p>Raccrochez avant de quitter cette page : sinon l'appel se coupe d'un coup pour le client, sans qu'il sache pourquoi.</p>
    <div class="cb-vq-act">
        <button type="button" class="btn btn-secondary" data-rester>Rester dans l'appel</button>
        <button type="button" class="btn btn-terra" data-raccrocher>Raccrocher et continuer</button>
    </div>
</dialog>
<?php endif; ?>
<form method="POST" action="<?= url('consultation-beta', ['id' => $consultId]) ?>" id="cbFinForm" hidden>
    <input type="hidden" name="action" value="consultation-beta-finish">
    <input type="hidden" name="consultation_id" value="<?= $consultId ?>">
    <input type="hidden" name="ia" id="cbFinIa" value="0">
</form>
<div id="cbAttente" style="position:fixed;inset:0;background:rgba(255,255,255,.85);z-index:500;display:none;align-items:center;justify-content:center;text-align:center;padding:2rem">
    <div><div style="font-size:2rem">✨</div><p style="font-size:1.1rem;font-weight:600;margin:.5rem 0">L'IA rédige le brouillon du PHV…</p>
    <p class="text-muted">Cela prend en général moins d'une minute. Ne fermez pas la page.</p></div>
</div>

<script src="<?= APP_URL ?>/assets/js/trans-debug.js?v=<?= @filemtime(__DIR__ . '/../assets/js/trans-debug.js') ?: time() ?>"></script>
<?php if ($voxDispo): ?><script src="<?= APP_URL ?>/assets/js/voxtral-capture.js?v=<?= @filemtime(__DIR__ . '/../assets/js/voxtral-capture.js') ?: time() ?>"></script><?php endif; ?>
<script src="<?= APP_URL ?>/assets/js/visio-lien.js?v=<?= @filemtime(__DIR__ . '/../assets/js/visio-lien.js') ?: time() ?>"></script>
<script>
(function(){
const CID=<?= $consultId ?>;
const PHV_URL=<?= json_encode(url('phv-beta', ['id' => $consultId]), $jsonOpts) ?>;
const VOX=<?= $voxDispo ? 'true' : 'false' ?>, TRANS_API=<?= json_encode(url('transcription-api'), $jsonOpts) ?>;
let voxCaps={}, voxMicroFlux=null, voxFile=[], voxEnvois=0, voxEchecs=0, vDistantFlux=null;
const API=<?= json_encode(url('consultation-beta-api'), $jsonOpts) ?>;
const CLE='phv-cb-'+<?= (int)$userId ?>+'-'+CID;
const MODES=<?= json_encode($modes, $jsonOpts) ?>;
const MODE_EXPL={
  transcription:"<strong>Transcription :</strong> l'appli écrit ce qui se dit pendant la séance (bouton « 🎙 Transcrire » au-dessus des notes). Cochez d'abord l'accord du client.",
  notes:"<strong>Notes rapides :</strong> vous tapez vos notes pendant l'échange ; l'IA vous aide ensuite à préparer le PHV. Cochez l'accord du client.",
  sans_ia:"<strong>Sans IA :</strong> vous tapez vos notes, rien n'est envoyé à l'IA. Vous rédigez le PHV vous-même."
};
const PHASES=<?= json_encode($phases, $jsonOpts) ?>;
const REPERES=<?= json_encode($reperesJs, $jsonOpts) ?>;
const ALERTES=<?= json_encode($alertesJs, $jsonOpts) ?>;
const INTERACTIONS=<?= json_encode($interactionsJs, $jsonOpts) ?>;
const QUEST_DISPO=<?= $questionnaires !== null ? 'true' : 'false' ?>;
let QUEST=<?= json_encode($questionnaires, $jsonOpts) ?>;
const QECH=<?= json_encode(array_map(fn($x) => $x[1], questEchelles()), $jsonOpts) ?>;
const QTXT=<?= json_encode(array_map(fn($x) => $x, questTextes('avant')) + ['commentaire' => questTextes('suivi')['commentaire']], $jsonOpts) ?>;
const QCONSEILS=<?= json_encode(questSuivi(), $jsonOpts) ?>;
const CLIENT={prenom:<?= json_encode((string)$consultation['client_prenom'], $jsonOpts) ?>,email:<?= json_encode((string)($coord['email'] ?? ''), $jsonOpts) ?>,tel:<?= json_encode(preg_replace('/[^0-9+]/', '', (string)($coord['telephone'] ?? '')), $jsonOpts) ?>};
const URL_INTERACTIONS=<?= json_encode(url('interactions'), $jsonOpts) ?>;
const CONTEXTE=<?= json_encode($contexte, $jsonOpts) ?>;
const REPONSES_QUEST=<?= json_encode(trim($texteQuest), $jsonOpts) ?>;
const MOTIF_CONNU=<?= trim((string)$consultation['motif']) !== '' ? 'true' : 'false' ?>;
const IA=<?= $iaDispo ? 'true' : 'false' ?>, IA_BROUILLON=<?= $iaBrouillon ? 'true' : 'false' ?>, SANS_IA=<?= $sansIa ? 'true' : 'false' ?>, PHV_EXISTE=<?= $phvExiste ? 'true' : 'false' ?>;
const $=s=>document.querySelector(s);
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const norm=s=>String(s??'').normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
// Cité hors négation : « pas de fièvre » ne déclenche rien (même règle que consultBetaCite)
const NEGATION=/(\bpas|\bjamais|\babsence)\s+(eu\s+)?(de\s+|d['’]\s*)$|\b(aucune?|sans|ni)\s+(de\s+)?$/;
const cite=(re,t)=>{for(const m of t.matchAll(re))if(!NEGATION.test(t.slice(Math.max(0,m.index-40),m.index)))return true;return false};
const reEsc=s=>s.replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
const pad=n=>String(n).padStart(2,'0');
const maintenant=()=>{const d=new Date();return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`};
const heure=t=>String(t||'').slice(11,16);
const dateFr=t=>t?`le ${t.slice(8,10)}/${t.slice(5,7)}/${t.slice(0,4)} à ${t.slice(11,16)}`:'';
REPERES.forEach(r=>r.re=new RegExp('(^|[^a-z0-9])('+r.mots.map(m=>reEsc(m)).join('|')+')'));
ALERTES.forEach(a=>a.re=new RegExp(a.motif,'g'));
INTERACTIONS.forEach(i=>{i.reP=new RegExp(i.mp);i.reM=new RegExp(i.mm)});

/* ---- état ---- */
let state={
  mode:<?= json_encode($seance['mode']) ?>,
  consentement:<?= $seance['consentement_at'] ? 'true' : 'false' ?>,
  consentementAt:<?= json_encode($seance['consentement_at']) ?>,
  notes:<?= json_encode(array_values($seance['notes']), $jsonOpts) ?>,
  supprimees:[],
  manuels:<?= json_encode((object)$manuels, $jsonOpts) ?>,
  fiches:<?= json_encode(array_values($seance['fiches_retenues']), $jsonOpts) ?>,
  ressources:<?= json_encode(array_values($seance['ressources_retenues'] ?? []), $jsonOpts) ?>,
  phase:<?= json_encode($seance['phase']) ?>,
  debut:<?= json_encode($seance['debut_at']) ?>,
  debutPhase:null,
};
let suggestions=<?= json_encode($suggestions, $jsonOpts) ?>;
// Ce que le serveur a confirmé : seul ce qui a changé ICI est envoyé. Un onglet resté ouvert
// ne peut donc ni rétablir une note supprimée ailleurs, ni un accord retiré.
const photo=()=>({mode:state.mode,consentement:!!state.consentement,manuels:JSON.stringify(state.manuels),fiches:JSON.stringify(state.fiches),ressources:JSON.stringify(state.ressources),phase:state.phase,
  notes:Object.fromEntries(state.notes.map(n=>[n.id,JSON.stringify(n)]))});
let confirme=photo();
let theme='';          // thème choisi par un raccourci pour la prochaine note
let rev=0, revEnregistree=0, enCours=null, relance=null, depart=false;

// Une copie de secours par onglet : l'un ne peut pas effacer celle de l'autre
const CLE_ONGLET=CLE+':t'+(()=>{try{let i=sessionStorage.getItem('cb-onglet');if(!i){i=Math.random().toString(36).slice(2,10);sessionStorage.setItem('cb-onglet',i)}return i}catch(e){return 'x'}})();
const copiesReprises=[];
// Copie de secours restée sur l'appareil (enregistrement non confirmé) : on la fusionne.
try{
  const cles=[CLE];
  for(let i=0;i<localStorage.length;i++){const k=localStorage.key(i);if(k&&k.startsWith(CLE+':t'))cles.push(k)}
  cles.forEach(k=>{
    const local=JSON.parse(localStorage.getItem(k)||'null');
    if(!local||!local.pending)return;
    const parId=new Map(state.notes.map(n=>[n.id,n]));
    (local.notes||[]).forEach(n=>parId.set(n.id,n));
    (local.supprimees||[]).forEach(id=>parId.delete(id));
    state.notes=[...parId.values()].sort((a,b)=>(a.t+a.id).localeCompare(b.t+b.id));
    state.supprimees=[...new Set([...state.supprimees,...(local.supprimees||[])])];
    ['mode','consentement','consentementAt','manuels','fiches','ressources','phase','debut'].forEach(c=>{if(c in local)state[c]=local[c]});
    if(!document.querySelector('#cbModes [data-mode="'+state.mode+'"]')){state.mode=MODES.notes?'notes':'sans_ia';state.consentement=false;state.consentementAt=null}
    if(k!==CLE_ONGLET)copiesReprises.push(k);
    rev=1;
  });
}catch(e){}

/* ---- calculs ---- */
// Texte servant aux détections. Vos questions dites à l'oral n'en font jamais partie.
function texteNotes(){return norm(state.notes.filter(n=>n.qui!=='naturo').map(n=>n.texte).join('\n'))}
const texteTape=()=>norm(state.notes.filter(n=>n.source!=='voix').map(n=>n.texte).join('\n'));
const texteOral=()=>norm(state.notes.filter(n=>n.source==='voix').map(n=>n.texte).join('\n'));
function reperesEtat(){
  // Cochés tout seuls : seulement d'après les notes tapées. L'oral ne fait que signaler « entendu ? ».
  const t=texteTape(), o=texteOral(), themes=new Set(state.notes.map(n=>n.theme).filter(Boolean)), out={};
  REPERES.forEach(r=>{
    const auto=themes.has(r.cle)||r.re.test(t)||(r.cle==='motif'&&MOTIF_CONNU);
    const manuel=Object.prototype.hasOwnProperty.call(state.manuels,r.cle);
    out[r.cle]={coche:manuel?!!state.manuels[r.cle]:auto,source:manuel?'manuel':'auto',auto,entendu:!auto&&r.re.test(o)};
  });
  return out;
}

/* ---- affichage ---- */
function rendreMode(){
  document.querySelectorAll('#cbModes button').forEach(b=>{const on=b.dataset.mode===state.mode;b.classList.toggle('on',on);b.setAttribute('aria-checked',on);const d=document.createElement('div');d.innerHTML=MODE_EXPL[b.dataset.mode]||'';b.title=d.textContent});
  const txt=(MODES[state.mode]||[])[1];
  $('#cbAccordBox').hidden=!txt;
  $('#cbModeExpl').innerHTML=MODE_EXPL[state.mode]||'';
  $('#cbAccordTxt').textContent=txt||'';
  $('#cbAccord').checked=!!state.consentement;
  const dAcc=state.consentement?'Accord recueilli '+dateFr(state.consentementAt||maintenant()):'';
  $('#cbAccordDate').textContent=dAcc;$('.cb-accord').title=dAcc;
  $('#cbInfoTranscription').hidden=state.mode!=='transcription';
  $('#cbSansAccord').hidden=!!state.consentement;
  rendreMicro();
  const raison=iaRaison();
  if(IA_BROUILLON){
    $('#cbFinirIa').disabled=!!raison;
    $('#cbFinirIa').title=raison||"Brouillon du PHV rédigé par l'IA, à relire et valider";
  }
  if(IA){
    $('#cbIaRaison').hidden=!raison;$('#cbIaRaison').textContent=raison?'Indisponible : '+raison:'';
    $('#cbQuestionsBtn').disabled=!!raison;
  }
}
/* ---- transcription vocale (reconnaissance du navigateur : aucun token Claude) ---- */
const Reco=window.SpeechRecognition||window.webkitSpeechRecognition;
let recoDemarre=false, recoEchecs=0, recoErreur='', recoGarde=null;
let reco=null, ecoute=false, voixId=null, voixDebut=0, finalsVus=0, provisoire='', verrou=null, relanceMicro=null;
function rendreMicro(){
  const b=$('#cbMicro'), info=$('#cbMicroInfo'), visible=state.mode==='transcription';
  b.hidden=!visible;
  if(!visible||!state.consentement){if(ecoute)arreterMicro();}
  let msg='';
  if(visible&&!Reco&&!VOX)msg="Ce navigateur ne fait pas la reconnaissance vocale : utilisez Safari (iPad) ou Chrome, ou le micro du clavier.";
  else if(visible&&!state.consentement)msg="Cochez l'accord du client pour lancer la transcription.";
  if(msg||!info.dataset.erreur){info.hidden=!msg;info.textContent=msg}
  b.disabled=(!Reco&&!VOX)||!state.consentement;
  b.classList.toggle('on',ecoute);b.textContent=ecoute?'Arrêter':'🎙 Transcrire';
  if(typeof rendreVisioTrans==='function')rendreVisioTrans();
  $('#cbDirect').hidden=!ecoute;
  if(IA){const r=$('#cbRelire');r.hidden=!visible||!state.notes.some(n=>n.source==='voix');r.disabled=!!iaRaison()||corrEnCours}
}
function erreurMicro(msg){const i=$('#cbMicroInfo');i.hidden=false;i.textContent=msg;i.dataset.erreur='1'}
/* Qui parle ? La reconnaissance du navigateur ne distingue pas les voix : on devine
   d'après la phrase (question, « vous » / « je »), et un toucher sur l'étiquette corrige. */
let dernierQui='cliente', dernierFinal=0;
function quiParle(texte){
  const t=' '+norm(texte).replace(/['’-]/g,' ').replace(/\s+/g,' ').trim()+' ';
  const vous=/ (vous|votre|vos) /.test(t), je=/ (je|j|moi|mon|ma|mes|me|m) /.test(t);
  if(texte.includes('?'))return 'naturo';
  if(/^ (oui|non|pas|un peu|jamais|souvent|parfois|rarement|toujours|bof|ca depend|c est|ah|euh ben|ben) /.test(t))return 'cliente';
  if(/^ (est ce|qu est ce|comment|pourquoi|quand|combien|quel|quelle|quels|quelles|depuis quand|avez|etes|prenez|faites|mangez|dormez|buvez|pouvez|voulez|ressentez|aimez|et vous|et votre|alors vous|je vous|on va|d accord et) /.test(t))return 'naturo';
  if(/ \w+ez vous /.test(t))return 'naturo';            // avez-vous, dormez-vous…
  if(vous&&!je)return 'naturo';
  if(je)return 'cliente';
  return Date.now()-dernierFinal<2500?dernierQui:'cliente'; // fragment sans indice : suite de la même phrase
}
function ajouterOral(texte,quiForce){
  texte=texte.trim();if(!texte)return;
  // En visio chaque voix arrive séparément : pas besoin de deviner qui parle.
  const qui=quiForce||(visioEnSeance()?'naturo':quiParle(texte));dernierQui=qui;dernierFinal=Date.now();
  const der=state.notes[state.notes.length-1];
  if(der&&der.id===voixId&&der.qui===qui&&der.texte.length<1200&&Date.now()-voixDebut<120000){der.texte+=' '+texte}
  else{
    voixId='v'+Date.now().toString(36)+Math.random().toString(36).slice(2,6);voixDebut=Date.now();
    demarrerSeance();
    state.notes.push({id:voixId,t:maintenant(),texte:texte.charAt(0).toUpperCase()+texte.slice(1),theme:'',source:'voix',qui,phase:phaseCourante()});
  }
  rendreNotes();rendreReperes();rendreAlertes();modifie(false);
}
async function garderEcran(){try{if(ecoute&&navigator.wakeLock&&!verrou){verrou=await navigator.wakeLock.request('screen');verrou.addEventListener('release',()=>verrou=null)}}catch(e){}}
/* La reconnaissance n'a pas démarré (navigateur qui exige un toucher, micro pris, service injoignable) :
   on arrête d'insister et on dit quoi faire. */
function recoBloquee(msg){arreterMicro(true);erreurMicro(msg)}
function lancerReco(){
  recoDemarre=false;recoErreur='';
  try{reco=new Reco()}catch(e){reco=null;recoBloquee("La transcription n'a pas pu démarrer : touchez « 🎙 Transcrire ».");return}
  reco.lang='fr-FR';reco.continuous=true;reco.interimResults=true;
  reco.onstart=()=>{recoDemarre=true;recoEchecs=0;clearTimeout(recoGarde);const i=$('#cbMicroInfo');if(i.dataset.erreur){delete i.dataset.erreur;i.hidden=true}};
  finalsVus=0;provisoire='';
  reco.onresult=e=>{
    let fin='',interim='';
    for(let i=0;i<e.results.length;i++){
      const t=e.results[i][0].transcript;
      if(e.results[i].isFinal){if(i>=finalsVus){fin+=' '+t;finalsVus=i+1}}else interim+=t;
    }
    if(fin){ajouterOral(fin);visioSousTitre(fin,true)}
    else if(interim)visioSousTitre(interim,false);
    provisoire=interim;$('#cbDirect').textContent=interim?'🎙 '+interim:'🎙 J\'écoute…';
  };
  reco.onerror=e=>{
    recoErreur=e.error||'';
    if((e.error==='not-allowed'||e.error==='service-not-allowed')&&visioEnSeance()&&!recoGesteRecent()){recoBloquee("Touchez « 🎙 Transcrire » pour lancer la transcription (le navigateur demande un toucher).");return}
    if(e.error==='not-allowed'||e.error==='service-not-allowed'){erreurMicro(e.error==='service-not-allowed'?"Reconnaissance vocale désactivée sur l'appareil : sur iPad/iPhone, activez Réglages › Général › Clavier › Dictée (et Siri si besoin), puis réessayez.":"Micro refusé : autorisez le micro pour ce site (Réglages › Safari › Micro sur iPad), puis réessayez.");arreterMicro()}
    else if(e.error==='network')erreurMicro("Reconnaissance vocale indisponible (pas de connexion ?) : nouvel essai automatique…");
    else if(e.error==='audio-capture'){erreurMicro(visioEnSeance()?"Le micro est déjà pris par la visio sur cet appareil : la transcription n'y est pas possible. Utilisez Chrome ou Edge sur ordinateur.":"Aucun micro détecté.");arreterMicro(true)}
  };
  reco.onend=()=>{ // Safari et Chrome s'arrêtent seuls au bout d'un moment : on relance tant que c'est actif
    if(provisoire){ajouterOral(provisoire);provisoire=''}
    reco=null;
    if(!ecoute)return;
    if(!recoDemarre||recoErreur==='network')recoEchecs++;
    if(recoEchecs>=3){recoBloquee(recoErreur==='network'?"Reconnaissance vocale injoignable (connexion ?) : touchez « 🎙 Transcrire » pour réessayer.":"La transcription ne démarre pas sur ce navigateur : touchez « 🎙 Transcrire », ou utilisez Chrome ou Edge sur ordinateur.");return}
    clearTimeout(relanceMicro);relanceMicro=setTimeout(()=>{if(ecoute&&document.visibilityState==='visible')lancerReco()},300);
  };
  try{reco.start()}catch(e){reco=null;recoBloquee("Touchez « 🎙 Transcrire » pour lancer la transcription.");return}
  clearTimeout(recoGarde);
  recoGarde=setTimeout(()=>{if(ecoute&&reco&&!recoDemarre)recoBloquee("Touchez « 🎙 Transcrire » pour lancer la transcription (le navigateur demande un toucher).")},3000);
}
let dernierGeste=0;
document.addEventListener('pointerdown',()=>{dernierGeste=Date.now()},true);
function recoGesteRecent(){return Date.now()-dernierGeste<4000}
function demarrerMicro(){
  dbg('demarrerMicro : '+(VOX?'Voxtral':'reco '+(Reco?'ok':'ABSENTE'))+', mode '+state.mode+', accord '+(state.consentement?'oui':'non')+', pause '+visioPause);
  if(visioEnSeance()&&!visioAccord()){erreurMicro("Votre client n'a pas accepté la transcription : rien n'est transcrit pendant l'appel. Prenez vos notes à la main.");return}
  if((!Reco&&!VOX)||!state.consentement||state.mode!=='transcription'||visioPause){dbg('  → transcription non lancée','err');return}
  const i=$('#cbMicroInfo');delete i.dataset.erreur;i.hidden=true;
  if(VOX){ecoute=true;voxId=null;voxDemarrer();garderEcran();rendreMicro();return}
  ecoute=true;recoEchecs=0;voixId=null;$('#cbDirect').textContent='🎙 J\'écoute…';lancerReco();garderEcran();rendreMicro();
}
function arreterMicro(sansRelecture){
  ecoute=false;clearTimeout(relanceMicro);clearTimeout(recoGarde);
  if(VOX)voxArreter();
  if(reco){reco.onresult=reco.onerror=reco.onend=null;try{reco.stop()}catch(e){}reco=null}
  if(provisoire){const p=provisoire;provisoire='';ajouterOral(p)}
  if(verrou){verrou.release().catch(()=>{});verrou=null}
  rendreMicro();
  if(IA&&!depart&&!sansRelecture)setTimeout(()=>relireOral(false),1500); // dernière relecture de ce qui vient d'être dit
}
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'&&ecoute){garderEcran();if(!reco&&!VOX)lancerReco()}});

/* ---- transcription par le serveur (Mistral Voxtral) ----
   Deux pistes en visio (votre micro / le son reçu du client), le micro de la salle en cabinet.
   Seuls les passages parlés partent, en WAV ; le texte revient horodaté et se range dans l'ordre. */
function voxCapter(piste,flux){
  if(voxCaps[piste]){voxCaps[piste].arreter();delete voxCaps[piste]}
  try{voxCaps[piste]=new VoxCapture({piste,flux,onMorceau:(blob,debut,duree)=>voxEnvoyer({piste,blob,debut,duree})});dbg('voxtral : écoute de la piste '+piste,'ok')}
  catch(e){dbg('voxtral : piste '+piste+' impossible : '+e.message,'err');erreurMicro('Transcription impossible : '+e.message)}
  voxStatut();
}
function voxDemarrer(){
  VoxCapture.reveiller();
  if(visioEnSeance()&&vFlux){voxCapter('naturo',vFlux);if(vDistantFlux)voxCapter('cliente',vDistantFlux);return}
  navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true,autoGainControl:true}})
    .then(f=>{if(!ecoute){f.getTracks().forEach(t=>t.stop());return}voxMicroFlux=f;voxCapter('salle',f)})
    .catch(()=>{erreurMicro("Micro inaccessible : autorisez le micro pour ce site, puis réessayez.");arreterMicro(true)});
}
function voxArreter(){
  Object.values(voxCaps).forEach(c=>c.arreter());voxCaps={};   // la dernière phrase part encore
  if(voxMicroFlux){voxMicroFlux.getTracks().forEach(t=>t.stop());voxMicroFlux=null}
}
function voxStatut(){
  if(!VOX||!ecoute)return;
  const p=Object.keys(voxCaps).map(k=>({naturo:'votre voix',cliente:'le client',salle:'la salle'}[k]));
  $('#cbDirect').textContent='🎙 Transcription Mistral : '+(p.length?p.join(' + '):'démarrage…')+(voxEnvois+voxFile.length?' · '+(voxEnvois+voxFile.length)+' passage(s) en cours…':'');
}
function voxEnvoyer(m){if(voxFile.length<60)voxFile.push(m);voxPomper()}
function voxPomper(){
  while(voxEnvois<3&&voxFile.length){const m=voxFile.shift();voxEnvois++;voxPoster(m).finally(()=>{voxEnvois--;voxStatut();voxPomper()})}
  voxStatut();
}
async function voxPoster(m){
  const fd=new FormData();
  fd.append('consultation_id',CID);fd.append('piste',m.piste);fd.append('debut',String(m.debut));fd.append('audio',m.blob,'morceau.wav');
  dbg('voxtral → '+m.piste+' '+m.duree.toFixed(1)+' s');
  try{
    const r=await fetch(TRANS_API,{method:'POST',credentials:'same-origin',headers:{'X-Requested-With':'phv-consultation-beta'},body:fd});
    const d=await r.json().catch(()=>null);
    if(!r.ok||!d||!d.ok)throw new Error(d&&d.erreur?d.erreur:'erreur '+r.status);
    voxEchecs=0;
    dbg('voxtral ← '+m.piste+' : '+d.segments.length+' segment(s)','ok');
    d.segments.forEach(sg=>voxAjouter(sg.texte,m.piste,m.debut+Math.round((sg.debut||0)*1000)));
  }catch(e){
    voxEchecs++;dbg('voxtral ERREUR '+e.message,'err');
    erreurMicro('Transcription : '+e.message);
    if(voxEchecs>=4&&ecoute){arreterMicro(true);erreurMicro('Transcription arrêtée après plusieurs erreurs : '+e.message)}
  }
}
const horodatage=ms=>{const d=new Date(ms);return `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`};
const motsDe=t=>new Set(norm(t).replace(/[^a-z0-9 ]/g,' ').split(/\s+/).filter(w=>w.length>2));
function ressemble(a,b){const A=motsDe(a),B=motsDe(b);if(!A.size||!B.size)return false;let c=0;A.forEach(w=>{if(B.has(w))c++});return c/Math.min(A.size,B.size)>=0.6}
/* Sans casque, votre micro capte un peu la cliente : la même phrase au même moment sur les deux pistes → on garde la sienne. */
function voxEcho(texte,qui,ts){
  const proches=state.notes.filter(n=>n.source==='voix'&&n.vox&&Math.abs(n.vox-ts)<8000&&n.qui!==qui&&ressemble(n.texte,texte));
  if(!proches.length)return false;
  if(qui==='naturo')return true;                                  // c'était l'écho du client
  proches.filter(n=>n.qui==='naturo').forEach(n=>{state.notes=state.notes.filter(x=>x!==n);state.supprimees.push(n.id)});
  return false;
}
function voxAjouter(texte,piste,ts){
  texte=String(texte||'').trim();if(!texte)return;
  const qui=piste==='salle'?quiParle(texte):piste;
  if(piste!=='salle'&&voxEcho(texte,qui,ts)){dbg('voxtral : écho ignoré');return}
  demarrerSeance();
  const t=horodatage(ts), i=state.notes.findIndex(n=>n.t>t), pos=i<0?state.notes.length:i, prec=state.notes[pos-1];
  if(prec&&prec.source==='voix'&&prec.qui===qui&&prec.vox&&ts-prec.vox<20000&&prec.texte.length<1200){prec.texte+=' '+texte;prec.vox=ts}
  else state.notes.splice(pos,0,{id:'x'+ts.toString(36)+Math.random().toString(36).slice(2,6),t,texte:texte.charAt(0).toUpperCase()+texte.slice(1),theme:'',source:'voix',qui,phase:phaseCourante(),vox:ts});
  rendreNotes();rendreReperes();rendreAlertes();modifie(false);
}

/* ---- relecture de la transcription par l'IA (mots mal reconnus : médicaments, plantes…) ---- */
let corrEnCours=false, propositions=[];
const relues={}, ignorees=new Set(), cleCorr=c=>c.id+'|'+c.avant+'|'+c.apres;
const CAT={medicament:'médicament',plante:'plante',huile_essentielle:'huile essentielle',complement:'complément',pathologie:'pathologie',terme:'terme de santé',autre:''};
async function relireOral(force){
  if(!IA||corrEnCours||iaRaison())return;
  const aRelire=state.notes.filter(n=>n.source==='voix'&&relues[n.id]!==n.texte);
  const nouveaux=aRelire.reduce((t,n)=>t+n.texte.length-(relues[n.id]||'').length,0);
  if(!aRelire.length){if(force)rendreCorrections('Rien de nouveau à relire.');return}
  if(!force&&nouveaux<80)return;
  corrEnCours=true;rendreMicro();
  const envoyes=Object.fromEntries(aRelire.map(n=>[n.id,n.texte]));
  try{
    if(!(await enregistrer()))throw new Error('notes pas encore enregistrées');
    const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-consultation-beta'},body:JSON.stringify({...charge(),action:'corrections',ids:Object.keys(envoyes)})});
    const d=await r.json().catch(()=>null);
    if(!r.ok||!d||!d.ok)throw new Error(d&&d.erreur?d.erreur:'erreur '+r.status);
    if(d.erreur_ia)throw new Error(d.erreur_ia);
    Object.assign(relues,envoyes);
    (d.corrections||[]).forEach(c=>{if(!ignorees.has(cleCorr(c))&&!propositions.some(p=>cleCorr(p)===cleCorr(c)))propositions.push(c)});
    if(force&&!(d.corrections||[]).length&&!propositions.length)rendreCorrections('Aucun mot à corriger.');else rendreCorrections();
  }catch(e){rendreCorrections('Relecture impossible : '+(e.message||'erreur'))}
  finally{corrEnCours=false;rendreMicro()}
}
function rendreCorrections(message){
  // on ne garde que les propositions dont le passage est encore dans la note
  propositions=propositions.filter(c=>{const n=state.notes.find(x=>x.id===c.id);return n&&n.texte.toLowerCase().includes(c.avant.toLowerCase())});
  const z=$('#cbCorr');
  if(!propositions.length){z.hidden=!message;z.innerHTML=message?`<div class="cb-corr-tete">${esc(message)}</div>`:'';if(message)setTimeout(()=>{if(!propositions.length)z.hidden=true},4000);return}
  z.hidden=false;
  z.innerHTML=`<div class="cb-corr-tete"><span>✨ Corrections proposées par l'IA (${propositions.length})</span><button type="button" class="btn btn-secondary btn-sm" data-tout>Tout corriger</button></div>`
    +propositions.map((c,i)=>`<div class="cb-corr-item"><div class="cb-corr-txt"><del>${esc(c.avant)}</del> → <strong>${esc(c.apres)}</strong>${CAT[c.categorie]?` <span class="cb-tag">${esc(CAT[c.categorie])}</span>`:''}<small>${esc(c.raison)}</small></div>
      <button type="button" class="btn btn-primary btn-sm" data-corr="${i}">Corriger</button><button type="button" class="btn btn-secondary btn-sm" data-ign="${i}" title="Ignorer">✕</button></div>`).join('');
}
function appliquerCorrection(c){
  const n=state.notes.find(x=>x.id===c.id);if(!n)return;
  const i=n.texte.toLowerCase().indexOf(c.avant.toLowerCase());if(i<0)return;
  n.texte=n.texte.slice(0,i)+c.apres+n.texte.slice(i+c.avant.length);
  if(relues[n.id]!==undefined)relues[n.id]=n.texte; // déjà relue : inutile de la renvoyer
}
$('#cbCorr').addEventListener('click',e=>{
  const t=e.target.closest('[data-corr],[data-ign],[data-tout]');if(!t)return;
  if(t.dataset.tout!==undefined){propositions.forEach(appliquerCorrection);propositions=[]}
  else if(t.dataset.corr!==undefined){const c=propositions[+t.dataset.corr];appliquerCorrection(c);propositions=propositions.filter(p=>p!==c)}
  else{const c=propositions[+t.dataset.ign];ignorees.add(cleCorr(c));propositions=propositions.filter(p=>p!==c)}
  rendreNotes();rendreReperes();rendreAlertes();rendreCorrections();
  if(t.dataset.ign===undefined)modifie(true);
});
if(IA){
  $('#cbRelire').addEventListener('click',()=>relireOral(true));
  setInterval(()=>{if(ecoute)relireOral(false)},40000);
}
function iaRaison(){
  if(state.mode==='sans_ia')return 'séance en mode « Sans IA ».';
  if(!state.consentement)return "cochez l'accord du client (en haut).";
  return '';
}
let edition=null; // note en cours de modification : la liste peut se redessiner sans la perdre
function ouvrirEdition(div,texte){
  const txt=div.querySelector('.cb-txt');
  txt.innerHTML=`<textarea class="form-control" maxlength="4000" aria-label="Modifier la note">${esc(texte)}</textarea><div style="margin-top:.35rem;display:flex;gap:.35rem"><button type="button" class="btn btn-primary btn-sm" data-ok>Valider</button><button type="button" class="btn btn-secondary btn-sm" data-annuler>Annuler</button></div>`;
  return txt.querySelector('textarea');
}
function validerEdition(){
  if(!edition)return;
  const ta=document.querySelector('#cbFil .cb-note textarea'), n=state.notes.find(x=>x.id===edition), v=ta?ta.value.trim():'';
  edition=null;
  if(n&&v&&v!==n.texte){n.texte=v;modifie(true)}
}
function rendreNotes(){
  const taAvant=edition&&document.querySelector('#cbFil .cb-note textarea');
  const enEdition=taAvant?{v:taAvant.value,d:taAvant.selectionStart,f:taAvant.selectionEnd,focus:document.activeElement===taAvant}:null;
  const fil=$('#cbFil'), bas=fil.scrollHeight-fil.scrollTop-fil.clientHeight<60;
  const libelle=Object.fromEntries(REPERES.map(r=>[r.cle,r.raccourci||r.label]));
  fil.innerHTML=state.notes.length?state.notes.map(n=>`<div class="cb-note${n.source==='voix'?' voix'+(n.qui==='naturo'?' naturo':''):''}${n.cle?' cle':''}" data-id="${esc(n.id)}">
      <time>${esc(heure(n.t))}</time>${n.source==='voix'?`<button type="button" class="cb-qui" data-qui title="Toucher pour changer qui parle">${n.qui==='naturo'?'Vous':'Client'}</button>`:''}
      <div class="cb-txt">${n.theme?`<span class="cb-tag">${esc(libelle[n.theme]||n.theme)}</span>`:''}${esc(n.texte)}</div>
      <div class="cb-acts"><button type="button" class="${n.cle?'etoile':''}" title="${n.cle?'Moment clé (toucher pour retirer)':'Marquer comme moment clé'}" aria-pressed="${n.cle?'true':'false'}" data-cle>${n.cle?'★':'☆'}<small>Clé</small></button><button type="button" title="Modifier" data-modif>✎<small>Modifier</small></button><button type="button" title="Supprimer" data-suppr>✕<small>Retirer</small></button></div>
    </div>`).join(''):'<p class="cb-vide">Notez ici, en quelques mots, ce que le client vous confie. Les repères et les alertes se mettent à jour tout seuls.</p>';
  $('#cbNb').textContent=state.notes.length?`· ${state.notes.length} note${state.notes.length>1?'s':''}`:'';
  if(enEdition){
    const div=[...fil.querySelectorAll('.cb-note')].find(d=>d.dataset.id===edition);
    if(div){const ta=ouvrirEdition(div,enEdition.v);if(enEdition.focus){ta.focus({preventScroll:true});ta.setSelectionRange(enEdition.d,enEdition.f)}}else edition=null;
  }
  if(bas&&!enEdition)fil.scrollTop=fil.scrollHeight;
}
function rendreReperes(){
  const etat=reperesEtat(); let n=0;
  $('#cbReperes').innerHTML=REPERES.map(r=>{const e=etat[r.cle];if(e.coche)n++;
    const entendu=e.entendu&&!e.coche;
    return `<li><label class="${e.coche?'coche':''}${entendu?' entendu':''}"${entendu?' title="Mot entendu à l\'oral : cochez si le sujet a vraiment été abordé"':''}><input type="checkbox" data-repere="${r.cle}" ${e.coche?'checked':''}> ${esc(r.label)}${e.source==='manuel'?'<small>à la main</small>':entendu?'<small class="cb-entendu">entendu ?</small>':''}</label></li>`}).join('');
  $('#cbReperesNb').textContent=`· ${n}/${REPERES.length}`;
  $('#cbJauge').style.width=Math.round(100*n/REPERES.length)+'%';
  // En fin de séance : rappel des repères jamais abordés
  const oublis=REPERES.filter(r=>!etat[r.cle].coche), fin=['bilan','conseils','cloture'].includes(state.phase);
  $('#cbOublis').hidden=!(fin&&oublis.length);
  $('#cbOublis').innerHTML=`<strong>Pas encore abordés</strong>${esc(oublis.map(r=>r.label).join(' · '))}`;
}
/* ---- déroulé de la séance ---- */
const clesPhases=Object.keys(PHASES);
function phaseCourante(){return state.phase||''}
function demarrerSeance(){if(!state.debut){state.debut=maintenant()}if(!state.phase){state.phase=clesPhases[0];state.debutPhase=Date.now();rendrePhases()}}
// Ce que montre l'écran à chaque étape : onglet de gauche, onglet de droite, conseil, élément à signaler
const ETAPES={
  accueil:{g:['cbPrecCard','cbCtxCard'],d:['cbAlertesCard'],txt:SANS_IA?"Accueillez le client et faites le point depuis la dernière séance.":"Accueillez le client, recueillez son accord si vous prenez des notes avec l'IA ou la transcription, et faites le point depuis la dernière séance.",cible:SANS_IA?null:'#cbAccordBox'},
  anamnese:{g:['cbReperesCard','cbQuestCard'],d:['cbIaCard','cbFichesCard'],txt:"Laissez-la raconter : les repères se cochent au fil des notes."+(IA?" L'onglet « Questions IA » propose des questions sur ce qui n'a pas été abordé.":"")},
  bilan:{g:['cbReperesCard','cbCtxCard'],d:['cbFichesCard'],txt:"Reformulez ce que vous avez compris et retenez les fiches qui correspondent. Vérifiez les sujets « pas encore abordés »."},
  conseils:{g:['cbCtxCard'],d:['mmCarte','cbFichesCard'],txt:"Construisez vos conseils : l'onglet « Ressources » vérifie les contre-indications avec ses traitements et ses allergies."},
  cloture:{g:['cbCtxCard'],d:['cbFichesCard'],txt:"Fixez le prochain rendez-vous, puis cliquez sur « Rédiger le PHV » pour préparer le programme.",cible:'#cbFinir'}
};
function rendrePhases(){
  const i=clesPhases.indexOf(state.phase);
  $('#cbPhases').innerHTML=clesPhases.map((k,j)=>`<button type="button" data-phase="${k}" class="${j<i?'fait':j===i?'on':''}" aria-pressed="${j===i}" title="${esc(PHASES[k][0])} (environ ${PHASES[k][1]} min)${ETAPES[k]?' : '+esc(ETAPES[k].txt):''}"><i></i>${esc(PHASES[k][0])}</button>`).join('');
  const et=ETAPES[state.phase], ligne=$('#cbEtape');
  ligne.hidden=!et;
  if(et)ligne.innerHTML=`<strong>${esc(PHASES[state.phase][0])}</strong>${esc(et.txt)}`;
  rendreChrono();rendreReperes();
}
/** Ouvre les onglets utiles à l'étape et signale l'élément clé. */
function montrerEtape(){
  const et=ETAPES[state.phase];if(!et)return;
  [['gauche',et.g],['droite',et.d]].forEach(([cote,ids])=>{
    const bloc=document.querySelector(`[data-tabs="${cote}"]`);if(!bloc)return;
    const id=ids.find(x=>{const c=document.getElementById(x);return c&&!c.hidden&&c.parentNode===bloc});
    if(id){bloc.dataset.actif=id;rendreOnglets(bloc)}
  });
  let cible=et.cible&&$(et.cible);
  if(state.phase==='accueil'&&(state.consentement||!(MODES[state.mode]||[])[1]))cible=null;
  if(!cible&&!document.body.classList.contains('cb-large')){const c=document.getElementById(et.d[0]);if(c&&!c.hidden)cible=c}
  if(cible){cible.classList.remove('cb-cible');void cible.offsetWidth;cible.classList.add('cb-cible');setTimeout(()=>cible.classList.remove('cb-cible'),2100)}
}
function duree(ms){const m=Math.floor(ms/60000);return m>=60?`${Math.floor(m/60)} h ${pad(m%60)}`:`${m} min`}
function rendreChrono(){
  const c=$('#cbChrono');
  if(!state.debut){c.textContent='Pas commencée';c.title='Le chrono démarre à la première note ou au premier clic sur une étape';c.classList.remove('depasse');return}
  const d=new Date(state.debut.replace(' ','T'));
  let txt=duree(Date.now()-d), depasse=false;
  let titre='Séance : '+txt;
  if(state.phase&&state.debutPhase){const ms=Date.now()-state.debutPhase;depasse=ms>PHASES[state.phase][1]*60000;titre+=` · ${PHASES[state.phase][0]} : ${duree(ms)} (prévu ${PHASES[state.phase][1]} min)`}
  c.textContent='⏱ '+txt;c.title=titre;c.classList.toggle('depasse',depasse);
}
setInterval(rendreChrono,30000);
$('#cbPhases').addEventListener('click',e=>{
  const b=e.target.closest('[data-phase]');if(!b||b.dataset.phase===state.phase)return;
  if(!state.debut)state.debut=maintenant();
  state.phase=b.dataset.phase;state.debutPhase=Date.now();rendrePhases();montrerEtape();modifie(true);
});
function rendreAlertes(){
  const tNotes=texteNotes(), tCtx=norm(CONTEXTE), tQuest=norm(REPONSES_QUEST), html=[];
  ALERTES.forEach(a=>{
    const src=[cite(a.re,tNotes)&&'séance',cite(a.re,tCtx)&&'dossier du client',cite(a.re,tQuest)&&'questionnaire'].filter(Boolean);
    if(src.length)html.push(`<div class="cb-alerte ${a.niveau}"><strong>${a.niveau==='medecin'?'Orienter vers un médecin — ':'Vigilance — '}${esc(a.titre)}</strong>${esc(a.conduite)}<small>Repéré dans : ${src.join(', ')}</small></div>`);
  });
  // Interactions : le produit naturel et le médicament cités (séance ou fiche client)
  const tout=tNotes+'\n'+tCtx+'\n'+tQuest;
  INTERACTIONS.forEach(i=>{
    if(i.reP.test(tout)&&i.reM.test(tout))html.push(`<div class="cb-alerte vigilance interaction"><strong>Interaction — ${esc(i.produit)} et ${esc(i.medic)}</strong>${esc(i.risque)} <b>${esc(i.conduite)}</b><small>Source : ${esc(i.source)} · <a href="${esc(URL_INTERACTIONS)}" target="_blank" rel="noopener">voir la base</a></small></div>`);
  });
  html.sort((a,b)=>(b.includes('medecin')?1:0)-(a.includes('medecin')?1:0));
  $('#cbAlertesCard').hidden=!html.length;
  $('#cbAlertes').innerHTML=html.join('');
}
function rendreFiches(){
  const vues=new Map();
  state.fiches.forEach(n=>vues.set(n,{nom:n,pourquoi:'Retenue'}));
  suggestions.forEach(s=>{if(vues.has(s.nom))vues.get(s.nom).pourquoi=s.pourquoi;else vues.set(s.nom,s)});
  $('#cbFiches').innerHTML=vues.size?[...vues.values()].map(f=>{const on=state.fiches.includes(f.nom);
    return `<div class="cb-fiche${on?' on':''}"><span>${esc(f.nom)}<small>${esc(f.pourquoi||'')}</small></span>
      <button type="button" class="btn ${on?'btn-primary':'btn-secondary'} btn-sm" data-fiche="${esc(f.nom)}">${on?'Retenue ✓':'Retenir'}</button></div>`}).join('')
    :'<p class="text-sm text-muted" style="margin:0">Les fiches apparaîtront au fil des notes.</p>';
}
function rendreChips(){
  $('#cbChips').innerHTML=REPERES.filter(r=>r.raccourci).map(r=>`<button type="button" class="cb-chip${theme===r.cle?' on':''}" data-theme="${r.cle}">${esc(r.raccourci)}</button>`).join('');
}
/* ---- questionnaires de la cliente ---- */
const dateCourte=d=>d?`${d.slice(8,10)}/${d.slice(5,7)}`:'';
function blocLien(q,message){
  const sujet=encodeURIComponent('Questionnaire de votre naturopathe'), corps=encodeURIComponent(message+'\n'+q.url);
  return `<div class="cb-lien"><input class="form-control" readonly value="${esc(q.url)}" aria-label="Lien du questionnaire"><button type="button" class="btn btn-secondary btn-sm" data-copier="${esc(message+'\n'+q.url)}">Copier</button></div>
    <div class="cb-envoi">${CLIENT.email?`<a href="mailto:${esc(CLIENT.email)}?subject=${sujet}&body=${corps}">Envoyer par e-mail</a>`:''}${CLIENT.tel?`<a href="sms:${esc(CLIENT.tel)}?&body=${corps}">Envoyer par SMS</a>`:''}</div>`;
}
function barresEchelles(e){
  return Object.entries(QECH).map(([k,l])=>e[k]?`<div class="cb-ech"><span>${esc(l)}</span><u><i class="${e[k]<=4?'bas':''}" style="width:${e[k]*10}%"></i></u><span>${e[k]}/10</span></div>`:'').join('');
}
function rendreQuest(){
  const z=$('#cbQuest');if(!z||!QUEST)return;
  const a=QUEST.avant, h=[];
  h.push('<h4>Avant la séance</h4>');
  if(!a||a.expire)h.push(`<p class="cb-etat">Quelques questions à envoyer au client avant le rendez-vous : ses réponses arrivent ici.</p><button type="button" class="btn btn-secondary btn-sm" data-qcreer="avant">Créer le lien</button>`);
  else if(!a.reponses)h.push(`<p class="cb-etat">En attente de réponse.</p>`+blocLien(a,`Bonjour ${CLIENT.prenom}, voici un court questionnaire à remplir avant notre séance (2 minutes) :`));
  else{
    const r=a.reponses, dejaAjoute=state.notes.some(n=>n.id.startsWith('qavant-'));
    h.push(`<p class="cb-etat ok">Rempli le ${esc(dateCourte(a.rempli_at))}</p>`+barresEchelles(r)
      +Object.keys(QTXT).filter(k=>r[k]).map(k=>`<p class="cb-qrep"><b>${esc(QTXT[k][0])}</b>${esc(r[k])}</p>`).join('')
      +`<button type="button" class="btn btn-secondary btn-sm" data-qnotes ${dejaAjoute?'disabled':''}>${dejaAjoute?'Ajouté aux notes ✓':'Ajouter aux notes'}</button>`);
  }
  // historique des réponses (avant + suivis) : une colonne par questionnaire
  const hist=QUEST.historique||[];
  if(hist.length>1){
    h.push('<h4>Évolution</h4><div class="cb-courbes">'+Object.entries(QECH).map(([k,l])=>`<span>${esc(l)}</span><div class="pts">${hist.map(x=>x.echelles[k]?`<i style="height:${x.echelles[k]*10}%" title="${esc(dateCourte(x.date))} : ${x.echelles[k]}/10"></i>`:'<i style="height:2px;background:#e4ebe0"></i>').join('')}</div>`).join('')
      +`<div class="dates">${hist.map(x=>`<span>${esc(x.type==='suivi'?'J+'+x.jour:dateCourte(x.date))}</span>`).join('')}</div></div>`);
  }
  h.push('<h4>Suivi après la séance</h4>');
  if(!QUEST.suivis.length)h.push(`<p class="cb-etat">Deux liens à envoyer à J+7 et J+21 : énergie, sommeil, digestion, sérénité et conseils suivis.</p><button type="button" class="btn btn-secondary btn-sm" data-qcreer="suivi">Créer les liens J+7 et J+21</button>`);
  else QUEST.suivis.forEach(s=>{
    h.push(`<div><b style="font-size:.85rem">J+${s.jour}</b> <span class="cb-etat${s.reponses?' ok':''}">${s.reponses?'rempli le '+esc(dateCourte(s.rempli_at))+(s.reponses.conseils?' · conseils suivis : '+esc((QCONSEILS[s.reponses.conseils]||'').toLowerCase()):''):'à envoyer le '+esc(dateCourte(s.echeance))}</span>`
      +(s.reponses?barresEchelles(s.reponses)+(s.reponses.commentaire?`<p class="cb-qrep">${esc(s.reponses.commentaire)}</p>`:''):blocLien(s,`Bonjour ${CLIENT.prenom}, comment allez-vous depuis notre séance ? Quelques questions rapides :`))+'</div>');
  });
  z.innerHTML=h.join('');
}
async function creerQuest(type){
  try{
    const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-consultation-beta'},body:JSON.stringify({...charge(),action:'questionnaire_creer',type})});
    const d=await r.json().catch(()=>null);
    if(!r.ok||!d||!d.ok)throw new Error(d&&d.erreur?d.erreur:'erreur '+r.status);
    QUEST=d.questionnaires;rendreQuest();
  }catch(e){alert('Lien impossible à créer : '+(e.message||'erreur'))}
}
$('#cbReprise')?.addEventListener('click',async e=>{
  const b=e.currentTarget, m=b.parentNode.querySelector('[role=status]');b.disabled=true;
  try{
    const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-consultation-beta'},body:JSON.stringify({...charge(),action:'sante_fiche'})});
    const d=await r.json().catch(()=>null);if(!r.ok||!d||!d.ok)throw 0;
    b.textContent='Ajouté à sa fiche ✓';m.textContent='Vous pouvez relire et compléter sa fiche dans « Clients ».';
  }catch(_){b.disabled=false;m.textContent="Non enregistré : vérifiez votre connexion, puis réessayez."}
});
function questVersNotes(){
  const r=QUEST.avant&&QUEST.avant.reponses;if(!r)return;
  const t=maintenant(), ech=Object.entries(QECH).filter(([k])=>r[k]).map(([k,l])=>`${l.toLowerCase()} ${r[k]}/10`).join(', ');
  const ajout=[];
  if(ech)ajout.push({id:'qavant-echelles',texte:'Questionnaire avant séance : '+ech,theme:''});
  if(r.changements)ajout.push({id:'qavant-changements',texte:'Questionnaire : '+r.changements,theme:''});
  if(r.traitements)ajout.push({id:'qavant-traitements',texte:r.traitements,theme:'traitements'});
  if(r.attentes)ajout.push({id:'qavant-attentes',texte:'Attentes : '+r.attentes,theme:'motif'});
  ajout.forEach(n=>{if(!state.notes.some(x=>x.id===n.id))state.notes.push({...n,t,phase:phaseCourante()})});
  state.notes.sort((a,b)=>(a.t+a.id).localeCompare(b.t+b.id));
  rendreNotes();rendreReperes();rendreAlertes();rendreQuest();modifie(true);
}
if(QUEST_DISPO)$('#cbQuest').addEventListener('click',async e=>{
  const c=e.target.closest('[data-qcreer]');if(c){c.disabled=true;await creerQuest(c.dataset.qcreer);return}
  if(e.target.closest('[data-qnotes]')){questVersNotes();return}
  const cp=e.target.closest('[data-copier]');
  if(cp){try{await navigator.clipboard.writeText(cp.dataset.copier);cp.textContent='Copié ✓'}catch(_){const i=cp.previousElementSibling;i.select();document.execCommand('copy');cp.textContent='Copié ✓'}setTimeout(()=>cp.textContent='Copier',2000)}
});
/* ---- visio : liaison directe, transcription « chacun sa voix » ---- */
const VISIO_API=<?= json_encode(url('visio-api'), $jsonOpts) ?>, VISIO_INIT=<?= $visioInit ? 'true' : 'false' ?>;
let vErreur=false, visio=null, vFlux=null, vEtat=null, visioPause=false, vMicro=true, vCam=true, vClientReco=null, vSousTitreT=0, vFicheMontree='';
function visioEnSeance(){return !!(visio&&vEtat&&vEtat.admise)}
function visioSousTitre(texte,final){if(visio&&(final||Date.now()-vSousTitreT>700)){vSousTitreT=Date.now();visio.envoyer({t:'st',texte,final})}}
let vSansMedia=''; // caméra ou micro du client absents : reste affiché tant que c'est vrai
function vInfo(t){$('#vInfo').textContent=t||vSansMedia}
function vLib(b,t){b.title=t;b.querySelector('.cb-vlib').textContent=t}
// Caméra et micro ; à défaut le micro seul. Le bouton « Réessayer » reprend sans rouvrir la page.
async function visioMedia(){
  const audio={echoCancellation:true,noiseSuppression:true};
  try{
    try{vFlux=await navigator.mediaDevices.getUserMedia({audio,video:{width:{ideal:640},height:{ideal:480}}})}
    catch(e){vFlux=await navigator.mediaDevices.getUserMedia({audio});vInfo('Caméra indisponible : le client vous entend, mais ne vous voit pas.')}
    $('#vLocal').srcObject=vFlux;return true;
  }catch(e){
    vInfo('Caméra et micro indisponibles : autorisez-les pour ce site. ');
    const b=document.createElement('button');b.type='button';b.className='btn btn-secondary btn-sm';b.textContent='Réessayer';
    b.onclick=async()=>{vInfo('');if(await visioMedia()&&visio)visio.changerFlux(vFlux)};
    $('#vInfo').appendChild(b);return false;
  }
}
let visioDemarre=false;
async function visioOuvrir(prendre){
  $('#cbVisio').hidden=false;$('.cb-grid').classList.add('visio');
  if(visio||visioDemarre)return;
  visioDemarre=true;
  try{
    if(!window.RTCPeerConnection||!navigator.mediaDevices)throw new Error('ce navigateur ne permet pas les appels vidéo. Ouvrez la séance avec Chrome, Edge, Safari ou Firefox à jour.');
    const poste=await visioPoste();
    const r=await fetch(VISIO_API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-visio'},body:JSON.stringify({consultation_id:CID,action:'ouvrir',poste,prendre:prendre===true})});
    const d=await r.json().catch(()=>null);if(!r.ok||!d||!d.ok)throw new Error(d&&d.erreur?d.erreur:'erreur '+r.status);
    if(d.ailleurs){visioAilleurs();visioDemarre=false;return}
    $('#vAilleurs').hidden=true;$('#vCo').hidden=false;$('#vCo').textContent='En attente du client';
    if(window.transDebugActif)d.url+='&debug=1';
    $('#vLien').innerHTML=blocLien({url:d.url},`Bonjour ${CLIENT.prenom}, voici le lien de notre séance en visio. Ouvrez-le quelques minutes avant l'heure avec Safari, Chrome ou Edge :`);
    await visioMedia();
    visio=new VisioLien({api:VISIO_API,cote:'p',ident:{consultation_id:CID,poste},ice:d.ice,depuis:d.dernier,flux:vFlux,
      onEtat:e=>{if(vErreur){vErreur=false;vInfo('')}visioEtat(e)},
      onAilleurs:visioAilleurs,
      onFlux:f=>{$('#vDistant').srcObject=f;$('#vDistant').play().catch(()=>{});vDistantFlux=f;if(VOX&&ecoute&&visioEnSeance())voxCapter('cliente',f)},
      onConnexion:visioConnexion,
      onMessage:visioMessage,
      onCanal:ouvert=>{if(ouvert){visio.envoyer({t:'serveur',on:VOX});visio.envoyer({t:'pause',on:visioPause});visio.envoyer({t:'trans',on:visioTransPermise()});if(vFicheMontree)visioMontrerFiche(vFicheMontree)}},
      onErreur:e=>{vErreur=true;vInfo('Visio : '+(e.message||'erreur'))}});
    visioEtat(d.etat);
    if(d.etat.admise&&d.etat.client_present)visio.appeler();
    remplirFichesVisio();
  }catch(e){vInfo('Visio impossible : '+(e.message||'erreur'))}
  visioDemarre=false;
}
// En visio, l'accord donné par le client lui-même prime sur la case cochée ici
function visioAccord(){return !!(vEtat&&vEtat.accord_transcription===true)}
function visioTransPermise(){return state.mode==='transcription'&&!!state.consentement&&(!visioEnSeance()||visioAccord())}
/* Identifiant de cet onglet : gardé si on recharge la page, refait si l'onglet a été dupliqué */
const vCanal='BroadcastChannel' in window?new BroadcastChannel('nv-visio'):null;
let vPoste='';
const vAlea=()=>[...crypto.getRandomValues(new Uint8Array(9))].map(x=>x.toString(16).padStart(2,'0')).join('');
if(vCanal)vCanal.addEventListener('message',e=>{if(e.data&&e.data.qui&&e.data.qui===vPoste)vCanal.postMessage({pris:vPoste})});
async function visioPoste(){
  if(vPoste)return vPoste;
  let id='';try{id=sessionStorage.getItem('nv-poste')||''}catch(e){}
  if(id&&vCanal){
    const pris=await new Promise(ok=>{const f=e=>{if(e.data&&e.data.pris===id){vCanal.removeEventListener('message',f);ok(true)}};
      vCanal.addEventListener('message',f);vCanal.postMessage({qui:id});setTimeout(()=>{vCanal.removeEventListener('message',f);ok(false)},250)});
    if(pris)id='';
  }
  vPoste=id||vAlea();try{sessionStorage.setItem('nv-poste',vPoste)}catch(e){}
  return vPoste;
}
/* L'appel est tenu ailleurs : cet onglet se retire et propose de le reprendre */
function visioAilleurs(){
  if(visio){const v=visio;visio=null;v.actif=false;v.fermerPc()}
  vEtat=null;if(ecoute)arreterMicro();
  if(vFlux)vFlux.getTracks().forEach(t=>t.stop());vFlux=null;vDistantFlux=null;$('#vDistant').srcObject=null;$('#vLocal').srcObject=null;
  $('#vAilleurs').hidden=false;$('#vAttente').hidden=true;$('#vCo').hidden=false;$('#vCo').textContent='Appel ouvert ailleurs';
  rendreVisioTrans();
}
function visioEtat(e){
  const avant=vEtat;vEtat=e;
  const st=$('#vStatut'), acc=e.accord_transcription;
  $('#vAttente').hidden=!!e.admise;
  $('#vAdmettre').hidden=!(e.client_present&&!e.admise);
  st.className='cb-vinfo'+(e.client_present?' ok':'');
  st.textContent=e.client_present?`Le client est dans la salle d'attente${MODES.transcription&&acc!==null?` · transcription ${acc?'acceptée':'refusée'}`:''}.`:"Envoyez ce lien au client : il teste sa caméra, donne ses accords et attend dans la salle d'attente.";
  // Accord donné par la cliente elle-même dans la salle d'attente
  if(MODES.transcription&&e.client_present&&acc!==null&&(!avant||avant.accord_transcription!==acc||!avant.client_present)){
    if(acc&&state.mode!=='sans_ia'&&!(state.mode==='transcription'&&state.consentement)){state.mode='transcription';state.consentement=true;state.consentementAt=maintenant();rendreMode();modifie(true)}
  }
  if(e.admise&&acc!==true&&ecoute){arreterMicro();vInfo("Le client n'a pas accepté la transcription : elle est arrêtée.")}
  const parti='Le client a quitté la visio ou sa connexion est coupée.', co=$('#vCo');
  if(e.admise&&!e.client_present&&!(visio&&visio.connecte)){co.hidden=false;co.textContent=parti}
  else if(co.textContent===parti){co.textContent='Connexion…';co.hidden=!!(visio&&visio.connecte)}
  rendreVisioTrans();
  visioPaiementEtat(e.paiement);
}
const PAIE_LIB={a_payer:'en attente',paye:'✓ réglé',rembourse:'remboursé',annule:'annulé'};
function visioPaiementEtat(p){
  const el=$('#vPaieEtat');if(!el)return;
  if(!p){el.className='cb-vinfo';el.textContent="Règlement : le client peut payer dans la salle d'attente.";$('#vPaieBtn').textContent='💳 Demander';return}
  el.className='cb-vinfo'+(p.statut==='paye'?' ok':'');
  el.textContent='Règlement '+p.montant+' ('+p.libelle+') : '+(PAIE_LIB[p.statut]||p.statut)+'.';
  $('#vPaieBtn').textContent=p.statut==='a_payer'?'Modifier':'💳 Redemander';
}
function visioConnexion(s){
  dbg('visio : connexion '+s+(s==='connected'?' · trans permise '+visioTransPermise()+', accord cliente '+(vEtat&&vEtat.accord_transcription)+', écoute '+ecoute+', micro '+vMicro:''),s==='connected'?'ok':(s==='failed'?'err':''));
  const co=$('#vCo');
  if(s==='connected'){co.hidden=true;
    if(VOX&&ecoute&&voxCaps.salle){voxArreter();voxDemarrer()}   // passage du micro de la salle aux deux pistes de la visio
    else if(visioTransPermise()&&!ecoute&&!visioPause&&vMicro&&vEtat.accord_transcription)demarrerMicro()}
  else if(s==='reprise'){co.hidden=false;co.textContent='Connexion coupée : reprise automatique…'}
  else if(s==='disconnected'||s==='failed'){co.hidden=false;co.textContent='Connexion instable…'}
  else if(s==='fin'&&visio){vSansMedia='';vInfo('');co.hidden=false;co.textContent='Le client a quitté la séance.'}
}
function visioMessage(m){
  if(m.t==='txt'&&m.texte){if(visioTransPermise()&&!visioPause){ajouterOral(String(m.texte).slice(0,2000),'cliente');dbg('texte client ajouté aux notes','ok')}else dbg('texte client IGNORÉ : mode '+state.mode+', accord '+state.consentement+', pause '+visioPause,'err');$('#vCap').hidden=true}
  else if(m.t==='int'){const c=$('#vCap');c.hidden=!m.texte;c.textContent=String(m.texte||'').slice(-220);clearTimeout(c._t);c._t=setTimeout(()=>c.hidden=true,6000)}
  else if(m.t==='media'){vSansMedia=m.audio&&m.video?'':!m.audio&&!m.video?"Le client n'a autorisé ni sa caméra ni son micro : vous ne pouvez ni le voir ni l'entendre. Un message le lui dit.":!m.audio?"Le client n'a pas autorisé son micro : vous ne l'entendez pas.":'Le client est sans caméra.';vInfo('')}
  else if(m.t==='pause'){visioPause=!!m.on;appliquerPause();vInfo(m.on?'Le client a mis la transcription en pause.':'')}
  else if(m.t==='reco'&&VOX){/* transcription faite ici : le navigateur du client n'intervient pas */}
  else if(m.t==='reco'){
    vClientReco=!!m.dispo;
    if(m.actif)vInfo('');
    else if(m.bloquee==='geste')vInfo("La transcription du client attend qu'il touche « Activer la transcription » sur son écran.");
    else if(m.bloquee==='micro')vInfo("Sur l'appareil du client, le micro est pris par la visio : sa voix ne peut pas être transcrite. Seule la vôtre l'est.");
    else if(m.bloquee)vInfo("La transcription ne fonctionne pas sur l'appareil du client : seule votre voix est transcrite.");
    else if(!m.dispo&&m.accord)vInfo("Le navigateur du client ne transcrit pas la voix : seule la vôtre est transcrite.");
  }
  rendreVisioTrans();
}
function appliquerPause(){
  if(visioPause&&ecoute)arreterMicro();
  else if(!visioPause&&!ecoute&&visioTransPermise()&&vMicro&&visioEnSeance())demarrerMicro();
  rendreVisioTrans();
}
function rendreVisioTrans(){
  if(!$('#cbVisio'))return;
  const permise=visioTransPermise()&&vEtat&&vEtat.accord_transcription, p=$('#vPastille');
  $('#vPause').hidden=!permise;$('#vTrans').hidden=!(permise&&!visioPause&&!ecoute&&vMicro&&visioEnSeance());$('#vPause').setAttribute('aria-pressed',visioPause);vLib($('#vPause'),visioPause?'Reprendre la transcription':'Pause transcription');
  p.classList.toggle('rec',!!(permise&&!visioPause&&ecoute));
  p.textContent=!permise?'Pas de transcription':visioPause?'Transcription en pause':ecoute?'Transcription active':'Transcription prête';
}
function remplirFichesVisio(){
  const noms=[...new Set([...state.fiches,...suggestions.map(x=>x.nom)])];
  $('#vFicheSel').innerHTML='<option value="">Montrer une fiche…</option>'+noms.map(n=>`<option>${esc(n)}</option>`).join('');
}
async function visioMontrerFiche(nom){
  try{
    const r=await fetch(VISIO_API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-visio'},body:JSON.stringify({consultation_id:CID,action:'fiche',nom})});
    const d=await r.json();if(!d.ok)throw new Error(d.erreur||'erreur');
    visio.envoyer({t:'fiche',fiche:d.fiche});vFicheMontree=nom;
    $('#vFicheBtn').textContent='Retirer';vInfo('Le client voit les conseils de la fiche « '+nom+' ».');
  }catch(e){vInfo('Fiche : '+(e.message||'erreur'))}
}
async function visioTerminer(){
  if(!visio)return;
  if(!confirm('Terminer la visio pour vous deux ?'))return;
  await visioRaccrocher();
}
/** En visio, empêche de quitter la page sans raccrocher : propose de raccrocher puis de continuer. */
function gardeVisio(suite){
  const d=$('#cbVisioQuitter');
  if(!visio||!d)return false;
  d.querySelector('[data-raccrocher]').onclick=async()=>{d.close();await visioRaccrocher();suite()};
  d.querySelector('[data-rester]').onclick=()=>d.close();
  d.showModal();d.querySelector('[data-rester]').focus();
  return true;
}
// Pendant la séance (et l'appel), les liens du menu s'ouvrent dans un nouvel onglet : la séance et la visio restent ouvertes ici
document.addEventListener('click',e=>{
  const a=e.target.closest('a[href]');
  if(!a||a.target==='_blank'||a.hasAttribute('download')||e.defaultPrevented)return;
  const h=a.getAttribute('href')||'';
  if(!h||h[0]==='#'||/^(javascript|mailto|tel|sms):/i.test(h))return;
  if(/[?&]page=logout\b/.test(a.href)){if(visio){e.preventDefault();e.stopPropagation();gardeVisio(()=>{location.href=a.href})}return}
  e.preventDefault();e.stopPropagation();
  window.open(a.href,'_blank','noopener');
},true);
async function visioRaccrocher(){
  if(!visio)return;
  visio.signal('bye');
  try{await fetch(VISIO_API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-visio'},body:JSON.stringify({consultation_id:CID,action:'terminer'})})}catch(e){}
  visio.fermer();visio=null;vEtat=null;
  if(ecoute)arreterMicro();
  if(vFlux)vFlux.getTracks().forEach(t=>t.stop());vFlux=null;
  $('#cbVisio').hidden=true;$('.cb-grid').classList.remove('visio');
}
if($('#cbVisio')){
  $('#cbVisioBtn').addEventListener('click',()=>visioOuvrir());
  $('#vReprendre').addEventListener('click',()=>visioOuvrir(true));
  $('#vAdmettre').addEventListener('click',async()=>{
    const b=$('#vAdmettre');b.disabled=true;
    try{
      const r=await fetch(VISIO_API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-visio'},body:JSON.stringify({consultation_id:CID,action:'admettre'})});
      const d=await r.json();if(!d.ok)throw new Error(d.erreur||'erreur');
      visioEtat(d.etat);$('#vCo').textContent='Connexion…';visio.appeler();demarrerSeance();rendrePhases();modifie(false);
    }catch(e){vInfo('Impossible de faire entrer le client : '+(e.message||'erreur'))}
    b.disabled=false;
  });
  if($('#vPaieBtn'))$('#vPaieBtn').addEventListener('click',async()=>{
    const b=$('#vPaieBtn');b.disabled=true;
    const corps={consultation_id:CID,action:'paiement'};
    if($('#vPaieSel'))corps.prestation_id=$('#vPaieSel').value;else corps.montant=$('#vPaieMontant').value;
    try{
      const r=await fetch(VISIO_API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-visio'},body:JSON.stringify(corps)});
      const d=await r.json();if(!d.ok)throw new Error(d.erreur||'erreur');
      visioEtat(d.etat);vInfo('Demande de règlement envoyée : le client la voit dans sa salle d\'attente.');
    }catch(e){vInfo('Règlement : '+(e.message||'erreur'))}
    b.disabled=false;
  });
  $('#vMicro').addEventListener('click',()=>{vMicro=!vMicro;if(vFlux)vFlux.getAudioTracks().forEach(t=>t.enabled=vMicro);$('#vMicro').setAttribute('aria-pressed',!vMicro);$('#vMicro').classList.toggle('on',vMicro);vLib($('#vMicro'),vMicro?'Couper le micro':'Micro coupé : le rallumer');if(!vMicro&&ecoute)arreterMicro();else appliquerPause()});
  $('#vCam').addEventListener('click',()=>{vCam=!vCam;if(vFlux)vFlux.getVideoTracks().forEach(t=>t.enabled=vCam);$('#vCam').setAttribute('aria-pressed',!vCam);$('#vCam').classList.toggle('on',vCam);vLib($('#vCam'),vCam?'Couper la caméra':'Caméra coupée : la rallumer')});
  // fenêtres « Montrer une fiche » et « Règlement » ouvertes depuis la barre de la vidéo
  const vPops=[['#vFicheOuvrir','#vFichePop'],['#vPaieOuvrir','#vPaie']].filter(([b])=>$(b));
  const vFermerPops=sauf=>vPops.forEach(([b,p])=>{if(b!==sauf){$(p).hidden=true;$(b).setAttribute('aria-expanded','false')}});
  vPops.forEach(([b,p])=>$(b).addEventListener('click',()=>{const ouvrir=$(p).hidden;vFermerPops(b);$(p).hidden=!ouvrir;$(b).setAttribute('aria-expanded',ouvrir);if(ouvrir){const c=$(p).querySelector('select,input');c&&c.focus()}}));
  document.addEventListener('keydown',e=>{if(e.key==='Escape')vFermerPops('')});
  document.addEventListener('click',e=>{if(!e.target.closest('.cb-vpop,.cb-vcmd'))vFermerPops('')});
  $('#vTrans').addEventListener('click',()=>{recoEchecs=0;demarrerMicro()});
  $('#vPause').addEventListener('click',()=>{visioPause=!visioPause;visio&&visio.envoyer({t:'pause',on:visioPause});appliquerPause()});
  $('#vFin').addEventListener('click',visioTerminer);
  $('#vFicheBtn').addEventListener('click',()=>{
    if(vFicheMontree){visio&&visio.envoyer({t:'fiche_off'});vFicheMontree='';$('#vFicheBtn').textContent='Montrer';vInfo('');return}
    const n=$('#vFicheSel').value;if(n&&visio)visioMontrerFiche(n);
  });
  if(VISIO_INIT)visioOuvrir();
}
/* ---- synthèse d'ouverture par l'IA ---- */
if($('#cbSyntheseBtn'))$('#cbSyntheseBtn').addEventListener('click',async()=>{
  const b=$('#cbSyntheseBtn'), z=$('#cbSynthese');b.disabled=true;b.textContent='Rédaction…';
  try{
    if(iaRaison())throw new Error(iaRaison());
    if(!(await enregistrer()))throw new Error('notes pas encore enregistrées (connexion ?).');
    const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-consultation-beta'},body:JSON.stringify({...charge(),action:'synthese'})});
    const d=await r.json().catch(()=>null);
    if(!r.ok||!d||!d.ok)throw new Error(d&&d.erreur?d.erreur:'erreur '+r.status);
    if(d.erreur_ia)throw new Error(d.erreur_ia);
    z.hidden=false;z.innerHTML='<ul>'+(d.synthese||[]).map(l=>`<li>${esc(l)}</li>`).join('')+"</ul><small>Rédigé par l'IA d'après le dossier : à vérifier.</small>";
    b.textContent='✨ Refaire la synthèse';
  }catch(e){z.hidden=false;z.innerHTML=`<p class="text-sm" style="color:#9b1c1c;margin:0">${esc(e.message||'Erreur')}</p>`;b.textContent='✨ Synthèse en 5 lignes'}
  b.disabled=false;
});
/* ---- ressources retenues pour le PHV final ---- */
window.mmEstRetenue=cle=>state.ressources.some(r=>r.cle===cle);
window.mmRetenir=(cle,nom)=>{
  const deja=window.mmEstRetenue(cle);
  state.ressources=deja?state.ressources.filter(r=>r.cle!==cle):[...state.ressources,{cle,nom}];
  rendreRessourcesRetenues();modifie(true);return !deja;
};
function rendreRessourcesRetenues(){
  const box=$('#mmRetenues');if(!box)return;
  box.hidden=!state.ressources.length;
  box.innerHTML=`<strong>Retenues pour le PHV</strong>`+state.ressources.map(r=>`<span class="mm-ret">${esc(r.nom.replace(/\s*\(.*$/,''))}<button type="button" data-retirer-res="${esc(r.cle)}" title="Ne plus retenir" aria-label="Ne plus retenir ${esc(r.nom)}">✕</button></span>`).join('');
}
document.addEventListener('click',e=>{const b=e.target.closest('[data-retirer-res]');if(b){window.mmRetenir(b.dataset.retirerRes,'');document.dispatchEvent(new Event('mm-retenues'))}});
function toutRendre(){rendreRessourcesRetenues();rendreQuest();rendrePhases();rendreMode();rendreNotes();rendreReperes();rendreAlertes();rendreFiches();rendreChips()}

/* ---- enregistrement ---- */
function statut(txt,classe){
  const s=$('#cbStatut');s.textContent=txt;s.className='cb-statut '+(classe||'');
  // le sous-titre peut être coupé : un échec s'affiche toujours en entier
  let b=$('#cbNonEnr');
  if(classe==='erreur'){
    if(!b){b=document.createElement('div');b.id='cbNonEnr';b.className='cb-non-enr';b.setAttribute('role','alert');document.body.appendChild(b)}
    if(b.textContent!==txt)b.textContent=txt;
  }else if(b&&classe!=='attente')b.remove();
}
function copieLocale(){
  try{const c=charge();delete c.reperes;
    if('mode' in c)c.consentementAt=state.consentementAt;
    if(c.reperes_modifies)c.manuels=state.manuels;
    localStorage.setItem(CLE_ONGLET,JSON.stringify({...c,pending:true}))}catch(e){}
}
function charge(){
  const etat=reperesEtat(), reperes={}, d=photo(), c=confirme;
  Object.entries(etat).forEach(([k,v])=>reperes[k]={coche:v.coche,source:v.source});
  const env={consultation_id:CID,nb:state.notes.length,supprimees:state.supprimees,debut:state.debut,reperes,reperes_modifies:d.manuels!==c.manuels,
    notes:state.notes.filter(n=>d.notes[n.id]!==c.notes[n.id]).map(n=>c.notes[n.id]===undefined?n:{...n,avant:(JSON.parse(c.notes[n.id])||{}).texte})};
  if(d.mode!==c.mode||d.consentement!==c.consentement){env.mode=state.mode;env.consentement=!!state.consentement}
  if(d.fiches!==c.fiches)env.fiches=state.fiches;
  if(d.ressources!==c.ressources)env.ressources=state.ressources;
  if(d.phase!==c.phase)env.phase=state.phase;
  return env;
}
function modifie(immediat){
  rev++;copieLocale();statut('Modifications non enregistrées…','attente');
  clearTimeout(relance);
  if(immediat)enregistrer();else relance=setTimeout(enregistrer,1500);
}
async function enregistrer(){
  if(enCours){await enCours;if(rev===revEnregistree)return true}
  if(rev===revEnregistree)return true;
  const revEnvoyee=rev, supprEnvoyees=[...state.supprimees], photoEnvoyee=photo(), corps=JSON.stringify(charge());
  statut('Enregistrement…','attente');
  enCours=(async()=>{
    try{
      const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-consultation-beta'},body:corps});
      const d=await r.json().catch(()=>null);
      if(!r.ok||!d||!d.ok)throw new Error(d&&d.erreur?d.erreur:(r.redirected||!d?'Session expirée ? Reconnectez-vous dans un autre onglet.':'Erreur '+r.status));
      revEnregistree=Math.max(revEnregistree,revEnvoyee);
      state.supprimees=state.supprimees.filter(id=>!supprEnvoyees.includes(id));
      confirme=photoEnvoyee;
      if(rev===revEnvoyee){ // rien changé ici entre-temps : on reprend ce qu'un autre onglet a pu modifier
        if(d.mode&&MODES[d.mode])state.mode=d.mode;
        state.consentement=!!d.consentement_at||(!!state.consentement&&!(MODES[state.mode]||[])[1]);
        if(Array.isArray(d.notes)){state.notes=d.notes;rendreNotes();rendreReperes();rendreAlertes()}
        confirme=photo();
      }
      state.consentementAt=d.consentement_at;
      suggestions=d.suggestions||suggestions;
      if(d.questionnaires){QUEST=d.questionnaires;rendreQuest()}
      if(rev===revEnregistree){try{[CLE,CLE_ONGLET,...copiesReprises.splice(0)].forEach(k=>localStorage.removeItem(k))}catch(e){}statut('✓ Enregistré à '+d.enregistre_a)}
      else copieLocale();
      rendreMode();rendreFiches();if(typeof remplirFichesVisio==='function'&&$('#cbVisio')&&!vFicheMontree)remplirFichesVisio();
      return true;
    }catch(e){
      statut('⚠ Non enregistré — notes gardées sur cet appareil. '+(e instanceof TypeError?'Pas de connexion.':(e.message||'')),'erreur');
      clearTimeout(relance);relance=setTimeout(enregistrer,10000);
      return false;
    }finally{enCours=null}
  })();
  return enCours;
}
setInterval(()=>{if(rev!==revEnregistree&&!enCours)enregistrer()},20000);
function envoiDeSortie(){
  if(rev===revEnregistree)return;
  copieLocale();
  try{fetch(API,{method:'POST',keepalive:true,credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-consultation-beta'},body:JSON.stringify(charge())})}catch(e){}
}
document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='hidden')envoiDeSortie()});
window.addEventListener('pagehide',envoiDeSortie);
window.addEventListener('beforeunload',e=>{if(!depart&&(rev!==revEnregistree||visio)){e.preventDefault();e.returnValue=''}});
window.addEventListener('online',()=>enregistrer());

/* ---- interactions ---- */
function ajouterNote(){
  const ta=$('#cbSaisie'), texte=ta.value.trim();
  if(!texte)return;
  voixId=null;
  demarrerSeance();
  state.notes.push({id:'n'+Date.now().toString(36)+Math.random().toString(36).slice(2,6),t:maintenant(),texte,theme,phase:phaseCourante()});
  ta.value='';theme='';ajusterSaisie();garderSaisie();
  const fil=$('#cbFil');rendreNotes();fil.scrollTop=fil.scrollHeight;rendreReperes();rendreAlertes();rendreChips();
  ta.focus();
  modifie(true);
}
function ajusterSaisie(){const ta=$('#cbSaisie');ta.style.height='auto';ta.style.height=Math.min(ta.scrollHeight,160)+'px'}
// Texte en cours de frappe : gardé sur l'appareil si la page est quittée, rendu à la réouverture
function garderSaisie(){try{const v=$('#cbSaisie').value;v.trim()?localStorage.setItem(CLE+':saisie',v):localStorage.removeItem(CLE+':saisie')}catch(e){}}
try{const v=localStorage.getItem(CLE+':saisie');if(v&&!$('#cbSaisie').value){$('#cbSaisie').value=v;ajusterSaisie()}}catch(e){}
$('#cbSaisie').addEventListener('input',()=>{ajusterSaisie();garderSaisie()});
$('#cbSaisie').addEventListener('keydown',e=>{if(e.key==='Enter'&&!e.shiftKey&&!e.isComposing){e.preventDefault();ajouterNote()}});
$('#cbAjouter').addEventListener('click',ajouterNote);
$('#cbMicro').addEventListener('click',()=>ecoute?arreterMicro():demarrerMicro());
$('#cbChips').addEventListener('click',e=>{const b=e.target.closest('[data-theme]');if(!b)return;theme=theme===b.dataset.theme?'':b.dataset.theme;rendreChips();$('#cbSaisie').focus()});
$('#cbFil').addEventListener('click',e=>{
  const div=e.target.closest('.cb-note');if(!div)return;
  const note=state.notes.find(n=>n.id===div.dataset.id);if(!note)return;
  if(e.target.closest('[data-cle]')){note.cle=!note.cle;rendreNotes();modifie(true);return}
  if(e.target.closest('[data-qui]')){
    note.qui=note.qui==='naturo'?'cliente':'naturo';
    if(note.id===voixId)voixId=null; // la suite repart dans une nouvelle note
    rendreNotes();rendreReperes();rendreAlertes();modifie(true);return;
  }
  if(e.target.closest('[data-suppr]')){
    if(!confirm('Supprimer cette note ?'))return;
    state.notes=state.notes.filter(n=>n.id!==note.id);state.supprimees.push(note.id);
    rendreNotes();rendreReperes();rendreAlertes();modifie(true);
  }else if(e.target.closest('[data-modif]')){
    if(edition&&edition!==note.id){validerEdition();rendreNotes()} // l'autre note en cours est gardée
    edition=note.id;
    const cible=[...document.querySelectorAll('#cbFil .cb-note')].find(d=>d.dataset.id===note.id);
    if(cible)ouvrirEdition(cible,note.texte).focus();
  }else if(e.target.closest('[data-ok]')){
    validerEdition();
    rendreNotes();rendreReperes();rendreAlertes();
  }else if(e.target.closest('[data-annuler]')){edition=null;rendreNotes()}
});
$('#cbReperes').addEventListener('change',e=>{
  const k=e.target.dataset.repere;if(!k)return;
  const auto=reperesEtat()[k].auto;
  if(e.target.checked===auto)delete state.manuels[k];else state.manuels[k]=e.target.checked; // revient en automatique s'il rejoint le calcul
  rendreReperes();modifie(false);
});
$('#cbModes').addEventListener('click',e=>{
  const b=e.target.closest('[data-mode]');if(!b||b.dataset.mode===state.mode)return;
  state.mode=b.dataset.mode;state.consentement=false;state.consentementAt=null; // un autre mode demande un nouvel accord
  rendreMode();modifie(true);
});
$('#cbAccord').addEventListener('change',e=>{state.consentement=e.target.checked;state.consentementAt=e.target.checked?maintenant():null;rendreMode();modifie(true)});
function basculerFiche(nom){
  state.fiches=state.fiches.includes(nom)?state.fiches.filter(n=>n!==nom):[...state.fiches,nom];
  rendreFiches();modifie(true);
}
$('#cbFiches').addEventListener('click',e=>{const b=e.target.closest('[data-fiche]');if(b)basculerFiche(b.dataset.fiche)});
/* ---- recherche d'une autre fiche (synonymes, fautes de frappe) ---- */
const FICHES=<?= json_encode(array_map(fn($f) => ['nom' => $f['nom'], 'sys' => trim(preg_replace('/^Système\s+/u', '', (string)($f['systeme'] ?? ''))), 'desc' => (fn($d) => mb_strlen($d) > 400 ? rtrim(mb_substr($d, 0, 400)) . '…' : $d)(trim((string)($f['description'] ?? '')))], getFichesPathologies()), $jsonOpts) ?>;
const FICHES_NOMS=FICHES.map(f=>f.nom), FICHE_PAR_NOM=Object.fromEntries(FICHES.map(f=>[f.nom,f]));
const RECH_API=<?= json_encode(url('recherche-api'), $jsonOpts) ?>;
const sansAccent=t=>String(t).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
/** Noms de fiches correspondant à la recherche, les plus pertinents d'abord. */
async function trouverFiches(q){
  try{
    const u=new URL(RECH_API,location.href);
    Object.entries({quoi:'chercher',q,types:'fiche',max:'40',consultation_id:CID}).forEach(([k,v])=>u.searchParams.set(k,v));
    const d=await fetch(u,{credentials:'same-origin'}).then(r=>r.json());
    if(d&&Array.isArray(d.resultats))return [...new Set(d.resultats.map(r=>r.nom).filter(n=>FICHE_PAR_NOM[n]))];
  }catch(e){}
  const m=sansAccent(q);
  return FICHES_NOMS.filter(n=>sansAccent(n+' '+FICHE_PAR_NOM[n].desc).includes(m));
}
const boutonFiche=nom=>{const on=state.fiches.includes(nom);return `<button type="button" class="btn ${on?'btn-primary':'btn-secondary'} btn-sm" data-fiche="${esc(nom)}">${on?'Retenue ✓':'Retenir'}</button>`};
let ficheRes=[],ficheMinuteur=null,ficheReq=0;
function rendreFicheRes(){
  const q=$('#cbFicheQ').value.trim(), vus=ficheRes.slice(0,4);
  $('#cbFicheRes').innerHTML=!q?'':ficheRes.length?vus.map(nom=>`<div class="cb-fiche${state.fiches.includes(nom)?' on':''}"><span>${esc(nom)}<small>${esc(FICHE_PAR_NOM[nom].sys)}</small></span>${boutonFiche(nom)}</div>`).join('')
    +(ficheRes.length>4?`<button type="button" class="cb-fparcourir" data-plus>Voir les ${ficheRes.length} résultats</button>`:'')
    :'<p class="cb-vide">Aucune fiche trouvée. Essayez un autre mot, ou parcourez toutes les fiches.</p>';
}
async function chercherFiche(){
  const q=$('#cbFicheQ').value.trim(), n=++ficheReq;
  if(q.length<2){ficheRes=[];rendreFicheRes();return}
  const r=await trouverFiches(q);
  if(n!==ficheReq)return;
  ficheRes=r;rendreFicheRes();
}
$('#cbFicheQ').addEventListener('input',()=>{clearTimeout(ficheMinuteur);ficheMinuteur=setTimeout(chercherFiche,220)});
$('#cbFicheQ').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();const b=$('#cbFicheRes [data-fiche]');if(b&&!state.fiches.includes(b.dataset.fiche))b.click()}if(e.key==='Escape'){e.target.value='';ficheRes=[];rendreFicheRes()}});
$('#cbFicheRes').addEventListener('click',e=>{
  if(e.target.closest('[data-plus]')){ouvrirFiches($('#cbFicheQ').value.trim());return}
  const b=e.target.closest('[data-fiche]');if(!b)return;basculerFiche(b.dataset.fiche);rendreFicheRes()});
/* fenêtre « Choisir des fiches » : recherche, filtre par système, aperçu */
const dlg=$('#cbFicheDlg');
let fdSys='', fdNoms=FICHES_NOMS.slice(), fdReq=0, fdMinuteur=null;
const SYSTEMES=[...new Set(FICHES.map(f=>f.sys).filter(Boolean))].sort((a,b)=>FICHES.filter(f=>f.sys===b).length-FICHES.filter(f=>f.sys===a).length);
function rendreFd(){
  const q=$('#cbFdQ').value.trim();
  $('#cbFdSys').innerHTML=[['','Toutes'],...SYSTEMES.map(x=>[x,x])].map(([v,l])=>`<button type="button" data-sys="${esc(v)}" class="${fdSys===v?'on':''}">${esc(l.charAt(0).toUpperCase()+l.slice(1))}</button>`).join('');
  let noms=q?fdNoms:FICHES_NOMS.slice().sort((a,b)=>a.localeCompare(b,'fr'));
  if(fdSys)noms=noms.filter(n=>FICHE_PAR_NOM[n].sys===fdSys);
  const nbRet=state.fiches.length;
  $('#cbFdNb').textContent=`${noms.length} fiche${noms.length>1?'s':''}${q?' trouvée'+(noms.length>1?'s':''):''}${nbRet?` · ${nbRet} retenue${nbRet>1?'s':''}`:''}`;
  $('#cbFdListe').innerHTML=noms.length?noms.map(n=>{const f=FICHE_PAR_NOM[n];
    return `<div class="cb-fd${state.fiches.includes(n)?' on':''}"><div><b>${esc(n)}</b>${f.sys?`<em>${esc(f.sys)}</em>`:''}${f.desc?`<p>${esc(f.desc)}</p>${f.desc.length>110?'<button type="button" class="cb-fd-plus">Lire la suite</button>':''}`:''}</div>${boutonFiche(n)}</div>`}).join('')
    :`<p class="cb-vide">Aucune fiche${fdSys?' dans ce système':''}. Essayez un autre mot${fdSys?' ou « Toutes »':''}.</p>`;
}
async function chercherFd(){
  const q=$('#cbFdQ').value.trim(), n=++fdReq;
  fdNoms=q.length>=2?await trouverFiches(q):FICHES_NOMS.slice();
  if(n===fdReq)rendreFd();
}
function ouvrirFiches(q){
  $('#cbFdQ').value=q||'';fdSys='';
  if(typeof dlg.showModal==='function')dlg.showModal();else dlg.setAttribute('open','');
  chercherFd();setTimeout(()=>$('#cbFdQ').focus(),30);
}
function fermerFiches(){if(dlg.open){typeof dlg.close==='function'?dlg.close():dlg.removeAttribute('open')}rendreFicheRes()}
$('#cbFicheTout').addEventListener('click',()=>ouvrirFiches($('#cbFicheQ').value.trim()));
$('#cbFdQ').addEventListener('input',()=>{clearTimeout(fdMinuteur);fdMinuteur=setTimeout(chercherFd,220)});
dlg.addEventListener('click',e=>{
  if(e.target===dlg||e.target.closest('[data-fermer]')){fermerFiches();return}
  const s=e.target.closest('[data-sys]');if(s){fdSys=s.dataset.sys;rendreFd();return}
  const p=e.target.closest('.cb-fd-plus');if(p){const c=p.closest('.cb-fd');c.classList.toggle('ouvert');p.textContent=c.classList.contains('ouvert')?'Réduire':'Lire la suite';return}
  const b=e.target.closest('[data-fiche]');if(b){basculerFiche(b.dataset.fiche);const c=b.closest('.cb-fd'),on=state.fiches.includes(b.dataset.fiche);c.classList.toggle('on',on);b.outerHTML=boutonFiche(b.dataset.fiche);const nbRet=state.fiches.length;$('#cbFdNb').textContent=$('#cbFdNb').textContent.replace(/ · \d+ retenues?$/,'')+(nbRet?` · ${nbRet} retenue${nbRet>1?'s':''}`:'')}
});
dlg.addEventListener('close',rendreFicheRes);
async function finir(avecIa){
  if(gardeVisio(()=>finir(avecIa)))return;
  if(avecIa&&PHV_EXISTE&&!confirm("Cette consultation a déjà un PHV : le brouillon de l'IA remplacera son contenu. Continuer ?"))return;
  if(ecoute)arreterMicro();
  ajouterNote(); // texte encore dans le champ, pas « ajouté » : il part avec le reste
  const b=$(avecIa?'#cbFinirIa':'#cbFinir'), texte=b.textContent;b.disabled=true;b.textContent='Enregistrement…';
  clearTimeout(relance);
  const ok=await enregistrer();
  if(!ok||rev!==revEnregistree){
    b.disabled=false;b.textContent=texte;
    alert("Les notes n'ont pas pu être enregistrées sur le serveur (connexion ?). Elles restent gardées sur cet appareil : réessayez dans un instant.");
    return;
  }
  $('#cbFinIa').value=avecIa?'1':'0';
  if(avecIa)$('#cbAttente').style.display='flex';
  depart=true;$('#cbFinForm').dispatchEvent(new CustomEvent('envoi-direct'));$('#cbFinForm').submit();
  // Filet de sécurité : si le serveur ne répond pas, on ne reste pas bloqué
  setTimeout(()=>{
    if(avecIa)return; // l'IA peut prendre jusqu'à une minute (écran d'attente)
    depart=false;b.disabled=false;b.textContent=texte;
    statut('Le serveur met du temps à répondre. Vos notes sont enregistrées : réessayez, ou ouvrez le PHV directement.','erreur');
    if(confirm("Le serveur met du temps à répondre.\n\nVos notes sont bien enregistrées. Ouvrir le PHV directement ?"))location.href=PHV_URL;
  },15000);
}
$('#cbFinir').addEventListener('click',()=>finir(false));
if(IA_BROUILLON)$('#cbFinirIa').addEventListener('click',()=>finir(true));
if(IA){
  $('#cbQuestionsBtn').addEventListener('click',async()=>{
    const b=$('#cbQuestionsBtn');b.disabled=true;b.textContent='Réflexion…';
    const zone=$('#cbQuestions');
    try{
      if(!(await enregistrer()))throw new Error("notes pas encore enregistrées (connexion ?).");
      const r=await fetch(API,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-Requested-With':'phv-consultation-beta'},body:JSON.stringify({...charge(),action:'questions'})});
      const d=await r.json().catch(()=>null);
      if(!r.ok||!d||!d.ok)throw new Error(d&&d.erreur?d.erreur:'erreur '+r.status);
      if(d.erreur_ia)throw new Error(d.erreur_ia);
      const libelle=Object.fromEntries(REPERES.map(x=>[x.cle,x.label]));
      zone.innerHTML=(d.questions||[]).map(q=>`<div class="cb-fiche" style="display:block"><span>${esc(q.question)}</span>
        <small>${q.repere?esc(libelle[q.repere]||'')+' · ':''}${esc(q.pourquoi)}</small>
        <button type="button" class="btn btn-secondary btn-sm" style="margin-top:.35rem" data-q="${esc(q.question)}" data-r="${esc(q.repere)}">Noter la réponse</button></div>`).join('')||'<p class="text-sm text-muted">Aucune question proposée.</p>';
    }catch(e){
      zone.innerHTML=`<p class="text-sm" style="color:#9b1c1c;margin:0">${esc(e.message||'Erreur')}</p>`;
    }finally{b.disabled=!!iaRaison();b.textContent='Suggérer d\'autres questions'}
  });
  $('#cbQuestions').addEventListener('click',e=>{
    const b=e.target.closest('[data-q]');if(!b)return;
    theme=REPERES.some(x=>x.cle===b.dataset.r&&x.raccourci)?b.dataset.r:'';rendreChips();
    const ta=$('#cbSaisie');ta.value=b.dataset.q+' → ';ajusterSaisie();ta.focus();ta.setSelectionRange(ta.value.length,ta.value.length);
  });
}
/* ---- écran large : une seule hauteur d'écran, cartes regroupées en onglets ---- */
const appEl=$('.cb-app'),grille=$('.cb-grid'),ongletsG=$('[data-tabs="gauche"]'),cartesG=['cbCtxCard','cbQuestCard','cbPrecCard'].map(id=>document.getElementById(id)).filter(Boolean);
function majEcran(){
  document.body.classList.remove('cb-large');
  const on=innerWidth>=900&&innerHeight>=560&&appEl.clientWidth>=960;
  if(on){document.body.classList.add('cb-large');appEl.style.setProperty('--cb-haut',Math.max(0,appEl.getBoundingClientRect().top+scrollY)+'px')}
  // en visio : la vidéo et les repères à gauche ; fiche, questionnaire et séance précédente dans l'onglet « Cliente » à droite
  const dedans=on&&grille.classList.contains('visio'), cliente=$('#cbCliente');
  if(cliente){
    if(dedans&&cartesG[0]&&cartesG[0].parentNode!==cliente)cartesG.forEach(c=>cliente.append(c));
    if(!dedans&&cartesG[0]&&cartesG[0].parentNode===cliente)cartesG.forEach(c=>ongletsG.append(c));
    $('#cbClienteCard').hidden=!dedans;
  }
  document.querySelectorAll('[data-tabs]').forEach(rendreOnglets);
}
function rendreOnglets(bloc){
  let liste=bloc.querySelector(':scope>.cb-tablist');
  if(!liste){liste=document.createElement('div');liste.className='cb-tablist';liste.setAttribute('role','tablist');bloc.prepend(liste)}
  const panneaux=[...bloc.querySelectorAll(':scope>.card[data-onglet]')],visibles=panneaux.filter(p=>!p.hidden);
  const nbAlertes=document.querySelectorAll('#cbAlertes .cb-alerte').length;
  if(bloc.dataset.tabs==='droite'&&nbAlertes>(+bloc.dataset.nbAlertes||0))bloc.dataset.actif='cbAlertesCard';
  if(bloc.dataset.tabs==='droite')bloc.dataset.nbAlertes=nbAlertes;
  let actif=visibles.find(p=>p.id===bloc.dataset.actif)||visibles[0];
  panneaux.forEach(p=>{p.classList.toggle('actif',p===actif);p.setAttribute('role','tabpanel')});
  const html=visibles.map(p=>`<button type="button" role="tab" data-onglet-de="${p.id}" aria-controls="${p.id}" aria-selected="${p===actif}">${esc(p.dataset.onglet)}${p.id==='cbAlertesCard'&&nbAlertes?`<b>${nbAlertes}</b>`:''}</button>`).join('');
  if(liste.innerHTML!==html)liste.innerHTML=html;
}
document.querySelectorAll('[data-tabs]').forEach(bloc=>{
  bloc.addEventListener('click',e=>{const b=e.target.closest('.cb-tablist button');if(!b)return;bloc.dataset.actif=b.dataset.ongletDe;rendreOnglets(bloc)});
  new MutationObserver(ms=>{if(ms.some(m=>!m.target.closest('.cb-tablist')))rendreOnglets(bloc)}).observe(bloc,{subtree:true,childList:true,attributes:true,attributeFilter:['hidden']});
});
new MutationObserver(majEcran).observe(grille,{attributes:true,attributeFilter:['class']});
addEventListener('resize',majEcran);
// le texte de l'accord s'ouvre tant que la transcription est choisie sans accord ; il se referme en touchant ailleurs
if(state.mode==='transcription'&&!state.consentement)$('#cbAide').open=true;
document.addEventListener('click',e=>{if(!e.target.closest('#cbAide'))$('#cbAide').open=false});
function appliquerFocus(on){document.body.classList.toggle('cb-focus',on);$('#cbFocus').textContent=on?'Afficher le menu':'Plein écran';try{localStorage.setItem('phv-cb-focus',on?'1':'0')}catch(e){}majEcran()}
$('#cbFocus').addEventListener('click',()=>appliquerFocus(!document.body.classList.contains('cb-focus')));
function appliquerSimple(on){document.body.classList.toggle('cb-simple',on);const b=$('#cbOutils');b.textContent=on?"Plus d'outils":'Vue simple';b.setAttribute('aria-pressed',on?'false':'true');b.title=on?'Afficher aussi les repères, le questionnaire et la séance précédente':'Revenir à l\'écran simple : notes et fiches';try{localStorage.setItem('phv-cb-simple',on?'1':'0')}catch(e){}majEcran()}
$('#cbOutils').addEventListener('click',()=>appliquerSimple(!document.body.classList.contains('cb-simple')));
appliquerSimple((()=>{try{return localStorage.getItem('phv-cb-simple')!=='0'}catch(e){return true}})());
appliquerFocus((()=>{try{return localStorage.getItem('phv-cb-focus')!=='0'}catch(e){return true}})());

{const n=state.notes.find(x=>x.phase&&x.phase===state.phase);state.debutPhase=n?new Date(n.t.replace(' ','T')).getTime():null}
toutRendre();
$('#cbFil').scrollTop=$('#cbFil').scrollHeight;
if(rev!==revEnregistree){statut('Reprise des notes gardées sur cet appareil…','attente');enregistrer()}
})();
</script>
