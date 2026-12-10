(() => {
  const initial = document.querySelector('main[data-live-url]');
  if (!initial) return;
  const signal = window.AppNavigation?.signal || new AbortController().signal;
  const url = new URL(initial.dataset.liveUrl, location.href);
  let main = initial, timer, stopped = false, printing = false, pending = false;
  const status = text => { const el = main.querySelector('[data-live-status]'); if (el) el.textContent = text; };
  const schedule = () => { clearTimeout(timer); if (!stopped && !signal.aborted) timer = setTimeout(refresh, 3000); };
  let inFlight;
  function refresh() {
    if (!inFlight) inFlight = check().finally(() => {inFlight = null;});
    return inFlight;
  }
  async function check() {
    if (stopped || signal.aborted || pending) return;
    if (document.hidden || printing || window.AppPdfExport?.busy || window.AppNavigation?.busy) { schedule(); return; }
    pending = true;
    const controller = new AbortController();
    const cancel = () => controller.abort();
    signal.addEventListener('abort', cancel, {once:true});
    const timeout = setTimeout(cancel, 10000);
    const request = new URL(url); request.searchParams.set('live', '1'); request.searchParams.set('version', main.dataset.liveVersion);
    try {
      const response = await fetch(request, {credentials: 'same-origin', cache: 'no-store', signal: controller.signal, headers: {Accept:'application/json'}});
      if (signal.aborted || !main.isConnected) return;
      if (response.status === 403 || response.status === 404) {
        stopped = true;
        const box = document.createElement('div'); box.className = 'alert alert-warning'; box.role = 'alert';
        box.textContent = response.status === 403 ? 'Der Passwortschutz wurde geändert. Bitte den Web-Link erneut öffnen.' : 'Dieser Web-Link ist nicht mehr verfügbar.';
        const link = document.createElement('a'); link.href = url.href; link.className = 'btn btn-outline-primary'; link.textContent = 'Web-Link erneut öffnen';
        main.replaceChildren(box, link); document.title = 'Freigabe nicht verfügbar'; return;
      }
      if (!response.ok) throw new Error('Aktualisierung fehlgeschlagen');
      const result = await response.json();
      if (result.html && result.version !== main.dataset.liveVersion) {
        // Re-check after reading the response: a page change or print dialog may have started.
        if (signal.aborted || !main.isConnected || printing || window.AppPdfExport?.busy || window.AppNavigation?.busy) return;
        const parsed = new DOMParser().parseFromString(result.html, 'text/html');
        const updated = parsed.querySelector('main[data-live-url]');
        if (!updated) throw new Error('Ungültige Antwort');
        updated.querySelectorAll('img[data-share-qr]').forEach(image => {
          const old = [...main.querySelectorAll('img[data-share-qr]')].find(other => other.dataset.shareQr === image.dataset.shareQr);
          if (old?.getAttribute('src')) image.src = old.src;
        });
        const scroll = [scrollX, scrollY]; main.replaceWith(updated); main = updated;
        document.title = result.title; scrollTo(...scroll);
      }
      status('Automatisch aktuell · zuletzt geprüft ' + new Date().toLocaleTimeString('de-DE'));
    } catch (error) {
      if (!signal.aborted) status('Verbindung unterbrochen – erneuter Versuch erfolgt automatisch.');
    } finally { clearTimeout(timeout); signal.removeEventListener('abort', cancel); pending = false; schedule(); }
  }
  document.body.addEventListener('click', async event => {
    const button = event.target.closest('[data-download-pdf]');
    if (!button || !main.contains(button) || window.AppPdfExport?.busy) return;
    event.preventDefault();button.disabled = true;
    try {
      await refresh();
      const root = main.querySelector('#printArea');
      if (!root || stopped) throw new Error('Die Freigabe ist nicht mehr verfügbar.');
      await AppPdfExport.download(root);
    } catch (error) {AppUI.error('PDF konnte nicht erstellt werden: ' + error.message);}
    finally {button.disabled = false;}
  });
  signal.addEventListener('abort', () => clearTimeout(timer), {once:true});
  document.addEventListener('visibilitychange', () => {if (!document.hidden) refresh();}, {signal});
  window.addEventListener('beforeprint', () => {printing = true; clearTimeout(timer);}, {signal});
  window.addEventListener('afterprint', () => {printing = false; refresh();}, {signal});
  schedule();
})();
