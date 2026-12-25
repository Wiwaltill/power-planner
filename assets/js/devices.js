(() => {
const apiBase = (window.APP_BASE_PATH || '') + '/api';
const apiUrl = apiBase + '/devices';
const settingsUrl = apiBase + '/settings';
let devices = [];
let deviceSettings = {brands: [], categories: [], connectors: []};
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
const byId = id => document.getElementById(id);
const amp = d => Number(d.power_w || 0) / Number(d.voltage_v || 230);

async function fetchJson(url, opts = {}) {
  const r = await AppUI.apiFetch(url, {credentials:'same-origin', ...opts});
  const text = await r.text();
  let data = {};
  try { data = text ? JSON.parse(text) : {}; } catch(e) { throw new Error('Ungültige Serverantwort: ' + text.slice(0,160)); }
  if (!r.ok) throw new Error(data.error || 'Serverfehler');
  return data;
}

const choices = {
  brand: {type: 'brands', label: 'Marke'},
  category: {type: 'categories', label: 'Kategorie'},
  connector: {type: 'connectors', label: 'Anschluss'}
};
const choiceKey = value => String(value).trim().normalize('NFC').toLocaleLowerCase('de-DE');

async function loadSettings() {
  deviceSettings = {brands: [], categories: [], connectors: [], ...await fetchJson(settingsUrl)};
  Object.keys(choices).forEach(renderChoice);
}

function renderChoice(id) {
  const {type, label} = choices[id];
  const rows = deviceSettings[type] || [];
  const current = byId(id).value;
  const query = byId(`${id}Search`).value.trim();
  byId(`${id}Value`).textContent = current || `${label} auswählen`;
  // Devices can retain a value that was removed from the settings.
  const names = [...new Set([...rows.map(row => row.name), ...(current ? [current] : [])])];
  const matches = names.filter(name => choiceKey(name).includes(choiceKey(query)));
  const options = byId(`${id}Options`);
  options.replaceChildren();
  const addOption = (name, text) => {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'dropdown-item' + (name === current ? ' active' : '');
    button.textContent = text;
    if (name === current) button.setAttribute('aria-current', 'true');
    button.addEventListener('click', () => selectChoice(id, name));
    options.appendChild(button);
  };
  addOption('', `Keine ${label === 'Anschluss' ? 'Angabe' : label}`);
  matches.forEach(name => addOption(name, name));
  if (!matches.length) {
    const empty = document.createElement('p');
    empty.className = 'small text-body-secondary px-3 py-2 mb-0';
    empty.textContent = 'Keine passenden Einträge.';
    options.appendChild(empty);
  }
  const create = byId(`${id}Create`);
  if (create) {
    create.hidden = !query || rows.some(row => choiceKey(row.name) === choiceKey(query));
    create.textContent = `„${query}“ als ${label} anlegen`;
  }
}

function selectChoice(id, name) {
  byId(id).value = name;
  byId(`${id}Search`).value = '';
  byId(`${id}Error`).hidden = true;
  renderChoice(id);
  bootstrap.Dropdown.getOrCreateInstance(byId(`${id}Toggle`)).hide();
  byId(`${id}Toggle`).focus();
}

let creatingChoice = false;
async function createChoice(id) {
  if (creatingChoice) return;
  const name = byId(`${id}Search`).value.trim();
  if (!name) return;
  const {type} = choices[id];
  const error = byId(`${id}Error`);
  creatingChoice = true;
  const controls = [...byId('deviceForm').querySelectorAll('input, button, textarea')].map(control => [control, control.disabled]);
  controls.forEach(([control]) => { control.disabled = true; });
  let selected = false;
  byId('deviceForm').setAttribute('aria-busy', 'true');
  error.hidden = true;
  try {
    const result = await fetchJson(`${settingsUrl}?type=${type}&ensure=1`, {
      method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify({name})
    });
    // Update locally so the created entry remains usable even if a later GET fails.
    if (!deviceSettings[type].some(row => Number(row.id) === Number(result.id))) {
      deviceSettings[type].push({id: result.id, name: result.name});
      deviceSettings[type].sort((a, b) => a.name.localeCompare(b.name, 'de'));
    }
    selectChoice(id, result.name);
    selected = true;
  } catch (failure) {
    error.textContent = failure.message;
    error.hidden = false;
  } finally {
    creatingChoice = false;
    controls.forEach(([control, disabled]) => { control.disabled = disabled; });
    if (selected) {
      bootstrap.Dropdown.getOrCreateInstance(byId(`${id}Toggle`)).hide();
      byId(`${id}Toggle`).focus();
    }
    byId('deviceForm').removeAttribute('aria-busy');
  }
}

Object.keys(choices).forEach(id => {
  byId(`${id}Search`).addEventListener('input', () => {
    byId(`${id}Error`).hidden = true;
    renderChoice(id);
  });
  byId(`${id}Toggle`).addEventListener('shown.bs.dropdown', () => byId(`${id}Search`).focus());
  byId(`${id}Search`).addEventListener('keydown', event => {
    if (event.key !== 'Enter') return;
    event.preventDefault();
    const query = choiceKey(event.currentTarget.value);
    const existing = (deviceSettings[choices[id].type] || []).find(row => choiceKey(row.name) === query);
    if (existing) selectChoice(id, existing.name);
    else if (byId(`${id}Create`) && query) createChoice(id);
  });
  byId(`${id}Create`)?.addEventListener('click', () => createChoice(id));
});

let deviceListLoaded=false;
async function loadDevices(){
  const done=window.PortalUI?.busy(byId('deviceRows')?.closest('.table-responsive'),{initial:!deviceListLoaded});
  try { devices = await fetchJson(apiUrl); renderDevices(); deviceListLoaded=true; }
  finally { done?.(); }
}

function renderDevices(){
  const rows = byId('deviceRows');
  rows.innerHTML = devices.length ? devices.map(d => `<tr><td><strong>${esc(d.name)}</strong><div class="small-muted">${esc(d.category || '-')} ${d.notes ? ' · '+esc(d.notes) : ''}</div></td><td>${esc(d.brand || '-')}</td><td>${Number(d.power_w || 0).toLocaleString('de-DE')} W</td><td>${amp(d).toFixed(2).replace('.', ',')} A</td><td>${esc(d.connector || '-')}</td><td class="text-end"><button class="btn btn-sm btn-outline-secondary me-1" onclick="editDevice(${Number(d.id)})">Bearbeiten</button><button class="btn btn-sm btn-outline-danger" onclick="deleteDevice(${Number(d.id)})">Löschen</button></td></tr>`).join('') : '<tr><td colspan="6" class="text-center text-muted py-4">Noch keine Geräte angelegt.</td></tr>';
}

function resetForm(){
  if (creatingChoice) return;
  byId('deviceForm').reset();
  byId('deviceId').value='';
  byId('voltage').value=230;
  Object.keys(choices).forEach(id => { byId(id).value = ''; byId(`${id}Search`).value = ''; byId(`${id}Error`).hidden = true; renderChoice(id); });
}

function editDevice(id){
  if (creatingChoice) return;
  const d=devices.find(x=>Number(x.id)===Number(id));
  if(!d) return;
  byId('deviceId').value=d.id;
  byId('name').value=d.name || '';
  byId('brand').value=d.brand || '';
  byId('category').value=d.category || '';
  byId('connector').value=d.connector || '';
  byId('power').value=d.power_w || 0;
  byId('voltage').value=d.voltage_v || 230;
  byId('connector').value=d.connector || '';
  byId('notes').value=d.notes || '';
  Object.keys(choices).forEach(id => { byId(`${id}Search`).value = ''; byId(`${id}Error`).hidden = true; renderChoice(id); });
}
window.editDevice = editDevice;

async function deleteDevice(id){
  if(!(await AppUI.confirm('Gerät in den Papierkorb verschieben?', {title:'Gerät löschen', confirmText:'In Papierkorb'}))) return;
  try { await fetchJson(`${apiUrl}?id=${id}`,{method:'DELETE'}); await loadDevices(); }
  catch(err) { AppUI.error(err.message); }
}
window.deleteDevice = deleteDevice;

byId('deviceForm').addEventListener('submit', async e => {
  e.preventDefault();
  if (creatingChoice) return;
  const payload={
    id: Number(byId('deviceId').value || 0),
    name: byId('name').value,
    brand: byId('brand').value,
    category: byId('category').value,
    power_w: Number(byId('power').value || 0),
    voltage_v: Number(byId('voltage').value || 230),
    connector: byId('connector').value,
    notes: byId('notes').value
  };
  try {
    await fetchJson(apiUrl,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload)});
    resetForm();
    await loadDevices();
  } catch(err) { AppUI.error('Gerät konnte nicht gespeichert werden: ' + err.message); }
});

byId('resetForm').addEventListener('click', resetForm);
byId('exportDevices').addEventListener('click', () => { location.href = `${apiUrl}?export=1`; });
byId('importDevices').addEventListener('click', () => byId('importDevicesFile').click());
const csvBtn = byId('importDevicesCsv');
if(csvBtn) csvBtn.addEventListener('click', () => byId('importDevicesCsvFile').click());
byId('importDevicesFile').addEventListener('change', async e => {
  const f=e.target.files[0];
  if(!f) return;
  try{
    const json=JSON.parse(await f.text());
    const result=await fetchJson(`${apiUrl}?import=1`,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(json)});
    await loadDevices();
    AppUI.success(`${result.imported} Gerät(e) importiert.`);
  } catch(err){ AppUI.error(err.message || 'Import fehlgeschlagen.'); }
  finally{ e.target.value=''; }
});

(async function init(){
  try { await loadSettings(); await loadDevices(); }
  catch(err) { AppUI.error(err.message); }
})();

const csvFile = byId('importDevicesCsvFile');
if(csvFile) csvFile.addEventListener('change', async e => {
  const f=e.target.files[0]; if(!f) return;
  const form = new FormData(); form.append('csv_file', f);
  try{
    const result=await fetchJson(`${apiUrl}?csv_import=1`,{method:'POST',body:form});
    await loadDevices();
    AppUI.success(`${result.imported} Gerät(e) aus CSV importiert.`);
  } catch(err){ AppUI.error(err.message || 'CSV-Import fehlgeschlagen.'); }
  finally{ e.target.value=''; }
});

})();
