// Small progressive enhancements. Every page works without them except adding extra lines.
document.querySelector('.menu')?.addEventListener('click', e => {
  const open = document.querySelector('.side').classList.toggle('open');
  e.currentTarget.setAttribute('aria-expanded', open);
});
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
