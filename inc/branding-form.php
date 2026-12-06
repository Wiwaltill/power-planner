<div class="card shadow-sm" id="settings-brand">
  <div class="card-body">
    <h2 class="h5">Corporate Design</h2>
    <?php if (!$portalDesignMode): ?>
      <p class="small text-body-secondary">Firmenname, Logo und Farben für den Stromplaner. Das Logo erscheint auch im PDF-Druck.</p>
    <?php endif; ?>
    <form method="post" enctype="multipart/form-data" data-brand-form data-app-name="<?= e(APP_NAME) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_corporate_design">
      <?php if ($portalDesignMode): ?>
        <label class="form-label d-block mb-3">Logo
          <select class="form-select" name="portal_logo_source">
            <option value="portal" <?= $brandOverrides['logo_source'] === 'portal' ? 'selected' : '' ?>>Portal-Logo</option>
            <option value="stromplaner" <?= $brandOverrides['logo_source'] === 'stromplaner' ? 'selected' : '' ?>>Stromplaner-Logo</option>
          </select>
        </label>
        <div class="mb-3" data-logo-preview-panel data-portal-logo="<?= e($portalLogoUrl) ?>" data-stromplaner-logo="<?= e($stromplanerLogoUrl) ?>">
          <img class="brand-setting-logo" data-logo-source-preview alt="Vorschau des ausgewählten Logos" referrerpolicy="no-referrer" <?php if ($companyLogoUrl): ?>src="<?= e($companyLogoUrl) ?>"<?php else: ?>hidden<?php endif; ?>>
          <small class="form-text" data-logo-source-empty <?= $companyLogoUrl ? 'hidden' : '' ?>>Für diese Auswahl ist kein Logo hinterlegt.</small>
        </div>
        <label class="form-label d-block mb-3">Farben
          <select class="form-select" name="portal_colors">
            <?php foreach (['portal' => 'An · Portalfarben verwenden', 'off' => 'Aus · Standardfarben verwenden', 'local' => 'Eigene Farben'] as $mode => $label): ?>
              <option value="<?= e($mode) ?>" <?= $brandOverrides['colors'] === $mode ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      <?php else: ?>
      <label class="form-label d-block mb-3">Firmenname
        <input class="form-control" name="company_name" maxlength="120" value="<?= e($brand['company_name']) ?>" placeholder="Musterfirma">
      </label>
      <?php endif; ?>
      <fieldset data-brand-logo-fields class="mb-3">
      <label class="form-label d-block"><?= $portalDesignMode ? 'Stromplaner-Logo hochladen' : 'Firmenlogo' ?>
        <input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp">
        <small class="text-body-secondary">PNG, JPG oder WebP · maximal 5 MB · transparentes PNG empfohlen</small>
      </label>
      <div data-brand-saved-logo>
        <?php if ($stromplanerLogoUrl): ?>
          <?php if (!$portalDesignMode): ?><img src="<?= e($stromplanerLogoUrl) ?>" alt="Firmenlogo" class="brand-setting-logo"><?php endif; ?>
          <label class="form-check mt-2"><input class="form-check-input" type="checkbox" name="remove_logo" value="1"> Logo entfernen</label>
        <?php endif; ?>
      </div>
      </fieldset>
      <fieldset data-brand-color-fields>
      <div class="row g-3 mt-1 mb-3">
        <?php foreach (['primary_color' => 'Hauptfarbe (Buttons und Akzente)', 'header_color' => 'Headerfarbe'] as $brandKey => $brandLabel): ?>
          <div class="col-md-6" data-brand-color>
            <label class="form-label" for="brand-<?= e($brandKey) ?>"><?= e($brandLabel) ?></label>
            <div class="d-flex align-items-start gap-2">
              <details class="brand-picker flex-grow-1">
                <summary class="form-control">
                  <span class="brand-color-chip" data-color-chip style="background:<?= e($brand[$brandKey]) ?>"></span>
                  <span data-color-label><?= e(strtoupper($brand[$brandKey])) ?></span>
                  <i class="bi bi-chevron-down ms-auto" aria-hidden="true"></i>
                </summary>
                <div class="brand-picker-panel">
                  <label class="form-label d-block">Hex-Farbcode
                    <input class="form-control" id="brand-<?= e($brandKey) ?>" name="<?= e($brandKey) ?>" value="<?= e(strtoupper($brand[$brandKey])) ?>" pattern="#[0-9A-Fa-f]{6}" maxlength="7" required spellcheck="false" autocomplete="off" data-color-hex>
                  </label>
                  <?php foreach (['h' => ['Farbton', 360], 's' => ['Sättigung', 100], 'l' => ['Helligkeit', 100]] as $channel => [$channelLabel, $maximum]): ?>
                    <label class="form-label small d-block mb-2"><?= e($channelLabel) ?>
                      <input type="range" min="0" max="<?= $maximum ?>" step="1" data-color-channel="<?= e($channel) ?>">
                    </label>
                  <?php endforeach; ?>
                  <div class="brand-color-swatches mt-3" aria-label="Farbvorschläge">
                    <?php foreach (['#0D6EFD', '#203A43', '#198754', '#6F42C1', '#DC3545', '#FD7E14', '#FFC107', '#111111', '#FFFFFF'] as $swatch): ?>
                      <button type="button" style="background:<?= e($swatch) ?>" data-color-swatch="<?= e($swatch) ?>" aria-label="Farbe <?= e($swatch) ?>" title="<?= e($swatch) ?>"></button>
                    <?php endforeach; ?>
                  </div>
                </div>
              </details>
              <button class="btn btn-outline-secondary" type="button" data-color-reset aria-label="<?= e($brandLabel) ?> auf #0D6EFD zurücksetzen"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Zurücksetzen</button>
            </div>
            <div class="small mt-2" data-color-contrast role="status" aria-live="polite"></div>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="small text-body-secondary">Schrift auf Buttons und Header wird automatisch hell oder dunkel gewählt.</p>
      </fieldset>
      <?php if (!$portalDesignMode): ?>
      <div class="rounded p-3 mb-3" data-brand-preview style="background:<?= e($brand['header_color']) ?>;color:<?= brand_ink($brand['header_color']) ?>">
        <div class="d-flex align-items-center gap-2">
          <img class="brand-preview-logo" data-brand-preview-logo alt="" <?php if ($brand['logo_path']): ?>src="<?= e(app_asset_url($brand['logo_path'])) ?>"<?php else: ?>hidden<?php endif; ?>>
          <strong data-brand-preview-title><?= e(corporate_title($brand)) ?></strong>
        </div>
        <span class="d-block small">Header-Vorschau</span>
      </div>
      <?php endif; ?>
      <button class="btn btn-primary" type="submit">Design speichern</button>
    </form>
  </div>
</div>
