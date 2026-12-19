/*
 * Captation audio pour la transcription par le serveur (Voxtral).
 *
 * Une captation = une piste (« naturo », « cliente » ou « salle »). On écoute
 * le son, on repère les passages où quelqu'un parle, et on découpe des
 * morceaux pendant les silences (jamais au milieu d'un mot). Chaque morceau
 * est encodé en WAV 16 kHz mono (lisible partout) et remis à onMorceau avec
 * l'heure exacte de son début : le serveur et l'écran remettent ensuite les
 * deux voix dans l'ordre du dialogue.
 *
 * Les silences ne sont jamais envoyés (moins cher, et évite que le service
 * « invente » du texte sur du silence).
 */
(function () {
  'use strict';

  var TAUX = 16000;              // Hz envoyés au service
  var PRE_ROLL = 0.35;           // s gardées avant le début de la parole
  var SILENCE_FIN = 0.8;         // s de silence qui terminent un morceau
  var DUREE_MIN = 0.7;           // s de parole minimum (sinon : bruit, ignoré)
  var DUREE_VISEE = 18;          // s : au-delà, on coupe au prochain petit silence
  var DUREE_MAX = 28;            // s : coupe forcée

  var ctxPartage = null;
  function contexte() {
    var AC = window.AudioContext || window.webkitAudioContext;
    if (!AC) return null;
    if (!ctxPartage || ctxPartage.state === 'closed') ctxPartage = new AC();
    if (ctxPartage.state === 'suspended') ctxPartage.resume().catch(function () {});
    return ctxPartage;
  }

  /* Encodage WAV PCM 16 bits mono. */
  function wav(echantillons) {
    var n = echantillons.length, buf = new ArrayBuffer(44 + n * 2), v = new DataView(buf);
    function s(o, t) { for (var i = 0; i < t.length; i++) v.setUint8(o + i, t.charCodeAt(i)); }
    s(0, 'RIFF'); v.setUint32(4, 36 + n * 2, true); s(8, 'WAVE'); s(12, 'fmt ');
    v.setUint32(16, 16, true); v.setUint16(20, 1, true); v.setUint16(22, 1, true);
    v.setUint32(24, TAUX, true); v.setUint32(28, TAUX * 2, true); v.setUint16(32, 2, true); v.setUint16(34, 16, true);
    s(36, 'data'); v.setUint32(40, n * 2, true);
    for (var i = 0, o = 44; i < n; i++, o += 2) {
      var x = Math.max(-1, Math.min(1, echantillons[i]));
      v.setInt16(o, x < 0 ? x * 0x8000 : x * 0x7fff, true);
    }
    return new Blob([buf], { type: 'audio/wav' });
  }

  /*
   * o = {piste, flux (MediaStream), onMorceau(blob, debutMs, dureeS), onNiveau?(0..1)}
   */
  function VoxCapture(o) {
    this.o = o;
    this.actif = false;
    var piste = o.flux && o.flux.getAudioTracks()[0];
    var ctx = contexte();
    if (!piste || !ctx) throw new Error(piste ? 'Audio non pris en charge par ce navigateur' : 'Aucune piste audio');
    this.ctx = ctx;
    this.source = ctx.createMediaStreamSource(new MediaStream([piste]));
    // ScriptProcessor : ancien mais disponible partout (Safari compris) sans fichier séparé
    this.proc = ctx.createScriptProcessor(4096, 1, 1);
    this.muet = ctx.createGain();
    this.muet.gain.value = 0;
    this.ratio = ctx.sampleRate / TAUX;
    this.bruit = 0.004;          // niveau de fond estimé (s'adapte)
    this.preRoll = [];           // derniers blocs avant la parole
    this.morceau = null;         // {blocs, debutMs, duree, silence}
    this.reste = 0;
    var self = this;
    this.proc.onaudioprocess = function (e) { if (self.actif) self.traiter(e.inputBuffer.getChannelData(0)); };
    this.source.connect(this.proc);
    this.proc.connect(this.muet);
    this.muet.connect(ctx.destination);
    this.actif = true;
  }

  /* Rééchantillonne un bloc vers 16 kHz (moyenne sur chaque pas). */
  VoxCapture.prototype.reechantillonner = function (bloc) {
    var r = this.ratio, sortie = [], pos = this.reste;
    while (pos < bloc.length) {
      var debut = Math.floor(pos), fin = Math.min(bloc.length, Math.floor(pos + r)), s = 0, n = 0;
      for (var i = debut; i < Math.max(fin, debut + 1); i++) { s += bloc[i]; n++; }
      sortie.push(s / n);
      pos += r;
    }
    this.reste = pos - bloc.length;
    return Float32Array.from(sortie);
  };

  VoxCapture.prototype.traiter = function (brut) {
    var bloc = this.reechantillonner(brut), duree = bloc.length / TAUX, somme = 0;
    for (var i = 0; i < bloc.length; i++) somme += bloc[i] * bloc[i];
    var rms = Math.sqrt(somme / Math.max(1, bloc.length));
    if (this.o.onNiveau) this.o.onNiveau(Math.min(1, rms * 8));
    var seuil = Math.max(0.012, this.bruit * 3.2), parle = rms > seuil;
    if (!parle) this.bruit = this.bruit * 0.95 + rms * 0.05;           // le fond s'adapte lentement
    else this.bruit = Math.min(this.bruit * 1.002, 0.05);
    var finBlocMs = Date.now();

    if (!this.morceau) {
      this.preRoll.push(bloc);
      var dureePre = 0;
      for (var j = 0; j < this.preRoll.length; j++) dureePre += this.preRoll[j].length / TAUX;
      while (this.preRoll.length > 1 && dureePre - this.preRoll[0].length / TAUX >= PRE_ROLL) { dureePre -= this.preRoll[0].length / TAUX; this.preRoll.shift(); }
      if (parle) {
        this.morceau = { blocs: this.preRoll.slice(), debutMs: finBlocMs - dureePre * 1000, duree: dureePre, parole: duree, silence: 0 };
        this.preRoll = [];
      }
      return;
    }
    var m = this.morceau;
    m.blocs.push(bloc);
    m.duree += duree;
    if (parle) { m.parole += duree; m.silence = 0; } else m.silence += duree;
    var finPhrase = m.silence >= SILENCE_FIN;
    var assezLong = m.duree >= DUREE_VISEE && m.silence >= 0.25;        // petite pause dans un long passage
    if (finPhrase || assezLong || m.duree >= DUREE_MAX) this.terminer();
  };

  VoxCapture.prototype.terminer = function () {
    var m = this.morceau;
    this.morceau = null;
    if (!m || m.parole < DUREE_MIN) return;
    var n = 0, i;
    for (i = 0; i < m.blocs.length; i++) n += m.blocs[i].length;
    var tout = new Float32Array(n), o = 0;
    for (i = 0; i < m.blocs.length; i++) { tout.set(m.blocs[i], o); o += m.blocs[i].length; }
    try { this.o.onMorceau(wav(tout), Math.round(m.debutMs), n / TAUX); } catch (e) {}
  };

  VoxCapture.prototype.arreter = function () {
    if (!this.actif) return;
    this.terminer();             // envoie la dernière phrase
    this.actif = false;
    try { this.source.disconnect(); this.proc.disconnect(); this.muet.disconnect(); } catch (e) {}
    this.proc.onaudioprocess = null;
  };

  /* À appeler pendant un toucher (Safari n'autorise le son qu'après un geste). */
  VoxCapture.reveiller = function () { contexte(); };

  window.VoxCapture = VoxCapture;
})();
