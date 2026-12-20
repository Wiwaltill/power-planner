<?php
require_once __DIR__.'/portal-updater/footer.php';
PortalSuiteUi\footer('Stromplaner','Wiwaltill/power-planner',($user['role']??'')==='admin'?app_url('updater'):null);
?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(app_asset_url('assets/js/ui.js')) ?>"></script>
<script src="<?= e(app_asset_url('assets/js/navigation.js')) ?>"></script>
<script src="<?= e(app_asset_url('assets/js/pdf-export.js')) ?>"></script>
<?php if (!empty($pageScript)): ?><script src="<?= e(app_asset_url($pageScript)) ?>"></script><?php endif; ?>
<?php if (!empty($renderShareQr)): ?>
<script src="<?= e(app_asset_url('assets/js/vendor/qrcode.js')) ?>"></script>
<script src="<?= e(app_asset_url('assets/js/share-qr.js')) ?>"></script>
<?php endif; ?>
</body>
</html>
