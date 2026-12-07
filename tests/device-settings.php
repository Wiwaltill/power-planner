<?php
/** Run with PHP 8.2+ and pdo_sqlite: php tests/device-settings.php */
declare(strict_types=1);
require_once __DIR__ . '/../inc/device-settings.php';
function check(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS $message\n";
}
function invalid(callable $action, string $message): void {
    try { $action(); } catch (InvalidArgumentException $exception) { check(true, $message); return; }
    throw new RuntimeException($message);
}
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
foreach (['device_brands', 'device_categories', 'device_connectors'] as $table) {
    $pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, name TEXT COLLATE NOCASE, UNIQUE(user_id, name))");
}
$brand = ensure_device_setting($pdo, 1, 'brands', '  Astera  ');
check($brand['name'] === 'Astera', 'New brands are trimmed and stored');
$existing = ensure_device_setting($pdo, 2, 'brands', 'astera');
check((int)$existing['id'] === (int)$brand['id'] && $existing['name'] === 'Astera', 'Existing shared brands are reused with canonical spelling');
check((int)$pdo->query('SELECT COUNT(*) FROM device_brands')->fetchColumn() === 1, 'Reusing a brand does not create duplicates');
$category = ensure_device_setting($pdo, 1, 'categories', 'Licht');
check($category['name'] === 'Licht' && (int)$pdo->query('SELECT COUNT(*) FROM device_categories')->fetchColumn() === 1, 'New categories are stored separately');
$connector = ensure_device_setting($pdo, 1, 'connectors', '  PowerCON  ');
$existingConnector = ensure_device_setting($pdo, 2, 'connectors', 'powercon');
check($connector['name'] === 'PowerCON', 'New connectors are trimmed and stored');
check((int)$connector['id'] === (int)$existingConnector['id'] && (int)$pdo->query('SELECT COUNT(*) FROM device_connectors')->fetchColumn() === 1, 'Existing connectors are reused without duplicates');
invalid(fn() => ensure_device_setting($pdo, 1, 'connectors', str_repeat('x', 121)), 'Connector names fit the device field');
ensure_device_setting($pdo, 1, 'brands', str_repeat('Ä', 190));
check((int)$pdo->query('SELECT COUNT(*) FROM device_brands')->fetchColumn() === 2, 'Character limit accepts multibyte names');
invalid(fn() => ensure_device_setting($pdo, 1, 'categories', '   '), 'Empty names are rejected');
invalid(fn() => ensure_device_setting($pdo, 1, 'categories', str_repeat('x', 121)), 'Category names fit the device field');
invalid(fn() => ensure_device_setting($pdo, 1, 'brands', str_repeat('x', 191)), 'Overlong brands are rejected');
invalid(fn() => ensure_device_setting($pdo, 1, 'tags', 'Test'), 'Unsupported setting types are rejected');
echo "All device setting tests passed.\n";
