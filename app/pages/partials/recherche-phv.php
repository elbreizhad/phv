<?php
/**
 * Carte « Rechercher et insérer » du PHV : une seule recherche dans toute la
 * bibliothèque (ressources, fiches pathologies, protocoles, recettes, modèles,
 * produits), lecture de l'élément et insertion dans la bonne section.
 * Variables attendues : $rqConsultId (int), $rqSections (clé de section => libellé),
 * $rqRappels (éléments retenus en séance : [type, cle, nom], rappelés tant qu'ils ne sont pas dans le PHV).
 * Fonctions de la page : window.phvInserer(section, texte) -> nb de lignes,
 * window.phvAjouterFiche(nom), window.phvAjouterProduit(id) -> bool.
 */
?>
<script src="<?= APP_URL ?>/assets/js/fiche-modal.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/fiche-modal.js') ?: time() ?>"></script>
<style>
.rq-rappels{background:#fdf8f4;border:1px solid #f0d9c8;border-radius:8px;padding:.5rem .6rem;margin-bottom:.6rem;font-size:.82rem}
.rq-rappels strong{display:block;color:#a85a3a;font-size:.8rem;margin-bottom:.25rem}
.rq-rappels ul{list-style:none;margin:0;padding:0}
.rq-rappels li{display:flex;align-items:center;gap:.4rem;padding:.2rem 0}
.rq-rappels li button{border:0;background:none;padding:0;cursor:pointer;color:#2d5a3d;text-decoration:underline;text-align:left;font:inherit}
.rq-rappels li .rq-etat{flex:none;width:1.1rem;text-align:center}
.rq-rappels li.fait{color:#6b7280}.rq-rappels li.fait button{color:#6b7280;text-decoration:none}
.rq-types{display:flex;flex-wrap:wrap;gap:.3rem;margin:.5rem 0 .2rem}
.rq-types button{border:1px solid #e0dacd;background:#fff;border-radius:999px;padding:.2rem .6rem;font-size:.76rem;cursor:pointer;color:#4a5240}
.rq-types button.on{background:#2d5a3d;border-color:#2d5a3d;color:#fff}
.rq-types button small{opacity:.7;margin-left:.2rem}
.rq-res{list-style:none;margin:.45rem 0 0;padding:0;max-height:300px;overflow:auto}
.rq-res li{padding:.4rem .5rem;border-radius:6px;cursor:pointer;display:flex;align-items:baseline;gap:.45rem;font-size:.85rem;line-height:1.3}
.rq-res li:hover,.rq-res li:focus,.rq-res li.on{background:#f1f5ef;outline:none}
.rq-res li.vide{cursor:default;color:#6b7280}
.rq-res .rq-nom{flex:1;min-width:0}
.rq-res .rq-nom small{display:block;color:#6b7280;font-size:.75rem}
.rq-badge{flex:none;font-size:.68rem;padding:.08rem .4rem;border-radius:4px;background:#eef2ea;color:#4a6741;white-space:nowrap}
.rq-badge.fiche{background:#eef1fb;color:#3f4f8f}.rq-badge.protocole{background:#f6effa;color:#6b3f8f}
.rq-badge.recette{background:#fdf3e7;color:#8a5a1c}.rq-badge.modele{background:#f1f1f1;color:#4b5563}.rq-badge.produit{background:#e9f5f6;color:#1f6470}
.rq-detail{margin-top:.55rem;border:1px solid #e5e0d8;border-radius:8px;padding:.65rem .75rem;font-size:.82rem}
.rq-detail h4{margin:0;font-size:.95rem;flex:1}
.rq-tete{display:flex;gap:.5rem;align-items:flex-start}
.rq-agrandir{flex:none;border:1px solid #e0dacd;background:#fff;border-radius:6px;font-size:.75rem;padding:.15rem .45rem;cursor:pointer;color:#4a5240}
.rq-detail .rq-info{color:#6b7280;font-size:.78rem;margin-bottom:.35rem}
.rq-detail .rq-blocs{max-height:300px;overflow:auto;margin-top:.4rem}
.rq-detail .rq-bloc{margin-top:.45rem}.rq-detail .rq-bloc b{display:block;font-size:.72rem;text-transform:uppercase;letter-spacing:.03em;color:#4a6741}
.rq-detail .rq-bloc div{white-space:pre-wrap;color:#374151}
.rq-ins{display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-top:.5rem}
.rq-ins select{flex:1;min-width:150px;font-size:.82rem;padding:.3rem .4rem}
.rq-apercu{margin-top:.4rem;font-size:.78rem;color:#4b5563;background:#faf8f4;border-radius:6px;padding:.4rem .5rem;white-space:pre-wrap}
.rq-source{margin-top:.5rem;font-size:.76rem;color:#6b7280}.rq-source.vide{color:#9a6b12;font-style:italic}
</style>
<div class="card" id="rqCarte"><div class="card-header"><h3>Rechercher et insérer</h3></div><div class="card-body">
    <?php if (!empty($rqRappels)): ?>
    <div class="rq-rappels" id="rqRappels"><strong>Noté en séance — à ajouter au PHV</strong><ul></ul></div>
    <?php endif; ?>
    <input type="search" id="rqQ" class="form-control" placeholder="Plante, trouble, recette, protocole, produit…" autocomplete="off" aria-label="Rechercher dans la bibliothèque">
    <div class="rq-types" id="rqTypes" role="group" aria-label="Filtrer par type"></div>
    <ul class="rq-res" id="rqRes" aria-live="polite"></ul>
    <div class="rq-detail" id="rqDetail" hidden></div>
</div></div>
<script>
(()=>{
const API=<?= json_encode(url('recherche-api')) ?>,CID=<?= (int)$rqConsultId ?>,SECTIONS=<?= json_encode($rqSections, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
const RAPPELS=<?= json_encode(array_values($rqRappels ?? []), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
const TYPES={'':'Tout',ressource:'Ressources',fiche:'Fiches pathologies',protocole:'Protocoles',recette:'Recettes',modele:'Modèles',produit:'Produits'};
const q=document.getElementById('rqQ'),res=document.getElementById('rqRes'),box=document.getElementById('rqDetail'),chips=document.getElementById('rqTypes');
const el=(tag,cls,txt)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!=null)n.textContent=txt;return n};
const get=async p=>{const u=new URL(API,location.href);for(const[k,v]of Object.entries(p))u.searchParams.set(k,v);u.searchParams.set('consultation_id',CID);return (await fetch(u,{credentials:'same-origin'})).json()};
let type='',nb={},minuteur,demande=0;
function rendreChips(){
  chips.replaceChildren();
  for(const[k,lib]of Object.entries(TYPES)){
    if(k&&!nb[k])continue;
    const b=el('button',k===type?'on':'',lib);b.type='button';b.setAttribute('aria-pressed',k===type);
    if(k)b.append(el('small','',nb[k]));
    b.addEventListener('click',()=>{type=k;rendreChips();chercher()});chips.append(b);
  }
}
async function chercher(){
  const v=q.value.trim(),n=++demande;
  if(!v&&!type){res.replaceChildren();if(!Object.keys(nb).length)get({quoi:'chercher',q:''}).then(d=>{if(d?.ok){nb=d.nb;rendreChips()}});return}
  const d=await get({quoi:'chercher',q:v,types:type,max:40}).catch(()=>null);if(n!==demande||!d?.ok)return;
  nb=d.nb;rendreChips();res.replaceChildren();
  if(!d.resultats.length){res.append(el('li','vide',v?'Rien trouvé. Essayez un autre mot (plante, trouble, symptôme…).':'Aucun élément.'));return}
  for(const r of d.resultats){
    const li=el('li');li.tabIndex=0;
    const nom=el('span','rq-nom');
    if(r.alerte){const p=el('span','mm-pastille '+r.alerte);p.title=r.alerte==='fort'?'Contre-indication possible pour ce client':'Précaution à vérifier';nom.append(p)}
    nom.append(r.nom);if(r.info)nom.append(el('small','',r.info));
    li.append(el('span','rq-badge '+r.type,r.type_lib),nom);
    const ouvrirIci=()=>{res.querySelectorAll('li.on').forEach(x=>x.classList.remove('on'));li.classList.add('on');ouvrir(r.type,r.cle)};
    li.addEventListener('click',ouvrirIci);li.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();ouvrirIci()}});
    res.append(li);
  }
}
q.addEventListener('input',()=>{clearTimeout(minuteur);minuteur=setTimeout(chercher,200)});
q.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();clearTimeout(minuteur);chercher()}
  if(e.key==='ArrowDown'){e.preventDefault();res.querySelector('li[tabindex]')?.focus()}});
res.addEventListener('keydown',e=>{const li=e.target.closest('li');if(!li)return;
  if(e.key==='ArrowDown'){e.preventDefault();li.nextElementSibling?.focus()}
  if(e.key==='ArrowUp'){e.preventDefault();(li.previousElementSibling||q).focus()}});

function selectSection(defaut){
  const s=el('select','form-control');s.setAttribute('aria-label','Section du PHV');
  for(const[k,lib]of Object.entries(SECTIONS)){const o=el('option','',lib);o.value=k;if(k===defaut)o.selected=true;s.append(o)}
  return s;
}
async function ouvrir(t,cle){
  const d=await get({quoi:'detail',type:t,cle}).catch(()=>null);if(!d?.ok)return;const f=d.detail;
  box.replaceChildren();box.hidden=false;
  const tete=el('div','rq-tete'),agr=el('button','rq-agrandir','⤢ Agrandir');agr.type='button';agr.title='Lire la fiche en grand';
  tete.append(el('h4','',f.nom),agr);box.append(tete,el('div','rq-info',f.type_lib+(f.info?' · '+f.info:'')));
  for(const a of f.alertes||[])box.append(el('div','mm-alerte '+a.niveau,(a.niveau==='fort'?'⚠ ':'ℹ ')+a.texte));
  const ins=el('div','rq-ins'),bouton=el('button','btn btn-primary btn-sm');bouton.type='button';
  const fort=(f.alertes||[]).filter(a=>a.niveau==='fort');
  const confirmer=()=>!fort.length||confirm('Contre-indication possible pour ce client :\n\n'+fort.map(a=>'• '+a.texte).join('\n')+'\n\nInsérer quand même ?');
  const secs=Object.entries(f.insertion||{});
  if(t==='produit'){
    bouton.textContent='Ajouter aux produits conseillés';
    bouton.addEventListener('click',()=>{bouton.textContent=window.phvAjouterProduit?.(f.produit_id)?'Ajouté aux produits ✓':'Produit indisponible'});
    ins.append(bouton);
  }else if(secs.length===1){
    // une seule section : la naturopathe peut choisir où l'insérer
    const [sec,texte]=secs[0],sel=selectSection(sec);
    bouton.textContent='Insérer';
    bouton.addEventListener('click',()=>{if(!confirmer())return;const n=window.phvInserer(sel.value,texte);bouton.textContent=n?`${n} ligne${n>1?'s':''} insérée${n>1?'s':''} ✓`:'Déjà dans le PHV'});
    sel.addEventListener('change',()=>{bouton.textContent='Insérer'});
    ins.append(el('span','text-sm text-muted','Dans'),sel,bouton);
  }else if(secs.length){
    bouton.textContent=t==='fiche'?'Ajouter la fiche et insérer ses conseils':'Insérer dans le PHV';
    bouton.addEventListener('click',()=>{
      if(t==='fiche')window.phvAjouterFiche?.(f.nom);
      let n=0;for(const[sec,texte]of secs)n+=window.phvInserer(sec,texte);
      bouton.textContent=n?`${n} ligne${n>1?'s':''} insérée${n>1?'s':''} ✓`:'Déjà dans le PHV';
    });
    ins.append(bouton,el('span','text-sm text-muted','dans : '+secs.map(([s])=>SECTIONS[s]||s).join(', ')));
  }else if(t==='fiche'){
    bouton.textContent='Ajouter la fiche';bouton.addEventListener('click',()=>{window.phvAjouterFiche?.(f.nom);bouton.textContent='Fiche ajoutée ✓'});ins.append(bouton);
  }
  if(ins.childNodes.length)box.append(ins);
  if(secs.length===1&&t!=='produit')box.append(el('div','rq-apercu',secs[0][1]));
  const blocs=el('div','rq-blocs');
  for(const b of f.blocs||[]){const x=el('div','rq-bloc');x.append(el('b','',b.titre),el('div','',b.texte));blocs.append(x)}
  if(blocs.childNodes.length)box.append(blocs);
  if(t==='ressource'||t==='fiche'){const s=el('div','rq-source'+(f.source?'':' vide'));if(f.source){s.append(el('b','','Source : '),f.source)}else s.textContent='Source non indiquée : fiche à vérifier avant de vous en servir.';box.append(s)}
  agr.addEventListener('click',()=>window.ficheModal({titre:f.nom,info:f.type_lib+(f.info?' · '+f.info:''),alertes:f.alertes,blocs:f.blocs,
    source:(t==='ressource'||t==='fiche')?(f.source||''):undefined,apercu:secs.length===1&&t!=='produit'?secs[0][1]:'',
    actions:ins.childNodes.length?[{label:bouton.textContent,run:()=>{bouton.click();return bouton.textContent}}]:[]}));
  box.scrollIntoView({block:'nearest',behavior:'smooth'});
}
/* ---- rappels : ce qui a été retenu en séance et n'est pas encore dans le PHV ---- */
const rappelsBox=document.getElementById('rqRappels');
function manquants(){return RAPPELS.filter(r=>!window.phvDejaDansPhv?.(r.type,r.nom))}
function rendreRappels(){
  if(!rappelsBox)return;
  const ul=rappelsBox.querySelector('ul');ul.replaceChildren();
  for(const r of RAPPELS){
    const fait=!!window.phvDejaDansPhv?.(r.type,r.nom),li=el('li',fait?'fait':'');
    const etat=el('span','rq-etat',fait?'✓':'○');etat.title=fait?'Déjà dans le PHV':'Pas encore dans le PHV';
    const b=el('button','',r.nom.replace(/\s*\(.*$/,''));b.type='button';b.addEventListener('click',()=>ouvrir(r.type,r.cle));
    li.append(etat,b,el('span','rq-badge '+r.type,r.type==='fiche'?'Fiche':'Ressource'));ul.append(li);
  }
  const reste=manquants().length;
  rappelsBox.querySelector('strong').textContent=reste?`Noté en séance — ${reste} à ajouter au PHV`:'Noté en séance — tout est dans le PHV ✓';
}
if(rappelsBox){
  let m;document.addEventListener('input',e=>{if(e.target.closest('#pbForm')){clearTimeout(m);m=setTimeout(rendreRappels,400)}});
  document.addEventListener('click',()=>setTimeout(rendreRappels,50));
  setTimeout(rendreRappels,0);
  // rappel à l'enregistrement (une fois par PHV et par onglet)
  const cleRappel='phv-rappel-'+location.search;let rappele=false;try{rappele=sessionStorage.getItem(cleRappel)==='1'}catch(e){}
  document.getElementById('pbForm')?.addEventListener('submit',e=>{
    const reste=manquants();if(rappele||!reste.length)return;rappele=true;try{sessionStorage.setItem(cleRappel,'1')}catch(e){}
    if(!confirm('Noté en séance mais pas encore dans le PHV :\n\n'+reste.map(r=>'• '+r.nom).join('\n')+'\n\nEnregistrer quand même ?')){e.preventDefault();rappelsBox.scrollIntoView({block:'center',behavior:'smooth'})}
  });
}
chercher();
})();
</script>
