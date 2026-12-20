<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/branding.php';
require_once __DIR__ . '/portal-sso.php';
require_once __DIR__ . '/profile-avatar.php';
$pageTitle = $pageTitle ?? APP_NAME;
$activePage = $activePage ?? '';
$user = current_user();
$brand = corporate_design();
$headerPortal = portal_sso_config();
$portalBrand = portal_sso_branding($headerPortal);
$showPortalServices = $user && portal_sso_enabled($headerPortal);
$portalLinks = $showPortalServices ? portal_sso_service_links($headerPortal) : [];
$portalServicesStatus = $showPortalServices ? portal_services_status($headerPortal) : null;
$autoRenewServices = $showPortalServices && portal_services_should_refresh($headerPortal, $user, $_SERVER['REQUEST_METHOD'] ?? 'GET');
if ($autoRenewServices) {
    $_SESSION['portal_services_return_to'] = portal_services_return_url($_SERVER['REQUEST_URI'] ?? '/projects');
    // Limit automatic attempts when the portal is unavailable or refuses access.
    $_SESSION['portal_services_auto_after'] = time() + 600;
}
$portalDesignMode = portal_sso_uses_branding($headerPortal);
$brandOverrides = $portalDesignMode ? portal_brand_overrides() : null;
$headerBrand = $portalBrand + $brand;
if ($brandOverrides && $brandOverrides['colors'] !== 'portal') {
    foreach (['primary_color', 'header_color'] as $colorKey) {
        $headerBrand[$colorKey] = $brandOverrides['colors'] === 'local' ? $brand[$colorKey] : '#0d6efd';
    }
}
$primaryRgb = implode(',', array_map('hexdec', str_split(substr($headerBrand['primary_color'], 1), 2)));
$mainLinks = ['projects' => ['folder2-open', 'Projekte'], 'archive' => ['archive', 'Archiv'], 'devices' => ['lightning-charge', 'Geräte'], 'trash' => ['trash3', 'Papierkorb']];
if (($user['role'] ?? '') === 'admin') $mainLinks['users'] = ['person-gear', 'Team'];
function nav_active(string $page, string $active): string { return $page === $active ? ' active' : ''; }
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
if ($basePath === '') { $basePath = ''; }
function app_url(string $path = ''): string {
    global $basePath;
    return ($basePath === '' ? '' : $basePath) . '/' . ltrim($path, '/');
}
function app_full_url(string $path = ''): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . app_url($path);
}
function app_asset_url(string $path = ''): string {
    $url = app_url($path);
    $file = dirname(__DIR__) . '/' . ltrim($path, '/');
    if (is_file($file)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . filemtime($file);
    }
    return $url;
}
$stromplanerLogoUrl = app_asset_url('assets/stromplaner.svg');
$portalLogoUrl = $portalBrand['logo_url'] ?? '';
$companyLogoUrl = !$brandOverrides || $brandOverrides['logo_source'] === 'stromplaner'
    ? $stromplanerLogoUrl : $portalLogoUrl;
$currentAvatarUrl = $user ? profile_avatar_url($user, $headerPortal) : '';
$documentTitle = ($pageTitle !== APP_NAME ? $pageTitle . ' · ' : '') . corporate_title($headerBrand);
?>
<!doctype html>
<html lang="de" data-theme-default="<?= e($portalBrand['theme'] ?? 'system') ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($documentTitle) ?></title><link rel="icon" type="image/png" sizes="32x32" href="<?= e(app_asset_url('assets/stromplaner-tab.png')) ?>">
  <script src="<?= e(app_asset_url('assets/js/theme.js')) ?>"></script>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="<?= e(app_asset_url('assets/css/style.css')) ?>" rel="stylesheet">
  <script>window.APP_BASE_PATH = <?= json_encode($basePath, JSON_UNESCAPED_SLASHES) ?>;</script>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <style data-brand-style>
    :root {
      --brand-primary: <?= e($headerBrand['primary_color']) ?>;
      --brand-primary-rgb: <?= e($primaryRgb) ?>;
      --brand-primary-ink: <?= brand_ink($headerBrand['primary_color']) ?>;
      --brand-header: <?= e($headerBrand['header_color']) ?>;
      --brand-header-ink: <?= brand_ink($headerBrand['header_color']) ?>;
    }
  </style>
</head>
<body class="d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-xl sticky-top shadow-sm app-navbar" aria-label="Hauptnavigation">
  <div class="container">
    <a class="navbar-brand" href="<?= e(app_url($user ? 'projects' : 'login')) ?>">
      <?php if ($companyLogoUrl): ?><img class="header-logo" src="<?= e($companyLogoUrl) ?>" alt="" referrerpolicy="no-referrer"><?php endif; ?>
      <span class="corporate-name"><?= e(corporate_title($headerBrand)) ?></span>
    </a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#app-navigation" aria-controls="app-navigation" aria-expanded="false" aria-label="Navigation öffnen"><i class="bi bi-list" aria-hidden="true"></i></button>
    <div class="collapse navbar-collapse" id="app-navigation">
      <?php if ($user): ?>
        <div class="navbar-nav ms-xl-3">
          <?php foreach ($mainLinks as $navPage => [$navIcon, $navLabel]): ?>
            <a class="nav-link<?= nav_active($navPage, $activePage) ?>" href="<?= e(app_url($navPage)) ?>"<?= $navPage === $activePage ? ' aria-current="page"' : '' ?>><i class="bi bi-<?= e($navIcon) ?>" aria-hidden="true"></i><span><?= e($navLabel) ?></span></a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="navbar-nav ms-auto align-items-xl-center">
        <?php if (($user['role'] ?? '') === 'admin'): ?>
          <a class="nav-link<?= nav_active('settings', $activePage) ?>" href="<?= e(app_url('settings')) ?>"<?= $activePage === 'settings' ? ' aria-current="page"' : '' ?>><i class="bi bi-gear" aria-hidden="true"></i><span>System</span></a>
        <?php endif; ?>
        <?php if ($showPortalServices): ?>
          <div class="nav-item dropdown">
            <button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
              <i class="bi bi-grid-3x3-gap-fill" aria-hidden="true"></i><span>Dienste</span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-label="Dienste">
              <li><a class="dropdown-item d-flex gap-2" href="<?= e($headerPortal['portal_url']) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-house-door" aria-hidden="true"></i><span>Produktionsportal<span class="visually-hidden"> (öffnet in einem neuen Tab)</span></span></a></li>
              <?php if ($portalServicesStatus['message'] ?? ''): ?>
                <li><span class="dropdown-item-text small text-body-secondary" role="status"><?= e($portalServicesStatus['message']) ?></span></li>
                <?php if ($portalServicesStatus['state'] !== 'ok'): ?><li><a class="dropdown-item" href="<?= e(app_url('portal-login?refresh_services=1')) ?>">Dienste-Zugang erneuern</a></li><?php endif; ?>
              <?php endif; ?>
              <?php if ($portalLinks): ?><li><hr class="dropdown-divider"></li><?php endif; ?>
              <?php foreach ($portalLinks as $link): ?>
                <?php $icon = portal_service_icon($link['icon']); ?>
                <li><a class="dropdown-item d-flex gap-2" href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer"><i class="bi bi-<?= e($icon) ?>" aria-hidden="true"></i><span dir="auto"><?= e($link['name']) ?><span class="visually-hidden"> (öffnet in einem neuen Tab)</span></span></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endif; ?>
        <div class="nav-item dropdown">
          <button type="button" class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Darstellung wählen" title="Darstellung wählen"><i class="bi bi-circle-half" data-theme-current-icon aria-hidden="true"></i></button>
          <div class="dropdown-menu dropdown-menu-end">
            <?php foreach (['system' => ['circle-half', 'System'], 'light' => ['sun', 'Hell'], 'dark' => ['moon-stars', 'Dunkel']] as $mode => [$navIcon, $navLabel]): ?>
              <button type="button" class="dropdown-item" data-theme="<?= e($mode) ?>"><i class="bi bi-<?= e($navIcon) ?>" aria-hidden="true"></i> <?= e($navLabel) ?></button>
            <?php endforeach; ?>
          </div>
        </div>
        <?php if ($user): ?>
          <a class="nav-link<?= nav_active('profile', $activePage) ?>" href="<?= e(app_url('profile')) ?>" title="<?= e($user['name']) ?>"<?= $activePage === 'profile' ? ' aria-current="page"' : '' ?>><?php render_profile_avatar($user, $currentAvatarUrl); ?><span>Profil</span></a>
          <form method="post" class="d-flex" action="<?= e(app_url('logout')) ?>"><?= csrf_field() ?><button type="submit" class="nav-link" aria-label="Abmelden" title="Abmelden"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></button></form>
        <?php else: ?>
          <a class="nav-link<?= nav_active('login', $activePage) ?>" href="<?= e(app_url('login')) ?>"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i><span>Login</span></a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</nav>

<?php if ($autoRenewServices): ?>
<script>window.location.replace(<?= json_encode(app_url('portal-login?refresh_services=1'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>);</script>
<?php endif; ?>
