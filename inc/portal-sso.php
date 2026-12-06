<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function portal_sso_config(): ?array
{
    static $config = null;
    static $loaded = false;
    if ($loaded) return $config;
    $loaded = true;

    $saved = setting_get('portal_sso_connection');
    if ($saved !== '') {
        $settings = json_decode($saved, true);
        return $config = is_array($settings) && !empty($settings['portal_url']) && !empty($settings['portal_path'])
            && in_array('sqlite', PDO::getAvailableDrivers(), true) ? $settings : null;
    }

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
    if (!isset($config['portal_url'])) {
        require_once $config['portal_path'] . '/src/local.php';
        return ProductionPortal\portalDb($config['portal_path']);
    }

    $path = $config['portal_path'] . '/portal.sqlite';
    if (realpath($path) !== $path || !is_file($path)) {
        throw new RuntimeException('Die Portal-Datenbank ist nicht erreichbar.');
    }
    return new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
        PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READWRITE,
    ]);
}

function portal_branding(): ?array
{
    if (!portal_sso_enabled()) return null;

    try {
        $config = portal_sso_config();
        $pdo = portal_sso_database($config);
        $hasDesignTable = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'portal_design'")->fetchColumn();
        $row = $hasDesignTable ? $pdo->query('SELECT design, logo_type FROM portal_design WHERE id = 1')->fetch(PDO::FETCH_ASSOC) : false;
        $savedDesign = $row ? json_decode($row['design'], true, flags: JSON_THROW_ON_ERROR) : [];
        $design = $savedDesign + ['primary_color' => '#0d6efd', 'header_color' => '#0d6efd'];
        foreach (['primary_color', 'header_color'] as $key) {
            if (!is_string($design[$key]) || !preg_match('/\A#[0-9a-f]{6}\z/i', $design[$key])) {
                return null;
            }
        }
        return [
            'primary_color' => $design['primary_color'],
            'header_color' => $design['header_color'],
            'has_logo' => in_array($row['logo_type'] ?? null, ['image/png', 'image/jpeg', 'image/webp'], true),
            'primary_ink' => portal_brand_ink($design['primary_color']),
            'header_ink' => portal_brand_ink($design['header_color']),
        ];
    } catch (Throwable $exception) {
        error_log('Stromplaner Portal-Design: ' . get_class($exception));
        return null;
    }
}

function portal_brand_ink(string $color): string
{
    [$r, $g, $b] = array_map(static function (string $hex): float {
        $channel = hexdec($hex) / 255;
        return $channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
    }, str_split(substr($color, 1), 2));
    return 1.05 / (0.2126 * $r + 0.7152 * $g + 0.0722 * $b + 0.05) >= 4.5 ? '#ffffff' : '#111111';
}
