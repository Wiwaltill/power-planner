<?php
declare(strict_types=1);

function save_portal_sso_settings(?array $current, array $input): void
{
    $portal = trim((string)($input['portal_url'] ?? ''));
    $client = trim((string)($input['client_id'] ?? ''));
    $key = trim((string)($input['portal_key'] ?? ''));
    $enabled = isset($input['portal_enabled']);
    $samePortal = ($current['portal_url'] ?? null) === $portal && ($current['client_id'] ?? null) === $client;

    if ($samePortal && $key === '') $key = $current['key'];
    if (!portal_sso_token($client) || !portal_sso_token($key)) {
        throw new DomainException('Bitte Dienst-ID und Kopplungsschlüssel aus dem Portal eintragen.');
    }

    $localUsers = db()->query('SELECT id, email FROM users WHERE active = 1')->fetchAll();
    $accounts = [];
    foreach ($localUsers as $localUser) {
        $id = (int)$localUser['id'];
        $subject = trim((string)($input['portal_subject'][$id] ?? ''));
        if ($subject === '') continue;
        if (!preg_match('/\A[a-z0-9._:-]{1,128}\z/i', $subject) || isset($accounts[$subject])) {
            throw new DomainException('Jede Portal-Konto-ID darf genau einem aktiven lokalen Konto zugeordnet werden.');
        }
        $accounts[$subject] = ['id' => $id, 'email' => $localUser['email']];
    }
    if ($current && !$samePortal && $accounts) {
        throw new DomainException('Bitte bei einem Wechsel der Portalverbindung zuerst die bisherigen Konto-IDs leeren und anschließend neu zuordnen.');
    }
    if ($enabled && !$accounts) {
        throw new DomainException('Bitte vor dem Aktivieren mindestens ein Konto zuordnen.');
    }

    $config = [
        'portal_url' => $portal,
        'client_id' => $client,
        'key' => $key,
        'enabled' => $enabled,
        'use_branding' => isset($input['portal_branding']),
        'accounts' => $accounts,
    ];

    $branding = $current['branding'] ?? [];
    $checkedAt = $current['checked_at'] ?? 0;
    $confirmedAt = $current['confirmed_at'] ?? 0;
    if ($enabled || !$samePortal || $key !== ($current['key'] ?? null)) {
        if (!request_uses_https()) throw new DomainException('Die Kopplung muss über HTTPS eingerichtet werden.');
        $branding = portal_sso_connection_branding($config, portal_sso_callback_url());
        $checkedAt = $confirmedAt = time();
    }

    $stmt = db()->prepare('INSERT INTO portal_connection (id, config_json, branding_json, checked_at, confirmed_at)
        VALUES (1, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE config_json = VALUES(config_json),
            branding_json = VALUES(branding_json), checked_at = VALUES(checked_at), confirmed_at = VALUES(confirmed_at)');
    $stmt->execute([json_encode($config, JSON_THROW_ON_ERROR), json_encode($branding, JSON_THROW_ON_ERROR), $checkedAt, $confirmedAt]);
}
