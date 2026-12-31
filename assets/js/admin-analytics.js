(() => {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const COLORS = ['#1d4d37', '#e0a820', '#2f7dc0', '#c0262d', '#9aa09b'];
  let grp = '', data = null, seq = 0;
  // Text is always set with textContent, so database values cannot inject HTML.
  const el = (tag, attrs = {}, ...kids) => {
    const svg = /^(svg|path|circle|text)$/.test(tag);
    const n = svg ? document.createElementNS('http://www.w3.org/2000/svg', tag) : document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) n.setAttribute(k, v);
    n.append(...kids.map((x) => (x instanceof Node ? x : String(x ?? ''))));
    return n;
  };
  const tab = () => location.hash.slice(1) || 'overview';

  function chart(p) {
    const all = [...p.rows, ...(p.rows2 || [])];
    if (!all.length) return el('p', {}, 'No records in this range.');
    const labels = [...new Set(all.map((r) => r[0]))];
    if (p.rows2) labels.sort((a, b) => new Date('1 ' + a) - new Date('1 ' + b));
    const max = Math.max(1, ...all.map((r) => +r[1]));
    const x = (i) => 30 + (labels.length > 1 ? i * 540 / (labels.length - 1) : 270);
    const y = (v) => 190 - v / max * 165;
    const s = el('svg', { viewBox: '0 0 600 220' });
    const step = Math.ceil(labels.length / 10);
    labels.forEach((l, i) => i % step || s.append(el('text', { x: x(i), y: 212 }, l)));
    [p.rows, p.rows2 || []].forEach((rows, n) => {
      const pts = rows.map((r) => [x(labels.indexOf(r[0])), y(+r[1]), r]).sort((a, b) => a[0] - b[0]);
      if (!pts.length) return;
      const d = 'M' + pts.map((q) => q[0] + ' ' + q[1]).join('L');
      if (p.t === 'line') {
        if (!n) s.append(el('path', { d: `${d}L${pts.at(-1)[0]} 190L${pts[0][0]} 190Z`, class: 'area' }));
        s.append(el('path', { d, class: n ? 'line alt' : 'line' }));
      }
      pts.forEach(([px, py, r]) => {
        const m = p.t === 'bars' ? el('path', { d: `M${px} 190V${py}`, class: 'bar' }) : el('circle', { cx: px, cy: py, r: 4 });
        const title = document.createElementNS('http://www.w3.org/2000/svg', 'title');
        title.textContent = `${r[0]}: ${r[1]}`;
        m.replaceChildren(title);
        s.append(m);
      });
    });
    return s;
  }

  const body = {
    line: chart, bars: chart,
    meters: (p) => el('div', {}, ...p.rows.map(([l, v]) => el('div', { class: 'meter' }, el('span', {}, l), el('b', {}, v + '%'), el('progress', { max: 100, value: +v })))),
    list: (p) => el('dl', {}, ...p.rows.flatMap(([l, v]) => [el('dt', {}, l), el('dd', {}, v)])),
    table: (p) => el('div', { class: 'wrap' }, el('table', {}, el('tr', {}, ...p.head.map((h) => el('th', {}, h))), ...p.rows.map((r) => el('tr', {}, ...r.map((c) => el('td', {}, c)))))),
    donut: (p) => {
      const total = p.rows.reduce((a, r) => a + +r[1], 0);
      let at = 0;
      const stops = p.rows.map((r, i) => `${COLORS[i % 5]} ${at / total * 100}% ${(at += +r[1]) / total * 100}%`);
      const ring = el('div', { class: 'donut' }, el('span', {}, total));
      if (total) ring.style.background = `conic-gradient(${stops})`;
      return el('div', { class: 'donut-row' }, ring, el('ul', {}, ...p.rows.map((r, i) => {
        const dot = el('i'); dot.style.background = COLORS[i % 5];
        return el('li', {}, dot, `${r[0]} (${r[1]})`);
      })));
    },
    heat: (p) => {
      const max = Math.max(1, ...p.rows.map((r) => +r[2]));
      const g = el('div', { class: 'heat' }, el('small'), ...['12a', '4a', '8a', '12p', '4p', '8p'].map((t) => el('small', {}, t)));
      ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'].forEach((day, d) => {
        g.append(el('small', {}, day));
        for (let h = 0; h < 6; h++) {
          const n = +(p.rows.find((r) => +r[0] === d && +r[1] === h)?.[2] || 0);
          const c = el('i', { title: `${n} deposits` }); c.style.opacity = 0.08 + 0.92 * n / max; g.append(c);
        }
      });
      return g;
    },
    scatter: (p) => {
      const mx = Math.max(1, ...p.rows.map((r) => +r[0])), my = Math.max(100, ...p.rows.map((r) => +r[1]));
      return el('svg', { viewBox: '0 0 300 170' }, el('path', { d: 'M20 5V150H295', class: 'axis' }),
        ...p.rows.map((r) => el('circle', { cx: 20 + r[0] / mx * 265, cy: 150 - r[1] / my * 140, r: 4 })),
        el('text', { x: 155, y: 167 }, 'Starting FFA (yield on vertical axis)'));
    },
  };

  function render() {
    $('#kpis').replaceChildren(...data.kpis.map(([l, v, s]) => el('section', { class: 'card' }, el('small', {}, l), el('strong', {}, v), el('span', {}, s))));
    $('#main').replaceChildren(); $('#side').replaceChildren();
    data.panels.forEach((p) => {
      const head = el('header', {}, el('h2', {}, p.title));
      for (const [key, label] of Object.entries(p.toggle || {})) {
        const b = el('button', { type: 'button', class: (grp || 'month') === key ? 'on' : '' }, label);
        b.onclick = () => { grp = key; load(); };
        head.append(b);
      }
      const card = el('section', { class: 'card' }, head, body[p.t](p));
      if (p.note) card.append(el('small', {}, p.note));
      if (p.rows2) card.append(el('small', {}, 'Solid: revenue. Dashed: expenses.'));
      if (p.link) card.append(el('a', { href: '#' + p.link, class: 'go' }, 'Batch Testing'));
      $(p.side ? '#side' : '#main').append(card);
    });
  }

  async function load() {
    const id = ++seq;
    document.querySelectorAll('.an-band a').forEach((a) => a.classList.toggle('on', a.hash === '#' + tab()));
    try {
      const r = await fetch('analytics.php?' + new URLSearchParams({ data: tab(), days: $('#days').value, grp }), { credentials: 'same-origin' });
      const json = await r.json();
      if (id !== seq) return;               // a newer request replaced this one
      if (!r.ok) throw new Error(json.error);
      data = json; $('#msg').hidden = true; render();
    } catch (e) {
      if (id !== seq) return;
      data = null; ['#kpis', '#main', '#side'].forEach((s) => $(s).replaceChildren());
      $('#msg').textContent = 'Could not load analytics. ' + e.message; $('#msg').hidden = false;
    }
  }

  $('#export').onclick = () => {
    if (!data) return;
    // Cells starting with = + - @ are prefixed so spreadsheets do not run them as formulas.
    const cell = (v) => '"' + String(v ?? '').replace(/^[=+\-@]/, "'$&").replace(/"/g, '""') + '"';
    const rows = [...data.kpis];
    data.panels.forEach((p) => rows.push([], [p.title], ...(p.head ? [p.head] : []), ...p.rows, ...(p.rows2 ? [['Expenses'], ...p.rows2] : [])));
    const a = el('a', { href: URL.createObjectURL(new Blob(['\ufeff' + rows.map((r) => r.map(cell).join(',')).join('\n')], { type: 'text/csv' })), download: `analytics-${tab()}.csv` });
    a.click(); URL.revokeObjectURL(a.href);
  };
  $('#days').onchange = load;
  addEventListener('hashchange', () => { grp = ''; load(); });
  load();
})();
