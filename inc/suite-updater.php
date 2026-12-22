<?php
function suite_update_directory(): string {
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $appRoot = realpath(dirname(__DIR__));
    if ($documentRoot === false || $appRoot === false || empty($_SERVER['DOCUMENT_ROOT'])) {
        throw new RuntimeException('Der Webroot konnte für das Update-Backup nicht bestimmt werden.');
    }

    $configured = defined('UPDATE_BACKUP_DIR') ? UPDATE_BACKUP_DIR : '';
    $directory = $configured ?: dirname($documentRoot) . '/stromplaner-backups-' . substr(hash('sha256', $appRoot), 0, 12);
    $parent = realpath(dirname($directory));
    $target = $parent === false ? '' : rtrim($parent, '/') . '/' . basename($directory);
    $insideWebroot = static fn(string $path): bool =>
        $path === $documentRoot || str_starts_with($path, rtrim($documentRoot, '/') . '/')
        || $path === $appRoot || str_starts_with($path, $appRoot . '/');

    if (!str_starts_with($directory, '/') || $target === '' || $insideWebroot($target) || is_link($directory)
        || in_array(basename($directory), ['.', '..'], true)) {
        throw new RuntimeException('UPDATE_BACKUP_DIR muss auf einen Ordner außerhalb des Webroots zeigen.');
    }
    if (!file_exists($directory)) {
        if (!is_writable($parent)) throw new RuntimeException('Der private Backup-Ordner kann hier nicht angelegt werden. Bitte UPDATE_BACKUP_DIR in config/config.php setzen.');
        return $target;
    }
    $resolved = realpath($directory);
    if ($resolved !== $target || !is_writable($resolved)) {
        throw new RuntimeException('Der private Backup-Ordner ist nicht beschreibbar oder liegt am falschen Ort.');
    }
    return $resolved;
}
