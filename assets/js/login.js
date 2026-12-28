/* BioLoop - login page behaviour: windows (help / forgot / request access) and the role switcher */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
  const csrf = () => ($('meta[name="csrf-token"]') || {}).content || '';
  const validEmail = (v) => /^\S+@\S+\.\S+$/.test(v);

  /* ---------- Windows ---------- */
  let opener = null;

  function closeAll() {
    $$('.modal').forEach((m) => { m.hidden = true; });
  }

  function openModal(name) {
    const modal = $('#modal-' + name);
    if (!modal) return;
    if (modal.hidden && $$('.modal').every((m) => m.hidden)) opener = document.activeElement;
    closeAll();

    // Reuse what was typed on the login form
    const typed = ($('#email') || $('#req-email'))?.value.trim() || '';
    if (name === 'forgot' && typed) $('#forgot-email').value = typed;
    
    $$('[data-error]', modal).forEach((e) => { e.hidden = true; });
    modal.hidden = false;
    const first = $('input, select, button.btn-primary', modal);
    if (first) first.focus();
  }

  function closeModal() {
    closeAll();
    if (opener) { opener.focus(); opener = null; }
  }

  document.addEventListener('click', (e) => {
    const opening = e.target.closest('[data-open]');
    if (opening) { openModal(opening.dataset.open); return; }

    if (e.target.closest('[data-close]')) { closeModal(); return; }

    if (e.target.classList.contains('modal')) { closeModal(); return; } // click on the dark backdrop

    if (!e.target.closest('.switch')) setSwitchOpen(false);
  });

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { closeModal(); setSwitchOpen(false); }
  });

  /* ---------- Switch role menu ---------- */
  function setSwitchOpen(open) {
    if (!$('#switchBtn')) return;
    $('#switchMenu').hidden = !open;
    $('#switchBtn').setAttribute('aria-expanded', String(open));
  }
  $('#switchBtn')?.addEventListener('click', () => setSwitchOpen($('#switchMenu').hidden));

  /* ---------- Help window: login tips ---------- */
  $('#tipsBtn').addEventListener('click', () => {
    const tips = $('#tips');
    tips.hidden = !tips.hidden;
    $('#tipsBtn').setAttribute('aria-expanded', String(!tips.hidden));
    $('#tipsBtn .help-chevron').classList.toggle('is-open', !tips.hidden);
  });

  /* ---------- Posting forms ---------- */
  async function postJson(url, body) {
    try {
      const res = await fetch(url, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf() },
        body: JSON.stringify(body),
      });
      if (res.ok) return null;
      const data = await res.json().catch(() => ({}));
      return data.error || 'Something went wrong. Try again.';
    } catch (_) {
      return 'Could not reach the server. Try again.';
    }
  }

  function showError(form, message) {
    const el = $('[data-error]', form);
    el.textContent = message;
    el.hidden = false;
  }

  async function submitWith(form, button, busyLabel, send) {
    const label = button.textContent;
    button.disabled = true;
    button.textContent = busyLabel;
    try { return await send(); }
    finally { button.disabled = false; button.textContent = label; }
  }

  /* Forgot password */
  $('#forgotForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const form = e.currentTarget;
    const email = form.email.value.trim();
    if (!validEmail(email)) return showError(form, 'Enter a valid email address.');

    const err = await submitWith(form, $('button[type="submit"]', form), 'Sending...', () =>
      postJson('api/auth/forgot_password.php', { email }));
    if (err) return showError(form, err);

    $('#modal-forgot-sent [data-sent-email]').textContent = email;
    openModal('forgot-sent');
  });

  /* Request access (donor, operator, adviser) */
  const accessForm = $('#accessForm');
  if (accessForm) {
    accessForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      const f = accessForm;
      const val = (n) => f[n].value.trim();

      if (!val('first_name')) return showError(f, 'Enter your first name.');
      if (!val('last_name')) return showError(f, 'Enter your last name.');
      if (f.affiliation_id && !f.affiliation_id.value) return showError(f, 'Choose your affiliation.');
      if (f.contact_number && !/^\+?[0-9 ()-]{7,20}$/.test(val('contact_number'))) return showError(f, 'Enter a valid contact number.');
      if (!validEmail(val('email'))) return showError(f, 'Enter a valid email address.');
      if (f.password.value.length < 10) return showError(f, 'Password must be at least 10 characters.');
      if (f.password.value !== f.confirm_password.value) return showError(f, 'The passwords do not match.');

      const body = {
        role: f.dataset.role,
        first_name: val('first_name'),
        middle_name: val('middle_name'),
        last_name: val('last_name'),
        suffix: f.suffix.value,
        affiliation_id: f.affiliation_id ? Number(f.affiliation_id.value) : 0,
        contact_number: f.contact_number ? val('contact_number') : '',
        email: val('email'),
        password: f.password.value,
        confirm_password: f.confirm_password.value,
      };

      const err = await submitWith(f, $('button[type="submit"]', f), 'Sending...', () =>
        postJson('api/auth/request_access.php', body));
      if (err) return showError(f, err);

      f.reset();
      $('#modal-access-sent [data-sent-email]').textContent = body.email;
      openModal('access-sent');
    });
  }
})();
