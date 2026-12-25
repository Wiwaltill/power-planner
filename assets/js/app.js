(() => {
const projectId = window.APP_PROJECT_ID;
const canEditProject = window.APP_CAN_EDIT !== false;
const phases = ['L1','L2','L3'];
let devices = [], circuits = [], plan = [], activeCircuit = null;
const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[c]));
const fmtW = v => `${Math.round(Number(v||0)).toLocaleString('de-DE')} W`;
const fmtA = v => `${Number(v||0).toFixed(2).replace('.', ',')} A`;
const itemWatts = i => Number(i.power_w||0) * Number(i.quantity||1);
const itemAmps = i => itemWatts(i) / Number(i.voltage_v||230);
const apiBase = (window.APP_BASE_PATH || '') + '/api';
const api = {
  devices: apiBase + '/devices',
  circuits: `${apiBase}/circuits?project_id=${projectId}`,
  items: `${apiBase}/plan-items?project_id=${projectId}`
};
const $ = id => document.getElementById(id);
const els = {
  activeCircuitSelect: $('activeCircuitSelect'),
  circuitSelect: $('circuitSelect'),
  newCircuitName: $('newCircuitName'),
  addCircuit: $('addCircuit'),
  deleteCircuit: $('deleteCircuit'),
  loadForm: $('loadForm'),
  deviceSearch: $('deviceSearch'),
  deviceSelect: $('deviceSelect'),
  deviceDropdownButton: $('deviceDropdownButton'),
  deviceDropdownLabel: $('deviceDropdownLabel'),
  deviceOptions: $('deviceOptions'),
  categoryFilter: $('categoryFilter'),
  quantity: $('quantity'),
  phase: $('phase'),
  voltage: $('voltage'),
  remarks: $('remarks'),
  phaseBoards: $('phaseBoards'),
  planRows: $('planRows'),
  projectDeviceRows: $('projectDeviceRows'),
  metricCircuits: $('metricCircuits'),
  metricItems: $('metricItems'),
  metricWatts: $('metricWatts'),
  metricMaxPhase: $('metricMaxPhase'),
  metricPhaseBalance: $('metricPhaseBalance'),
  printSummary: $('printSummary'),
  printPhaseTables: $('printPhaseTables'),
  printRows: $('printRows'),
  exportPdf: $('exportPdf'),
  exportCsv: $('exportCsv'),
  autoDistribute: $('autoDistribute'),
  autoPlan: $('autoPlan'),
  clearPlan: $('clearPlan')
};
async function getJson(url){
  const r=await AppUI.apiFetch(url,{credentials:'same-origin'});
  const text=await r.text();
  let data;
  try { data = text ? JSON.parse(text) : null; } catch(e) { throw new Error('Ungültige Serverantwort: '+text.slice(0,160)); }
  if(!r.ok) throw new Error((data && data.error) ? data.error : 'Serverfehler');
  return data;
}
async function sendJson(url, method='POST', data={}){
  const r=await AppUI.apiFetch(url,{method,credentials:'same-origin',headers:{'Content-Type':'application/json'},body:JSON.stringify(data)});
  const text=await r.text();
  let res={};
  try { res = text ? JSON.parse(text) : {}; } catch(e) { throw new Error('Ungültige Serverantwort: '+text.slice(0,160)); }
  if(!r.ok) throw new Error(res.error || 'Serverfehler');
  return res;
}
async function savePatch(item, data){ if(!canEditProject) return; await sendJson(`${api.items}&id=${item.id}`,'PATCH',data); await loadAll(); }
function deviceLabel(d){ return `${d.brand ? d.brand + ' - ' : ''}${d.name} (${d.power_w} W)`; }
function selectedCircuit(){ return circuits.find(c=>Number(c.id)===Number(activeCircuit)) || circuits[0]; }
function circuitName(id){ return circuits.find(c=>Number(c.id)===Number(id))?.name || '-'; }
function renderCircuitSelects(){ if(!activeCircuit && circuits[0]) activeCircuit=circuits[0].id; const html=circuits.map(c=>`<option value="${c.id}" ${Number(c.id)===Number(activeCircuit)?'selected':''}>${esc(c.name)}</option>`).join(''); ['activeCircuitSelect','circuitSelect'].forEach(id=>{ const el=document.getElementById(id); if(el) el.innerHTML=html; if(el) el.value=activeCircuit; }); }
function renderCategoryFilter(){ const cats=[...new Set(devices.map(d=>d.category).filter(Boolean))].sort(); els.categoryFilter.innerHTML='<option value="">Alle Kategorien</option>'+cats.map(c=>`<option>${esc(c)}</option>`).join(''); }
function renderDeviceSelect(){ const term=(els.deviceSearch.value||'').toLowerCase(); const cat=els.categoryFilter.value; const selected=devices.find(d=>String(d.id)===els.deviceSelect.value); els.deviceDropdownLabel.textContent=selected ? deviceLabel(selected) : 'Gerät suchen oder auswählen...'; const list=devices.filter(d=>(!cat||d.category===cat) && [d.name,d.brand,d.category,d.power_w].join(' ').toLowerCase().includes(term)); els.deviceOptions.innerHTML=list.length ? list.map(d=>`<button type="button" class="list-group-item list-group-item-action" onclick="selectDevice(${d.id})"><strong>${esc(d.brand ? d.brand+' · '+d.name : d.name)}</strong><span class="small text-muted d-block">${esc(d.category||'-')} · ${esc(d.power_w)} W</span></button>`).join('') : '<div class="dropdown-item text-muted small">Kein Gerät gefunden.</div>'; }
function selectDevice(id){ const d=devices.find(x=>Number(x.id)===Number(id)); if(!d)return; els.deviceSelect.value=d.id; els.voltage.value=d.voltage_v||230; els.deviceSearch.value=''; renderDeviceSelect(); bootstrap.Dropdown.getOrCreateInstance(els.deviceDropdownButton).hide(); }
window.selectDevice=selectDevice;
function phaseTotals(){ const totals={L1:{w:0,a:0},L2:{w:0,a:0},L3:{w:0,a:0}}; plan.filter(i=>Number(i.circuit_id)===Number(activeCircuit)).forEach(i=>{ totals[i.phase].w += itemWatts(i); totals[i.phase].a += itemAmps(i); }); return totals; }
function statusClass(a){ const limit=Number(selectedCircuit()?.amp_limit||16); return a>=limit?'danger':a>=limit*.8?'warning':''; }
function renderPhaseBoards(){ const totals=phaseTotals(); els.phaseBoards.innerHTML=phases.map(p=>{ const items=plan.filter(i=>Number(i.circuit_id)===Number(activeCircuit)&&i.phase===p); const limit=Number(selectedCircuit()?.amp_limit||16); const prog=Math.min(totals[p].a/limit*100,100); return `<div class="col-12 col-xl-4"><section class="card phase-dropzone ${statusClass(totals[p].a)}" data-phase="${p}"><div class="phase-board-header p-3 border-bottom"><div class="d-flex justify-content-between"><h3 class="h4">${p}</h3><span class="badge badge-soft">${items.length}</span></div><div class="phase-value">${fmtA(totals[p].a)}</div><div class="small-muted mb-2">${fmtW(totals[p].w)} gesamt</div><div class="progress"><div class="progress-bar" style="width:${prog}%"></div></div></div><div class="phase-items p-3" data-phase="${p}">${items.length?items.map(renderPlanCard).join(''):'<div class="empty-phase">Geräte hier ablegen</div>'}</div></section></div>`; }).join(''); registerDragAndDrop(); }
function renderPlanCard(i){ return `<article class="plan-card" draggable="${canEditProject ? 'true' : 'false'}" data-id="${i.id}"><div class="d-flex justify-content-between gap-2"><div><strong>${esc(i.brand?i.brand+' · '+i.name:i.name)}</strong><div class="small-muted">Anzahl: ${i.quantity} · ${fmtW(itemWatts(i))} · ${esc(i.connector || 'Anschluss unbekannt')}</div>${i.remarks?`<div class="plan-remarks mt-1">${esc(i.remarks)}</div>`:''}</div>${canEditProject ? `<button class="btn btn-sm btn-outline-danger" onclick="removeItem(${i.id})">×</button>` : ''}</div><div class="d-flex justify-content-between mt-2"><span class="badge text-bg-dark">${i.phase}</span><span class="fw-semibold">${fmtA(itemAmps(i))}</span></div></article>`; }
function renderRows(){ els.planRows.innerHTML=plan.length?plan.map(i=>`<tr><td><strong>${esc(i.name)}</strong><div class="small-muted">${esc(i.category||'-')}</div></td><td>${esc(i.brand||'-')}</td><td><input class="form-control form-control-sm plan-quantity-input" type="number" min="1" value="${i.quantity}" onchange="updateQuantity(${i.id},this.value)" ${canEditProject ? '' : 'disabled'}></td><td>${esc(circuitName(i.circuit_id))}</td><td>${i.phase}</td><td>${fmtW(itemWatts(i))}</td><td>${fmtA(itemAmps(i))}</td><td><textarea class="form-control form-control-sm plan-remarks-input" onchange="updateRemarks(${i.id},this.value)" ${canEditProject ? '' : 'disabled'}>${esc(i.remarks||'')}</textarea></td><td class="text-end">${canEditProject ? `<button class="btn btn-sm btn-outline-danger" onclick="removeItem(${i.id})">Löschen</button>` : ''}</td></tr>`).join(''):'<tr><td colspan="9" class="text-center text-muted py-4">Noch keine Geräte im Plan.</td></tr>'; }
async function updateQuantity(id,v){ const i=plan.find(x=>Number(x.id)===Number(id)); await savePatch(i,{quantity:Math.max(1,Number(v||1))}); }
async function updateRemarks(id,v){ const i=plan.find(x=>Number(x.id)===Number(id)); await savePatch(i,{remarks:v}); }
async function removeItem(id){ if(!canEditProject) return; await AppUI.apiFetch(`${api.items}&id=${id}`,{method:'DELETE',credentials:'same-origin'}); await loadAll(); }
window.updateQuantity=updateQuantity; window.updateRemarks=updateRemarks; window.removeItem=removeItem;

function renderProjectMetrics(){
  const totalWatts = plan.reduce((sum,i)=>sum+itemWatts(i),0);
  const usedCircuitIds = new Set(plan.map(i=>Number(i.circuit_id)).filter(Boolean));

  if(els.metricWatts) els.metricWatts.textContent = fmtW(totalWatts);
  if(els.metricCircuits){
    const used = usedCircuitIds.size.toLocaleString('de-DE');
    const total = circuits.length.toLocaleString('de-DE');
    els.metricCircuits.textContent = circuits.length ? `${used} / ${total}` : '0';
  }
}
function renderProjectDevices(){
  if(!els.projectDeviceRows) return;
  els.projectDeviceRows.innerHTML = plan.length ? plan.map(i=>`<tr><td><strong>${esc(i.brand?i.brand+' · '+i.name:i.name)}</strong><div class="small-muted">${esc(i.remarks||'Keine Bemerkung')}</div></td><td>${esc(i.category||'-')}</td><td>${esc(circuitName(i.circuit_id))}</td><td><span class="badge text-bg-dark">${esc(i.phase)}</span></td><td>${i.quantity}</td><td>${fmtW(itemWatts(i))}<div class="small-muted">${fmtA(itemAmps(i))}</div></td><td>${canEditProject ? `<button class="btn btn-sm btn-outline-danger" onclick="removeItem(${i.id})"><i class="bi bi-trash3 me-1"></i>Entfernen</button>` : '<span class="text-muted small">Nur Lesen</span>'}</td></tr>`).join('') : '<tr><td colspan="7" class="text-center text-muted py-4">Noch keine Geräte im Projekt.</td></tr>';
}

function renderPrint(){
  els.printSummary.innerHTML = '';
  els.printPhaseTables.innerHTML = circuits.map(c => {
    const limit = Math.max(.01, Number(c.amp_limit || 16));
    return `<section class="circuit-visual mb-4"><h2 class="h4 mb-3">${esc(c.name)} <span class="small text-body-secondary">· ${fmtA(limit)} pro Phase</span></h2><div class="phase-visual-grid">${phases.map(phase => {
      const rows = plan.filter(i => Number(i.circuit_id) === Number(c.id) && i.phase === phase);
      const amps = rows.reduce((a,i)=>a+itemAmps(i),0), watts = rows.reduce((a,i)=>a+itemWatts(i),0), quantity = rows.reduce((a,i)=>a+Number(i.quantity),0);
      const state = amps > limit ? 'danger' : amps >= limit*.8 ? 'warning' : 'normal';
      return `<section class="phase-visual phase-visual-${state}"><header class="phase-visual-header"><div class="d-flex justify-content-between"><h3 class="h4 mb-0">${phase}</h3><span>${quantity} Geräte</span></div><strong class="phase-value">${fmtA(amps)}</strong><div>${fmtW(watts)} · ${Math.round(amps/limit*100)} %${state==='danger'?' · Überlast':''}</div><div class="progress mt-2"><div class="progress-bar bg-${state==='normal'?'primary':state}" style="width:${Math.min(100,amps/limit*100)}%"></div></div></header><div class="phase-visual-items">${rows.map(i=>`<article class="phase-visual-item"><strong>${i.quantity} × ${esc(i.brand?i.brand+' · '+i.name:i.name)}</strong><div class="small-muted">${esc(i.connector||'Anschluss unbekannt')} · ${fmtW(itemWatts(i))} · ${i.voltage_v} V</div>${i.remarks?`<div class="plan-remarks mt-2">${esc(i.remarks)}</div>`:''}</article>`).join('') || '<p>Keine Geräte</p>'}</div></section>`;
    }).join('')}</div></section>`;
  }).join('');
  els.printRows.innerHTML = plan.map(i => `<tr><td>${esc(i.name)}</td><td>${esc(i.brand || '')}</td><td>${i.quantity}</td><td>${esc(circuitName(i.circuit_id))}</td><td>${esc(i.phase)}</td><td>${esc(i.connector || '')}</td><td>${fmtW(itemWatts(i))}</td><td>${fmtA(itemAmps(i))}</td><td>${esc(i.remarks || '')}</td></tr>`).join('') || '<tr><td colspan="9">Keine Geräte im Projekt.</td></tr>';
}

function render(){ renderCircuitSelects(); renderDeviceSelect(); renderPhaseBoards(); renderRows(); renderProjectMetrics(); renderProjectDevices(); renderPrint(); }
let planLoaded = false;
async function loadAll(){
  const done = window.PortalUI?.busy(els.phaseBoards,{initial:!planLoaded,shape:'cards'});
  try {
  const [library, snapshot] = await Promise.all([getJson(api.devices), getJson(`${apiBase}/plan-state?project_id=${projectId}`)]);
  devices = library; circuits = snapshot.circuits; plan = snapshot.items;
  if(!activeCircuit && circuits[0]) activeCircuit=circuits[0].id;
  renderCategoryFilter(); render(); planLoaded=true;
  } finally { done?.(); }
}

function registerDragAndDrop(){ if(!canEditProject) return; document.querySelectorAll('.plan-card').forEach(card=>{ card.addEventListener('dragstart',e=>{e.dataTransfer.setData('text/plain',card.dataset.id); card.classList.add('dragging');}); card.addEventListener('dragend',()=>card.classList.remove('dragging')); }); document.querySelectorAll('.phase-items').forEach(zone=>{ zone.addEventListener('dragover',e=>{e.preventDefault(); zone.closest('.phase-dropzone').classList.add('drag-over');}); zone.addEventListener('dragleave',()=>zone.closest('.phase-dropzone').classList.remove('drag-over')); zone.addEventListener('drop',async e=>{ e.preventDefault(); zone.closest('.phase-dropzone').classList.remove('drag-over'); const id=e.dataTransfer.getData('text/plain'); const i=plan.find(x=>String(x.id)===id); if(i) await savePatch(i,{phase:zone.dataset.phase,circuit_id:activeCircuit}); }); }); }
els.loadForm.addEventListener('submit',async e=>{ e.preventDefault(); if(!canEditProject){ AppUI.warning('Archivierte oder schreibgeschützte Projekte können nicht bearbeitet werden.'); return; } const d=devices.find(x=>String(x.id)===els.deviceSelect.value); if(!d){ AppUI.warning('Bitte Gerät auswählen.'); return; } await sendJson(api.items,'POST',{device_id:d.id,circuit_id:els.circuitSelect.value,quantity:els.quantity.value,phase:els.phase.value,voltage_v:els.voltage.value,remarks:els.remarks.value}); els.loadForm.reset(); els.quantity.value=1; els.voltage.value=230; els.deviceSelect.value=''; await loadAll(); });
els.activeCircuitSelect.addEventListener('change',()=>{ activeCircuit=els.activeCircuitSelect.value; render(); }); els.circuitSelect.addEventListener('change',()=>{ activeCircuit=els.circuitSelect.value; render(); });
async function createCircuit(){
  if(!canEditProject){ AppUI.warning('Archivierte oder schreibgeschützte Projekte können nicht bearbeitet werden.'); return; }
  const name = els.newCircuitName.value.trim();
  if(!name){ els.newCircuitName.focus(); return; }
  els.addCircuit.disabled = true;
  try {
    const res = await sendJson(api.circuits, 'POST', {name});
    els.newCircuitName.value = '';
    activeCircuit = res.id || null;
    await loadAll();
  } catch(err) {
    AppUI.error('Stromkreis konnte nicht angelegt werden: ' + err.message);
  } finally {
    els.addCircuit.disabled = false;
  }
}
els.addCircuit.addEventListener('click', createCircuit);
els.newCircuitName.addEventListener('keydown', e=>{ if(e.key==='Enter'){ e.preventDefault(); createCircuit(); } });
els.deleteCircuit.addEventListener('click',async()=>{ if(!canEditProject){ AppUI.warning('Archivierte oder schreibgeschützte Projekte können nicht bearbeitet werden.'); return; } if(!(await AppUI.confirm('Stromkreis löschen? Zugeordnete Planpositionen werden entfernt.', {title:'Stromkreis löschen', confirmText:'Löschen'})))return; const r=await AppUI.apiFetch(`${api.circuits}&id=${activeCircuit}`,{method:'DELETE',credentials:'same-origin'}); const res=await r.json(); if(!r.ok){ AppUI.error(res.error); return; } activeCircuit=null; await loadAll(); });
els.deviceSearch.addEventListener('input',renderDeviceSelect); els.categoryFilter.addEventListener('change',renderDeviceSelect);
els.exportPdf.addEventListener('click',async()=>{ els.exportPdf.disabled = true; try { await loadAll(); renderPrint(); await AppPdfExport.download($('printArea')); } catch(error) { AppUI.error('PDF konnte nicht erstellt werden: ' + error.message); } finally { els.exportPdf.disabled = false; } });
els.exportCsv.addEventListener('click',()=>{ const rows=[['Gerät','Marke','Anzahl','Stromkreis','Phase','Watt','Ampere','Bemerkung'],...plan.map(i=>[i.name,i.brand,i.quantity,circuitName(i.circuit_id),i.phase,itemWatts(i),itemAmps(i).toFixed(2),i.remarks||''])]; const csv=rows.map(r=>r.map(v=>`"${String(v).replace(/"/g,'""')}"`).join(';')).join('\n'); const a=document.createElement('a'); a.href=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'})); a.download='stromplan.csv'; a.click(); });
els.autoDistribute.addEventListener('click',async()=>{ if(!canEditProject){ AppUI.warning('Archivierte oder schreibgeschützte Projekte können nicht bearbeitet werden.'); return; } const current=plan.filter(i=>Number(i.circuit_id)===Number(activeCircuit)); let totals={L1:0,L2:0,L3:0}; for(const i of current.sort((a,b)=>itemWatts(b)-itemWatts(a))){ const phase=phases.reduce((min,p)=>totals[p]<totals[min]?p:min,'L1'); totals[phase]+=itemAmps(i); await sendJson(`${api.items}&id=${i.id}`,'PATCH',{phase}); } await loadAll(); });
let autoPlanPreview = null;
let autoPlanBusy = false;
function showAutoPlanPreview(result) {
  const warning = result.overloaded
    ? '<div class="alert alert-danger">Es wurde keine Verteilung innerhalb der Stromgrenze gefunden. Bitte die Last auf weitere Stromkreise aufteilen. Dieser Vorschlag kann nicht übernommen werden.</div>' : '';
  const unknown = result.unknown ? `<div class="alert alert-warning">Bei ${result.unknown} Einzelgerät(en) ist kein Anschluss hinterlegt. Diese werden nur nach Last verteilt.</div>` : '';
  $('autoPlanTitle').textContent = `Automatisch planen · ${result.circuit.name}`;
  $('autoPlanPreview').innerHTML = warning + unknown + `<p>Grenze: ${fmtA(result.circuit.amp_limit)} pro Phase. Änderungen an Positionen setzen deren Aufbau-Häkchen zurück.</p>
    <div class="row g-3 mb-3">${result.summary.map(phase => `<div class="col-12 col-md-4"><section class="card p-3 h-100"><h3 class="h5">${phase.phase} · ${fmtA(phase.amps)}</h3><div>${phase.quantity} Einzelgeräte · ${fmtW(phase.watts)}</div><ul class="mb-0 mt-2">${Object.entries(phase.connectors).map(([name, count]) => `<li>${count} × ${esc(name)}</li>`).join('') || '<li>Keine Geräte</li>'}</ul></section></div>`).join('')}</div>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>Phase</th><th>Anzahl</th><th>Gerät</th><th>Anschluss</th></tr></thead><tbody>${result.rows.map(row => `<tr><td>${esc(row.phase)}</td><td>${row.quantity}</td><td>${esc(row.brand ? row.brand + ' · ' + row.name : row.name)}${row.remarks ? `<div class="small text-body-secondary">${esc(row.remarks)}</div>` : ''}</td><td>${esc(row.connector || 'Unbekannt')}</td></tr>`).join('')}</tbody></table></div>`;
}
els.autoPlan.addEventListener('click', async () => {
  if (!canEditProject || autoPlanBusy) return;
  if (!selectedCircuit()) { AppUI.warning('Bitte zuerst einen Stromkreis anlegen.'); return; }
  autoPlanBusy = true; autoPlanPreview = null;
  els.autoPlan.disabled = true;
  $('applyAutoPlan').disabled = true;
  $('autoPlanError').hidden = true;
  $('autoPlanTitle').textContent = 'Automatisch planen';
  $('autoPlanPreview').textContent = 'Vorschlag wird berechnet …';
  bootstrap.Modal.getOrCreateInstance($('autoPlanModal')).show();
  try {
    const result = await sendJson(`${apiBase}/auto-plan?project_id=${projectId}`, 'POST', {action: 'preview', circuit_id: selectedCircuit().id});
    autoPlanPreview = result;
    showAutoPlanPreview(result);
    $('applyAutoPlan').disabled = result.overloaded;
  } catch (error) {
    $('autoPlanPreview').textContent = '';
    $('autoPlanError').textContent = error.message;
    $('autoPlanError').hidden = false;
  } finally {
    autoPlanBusy = false;
    els.autoPlan.disabled = !canEditProject;
  }
});
$('applyAutoPlan').addEventListener('click', async () => {
  if (!canEditProject || autoPlanBusy || !autoPlanPreview || autoPlanPreview.overloaded) return;
  autoPlanBusy = true;
  $('applyAutoPlan').disabled = true;
  $('applyAutoPlan').textContent = 'Wird übernommen …';
  $('autoPlanError').hidden = true;
  try {
    await sendJson(`${apiBase}/auto-plan?project_id=${projectId}`, 'POST', {action: 'apply', circuit_id: autoPlanPreview.circuit.id, fingerprint: autoPlanPreview.fingerprint});
    bootstrap.Modal.getOrCreateInstance($('autoPlanModal')).hide();
    autoPlanPreview = null;
    try { await loadAll(); AppUI.success('Der Stromkreis wurde automatisch geplant.'); }
    catch (error) { AppUI.warning('Plan gespeichert. Bitte die Seite neu laden: ' + error.message); }
  } catch (error) {
    $('autoPlanError').textContent = error.message + ' Bitte den Dialog schließen und eine neue Vorschau erstellen.';
    $('autoPlanError').hidden = false;
  } finally {
    autoPlanBusy = false;
    $('applyAutoPlan').textContent = 'Plan übernehmen';
  }
});
els.clearPlan.addEventListener('click',async()=>{ if(!canEditProject){ AppUI.warning('Archivierte oder schreibgeschützte Projekte können nicht bearbeitet werden.'); return; } if(await AppUI.confirm('Gesamten Plan leeren?', {title:'Plan leeren', confirmText:'Leeren'})){ await AppUI.apiFetch(`${api.items}&all=1`,{method:'DELETE',credentials:'same-origin'}); await loadAll(); }});

function initProjectTabs(){
  const tabs = document.querySelectorAll('#projectTabs [data-bs-toggle="tab"]');
  if(!tabs.length || typeof bootstrap === 'undefined') return;
  const activateFromHash = () => {
    const hash = window.location.hash;
    if(!hash) return;
    const trigger = document.querySelector(`#projectTabs [data-bs-target="${hash}"]`);
    if(trigger) bootstrap.Tab.getOrCreateInstance(trigger).show();
  };
  tabs.forEach(tab => tab.addEventListener('shown.bs.tab', event => {
    const target = event.target.getAttribute('data-bs-target');
    if(target) history.replaceState(null, '', target);
  }));
  activateFromHash();
}
initProjectTabs();

loadAll();

if(!canEditProject){ (()=>{ ['loadForm','addCircuit','deleteCircuit','autoDistribute','autoPlan','clearPlan'].forEach(id=>{ const el=document.getElementById(id); if(el) el.disabled = true; }); document.querySelectorAll('#loadForm input,#loadForm select,#loadForm textarea,#loadForm button').forEach(el=>el.disabled=true); })(); }

Object.assign(window, {updateQuantity, updateRemarks, removeItem});

})();
