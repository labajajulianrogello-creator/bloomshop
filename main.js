// FILE LOCATION: bloomshop/assets/js/main.js
// Site-wide small behaviours: mobile menu, fading success messages.
(() => {
  'use strict';

  // Mobile menu
  const toggle = document.getElementById('navToggle');
  const links  = document.getElementById('navLinks');
  if (toggle && links) {
    toggle.addEventListener('click', () => {
      const open = links.classList.toggle('open');
      toggle.setAttribute('aria-expanded', String(open));
    });
    links.addEventListener('click', (e) => {
      if (e.target.closest('a')) { links.classList.remove('open'); toggle.setAttribute('aria-expanded', 'false'); }
    });
  }

  // Profile dropdown (avatar button in the navbar)
  const pBtn = document.getElementById('profileBtn');
  const pMenu = document.getElementById('profileDropdown');
  if (pBtn && pMenu) {
    const items = () => [...pMenu.querySelectorAll('[role^="menuitem"]')];
    const close = (refocus = false) => {
      pMenu.hidden = true;
      pBtn.setAttribute('aria-expanded', 'false');
      if (refocus) pBtn.focus();
    };
    const open = (focusFirst = false) => {
      pMenu.hidden = false;
      pBtn.setAttribute('aria-expanded', 'true');
      if (focusFirst) items()[0].focus();
    };
    pBtn.addEventListener('click', () => (pMenu.hidden ? open() : close()));
    pBtn.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); open(true); }
    });
    // Click anywhere else closes it
    document.addEventListener('click', (e) => {
      if (!pMenu.hidden && !pMenu.contains(e.target) && !pBtn.contains(e.target)) close();
    });
    // Keyboard: Esc closes, arrow keys move between items
    document.addEventListener('keydown', (e) => {
      if (pMenu.hidden) return;
      if (e.key === 'Escape') { close(true); return; }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        const list = items();
        const i = list.indexOf(document.activeElement);
        const next = e.key === 'ArrowDown' ? (i + 1) % list.length : (i - 1 + list.length) % list.length;
        list[next].focus();
      }
    });
  }

  // Dark / light mode. The choice is saved in this browser; the <head> script applies it before first paint.
  const themeBtn = document.getElementById('themeToggle');
  if (themeBtn) {
    const isDark = () => document.documentElement.getAttribute('data-theme') === 'dark';
    const sync = () => themeBtn.setAttribute('aria-checked', String(isDark()));
    sync();
    themeBtn.addEventListener('click', () => {
      if (isDark()) document.documentElement.removeAttribute('data-theme');
      else document.documentElement.setAttribute('data-theme', 'dark');
      try { localStorage.setItem('bloomshop-theme', isDark() ? 'dark' : 'light'); } catch (_) { /* private mode */ }
      sync();
    });
  }

  // Success/info messages fade out after 5 seconds (errors stay until the page changes)
  document.querySelectorAll('.alert-success, .alert-info').forEach((a) => {
    setTimeout(() => {
      a.style.transition = 'opacity .4s';
      a.style.opacity = '0';
      setTimeout(() => a.remove(), 400);
    }, 5000);
  });
})();
