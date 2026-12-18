(() => {
  'use strict';
  const body = document.body;
  const publicButton = document.querySelector('[data-public-menu]');
  const publicNav = document.querySelector('[data-public-nav]');
  if (publicButton && publicNav) {
    publicButton.addEventListener('click', () => {
      const open = publicNav.classList.toggle('open');
      publicButton.setAttribute('aria-expanded', String(open));
    });
  }
  let sidebarTrigger = null;
  const closeSidebar = () => {
    const wasOpen = body.classList.contains('sidebar-open');
    body.classList.remove('sidebar-open');
    document.querySelectorAll('[data-sidebar-open]').forEach(button => button.setAttribute('aria-expanded', 'false'));
    if (wasOpen && sidebarTrigger) sidebarTrigger.focus();
  };
  document.querySelectorAll('[data-sidebar-open]').forEach(button => {
    button.setAttribute('aria-expanded', 'false');
    button.addEventListener('click', () => {
      sidebarTrigger = button;
      body.classList.add('sidebar-open');
      button.setAttribute('aria-expanded', 'true');
      const first = document.querySelector('.sidebar a, .sidebar button');
      if (first) first.focus();
    });
  });
  document.querySelectorAll('[data-sidebar-close]').forEach(button => button.addEventListener('click', closeSidebar));
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    closeSidebar();
    if (publicNav?.classList.contains('open')) {
      publicNav.classList.remove('open');
      if (publicButton) { publicButton.setAttribute('aria-expanded', 'false'); publicButton.focus(); }
    }
  });
  document.addEventListener('click', event => {
    if (!publicNav?.classList.contains('open') || !publicButton) return;
    if (!publicNav.contains(event.target) && !publicButton.contains(event.target)) {
      publicNav.classList.remove('open');
      publicButton.setAttribute('aria-expanded', 'false');
    }
  });
  document.querySelectorAll('[data-dismiss]').forEach(button => button.addEventListener('click', () => button.closest('.alert')?.remove()));
  document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.getAttribute('aria-controls') || '');
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      button.textContent = show ? 'Hide' : 'Show';
    });
  });
  document.querySelectorAll('[data-demo-email]').forEach(button => {
    button.addEventListener('click', () => {
      const email = document.getElementById('email');
      const password = document.getElementById('password');
      if (email) email.value = button.dataset.demoEmail || '';
      if (password) password.value = button.dataset.demoPassword || '';
      password?.focus();
    });
  });
  document.querySelectorAll('[data-role-select]').forEach(select => {
    const update = () => document.querySelectorAll('[data-role-fields]').forEach(fields => { const hidden = fields.dataset.roleFields !== select.value; fields.hidden = hidden; fields.querySelectorAll('input, select, textarea').forEach(control => { control.disabled = hidden; }); });
    select.addEventListener('change', update); update();
  });
  document.querySelectorAll('input[type="file"][data-resume-input]').forEach(input => {
    input.addEventListener('change', () => {
      const output = document.querySelector('[data-file-name]');
      if (output) output.textContent = input.files && input.files[0] ? input.files[0].name : 'No file selected';
    });
  });
  document.querySelectorAll('form[data-confirm]').forEach(form => {
    form.addEventListener('submit', event => { if (!window.confirm(form.dataset.confirm || 'Are you sure?')) event.preventDefault(); });
  });
  document.querySelectorAll('button[data-confirm]').forEach(button => {
    button.addEventListener('click', event => { if (!window.confirm(button.dataset.confirm || 'Are you sure?')) event.preventDefault(); });
  });
  document.querySelectorAll('[data-interview-start]').forEach(start => {
    start.addEventListener('change', () => {
      const end = document.getElementById('interview_end');
      const duration = Number(start.dataset.duration || 60);
      if (!end || !start.value || end.value) return;
      const date = new Date(start.value);
      if (Number.isNaN(date.getTime())) return;
      date.setMinutes(date.getMinutes() + duration);
      const local = new Date(date.getTime() - date.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
      end.value = local;
    });
  });
})();
