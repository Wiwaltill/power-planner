<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function portal_sso_config(): ?array
{
    static $config = null;
    static $loaded = false;
    if ($loaded) return $config;
    $loaded = true;

    if (!defined('PORTAL_SSO_CONFIG') || !is_string(PORTAL_SSO_CONFIG)
        || !is_file(PORTAL_SSO_CONFIG) || !is_readable(PORTAL_SSO_CONFIG)) {
        return null;
    }

    try {
        $settings = require PORTAL_SSO_CONFIG;
        if (!is_array($settings) || ($settings['app'] ?? null) !== 'stromplaner'
            || !is_string($settings['portal_path'] ?? null) || !str_starts_with($settings['portal_path'], '/')
            || !is_array($settings['accounts'] ?? null)) {
            return null;
        }
        $root = rtrim($settings['portal_path'], '/');
        if (!is_readable($root . '/src/local.php') || !is_readable($root . '/src/settings.php')
            || !is_readable($root . '/config.local.php') || !is_file($root . '/portal.sqlite')
            || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            return null;
        }
        $settings['portal_path'] = $root;
        return $config = $settings;
    } catch (Throwable $exception) {
        error_log('Stromplaner Portal-Konfiguration: ' . get_class($exception));
        return null;
    }
}

function portal_sso_requested(): bool
{
    return setting_get('portal_sso_enabled') === '1';
}

function portal_sso_available(): bool
{
    return request_uses_https() && portal_sso_config() !== null;
}

function portal_sso_enabled(): bool
{
    return request_uses_https() && portal_sso_requested() && portal_sso_config() !== null;
}

function portal_sso_database(array $config): PDO
{
    require_once $config['portal_path'] . '/src/local.php';
    return ProductionPortal\portalDb($config['portal_path']);
}

function portal_branding(): ?array
{
    if (!portal_sso_enabled()) return null;

    try {
        $config = portal_sso_config();
        $pdo = portal_sso_database($config);
        require_once $config['portal_path'] . '/src/settings.php';
        $hasDesignTable = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'portal_design'")->fetchColumn();
        $row = $hasDesignTable ? $pdo->query('SELECT design, logo_type FROM portal_design WHERE id = 1')->fetch(PDO::FETCH_ASSOC) : false;
        $savedDesign = $row ? json_decode($row['design'], true, flags: JSON_THROW_ON_ERROR) : [];
        $design = $savedDesign + ProductionPortal\defaultDesign();
        foreach (['primary_color', 'header_color'] as $key) {
            if (!is_string($design[$key]) || !preg_match('/\A#[0-9a-f]{6}\z/i', $design[$key])) {
                return null;
            }
        }
        return [
            'primary_color' => $design['primary_color'],
            'header_color' => $design['header_color'],
            'has_logo' => in_array($row['logo_type'] ?? null, ['image/png', 'image/jpeg', 'image/webp'], true),
            'primary_ink' => ProductionPortal\brandInk($design['primary_color']),
            'header_ink' => ProductionPortal\brandInk($design['header_color']),
        ];
    } catch (Throwable $exception) {
        error_log('Stromplaner Portal-Design: ' . get_class($exception));
        return null;
    }
}
