/**
 * Fenêtre de lecture d'une fiche (ressource, fiche pathologie…), en grand.
 * window.ficheModal({titre, info, alertes:[{niveau,texte}], blocs:[{titre,texte}], source, apercu, actions:[{label, run}]})
 * run() renvoie le nouveau libellé du bouton (ou rien).
 */
(()=>{
if(window.ficheModal)return;
const css=`.fm-dlg{margin:auto;inset:0;border:0;border-radius:16px;padding:0;width:min(760px,calc(100vw - 24px));max-height:calc(100vh - 32px);box-shadow:0 20px 60px rgba(0,0,0,.25);color:#1f2937}
.fm-dlg::backdrop{background:rgba(30,35,28,.45)}
.fm-tete{position:sticky;top:0;background:#fff;padding:1rem 1.25rem .75rem;border-bottom:1px solid #ece6dc;display:flex;gap:1rem;align-items:flex-start;z-index:1}
.fm-tete h2{margin:0;font-size:1.25rem;line-height:1.3}.fm-tete .fm-info{color:#6b7280;font-size:.85rem;margin-top:.15rem}
.fm-fermer{margin-left:auto;border:0;background:#f3f1ec;border-radius:8px;width:2rem;height:2rem;cursor:pointer;font-size:1rem;flex:none}
.fm-corps{padding:.75rem 1.25rem 1.25rem;font-size:.95rem;line-height:1.6}
.fm-corps .mm-alerte{font-size:.88rem}
.fm-actions{display:flex;flex-wrap:wrap;gap:.5rem;margin:.6rem 0 .2rem}
.fm-apercu{background:#faf8f4;border-radius:8px;padding:.5rem .7rem;white-space:pre-wrap;font-size:.88rem;color:#4b5563;margin-top:.4rem}
.fm-bloc{margin-top:1rem}.fm-bloc h3{font-family:inherit;font-weight:700;font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#4a6741;margin:0 0 .25rem}
.fm-bloc div{white-space:pre-wrap}
.fm-source{margin-top:1.2rem;padding-top:.6rem;border-top:1px solid #ece6dc;font-size:.85rem;color:#6b7280}.fm-source.vide{color:#9a6b12;font-style:italic}`;
const st=document.createElement('style');st.textContent=css;document.head.append(st);
const el=(t,c,x)=>{const n=document.createElement(t);if(c)n.className=c;if(x!=null)n.textContent=x;return n};
let dlg=null;
window.ficheModal=f=>{
  if(!dlg){dlg=el('dialog','fm-dlg');document.body.append(dlg);dlg.addEventListener('click',e=>{if(e.target===dlg)dlg.close()})}
  dlg.replaceChildren();
  const tete=el('div','fm-tete'),titres=el('div');titres.append(el('h2','',f.titre||''));if(f.info)titres.append(el('div','fm-info',f.info));
  const x=el('button','fm-fermer','✕');x.type='button';x.title='Fermer';x.setAttribute('aria-label','Fermer');x.addEventListener('click',()=>dlg.close());
  tete.append(titres,x);
  const corps=el('div','fm-corps');
  for(const a of f.alertes||[])corps.append(el('div','mm-alerte '+a.niveau,(a.niveau==='fort'?'⚠ ':'ℹ ')+a.texte));
  if((f.actions||[]).length){const z=el('div','fm-actions');for(const a of f.actions){const b=el('button','btn btn-sm '+(a.secondaire?'btn-secondary':'btn-primary'),a.label);b.type='button';b.addEventListener('click',()=>{const r=a.run();if(r)b.textContent=r});z.append(b)}corps.append(z)}
  if(f.apercu)corps.append(el('div','fm-apercu',f.apercu));
  for(const b of f.blocs||[]){const d=el('div','fm-bloc');d.append(el('h3','',b.titre),el('div','',b.texte));corps.append(d)}
  if(f.source!==undefined){const s=el('div','fm-source'+(f.source?'':' vide'));if(f.source){s.append(el('strong','','Source : '),f.source)}else s.textContent='Source non indiquée : fiche à vérifier avant de vous en servir.';corps.append(s)}
  dlg.append(tete,corps);
  if(typeof dlg.showModal==='function')dlg.showModal();else dlg.setAttribute('open','');
  corps.scrollTop=0;dlg.scrollTop=0;
};
})();
