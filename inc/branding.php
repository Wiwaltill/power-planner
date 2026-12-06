<?php
function brand_color(string $value): bool {
    return preg_match('/\A#[a-f0-9]{6}\z/i', $value) === 1;
}

function brand_ink(string $color): string {
    $channels = array_map(static function (string $hex): float {
        $value = hexdec($hex) / 255;
        return $value <= .04045 ? $value / 12.92 : (($value + .055) / 1.055) ** 2.4;
    }, str_split(substr($color, 1), 2));
    return 1.05 / (.2126 * $channels[0] + .7152 * $channels[1] + .0722 * $channels[2] + .05) >= 4.5
        ? '#ffffff' : '#111111';
}

function corporate_design(): array {
    $brand = ['company_name' => setting_get('brand_company_name'), 'logo_path' => setting_get('company_logo')];
    foreach (['primary_color', 'header_color'] as $key) {
        $color = setting_get('brand_' . $key);
        $brand[$key] = brand_color($color) ? $color : '#0d6efd';
    }
    return $brand;
}

function corporate_title(array $brand): string {
    return ($brand['company_name'] !== '' ? $brand['company_name'] . ' · ' : '') . APP_NAME;
}

function portal_brand_overrides(): array {
    $colors = setting_get('brand_portal_colors', 'portal');
    return [
        'logo_source' => setting_get('brand_portal_own_logo') === '1' ? 'stromplaner' : 'portal',
        'colors' => in_array($colors, ['portal', 'off', 'local'], true) ? $colors : 'portal',
    ];
}

function save_corporate_design(array $input, array $upload, bool $portalMode): void {
    $values = [];
    if ($portalMode) {
        $colors = $input['portal_colors'] ?? null;
        if (!in_array($colors, ['portal', 'off', 'local'], true)) {
            throw new InvalidArgumentException('Bitte eine Option für die Farben auswählen.');
        }
        $logoSource = $input['portal_logo_source'] ?? null;
        if (!in_array($logoSource, ['portal', 'stromplaner'], true)) {
            throw new InvalidArgumentException('Bitte eine Logoquelle auswählen.');
        }
        $values['brand_portal_colors'] = $colors;
        $values['brand_portal_own_logo'] = $logoSource === 'stromplaner' ? '1' : '0';
    } else {
        $colors = 'local';
        $logoSource = 'stromplaner';
        $name = trim((string)($input['company_name'] ?? ''));
        if (!preg_match('/\A[^\x00-\x1f\x7f]{0,120}\z/u', $name)) {
            throw new InvalidArgumentException('Bitte einen Firmennamen mit maximal 120 Zeichen eingeben.');
        }
        $values['brand_company_name'] = $name;
    }

    if ($colors === 'local') {
        foreach (['primary_color', 'header_color'] as $key) {
            $color = strtolower((string)($input[$key] ?? ''));
            if (!brand_color($color)) throw new InvalidArgumentException('Bitte gültige Hex-Farbcodes eingeben.');
            $values['brand_' . $key] = $color;
        }
    }

    $newLogo = '';
    if ($logoSource === 'stromplaner') {
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) $newLogo = upload_company_logo($upload);
        if ($newLogo !== '' || isset($input['remove_logo'])) $values['company_logo'] = $newLogo;
    }

    $pdo = db();
    try {
        $pdo->beginTransaction();
        $oldLogo = '';
        if (isset($values['company_logo'])) {
            $oldLogo = (string)$pdo->query("SELECT setting_value FROM app_settings WHERE setting_key = 'company_logo' FOR UPDATE")->fetchColumn();
        }
        foreach ($values as $key => $value) setting_set($key, $value);
        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($newLogo !== '') @unlink(dirname(__DIR__) . '/' . $newLogo);
        throw $exception;
    }
    if (isset($values['company_logo']) && $oldLogo !== $newLogo
        && preg_match('~\Auploads/company-logo(?:-[a-f0-9]{32})?\.(?:png|jpg|gif|webp)\z~', $oldLogo)) {
        @unlink(dirname(__DIR__) . '/' . $oldLogo);
    }
}
