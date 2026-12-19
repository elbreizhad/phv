/*
 * Journal de diagnostic de la transcription (et de la visio).
 * Actif seulement si l'adresse contient « debug=1 » (ou window.TRANS_DEBUG = true
 * avant ce script). À charger AVANT les scripts de la page : il observe la
 * reconnaissance vocale du navigateur, le micro et le canal de la visio.
 *
 * Confidentialité : on ne note jamais le texte reconnu, seulement sa longueur.
 */
(function () {
  'use strict';
  var actif = window.TRANS_DEBUG === true || /[?&]debug=1\b/.test(location.search);
  var lignes = [], t0 = Date.now(), zone = null;
  window.dbg = function () {};
  window.transDebugActif = actif;
  if (!actif) return;

  function heure() { return ((Date.now() - t0) / 1000).toFixed(1).padStart(6, ' ') + 's'; }
  function dbg(msg, niveau) {
    var l = heure() + '  ' + msg;
    lignes.push(l);
    if (lignes.length > 600) lignes.shift();
    if (zone) {
      var d = document.createElement('div');
      d.textContent = l;
      if (niveau === 'err') d.style.color = '#ff8a80';
      else if (niveau === 'ok') d.style.color = '#b9f6ca';
      zone.appendChild(d);
      zone.scrollTop = zone.scrollHeight;
      if (window.__transDebugMaj) window.__transDebugMaj();
    }
  }
  window.dbg = dbg;
  window.transDebugRapport = function () { return entete().join('\n') + '\n\n' + lignes.join('\n'); };

  function entete() {
    var R = window.SpeechRecognition || window.webkitSpeechRecognition;
    return [
      'Diagnostic transcription · ' + new Date().toLocaleString('fr-FR'),
      'Page : ' + location.pathname + '?page=' + (new URLSearchParams(location.search).get('page') || ''),
      'Navigateur : ' + navigator.userAgent,
      'Reconnaissance vocale : ' + (window.SpeechRecognition ? 'SpeechRecognition' : window.webkitSpeechRecognition ? 'webkitSpeechRecognition' : 'ABSENTE') + (R ? '' : ' → impossible sur ce navigateur'),
      'Contexte sécurisé (https) : ' + (window.isSecureContext ? 'oui' : 'NON'),
      'Visible : ' + document.visibilityState + ' · en ligne : ' + (navigator.onLine ? 'oui' : 'NON')
    ];
  }

  /* ---- reconnaissance vocale : on observe chaque événement ---- */
  var Orig = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (Orig) {
    var n = 0;
    var Espion = function () {
      var r = new Orig(), id = ++n;
      if (typeof r.addEventListener !== 'function') { dbg('reco#' + id + ' (événements non observables)'); return r; }
      ['start', 'audiostart', 'soundstart', 'speechstart', 'speechend', 'soundend', 'audioend', 'nomatch'].forEach(function (ev) {
        r.addEventListener(ev, function () { dbg('reco#' + id + ' ' + ev, ev === 'start' ? 'ok' : ''); });
      });
      r.addEventListener('result', function (e) {
        var res = e.results[e.results.length - 1];
        dbg('reco#' + id + ' result ' + (res && res.isFinal ? 'FINAL' : 'provisoire') + ' (' + (res && res[0] ? res[0].transcript.length : 0) + ' car.)', res && res.isFinal ? 'ok' : '');
      });
      r.addEventListener('error', function (e) { dbg('reco#' + id + ' ERREUR ' + e.error + (e.message ? ' – ' + e.message : ''), 'err'); });
      r.addEventListener('end', function () { dbg('reco#' + id + ' end'); });
      var start = r.start.bind(r), stop = r.stop.bind(r), abort = r.abort.bind(r);
      r.start = function () {
        var geste = navigator.userActivation ? (navigator.userActivation.isActive ? 'avec toucher' : 'SANS toucher récent') : '';
        dbg('reco#' + id + ' start() demandé ' + geste + ' (lang ' + r.lang + ', continu ' + r.continuous + ')');
        try { return start(); } catch (e) { dbg('reco#' + id + ' start() a planté : ' + e.name + ' ' + e.message, 'err'); throw e; }
      };
      r.stop = function () { dbg('reco#' + id + ' stop()'); return stop(); };
      r.abort = function () { dbg('reco#' + id + ' abort()'); return abort(); };
      return r;
    };
    window.SpeechRecognition = Espion;
    window.webkitSpeechRecognition = Espion;
  }

  /* ---- micro / caméra ---- */
  if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
    var gum = navigator.mediaDevices.getUserMedia.bind(navigator.mediaDevices);
    navigator.mediaDevices.getUserMedia = function (c) {
      dbg('getUserMedia(' + (c && c.audio ? 'micro' : '') + (c && c.video ? (c.audio ? '+' : '') + 'caméra' : '') + ')');
      return gum(c).then(function (s) {
        s.getTracks().forEach(function (t) {
          dbg('  piste ' + t.kind + ' : ' + t.label + ' (' + t.readyState + ')', 'ok');
          t.addEventListener('ended', function () { dbg('  piste ' + t.kind + ' terminée', 'err'); });
          t.addEventListener('mute', function () { dbg('  piste ' + t.kind + ' muette'); });
        });
        return s;
      }, function (e) { dbg('getUserMedia ERREUR ' + e.name + ' ' + e.message, 'err'); throw e; });
    };
  }
  if (navigator.permissions && navigator.permissions.query) {
    navigator.permissions.query({ name: 'microphone' }).then(function (p) {
      dbg('Permission micro : ' + p.state);
      p.onchange = function () { dbg('Permission micro → ' + p.state); };
    }).catch(function () {});
  }
  document.addEventListener('visibilitychange', function () { dbg('page ' + document.visibilityState); });

  /* ---- visio : canal de données (texte transcrit) ---- */
  function espionVisio() {
    var V = window.VisioLien;
    if (!V || V.__espion) return;
    V.__espion = true;
    var env = V.prototype.envoyer;
    V.prototype.envoyer = function (m) {
      var ok = env.call(this, m);
      if (m && m.t !== 'int' && m.t !== 'st') dbg('visio → ' + resume(m) + (ok ? '' : ' (mis en attente : canal fermé)'), ok ? '' : 'err');
      return ok;
    };
    var br = V.prototype.brancherCanal;
    V.prototype.brancherCanal = function (dc) {
      br.call(this, dc);
      dbg('visio : canal créé (' + dc.readyState + ')');
      dc.addEventListener('open', function () { dbg('visio : canal OUVERT', 'ok'); });
      dc.addEventListener('close', function () { dbg('visio : canal fermé', 'err'); });
      dc.addEventListener('message', function (e) {
        try { var m = JSON.parse(e.data); if (m.t !== 'int' && m.t !== 'st') dbg('visio ← ' + resume(m)); } catch (x) {}
      });
    };
  }
  function resume(m) {
    var o = {};
    Object.keys(m).forEach(function (k) { o[k] = k === 'texte' ? '(' + String(m[k]).length + ' car.)' : m[k]; });
    if (o.fiche) o.fiche = '…';
    return JSON.stringify(o);
  }
  espionVisio();
  document.addEventListener('DOMContentLoaded', espionVisio);

  /* ---- panneau ---- */
  function panneau() {
    var p = document.createElement('div');
    p.id = 'transDebug';
    p.style.cssText = 'position:fixed;left:8px;top:8px;z-index:99999;background:#111d;color:#e8f5e9;max-width:calc(100vw - 16px);' +
      'font:12px/1.4 ui-monospace,Menlo,Consolas,monospace;border-radius:10px;box-shadow:0 4px 20px #0006';
    var barre = document.createElement('div');
    barre.style.cssText = 'display:flex;gap:6px;align-items:center;padding:6px 8px;border-bottom:1px solid #fff2';
    var titre = document.createElement('b');
    titre.style.cssText = 'flex:1;cursor:pointer;white-space:nowrap';
    barre.appendChild(titre);
    function bouton(txt, f) {
      var b = document.createElement('button');
      b.type = 'button'; b.textContent = txt;
      b.style.cssText = 'font:inherit;padding:4px 8px;border-radius:6px;border:1px solid #fff4;background:#fff1;color:inherit;cursor:pointer;min-height:30px';
      b.onclick = f; barre.appendChild(b); return b;
    }
    var copier = bouton('Copier le rapport', function () {
      var txt = window.transDebugRapport();
      var fait = function () { copier.textContent = 'Copié ✓'; setTimeout(function () { copier.textContent = 'Copier le rapport'; }, 2000); };
      if (navigator.clipboard) navigator.clipboard.writeText(txt).then(fait, function () { prompt('Copiez ce rapport :', txt); });
      else prompt('Copiez ce rapport :', txt);
    });
    // Replié par défaut (une pastille en haut à gauche) pour ne pas cacher la page
    var plie = true;
    function majPli() {
      zone.style.display = plie ? 'none' : 'block';
      copier.style.display = plie ? 'none' : '';
      p.style.right = plie ? 'auto' : '8px';
      barre.style.borderBottom = plie ? '0' : '1px solid #fff2';
      titre.textContent = plie ? '🐞 Journal (' + lignes.length + ') ▾' : '🐞 Diagnostic transcription ▴';
    }
    titre.onclick = function () { plie = !plie; majPli(); if (!plie) zone.scrollTop = zone.scrollHeight; };
    window.__transDebugMaj = function () { if (plie) majPli(); };
    zone = document.createElement('div');
    zone.style.cssText = 'max-height:40vh;overflow:auto;padding:6px 8px;white-space:pre-wrap;word-break:break-word';
    p.appendChild(barre); p.appendChild(zone);
    document.body.appendChild(p);
    entete().concat(lignes).forEach(function (l) { var d = document.createElement('div'); d.textContent = l; zone.appendChild(d); });
    majPli();
  }
  if (document.body) panneau(); else document.addEventListener('DOMContentLoaded', panneau);
})();
