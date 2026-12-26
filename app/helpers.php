<?php
if (!defined('APP_VERSION')) { $manifest = json_decode((string)@file_get_contents(dirname(__DIR__).'/portal-version.json'),true); define('APP_VERSION', is_string($manifest['version'] ?? null) ? $manifest['version'] : '2.0.0'); }
function app_base_path(): string {
    $directory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    return $directory === '.' ? '' : rtrim($directory, '/');
}
function app_url(string $path = ''): string {
    return app_base_path() . '/' . ltrim($path, '/');
}
function app_full_url(string $path = ''): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . app_url($path);
}
function app_asset_url(string $path = ''): string {
    $url = app_url($path);
    $file = dirname(__DIR__) . '/public/' . ltrim($path, '/');
    if (is_file($file)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . filemtime($file);
    }
    return $url;
}

function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
function json_response($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function request_json(): array {
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}
// Keep listing and direct/API access on the same permission rules.
function project_access_sql(int $userId): array {
    $viewer = '(SELECT role FROM users WHERE id = ' . $userId . ' AND active = 1)';
    return [
        'scope' => "(p.user_id = $userId OR ps.user_id IS NOT NULL OR $viewer IN ('admin','user'))",
        'permission' => "CASE WHEN p.user_id = $userId OR $viewer = 'admin' THEN 'manage' WHEN ps.permission = 'manage' THEN 'manage' WHEN $viewer = 'user' THEN 'edit' ELSE ps.permission END",
        'admin' => "CASE WHEN $viewer = 'admin' THEN 1 ELSE 0 END",
    ];
}
function user_project(int $projectId, int $userId, bool $includeDeleted = false): ?array {
    $access = project_access_sql($userId);
    $deletedSql = $includeDeleted ? '' : ' AND p.deleted_at IS NULL';
    $stmt = db()->prepare("SELECT p.*, u.name AS owner_name, u.email AS owner_email,
        CASE WHEN p.user_id = ? THEN 1 ELSE 0 END AS is_owner,
        {$access['permission']} AS permission, {$access['admin']} AS is_admin
        FROM projects p JOIN users u ON u.id = p.user_id
        LEFT JOIN project_shares ps ON ps.project_id = p.id AND ps.user_id = ?
        WHERE p.id = ? $deletedSql AND {$access['scope']} LIMIT 1");
    $stmt->execute([$userId, $userId, $projectId]);
    return $stmt->fetch() ?: null;
}
function project_is_archived(array $project): bool {
    return !empty($project['archived_at']);
}
function project_can_edit(array $project): bool {
    if (project_is_archived($project)) return false;
    return (int)($project['is_owner'] ?? 0) === 1 || in_array(($project['permission'] ?? ''), ['edit','manage'], true);
}
function project_can_manage(array $project): bool {
    if (project_is_archived($project)) return false;
    return (int)($project['is_owner'] ?? 0) === 1 || ($project['permission'] ?? '') === 'manage';
}
function project_can_manage_archived(array $project): bool {
    return (int)($project['is_owner'] ?? 0) === 1 || ($project['permission'] ?? '') === 'manage';
}
function project_is_owner(array $project): bool {
    return (int)($project['is_admin'] ?? 0) === 1 || (int)($project['is_owner'] ?? 0) === 1 || ($project['permission'] ?? '') === 'owner';
}
function project_permission_label(?string $permission): string {
    if ($permission === 'owner') return 'Besitzer';
    if ($permission === 'manage') return 'Verwalten';
    if ($permission === 'edit') return 'Bearbeiten';
    return 'Ansehen';
}
function require_project_access(int $projectId, int $userId, string $level = 'view'): array {
    $project = user_project($projectId, $userId);
    if (!$project) json_response(['error' => 'Projekt nicht gefunden.'], 404);
    if ($level === 'edit' && !project_can_edit($project)) json_response(['error' => 'Nur Leserechte für dieses Projekt.'], 403);
    if ($level === 'manage' && !project_can_manage($project)) json_response(['error' => 'Keine Verwaltungsrechte für dieses Projekt.'], 403);
    return $project;
}
function user_owns_project(int $projectId, int $userId): bool {
    $stmt = db()->prepare('SELECT COUNT(*) FROM projects WHERE id = ? AND user_id = ?');
    $stmt->execute([$projectId, $userId]);
    return (int)$stmt->fetchColumn() > 0;
}
function setting_get(string $key, string $default = ''): string {
    try {
        ensure_schema();
        $stmt = db()->prepare('SELECT setting_value FROM app_settings WHERE setting_key = ? LIMIT 1');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : (string)$value;
    } catch (Throwable $e) {
        return $default;
    }
}
function setting_set(string $key, string $value): void {
    $stmt = db()->prepare('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)');
    $stmt->execute([$key, $value]);
}
function generate_share_token(): string {
    return bin2hex(random_bytes(24));
}
function public_project_by_token(string $token): ?array {
    if ($token === '') return null;
    ensure_schema();
    $stmt = db()->prepare('SELECT p.*, u.name AS owner_name, u.email AS owner_email FROM projects p JOIN users u ON u.id = p.user_id WHERE p.public_share_enabled = 1 AND p.public_share_token = ? AND (p.public_share_expires_at IS NULL OR p.public_share_expires_at >= NOW()) LIMIT 1');
    $stmt->execute([$token]);
    return $stmt->fetch() ?: null;
}
function public_project_requires_password(array $project): bool {
    return !empty($project['public_share_password_hash']);
}
function public_project_password_ok(array $project, string $password): bool {
    if (!public_project_requires_password($project)) return true;
    return password_verify($password, (string)$project['public_share_password_hash']);
}
function duplicate_project(int $projectId, int $userId): int {
    $project = user_project($projectId, $userId);
    if (!$project || !project_can_edit($project)) throw new RuntimeException('Projekt nicht gefunden oder keine Berechtigung.');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO projects (user_id, name, client, technician) VALUES (?, ?, ?, ?)');
        $stmt->execute([$userId, $project['name'] . ' (Kopie)', $project['client'] ?? '', $project['technician'] ?? '']);
        $newProjectId = (int)$pdo->lastInsertId();
        $map = [];
        $stmt = $pdo->prepare('SELECT * FROM circuits WHERE project_id = ? ORDER BY id');
        $stmt->execute([$projectId]);
        foreach ($stmt->fetchAll() as $c) {
            $ins = $pdo->prepare('INSERT INTO circuits (project_id, name, amp_limit) VALUES (?, ?, ?)');
            $ins->execute([$newProjectId, $c['name'], $c['amp_limit'] ?? 16]);
            $map[(int)$c['id']] = (int)$pdo->lastInsertId();
        }
        $stmt = $pdo->prepare('SELECT * FROM plan_items WHERE project_id = ? ORDER BY id');
        $stmt->execute([$projectId]);
        foreach ($stmt->fetchAll() as $i) {
            $cid = $map[(int)$i['circuit_id']] ?? null;
            if (!$cid) continue;
            $ins = $pdo->prepare('INSERT INTO plan_items (project_id, circuit_id, device_id, name, brand, category, connector, quantity, phase, power_w, voltage_v, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $ins->execute([$newProjectId, $cid, $i['device_id'] ?: null, $i['name'], $i['brand'], $i['category'], $i['connector'] ?? '', $i['quantity'], $i['phase'], $i['power_w'], $i['voltage_v'], $i['remarks']]);
        }
        $pdo->commit();
        return $newProjectId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}


function project_status_options(): array {
    return [
        'planning' => 'Planung',
        'approved' => 'Freigegeben',
        'setup' => 'Im Aufbau',
        'live' => 'In Betrieb',
        'completed' => 'Abgeschlossen',
    ];
}
function project_status_label(?string $status): string {
    $options = project_status_options();
    return $options[$status ?: 'planning'] ?? 'Planung';
}
function project_status_badge(?string $status): string {
    return [
        'planning' => 'secondary',
        'approved' => 'success',
        'setup' => 'warning',
        'live' => 'primary',
        'completed' => 'dark',
    ][$status ?: 'planning'] ?? 'secondary';
}
function project_tags(int $projectId): array {
    ensure_schema();
    $stmt = db()->prepare('SELECT t.id, t.name, t.color FROM project_tags t JOIN project_tag_map m ON m.tag_id = t.id WHERE m.project_id = ? ORDER BY t.name');
    $stmt->execute([$projectId]);
    return $stmt->fetchAll();
}
function project_tags_grouped(array $projectIds): array {
    if (!$projectIds) return [];
    ensure_schema();
    $placeholders = implode(',', array_fill(0, count($projectIds), '?'));
    $stmt = db()->prepare("SELECT m.project_id, t.id, t.name, t.color FROM project_tag_map m JOIN project_tags t ON t.id = m.tag_id WHERE m.project_id IN ($placeholders) ORDER BY t.name");
    $stmt->execute(array_values($projectIds));
    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $out[(int)$row['project_id']][] = $row;
    }
    return $out;
}
function set_project_tags(int $projectId, array $tagIds): void {
    ensure_schema();
    $pdo = db();
    $pdo->prepare('DELETE FROM project_tag_map WHERE project_id = ?')->execute([$projectId]);
    $stmt = $pdo->prepare('INSERT IGNORE INTO project_tag_map (project_id, tag_id) VALUES (?, ?)');
    foreach ($tagIds as $tagId) {
        $tagId = (int)$tagId;
        if ($tagId > 0) $stmt->execute([$projectId, $tagId]);
    }
}
function all_project_tags(): array {
    ensure_schema();
    $stmt = db()->query('SELECT id, name, color FROM project_tags ORDER BY name');
    return $stmt->fetchAll();
}
