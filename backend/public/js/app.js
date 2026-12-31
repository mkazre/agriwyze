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
// A form belongs to the farm its page was opened for, even if another tab has changed farm since.
const farmHere = document.querySelector('meta[name=farm]')?.content;
if (farmHere) document.addEventListener('submit', e => {
  const f = e.target;
  if (f.method !== 'post' || f.elements._farm || f.dataset.any !== undefined) return;
  f.append(Object.assign(document.createElement('input'), { type: 'hidden', name: '_farm', value: farmHere }));
}, true);
// Where the farm is: search the address, tap the map, or use this phone's position. Saved only with the button.
const pinning = document.querySelector('.pinning');
if (pinning) {
  const f = pinning, box = f.querySelector('[data-map]'), list = f.querySelector('.found'), said = f.querySelector('[data-said]'), find = f.querySelector('[data-find]'), here = f.querySelector('[data-locate]');
  const say = t => (said.textContent = t);
  let map = null;
  const set = (lat, lon) => { f.latitude.value = lat; f.longitude.value = lon; };
  const go = (lat, lon, close) => { set(lat, lon); map?.go(lat, lon, close); };
  if (box) new IntersectionObserver(async (seen, eye) => {
    if (!seen[0].isIntersecting) return;
    eye.disconnect();
    try {
      const { pinMap } = await import('/js/map.js');
      const pinned = f.latitude.value !== '' && f.longitude.value !== '';
      map = pinMap(box, { style: f.dataset.style, lat: +(pinned ? f.latitude.value : f.dataset.lat), lon: +(pinned ? f.longitude.value : f.dataset.lon), zoom: +f.dataset.zoom, pinned, moved: (a, o) => { set(a, o); say('The pin is set. Press Save the place to keep it.'); } });
    } catch { box.closest('.mapbox').hidden = true; say('The map could not open here. The address search and GPS coordinates still work.'); }
  }).observe(box);
  const search = async () => {
    const q = [f.street.value.trim(), f.region.value.trim()].filter((t, i, all) => t && !(i && all[0].toLowerCase().includes(t.toLowerCase()))).join(', ');
    if (q.length < 3) return say('Type your address first.');
    find.disabled = true; say('Looking'); list.hidden = true;
    try {
      const r = await fetch('/admin/place/find?q=' + encodeURIComponent(q.slice(0, 200)), { headers: { Accept: 'application/json', 'X-Farm-Id': farmHere } });
      if (!r.ok) throw new Error(r.status === 429 ? 'Please wait a minute, then search again.' : 'The search did not work. Tap the map instead.');
      const d = await r.json();
      list.replaceChildren(...d.places.map(p => {
        const li = document.createElement('li'), b = Object.assign(document.createElement('button'), { type: 'button', className: 'link' }), s = Object.assign(document.createElement('span'), { className: 'small muted', textContent: p.about });
        b.textContent = p.name; b.append(document.createElement('br'), s);
        b.addEventListener('click', () => { go(p.lat, p.lon); list.hidden = true; say(`The pin is at ${p.name}. Move it to your farm if it is not exact, then save.`); });
        li.append(b); return li;
      }));
      list.hidden = !d.places.length;
      say(!d.places.length ? 'We could not find that address. Try the road, village or nearest town, or tap the map.' : d.exact ? 'Choose the right one:' : 'We could not find the exact address. Choose the nearest one, then move the pin to your farm:');
    } catch (e) { say(e.message); }
    find.disabled = false;
  };
  find?.addEventListener('click', search);
  if (find) f.street.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); search(); } });
  ['latitude', 'longitude'].forEach(n => f[n].addEventListener('change', () => { if (f.latitude.value && f.longitude.value && f.latitude.validity.valid && f.longitude.validity.valid) map?.go(+f.latitude.value, +f.longitude.value); }));
  f.querySelector('[data-unpin]').addEventListener('click', () => { set('', ''); map?.clear(); say('The pin is removed. Press Save the place to keep it that way.'); });
  if (navigator.geolocation && window.isSecureContext) {
    here.hidden = false;
    here.addEventListener('click', () => {
      say('Looking for where you are');
      navigator.geolocation.getCurrentPosition(p => { go(+p.coords.latitude.toFixed(6), +p.coords.longitude.toFixed(6), 16); say(p.coords.accuracy > 1000 ? 'This is only a rough position. Move the pin to your farm, then save.' : 'Found. Check the pin, then save.'); },
        () => say('We may not see where you are, or could not find it. Search your address or tap the map.'), { enableHighAccuracy: true, timeout: 20000 });
    });
  }
}
// Help icons: a written explanation first, then Agriwyze AI, then a ticket to our team.
const helper = document.querySelector('.helper');
if (helper?.showModal) {
  const $ = s => helper.querySelector(s);
  const make = (tag, text, cls) => Object.assign(document.createElement(tag), { textContent: text, className: cls || '' });
  let about = '', cycle = null, thread = null, turn = 0;
  const post = async (url, body) => {
    const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', ...(document.querySelector('meta[name=farm]') ? { 'X-Farm-Id': document.querySelector('meta[name=farm]').content } : {}), 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf]').content }, body: JSON.stringify(body) });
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
// Fields: choosing one moves the map to its pin. A new one needs a name.
const chooser = document.querySelector('[data-field]');
if (chooser) {
  const f = chooser.form, name = f.querySelector('[data-new]');
  const show = () => { name.hidden = chooser.value !== ''; f.elements.name.required = chooser.value === ''; };
  show();
  chooser.addEventListener('change', () => {
    show();
    const o = chooser.selectedOptions[0].dataset;
    f.hectares.value = o.ha || '';
    if (o.lat) { f.latitude.value = o.lat; f.longitude.value = o.lon; f.latitude.dispatchEvent(new Event('change')); }
    else f.querySelector('[data-unpin]').click();
    f.querySelector('[data-said]').textContent = o.lat ? '' : 'Now tap the middle of this field on the map.';
  });
}
document.querySelector('[data-go]')?.addEventListener('change', e => e.target.form.submit());
// The first look at a place takes a minute. Look again by itself, but not while someone is filling in a form.
if (document.querySelector('[data-wait-for]')) {
  let touched = false;
  document.addEventListener('input', () => (touched = true));
  document.addEventListener('pointerdown', () => (touched = true));
  setTimeout(() => touched || location.reload(), 20000);
}
const converter = document.querySelector('[data-convert]');
if (converter) {
  const rates = JSON.parse(converter.dataset.convert), $ = s => converter.querySelector(s), out = document.querySelector('[data-answer]');
  const work = () => {
    const v = $('[data-amount]').valueAsNumber * rates[$('[data-from]').value] / rates[$('[data-to]').value];
    out.textContent = Number.isFinite(v) ? `= ${v.toLocaleString('en-US', { maximumFractionDigits: v < 1 ? 5 : 2 })} ${$('[data-to]').value}` : '';
  };
  converter.addEventListener('input', work); work();
}
const money = document.querySelector('input[data-rates]');
if (money) money.addEventListener('input', () => {
  const code = money.value.trim().toUpperCase(), rates = JSON.parse(money.dataset.rates), said = document.querySelector('[data-rate-said]');
  if (code.length !== 3) return;
  const v = code === money.dataset.base ? 1 : rates[code];
  if (v) money.form.exchange_rate.value = v;
  if (said) said.textContent = v ? `1 ${code} is ${v} ${money.dataset.base} today. Change it if you agreed another rate.` : `We have no rate for ${code}. Type the one you agreed.`;
});
// The website's menu on small screens.
document.querySelector('.sitemenu')?.addEventListener('click', e => {
  const open = document.querySelector('#sitenav').classList.toggle('open');
  e.currentTarget.setAttribute('aria-expanded', open);
});
// The farm's own time decides when its reminders come.
document.querySelectorAll('[data-zone]').forEach(i => { try { i.value = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch { /* the usual one is used */ } });
// Photos are made smaller before they leave the phone or computer. That saves data and time on a weak signal.
const shrinking = new Map();
const shrink = async f => {
  if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 400_000) return f;
  try {
    const img = await createImageBitmap(f, { imageOrientation: 'from-image' }), k = Math.min(1, 1800 / Math.max(img.width, img.height));
    const c = Object.assign(document.createElement('canvas'), { width: Math.round(img.width * k), height: Math.round(img.height * k) }), g = c.getContext('2d');
    g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(img, 0, 0, c.width, c.height); img.close();
    const b = await new Promise(r => c.toBlob(r, 'image/jpeg', .85));
    return b && b.size < f.size ? new File([b], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f;
  } catch { return f; }
};
document.addEventListener('change', e => {
  const box = e.target;
  if (box.type !== 'file' || !box.files.length) return;
  const files = [...box.files];
  const work = Promise.all(files.map(shrink)).then(small => {
    if (small.every((f, i) => f === files[i])) return;
    const d = new DataTransfer(); small.forEach(f => d.items.add(f)); box.files = d.files;
  }).catch(() => {}).finally(() => shrinking.delete(box));
  shrinking.set(box, work);
});
document.addEventListener('submit', e => {
  const wait = [...shrinking].filter(([b]) => b.form === e.target).map(([, w]) => w);
  if (!wait.length || e.defaultPrevented) return;
  e.preventDefault();
  const b = e.submitter;
  Promise.all(wait).then(() => e.target.requestSubmit(b && !b.disabled ? b : undefined));
});
// Notifications on this device, also when no page is open.
const pushing = document.querySelector('[data-push]');
if (pushing && 'serviceWorker' in navigator && 'PushManager' in window && window.isSecureContext) {
  const on = pushing.querySelector('[data-push-on]'), off = pushing.querySelector('[data-push-off]'), said = pushing.querySelector('[data-push-said]');
  const call = async (method, path, body) => {
    const r = await fetch(path, { method, headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf]').content }, body: body && JSON.stringify(body) });
    if (!r.ok) throw new Error();
    return r.json();
  };
  const show = s => { on.hidden = !!s; off.hidden = !s; if (s) said.textContent = 'This device gets your notifications.'; };
  pushing.hidden = false;
  const ready = navigator.serviceWorker.register('/sw.js').then(() => navigator.serviceWorker.ready);
  ready.then(r => r.pushManager.getSubscription()).then(show).catch(() => {});
  on.addEventListener('click', async () => {
    on.disabled = true;
    try {
      if (await Notification.requestPermission() !== 'granted') { said.textContent = 'Your browser blocks notifications from us. Allow them in the settings of this site, then try again.'; return; }
      const { key } = await call('GET', '/push/key'), raw = Uint8Array.from(atob(key.replace(/-/g, '+').replace(/_/g, '/')), c => c.charCodeAt(0));
      const s = await (await ready).pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: raw }), j = s.toJSON();
      const u = navigator.userAgent, name = (/Edg/.test(u) ? 'Edge' : /Firefox/.test(u) ? 'Firefox' : /Chrome/.test(u) ? 'Chrome' : /Safari/.test(u) ? 'Safari' : 'Browser') + (/Android/.test(u) ? ' on Android' : /iPhone|iPad/.test(u) ? ' on iPhone' : /Windows/.test(u) ? ' on Windows' : /Mac/.test(u) ? ' on Mac' : '');
      await call('POST', '/push/devices', { kind: 'web', address: s.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth, name });
      show(s);
    } catch { said.textContent = 'It did not work on this device. On an iPhone, first add this site to your Home Screen, then open it from there.'; }
    finally { on.disabled = false; }
  });
  off.addEventListener('click', async () => {
    const s = await (await ready).pushManager.getSubscription();
    if (s) { await call('DELETE', '/push/devices', { address: s.endpoint }).catch(() => {}); await s.unsubscribe(); }
    said.textContent = 'Switched off on this device.'; show(null);
  });
}

// Voice notes: a record button in place of the file box, where the browser can.
document.querySelectorAll('[data-voice]').forEach(box => {
  const file = box.querySelector('input');
  if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) return;
  const b = document.createElement('button'), said = document.createElement('p'), play = document.createElement('audio');
  b.type = 'button'; b.className = 'btn dark'; b.textContent = 'Start speaking'; said.className = 'small muted'; said.setAttribute('role', 'status'); play.controls = true; play.hidden = true;
  box.querySelector('label').hidden = true;
  box.append(b, said, play);
  let rec, stop;
  b.addEventListener('click', async () => {
    if (rec?.state === 'recording') return rec.stop();
    try {
      const sound = await navigator.mediaDevices.getUserMedia({ audio: true }), parts = [];
      rec = new MediaRecorder(sound);
      rec.ondataavailable = e => e.data.size && parts.push(e.data);
      rec.onstop = () => {
        clearTimeout(stop); sound.getTracks().forEach(t => t.stop());
        const type = rec.mimeType || 'audio/webm', put = new DataTransfer();
        put.items.add(new File(parts, type.includes('mp4') ? 'voice.m4a' : type.includes('ogg') ? 'voice.ogg' : 'voice.webm', { type }));
        file.files = put.files; play.src = URL.createObjectURL(file.files[0]); play.hidden = false;
        b.textContent = 'Speak again'; said.textContent = 'Recorded. Now choose Write it down.';
      };
      rec.start(); b.textContent = 'Stop'; said.textContent = 'We are listening. Two minutes at most.';
      stop = setTimeout(() => rec.state === 'recording' && rec.stop(), 120000);
    } catch { said.textContent = 'Allow the microphone for this page, or type it.'; }
  });
});
