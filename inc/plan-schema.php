<?php
function ensure_plan_schema(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS plan_setup_checks (
  item_id INT UNSIGNED PRIMARY KEY,
  signature CHAR(64) NOT NULL,
  actor_name VARCHAR(120) NOT NULL,
  checked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (item_id) REFERENCES plan_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}
