(() => {
  document.body.addEventListener('submit', async event => {
    const form = event.target.closest('form[data-setup-check]');
    if (!form) return;
    event.preventDefault();
    if (form.getAttribute('aria-busy') === 'true') return;

    const button = form.querySelector('button[name="checked"]');
    const card = form.closest('[data-setup-item]');
    const error = form.querySelector('[data-setup-error]');
    const previousText = button.textContent;
    const body = new FormData(form);
    body.set('checked', button.value);
    button.disabled = true;
    button.textContent = 'Wird gespeichert …';
    form.setAttribute('aria-busy', 'true');
    error.hidden = true;

    try {
      const response = await AppUI.apiFetch(form.action, {
        method: 'POST', headers: {Accept: 'application/json'}, body
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) {
        throw new Error(result.error || 'Speichern fehlgeschlagen. Bitte die Seite neu laden.');
      }
      const checked = result.checked === true;
      card.dataset.checked = checked ? '1' : '0';
      card.classList.toggle('border-success', checked);
      button.value = checked ? '0' : '1';
      button.setAttribute('aria-pressed', String(checked));
      button.classList.toggle('btn-outline-success', checked);
      button.classList.toggle('btn-primary', !checked);
      button.textContent = checked ? '✓ Aufgebaut – Häkchen entfernen' : 'Als aufgebaut markieren';
      const status = card.querySelector('[data-setup-status]');
      status.hidden = !checked;
      status.textContent = checked ? `Aufgebaut · ${result.actor_name} · ${result.checked_at}` : '';
      document.getElementById('setupDone').textContent = document.querySelectorAll('[data-setup-item][data-checked="1"]').length;
    } catch (failure) {
      button.textContent = previousText;
      error.textContent = failure instanceof TypeError || failure instanceof SyntaxError
        ? 'Speichern fehlgeschlagen. Bitte Verbindung prüfen und erneut versuchen.'
        : failure.message;
      error.hidden = false;
    } finally {
      button.disabled = false;
      form.removeAttribute('aria-busy');
    }
  });
})();
