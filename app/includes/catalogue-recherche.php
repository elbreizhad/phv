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
.cat-source{font-size:.72rem;color:var(--text-muted,#6b7280);margin-top:.6rem}
@media (prefers-color-scheme: dark){
  .cat-tag{background:#23352a;color:#cfe6d5}.cat-tag.r{background:#3a2a1c;color:#f3cfa8}
  .cat-al.stop{background:#3a1c1c;color:#f6c9c9;border-color:#5e2b2b}.cat-al.vigilance{background:#3a2f1a;color:#f3dca8;border-color:#5e4a22}
}
</style>
<div class="cat-box" data-mode="<?= e($catMode) ?>" data-consult="<?= $catConsultId ?>">
    <div class="d-flex gap-1 flex-wrap align-center">
        <input type="search" class="form-control cat-q" placeholder="Nom, marque, objectif (sommeil, stress…) ou plante (rhodiola, magnésium…)" style="flex:1;min-width:220px" maxlength="100">
        <button type="button" class="btn btn-secondary cat-go">Chercher</button>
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
  box.querySelector('.cat-go').addEventListener('click',chercher);
  // Pas de <form> : la recherche peut se trouver dans le formulaire du PHV
  q.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();chercher()}});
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
