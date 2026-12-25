(() => {
  if (window.AppNavigation) return;
  const routes = new Set(['projects','archive','project','devices','users','profile','settings','trash','setup','public-project','project-import']);
  const base = (window.APP_BASE_PATH || '') + '/';
  let busy = false, page = new AbortController();
  const vendors = new Set();
  function eligible(url) {
    if (url.origin !== location.origin || !url.pathname.startsWith(base)) return false;
    return routes.has(url.pathname.slice(base.length).replace(/\.php$/, '').replace(/\/$/, ''));
  }
  function report(error) { AppUI.error(error.message || 'Die Anfrage ist fehlgeschlagen. Bitte erneut versuchen.'); }
  async function render(response, requested, preserveScroll, pop = false) {
    const destination = new URL(response.url || requested.href);
    if (!eligible(destination)) { location.assign(destination.href); return; }
    if (!response.ok) throw new Error(`Serverfehler (${response.status}). Die bisherige Ansicht bleibt erhalten.`);
    const html = await response.text();
    const parsed = new DOMParser().parseFromString(html, 'text/html');
    if (!parsed.body.querySelector('main')) throw new Error('Die Serverantwort enthält keine gültige Seite. Bitte neu laden.');
    const scroll = [scrollX, scrollY];
    const scripts = [...parsed.body.querySelectorAll('script')].map(script => ({src: script.getAttribute('src'), text: script.textContent, type: script.type}));
    parsed.body.querySelectorAll('script').forEach(script => script.remove());
    page.abort(); page = new AbortController();
    document.querySelectorAll('.modal.show').forEach(el => bootstrap.Modal.getInstance(el)?.dispose());
    document.title = parsed.title;
    const token = parsed.querySelector('meta[name="csrf-token"]');
    if (token) {
      let current = document.querySelector('meta[name="csrf-token"]');
      if (!current) { current = document.createElement('meta'); current.name = 'csrf-token'; document.head.appendChild(current); }
      current.content = token.content;
    }
    const brand = parsed.querySelector('style[data-brand-style]');
    if (brand) {
      let current = document.querySelector('style[data-brand-style]');
      if (!current) { current = document.createElement('style'); current.dataset.brandStyle = ''; document.head.appendChild(current); }
      current.textContent = brand.textContent;
    }
    if (parsed.documentElement.dataset.themeDefault) document.documentElement.dataset.themeDefault = parsed.documentElement.dataset.themeDefault;
    if(window.PortalUI)window.PortalUI.morph(document.body,document.importNode(parsed.body,true));
    else document.body.replaceWith(document.importNode(parsed.body,true));
    document.body.classList.remove('modal-open'); document.body.style.removeProperty('overflow'); document.body.style.removeProperty('padding-right');
    document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
    if (destination.pathname === location.pathname && destination.search === location.search) destination.hash = requested.hash || location.hash;
    else destination.hash = requested.hash;
    if (!pop) {
      const samePage = destination.pathname === location.pathname && destination.search === location.search;
      history[preserveScroll && samePage ? 'replaceState' : 'pushState']({}, '', destination);
    }
    for (const script of scripts) {
      if (script.type && !['text/javascript','application/javascript','module'].includes(script.type)) continue;
      if (script.src) {
        const url = new URL(script.src, destination);
        if (/bootstrap(?:\.bundle)?\.min\.js|\/ui\.js|\/navigation\.js/.test(url.pathname)) continue;
        if (url.pathname.includes('/vendor/') && (vendors.has(url.pathname) || (url.pathname.endsWith('/qrcode.js') && typeof window.qrcode === 'function'))) continue;
        await new Promise((resolve, reject) => {
          const el = document.createElement('script'); el.src = url.href; el.async = false;
          el.onload = resolve; el.onerror = () => reject(new Error('Seitenfunktionen konnten nicht geladen werden. Bitte neu laden.'));
          document.body.appendChild(el);
        });
        if (url.pathname.includes('/vendor/')) vendors.add(url.pathname);
      } else {
        const el = document.createElement('script'); el.textContent = script.text; document.body.appendChild(el);
      }
    }
    document.dispatchEvent(new Event('app:navigate'));
    if (preserveScroll) scrollTo(...scroll);
    else if (destination.hash) document.getElementById(destination.hash.slice(1))?.scrollIntoView();
    else scrollTo(0,0);
    if(!preserveScroll){const target=document.querySelector('main h1,main');if(target){target.setAttribute('tabindex','-1');target.focus({preventScroll:true});}}
  }
  async function visit(url, options = {}, preserveScroll = false, pop = false) {
    if (busy) return;
    busy = true;
    document.documentElement.setAttribute('aria-busy','true');
    try { await render(await fetch(url, {credentials:'same-origin', ...options}), url, preserveScroll, pop); }
    finally { busy = false; document.documentElement.removeAttribute('aria-busy'); }
  }
  window.AppNavigation = {get signal() {return page.signal;}, get busy() {return busy;}};
  document.addEventListener('click', event => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download') || link.dataset.noAsync !== undefined) return;
    const url = new URL(link.href);
    if (!eligible(url) || (url.pathname === location.pathname && url.search === location.search && url.hash)) return;
    event.preventDefault();
    if (busy || AppUI.pending) {AppUI.info('Bitte den laufenden Vorgang abwarten.'); return;}
    visit(url).catch(report);
  });
  document.addEventListener('submit', event => {
    const form = event.target;
    if (event.defaultPrevented || (form.getAttribute('method') || 'get').toLowerCase() !== 'post' || form.getAttribute('target') || form.dataset.noAsync !== undefined) return;
    const url = new URL(form.getAttribute('action') || location.href, location.href);
    if (!eligible(url)) return;
    event.preventDefault();
    if (busy) return;
    delete form.dataset.confirmed;
    const data = new FormData(form);
    if (event.submitter?.name) data.append(event.submitter.name, event.submitter.value);
    const buttons = [...form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]')].map(button => [button, button.disabled]);
    buttons.forEach(([button]) => {button.disabled = true;});
    visit(url, {method:'POST', body:data}, true).catch(report).finally(() => buttons.forEach(([button, disabled]) => {button.disabled = disabled;}));
  });
  window.addEventListener('popstate', () => visit(new URL(location.href), {}, false, true).catch(report));
})();
