<?php
header('X-Robots-Tag: noindex, nofollow');
require_once __DIR__ . '/../app/auth.php'; require_once __DIR__ . '/../app/helpers.php';
require_login(); $pageTitle = 'Geräte'; $activePage = 'devices'; $pageScript = 'assets/js/devices.js'; require __DIR__ . '/../app/header.php';
?>
<main class="container py-4 flex-grow-1">
  <div class="row g-4">
    <div class="col-lg-4"><div class="card p-4 sticky-lg-top planner-form-card"><h1 class="h3">Gerät verwalten</h1><form id="deviceForm" class="row g-3">
      <input type="hidden" id="deviceId">
      <div class="col-12"><label class="form-label">Name</label><input class="form-control" id="name" required></div>
      <div class="col-12" data-device-choice="brand">
        <label class="form-label" id="brandLabel">Marke</label>
        <input type="hidden" id="brand">
        <div class="dropdown">
          <button class="form-select text-start" id="brandToggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-labelledby="brandLabel brandValue"><span id="brandValue">Marke auswählen</span></button>
          <div class="dropdown-menu p-2 w-100" aria-labelledby="brandLabel">
            <input class="form-control mb-2" id="brandSearch" type="search" placeholder="Marke suchen oder neu anlegen …" aria-label="Marke suchen" maxlength="190" autocomplete="off">
            <div class="device-choice-options" id="brandOptions"></div>
            <button class="btn btn-outline-primary w-100 mt-2 text-wrap" id="brandCreate" type="button" hidden></button>
            <p class="small text-danger mt-2 mb-0" id="brandError" role="alert" hidden></p>
          </div>
        </div>
      </div>
      <div class="col-12" data-device-choice="category">
        <label class="form-label" id="categoryLabel">Kategorie</label>
        <input type="hidden" id="category">
        <div class="dropdown">
          <button class="form-select text-start" id="categoryToggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-labelledby="categoryLabel categoryValue"><span id="categoryValue">Kategorie auswählen</span></button>
          <div class="dropdown-menu p-2 w-100" aria-labelledby="categoryLabel">
            <input class="form-control mb-2" id="categorySearch" type="search" placeholder="Kategorie suchen oder neu anlegen …" aria-label="Kategorie suchen" maxlength="120" autocomplete="off">
            <div class="device-choice-options" id="categoryOptions"></div>
            <button class="btn btn-outline-primary w-100 mt-2 text-wrap" id="categoryCreate" type="button" hidden></button>
            <p class="small text-danger mt-2 mb-0" id="categoryError" role="alert" hidden></p>
          </div>
        </div>
      </div>
      <div class="col-md-6"><label class="form-label">Leistung W</label><input type="number" class="form-control" id="power" min="0" required></div>
      <div class="col-md-6"><label class="form-label">Spannung V</label><input type="number" class="form-control" id="voltage" value="230" min="1"></div>
      <div class="col-12" data-device-choice="connector">
        <label class="form-label" id="connectorLabel">Anschluss</label>
        <input type="hidden" id="connector">
        <div class="dropdown">
          <button class="form-select text-start" id="connectorToggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-labelledby="connectorLabel connectorValue"><span id="connectorValue">Anschluss auswählen</span></button>
          <div class="dropdown-menu p-2 w-100" aria-labelledby="connectorLabel">
            <input class="form-control mb-2" id="connectorSearch" type="search" placeholder="Anschluss suchen oder neu anlegen …" aria-label="Anschluss suchen" maxlength="120" autocomplete="off">
            <div class="device-choice-options" id="connectorOptions"></div>
            <button class="btn btn-outline-primary w-100 mt-2 text-wrap" id="connectorCreate" type="button" hidden></button>
            <p class="small text-danger mt-2 mb-0" id="connectorError" role="alert" hidden></p>
          </div>
        </div>
      </div>
      <div class="col-12"><label class="form-label">Notizen</label><textarea class="form-control" id="notes" rows="2"></textarea></div>
      <div class="col-12 d-flex gap-2"><button class="btn btn-primary flex-fill">Speichern</button><button class="btn btn-outline-secondary" id="resetForm" type="button">Neu</button></div>
    </form><hr><div class="d-flex gap-2"><button class="btn btn-outline-secondary btn-sm flex-fill" id="exportDevices" type="button">JSON Export</button><a class="btn btn-outline-secondary btn-sm flex-fill" href="<?= e(app_url('api/devices?csv_export=1')) ?>">CSV Export</a><button class="btn btn-outline-success btn-sm flex-fill" id="importDevices" type="button">JSON Import</button><button class="btn btn-outline-success btn-sm flex-fill" id="importDevicesCsv" type="button">CSV Import</button><a class="btn btn-outline-info btn-sm flex-fill" href="<?= e(app_url('api/devices?csv_template=1')) ?>">CSV Vorlage</a><input class="d-none" id="importDevicesFile" type="file" accept=".json,application/json"><input class="d-none" id="importDevicesCsvFile" type="file" accept=".csv,text/csv"></div></div></div>
    <div class="col-lg-8"><div class="card p-4"><h2 class="h4 mb-3">Meine Geräte</h2><div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Gerät</th><th>Marke</th><th>Leistung</th><th>Strom</th><th>Anschluss</th><th></th></tr></thead><tbody id="deviceRows"></tbody></table></div></div></div>
  </div>
</main>
<?php require __DIR__ . '/../app/footer.php'; ?>
