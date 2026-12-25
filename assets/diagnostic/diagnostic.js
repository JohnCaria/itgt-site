/* ITGT AI-GMM self-assessment. Texts: en.json / tr.json (same question ids and option order in both). */
(function () {
  var root = document.getElementById('dg'); if (!root) return;
  var lang = root.getAttribute('data-lang') === 'tr' ? 'tr' : 'en', V = root.getAttribute('data-v') || '1';
  var KEY = 'itgt-aigmm7', D, U, Q, st = { stage: 'intro', i: 0, a: {}, role: '', sum: {} };
  try { var sv = JSON.parse(sessionStorage.getItem(KEY)); if (sv && sv.a) st = sv; } catch (e) {}
  function save() { try { sessionStorage.setItem(KEY, JSON.stringify(st)); } catch (e) {} }
  function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  var ARROW = '<svg aria-hidden="true" class="ic" viewBox="0 0 24 24"><circle cx="12" cy="12" r="11"></circle><path d="M10 7.5l4.5 4.5-4.5 4.5"></path></svg>';
  function answered(q) { return Object.prototype.hasOwnProperty.call(st.a, q.id); }
  function mean(list) { return list.length ? list.reduce(function (x, y) { return x + y; }, 0) / list.length : null; }
  function vals(f) { return Q.filter(function (q) { return f(q) && typeof st.a[q.id] === 'number'; }).map(function (q) { return st.a[q.id]; }); }
  function pct(m) { return m === null ? null : Math.round(m * 100 / 3); }
  function lev(m) { return Math.floor(m + 1e-9); }           // 0..3, a level counts only when it is fully reached
  function score() {
    var dm = D.domains.map(function (_, k) { return mean(vals(function (q) { return q.d === k; })); });
    var m = mean(dm), raw = lev(m), low = Math.min.apply(null, dm), lv = Math.min(raw, lev(low) + 1);
    return { dm: dm, m: m, lv: lv, capped: lv < raw, low: low };
  }
  function go(stage) { st.stage = stage; save(); render(true); }
  function on(sel, fn) { Array.prototype.forEach.call(root.querySelectorAll(sel), function (b) { b.addEventListener('click', function () { fn(b); }); }); }
  function settle() {
    var h = root.querySelector('[data-focus]'); if (h) h.focus({ preventScroll: true });
    var r = root.getBoundingClientRect(); if (r.top < 0 || r.top > window.innerHeight * 0.5) root.scrollIntoView({ block: 'start' });
  }

  function intro() {
    var n = Q.filter(answered).length, W = st.who || {};
    root.innerHTML = '<div class="dg-card dg-intro"><div><div class="lab">' + U.kicker + '</div><h2 class="d2" tabindex="-1" data-focus>' + U.title + '</h2><p class="lead">' + U.intro + '</p><p class="dg-note">' + U.privacy + '</p></div>' +
      '<div class="dg-side"><ul class="dg-facts">' + U.facts.map(function (f) { return '<li>' + f + '</li>'; }).join('') + '</ul>' +
      '<form id="dg-who" novalidate><label class="fld">' + U.fName + ' *<input name="name" autocomplete="name" maxlength="120" required value="' + esc(W.name || '') + '"></label><label class="fld">' + U.fOrg + ' *<input name="org" autocomplete="organization" maxlength="160" required value="' + esc(W.org || '') + '"></label><label class="fld">' + U.fMail + ' *<input name="email" type="email" autocomplete="email" maxlength="160" required value="' + esc(W.email || '') + '"></label><input class="dg-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true"><label class="fld">' + U.role + '<select id="dg-role"><option value=""></option>' + U.roles.map(function (r, k) { return '<option value="' + k + '"' + (st.role === String(k) ? ' selected' : '') + '>' + r + '</option>'; }).join('') + '</select></label>' +
      '<label class="consent"><input name="ok" type="checkbox"' + (W.ok ? ' checked' : '') + '><span>' + U.fOk + '</span></label><button type="submit" class="pill solid" id="dg-go">' + (n ? U.resume : U.start) + ARROW + '</button><p class="form-msg" role="status"></p></form></div></div>';
    root.querySelector('#dg-role').addEventListener('change', function (e) { st.role = e.target.value; save(); });
    var wf = root.querySelector('#dg-who');
    wf.addEventListener('submit', function (e) {
      e.preventDefault();
      var f = wf.elements, w = { name: f.name.value.trim(), org: f.org.value.trim(), email: f.email.value.trim(), ok: f.ok.checked, website: f.website.value };
      var good = { name: !!w.name, org: !!w.org, email: /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(w.email) };
      ['name', 'org', 'email'].forEach(function (k) { f[k].setAttribute('aria-invalid', String(!good[k])); });
      if (!w.name || !w.org || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(w.email)) { var m = wf.querySelector('.form-msg'); m.className = 'form-msg err'; m.textContent = U.fNeed; (!w.name ? f.name : !w.org ? f.org : f.email).focus(); return; }
      st.who = w; go('quiz');
    });
  }

  function quiz() {
    var q = Q[st.i], cur = st.a[q.id], has = answered(q);
    root.innerHTML = '<div class="dg-card dg-quiz"><aside class="dg-rail">' + D.domains.map(function (d, k) {
      var qs = Q.filter(function (x) { return x.d === k; });
      return '<div class="dg-dom' + (k === q.d ? ' act' : '') + '"><span>' + d + '</span><div class="dg-seg" aria-hidden="true">' + qs.map(function (x) { return '<i class="' + (x === q ? 'cur' : answered(x) ? 'done' : '') + '"></i>'; }).join('') + '</div></div>';
    }).join('') + '</aside><div class="dg-main"><div class="dg-top"><span class="lab">' + D.domains[q.d] + '</span><span class="dg-count">' + U.q + ' ' + (st.i + 1) + (lang === 'tr' ? '/' : ' ' + U.of + ' ') + Q.length + '</span></div>' +
      '<div class="dg-bar" aria-hidden="true"><i style="width:' + (100 * (st.i + 1) / Q.length) + '%"></i></div>' +
      '<h2 class="dg-q" tabindex="-1" data-focus>' + esc(q.q) + '</h2><div class="dg-opts">' + q.o.map(function (o, k) {
        return '<button type="button" class="dg-opt' + (has && cur === k ? ' on' : '') + '" aria-pressed="' + (has && cur === k) + '" data-k="' + k + '"><i aria-hidden="true"></i><span>' + esc(o) + '</span></button>';
      }).join('') + (q.na ? '<button type="button" class="dg-opt na' + (has && cur === null ? ' on' : '') + '" aria-pressed="' + (has && cur === null) + '" data-k="na"><i aria-hidden="true"></i><span>' + U.na + '</span></button>' : '') +
      '</div><div class="dg-nav">' + '<button type="button" class="tl back" id="dg-prev">' + U.prev + '</button></div></div></div>';
    on('#dg-prev', function () { if (st.i > 0) { st.i--; go('quiz'); } else go('intro'); });
    var lock = false;
    on('.dg-opt', function (b) {
      if (lock) return; lock = true;
      var k = b.getAttribute('data-k'), v = k === 'na' ? null : +k;   // four options = levels 1 to 4
      if (st.a[q.id] !== v) st.sum = {};
      st.a[q.id] = v; save();
      Array.prototype.forEach.call(root.querySelectorAll('.dg-opt'), function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-pressed', x === b); });
      setTimeout(function () {
        if (st.i < Q.length - 1) { st.i++; go('quiz'); }
        else {
          var miss = Q.findIndex(function (x) { return !answered(x); });
          if (miss > -1) { st.i = miss; go('quiz'); } else go('result');
        }
      }, 240);
    });
  }

  function radar(dm) {
    var c = 210, R = 138, pt = function (k, r) { var t = (k * 60 - 90) * Math.PI / 180; return [(c + 20 + r * Math.cos(t)).toFixed(1), (c - 20 + r * Math.sin(t)).toFixed(1)]; };
    var ring = function (f) { return D.domains.map(function (_, k) { return pt(k, R * f).join(','); }).join(' '); }, s = '';
    for (var n = 5; n > 0; n--) s += '<polygon points="' + ring(n / 5) + '" fill="' + (n % 2 ? '#F3F6FA' : '#fff') + '" stroke="#C5D3E2"/>';
    D.domains.forEach(function (_, k) { var p = pt(k, R); s += '<line x1="' + (c + 20) + '" y1="' + (c - 20) + '" x2="' + p[0] + '" y2="' + p[1] + '" stroke="#C5D3E2"/>'; });
    var P = dm.map(function (m, k) { return pt(k, R * (m + 1) / 5); });
    s += '<polygon points="' + P.map(function (p) { return p.join(','); }).join(' ') + '" fill="rgba(57,92,163,.3)" stroke="#395CA3" stroke-width="2"/>';
    P.forEach(function (p) { s += '<circle cx="' + p[0] + '" cy="' + p[1] + '" r="5" fill="#395CA3" stroke="#fff" stroke-width="2"/>'; });
    D.domains.forEach(function (d, k) {
      var w = d.split(' '), a = [w[0]], p = pt(k, R + 16), an = k % 3 === 0 ? 'middle' : k < 3 ? 'start' : 'end';
      w.slice(1).forEach(function (x) { if ((a[a.length - 1] + ' ' + x).length <= 12) a[a.length - 1] += ' ' + x; else a.push(x); });
      var y0 = +p[1] + (k === 0 ? -(a.length - 1) * 15 : k === 3 ? 10 : 4 - (a.length - 1) * 7.5);
      s += '<text text-anchor="' + an + '">' + a.map(function (x, j) { return '<tspan x="' + p[0] + '" y="' + (y0 + j * 15).toFixed(1) + '">' + x + '</tspan>'; }).join('') + '</text>';
    });
    return '<svg class="dg-radar" viewBox="-30 0 520 390" role="img" aria-label="' + U.radar + ': ' + D.domains.map(function (d, k) { return d + ' ' + pct(dm[k]) + '/100'; }).join(', ') + '">' + s + '</svg>';
  }
  function bars(rows) {
    return rows.map(function (r) { return '<div class="dg-b"><span>' + r[0] + '</span><b>' + (r[1] === null ? U.naS : r[1]) + '</b><div aria-hidden="true"><i style="width:' + (r[1] || 0) + '%"></i></div></div>'; }).join('');
  }
  function refs(q) { return q.src === 'ITGT' ? '<div class="dg-refs"><span>' + U.itgt + '</span></div>' : '<div class="dg-refs">' + (q.act.length ? '<span>EU AI Act: ' + (lang === 'tr' ? 'm. ' : 'Art. ') + q.act.join(', ') + '</span>' : '') + (q.iso.length ? '<span>ISO/IEC 42001: ' + q.iso.join(', ') + '</span>' : '') + (q.nist.length ? '<span>NIST: ' + q.nist.join(', ') + '</span>' : '') + '</div>'; }

  function result() {
    var r = score(), same = r.dm.every(function (m) { return m === r.dm[0]; });
    var acts = Q.filter(function (q) { return typeof st.a[q.id] === 'number' && st.a[q.id] < 3; })
      .sort(function (x, y) { return st.a[x.id] - st.a[y.id] || x.p - y.p || r.dm[x.d] - r.dm[y.d]; }).slice(0, 6)
      .sort(function (x, y) { return x.p - y.p || st.a[x.id] - st.a[y.id]; });
    var ph = [acts.slice(0, 2), acts.slice(2, 4), acts.slice(4, 6)];
    var clause = function (k) { return pct(mean(vals(function (q) { return q.iso.some(function (c) { return c.split('.')[0] === k; }); }))); };
    var fn = function (k) { return pct(mean(vals(function (q) { return q.nist.some(function (c) { return c.indexOf(k + ' ') === 0; }); }))); };
    try { sessionStorage.setItem('itgt-score', 'AI-GMM ' + pct(r.m) + '/100, ' + U.level + ' ' + (r.lv + 1) + ' (' + D.levels[r.lv] + ')'); } catch (e) {}
    root.innerHTML = '<div class="dg-res"><div class="dg-hero"><div class="dg-score"><div class="lab">' + U.overall + '</div><h2 tabindex="-1" data-focus><small>' + U.level + ' ' + (r.lv + 1) + '</small>' + D.levels[r.lv] + '</h2><div class="dg-pct"><b>' + pct(r.m) + '</b>/100</div>' +
      '<div class="dg-steps" aria-hidden="true">' + D.levels.map(function (_, k) { return '<i class="' + (k <= r.lv ? 'f' : '') + '"></i>'; }).join('') + '</div><p>' + D.levelDesc[r.lv] + '</p>' + (r.capped ? '<p class="dg-cap">' + U.cap + '</p>' : r.lv === 3 ? '<p class="dg-cap">' + U.top + '</p>' : '') + '</div>' +
      '<div class="dg-panel dg-rad"><h3 class="d3">' + U.radar + '</h3>' + radar(r.dm) + '</div></div>' +
      '<div class="dg-panel"><h3 class="d3">' + U.sum + '</h3><div id="dg-sum" aria-live="polite"><p class="dg-wait">' + U.sumWait + '</p></div></div>' +
      '<div class="dg-panel"><h3 class="d3">' + U.heat + '</h3><p class="p">' + U.heatP + '</p><div class="dg-heat">' + D.domains.map(function (d, k) {
        return '<div class="dg-hr"><div class="dg-hd">' + d + (r.dm[k] === r.low && !same ? ' <em>' + U.prio + '</em>' : '') + '</div><div class="dg-cells">' + Q.filter(function (q) { return q.d === k; }).map(function (q) {
          var v = st.a[q.id], n = typeof v === 'number', t = q.q + ' ' + (n ? U.level + ' ' + (v + 1) + ': ' + q.o[v] : U.naS);
          return '<span class="c' + (n ? v : 'x') + '" title="' + esc(t) + '" aria-label="' + esc(t) + '" role="img">' + (n ? v + 1 : '·') + '</span>';
        }).join('') + '</div><b>' + pct(r.dm[k]) + '</b></div>';
      }).join('') + '</div></div>' +
      '<div class="dg-panel"><h3 class="d3">' + U.plan + '</h3>' + (acts.length ? '<p class="p">' + U.planP + '</p><div class="dg-plan">' + ph.map(function (g, k) {
        return g.length ? '<div class="dg-ph"><div class="lab">' + U.ph[k] + '</div><div class="dg-pht">' + U.phT[k] + '</div>' + g.map(function (q) {
          return '<div class="dg-act"><p class="dg-do">' + esc(q.a) + '</p><p class="dg-nowt"><b>' + U.now + ', ' + U.level.toLowerCase() + ' ' + (st.a[q.id] + 1) + ':</b> ' + esc(q.o[st.a[q.id]]) + '</p>' + refs(q) + '</div>';
        }).join('') + '</div>' : '';
      }).join('') + '</div>' : '<p class="p">' + U.allgood + '</p>') + '</div>' +
      '<div class="dg-panel"><h3 class="d3">' + U.std + '</h3><p class="p">' + U.stdP + '</p><div class="dg-std"><div><div class="lab">' + U.iso + '</div>' + bars(['4', '5', '6', '7', '8', '9', '10', 'A'].map(function (k) { return [(k === 'A' ? '' : k + '. ') + D.clauses[k], clause(k)]; })) +
      '</div><div><div class="lab">' + U.nist + '</div>' + bars(['GOVERN', 'MAP', 'MEASURE', 'MANAGE'].map(function (k) { return [D.nistF[k], fn(k)]; })) + '</div><div><div class="lab">' + U.actT + '</div>' + bars(D.actG.map(function (g, k) { return [g, pct(mean(vals(function (q) { return q.ag === k; })))]; })) + '</div></div></div>' +
      '<div class="dg-panel dg-lead" id="dg-lead">' + (st.lead ? '<p class="lead" role="status">' + U.fDone + '</p>' : '<div><h3 class="d3">' + U.lead + '</h3><p class="p">' + U.leadP + '</p></div><div><button type="button" class="pill solid" id="dg-req">' + U.fSend + ARROW + '</button><p class="form-msg" role="status"></p></div>') + '</div>' +
      '<div class="dg-end"><button type="button" class="tl" id="dg-print">' + U.print + '</button><button type="button" class="tl" id="dg-again">' + U.again + '</button></div></div>';
    if (!st.sent) { st.sent = 1; save(); notify().catch(function () {}); }
    on('#dg-req', function (btn) {
      var msg = root.querySelector('#dg-lead .form-msg'); btn.disabled = true; msg.className = 'form-msg'; msg.textContent = U.fBusy;
      notify(true).then(function (x) { if (!x.ok) throw 0; st.lead = 1; save(); root.querySelector('#dg-lead').innerHTML = '<p class="lead" role="status">' + U.fDone + '</p>'; })
        .catch(function () { btn.disabled = false; msg.className = 'form-msg err'; msg.textContent = U.fErr; });
    });
    on('#dg-print', function () { window.print(); });
    on('#dg-again', function () { st = { stage: 'intro', i: 0, a: {}, role: st.role, who: st.who, sum: {} }; try { sessionStorage.removeItem('itgt-score'); } catch (e) {} go('intro'); });
    if (st.sum && st.sum[lang]) summary(st.sum[lang]); else {
      var snap = JSON.stringify(st.a);
      fetch('/assets/diagnostic/brief.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lang: lang, role: st.role, a: st.a }) })
        .then(function (x) { if (!x.ok) throw 0; return x.json(); })
        .then(function (j) { if (!j || !j.summary) throw 0; if (JSON.stringify(st.a) !== snap) return; st.sum = st.sum || {}; st.sum[lang] = j; save(); summary(j); })
        .catch(function () { var b = root.querySelector('#dg-sum'); if (b && JSON.stringify(st.a) === snap) b.innerHTML = '<p class="p">' + U.sumErr + '</p>'; });
    }
  }
  function notify(request) {
    return fetch('/assets/diagnostic/notify.php', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lang: lang, role: st.role, a: st.a, who: st.who, request: !!request }) });
  }
  function summary(j) {
    var b = root.querySelector('#dg-sum'); if (!b) return;
    var li = function (a) { return '<ul>' + (a || []).map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul>'; };
    b.innerHTML = '<p class="lead">' + esc(j.summary) + '</p><div class="dg-sg">' + (j.strengths && j.strengths.length ? '<div><div class="lab">' + U.str + '</div>' + li(j.strengths) + '</div>' : '') + (j.gaps && j.gaps.length ? '<div><div class="lab">' + U.gap + '</div>' + li(j.gaps) + '</div>' : '') + '</div><p class="dg-note">' + U.sumAi + '</p>';
  }
  function render(move) {
    if (st.stage === 'result' && !Q.every(answered)) st.stage = 'quiz';
    if (!st.who) st.stage = 'intro';
    document.documentElement.classList.toggle('dg-done', st.stage === 'result');
    (st.stage === 'quiz' ? quiz : st.stage === 'result' ? result : intro)();
    if (move) settle();
  }
  fetch('/assets/diagnostic/' + lang + '.json?v=' + V).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) {
    D = d; U = d.ui; Q = d.questions; st.i = Math.min(st.i || 0, Q.length - 1); render(st.stage !== 'intro' && location.hash === '#test');
  }).catch(function () { root.innerHTML = '<div class="dg-card"><p class="p">' + root.getAttribute('data-err') + '</p></div>'; });
})();
