<?php
/**
 * Grand menu de la bibliothèque, en haut de chaque page de la
 * bibliothèque : la bibliothèque se parcourt comme une seule page.
 * Variables attendues : $page.
 */
require_once __DIR__ . '/../../data/recherche.php';
$bmNb = array_count_values(array_column(rechIndex(getDB(), (int)currentUserId()), 'type'));
$bmType = (string)getGet('type');
$bmIcone = static fn(string $d): string => '<svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
$bmCats = [
    ['Tout', 'Rechercher partout', url('bibliotheque'), $page === 'bibliotheque', null,
        '<circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.6" y2="16.6"/>'],
    ['Fiches pathologies', 'Troubles et conseils', url('fiches'), in_array($page, ['fiches', 'fiche-view'], true) || (in_array($page, ['fiche-edit', 'fiche-import'], true) && $bmType === 'pathologie'), $bmNb['fiche'] ?? 0,
        '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>'],
    ['Ressources', 'Plantes, huiles, compléments', url('ressources'), in_array($page, ['ressources', 'ressource-view'], true) || (in_array($page, ['fiche-edit', 'fiche-import'], true) && $bmType !== 'pathologie'), $bmNb['ressource'] ?? 0,
        '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.5 19 2c1 2 2 4.2 2 8 0 5.5-4.8 10-10 10z"/><path d="M2 21c0-3 1.9-5.4 5.1-6"/>'],
    ['Mes produits', 'Votre catalogue', url('produits'), in_array($page, ['produits', 'produit-edit'], true), $bmNb['produit'] ?? 0,
        '<rect x="6" y="7" width="12" height="15" rx="2"/><path d="M8 7V4h8v3"/><line x1="6" y1="12" x2="18" y2="12"/>'],
    ['Protocoles', 'Programmes en phases', url('protocoles'), in_array($page, ['protocoles', 'protocole-edit'], true), $bmNb['protocole'] ?? 0,
        '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>'],
    ['Recettes', 'Idées de repas', url('recettes'), in_array($page, ['recettes', 'recette-edit'], true), $bmNb['recette'] ?? 0,
        '<path d="M18 8h1a4 4 0 0 1 0 8h-1"/><path d="M2 8h16v9a4 4 0 0 1-4 4H6a4 4 0 0 1-4-4V8z"/><line x1="6" y1="1" x2="6" y2="4"/><line x1="10" y1="1" x2="10" y2="4"/><line x1="14" y1="1" x2="14" y2="4"/>'],
    ['Ajouter', 'Fiche, produit, ensemble…', url('phv-templates'), in_array($page, ['phv-templates', 'phv-template-edit'], true), null,
        '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="16"/><line x1="8" y1="12" x2="16" y2="12"/>'],
];
?>
<div class="page-body" style="padding-top:1.5rem;padding-bottom:0">
    <div class="bm-tete">
        <?php $bmH = $page === 'bibliotheque' ? 'h1' : 'div'; ?><<?= $bmH ?> class="bm-h1">Bibliothèque</<?= $bmH ?>>
        <form method="GET" action="<?= url('bibliotheque') ?>" class="bm-cherche" role="search">
            <input type="hidden" name="page" value="bibliotheque">
            <input type="search" name="q" value="<?= $page === 'bibliotheque' ? e(trim(mb_substr((string)getGet('q'), 0, 120))) : '' ?>" class="form-control" placeholder="Rechercher partout : sommeil, magnésium, détox…" aria-label="Rechercher dans toute la bibliothèque"<?= $page === 'bibliotheque' && getGet('q') === null ? ' autofocus' : '' ?>>
            <button type="submit" class="btn btn-primary">Rechercher</button>
        </form>
    </div>
    <nav class="bm" aria-label="Rubriques de la bibliothèque">
        <?php foreach ($bmCats as [$titre, $sous, $lien, $actif, $nb, $ic]): ?>
            <a href="<?= $lien ?>" class="bm-cat<?= $actif ? ' actif' : '' ?><?= $titre === 'Ajouter' ? ' bm-ajout' : '' ?>"<?= $actif ? ' aria-current="page"' : '' ?>>
                <span class="bm-ic"><?= $bmIcone($ic) ?></span>
                <span class="bm-t"><strong><?= e($titre) ?><?= $nb !== null ? ' <em>' . (int)$nb . '</em>' : '' ?></strong><small><?= e($sous) ?></small></span>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
<script>
// Une seule page : les rubriques de la bibliothèque se chargent sans recharger la page
document.addEventListener('DOMContentLoaded',()=>{
const zone=document.getElementById('blZone');if(!zone||!window.fetch||!history.pushState)return;
const PAGES={bibliotheque:0,fiches:1,'fiche-view':1,ressources:2,'ressource-view':2,produits:3,protocoles:4,recettes:5,'phv-templates':6};
const cats=[...document.querySelectorAll('.bm-cat')];
const chemin=x=>x.replace(/\/index\.php$/,'/');
const pageDe=u=>{try{const x=new URL(u,location.href);if(x.origin!==location.origin||chemin(x.pathname)!==chemin(location.pathname))return null;const p=x.searchParams.get('page');return Object.hasOwn(PAGES,p)?p:null}catch(e){return null}};
let ctrl=null;
async function aller(url,pousser,versZone){
  const p=pageDe(url);if(!p){location.href=url;return}
  ctrl?.abort();ctrl=new AbortController();zone.classList.add('bl-charge');
  let html,fin=url;
  try{const r=await fetch(url,{headers:{'X-Biblio':'1'},credentials:'same-origin',signal:ctrl.signal});
    fin=r.url||url;if(!r.ok||(r.redirected&&!pageDe(fin))){location.href=fin;return}
    html=await r.text();
  }catch(e){if(e.name!=='AbortError')location.href=url;return}
  zone.innerHTML=html;
  zone.querySelectorAll('script').forEach(o=>{const n=document.createElement('script');n.textContent=o.textContent;o.replaceWith(n)});
  if(pousser)history.pushState({bl:1},'',fin);
  const pf=pageDe(fin)||p,i=PAGES[pf],u=new URL(fin,location.href);
  cats.forEach((c,j)=>{c.classList.toggle('actif',j===i);j===i?c.setAttribute('aria-current','page'):c.removeAttribute('aria-current')});
  // les formulaires du haut (PHV en cours, assistant, tiroir) reviennent sur la rubrique affichée
  document.querySelectorAll('input[name=retour]').forEach(x=>{if(!zone.contains(x))x.value=u.search.slice(1)});
  const qi=document.querySelector('.bm-cherche input[type=search]');if(qi&&document.activeElement!==qi)qi.value=pf==='bibliotheque'?(u.searchParams.get('q')||''):'';
  zone.classList.remove('bl-charge');
  if(typeof initResponsiveTables==='function')initResponsiveTables();
  const cible=u.hash&&document.getElementById(decodeURIComponent(u.hash.slice(1)));
  // lien de l'assistant, du PHV en cours ou du tiroir (au-dessus du contenu) : on descend jusqu'à la fiche ouverte
  if(cible)cible.scrollIntoView();else if(versZone){zone.scrollIntoView({behavior:matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth',block:'start'})}
  else{const t=document.querySelector('.bm').getBoundingClientRect().top;if(t<0)scrollTo({top:scrollY+t-8})}
}
document.addEventListener('click',e=>{
  if(e.defaultPrevented||e.button!==0||e.metaKey||e.ctrlKey||e.shiftKey||e.altKey)return;
  const a=e.target.closest('a[href]');if(!a||a.target||a.hasAttribute('download')||(a.getAttribute('href')||'').startsWith('#'))return;
  if(!pageDe(a.href))return;e.preventDefault();aller(a.href,true,!zone.contains(a)&&!a.closest('.bm,.bm-tete'));
});
document.addEventListener('submit',e=>{
  const f=e.target;if(e.defaultPrevented||(f.getAttribute('method')||'get').toLowerCase()!=='get')return;
  const u=new URL(f.getAttribute('action')||location.href,location.href);u.search=new URLSearchParams(new FormData(f)).toString();
  if(!pageDe(u.href))return;e.preventDefault();aller(u.href,true);
});
history.replaceState({bl:1},'',location.href);
addEventListener('popstate',()=>{pageDe(location.href)?aller(location.href,false):location.reload()});
});
</script>
<style>
.bm-tete { display:flex; align-items:center; gap:1rem; flex-wrap:wrap; margin-bottom:.9rem; }
.bm-h1 { margin:0; font-size:1.9rem; font-family:var(--font-display, inherit); line-height:1.2; }
.bm-cherche { flex:1; min-width:240px; display:flex; gap:.5rem; }
.bm-cherche input { flex:1; min-width:0; }
.bm { display:grid; grid-template-columns:repeat(7, minmax(0, 1fr)); gap:.6rem; margin-bottom:.9rem; }
.bm-cat { display:flex; flex-direction:column; gap:.45rem; padding:.85rem .8rem; border-radius:var(--radius-md, 12px); background:#fff; border:1px solid var(--cream-200, #eee6d8); color:inherit; text-decoration:none; transition:border-color .15s, box-shadow .15s; min-width:0; }
.bm-cat:hover { border-color:var(--sage-400, #8faa83); box-shadow:0 2px 10px rgba(0,0,0,.05); }
.bm-cat.actif { background:var(--sage-700, #48663f); border-color:var(--sage-700, #48663f); color:#fff; }
.bm-ic { color:var(--sage-700, #48663f); }
.bm-cat.actif .bm-ic { color:#fff; }
.bm-t strong { display:block; font-size:.95rem; line-height:1.2; }
.bm-t em { font-style:normal; font-weight:500; font-size:.78rem; opacity:.7; }
.bm-t small { display:block; font-size:.76rem; color:var(--text-muted); margin-top:.15rem; line-height:1.25; }
.bm-cat.actif small { color:rgba(255,255,255,.8); }
.bm-ajout { border-style:dashed; }
.br-bandeau + .ap, .br-bandeau { margin-bottom:.9rem; }
.bl-ex { display:flex; flex-wrap:wrap; gap:.4rem; align-items:center; margin:.6rem 0 0; }
.bl-ex a { padding:.3rem .8rem; border-radius:999px; background:#fff; border:1px solid var(--cream-300, #e2d8c6); color:var(--sage-700, #48663f); text-decoration:none; font-size:.9rem; font-weight:500; }
.bl-ex a:hover { border-color:var(--sage-400, #8faa83); }
#blZone { transition:opacity .15s; scroll-margin-top:12px; }
@media (max-width:1024px) { #blZone { scroll-margin-top:72px; } }
#blZone.bl-charge { opacity:.45; pointer-events:none; }
@media (max-width: 1100px) { .bm { grid-template-columns:repeat(4, minmax(0, 1fr)); } }
@media (max-width: 700px) {
  .bm { display:flex; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:.3rem; contain:inline-size; }
  .bm-cat { flex:0 0 132px; scroll-snap-align:start; }
}
</style>
