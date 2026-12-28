/* Shared live map for the Logistics and Testing Records pages. Adds its own card to <main>. */
(() => {
  'use strict';
  const testing = location.pathname.includes('testing-records');
  const main = document.querySelector('main');
  if (!main) return;
  const host = document.getElementById('lgMap');   // admin Logistics places the map itself
  const card = host || document.createElement('section');
  if (!host)
  card.style.cssText = 'background:#fff;border:1px solid #dfe5e1;border-radius:14px;padding:16px;margin-top:20px';
  card.innerHTML = `<h2 style="font-size:17px;margin-bottom:8px">${testing ? 'Source bins of tested batches' : 'Logistics map'}</h2>
    <p class="map-filter" ${testing ? 'hidden' : ''}></p><p class="map-note" role="alert"></p><div style="height:380px;border-radius:10px;isolation:isolate"></div>`;
  if (!host) main.append(card);
  const note = card.querySelector('.map-note');
  const CDN = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/';
  const css = Object.assign(document.createElement('link'), { rel: 'stylesheet', href: `${CDN}leaflet.min.css` });
  const js = Object.assign(document.createElement('script'), { src: `${CDN}leaflet.min.js` });
  js.onerror = () => { note.textContent = 'The map needs an internet connection.'; };
  js.onload = () => {
    const L = window.L;
    const map = L.map(card.lastElementChild).setView([10.676, 122.952], 13);
    new ResizeObserver(() => map.invalidateSize()).observe(card.lastElementChild);
    map.zoomControl.setPosition('bottomright');
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap contributors' }).addTo(map);
    const layer = L.layerGroup().addTo(map);
    const colors = { lab: '#1f4d36', bin: '#d08a00', recipient: '#1668b3', inbound: '#0a9396', outbound: '#b3261e' };
    const text = (s) => Object.assign(document.createElement('span'), { textContent: s });   // never read as HTML
    let data = null, only = 'all';
    const draw = () => {
      layer.clearLayers();
      data.points.filter((p) => only === 'all' || p.type === 'lab' || p.type === (only === 'inbound' ? 'bin' : 'recipient'))
        .forEach((p) => L.circleMarker(p.at, { radius: 9, color: colors[p.type], fillOpacity: 0.8 }).bindPopup(text(p.label)).addTo(layer));
      data.routes.filter((r) => only === 'all' || r.type === only)
        .forEach((r) => L.polyline([r.from, r.to], { color: colors[r.type], dashArray: '6 6' }).bindPopup(text(r.label)).addTo(layer));
    };
    const pick = (name) => {
      only = name; if (data) draw();
      card.querySelectorAll('.map-filter button').forEach((b) => b.setAttribute('aria-pressed', b.textContent.toLowerCase() === name));
    };
    document.addEventListener('lg:view', (e) => { const v = { pickups: 'inbound', deliveries: 'outbound' }[e.detail] || 'all'; pick(v); document.dispatchEvent(new CustomEvent('lg:filter', { detail: v })); });
    if (host?.dataset.only) only = host.dataset.only;   // operator: one view per page
    ['all', 'inbound', 'outbound'].forEach((name) => {
      const b = Object.assign(document.createElement('button'), { type: 'button', textContent: name[0].toUpperCase() + name.slice(1) });
      b.setAttribute('aria-pressed', name === 'all');
      if (!host) b.style.cssText = 'margin:0 6px 8px 0;padding:6px 14px;border:1px solid #1f4d36;border-radius:999px;background:#fff;cursor:pointer';
      b.addEventListener('click', () => { pick(name); document.dispatchEvent(new CustomEvent('lg:filter', { detail: name })); });
      card.querySelector('.map-filter').append(b);
    });
    const load = async () => {
      try {
        const res = await fetch(`../api/map.php?view=${testing ? 'testing' : 'logistics'}`, { cache: 'no-store', headers: { 'X-Live': '1' } });
        const out = await res.json();
        if (!res.ok) throw new Error(out.error);
        data = out; note.textContent = ''; draw();
      } catch (e) { note.textContent = `Map data could not be loaded. ${e.message}`; }
      setTimeout(load, 15000);
    };
    load();
  };
  document.head.append(css, js);
})();
