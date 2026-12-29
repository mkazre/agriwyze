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
