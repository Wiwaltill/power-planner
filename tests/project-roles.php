<?php
require_once __DIR__ . '/../inc/helpers.php';
function db(): PDO { global $pdo; return $pdo; }
function check(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, email TEXT, role TEXT, active INTEGER);
CREATE TABLE projects (id INTEGER PRIMARY KEY, user_id INTEGER, name TEXT, archived_at TEXT, deleted_at TEXT);
CREATE TABLE project_shares (project_id INTEGER, user_id INTEGER, permission TEXT);
INSERT INTO users VALUES (1,'Owner','o','freelancer',1),(2,'Member','m','user',1),(3,'Admin','a','admin',1),(4,'Freelancer','f','freelancer',1),(5,'Disabled','d','user',0);
INSERT INTO projects VALUES (1,1,'Private',NULL,NULL),(2,1,'Archive','date',NULL),(3,1,'Deleted',NULL,'date');");
check(user_project(1,4) === null, 'Freelancer must not see private projects');
check(user_project(1,5) === null, 'Inactive global role must not grant access');
$owner=user_project(1,1);check(project_can_manage($owner) && project_is_owner($owner),'Owner retains management');
$member=user_project(1,2);check(project_can_edit($member) && !project_can_manage($member) && !project_is_owner($member),'User edits private project without ownership');
$admin=user_project(1,3);check(project_can_manage($admin) && project_is_owner($admin) && !$admin['is_owner'],'Admin manages without changing ownership');
foreach (['view','edit','manage'] as $permission) {
 $pdo->exec('DELETE FROM project_shares');
 $pdo->prepare('INSERT INTO project_shares VALUES (1,4,?)')->execute([$permission]);
 $project=user_project(1,4);
 check(project_can_edit($project) === ($permission !== 'view'), 'Freelancer edit matches share');
 check(project_can_manage($project) === ($permission === 'manage'), 'Freelancer management matches share');
 check(!project_is_owner($project),'Share never grants ownership');
}
$pdo->exec("INSERT INTO project_shares VALUES (1,2,'view')");
check(project_can_edit(user_project(1,2)), 'View share must not downgrade global user');
check(!project_can_edit(user_project(2,2)) && !project_can_edit(user_project(2,3)), 'Archive remains read only');
check(user_project(3,3) === null && project_is_owner(user_project(3,3,true)), 'Admin trash access is explicit');
$pdo->exec("UPDATE users SET role='freelancer' WHERE id=2; DELETE FROM project_shares WHERE user_id=2");
check(user_project(1,2) === null,'Role downgrade revokes global access');
echo "Project role tests passed\n";
