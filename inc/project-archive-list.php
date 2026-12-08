          <table class="table align-middle archive-table mb-0"><thead><tr><th>Projekt</th><th class="archive-date">Archiviert am</th><th class="archive-content">Inhalt</th><th class="archive-actions text-end">Aktion</th></tr></thead><tbody>
          <?php foreach ($archivedProjects as $p): ?>
            <?php $tags = $projectTags[(int)$p['id']] ?? []; $searchText = implode(' ', [$p['name'] ?? '', $p['client'] ?? '', $p['technician'] ?? '', $p['owner_name'] ?? '', implode(' ', array_column($tags, 'name'))]); ?>
            <tr class="project-list-row" data-archived="1" data-search="<?= e($searchText) ?>">
              <td class="fw-semibold archive-name" data-label="Projekt"><a class="d-block text-reset text-decoration-none text-truncate" title="<?= e($p['name']) ?>" href="<?= e(app_url('project?id=' . (int)$p['id'])) ?>"><?= e($p['name']) ?></a></td>
              <td data-label="Archiviert am"><?= e($p['archived_at']) ?></td>
              <td data-label="Inhalt"><?= (int)$p['circuits'] ?> Stromkreis<?= (int)$p['circuits'] === 1 ? '' : 'e' ?> · <?= (int)$p['items'] ?> Position<?= (int)$p['items'] === 1 ? '' : 'en' ?></td>
              <td class="text-end" data-label="Aktion">
                <div class="d-flex flex-nowrap justify-content-end gap-2">
                  <a class="btn btn-sm btn-outline-primary" href="<?= e(app_url('project?id=' . (int)$p['id'])) ?>">Öffnen</a>
                  <?php if (project_can_manage_archived($p)): ?>
                    <form method="post" action="<?= e(app_url('archive')) ?>" class="m-0"><?= csrf_field() ?><input type="hidden" name="action" value="unarchive"><input type="hidden" name="project_id" value="<?= (int)$p['id'] ?>"><button class="btn btn-sm btn-outline-success">Reaktivieren</button></form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody></table>
