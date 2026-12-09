(() => {
  const key = 'stromplaner-theme';
  const media = matchMedia('(prefers-color-scheme: dark)');
  const icons = {system: 'bi-circle-half', light: 'bi-sun', dark: 'bi-moon-stars'};
  const preferred = document.documentElement.dataset.themeDefault;
  let mode = Object.hasOwn(icons, preferred) ? preferred : 'system';

  try {
    const saved = localStorage.getItem(key);
    if (Object.hasOwn(icons, saved)) mode = saved;
  } catch {
    // System preference also works when storage is disabled.
  }

  function apply() {
    const theme = mode === 'system' ? (media.matches ? 'dark' : 'light') : mode;
    document.documentElement.setAttribute('data-bs-theme', theme);
    const icon = document.querySelector('[data-theme-current-icon]');
    if (icon) icon.className = 'bi ' + icons[mode];
    document.querySelectorAll('[data-theme]').forEach(button => {
      const active = button.dataset.theme === mode;
      button.classList.toggle('active', active);
      button.setAttribute('aria-pressed', String(active));
    });
  }

  apply();
  document.addEventListener('DOMContentLoaded', apply);
  document.addEventListener('app:navigate', apply);
  document.addEventListener('click', event => {
    const button = event.target.closest('[data-theme]');
    if (!button || !Object.hasOwn(icons, button.dataset.theme)) return;
    mode = button.dataset.theme;
    try { localStorage.setItem(key, mode); } catch { /* Apply for this page. */ }
    apply();
  });
  media.addEventListener('change', apply);
})();
