<?php
function ensure_plan_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS plan_revisions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  project_id INT UNSIGNED NOT NULL,
  revision_no INT UNSIGNED NOT NULL,
  actor_name VARCHAR(120) NOT NULL,
  summary VARCHAR(255) NOT NULL,
  snapshot LONGTEXT NOT NULL,
  state ENUM('draft','review','approved') NOT NULL DEFAULT 'draft',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_plan_revision (project_id, revision_no),
  FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS plan_revision_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  revision_id BIGINT UNSIGNED NOT NULL,
  actor_name VARCHAR(120) NOT NULL,
  action VARCHAR(30) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (revision_id) REFERENCES plan_revisions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS plan_setup_checks (
  item_id INT UNSIGNED PRIMARY KEY,
  signature CHAR(64) NOT NULL,
  actor_name VARCHAR(120) NOT NULL,
  checked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES plan_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
