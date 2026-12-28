/* BioLoop - draws a batch profile (the structure used on Batch History and Reports).
 * window.BatchProfile.html(profile) returns the markup; data comes from includes/batch_profile.php. */
(() => {
  'use strict';

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const dash = '&ndash;';
  const MONTHS = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];

  /** '2026-10-31' -> '31 OCT 2026' */
  function day(ymd) {
    if (!ymd) return '';
    const [y, m, d] = String(ymd).slice(0, 10).split('-');
    return `${d} ${MONTHS[Number(m) - 1]} ${y}`;
  }
  const val = (v, unit = '') => (v === null || v === undefined || v === '' ? dash : esc(unit ? `${v} ${unit}` : v));
  const cell = (label, value) => `<div><dt>${esc(label)}</dt><dd>${value}</dd></div>`;
  const section = (title, body, cls = '') => `<section class="pf-sec ${cls}"><h3>${esc(title)}</h3>${body}</section>`;
  const grid = (cells) => `<dl class="pf-grid">${cells.join('')}</dl>`;
  const empty = (text) => `<p class="pf-none">${esc(text)}</p>`;

  function collected(g) {
    if (!g.collected_from) return dash;
    return esc(g.collected_to && g.collected_to !== g.collected_from ? `${day(g.collected_from)} – ${day(g.collected_to)}` : day(g.collected_from));
  }

  function html(p) {
    const g = p.general, f = p.feedstock, e = p.esterification, t = p.transesterification, o = p.output;
    const amount = (name, qty, unit) => (name ? esc(qty !== null ? `${name} ${qty}${unit}` : name) : dash);
    return [
      section('General Profile', grid([
        cell('Date collected', collected(g)),
        cell('Date converted', esc(day(g.converted))),
      ])),
      section('Feedstock Profile', grid([
        cell('Source', f.sources.length ? esc(f.sources.join(', ')) : dash),
        cell('Starting UCO', val(f.starting_kg, 'kg')),
        cell('Initial FFA', val(f.initial_ffa, '%')),
        cell('Appearance', val(f.appearance)),
      ])),
      section('Stage 1 – Esterification', e ? grid([
        cell('Catalyst', amount(e.catalyst, e.catalyst_g, ' g')),
        cell('Alcohol', amount(e.alcohol, e.alcohol_l, ' L')),
        cell('Post-esterification FFA', val(e.ffa_after, '%')),
      ]) : empty('Not recorded for this batch.')),
      section('Stage 2 – Transesterification', t ? grid([
        cell('Catalyst', amount(t.catalyst, t.catalyst_g, ' g')),
        cell('Alcohol', amount(t.alcohol, t.alcohol_l, ' L')),
        cell('Molar ratio', t.molar_ratio === null ? dash : esc(`${t.molar_ratio} : 1`)),
        cell('Temperature', val(t.temperature, '°C')),
        cell('Time', val(t.duration_min, 'min')),
        cell('Agitation', val(t.agitation, 'RPM')),
        cell('Settling time', val(t.settling_h, 'h')),
      ]) : empty('Not recorded yet.')),
      section('Output', grid([
        cell('Biodiesel yield', val(o.biodiesel_kg, 'kg')),
        cell('Glycerol yield', val(o.glycerol_kg, 'kg')),
        cell('Post-lab FFA', val(o.post_ffa, '%')),
        cell('FAME conversion', val(o.conversion, '%')),
      ])),
    ].join('');
  }

  window.BatchProfile = { html, day, esc };
})();
