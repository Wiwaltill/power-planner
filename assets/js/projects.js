(() => {
  const input = document.getElementById('projectSearch');
  if (!input) return;
  const archiveView = document.querySelector('[data-project-view]')?.dataset.projectView === 'archive';
  const normalize = value => String(value || '').toLocaleLowerCase('de-DE').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
  const filter = () => {
    const query = normalize(input.value.trim());
    let matches = 0;
    let archiveMatches = 0;
    document.querySelectorAll('.project-list-row').forEach(row => {
      const archived = row.dataset.archived === '1';
      const visible = (archiveView || !archived || !!query) && (!query || normalize(row.dataset.search || '').includes(query));
      row.classList.toggle('d-none', !visible);
      if (visible) {
        matches++;
        if (archived) archiveMatches++;
      }
    });
    const results = document.getElementById('archiveSearchResults');
    if (results) results.hidden = !query || archiveMatches === 0;
    const empty = document.getElementById('projectSearchEmpty');
    if (empty) empty.hidden = !query || matches > 0;
    const activeEmpty = document.getElementById('activeProjectsEmpty');
    if (activeEmpty) activeEmpty.hidden = !!query;
  };
  input.addEventListener('input', filter);
  window.addEventListener('pageshow', filter, {signal: window.AppNavigation?.signal});
  filter();
})();
