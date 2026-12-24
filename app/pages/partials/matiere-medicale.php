<?php
/**
 * Carte « Matière médicale » : recherche, fiche, alertes pour la cliente.
 * Variables attendues : $mmConsultId (int), $mmInsertion (bool : bouton
 * « Insérer dans le PHV », qui appelle window.mmInserer(texte)),
 * $mmVerifier (bool : contrôle du programme, qui appelle window.mmTextePhv()).
 */
$mmInsertion = $mmInsertion ?? false;
$mmVerifier = $mmVerifier ?? false;
$mmRetenir = $mmRetenir ?? false; // bouton « Retenir pour le PHV » (écran de séance : window.mmRetenir)
$mmRecherche = $mmRecherche ?? true; // false : seulement le contrôle du programme
?>
<script src="<?= APP_URL ?>/assets/js/fiche-modal.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/fiche-modal.js') ?: time() ?>"></script>
<style>
.mm-res{list-style:none;margin:.4rem 0 0;padding:0;max-height:240px;overflow:auto}
.mm-res li{padding:.35rem .5rem;border-radius:6px;cursor:pointer;display:flex;justify-content:space-between;gap:.5rem;font-size:.85rem}
.mm-res li:hover,.mm-res li:focus{background:#f1f5ef;outline:none}
.mm-res small{color:#6b7280;white-space:nowrap}
.mm-pastille{display:inline-block;width:.6rem;height:.6rem;border-radius:50%;margin-right:.35rem;vertical-align:middle}
.mm-pastille.fort{background:#c2410c}.mm-pastille.info{background:#d4a017}
.mm-fiche{margin-top:.5rem;border:1px solid #e5e0d8;border-radius:8px;padding:.6rem .7rem;font-size:.82rem;max-height:420px;overflow:auto}
.mm-fiche h4{margin:0 0 .15rem;font-size:.95rem;flex:1}
.mm-tete{display:flex;gap:.5rem;align-items:flex-start}
.mm-agrandir{flex:none;border:1px solid #e0dacd;background:#fff;border-radius:6px;font-size:.75rem;padding:.15rem .45rem;cursor:pointer;color:#4a5240}
.mm-fiche .mm-bloc{margin-top:.45rem}.mm-fiche .mm-bloc b{display:block;font-size:.75rem;text-transform:uppercase;letter-spacing:.03em;color:#4a6741}
.mm-fiche .mm-bloc div{white-space:pre-wrap;color:#374151}
.mm-source{margin-top:.6rem;padding-top:.45rem;border-top:1px solid #ece6dc;font-size:.78rem;color:#6b7280}
.mm-source.vide{color:#9a6b12;font-style:italic}
.mm-retenues{background:#f3f7f0;border:1px solid #d9e5d2;border-radius:8px;padding:.45rem .55rem;margin-bottom:.55rem;font-size:.8rem;display:flex;flex-wrap:wrap;gap:.3rem;align-items:center}
.mm-retenues[hidden]{display:none}
.mm-retenues strong{width:100%;font-size:.75rem;color:#2d5a3d}
.mm-ret{background:#fff;border:1px solid #d9e5d2;border-radius:999px;padding:.1rem .2rem .1rem .55rem;display:inline-flex;align-items:center;gap:.15rem}
.mm-ret button{border:0;background:none;cursor:pointer;color:#6b7280;font-size:.75rem;padding:0 .25rem}
.mm-alerte{border-radius:6px;padding:.4rem .55rem;margin-top:.35rem;font-size:.8rem}
.mm-alerte.fort{background:#fff1eb;color:#9a3412;border:1px solid #fbc9b3}
.mm-alerte.info{background:#fffbeb;color:#854d0e;border:1px solid #fde68a}
</style>
<div class="card" id="mmCarte" data-onglet="Ressources"><div class="card-header"><h3><?= $mmRecherche ? 'Ressources' : 'Vérifier le programme' ?></h3></div><div class="card-body">
    <?php if ($mmRecherche): ?>
    <p class="text-sm text-muted" style="margin-top:0">Plantes, huiles essentielles, compléments… Les contre-indications sont croisées avec la fiche du client (grossesse, âge, traitements, antécédents, allergies) : repères à vérifier, pas un avis médical.</p>
    <?php if ($mmRetenir): ?><div class="mm-retenues" id="mmRetenues" hidden></div><?php endif; ?>
    <input type="search" id="mmQ" class="form-control" placeholder="Rechercher : aubépine, sommeil, magnésium…" autocomplete="off">
    <ul class="mm-res" id="mmRes"></ul>
    <div class="mm-fiche" id="mmFiche" hidden></div>
    <?php else: ?>
    <p class="text-sm text-muted" style="margin-top:0">Repère les plantes et compléments cités dans le PHV et les croise avec la fiche du client : repères à vérifier, pas un avis médical.</p>
    <?php endif; ?>
    <?php if ($mmVerifier): ?>
    <div style="margin-top:.6rem;border-top:1px solid #eee;padding-top:.5rem">
        <button type="button" class="btn btn-secondary btn-sm" id="mmVerif">Vérifier le programme</button>
        <div id="mmVerifRes" class="text-sm" style="margin-top:.35rem"></div>
    </div>
    <?php endif; ?>
</div></div>
<script>
(()=>{
const API='<?= url('matiere-api') ?>',CID=<?= (int)$mmConsultId ?>,INS=<?= $mmInsertion ? 'true' : 'false' ?>,RET=<?= $mmRetenir ? 'true' : 'false' ?>;
const q=document.getElementById('mmQ'),res=document.getElementById('mmRes'),box=document.getElementById('mmFiche');
const el=(tag,cls,txt)=>{const n=document.createElement(tag);if(cls)n.className=cls;if(txt!=null)n.textContent=txt;return n};
const get=async params=>{const u=new URL(API,location.href);for(const[k,v]of Object.entries(params))u.searchParams.set(k,v);u.searchParams.set('consultation_id',CID);const r=await fetch(u,{credentials:'same-origin'});return r.json()};
let minuteur,derniere='';
q?.addEventListener('input',()=>{clearTimeout(minuteur);minuteur=setTimeout(chercher,220)});
q?.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();clearTimeout(minuteur);chercher()}});
async function chercher(){
  const v=q.value.trim();if(v===derniere)return;derniere=v;res.replaceChildren();
  if(v.length<2)return;
  const d=await get({quoi:'chercher',q:v}).catch(()=>null);if(!d?.ok||v!==derniere)return;
  if(!d.resultats.length){res.append(el('li','', 'Aucune fiche trouvée.'));return}
  for(const r of d.resultats){
    const li=el('li');li.tabIndex=0;const g=el('span');
    if(r.alerte){const p=el('span','mm-pastille '+r.alerte);p.title=r.alerte==='fort'?'Contre-indication possible pour ce client':'Précaution à vérifier';g.append(p)}
    g.append(r.nom);li.append(g,el('small','',r.section));
    li.addEventListener('click',()=>ouvrir(r.cle));li.addEventListener('keydown',e=>{if(e.key==='Enter')ouvrir(r.cle)});
    res.append(li);
  }
}
async function ouvrir(cle){
  const d=await get({quoi:'fiche',cle}).catch(()=>null);if(!d?.ok)return;const f=d.fiche;
  box.replaceChildren();box.hidden=false;
  const tete=el('div','mm-tete'),agr=el('button','mm-agrandir','⤢ Agrandir');agr.type='button';agr.title='Lire la fiche en grand';
  tete.append(el('h4','',f.nom),agr);box.append(tete,el('div','text-muted',f.section+' · '+f.categorie));
  agr.addEventListener('click',()=>{
    const actions=[];
    if(RET&&window.mmRetenir){const lib=()=>window.mmEstRetenue(f.cle)?'Retenue pour le PHV ✓ (retirer)':'Retenir pour le PHV';
      actions.push({label:lib(),run:()=>{window.mmRetenir(f.cle,f.nom);document.dispatchEvent(new Event('mm-retenues'));return lib()}})}
    window.ficheModal({titre:f.nom,info:f.section+(f.categorie?' · '+f.categorie:''),alertes:f.alertes,blocs:f.blocs,source:f.source||'',actions});
  });
  for(const a of f.alertes)box.append(el('div','mm-alerte '+a.niveau,(a.niveau==='fort'?'⚠ ':'ℹ ')+a.texte));
  if(INS&&f.insertion){
    const b=el('button','btn btn-secondary btn-sm','Insérer dans le PHV');b.type='button';b.style.marginTop='.5rem';
    b.addEventListener('click',()=>{
      if(f.alertes.some(a=>a.niveau==='fort')&&!confirm('Cette fiche signale une contre-indication possible pour ce client :\n\n'+f.alertes.filter(a=>a.niveau==='fort').map(a=>'• '+a.texte).join('\n')+'\n\nInsérer quand même ?'))return;
      const n=window.mmInserer?window.mmInserer(f.insertion):0;b.textContent=n?'Insérée dans « Autres conseils » : à adapter':'Déjà insérée';
    });
    box.append(b);
  }
  if(RET&&window.mmRetenir){
    const r=el('button','btn btn-sm '+(window.mmEstRetenue(f.cle)?'btn-primary':'btn-secondary'));r.type='button';r.style.marginTop='.5rem';
    const maj=()=>{const on=window.mmEstRetenue(f.cle);r.textContent=on?'Retenue pour le PHV ✓':'Retenir pour le PHV';r.className='btn btn-sm mm-retenir '+(on?'btn-primary':'btn-secondary');r.title=on?'Cliquer pour ne plus la retenir':'À ajouter au PHV final : elle vous y sera rappelée'};
    maj();r.addEventListener('click',()=>{window.mmRetenir(f.cle,f.nom);maj()});document.addEventListener('mm-retenues',maj);
    box.append(r);
  }
  for(const bl of f.blocs){const d2=el('div','mm-bloc');d2.append(el('b','',bl.titre),el('div','',bl.texte));box.append(d2)}
  const src=el('div','mm-source');if(f.source){src.append(el('b','','Source : '),f.source)}else{src.textContent='Source non indiquée : fiche à vérifier avant de vous en servir.';src.classList.add('vide')}box.append(src);
  box.scrollIntoView({block:'nearest',behavior:'smooth'});
}
const verif=document.getElementById('mmVerif');
async function verifier(){
  const out=document.getElementById('mmVerifRes');if(!window.mmTextePhv)return;
  const fd=new FormData();fd.set('texte',window.mmTextePhv());
  const u=new URL(API,location.href);u.searchParams.set('quoi','verifier');u.searchParams.set('consultation_id',CID);
  const d=await fetch(u,{method:'POST',body:fd,credentials:'same-origin'}).then(r=>r.json()).catch(()=>null);
  out.replaceChildren();if(!d?.ok){out.textContent='Vérification impossible pour le moment.';return}
  if(!d.citees){out.textContent='Aucune plante ni aucun complément des ressources repéré dans le programme.';return}
  if(!d.alertes.length){out.textContent=d.citees+' plante(s) / complément(s) repéré(s) : aucune contre-indication trouvée avec la fiche du client.';return}
  for(const a of d.alertes){const x=el('div','mm-alerte '+a.niveau);x.append(el('strong','',a.nom+' — '),a.texte);out.append(x)}
}
verif?.addEventListener('click',verifier);
if(verif)setTimeout(verifier,400);
})();
</script>
