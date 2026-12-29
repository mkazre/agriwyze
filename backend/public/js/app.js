// Small progressive enhancements. Every page works without them except adding extra lines.
document.querySelector('.menu')?.addEventListener('click', e => {
  const open = document.querySelector('.side').classList.toggle('open');
  e.currentTarget.setAttribute('aria-expanded', open);
});
// The rail shows a section's links without leaving the page. Without this, each rail link opens that section's first page.
document.querySelectorAll('.rail [data-section]').forEach(a => a.addEventListener('click', e => {
  if (e.ctrlKey || e.metaKey || e.shiftKey) return;
  e.preventDefault();
  document.querySelectorAll('.rail [data-section]').forEach(o => o.classList.toggle('on', o === a));
  document.querySelectorAll('.group').forEach(g => g.classList.toggle('on', g.dataset.group === a.dataset.section));
}));
// Ctrl K: jump to any page in the menu.
const finder = document.querySelector('.finder');
if (finder?.showModal) {
  const input = finder.querySelector('input'), list = finder.querySelector('ul');
  const pages = [...document.querySelectorAll('.panel .nav')];
  const draw = () => list.replaceChildren(...pages.filter(p => p.textContent.toLowerCase().includes(input.value.trim().toLowerCase())).map(p => {
    const li = document.createElement('li'), a = p.cloneNode(true);
    a.removeAttribute('class');
    li.append(a);
    return li;
  }));
  const open = () => { if (finder.open) return; input.value = ''; draw(); finder.showModal(); input.focus(); };
  const button = document.querySelector('[data-jump]');
  button.hidden = false;
  button.addEventListener('click', open);
  input.addEventListener('input', draw);
  input.addEventListener('keydown', e => {
    if (e.key === 'Enter') list.querySelector('a')?.click();
    if (e.key === 'Escape') { e.preventDefault(); finder.close(); }
  });
  finder.addEventListener('click', e => { if (e.target === finder) finder.close(); });
  document.addEventListener('keydown', e => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); open(); } });
}
document.addEventListener('submit', e => {
  const q = e.target.dataset.confirm;
  if (q && !confirm(q)) return e.preventDefault();
  const b = e.submitter;
  if (b?.dataset.wait) { b.textContent = b.dataset.wait; setTimeout(() => (b.disabled = true)); }
});
document.addEventListener('click', e => {
  const add = e.target.closest('[data-add-line]');
  if (!add) return;
  const body = document.querySelector(add.dataset.addLine);
  const row = body.rows[body.rows.length - 1].cloneNode(true);
  const n = body.rows.length;
  row.querySelectorAll('[name]').forEach(f => {
    f.name = f.name.replace(/\[\d+\]/, `[${n}]`);
    if (f.tagName === 'INPUT') f.value = f.dataset.default ?? '';
  });
  body.append(row);
});
document.querySelectorAll('.chart').forEach(c => {
  const tip = c.querySelector('.tip');
  c.querySelectorAll('[data-tip]').forEach(m => {
    const show = () => {
      const a = m.getBoundingClientRect(), b = c.getBoundingClientRect();
      tip.textContent = m.dataset.tip;
      tip.style.cssText = `display:block;left:${Math.min(b.width - 70, Math.max(70, a.left + a.width / 2 - b.left))}px;top:${Math.max(34, (+m.dataset.y || 0) * b.width / 640)}px`;
    };
    m.addEventListener('pointerenter', show);
    m.addEventListener('pointerleave', () => (tip.style.display = 'none'));
  });
});
// The page the tour is talking about is ringed in the menu.
const tour = document.querySelector('.tour');
if (tour) document.querySelector(`.panel .nav[href="${tour.dataset.url}"]`)?.classList.add('shown');
// Help icons: a written explanation first, then Agriwyze AI, then a ticket to our team.
const helper = document.querySelector('.helper');
if (helper?.showModal) {
  const $ = s => helper.querySelector(s);
  const make = (tag, text, cls) => Object.assign(document.createElement(tag), { textContent: text, className: cls || '' });
  let about = '', cycle = null, thread = null, turn = 0;
  const post = async (url, body) => {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf]').content }, body: JSON.stringify(body) });
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error(d.errors ? Object.values(d.errors)[0][0] : d.message || 'Something went wrong. Please try again.'), { ticket: true });
    return d;
  };
  const ticket = () => { const f = $('.ticket'); f.hidden = false; f.about.value = about; f.thread.value = thread || ''; $('[data-ticket]').hidden = true; };
  document.addEventListener('click', async e => {
    const b = e.target.closest('[data-help]');
    if (!b) return;
    e.preventDefault();
    about = b.dataset.help; cycle = b.dataset.cycle || null; thread = null;
    const mine = ++turn;
    $('#help-title').textContent = 'Help'; $('.asked').textContent = about.length > 180 ? about.slice(0, 180) + '…' : about;
    $('.explain').replaceChildren(make('p', 'One moment…', 'muted')); $('.talk').replaceChildren(); if ($('.ticket')) { $('.ticket').hidden = true; $('[data-ticket]').hidden = false; }
    helper.showModal();
    try {
      const { topic: t } = await post(helper.dataset.url || '/admin/help', { text: about });
      if (mine !== turn) return;
      if (!t) return $('.explain').replaceChildren(make('p', `We have no written guide for this one yet.${$('.ticket') ? ' Ask below, and you will get an answer.' : ''}`));
      $('#help-title').textContent = t.title;
      const ol = document.createElement('ol');
      t.how.forEach(h => ol.append(make('li', h)));
      $('.explain').replaceChildren(make('p', t.means), make('h3', 'Why it matters'), make('p', t.why), make('h3', 'What to do'), ol, ...(t.call ? [make('p', t.call, 'note warn')] : []));
    } catch (err) { if (mine === turn) $('.explain').replaceChildren(make('p', err.message)); }
  });
  $('.ask')?.addEventListener('submit', async e => {
    e.preventDefault();
    const f = e.target, q = f.question.value.trim(), button = f.querySelector('button'), mine = turn;
    if (!q || button.disabled) return;
    const wait = make('p', 'Thinking…', 'a');
    $('.talk').append(make('p', q, 'q'), wait);
    f.question.value = ''; button.disabled = true;
    try {
      const d = await post('/admin/help/ask', { text: about, question: q, thread, cycle });
      if (mine === turn) { thread = d.thread; wait.textContent = d.answer; if (d.ticket) ticket(); }
    } catch (err) { if (mine === turn) { wait.textContent = err.message; wait.classList.add('bad'); ticket(); } }
    button.disabled = false;
    wait.scrollIntoView({ block: 'nearest' });
  });
  $('[data-ticket]')?.addEventListener('click', ticket);
  $('[data-close]').addEventListener('click', () => helper.close());
  helper.addEventListener('close', () => turn++);
  helper.addEventListener('click', e => { if (e.target === helper) helper.close(); });
}
// Package form: switch a whole group.
document.addEventListener('click', e => {
  const all = e.target.closest('[data-all]');
  if (!all) return;
  const boxes = [...all.parentElement.nextElementSibling.querySelectorAll('input[type=checkbox]')], on = boxes.some(b => !b.checked);
  boxes.forEach(b => (b.checked = on));
});

// "Expected today" under a field fills it in with one tap.
document.addEventListener('click', e => {
  const b = e.target.closest('[data-fill]');
  if (!b) return;
  const f = b.closest('form').elements[b.dataset.fill];
  f.value = b.dataset.value; f.focus();
});
