<?php
/**
 * Recherche dans le catalogue officiel des compléments alimentaires.
 * Inclus dans « Produits » et dans le PHV bêta.
 *
 * Variables attendues :
 *   $catMode       'produits' (copie dans mes produits) ou 'phv' (copie + ajout au PHV)
 *   $catConsultId  id de la consultation (vigilances pour la cliente), ou 0
 */
require_once __DIR__ . '/../data/catalogue-complements.php';
$catMode = $catMode ?? 'produits';
$catConsultId = (int)($catConsultId ?? 0);
?>
<style>
.cat-res{display:grid;gap:.6rem;margin-top:.75rem}
.cat-item{border:1px solid var(--border-color,#e5e7eb);border-radius:10px;padding:.65rem .8rem;background:var(--card-bg,#fff)}
.cat-item h4{margin:0;font-size:.98rem}
.cat-item .cat-meta{font-size:.8rem;color:var(--text-muted,#6b7280)}
.cat-tags{display:flex;flex-wrap:wrap;gap:.3rem;margin:.35rem 0}
.cat-tag{font-size:.72rem;border-radius:999px;padding:.1rem .5rem;background:#eef4ee;color:#2d5a3d}
.cat-tag.r{background:#fdf0e6;color:#8a4b14}
.cat-al{font-size:.82rem;border-radius:8px;padding:.35rem .55rem;margin:.3rem 0}
.cat-al.stop{background:#fdecec;color:#8b1c1c;border:1px solid #f3c2c2}
.cat-al.vigilance{background:#fff7e6;color:#7a4d00;border:1px solid #f5d9a6}
.cat-item details{font-size:.84rem;margin-top:.3rem}
.cat-item details ul{margin:.3rem 0 .3rem 1.1rem;padding:0}
.cat-actions{display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;margin-top:.45rem}
.cat-champ{position:relative}
.cat-sugg{flex:1 1 100%;width:100%;list-style:none;margin:.25rem 0 0;padding:.25rem;background:var(--card-bg,#fff);border:1px solid var(--border-color,#e5e7eb);border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.12);max-height:60vh;overflow:auto}
.cat-sugg li{padding:.5rem .6rem;border-radius:8px;cursor:pointer;line-height:1.25}
.cat-sugg li.on,.cat-sugg li:hover{background:#eef4ee}
.cat-sugg small{display:block;color:var(--text-muted,#6b7280);font-size:.78rem}
.cat-sugg mark{background:none;color:inherit;font-weight:700}
.cat-sugg .tout{color:var(--primary,#2d5a3d);font-weight:600;font-size:.85rem}
.cat-source{font-size:.72rem;color:var(--text-muted,#6b7280);margin-top:.6rem}
@media (prefers-color-scheme: dark){
  .cat-sugg li.on,.cat-sugg li:hover{background:#23352a}
  .cat-tag{background:#23352a;color:#cfe6d5}.cat-tag.r{background:#3a2a1c;color:#f3cfa8}
  .cat-al.stop{background:#3a1c1c;color:#f6c9c9;border-color:#5e2b2b}.cat-al.vigilance{background:#3a2f1a;color:#f3dca8;border-color:#5e4a22}
}
</style>
<div class="cat-box" data-mode="<?= e($catMode) ?>" data-consult="<?= $catConsultId ?>">
    <div class="d-flex gap-1 flex-wrap align-center cat-champ">
        <input type="search" autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" class="form-control cat-q" placeholder="Nom, marque, objectif (sommeil, stress…) ou plante (rhodiola, magnésium…)" style="flex:1;min-width:220px" maxlength="100">
        <button type="button" class="btn btn-secondary cat-go">Chercher</button>
        <ul class="cat-sugg" role="listbox" hidden></ul>
    </div>
    <p class="text-sm text-muted cat-msg" style="margin:.4rem 0 0"></p>
    <div class="cat-res"></div>
    <p class="cat-source"><?= e(CATALOGUE_MENTION) ?></p>
</div>
<script>
(function(){
  const box=document.currentScript.previousElementSibling;
  const mode=box.dataset.mode, consult=+box.dataset.consult||0;
  const q=box.querySelector('.cat-q'), res=box.querySelector('.cat-res'), msg=box.querySelector('.cat-msg');
  const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const api=(data)=>fetch('index.php?page=catalogue-api',{method:'POST',credentials:'same-origin',
      headers:{'Content-Type':'application/json','X-Requested-With':'phv-catalogue'},body:JSON.stringify(data)})
      .then(r=>r.json().catch(()=>({ok:false,erreur:'Réponse illisible du serveur.'})));
  let items={};
  function carte(f){
    const tags=f.objectifs.map(o=>`<span class="cat-tag">${esc(o)}</span>`).join('')
      +f.risques.map(o=>`<span class="cat-tag r" title="Population à risque (déclaration du fabricant)">⚠ ${esc(o)}</span>`).join('');
    const al=f.alertes.map(([n,t])=>`<div class="cat-al ${n==='stop'?'stop':'vigilance'}">${n==='stop'?'⛔':'⚠'} ${esc(t)}</div>`).join('');
    const compo=f.composition.map(c=>`<li><strong>${esc(c.nom)}</strong>${c.detail?' — '+esc(c.detail):''} <small class="text-muted">${esc(c.type)}</small></li>`).join('');
    const btn=mode==='phv'
      ? `<button type="button" class="btn btn-primary btn-sm" data-add="${f.id}">${f.produit_id?'Ajouter au PHV':'+ Mes produits et PHV'}</button>`
      : (f.produit_id
          ? `<a class="btn btn-secondary btn-sm" href="index.php?page=produit-edit&id=${f.produit_id}">Déjà dans mes produits — compléter</a>`
          : `<button type="button" class="btn btn-primary btn-sm" data-add="${f.id}">+ Ajouter à mes produits</button>`);
    return `<div class="cat-item" data-id="${f.id}">
      <h4>${esc(f.nom)}</h4>
      <div class="cat-meta">${esc([f.marque,f.gamme,f.forme].filter(Boolean).join(' · '))}</div>
      ${tags?`<div class="cat-tags">${tags}</div>`:''}
      ${al}
      ${f.dose?`<div class="text-sm"><strong>Dose journalière :</strong> ${esc(f.dose)}</div>`:''}
      <details><summary>Composition, mode d'emploi, mises en garde</summary>
        ${compo?`<ul>${compo}</ul>`:''}
        ${f.mode_emploi?`<p><strong>Mode d'emploi :</strong> ${esc(f.mode_emploi)}</p>`:''}
        ${f.mises_en_garde?`<p><strong>Mises en garde :</strong> ${esc(f.mises_en_garde)}</p>`:''}
        ${f.populations.length?`<p><strong>Pour :</strong> ${esc(f.populations.join(', '))}</p>`:''}
        <p class="text-muted">Déclaration n° ${f.id}${f.date?' — décision du '+esc(f.date):''}</p>
      </details>
      <div class="cat-actions">${btn}</div>
    </div>`;
  }
  async function chercher(){
    const v=q.value.trim();
    if(v.length<2){msg.textContent='Tapez au moins 2 lettres.';res.innerHTML='';return}
    msg.textContent='Recherche…';
    const r=await api({faire:'chercher',q:v,consultation_id:consult});
    if(!r.ok){msg.textContent=r.erreur||'Erreur.';return}
    items={};r.resultats.forEach(f=>items[f.id]=f);
    msg.textContent=r.resultats.length?(r.resultats.length>=30?'30 premiers résultats : précisez la recherche pour affiner.':r.resultats.length+' produit(s) trouvé(s).'):'Aucun produit trouvé.';
    res.innerHTML=r.resultats.map(carte).join('');
  }
  box.querySelector('.cat-go').addEventListener('click',()=>{fermer();chercher()});

  /* ---- autocomplétion : liste qui se met à jour pendant la frappe ---- */
  const sugg=box.querySelector('.cat-sugg');
  let minuterie=null, num=0, choix=-1;
  function fermer(){sugg.hidden=true;q.setAttribute('aria-expanded','false');choix=-1}
  function surligner(t){
    const mots=q.value.trim().split(/\s+/).filter(m=>m.length>=2).map(m=>m.replace(/[.*+?^${}()|[\]\\]/g,'\\$&'));
    let h=esc(t);
    if(mots.length){h=h.replace(new RegExp('('+mots.map(m=>esc(m)).join('|')+')','gi'),'<mark>$1</mark>')}
    return h;
  }
  async function suggerer(){
    const v=q.value.trim();
    if(v.length<2){fermer();return}
    const n=++num;
    const r=await api({faire:'suggerer',q:v,consultation_id:consult});
    if(n!==num||q.value.trim()!==v)return; // réponse dépassée
    if(!r.ok||!r.resultats.length){sugg.innerHTML=r.ok?'<li class="tout" data-tout>Aucun produit : chercher partout</li>':'';sugg.hidden=!r.ok;return}
    sugg.innerHTML=r.resultats.map(s=>`<li role="option" data-id="${s.id}">${s.stop?'⛔ ':''}${surligner(s.nom)}${s.deja?' <span class="cat-tag">dans mes produits</span>':''}
      <small>${esc([s.marque,s.forme].filter(Boolean).join(' · '))}${s.objectifs.length?' — '+esc(s.objectifs.join(', ')):''}</small></li>`).join('')
      +'<li class="tout" data-tout>Voir tous les résultats pour « '+esc(v)+' »</li>';
    sugg.hidden=false;q.setAttribute('aria-expanded','true');choix=-1;
    // Téléphone : remonter le champ pour que la liste ne passe pas sous le clavier
    const bas=sugg.getBoundingClientRect().bottom, haut=(window.visualViewport?visualViewport.height:innerHeight);
    if(bas>haut){window.scrollBy({top:q.getBoundingClientRect().top-80,behavior:'smooth'})}
  }
  async function ouvrirFiche(id){
    fermer();msg.textContent='Chargement…';
    const r=await api({faire:'fiche',id:+id,consultation_id:consult});
    if(!r.ok||!r.resultats.length){msg.textContent=(r.erreur||'Produit introuvable.');return}
    items={};r.resultats.forEach(f=>items[f.id]=f);
    msg.textContent='';res.innerHTML=r.resultats.map(carte).join('');
  }
  q.addEventListener('input',()=>{clearTimeout(minuterie);minuterie=setTimeout(suggerer,220)});
  q.addEventListener('focus',()=>{if(sugg.children.length&&q.value.trim().length>=2){sugg.hidden=false}});
  q.addEventListener('keydown',e=>{
    const lis=[...sugg.querySelectorAll('li')];
    if(!sugg.hidden&&(e.key==='ArrowDown'||e.key==='ArrowUp')&&lis.length){
      e.preventDefault();choix=(choix+(e.key==='ArrowDown'?1:-1)+lis.length)%lis.length;
      lis.forEach((l,i)=>l.classList.toggle('on',i===choix));lis[choix].scrollIntoView({block:'nearest'});return;
    }
    if(e.key==='Escape'){fermer();return}
    // Pas de <form> : la recherche peut se trouver dans le formulaire du PHV
    if(e.key==='Enter'){
      e.preventDefault();
      const l=!sugg.hidden&&choix>=0?lis[choix]:null;
      if(l&&l.dataset.id){ouvrirFiche(l.dataset.id)}else{fermer();chercher()}
    }
  });
  sugg.addEventListener('mousedown',e=>e.preventDefault()); // garder le focus
  sugg.addEventListener('click',e=>{
    const l=e.target.closest('li');if(!l)return;
    if(l.dataset.id){ouvrirFiche(l.dataset.id)}else{fermer();chercher()}
  });
  document.addEventListener('click',e=>{if(!box.querySelector('.cat-champ').contains(e.target))fermer()});
  res.addEventListener('click',async e=>{
    const b=e.target.closest('[data-add]');if(!b)return;
    const f=items[b.dataset.add];
    if(f&&f.alertes.some(a=>a[0]==='stop')&&!confirm('Ce produit présente une contre-indication pour cette cliente. L\'ajouter quand même ?'))return;
    b.disabled=true;const avant=b.textContent;b.textContent='Ajout…';
    const r=await api({faire:'ajouter',id:+b.dataset.add});
    if(!r.ok){b.disabled=false;b.textContent=avant;alert(r.erreur||'Erreur.');return}
    if(f)f.produit_id=r.produit.id;
    if(mode==='phv'&&window.phvAjouterProduitCatalogue){
      window.phvAjouterProduitCatalogue(r.produit);
      b.textContent='✓ Ajouté au PHV';
    }else{
      b.outerHTML=`<a class="btn btn-secondary btn-sm" href="index.php?page=produit-edit&id=${r.produit.id}">✓ Ajouté — compléter (photo, lien)</a>`;
    }
  });
})();
</script>
