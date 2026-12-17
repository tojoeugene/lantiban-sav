// Maquette cliquable Lantiban SAV. Vanilla JS, sans réseau. Les règles de droits imitent R17 (+ Q21/Q25 à confirmer).
const S = {
  role: 'agent', state: 'normal', loggedIn: true, loginFails: 0,
  conv: 'c1', selecting: false, sel: new Set(), mode: 'reply', ctx: true,
  cf: {type: 'all', unassigned: false, team: '', agent: ''},
  tv: 'mine', tf: {status: '', prio: '', team: '', agent: '', late: false},
  chargeTeam: null, adminTab: 'users', draft: '',
};
let nextNum = 135;

/* ---------- utilitaires ---------- */
const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const ic = id => `<svg class="i"><use href="#${id}"/></svg>`;
const esc = s => String(s ?? '').replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const me = () => USERS[ROLE_USER[S.role]];
const can = p => PERMS[S.role].includes('*') || PERMS[S.role].includes(p);
const isAdmin = () => S.role === 'admin';
const loading = () => S.state === 'loading';
const empty = () => S.state === 'empty';
const PRIO = {low:'Basse', normal:'Normale', high:'Haute', urgent:'Urgente'};
const TSTAT = {new:'Nouveau', open:'Ouvert', pending:'En attente', resolved:'Résolu', closed:'Fermé'};
const TSTAT_CLASS = {new:'s-new', open:'s-ticket-open', pending:'s-pending', resolved:'s-resolved', closed:'s-closed'};
const prio = (p, label) => `<span class="prio ${p}">${label || PRIO[p]}</span>`;
const tstat = s => `<span class="pill ${TSTAT_CLASS[s]}">${TSTAT[s]}</span>`;
const isOpenT = t => ['new','open','pending'].includes(t.status);
const isLate = t => t.due && t.due < TODAY && isOpenT(t);
const fmtDue = t => {
  if (!t.due) return '<span class="muted">—</span>';
  const d = new Date(t.due + 'T12:00:00');
  const s = d.toLocaleDateString('fr-FR', {day: 'numeric', month: 'short'});
  return isLate(t) ? `<span class="late">${s} · en retard</span>` : s;
};
const who = id => USERS[id] ? USERS[id].short : (PARTICIPANTS[id] ? PARTICIPANTS[id].name : '');
const ini = name => name.split(/[\s-]+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase();
const teamMembers = team => Object.values(USERS).filter(u => u.active && u.teams.includes(team) && u.role !== 'observateur');

// Périmètre (R17, Q25 à confirmer) : équipe de l'utilisateur, ou affecté à lui, ou créé par lui.
const inScope = (item, withCreator = true) => isAdmin() || me().teams.includes(item.team) || item.agent === me().id || (withCreator && item.createdBy === me().id);
const convs = () => can('conv.view') ? Object.values(CONVS).filter(c => inScope(c, false)) : [];
const tickets = () => Object.values(TICKETS).filter(t => inScope(t));

function toast(text, err) {
  const el = document.createElement('div');
  el.className = 'toast' + (err ? ' err' : '');
  el.textContent = text;
  $('#toasts').appendChild(el);
  setTimeout(() => el.remove(), 3500);
}

/* ---------- dialogue et popover ---------- */
function dialog(title, body, footer, mount) {
  closeDialog();
  const sc = document.createElement('div');
  sc.className = 'scrim'; sc.id = 'scrim';
  sc.innerHTML = `<div class="dialog" role="dialog" aria-modal="true" aria-label="${esc(title)}"><header><h2>${title}</h2><button class="btn ghost sm x" data-close aria-label="Fermer">${ic('x')}</button></header><div class="body">${body}</div><footer>${footer}</footer></div>`;
  document.body.appendChild(sc);
  sc.addEventListener('click', e => { if (e.target === sc || e.target.closest('[data-close]')) closeDialog(); });
  const f = sc.querySelector('input,select,textarea'); if (f) f.focus();
  if (mount) mount(sc);
}
function closeDialog() { const d = $('#scrim'); if (d) d.remove(); }
function pop(anchor, html, mount) {
  closePop();
  const p = document.createElement('div');
  p.className = 'pop'; p.id = 'pop'; p.innerHTML = html;
  document.body.appendChild(p);
  const r = anchor.getBoundingClientRect();
  let top = r.bottom + 4, left = r.left;
  if (top + p.offsetHeight > innerHeight - 8) top = r.top - p.offsetHeight - 4;
  if (left + p.offsetWidth > innerWidth - 8) left = innerWidth - p.offsetWidth - 8;
  p.style.top = top + 'px'; p.style.left = left + 'px';
  if (mount) mount(p);
  setTimeout(() => document.addEventListener('click', outside), 0);
  function outside(e) { if (!p.contains(e.target)) { closePop(); document.removeEventListener('click', outside); } }
}
function closePop() { const p = $('#pop'); if (p) p.remove(); }

/* ---------- navigation ---------- */
function route() { return (location.hash || '#/').slice(1).split('?')[0].split('/').filter(Boolean); }
function go(h) { location.hash = h; }

function nav(active) {
  const myOpen = tickets().filter(t => t.agent === me().id && isOpenT(t)).length;
  const openConvs = convs().filter(c => c.status === 'open').length;
  const unreadNotif = (NOTIFS[me().id] || []).some(n => n.unread);
  const item = (href, icon, label, key, extra = '') => `<a href="${href}" class="${active === key ? 'on' : ''}" title="${label}">${ic(icon)}<span class="txt">${label}</span>${extra}</a>`;
  const admin = [
    can('tags.manage') && item('#/admin/tags', 'tag', 'Tags', 'tags'),
    can('canned.manage') && item('#/admin/reponses', 'lines', 'Réponses prédéfinies', 'canned'),
    can('users.manage') && item('#/admin/utilisateurs', 'users', 'Équipes et utilisateurs', 'users'),
    can('bots.manage') && item('#/admin/bots', 'bot', 'Bots Telegram', 'bots'),
  ].filter(Boolean).join('');
  return `<nav class="nav" aria-label="Navigation principale">
    <div class="brand"><img src="megaphone.png" alt=""><span class="wm">lanti<em>ban</em><small>Helpdesk SAV</small></span></div>
    ${item('#/', 'dash', 'Tableau de bord', 'dash')}
    ${can('conv.view') ? item('#/conversations', 'msg', 'Conversations', 'conv', `<span class="n">${empty() ? 0 : openConvs}</span>`) : ''}
    ${item('#/tickets', 'ticket', 'Tickets', 'tickets', myOpen && !empty() ? `<span class="n">${myOpen}</span>` : '')}
    ${can('charge.view') ? item('#/charge', 'gauge', 'Charge de l\u2019équipe', 'charge') : ''}
    ${item('#/clients', 'user', 'Clients', 'clients')}
    <a id="nav-notif" class="${active === 'notif' ? 'on' : ''}" title="Notifications">${ic('bell')}<span class="txt">Notifications</span>${unreadNotif ? '<span class="dot" aria-label="non lues"></span>' : ''}</a>
    ${admin ? `<div class="lbl">Administration</div>${admin}` : ''}
    <div class="me"><button id="me-btn"><span class="av">${me().ini}</span><span class="txt"><b>${me().name}</b><br><small class="muted">${ROLES[S.role]} · ${me().teams.map(t => TEAMS[t]).join(', ')}</small></span></button></div>
  </nav>`;
}

function render() {
  closePop();
  document.body.classList.toggle('rt-off', S.state === 'rt');
  const shell = $('#shell');
  const r = route();
  if (!S.loggedIn || r[0] === 'login') { shell.innerHTML = viewLogin(); bindLogin(); return; }
  let key = 'dash', content = '';
  const deny = () => `<div class="page"><div class="empty" style="margin-top:60px">${ic('lock')}<h3>Vous n'avez pas accès à cette page.</h3><p>Votre rôle (${ROLES[S.role]}) ne le permet pas.</p><a class="btn" href="#/">Retour au tableau de bord</a></div></div>`;
  switch (r[0]) {
    case undefined: key = 'dash'; content = viewDashboard(); break;
    case 'conversations': key = 'conv'; content = can('conv.view') ? viewInbox(r[1]) : deny(); break;
    case 'tickets': key = 'tickets'; content = r[1] ? viewTicket(r[1]) : viewTickets(); break;
    case 'charge': key = 'charge'; content = can('charge.view') ? viewCharge() : deny(); break;
    case 'clients': key = 'clients'; content = r[1] ? viewClient(r[1]) : viewClients(); break;
    case 'participants': key = 'clients'; content = viewParticipant(r[1]); break;
    case 'notifications': key = 'notif'; content = viewNotifs(); break;
    case 'admin':
      if (r[1] === 'tags') { key = 'tags'; content = can('tags.manage') ? viewTags() : deny(); }
      else if (r[1] === 'reponses') { key = 'canned'; content = can('canned.manage') ? viewCanned() : deny(); }
      else if (r[1] === 'utilisateurs') { key = 'users'; content = can('users.manage') ? viewUsers() : deny(); }
      else if (r[1] === 'bots') { key = 'bots'; content = can('bots.manage') ? viewBots() : deny(); }
      break;
    default: content = deny();
  }
  shell.innerHTML = nav(key) + `<div class="main"><div class="rt-banner" role="status">Connexion temps réel perdue. Reconnexion… Les actions restent possibles ; rechargez pour voir les nouveaux messages.</div>${content}</div>`;
  bindNav();
  bindAll();
}

function bindNav() {
  $('#nav-notif').onclick = e => {
    const list = NOTIFS[me().id] || [];
    pop(e.currentTarget, `<div style="padding:6px 10px 8px;display:flex;align-items:center"><b>Notifications</b><a style="margin-left:auto;font-size:12.5px" id="np-read">Tout marquer comme lu</a></div>
      ${list.length ? list.map((n, i) => `<button class="it" data-n="${i}" style="${n.unread ? 'font-weight:600' : ''}">${n.unread ? '<span class="badge" style="min-width:8px;height:8px;padding:0;margin-right:6px"></span>' : ''}${esc(n.text)}<small>${esc(n.sub)}</small></button>`).join('') : '<p class="muted" style="padding:8px 10px">Aucune notification.</p>'}
      <div style="border-top:1px solid var(--border);margin-top:4px;padding:6px 10px 2px"><a href="#/notifications">Voir toutes les notifications</a></div>`, p => {
      $$('[data-n]', p).forEach(b => b.onclick = () => { const n = list[+b.dataset.n]; n.unread = false; closePop(); go(n.go); });
      $('#np-read', p).onclick = () => { list.forEach(n => n.unread = false); closePop(); render(); };
    });
  };
  $('#me-btn').onclick = e => pop(e.currentTarget, `<div class="overline" style="padding:6px 10px">Thème</div>
      <button class="it" data-t="light">${ic('sun')} Clair</button><button class="it" data-t="dark">${ic('sun')} Sombre</button><button class="it" data-t="system">${ic('sun')} Comme le système</button>
      <div style="border-top:1px solid var(--border);margin:4px 0"></div><button class="it" id="logout">${ic('logout')} Se déconnecter</button>`, p => {
    $$('[data-t]', p).forEach(b => b.onclick = () => { setTheme(b.dataset.t === 'system' ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : b.dataset.t); closePop(); });
    $('#logout', p).onclick = () => { S.loggedIn = false; closePop(); go('#/login'); render(); };
  });
}

/* ---------- connexion ---------- */
function viewLogin() {
  const locked = S.loginFails >= 5;
  return `<div class="login"><form class="card" id="login" novalidate>
    <div class="brand"><img src="megaphone.png" alt=""><span class="wm">lanti<em>ban</em><small>Helpdesk SAV</small></span></div>
    <div class="field"><label for="em">Adresse e-mail</label><input class="input" id="em" type="email" autocomplete="username" value="${me().email}"></div>
    <div class="field"><label for="pw">Mot de passe</label><input class="input" id="pw" type="password" autocomplete="current-password" placeholder="Tapez « x » pour voir l'erreur"></div>
    <p class="errline sm" id="lerr" style="margin:-4px 0 10px">${locked ? 'Trop de tentatives. Réessayez dans 60 secondes.' : ''}</p>
    <button class="btn primary" style="width:100%;justify-content:center" ${locked ? 'disabled' : ''}>Se connecter</button>
    <p class="muted sm" style="margin-top:14px">Mot de passe oublié ? Demandez à un administrateur de vous en générer un nouveau.</p>
  </form></div>`;
}
function bindLogin() {
  $('#login').onsubmit = e => {
    e.preventDefault();
    const em = $('#em').value.trim(), pw = $('#pw').value;
    if (!em || !pw) { $('#lerr').textContent = 'Renseignez votre adresse e-mail et votre mot de passe.'; return; }
    if (pw === 'x') { S.loginFails++; $('#lerr').textContent = S.loginFails >= 5 ? 'Trop de tentatives. Réessayez dans 60 secondes.' : 'Adresse e-mail ou mot de passe incorrect.'; if (S.loginFails >= 5) render(); return; }
    S.loggedIn = true; S.loginFails = 0; go('#/'); render();
  };
}

/* ---------- tableau de bord ---------- */
function viewDashboard() {
  const cs = convs(), ts = tickets();
  const z = empty();
  const kp = (label, v, href, alert, icon) => `<a class="kpi ${alert && v ? 'alert' : ''}" href="${href}" style="text-decoration:none;color:inherit"><span class="l">${ic(icon)}${label}</span><div class="v">${loading() ? '<div class="sk" style="height:26px;width:50px"></div>' : (z ? 0 : v)}</div></a>`;
  let kpis;
  if (can('conv.view')) {
    kpis = kp('Conversations ouvertes', cs.filter(c => c.status === 'open').length, '#/conversations', false, 'msg')
      + kp('Non affectées', cs.filter(c => c.status === 'open' && !c.agent).length, '#/conversations?na', false, 'assign')
      + kp('Urgentes', cs.filter(c => c.status === 'open' && c.prio === 'urgent').length, '#/conversations', true, 'alert')
      + kp('Tickets ouverts', ts.filter(isOpenT).length, '#/tickets', false, 'ticket');
  } else {
    const mine = ts.filter(t => t.agent === me().id && isOpenT(t));
    kpis = kp('Mes tickets ouverts', mine.length, '#/tickets', false, 'ticket')
      + kp('En retard', mine.filter(isLate).length, '#/tickets', true, 'clock')
      + kp('Urgents', mine.filter(t => t.prio === 'urgent').length, '#/tickets', true, 'alert')
      + kp('Non affectés (équipe)', ts.filter(t => isOpenT(t) && !t.agent && me().teams.includes(t.team)).length, '#/tickets', false, 'assign');
  }
  const mineT = z ? [] : ts.filter(t => t.agent === me().id && isOpenT(t)).sort((a, b) => (isLate(b) - isLate(a)) || ((a.due || '9') > (b.due || '9') ? 1 : -1));
  const taskRow = t => `<div class="task" data-go="#/tickets/${t.id}"><span class="mono muted">${t.num}</span><b>${esc(t.title)}</b>${tstat(t.status)}<span class="meta">${prio(t.prio)}· ${TEAMS[t.team]} · Échéance ${fmtDue(t)}</span></div>`;
  const skRows = n => Array.from({length: n}, () => `<div class="task"><div class="sk" style="width:80px"></div><div class="sk"></div><div class="sk" style="width:60px"></div></div>`).join('');
  const myConvs = z ? [] : cs.filter(c => c.agent === me().id && c.status === 'open');
  const myReq = z ? [] : ts.filter(t => t.createdBy === me().id && t.agent !== me().id && isOpenT(t));
  const teamUn = z ? [] : ts.filter(t => isOpenT(t) && !t.agent && me().teams.includes(t.team));
  let right = '';
  if (can('conv.reply')) right += `<div class="card" style="margin-bottom:14px"><div class="card-h"><h2>Mes conversations</h2><span class="muted sm">${myConvs.length}</span></div>${loading() ? skRows(3) : myConvs.length ? myConvs.map(c => `<div class="task" data-go="#/conversations/${c.id}"><span class="av">${ini(c.name)}</span><b>${esc(c.name)}</b>${c.unread ? `<span class="badge">${c.unread}</span>` : '<span></span>'}<span class="meta">${prio(c.prio)}· ${TEAMS[c.team]}</span></div>`).join('') : '<p class="muted card-b">Aucune conversation affectée.</p>'}</div>`;
  if (can('ticket.create')) right += `<div class="card" style="margin-bottom:14px"><div class="card-h"><h2>Mes demandes</h2><span class="muted sm">tickets que j'ai confiés</span></div>${loading() ? skRows(2) : myReq.length ? myReq.map(taskRow).join('') : '<p class="muted card-b">Aucune demande en cours.</p>'}</div>`;
  if (S.role === 'intervenant') right += `<div class="card"><div class="card-h"><h2>Non affectés dans mon équipe</h2></div>${teamUn.length ? teamUn.map(t => `<div class="task"><span class="mono muted">${t.num}</span><b data-go="#/tickets/${t.id}" style="cursor:pointer">${esc(t.title)}</b><button class="btn sm" data-selfassign="${t.id}">M'affecter</button><span class="meta">${prio(t.prio)}· Échéance ${fmtDue(t)}</span></div>`).join('') : '<p class="muted card-b">Aucun ticket en attente.</p>'}</div>`;
  if (S.role === 'observateur') right = `<div class="card card-b"><b>Lecture seule</b><p class="muted sm" style="margin-top:4px">Vous consultez les conversations et tickets de votre périmètre sans pouvoir agir.</p></div>`;
  const left = S.role === 'observateur' ? '' : `<div class="card"><div class="card-h"><h2>Mes tâches</h2><span class="muted sm">tickets qui me sont affectés, les plus urgents d'abord</span></div>${loading() ? skRows(4) : mineT.length ? mineT.map(taskRow).join('') : '<div class="empty">' + ic('done') + '<h3>Aucune tâche en cours.</h3></div>'}</div>`;
  return `<div class="page"><div class="ph"><h1>Bonjour ${me().name.split(' ')[0]}</h1><span class="muted">Mercredi 17 décembre · ${me().teams.map(t => TEAMS[t]).join(', ')}</span></div>
    <div class="kpis">${kpis}</div>
    <div class="cols"><div>${left}</div><div>${right}</div></div></div>`;
}

/* ---------- conversations ---------- */
function viewInbox(id) {
  if (id) S.conv = id;
  if (location.hash.includes('?na')) S.cf.unassigned = true;
  let list = convs();
  const f = S.cf;
  if (f.type !== 'all') list = list.filter(c => c.kind === f.type);
  if (f.unassigned) list = list.filter(c => !c.agent);
  if (f.team) list = list.filter(c => c.team === f.team);
  if (f.agent) list = list.filter(c => c.agent === f.agent);
  if (empty()) list = [];
  const active = f.type !== 'all' || f.unassigned || f.team || f.agent;
  const nUn = convs().filter(c => !c.agent && c.status === 'open').length;
  const teams = isAdmin() ? Object.keys(TEAMS) : me().teams;
  const agents = [...new Set(convs().map(c => c.agent).filter(Boolean))];
  const rows = loading() ? Array.from({length: 7}, () => `<div class="row"><span class="av"></span><div class="sk" style="width:60%"></div><div class="sk" style="width:30px"></div><div class="sk" style="grid-column:2/4"></div></div>`).join('')
    : list.length ? list.map(c => {
      const last = (MSGS[c.id] || []).slice(-1)[0];
      const lastTxt = last ? (last.dir === 'out' ? 'Vous : ' : (c.kind === 'group' ? who(last.who) + ' : ' : '')) + (last.text || 'Pièce jointe : ' + last.att.name) : '';
      return `<div class="row ${c.id === S.conv ? 'on' : ''} ${c.unread ? 'unread' : ''} ${c.status === 'closed' ? 'closed' : ''}" tabindex="0" data-conv="${c.id}">
        <span class="av">${ini(c.name)}</span>
        <span class="who"><span class="t">${esc(c.name)}</span><span class="typ">${c.kind === 'group' ? 'Groupe' : 'Privé'}</span></span>
        <span class="time">${c.time}</span>
        <span class="last">${c.topic ? '# ' + esc(c.topic) + ' — ' : ''}${esc(lastTxt)}</span>
        ${c.unread ? `<span class="badge" aria-label="${c.unread} non lus">${c.unread}</span>` : '<span></span>'}
        <span class="meta">${c.status === 'closed' ? 'Fermée' : prio(c.prio)} · ${TEAMS[c.team]} · ${c.agent ? who(c.agent) : '<span class="warn">Non affectée</span>'}</span></div>`;
    }).join('')
    : `<div class="empty">${ic('filter')}<h3>${active ? 'Aucune conversation ne correspond à ces filtres.' : 'Aucune conversation pour l\u2019instant.'}</h3><p class="sm">${active ? 'Modifiez ou effacez les filtres.' : 'Les messages reçus par vos bots apparaîtront ici.'}</p>${active ? '<button class="btn" id="cf-clear">Effacer les filtres</button>' : ''}</div>`;
  const c = CONVS[S.conv];
  const showThread = c && inScope(c, false) && !empty() && !loading();
  return `<div class="inbox">
    <section class="list" aria-label="Liste des conversations">
      <div class="lh"><h1>Conversations <small>${empty() ? 0 : convs().filter(c => c.status === 'open').length} ouvertes</small></h1>
        <div class="filters">
          <button class="chip" data-cft="all" aria-pressed="${f.type === 'all'}">Toutes</button>
          <button class="chip" data-cft="private" aria-pressed="${f.type === 'private'}">Privées</button>
          <button class="chip" data-cft="group" aria-pressed="${f.type === 'group'}">Groupes</button>
          <button class="chip" id="cf-un" aria-pressed="${f.unassigned}">Non affectées · ${empty() ? 0 : nUn}</button>
          <select class="input" id="cf-team" aria-label="Équipe"><option value="">Équipe</option>${teams.map(t => `<option value="${t}" ${f.team === t ? 'selected' : ''}>${TEAMS[t]}</option>`).join('')}</select>
          <select class="input" id="cf-agent" aria-label="Agent"><option value="">Agent</option>${agents.map(a => `<option value="${a}" ${f.agent === a ? 'selected' : ''}>${who(a)}</option>`).join('')}</select>
        </div></div>
      <div class="rows">${rows}</div>
    </section>
    ${showThread ? viewThread(c) : `<div class="noselect"><div>${ic('msg')}<p style="margin-top:8px">${loading() ? 'Chargement…' : 'Sélectionnez une conversation pour l\u2019afficher.'}</p></div></div>`}
  </div>`;
}

function viewThread(c) {
  const p = c.participant ? PARTICIPANTS[c.participant] : null;
  const bot = BOTS[c.bot];
  const ro = !can('conv.reply');
  const ctTickets = Object.values(TICKETS).filter(t => t.conv === c.id);
  const msgs = MSGS[c.id] || [];
  const msgTickets = m => ctTickets.filter(t => t.msgs.includes(m.id));
  const stream = msgs.map(m => {
    const chips = msgTickets(m).map(t => `<span class="tchip" data-go="#/tickets/${t.id}" title="${esc(t.title)}">${t.num} · ${TSTAT[t.status]}</span>`).join('');
    const canSel = can('ticket.create') && m.dir !== 'note';
    const ck = canSel ? `<label class="ck"><input type="checkbox" data-sel="${m.id}" ${S.sel.has(m.id) ? 'checked' : ''} aria-label="Sélectionner ce message"></label>` : '';
    const qa = canSel && !S.selecting ? `<button class="btn sm qa" data-quick="${m.id}" title="Créer un ticket à partir de ce message">${ic('ticket')}</button>` : '';
    let body;
    if (m.att) {
      body = m.att.tooLarge
        ? `<div class="att bad">${ic('video')}<span><b>${esc(m.att.name)}</b> · ${m.att.size}<br><small>Fichier trop volumineux pour être récupéré (limite 20 Mo).</small></span></div>`
        : m.att.kind === 'image' ? `<div class="att"><span class="thumb">aperçu</span><span><b>${esc(m.att.name)}</b><br><small class="muted">Image · ${m.att.size}</small></span></div>`
        : `<div class="att">${ic('clip')}<span><b>${esc(m.att.name)}</b><br><small class="muted">${m.att.size}</small></span></div>`;
    } else body = `<div class="b">${esc(m.text).replace(/@(Hery R\.|Fanja R\.|Mamy R\.|Tiana A\.)/g, '<b>@$1</b>')}</div>`;
    if (m.dir === 'note') return `<div class="msg note"><div class="col"><span class="h"><span style="display:inline-flex;gap:4px;align-items:center;font-weight:600">${ic('lock')}Note interne · jamais envoyée au client</span><b>${who(m.who)}</b><span>${m.at}</span></span>${body}</div></div>`;
    const st = m.dir === 'out' ? (m.send === 'pending' ? `<span class="st">${ic('clock')}Envoi en cours…</span>` : m.send === 'failed' ? `<span class="st fail">${ic('alert')}Échec de l'envoi · <a data-retry="${m.id}">Réessayer</a></span>` : `<span class="st">${ic('check')}Envoyé</span>`) : '';
    return `<div class="msg ${m.dir} ${S.sel.has(m.id) ? 'sel' : ''}">${ck}<div class="col"><span class="h"><b>${who(m.who)}</b><span>${m.at}</span>${st}</span>${body}${chips ? `<span class="chips">${chips}</span>` : ''}</div>${qa}</div>`;
  }).join('');
  const hist = (CONV_HISTORY[c.id] || []).map(h => `<li><b>${h[2]}</b>${h[1] ? ' · ' + who(h[1]) : ''} · ${h[0]}</li>`).join('') || '<li>Aucune action enregistrée.</li>';
  const participantBlock = p ? `<h3 class="overline">Participant Telegram</h3><dl><dt>Nom</dt><dd><a href="#/participants/${p.id}">${esc(p.name)}</a></dd><dt>Utilisateur</dt><dd>${p.username ? '@' + p.username : '<span class="muted">—</span>'}</dd><dt>ID</dt><dd class="mono">${p.tgId}</dd></dl>
      <h3 class="overline">Client</h3>${p.client ? `<a href="#/clients/${p.client}">${esc(CLIENTS[p.client].name)}</a>` : `<p class="muted">Aucun client lié.</p>${can('client.create') ? '<a id="link-client">Lier à un client</a>' : ''}`}`
    : `<h3 class="overline">Groupe</h3><dl><dt>Bot</dt><dd>@${bot.username}</dd>${c.topic ? `<dt>Sujet</dt><dd># ${esc(c.topic)}</dd>` : ''}</dl>
      <h3 class="overline">Participants</h3><ul>${c.members.map(id => `<li><a href="#/participants/${id}">${esc(PARTICIPANTS[id].name)}</a>${PARTICIPANTS[id].client ? ' · ' + esc(CLIENTS[PARTICIPANTS[id].client].name) : ''}</li>`).join('')}</ul>`;
  return `<main class="thread ${S.selecting ? 'selecting' : ''}" aria-label="Conversation">
    <header class="dh">
      <div class="dh-top">
        <span class="av">${ini(c.name)}</span>
        <div><h2>${esc(c.name)}${c.topic ? ` <span class="muted" style="font-weight:500"># ${esc(c.topic)}</span>` : ''}</h2>
          <div class="sub"><span class="typ">${c.kind === 'group' ? 'Groupe' : 'Privé'}</span>${p && p.username ? '@' + p.username + ' ·' : ''} via <b>@${bot.username}</b>${ro ? ' <span class="ro">Lecture seule</span>' : ''}</div></div>
        <div class="actions">
          ${can('assign.self') ? `<button class="btn" id="c-assign">${ic('assign')}Affecter</button>` : ''}
          ${can('conv.status') ? `<button class="btn" id="c-prio">${ic('flag')}Priorité</button><button class="btn" id="c-close">${ic('done')}${c.status === 'open' ? 'Fermer' : 'Rouvrir'}</button>` : ''}
          ${can('ticket.create') ? `<button class="btn" id="c-select">${ic('select')}Sélectionner des messages</button>` : ''}
          <button class="btn ghost" id="c-ctx" title="Panneau de contexte ( ] )" aria-label="Panneau de contexte">${ic('sidebar')}</button>
        </div>
      </div>
      <div class="sub">
        <span class="pill ${c.status === 'open' ? 's-open' : 's-closed'}">${c.status === 'open' ? 'Ouverte' : 'Fermée'}</span>
        ${prio(c.prio, 'Priorité ' + PRIO[c.prio].toLowerCase())} ·
        <span>Équipe <b>${TEAMS[c.team]}</b> · ${c.agent ? `Agent <b>${who(c.agent)}</b>` : '<span class="warn">Non affectée</span>'}</span>
        <span>· ${ic('tag')} ${c.tags.map(t => `<span class="tag">${esc(t)}</span>`).join(' ')} ${can('tags.apply') ? '<a id="c-tag">+ Tag</a>' : ''}</span>
      </div>
    </header>
    <div style="flex:1;min-height:0;display:flex">
      <div style="flex:1;min-width:0;display:flex;flex-direction:column">
        <div class="stream" id="stream" aria-live="polite"><span class="day">Aujourd'hui</span>${stream}</div>
        <div class="selbar" role="region" aria-label="Sélection"><b>${S.sel.size} message${S.sel.size > 1 ? 's' : ''} sélectionné${S.sel.size > 1 ? 's' : ''}</b>
          <button class="btn primary" id="sb-create" ${S.sel.size ? '' : 'disabled'}>${ic('ticket')}Créer un ticket</button>
          <button class="btn" id="sb-add" ${S.sel.size && ctTickets.length ? '' : 'disabled'}>Ajouter à un ticket existant</button>
          <button class="btn" id="sb-cancel" style="margin-left:auto">Annuler</button></div>
        ${ro ? '' : `<div class="composer ${S.mode === 'note' ? 'is-note' : ''}" id="composer">
          <div class="ctabs" role="tablist">
            <button role="tab" data-m="reply" aria-selected="${S.mode === 'reply'}">${ic('send')}Répondre sur Telegram</button>
            <button role="tab" data-m="note" aria-selected="${S.mode === 'note'}">${ic('lock')}Note interne</button>
          </div>
          <textarea id="ta" aria-label="Message" placeholder="${S.mode === 'note' ? 'Note visible uniquement par l\u2019équipe. Elle ne sera jamais envoyée sur Telegram. Mentionnez un collègue avec @.' : 'Écrire une réponse à ' + esc(c.name) + '… (tapez « échec » pour simuler un refus Telegram)'}">${esc(S.draft)}</textarea>
          <div class="ctools">
            ${S.mode === 'reply' ? `<button class="btn" id="c-attach" title="20 Mo maximum">${ic('clip')}Joindre</button><button class="btn" id="c-canned">${ic('lines')}Réponses prédéfinies</button>` : ''}
            <span class="hint">Ctrl + Entrée pour ${S.mode === 'note' ? 'ajouter' : 'envoyer'}</span>
            <button class="btn primary" id="c-send">${ic(S.mode === 'note' ? 'lock' : 'send')}${S.mode === 'note' ? 'Ajouter la note' : 'Envoyer'}</button>
          </div></div>`}
      </div>
      <aside class="ctx auto ${S.ctx ? '' : 'collapsed'}" aria-label="Contexte" style="${S.ctx ? 'display:block' : ''}">
        ${participantBlock}
        <h3 class="overline">Tickets de cette conversation (${ctTickets.length})</h3>
        ${ctTickets.length ? `<div style="display:flex;flex-direction:column;gap:6px">${ctTickets.map(t => `<div class="tk" data-go="#/tickets/${t.id}"><span><span class="mono">${t.num}</span> ${tstat(t.status)}</span><span>${esc(t.title)}</span><span class="muted">${t.agent ? who(t.agent) : 'Non affecté'} · ${TEAMS[t.team]}</span></div>`).join('')}</div>` : '<p class="muted">Aucun ticket.</p>'}
        <h3 class="overline">Historique</h3><ul>${hist}</ul>
        <h3 class="overline">Raccourcis</h3><ul><li><span class="kbd">J</span> <span class="kbd">K</span> suivante / précédente</li><li><span class="kbd">R</span> répondre · <span class="kbd">N</span> note interne</li><li><span class="kbd">S</span> sélectionner · <span class="kbd">T</span> créer un ticket</li><li><span class="kbd">A</span> affecter · <span class="kbd">]</span> ce panneau</li></ul>
      </aside>
    </div>
  </main>`;
}

/* ---------- dialogues métier ---------- */
function ticketForm(opts) {
  const {msgs = [], conv = null} = opts;
  const c = conv && CONVS[conv];
  const authors = [...new Set(msgs.map(id => (MSGS[conv] || []).find(m => m.id === id)).filter(m => m && m.dir === 'in').map(m => m.who))];
  const sugClient = authors.map(a => PARTICIPANTS[a] && PARTICIPANTS[a].client).find(Boolean) || '';
  const preview = msgs.map(id => (MSGS[conv] || []).find(m => m.id === id)).filter(Boolean);
  const defTeam = c ? c.team : me().teams[0];
  return `${preview.length ? `<div class="field"><label>Messages liés (${preview.length})</label><div class="linked">${preview.map(m => `<div class="lm"><div class="h"><b>${who(m.who)}</b> · ${m.at}</div>${esc(m.text || m.att.name)}</div>`).join('')}</div></div>`
    : `<p class="muted sm" style="margin-bottom:12px">${ic('link')} Ticket sans conversation (Q20). Vous pourrez y lier des messages plus tard depuis une conversation.</p>`}
    <div class="field"><label for="f-title">Titre *</label><input class="input" id="f-title" value="${preview.length ? esc((preview[0].text || '').slice(0, 60)) : ''}"><span class="err hidden" id="e-title">Indiquez un titre.</span></div>
    <div class="field"><label for="f-desc">Description</label><textarea class="input" id="f-desc">${preview.map(m => '« ' + (m.text || m.att.name) + ' »').join('\n')}</textarea></div>
    <div class="grid2">
      <div class="field"><label for="f-client">Client</label><select class="input" id="f-client"><option value="">Aucun</option>${Object.values(CLIENTS).map(k => `<option value="${k.id}" ${k.id === sugClient ? 'selected' : ''}>${esc(k.name)}</option>`).join('')}</select>${sugClient ? '<span class="muted sm">Proposé d\u2019après l\u2019auteur des messages.</span>' : ''}</div>
      <div class="field"><label for="f-due">Échéance</label><input class="input" type="date" id="f-due"></div>
      <div class="field"><label for="f-status">Statut</label><select class="input" id="f-status">${Object.entries(TSTAT).slice(0, 3).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}</select></div>
      <div class="field"><label for="f-prio">Priorité</label><select class="input" id="f-prio">${Object.entries(PRIO).map(([k, v]) => `<option value="${k}" ${k === 'normal' ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
      <div class="field"><label for="f-team">Équipe *</label><select class="input" id="f-team">${Object.entries(TEAMS).map(([k, v]) => `<option value="${k}" ${k === defTeam ? 'selected' : ''}>${v}</option>`).join('')}</select><span class="muted sm">Toutes les équipes, y compris Direction (Q25).</span></div>
      <div class="field"><label for="f-agent">Responsable</label><select class="input" id="f-agent"></select><span class="muted sm">Facultatif si l'équipe suffit.</span></div>
    </div>
    <div class="field"><label>Tags</label><div style="display:flex;gap:6px;flex-wrap:wrap">${TAGS.map(t => `<button type="button" class="chip" aria-pressed="false" data-ftag="${esc(t.name)}">${esc(t.name)}</button>`).join('')}</div></div>`;
}
function fillAgents(scope) {
  const team = $('#f-team', scope).value;
  $('#f-agent', scope).innerHTML = `<option value="">Personne en particulier</option>` + teamMembers(team).map(u => `<option value="${u.id}">${u.name} · ${ROLES[u.role]}</option>`).join('');
}
function openNewTicket(opts = {}) {
  dialog('Nouveau ticket', ticketForm(opts), `<button class="btn" data-close>Annuler</button><button class="btn primary" id="f-ok">Créer le ticket</button>`, sc => {
    fillAgents(sc);
    $('#f-team', sc).onchange = () => fillAgents(sc);
    $$('[data-ftag]', sc).forEach(b => b.onclick = () => b.setAttribute('aria-pressed', b.getAttribute('aria-pressed') !== 'true'));
    $('#f-ok', sc).onclick = () => {
      const title = $('#f-title', sc).value.trim();
      if (!title) { $('#e-title', sc).classList.remove('hidden'); $('#f-title', sc).classList.add('bad'); $('#f-title', sc).focus(); return; }
      const id = 't' + nextNum, num = 'SAV-000' + nextNum; nextNum++;
      const agent = $('#f-agent', sc).value || null;
      TICKETS[id] = {id, num, title, client: $('#f-client', sc).value || null, conv: opts.conv || null, status: $('#f-status', sc).value, prio: $('#f-prio', sc).value, team: $('#f-team', sc).value, agent, due: $('#f-due', sc).value || null, created: 'Aujourd\u2019hui', createdBy: me().id, msgs: [...(opts.msgs || [])], tags: $$('[data-ftag][aria-pressed=true]', sc).map(b => b.dataset.ftag), desc: $('#f-desc', sc).value, comments: [], history: [['maintenant', me().id, 'Ticket créé' + (agent ? ', affecté à ' + who(agent) : '')]]};
      closeDialog(); S.selecting = false; S.sel.clear();
      toast(`Ticket ${num} créé.` + (agent && agent !== me().id ? ` ${who(agent)} est notifié.` : ''));
      if (opts.conv) render(); else go('#/tickets/' + id);
    };
  });
}
function openAddExisting() {
  const ts = Object.values(TICKETS).filter(t => t.conv === S.conv);
  dialog('Ajouter à un ticket existant', `<p class="muted sm" style="margin-bottom:10px">${S.sel.size} message(s) à ajouter. Seuls les tickets de cette conversation sont proposés (Q18).</p>
    ${ts.map((t, i) => `<label class="lm" style="display:flex;gap:10px;align-items:center;margin-bottom:8px;cursor:pointer"><input type="radio" name="tx" value="${t.id}" ${i === 0 ? 'checked' : ''}><span><span class="mono">${t.num}</span> ${tstat(t.status)}<br>${esc(t.title)}</span></label>`).join('')}`,
    `<button class="btn" data-close>Annuler</button><button class="btn primary" id="ax-ok">Ajouter</button>`, sc => {
      $('#ax-ok', sc).onclick = () => {
        const t = TICKETS[$('input[name=tx]:checked', sc).value];
        S.sel.forEach(m => { if (!t.msgs.includes(m)) t.msgs.push(m); });
        t.history.push(['maintenant', me().id, S.sel.size + ' message(s) ajouté(s)']);
        closeDialog(); toast(`${S.sel.size} message(s) ajouté(s) à ${t.num}.`); S.selecting = false; S.sel.clear(); render();
      };
    });
}
function openAssign(item, kind) {
  const reassign = !!item.agent;
  const may = can('assign.reassign') || isAdmin();
  const teams = isAdmin() ? Object.keys(TEAMS) : (may ? me().teams : [item.team]);
  const body = (reassign && !may) ? `<p>Cet élément est déjà affecté à <b>${who(item.agent)}</b>. Seul un superviseur ou un administrateur peut le réaffecter.</p>`
    : !may ? `<p>Vous pouvez vous affecter cet élément de l'équipe <b>${TEAMS[item.team]}</b>. Pour le confier à un collègue, demandez à un superviseur.</p>`
    : `<div class="field"><label for="f-team">Équipe</label><select class="input" id="f-team">${teams.map(t => `<option value="${t}" ${t === item.team ? 'selected' : ''}>${TEAMS[t]}</option>`).join('')}</select></div>
       <div class="field"><label for="f-agent">Agent</label><select class="input" id="f-agent"></select><span class="muted sm">Seuls les membres de l'équipe choisie sont proposés (R16).</span></div>`;
  const selfOk = !item.agent && me().teams.includes(item.team) && can('assign.self');
  dialog(reassign ? 'Réaffecter' : 'Affecter', body, `${selfOk ? '<button class="btn" id="a-self">M\u2019affecter</button>' : ''}<button class="btn" data-close>Annuler</button>${(reassign && !may) ? '' : (may ? '<button class="btn primary" id="a-ok">Enregistrer</button>' : '')}`, sc => {
    if ($('#f-team', sc)) { fillAgents(sc); $('#f-team', sc).onchange = () => fillAgents(sc); if (item.agent) $('#f-agent', sc).value = item.agent; }
    const done = (team, agent) => {
      item.team = team; item.agent = agent;
      (kind === 'ticket' ? item.history : (CONV_HISTORY[item.id] = CONV_HISTORY[item.id] || [])).unshift(['maintenant', me().id, agent ? 'Affecté à ' + who(agent) : 'Équipe : ' + TEAMS[team]]);
      closeDialog(); toast(agent ? `Affecté à ${who(agent)}.` : `Affecté à l'équipe ${TEAMS[team]}.`); render();
    };
    if ($('#a-self', sc)) $('#a-self', sc).onclick = () => done(item.team, me().id);
    if ($('#a-ok', sc)) $('#a-ok', sc).onclick = () => done($('#f-team', sc).value, $('#f-agent', sc).value || null);
  });
}

/* ---------- tickets ---------- */
function filteredTickets() {
  let ts = tickets();
  const v = S.tv, f = S.tf;
  if (v === 'mine') ts = ts.filter(t => t.agent === me().id);
  if (v === 'requests') ts = ts.filter(t => t.createdBy === me().id);
  if (v === 'team') ts = ts.filter(t => me().teams.includes(t.team));
  if (v === 'unassigned') ts = ts.filter(t => !t.agent);
  if (f.status) ts = ts.filter(t => t.status === f.status); else if (v !== 'all') ts = ts.filter(t => t.status !== 'closed');
  if (f.prio) ts = ts.filter(t => t.prio === f.prio);
  if (f.team) ts = ts.filter(t => t.team === f.team);
  if (f.agent) ts = ts.filter(t => t.agent === f.agent);
  if (f.late) ts = ts.filter(isLate);
  return empty() ? [] : ts;
}
function viewTickets() {
  const views = [['mine', 'Mes tickets'], can('ticket.create') && ['requests', 'Mes demandes'], ['team', 'Mon équipe'], ['unassigned', 'Non affectés'], ['all', isAdmin() ? 'Tous' : 'Tout mon périmètre']].filter(Boolean);
  const ts = filteredTickets(), f = S.tf;
  const active = f.status || f.prio || f.team || f.agent || f.late;
  const teams = isAdmin() ? Object.keys(TEAMS) : me().teams;
  const agents = [...new Set(tickets().map(t => t.agent).filter(Boolean))];
  const body = loading() ? Array.from({length: 6}, () => `<tr>${'<td><div class="sk"></div></td>'.repeat(8)}</tr>`).join('')
    : ts.map(t => `<tr class="click" data-go="#/tickets/${t.id}"><td class="mono">${t.num}</td><td><b>${esc(t.title)}</b>${t.conv ? '' : ' <span class="typ">Sans conversation</span>'}</td><td>${t.client ? esc(CLIENTS[t.client].name) : '<span class="muted">—</span>'}</td><td>${tstat(t.status)}</td><td>${prio(t.prio)}</td><td>${TEAMS[t.team]} · ${t.agent ? who(t.agent) : '<span class="warn">Non affecté</span>'}</td><td>${fmtDue(t)}</td><td class="muted">${t.created}<br><small>par ${who(t.createdBy)}</small></td></tr>`).join('');
  return `<div class="page"><div class="ph"><h1>Tickets</h1>${can('ticket.create') ? `<div class="act"><button class="btn primary" id="t-new">${ic('plus')}Nouveau ticket</button></div>` : ''}</div>
    <div class="tabsbar" role="tablist">${views.map(([k, l]) => `<button role="tab" data-tv="${k}" aria-selected="${S.tv === k}">${l}</button>`).join('')}</div>
    <div class="filters">
      <select class="input" data-tf="status" aria-label="Statut"><option value="">Statut</option>${Object.entries(TSTAT).map(([k, v]) => `<option value="${k}" ${f.status === k ? 'selected' : ''}>${v}</option>`).join('')}</select>
      <select class="input" data-tf="prio" aria-label="Priorité"><option value="">Priorité</option>${Object.entries(PRIO).map(([k, v]) => `<option value="${k}" ${f.prio === k ? 'selected' : ''}>${v}</option>`).join('')}</select>
      <select class="input" data-tf="team" aria-label="Équipe"><option value="">Équipe</option>${teams.map(k => `<option value="${k}" ${f.team === k ? 'selected' : ''}>${TEAMS[k]}</option>`).join('')}</select>
      <select class="input" data-tf="agent" aria-label="Responsable"><option value="">Responsable</option>${agents.map(a => `<option value="${a}" ${f.agent === a ? 'selected' : ''}>${who(a)}</option>`).join('')}</select>
      <button class="chip" id="tf-late" aria-pressed="${f.late}">En retard</button>
      ${active ? '<a id="tf-clear" class="sm">Effacer les filtres</a>' : ''}
    </div>
    ${ts.length || loading() ? `<div class="tbl-wrap"><table class="t"><thead><tr><th>N°</th><th>Titre</th><th>Client</th><th>Statut</th><th>Priorité</th><th>Équipe · responsable</th><th>Échéance</th><th>Créé</th></tr></thead><tbody>${body}</tbody></table></div>`
    : `<div class="card"><div class="empty">${ic('ticket')}<h3>${active ? 'Aucun ticket ne correspond à ces filtres.' : 'Aucun ticket dans cette vue.'}</h3>${active ? '<button class="btn" id="tf-clear2">Effacer les filtres</button>' : ''}</div></div>`}
  </div>`;
}
function viewTicket(id) {
  const t = TICKETS[id];
  if (!t || !inScope(t)) return `<div class="page"><div class="empty" style="margin-top:60px">${ic('lock')}<h3>Vous n'avez pas accès à ce ticket.</h3><a class="btn" href="#/tickets">Retour aux tickets</a></div></div>`;
  const c = t.conv && CONVS[t.conv];
  const editAll = can('ticket.edit'), editStatus = editAll || can('ticket.status');
  const linked = t.msgs.map(mid => (MSGS[t.conv] || []).find(m => m.id === mid)).filter(Boolean);
  const selfOk = !t.agent && me().teams.includes(t.team) && can('assign.self');
  return `<div class="page">
    <p style="margin-bottom:8px"><a href="#/tickets">← Tickets</a></p>
    <div class="ph"><div><span class="mono muted">${t.num}</span><h1>${esc(t.title)}</h1></div>
      <div class="act">${selfOk ? `<button class="btn primary" id="tk-self">${ic('assign')}M'affecter</button>` : ''}
      ${can('assign.reassign') ? `<button class="btn" id="tk-assign">${ic('assign')}${t.agent ? 'Réaffecter' : 'Affecter'}</button>` : ''}
      ${c && can('conv.view') ? `<a class="btn" href="#/conversations/${c.id}">${ic('msg')}Ouvrir la conversation</a>` : ''}</div></div>
    <div class="tlayout"><div style="display:flex;flex-direction:column;gap:14px">
      <div class="card"><div class="card-h"><h2>Description</h2></div><div class="card-b">${t.desc ? esc(t.desc) : '<span class="muted">Aucune description.</span>'}</div></div>
      <div class="card"><div class="card-h"><h2>Messages liés (${linked.length})</h2>${c ? `<span class="muted sm">${esc(c.name)}${c.topic ? ' · # ' + esc(c.topic) : ''}</span>` : ''}</div><div class="card-b">
        ${c ? (linked.length ? `<div class="linked">${linked.map(m => `<div class="lm"><div class="h"><b>${who(m.who)}</b> · ${m.at}</div>${esc(m.text || m.att.name)}</div>`).join('')}</div>` : '<span class="muted">Aucun message lié.</span>')
          : '<span class="muted">Ticket créé sans conversation (Q20).</span>'}
        ${c && !can('conv.view') ? '<p class="muted sm" style="margin-top:10px">Vous voyez uniquement les messages liés à ce ticket, pas le reste de la conversation (Q21).</p>' : ''}</div></div>
      <div class="card"><div class="card-h"><h2>Commentaires internes</h2><span class="muted sm">jamais envoyés au client (Q24)</span></div><div class="card-b" style="display:flex;flex-direction:column;gap:10px">
        ${t.comments.map(cm => `<div class="cmt"><div class="h"><b>${who(cm[0])}</b> · ${cm[1]}</div>${esc(cm[2])}</div>`).join('') || '<span class="muted">Aucun commentaire.</span>'}
        ${can('ticket.comment') ? `<textarea class="input" id="tk-cmt" placeholder="Ajouter un commentaire pour l'équipe. Mentionnez un collègue avec @." style="background:var(--note);border-color:var(--note-border);color:var(--note-foreground)"></textarea><div><button class="btn primary" id="tk-cmt-ok">${ic('lock')}Ajouter le commentaire</button></div>` : ''}
      </div></div>
      <div class="card"><div class="card-h"><h2>Historique</h2></div><div class="card-b"><ul class="timeline">${t.history.slice().reverse().map(h => `<li><b>${h[2]}</b> · ${who(h[1])} · ${h[0]}</li>`).join('')}</ul></div></div>
    </div>
    <div class="card props"><div class="card-h"><h2>Détails</h2></div><div class="card-b"><dl>
      <dt>Statut</dt><dd>${editStatus ? `<select class="input" id="tk-status">${Object.entries(TSTAT).map(([k, v]) => `<option value="${k}" ${t.status === k ? 'selected' : ''}>${v}</option>`).join('')}</select>` : tstat(t.status)}</dd>
      <dt>Priorité</dt><dd>${editAll ? `<select class="input" id="tk-prio">${Object.entries(PRIO).map(([k, v]) => `<option value="${k}" ${t.prio === k ? 'selected' : ''}>${v}</option>`).join('')}</select>` : prio(t.prio)}</dd>
      <dt>Équipe</dt><dd>${TEAMS[t.team]}</dd>
      <dt>Responsable</dt><dd>${t.agent ? who(t.agent) : '<span class="warn">Non affecté</span>'}</dd>
      <dt>Échéance</dt><dd>${editAll ? `<input class="input" type="date" id="tk-due" value="${t.due || ''}">${isLate(t) ? '<br><span class="late sm">En retard</span>' : ''}` : fmtDue(t)}</dd>
      <dt>Client</dt><dd>${t.client ? `<a href="#/clients/${t.client}">${esc(CLIENTS[t.client].name)}</a>` : '<span class="muted">—</span>'}</dd>
      <dt>Demandeur</dt><dd>${who(t.createdBy)}</dd>
      <dt>Créé</dt><dd>${t.created}</dd>
      <dt>Tags</dt><dd>${t.tags.map(x => `<span class="tag">${esc(x)}</span>`).join(' ') || '<span class="muted">—</span>'}</dd>
    </dl></div></div></div></div>`;
}

/* ---------- charge de l'équipe ---------- */
function viewCharge() {
  const teams = isAdmin() ? Object.keys(TEAMS) : me().teams;
  if (!S.chargeTeam || !teams.includes(S.chargeTeam)) S.chargeTeam = teams[0];
  const team = S.chargeTeam;
  const members = teamMembers(team).filter(u => u.role !== 'admin' || isAdmin());
  const all = Object.values(TICKETS);
  const rows = members.map(u => {
    const ts = all.filter(t => t.agent === u.id && isOpenT(t));
    const n = s => ts.filter(t => t.status === s).length;
    const cv = Object.values(CONVS).filter(c => c.agent === u.id && c.status === 'open').length;
    return {u, cv, nw: n('new'), op: n('open'), pe: n('pending'), ur: ts.filter(t => t.prio === 'urgent' || t.prio === 'high').length, late: ts.filter(isLate).length, tot: ts.length};
  });
  const max = Math.max(4, ...rows.map(r => r.tot));
  const un = all.filter(t => t.team === team && !t.agent && isOpenT(t));
  const lnk = (v, uid, extra = '') => v ? `<a data-charge="${uid}" data-extra="${extra}">${v}</a>` : '<span class="muted">0</span>';
  return `<div class="page"><div class="ph"><h1>Charge de l'équipe</h1>
      <select class="input" id="ch-team" style="width:auto">${teams.map(t => `<option value="${t}" ${t === team ? 'selected' : ''}>${TEAMS[t]}</option>`).join('')}</select>
      <div class="legend" style="margin-left:auto"><span><i style="background:var(--primary)"></i>Nouveaux</span><span><i style="background:var(--primary);opacity:.45"></i>Ouverts</span><span><i style="background:var(--warning);opacity:.55"></i>En attente</span></div></div>
    ${loading() ? '<div class="card card-b"><div class="sk" style="margin-bottom:10px"></div><div class="sk" style="margin-bottom:10px"></div><div class="sk"></div></div>' : empty() ? `<div class="card"><div class="empty">${ic('users')}<h3>Aucun membre dans cette équipe.</h3><p class="sm">Ajoutez des membres depuis Équipes et utilisateurs.</p></div></div>` : `
    <div class="tbl-wrap" style="margin-bottom:18px"><table class="t"><thead><tr><th>Membre</th><th>Conversations</th><th>Nouveaux</th><th>Ouverts</th><th>En attente</th><th>Haute / urgente</th><th>En retard</th><th style="width:30%">Charge (tickets ouverts)</th></tr></thead><tbody>
    ${rows.map(r => `<tr><td><span style="display:inline-flex;gap:8px;align-items:center"><span class="av">${r.u.ini}</span><span><b>${r.u.name}</b><br><small class="muted">${ROLES[r.u.role]}</small></span></span></td>
      <td>${r.u.role === 'intervenant' ? '<span class="muted" title="Pas d\u2019accès aux conversations">—</span>' : r.cv}</td><td>${lnk(r.nw, r.u.id, 'new')}</td><td>${lnk(r.op, r.u.id, 'open')}</td><td>${lnk(r.pe, r.u.id, 'pending')}</td>
      <td>${r.ur ? `<span class="warn">${r.ur}</span>` : '<span class="muted">0</span>'}</td><td>${r.late ? `<a class="late" data-charge="${r.u.id}" data-extra="late">${r.late}</a>` : '<span class="muted">0</span>'}</td>
      <td><div style="display:flex;align-items:center;gap:10px"><div class="loadbar" style="flex:1" title="${r.tot} tickets ouverts"><span class="n1" style="width:${r.nw / max * 100}%"></span><span class="n2" style="width:${r.op / max * 100}%"></span><span class="n3" style="width:${r.pe / max * 100}%"></span></div><b>${r.tot}</b></div></td></tr>`).join('')}
    </tbody></table></div>
    <div class="card"><div class="card-h"><h2>Tickets non affectés · ${TEAMS[team]} (${un.length})</h2></div>
      ${un.length ? un.map(t => `<div class="task"><span class="mono muted">${t.num}</span><b data-go="#/tickets/${t.id}" style="cursor:pointer">${esc(t.title)}</b>
        <select class="input" data-assign-to="${t.id}" style="width:auto;min-height:30px;padding:3px 8px"><option value="">Affecter à…</option>${teamMembers(team).map(u => `<option value="${u.id}">${u.name}</option>`).join('')}</select>
        <span class="meta">${prio(t.prio)}· Échéance ${fmtDue(t)} · demandé par ${who(t.createdBy)}</span></div>`).join('') : '<p class="muted card-b">Tous les tickets de l\u2019équipe sont affectés.</p>'}
    </div>`}</div>`;
}

/* ---------- clients et participants ---------- */
function viewClients() {
  const list = empty() ? [] : Object.values(CLIENTS);
  return `<div class="page"><div class="ph"><h1>Clients</h1>${can('client.create') ? `<div class="act"><button class="btn primary" id="k-new">${ic('plus')}Nouveau client</button></div>` : ''}</div>
    <p class="muted sm" style="margin:-8px 0 14px">Fiches communes à toute l'entreprise (Q04). Les conversations et tickets affichés restent limités à votre périmètre.</p>
    ${list.length ? `<div class="tbl-wrap"><table class="t"><thead><tr><th>Client</th><th>Contacts</th><th>Identités Telegram</th><th>Tickets visibles</th></tr></thead><tbody>
      ${list.map(k => `<tr class="click" data-go="#/clients/${k.id}"><td><b>${esc(k.name)}</b></td><td class="muted">${k.contacts.map(esc).join('<br>') || '—'}</td><td>${k.identities.map(p => esc(PARTICIPANTS[p].name) + (PARTICIPANTS[p].username ? ' <span class="muted">@' + PARTICIPANTS[p].username + '</span>' : '')).join('<br>')}</td><td>${tickets().filter(t => t.client === k.id).length}</td></tr>`).join('')}
    </tbody></table></div>` : `<div class="card"><div class="empty">${ic('user')}<h3>Aucun client enregistré.</h3><p class="sm">Un participant Telegram n'est pas automatiquement un client : liez-le depuis une conversation.</p></div></div>`}</div>`;
}
function viewClient(id) {
  const k = CLIENTS[id];
  const cs = convs().filter(c => (c.participant && PARTICIPANTS[c.participant].client === id) || (c.members || []).some(p => PARTICIPANTS[p].client === id));
  const ts = tickets().filter(t => t.client === id);
  return `<div class="page"><p style="margin-bottom:8px"><a href="#/clients">← Clients</a></p><div class="ph"><span class="av lg">${ini(k.name)}</span><h1>${esc(k.name)}</h1>${can('client.create') ? '<div class="act"><button class="btn">Modifier</button></div>' : ''}</div>
    <div class="cols"><div style="display:flex;flex-direction:column;gap:14px">
      ${can('conv.view') ? `<div class="card"><div class="card-h"><h2>Conversations liées</h2></div>${cs.map(c => `<div class="task" data-go="#/conversations/${c.id}"><span class="av">${ini(c.name)}</span><b>${esc(c.name)}</b><span class="typ">${c.kind === 'group' ? 'Groupe' : 'Privé'}</span><span class="meta">${TEAMS[c.team]} · ${c.agent ? who(c.agent) : 'Non affectée'}</span></div>`).join('') || '<p class="muted card-b">Aucune conversation dans votre périmètre.</p>'}</div>` : ''}
      <div class="card"><div class="card-h"><h2>Tickets liés</h2></div>${ts.map(t => `<div class="task" data-go="#/tickets/${t.id}"><span class="mono muted">${t.num}</span><b>${esc(t.title)}</b>${tstat(t.status)}<span class="meta">${prio(t.prio)}· ${TEAMS[t.team]} · ${t.agent ? who(t.agent) : 'Non affecté'}</span></div>`).join('') || '<p class="muted card-b">Aucun ticket dans votre périmètre.</p>'}</div>
    </div><div style="display:flex;flex-direction:column;gap:14px">
      <div class="card"><div class="card-h"><h2>Contacts</h2></div><div class="card-b">${k.contacts.map(esc).join('<br>') || '<span class="muted">Aucune information saisie.</span>'}</div></div>
      <div class="card"><div class="card-h"><h2>Identités Telegram</h2></div><div class="card-b">${k.identities.map(p => `<a href="#/participants/${p}">${esc(PARTICIPANTS[p].name)}</a> <span class="mono muted">${PARTICIPANTS[p].tgId}</span>`).join('<br>')}</div></div>
    </div></div></div>`;
}
function viewParticipant(id) {
  const p = PARTICIPANTS[id];
  const cs = convs().filter(c => c.participant === id || (c.members || []).includes(id));
  return `<div class="page"><p style="margin-bottom:8px"><a href="#/clients">← Clients</a></p><div class="ph"><span class="av lg">${ini(p.name)}</span><div><span class="overline">Participant Telegram</span><h1>${esc(p.name)}</h1></div></div>
    <div class="cols"><div class="card"><div class="card-h"><h2>Conversations associées</h2></div>${can('conv.view') ? (cs.map(c => `<div class="task" data-go="#/conversations/${c.id}"><span class="av">${ini(c.name)}</span><b>${esc(c.name)}</b><span class="typ">${c.kind === 'group' ? 'Groupe' : 'Privé'}</span></div>`).join('') || '<p class="muted card-b">Aucune conversation dans votre périmètre.</p>') : '<p class="muted card-b">Votre rôle n\u2019a pas accès aux conversations.</p>'}</div>
    <div class="card props"><div class="card-h"><h2>Identité</h2></div><div class="card-b"><dl>
      <dt>ID Telegram</dt><dd class="mono">${p.tgId}</dd><dt>Prénom</dt><dd>${esc(p.first) || '—'}</dd><dt>Nom</dt><dd>${esc(p.last) || '<span class="muted">non fourni</span>'}</dd>
      <dt>Utilisateur</dt><dd>${p.username ? '@' + p.username : '<span class="muted">non fourni</span>'}</dd>
      <dt>Groupes connus</dt><dd>${p.groups.map(g => esc(CONVS[g].name)).join(', ') || '—'}</dd>
      <dt>Client</dt><dd>${p.client ? `<a href="#/clients/${p.client}">${esc(CLIENTS[p.client].name)}</a>` : `<span class="muted">Non lié</span>${can('client.create') ? '<br><a>Lier à un client</a>' : ''}`}</dd></dl></div></div></div></div>`;
}

/* ---------- notifications ---------- */
function viewNotifs() {
  const list = NOTIFS[me().id] || [];
  return `<div class="page"><div class="ph"><h1>Notifications</h1></div><div class="card">${list.length ? list.map(n => `<div class="task" data-go="${n.go}">${n.unread ? '<span class="badge" style="min-width:8px;height:8px;padding:0"></span>' : '<span></span>'}<b style="${n.unread ? '' : 'font-weight:400'}">${esc(n.text)}</b><span></span><span class="meta">${esc(n.sub)}</span></div>`).join('') : `<div class="empty">${ic('bell')}<h3>Aucune notification.</h3></div>`}</div></div>`;
}

/* ---------- administration ---------- */
function viewTags() {
  return `<div class="page"><div class="ph"><h1>Tags</h1><div class="act"><button class="btn primary" id="tg-new">${ic('plus')}Nouveau tag</button></div></div>
    <p class="muted sm" style="margin:-8px 0 14px">Les agents appliquent les tags existants ; seuls administrateurs et superviseurs les gèrent (Q15). Jamais envoyés à Telegram.</p>
    <div class="tbl-wrap"><table class="t"><thead><tr><th>Tag</th><th>Utilisations</th><th></th></tr></thead><tbody>
    ${TAGS.map((t, i) => `<tr><td><span class="tag">${esc(t.name)}</span></td><td>${t.uses}</td><td style="text-align:right"><button class="btn sm" data-tg-ren="${i}">Renommer</button> <button class="btn sm danger" data-tg-del="${i}">Supprimer</button></td></tr>`).join('')}
    </tbody></table></div></div>`;
}
function viewCanned() {
  return `<div class="page"><div class="ph"><h1>Réponses prédéfinies</h1><div class="act"><button class="btn primary" id="cn-new">${ic('plus')}Nouvelle réponse</button></div></div>
    <p class="muted sm" style="margin:-8px 0 14px">Partagées par toute l'entreprise (Q14). Dans une conversation, choisir une réponse remplit le champ sans envoyer.</p>
    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:12px">${CANNED.map((c, i) => `<div class="card"><div class="card-h"><h2>${esc(c.title)}</h2><span style="margin-left:auto"><button class="btn sm" data-cn-edit="${i}">Modifier</button> <button class="btn sm danger" data-cn-del="${i}">Supprimer</button></span></div><div class="card-b muted">${esc(c.text)}</div></div>`).join('')}</div></div>`;
}
function viewUsers() {
  const tab = S.adminTab;
  const users = Object.values(USERS);
  return `<div class="page"><div class="ph"><h1>Équipes et utilisateurs</h1><div class="act">${tab === 'users' ? `<button class="btn primary" id="u-new">${ic('plus')}Nouvel utilisateur</button>` : `<button class="btn primary" id="tm-new">${ic('plus')}Nouvelle équipe</button>`}</div></div>
    <div class="tabsbar" role="tablist"><button role="tab" data-at="users" aria-selected="${tab === 'users'}">Utilisateurs</button><button role="tab" data-at="teams" aria-selected="${tab === 'teams'}">Équipes</button></div>
    ${tab === 'users' ? `<div class="tbl-wrap"><table class="t"><thead><tr><th>Nom</th><th>E-mail</th><th>Rôle</th><th>Équipes</th><th>État</th><th></th></tr></thead><tbody>
      ${users.map(u => `<tr><td><span style="display:inline-flex;gap:8px;align-items:center"><span class="av">${u.ini}</span><b>${u.name}</b></span></td><td>${u.email}</td><td>${ROLES[u.role]}</td><td>${u.teams.map(t => TEAMS[t]).join(', ')}</td><td>${u.active ? '<span class="pill s-open">Actif</span>' : '<span class="pill s-closed">Désactivé</span>'}</td>
      <td style="text-align:right;white-space:nowrap"><button class="btn sm" data-u-edit="${u.id}">Modifier</button> <button class="btn sm" data-u-pwd="${u.id}">${ic('key')}Nouveau mot de passe</button> <button class="btn sm ${u.active ? 'danger' : ''}" data-u-toggle="${u.id}">${u.active ? 'Désactiver' : 'Réactiver'}</button></td></tr>`).join('')}
    </tbody></table></div>
    <p class="muted sm" style="margin-top:10px">Les droits de chaque rôle sont fixés dans l'application (R17) ; il n'y a pas d'écran pour les modifier.</p>`
    : `<div style="display:grid;grid-template-columns:repeat(2,1fr);gap:12px">${Object.entries(TEAMS).map(([k, v]) => {
        const mem = Object.values(USERS).filter(u => u.teams.includes(k));
        return `<div class="card"><div class="card-h"><h2>${v}</h2><span class="muted sm">${mem.length} membres · bot par défaut : ${Object.values(BOTS).filter(b => b.team === k).map(b => b.name).join(', ') || '—'}</span></div><div class="card-b" style="display:flex;flex-direction:column;gap:6px">
          ${mem.map(u => `<div style="display:flex;align-items:center;gap:8px"><span class="av">${u.ini}</span>${u.name} <span class="muted sm">${ROLES[u.role]}</span><button class="btn ghost sm" style="margin-left:auto" title="Retirer de l'équipe" data-tm-rm="${k}:${u.id}">${ic('x')}</button></div>`).join('')}
          <select class="input" data-tm-add="${k}" style="margin-top:6px"><option value="">Ajouter un membre…</option>${Object.values(USERS).filter(u => !u.teams.includes(k) && u.active).map(u => `<option value="${u.id}">${u.name}</option>`).join('')}</select></div></div>`;
      }).join('')}</div>`}</div>`;
}
function viewBots() {
  const st = {ok: '<span class="okline">Connecté · webhook actif</span>', webhook: '<span class="errline">Webhook non joignable depuis Telegram (dernier essai 08:12)</span>', bad: '<span class="errline">Token refusé par Telegram</span>'};
  return `<div class="page"><div class="ph"><h1>Bots Telegram</h1><div class="act"><button class="btn primary" id="b-new">${ic('plus')}Ajouter un bot</button></div></div>
    <div style="display:flex;flex-direction:column;gap:12px">${Object.values(BOTS).map(b => `<div class="card"><div class="card-h">${ic('bot')}<h2>${esc(b.name)}</h2><span class="muted">@${b.username}</span><span style="margin-left:auto">${st[b.state]}</span></div>
      <div class="card-b"><div class="grid3">
        <div class="field"><label>Nom d'affichage</label><input class="input" value="${esc(b.name)}"></div>
        <div class="field"><label>Équipe par défaut (R26)</label><select class="input" data-b-team="${b.id}">${Object.entries(TEAMS).map(([k, v]) => `<option value="${k}" ${b.team === k ? 'selected' : ''}>${v}</option>`).join('')}</select><span class="muted sm">Reçoit les nouvelles conversations, sans agent.</span></div>
        <div class="field"><label>Token</label><div class="muted" style="padding:7px 0">${ic('lock')} Token enregistré le ${b.tokenDate}. Il n'est jamais réaffiché.</div></div>
      </div>
      <div style="display:flex;gap:8px;align-items:center"><button class="btn" data-b-token="${b.id}">${ic('key')}Remplacer le token</button><button class="btn" data-b-check="${b.id}">${ic('refresh')}Vérifier la connexion</button><span class="sm" id="chk-${b.id}"></span></div></div></div>`).join('')}</div></div>`;
}

/* ---------- liaisons ---------- */
function bindAll() {
  $$('[data-go]').forEach(el => el.addEventListener('click', e => { if (e.target.closest('button,select,input,a[href]') && e.target.closest('[data-go]') !== e.target.closest('button,select,input,a[href]')) return; go(el.dataset.go); }));
  $$('[data-selfassign]').forEach(b => b.onclick = e => { e.stopPropagation(); const t = TICKETS[b.dataset.selfassign]; t.agent = me().id; t.history.push(['maintenant', me().id, 'S\u2019est affecté le ticket']); toast(`${t.num} vous est affecté.`); render(); });
  // conversations
  $$('[data-conv]').forEach(r => { r.onclick = () => { const c = CONVS[r.dataset.conv]; c.unread = 0; S.selecting = false; S.sel.clear(); S.draft = ''; go('#/conversations/' + c.id); }; r.onkeydown = e => { if (e.key === 'Enter') r.click(); }; });
  $$('[data-cft]').forEach(b => b.onclick = () => { S.cf.type = b.dataset.cft; render(); });
  if ($('#cf-un')) $('#cf-un').onclick = () => { S.cf.unassigned = !S.cf.unassigned; if (location.hash.includes('?na')) location.hash = '#/conversations'; render(); };
  if ($('#cf-team')) $('#cf-team').onchange = e => { S.cf.team = e.target.value; render(); };
  if ($('#cf-agent')) $('#cf-agent').onchange = e => { S.cf.agent = e.target.value; render(); };
  if ($('#cf-clear')) $('#cf-clear').onclick = () => { S.cf = {type: 'all', unassigned: false, team: '', agent: ''}; if (location.hash.includes('?na')) location.hash = '#/conversations'; render(); };
  const c = CONVS[S.conv];
  if ($('#stream')) $('#stream').scrollTop = 1e6;
  $$('[data-sel]').forEach(cb => cb.onchange = () => { cb.checked ? S.sel.add(cb.dataset.sel) : S.sel.delete(cb.dataset.sel); render(); });
  $$('[data-quick]').forEach(b => b.onclick = () => openNewTicket({conv: S.conv, msgs: [b.dataset.quick]}));
  if ($('#c-select')) $('#c-select').onclick = () => { S.selecting = !S.selecting; S.sel.clear(); render(); };
  if ($('#sb-cancel')) $('#sb-cancel').onclick = () => { S.selecting = false; S.sel.clear(); render(); };
  if ($('#sb-create')) $('#sb-create').onclick = () => openNewTicket({conv: S.conv, msgs: [...S.sel]});
  if ($('#sb-add')) $('#sb-add').onclick = openAddExisting;
  if ($('#c-ctx')) $('#c-ctx').onclick = () => { S.ctx = !S.ctx; render(); };
  if ($('#c-assign')) $('#c-assign').onclick = () => openAssign(c, 'conv');
  if ($('#c-close')) $('#c-close').onclick = () => { c.status = c.status === 'open' ? 'closed' : 'open'; toast(c.status === 'open' ? 'Conversation rouverte.' : 'Conversation fermée. Elle se rouvrira au prochain message du client.'); render(); };
  if ($('#c-prio')) $('#c-prio').onclick = e => pop(e.currentTarget, Object.entries(PRIO).map(([k, v]) => `<button class="it" data-p="${k}">${prio(k, v)}</button>`).join(''), p => $$('[data-p]', p).forEach(b => b.onclick = () => { (CONV_HISTORY[c.id] = CONV_HISTORY[c.id] || []).unshift(['maintenant', me().id, 'Priorité : ' + PRIO[c.prio] + ' → ' + PRIO[b.dataset.p]]); c.prio = b.dataset.p; closePop(); render(); }));
  if ($('#c-tag')) $('#c-tag').onclick = e => pop(e.currentTarget, TAGS.map(t => `<button class="it" data-tg="${esc(t.name)}">${esc(t.name)}</button>`).join('') + (can('tags.manage') ? '' : '<p class="muted sm" style="padding:6px 10px">Seuls admins et superviseurs créent des tags.</p>'), p => $$('[data-tg]', p).forEach(b => b.onclick = () => { if (!c.tags.includes(b.dataset.tg)) c.tags.push(b.dataset.tg); closePop(); render(); }));
  if ($('#link-client')) $('#link-client').onclick = () => dialog('Lier à un client', `<div class="field"><label>Client existant</label><select class="input">${Object.values(CLIENTS).map(k => `<option>${esc(k.name)}</option>`).join('')}</select></div><p class="muted sm">ou <a>créer un nouveau client</a> à partir de ce participant.</p>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" data-close>Lier</button>');
  $$('[data-m]').forEach(b => b.onclick = () => { S.draft = $('#ta').value; S.mode = b.dataset.m; render(); $('#ta').focus(); });
  if ($('#c-canned')) $('#c-canned').onclick = e => pop(e.currentTarget, `<input class="input" placeholder="Filtrer les réponses" id="cn-f" style="margin-bottom:6px">` + CANNED.map((x, i) => `<button class="it" data-cn="${i}"><b>${esc(x.title)}</b><small>${esc(x.text.slice(0, 70))}…</small></button>`).join(''), p => {
    $$('[data-cn]', p).forEach(b => b.onclick = () => { $('#ta').value = CANNED[+b.dataset.cn].text; closePop(); $('#ta').focus(); toast('Réponse insérée : relisez puis envoyez.'); });
    $('#cn-f', p).oninput = ev => $$('[data-cn]', p).forEach(b => b.style.display = b.textContent.toLowerCase().includes(ev.target.value.toLowerCase()) ? '' : 'none');
    $('#cn-f', p).focus();
  });
  if ($('#c-attach')) $('#c-attach').onclick = () => toast('Fichier refusé : 34 Mo dépasse la limite de 20 Mo.', true);
  if ($('#c-send')) { const send = () => {
    const txt = $('#ta').value.trim(); if (!txt) { $('#ta').focus(); return; }
    const m = {id: 'mx' + Date.now(), dir: S.mode === 'note' ? 'note' : 'out', who: me().id, at: 'maintenant', text: txt, send: 'pending'};
    MSGS[c.id].push(m); S.draft = ''; c.unread = 0; render();
    if (m.dir === 'out') setTimeout(() => { m.send = /échec|echec/i.test(txt) ? 'failed' : 'sent'; if (route()[0] === 'conversations') render(); }, 1300);
  }; $('#c-send').onclick = send; $('#ta').onkeydown = e => { if (e.key === 'Enter' && e.ctrlKey) send(); }; }
  $$('[data-retry]').forEach(a => a.onclick = () => { const m = MSGS[c.id].find(x => x.id === a.dataset.retry); m.send = 'pending'; m.text = m.text.replace(/échec/gi, '').trim() || m.text; render(); setTimeout(() => { m.send = 'sent'; render(); }, 1200); });
  // tickets
  if ($('#t-new')) $('#t-new').onclick = () => openNewTicket({});
  $$('[data-tv]').forEach(b => b.onclick = () => { S.tv = b.dataset.tv; render(); });
  $$('[data-tf]').forEach(s => s.onchange = () => { S.tf[s.dataset.tf] = s.value; render(); });
  if ($('#tf-late')) $('#tf-late').onclick = () => { S.tf.late = !S.tf.late; render(); };
  ['#tf-clear', '#tf-clear2'].forEach(id => { if ($(id)) $(id).onclick = () => { S.tf = {status: '', prio: '', team: '', agent: '', late: false}; render(); }; });
  const r = route();
  if (r[0] === 'tickets' && r[1] && TICKETS[r[1]]) {
    const t = TICKETS[r[1]];
    if ($('#tk-status')) $('#tk-status').onchange = e => { t.history.push(['maintenant', me().id, 'Statut : ' + TSTAT[t.status] + ' → ' + TSTAT[e.target.value]]); t.status = e.target.value; toast('Statut mis à jour.' + (t.createdBy !== me().id ? ` ${who(t.createdBy)} (demandeur) est notifié.` : '')); render(); };
    if ($('#tk-prio')) $('#tk-prio').onchange = e => { t.history.push(['maintenant', me().id, 'Priorité : ' + PRIO[t.prio] + ' → ' + PRIO[e.target.value]]); t.prio = e.target.value; render(); };
    if ($('#tk-due')) $('#tk-due').onchange = e => { t.due = e.target.value || null; t.history.push(['maintenant', me().id, 'Échéance modifiée']); render(); };
    if ($('#tk-self')) $('#tk-self').onclick = () => { t.agent = me().id; t.history.push(['maintenant', me().id, 'S\u2019est affecté le ticket']); toast(`${t.num} vous est affecté.`); render(); };
    if ($('#tk-assign')) $('#tk-assign').onclick = () => openAssign(t, 'ticket');
    if ($('#tk-cmt-ok')) $('#tk-cmt-ok').onclick = () => { const v = $('#tk-cmt').value.trim(); if (!v) return; t.comments.push([me().id, 'maintenant', v]); t.history.push(['maintenant', me().id, 'Commentaire ajouté']); render(); };
  }
  // charge
  if ($('#ch-team')) $('#ch-team').onchange = e => { S.chargeTeam = e.target.value; render(); };
  $$('[data-charge]').forEach(a => a.onclick = () => { S.tv = 'all'; S.tf = {status: ['new', 'open', 'pending'].includes(a.dataset.extra) ? a.dataset.extra : '', prio: '', team: '', agent: a.dataset.charge, late: a.dataset.extra === 'late'}; go('#/tickets'); });
  $$('[data-assign-to]').forEach(s => s.onchange = () => { if (!s.value) return; const t = TICKETS[s.dataset.assignTo]; t.agent = s.value; t.history.push(['maintenant', me().id, 'Affecté à ' + who(s.value)]); toast(`${t.num} affecté à ${who(s.value)}. Notification envoyée.`); render(); });
  // admin
  $$('[data-at]').forEach(b => b.onclick = () => { S.adminTab = b.dataset.at; render(); });
  $$('[data-u-pwd]').forEach(b => b.onclick = () => showPassword(USERS[b.dataset.uPwd]));
  $$('[data-u-toggle]').forEach(b => b.onclick = () => { const u = USERS[b.dataset.uToggle];
    if (!u.active) { u.active = true; toast(`${u.name} est réactivé.`); render(); return; }
    dialog('Désactiver ce compte ?', `<p><b>${u.name}</b> sera déconnecté immédiatement de toutes ses sessions et ne pourra plus se connecter (R30). Ses conversations et tickets restent affectés.</p>`, `<button class="btn" data-close>Annuler</button><button class="btn primary" id="dz">Désactiver</button>`, sc => $('#dz', sc).onclick = () => { u.active = false; closeDialog(); toast(`${u.name} est désactivé.`); render(); }); });
  $$('[data-u-edit]').forEach(b => b.onclick = () => userDialog(USERS[b.dataset.uEdit]));
  if ($('#u-new')) $('#u-new').onclick = () => userDialog(null);
  $$('[data-tm-rm]').forEach(b => b.onclick = () => { const [k, uid] = b.dataset.tmRm.split(':'); USERS[uid].teams = USERS[uid].teams.filter(x => x !== k); render(); });
  $$('[data-tm-add]').forEach(s => s.onchange = () => { if (s.value) { USERS[s.value].teams.push(s.dataset.tmAdd); render(); } });
  if ($('#tm-new')) $('#tm-new').onclick = () => dialog('Nouvelle équipe', `<div class="field"><label>Nom de l'équipe</label><input class="input" placeholder="Par exemple : Entrepôt"></div>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" data-close>Créer</button>');
  $$('[data-b-check]').forEach(b => b.onclick = () => { const out = $('#chk-' + b.dataset.bCheck); out.innerHTML = '<span class="muted">Vérification…</span>'; setTimeout(() => { out.innerHTML = BOTS[b.dataset.bCheck].state === 'ok' ? '<span class="okline">Le bot répond. Webhook actif.</span>' : '<span class="errline">Le bot répond, mais Telegram n\u2019arrive pas à joindre le webhook.</span>'; }, 900); });
  $$('[data-b-token]').forEach(b => b.onclick = () => dialog('Remplacer le token', `<div class="field"><label>Nouveau token</label><input class="input" type="password" autocomplete="off" placeholder="Collez le token fourni par BotFather"></div><p class="muted sm">L'ancien token est remplacé immédiatement. Le nouveau est chiffré et ne sera plus jamais affiché.</p>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" data-close>Remplacer</button>'));
  $$('[data-b-team]').forEach(s => s.onchange = () => { BOTS[s.dataset.bTeam].team = s.value; toast('Équipe par défaut enregistrée.'); });
  if ($('#b-new')) $('#b-new').onclick = () => dialog('Ajouter un bot', `<div class="field"><label>Nom d'affichage</label><input class="input"></div><div class="field"><label>Token</label><input class="input" type="password" autocomplete="off"></div><div class="field"><label>Équipe par défaut</label><select class="input">${Object.values(TEAMS).map(v => `<option>${v}</option>`).join('')}</select></div>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" data-close>Ajouter et vérifier</button>');
  if ($('#tg-new')) $('#tg-new').onclick = () => dialog('Nouveau tag', `<div class="field"><label>Nom</label><input class="input" id="tgn"></div>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" id="tgok">Créer</button>', sc => $('#tgok', sc).onclick = () => { const v = $('#tgn', sc).value.trim(); if (v) TAGS.push({name: v, uses: 0}); closeDialog(); render(); });
  $$('[data-tg-del]').forEach(b => b.onclick = () => dialog('Supprimer ce tag ?', `<p>Le tag <span class="tag">${esc(TAGS[+b.dataset.tgDel].name)}</span> sera retiré des ${TAGS[+b.dataset.tgDel].uses} éléments qui le portent.</p>`, `<button class="btn" data-close>Annuler</button><button class="btn primary" id="tgd">Supprimer</button>`, sc => $('#tgd', sc).onclick = () => { TAGS.splice(+b.dataset.tgDel, 1); closeDialog(); render(); }));
  $$('[data-tg-ren]').forEach(b => b.onclick = () => dialog('Renommer le tag', `<div class="field"><label>Nom</label><input class="input" id="tgr" value="${esc(TAGS[+b.dataset.tgRen].name)}"></div>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" id="tgrok">Enregistrer</button>', sc => $('#tgrok', sc).onclick = () => { TAGS[+b.dataset.tgRen].name = $('#tgr', sc).value; closeDialog(); render(); }));
  const cannedDlg = i => dialog(i == null ? 'Nouvelle réponse' : 'Modifier la réponse', `<div class="field"><label>Titre</label><input class="input" id="cnt" value="${i == null ? '' : esc(CANNED[i].title)}"></div><div class="field"><label>Texte</label><textarea class="input" id="cnx" style="min-height:110px">${i == null ? '' : esc(CANNED[i].text)}</textarea></div>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" id="cnok">Enregistrer</button>', sc => $('#cnok', sc).onclick = () => { const o = {title: $('#cnt', sc).value, text: $('#cnx', sc).value}; if (i == null) CANNED.push(o); else CANNED[i] = o; closeDialog(); render(); });
  if ($('#cn-new')) $('#cn-new').onclick = () => cannedDlg(null);
  $$('[data-cn-edit]').forEach(b => b.onclick = () => cannedDlg(+b.dataset.cnEdit));
  $$('[data-cn-del]').forEach(b => b.onclick = () => { CANNED.splice(+b.dataset.cnDel, 1); render(); });
  if ($('#k-new')) $('#k-new').onclick = () => dialog('Nouveau client', `<div class="field"><label>Nom</label><input class="input"></div><div class="field"><label>Informations de contact</label><textarea class="input" placeholder="Téléphone, e-mail, adresse…"></textarea></div><div class="field"><label>Identité Telegram (facultatif)</label><select class="input"><option value="">Aucune</option>${Object.values(PARTICIPANTS).filter(p => !p.client).map(p => `<option>${esc(p.name)}</option>`).join('')}</select></div>`, '<button class="btn" data-close>Annuler</button><button class="btn primary" data-close>Créer</button>');
}

function userDialog(u) {
  dialog(u ? 'Modifier l\u2019utilisateur' : 'Nouvel utilisateur', `<div class="grid2"><div class="field"><label>Nom complet</label><input class="input" id="un" value="${u ? esc(u.name) : ''}"></div><div class="field"><label>Adresse e-mail</label><input class="input" id="ue" value="${u ? u.email : ''}"></div></div>
    <div class="field"><label>Rôle</label><select class="input" id="ur">${Object.entries(ROLES).map(([k, v]) => `<option value="${k}" ${u && u.role === k ? 'selected' : ''}>${v}</option>`).join('')}</select><span class="muted sm">Intervenant : tickets seulement, sans accès aux conversations (Q21).</span></div>
    <div class="field"><label>Équipes</label><div style="display:flex;gap:6px;flex-wrap:wrap">${Object.entries(TEAMS).map(([k, v]) => `<button type="button" class="chip" aria-pressed="${u ? u.teams.includes(k) : false}" data-ut="${k}">${v}</button>`).join('')}</div></div>`,
    `<button class="btn" data-close>Annuler</button><button class="btn primary" id="uok">${u ? 'Enregistrer' : 'Créer et générer le mot de passe'}</button>`, sc => {
      $$('[data-ut]', sc).forEach(b => b.onclick = () => b.setAttribute('aria-pressed', b.getAttribute('aria-pressed') !== 'true'));
      $('#uok', sc).onclick = () => {
        const name = $('#un', sc).value.trim() || 'Nouvel utilisateur';
        const data = {name, short: name.split(' ')[0] + ' ' + (name.split(' ')[1] || '').slice(0, 1) + '.', ini: ini(name), email: $('#ue', sc).value, role: $('#ur', sc).value, teams: $$('[data-ut][aria-pressed=true]', sc).map(b => b.dataset.ut)};
        if (u) { Object.assign(u, data); closeDialog(); toast('Utilisateur enregistré.'); render(); }
        else { const id = 'u' + Date.now(); USERS[id] = Object.assign({id, active: true}, data); closeDialog(); render(); showPassword(USERS[id]); }
      };
    });
}
function showPassword(u) {
  const chars = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
  const pwd = Array.from({length: 14}, () => chars[Math.floor(Math.random() * chars.length)]).join('').replace(/(.{4})(?=.)/g, '$1-');
  dialog('Nouveau mot de passe', `<p style="margin-bottom:10px">Mot de passe de <b>${u.name}</b> :</p><div class="pwd"><span id="pwv">${pwd}</span><button class="btn sm" id="pwc">${ic('copy')}Copier</button></div>
    <div class="callout" style="margin-top:12px">Il ne sera plus jamais affiché. Transmettez-le à ${u.name.split(' ')[0]} par un canal sûr. L'ancien mot de passe ne fonctionne plus.</div>`,
    `<button class="btn primary" data-close>J'ai transmis le mot de passe</button>`, sc => { $('#pwc', sc).onclick = () => { navigator.clipboard && navigator.clipboard.writeText(pwd); toast('Mot de passe copié.'); }; });
}

/* ---------- clavier ---------- */
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') { if ($('#scrim')) return closeDialog(); if ($('#pop')) return closePop(); if (S.selecting) { S.selecting = false; S.sel.clear(); return render(); } }
  if (/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) || $('#scrim') || e.ctrlKey || e.metaKey || e.altKey) return;
  const r = route();
  if (e.key === '?') return dialog('Raccourcis clavier', `<ul style="list-style:none;display:flex;flex-direction:column;gap:8px"><li><span class="kbd">J</span> <span class="kbd">K</span> conversation suivante / précédente</li><li><span class="kbd">R</span> répondre · <span class="kbd">N</span> note interne</li><li><span class="kbd">S</span> sélectionner des messages · <span class="kbd">T</span> créer un ticket</li><li><span class="kbd">A</span> affecter · <span class="kbd">]</span> panneau de contexte</li><li><span class="kbd">Ctrl</span> + <span class="kbd">Entrée</span> envoyer · <span class="kbd">Échap</span> fermer / annuler</li></ul>`, '<button class="btn primary" data-close>Fermer</button>');
  if (r[0] !== 'conversations') return;
  const ids = $$('[data-conv]').map(x => x.dataset.conv), i = ids.indexOf(S.conv);
  const k = e.key.toLowerCase();
  if (k === 'j' && i < ids.length - 1) go('#/conversations/' + ids[i + 1]);
  else if (k === 'k' && i > 0) go('#/conversations/' + ids[i - 1]);
  else if (k === 'r' && can('conv.reply')) { S.mode = 'reply'; render(); $('#ta').focus(); e.preventDefault(); }
  else if (k === 'n' && can('conv.note')) { S.mode = 'note'; render(); $('#ta').focus(); e.preventDefault(); }
  else if (k === 's' && can('ticket.create')) { S.selecting = !S.selecting; S.sel.clear(); render(); }
  else if (k === 't' && S.selecting && S.sel.size) openNewTicket({conv: S.conv, msgs: [...S.sel]});
  else if (k === 'a' && $('#c-assign')) $('#c-assign').click();
  else if (k === ']') { S.ctx = !S.ctx; render(); }
});

/* ---------- barre de maquette ---------- */
function setTheme(t) { document.documentElement.classList.toggle('dark', t === 'dark'); $$('#p-theme button').forEach(b => b.setAttribute('aria-pressed', b.dataset.v === t)); }
function seg(id, fn) { $$('#' + id + ' button').forEach(b => b.onclick = () => { $$('#' + id + ' button').forEach(x => x.setAttribute('aria-pressed', x === b)); fn(b.dataset.v); }); }
seg('p-role', v => { S.role = v; S.selecting = false; S.sel.clear(); S.tv = 'mine'; S.tf = {status: '', prio: '', team: '', agent: '', late: false}; S.cf = {type: 'all', unassigned: false, team: '', agent: ''}; S.loggedIn = true; if (route()[0] === 'login') go('#/'); render(); });
seg('p-state', v => { S.state = v; render(); });
seg('p-theme', setTheme);
$('#p-logout').onclick = () => { S.loggedIn = false; go('#/login'); render(); };
// Paramètres d'URL pour partager un état : ?role=intervenant&theme=dark&state=empty&sel=m21,m22
const Q = new URLSearchParams(location.search);
if (Q.get('role') && PERMS[Q.get('role')]) { S.role = Q.get('role'); $$('#p-role button').forEach(x => x.setAttribute('aria-pressed', x.dataset.v === S.role)); }
if (Q.get('state')) { S.state = Q.get('state'); $$('#p-state button').forEach(x => x.setAttribute('aria-pressed', x.dataset.v === S.state)); }
if (Q.get('theme')) setTheme(Q.get('theme'));
if (Q.get('sel')) { S.selecting = true; Q.get('sel').split(',').forEach(m => S.sel.add(m)); }
window.addEventListener('hashchange', render);
render();
