<?php
require_once __DIR__ . '/../app/helpers.php';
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
// Execute the actual dashboard/archive queries as well as direct access checks.
$pdo->exec("ALTER TABLE projects ADD COLUMN updated_at TEXT;
CREATE TABLE circuits (id INTEGER PRIMARY KEY, project_id INTEGER);
CREATE TABLE plan_items (id INTEGER PRIMARY KEY, project_id INTEGER);
INSERT INTO projects (id,user_id,name) VALUES (4,4,'Freelancer own'),(5,1,'Shared active');
INSERT INTO project_shares VALUES (5,4,'view'),(2,4,'view');");
function listed_projects(int $userId): array {
    $user = ['id' => $userId];
    $source = file_get_contents(__DIR__ . '/../public/projects.php');
    $start = strpos($source, '$access = project_access_sql');
    $end = strpos($source, '$allTags =', $start);
    check($start !== false && $end !== false, 'Actual project listing must be available');
    eval(substr($source, $start, $end - $start));
    return [array_map('intval', array_column($projects, 'id')), array_map('intval', array_column($archivedProjects, 'id'))];
}
[$active, $archived] = listed_projects(4); sort($active);
check($active === [1,4,5] && $archived === [2], 'Freelancer list contains only own and shared projects');
$pdo->exec('DELETE FROM project_shares WHERE user_id=4 AND project_id IN (1,2)');
[$active, $archived] = listed_projects(4); sort($active);
check($active === [4,5] && $archived === [], 'Revoked shares disappear from active list and archive');
check(user_project(1,4) === null && user_project(2,4) === null, 'Revoked shares also deny direct URLs');
$pdo->exec("UPDATE users SET role='user' WHERE id=2");
[$active, $archived] = listed_projects(2); sort($active);
check($active === [1,4,5] && $archived === [2], 'User sees every active and archived project, without shares');
foreach ($active as $id) {
    check(project_can_edit(user_project($id,2)), 'User can edit every active project');
    check(require_project_access($id,2,'edit')['id'] == $id, 'API edit guard grants user access');
}
check(user_project(3,2) === null, 'Deleted projects stay outside editor access');
echo "Project role tests passed\n";
