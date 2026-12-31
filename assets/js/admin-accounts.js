const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const make = (tag, props, parent) => parent.appendChild(Object.assign(document.createElement(tag), props));
// popup tabs
const tabs = document.createElement('div'); tabs.className = 'tabs'; rec.querySelector('h2').after(tabs);
const pick = i => $$('details', rec).forEach((d, n) => { d.open = n === i; tabs.children[n].classList.toggle('on', n === i); });
$$('details', rec).forEach((d, i) => make('button', {type: 'button', textContent: d.querySelector('summary').textContent, onclick: () => pick(i)}, tabs));
pick(0);
$$('[data-pay]').forEach(b => b.onclick = () => { pick(2); rec.querySelector('[name=statement]').value = b.dataset.pay; rec.showModal(); });
// filters and pages
$$('.list').forEach(box => {
  const rows = $$('tr', box).slice(1), [prev, next] = $$('footer button', box), info = box.querySelector('footer span');
  let page = 0;
  const draw = () => {
    const hit = rows.filter(r => $$('[data-f]', box).every(c => {
      const k = c.dataset.f, v = c.value;
      if (!v) return true;
      if (k === 'days') return Date.now() - new Date(r.dataset.date) <= v * 864e5;
      return k === 'q' ? r.dataset.q.toLowerCase().includes(v.toLowerCase()) : r.dataset[k] === v;
    }));
    page = Math.max(0, Math.min(page, Math.ceil(hit.length / 6) - 1));
    rows.forEach(r => r.hidden = true); hit.slice(page * 6, page * 6 + 6).forEach(r => r.hidden = false);
    info.textContent = hit.length ? `Showing ${page * 6 + 1} - ${Math.min(hit.length, page * 6 + 6)} of ${hit.length}` : 'No records';
    prev.disabled = !page; next.disabled = page * 6 + 6 >= hit.length;
  };
  $$('[data-f]', box).forEach(c => c.oninput = () => { page = 0; draw(); });
  prev.onclick = () => { page--; draw(); }; next.onclick = () => { page++; draw(); };
  rows.forEach(r => { if (r.dataset.href) { r.style.cursor = 'pointer'; r.onclick = () => location = r.dataset.href; } });
  draw();
});
document.getElementById('export').onclick = () => {
  const cell = c => { let v = c.textContent; if (/^[=+\-@]/.test(v)) v = "'" + v; return '"' + v.replace(/"/g, '""') + '"'; };
  const csv = $$('.acc section.box').map(s => [s.querySelector('h2').textContent, ...$$('tr', s).map(r => [...r.cells].map(cell).join(','))].join('\n')).join('\n\n');
  make('a', {href: URL.createObjectURL(new Blob(['\ufeff' + csv], {type: 'text/csv'})), download: 'accounts.csv'}, document.body).click();
};

// Stop a double click from saving the same record twice.
document.querySelectorAll('form[method="post"]').forEach((f) => f.addEventListener('submit', (e) => {
  if (f.dataset.sent) { e.preventDefault(); return; }
  f.dataset.sent = '1';
}));

// Overview: blend switch on the Price per liter card.
const blends = $$('[data-blend]');
blends.forEach(b => b.onclick = () => {
  const v = JSON.parse(b.dataset.blend);
  $$('[data-v]').forEach(n => n.textContent = v[n.dataset.v]);
  blends.forEach(x => x.classList.toggle('on', x === b));
});
if (blends.length) blends[0].click();
