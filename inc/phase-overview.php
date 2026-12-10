<?php
/** Read-only phase cards shared by public view and its print layout. */
function render_phase_overview(array $circuits, array $items): void {
    foreach ($circuits as $circuit) {
        $limit = max(.01, (float)($circuit['amp_limit'] ?? 16));
        ?>
        <section class="circuit-visual mb-4">
          <h2 class="h4 mb-3"><?= e($circuit['name']) ?> <span class="small text-body-secondary">· <?= e(number_format($limit, 2, ',', '.')) ?> A pro Phase</span></h2>
          <div class="phase-visual-grid">
          <?php foreach (['L1', 'L2', 'L3'] as $phase):
              $rows = array_filter($items, fn($item) => (int)$item['circuit_id'] === (int)$circuit['id'] && $item['phase'] === $phase);
              $watts = 0; $amps = 0; $quantity = 0;
              foreach ($rows as $item) { $w = (float)$item['power_w'] * (int)$item['quantity']; $watts += $w; $amps += $w / max(1, (int)$item['voltage_v']); $quantity += (int)$item['quantity']; }
              $state = $amps > $limit ? 'danger' : ($amps >= $limit * .8 ? 'warning' : 'normal'); ?>
            <section class="phase-visual phase-visual-<?= $state ?>">
              <header class="phase-visual-header"><div class="d-flex justify-content-between align-items-center"><h3 class="h4 mb-0"><?= e($phase) ?></h3><span><?= $quantity ?> Geräte</span></div>
                <strong class="phase-value"><?= e(number_format($amps, 2, ',', '.')) ?> A</strong>
                <div><?= e(number_format($watts, 0, ',', '.')) ?> W · <?= e(number_format($amps / $limit * 100, 0, ',', '.')) ?> %<?= $state === 'danger' ? ' · Überlast' : '' ?></div>
                <div class="progress mt-2" role="progressbar" aria-label="<?= e($phase) ?> Auslastung" aria-valuenow="<?= min(100, round($amps / $limit * 100)) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar bg-<?= $state === 'normal' ? 'primary' : $state ?>" style="width:<?= min(100, $amps / $limit * 100) ?>%"></div></div>
              </header>
              <div class="phase-visual-items">
              <?php foreach ($rows as $item): ?>
                <article class="phase-visual-item"><strong><?= (int)$item['quantity'] ?> × <?= e($item['brand'] ? $item['brand'] . ' · ' . $item['name'] : $item['name']) ?></strong>
                  <div class="small-muted"><?= e($item['connector'] ?? '') ?: 'Anschluss unbekannt' ?> · <?= e(number_format((float)$item['power_w'] * (int)$item['quantity'], 0, ',', '.')) ?> W · <?= (int)$item['voltage_v'] ?> V</div>
                  <?php if (!empty($item['remarks'])): ?><div class="plan-remarks mt-2"><?= nl2br(e($item['remarks'])) ?></div><?php endif; ?>
                </article>
              <?php endforeach; ?>
              <?php if (!$rows): ?><p class="text-body-secondary mb-0">Keine Geräte</p><?php endif; ?>
              </div>
            </section>
          <?php endforeach; ?>
          </div>
        </section>
        <?php
    }
    if (!$circuits) echo '<p class="text-body-secondary">Keine Stromkreise vorhanden.</p>';
}

function render_print_device_list(array $circuits, array $items): void {
    $names = array_column($circuits, 'name', 'id');
    ?>
    <h2 class="print-section-title print-device-list-title">Geräteliste</h2>
    <table class="print-table"><thead><tr><th>Gerät</th><th>Marke</th><th>Anzahl</th><th>Stromkreis</th><th>Phase</th><th>Anschluss</th><th>Leistung</th><th>Strom</th><th>Bemerkung</th></tr></thead><tbody>
    <?php foreach ($items as $item): $watts = (float)$item['power_w'] * (int)$item['quantity']; ?>
      <tr><td><?= e($item['name']) ?></td><td><?= e($item['brand']) ?></td><td><?= (int)$item['quantity'] ?></td><td><?= e($names[$item['circuit_id']] ?? '') ?></td><td><?= e($item['phase']) ?></td><td><?= e($item['connector'] ?? '') ?></td><td><?= e(number_format($watts, 0, ',', '.')) ?> W</td><td><?= e(number_format($watts / max(1, (int)$item['voltage_v']), 2, ',', '.')) ?> A</td><td><?= e($item['remarks'] ?? '') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$items): ?><tr><td colspan="9">Keine Geräte im Projekt.</td></tr><?php endif; ?>
    </tbody></table>
    <?php
}
