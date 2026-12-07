<?php
/** Reuse an existing shared value, or create one for the current user. */
function ensure_device_setting(PDO $pdo, int $userId, string $type, string $name): array {
    $tables = ['brands' => 'device_brands', 'categories' => 'device_categories', 'connectors' => 'device_connectors'];
    if (!isset($tables[$type])) throw new InvalidArgumentException('Ungültiger Einstellungstyp.');
    $name = trim($name);
    $length = preg_match_all('/./us', $name);
    $limit = $type === 'brands' ? 190 : 120;
    if ($name === '') throw new InvalidArgumentException('Bitte einen Namen eingeben.');
    if ($length === false || $length > $limit) throw new InvalidArgumentException('Der Name darf höchstens ' . $limit . ' Zeichen enthalten.');
    $table = $tables[$type];
    $find = $pdo->prepare("SELECT id, name FROM {$table} WHERE name = ? ORDER BY id LIMIT 1");
    $find->execute([$name]);
    if ($existing = $find->fetch()) return $existing;
    try {
        $pdo->prepare("INSERT INTO {$table} (user_id, name) VALUES (?, ?)")->execute([$userId, $name]);
        return ['id' => (int)$pdo->lastInsertId(), 'name' => $name];
    } catch (PDOException $exception) {
        // A concurrent request may have created the same entry in the meantime.
        $find->execute([$name]);
        if ($existing = $find->fetch()) return $existing;
        throw $exception;
    }
}
