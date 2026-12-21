<?php

require_once __DIR__ . '/common.php';

projectRequire('projects.view');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$id = $id ?: 0;

$project = projectGetById($pdo, $id);

if (!$project) {
    http_response_code(404);
    exit('Project not found.');
}

/*
|--------------------------------------------------------------------------
| Project activity timeline
|--------------------------------------------------------------------------
| Read-only history assembled from existing project, installation,
| inventory issue/return, and maintenance records. No schema changes.
|--------------------------------------------------------------------------
*/

$events = [];

$addEvents = static function (array $rows) use (&$events): void {
    foreach ($rows as $row) {
        $events[] = $row;
    }
};

$stmt = $pdo->prepare("
    SELECT created_at AS event_date,
           'Project created' AS event_type,
           project_name AS event_title,
           CONCAT('Project ', project_code, ' was registered.') AS event_details,
           NULL AS actor
    FROM projects
    WHERE id = ?
");
$stmt->execute([$id]);
$addEvents($stmt->fetchAll());

$stmt = $pdo->prepare("
    SELECT ij.created_at AS event_date,
           'Installation created' AS event_type,
           ij.installation_title AS event_title,
           CONCAT('Installation ', ij.installation_code,
                  ' · Status: ', ij.installation_status,
                  ' · Progress: ', ij.progress_percent, '%') AS event_details,
           u.full_name AS actor
    FROM installation_jobs ij
    LEFT JOIN users u ON u.id = ij.created_by
    WHERE ij.project_id = ?
");
$stmt->execute([$id]);
$addEvents($stmt->fetchAll());

$stmt = $pdo->prepare("
    SELECT l.recorded_at AS event_date,
           'Installation update' AS event_type,
           l.update_title AS event_title,
           CONCAT(COALESCE(l.update_description, ''),
                  ' · Progress: ', l.progress_percent, '%') AS event_details,
           u.full_name AS actor
    FROM installation_progress_logs l
    INNER JOIN installation_jobs ij ON ij.id = l.installation_id
    LEFT JOIN users u ON u.id = l.recorded_by
    WHERE ij.project_id = ?
");
$stmt->execute([$id]);
$addEvents($stmt->fetchAll());

$stmt = $pdo->prepare("
    SELECT pm.issued_at AS event_date,
           'Material issued' AS event_type,
           CONCAT(p.product_name, ' × ', pm.quantity) AS event_title,
           CONCAT('Reference: ', pm.reference_number,
                  ' · Cost status: ', pm.cost_status,
                  CASE WHEN pm.notes IS NOT NULL AND pm.notes <> ''
                       THEN CONCAT(' · ', pm.notes) ELSE '' END) AS event_details,
           u.full_name AS actor
    FROM project_materials pm
    INNER JOIN products p ON p.id = pm.product_id
    LEFT JOIN users u ON u.id = pm.issued_by
    WHERE pm.project_id = ?
");
$stmt->execute([$id]);
$addEvents($stmt->fetchAll());

$stmt = $pdo->prepare("
    SELECT r.returned_at AS event_date,
           'Material returned' AS event_type,
           CONCAT(p.product_name, ' × ', r.quantity) AS event_title,
           CONCAT('Reference: ', r.reference_number,
                  CASE WHEN r.reason IS NOT NULL AND r.reason <> ''
                       THEN CONCAT(' · ', r.reason) ELSE '' END) AS event_details,
           u.full_name AS actor
    FROM project_material_returns r
    INNER JOIN products p ON p.id = r.product_id
    LEFT JOIN users u ON u.id = r.returned_by
    WHERE r.project_id = ?
");
$stmt->execute([$id]);
$addEvents($stmt->fetchAll());

$stmt = $pdo->prepare("
    SELECT mj.created_at AS event_date,
           'Maintenance job created' AS event_type,
           mj.job_title AS event_title,
           CONCAT('Job ', mj.job_code,
                  ' · Status: ', mj.job_status,
                  ' · Priority: ', mj.priority) AS event_details,
           u.full_name AS actor
    FROM maintenance_jobs mj
    LEFT JOIN users u ON u.id = mj.created_by
    WHERE mj.project_id = ?
");
$stmt->execute([$id]);
$addEvents($stmt->fetchAll());

$stmt = $pdo->prepare("
    SELECT sl.recorded_at AS event_date,
           'Maintenance update' AS event_type,
           sl.log_title AS event_title,
           COALESCE(sl.log_description, '') AS event_details,
           u.full_name AS actor
    FROM maintenance_service_logs sl
    INNER JOIN maintenance_jobs mj ON mj.id = sl.maintenance_id
    LEFT JOIN users u ON u.id = sl.recorded_by
    WHERE mj.project_id = ?
");
$stmt->execute([$id]);
$addEvents($stmt->fetchAll());

usort($events, static function (array $a, array $b): int {
    return strcmp((string)($b['event_date'] ?? ''), (string)($a['event_date'] ?? ''));
});

projectLayoutStart('Project Activity History');

echo '<section class="card">';
echo '<div class="top"><div><h2>' . projectEscape($project['project_name']) . '</h2>';
echo '<p class="muted-text">' . projectEscape($project['project_code']) . '</p></div>';
echo '<div class="actions"><a class="btn muted" href="view.php?id=' . $id . '">Project Details</a>';
echo '<a class="btn muted" href="index.php">Back to Projects</a></div></div>';

if (!$events) {
    echo '<p class="muted-text">No activity has been recorded for this project yet.</p>';
} else {
    echo '<div style="overflow:auto"><table><thead><tr>';
    echo '<th>Date</th><th>Activity</th><th>Details</th><th>Recorded by</th>';
    echo '</tr></thead><tbody>';

    foreach ($events as $event) {
        echo '<tr>';
        echo '<td>' . projectEscape($event['event_date'] ?? '') . '</td>';
        echo '<td><strong>' . projectEscape($event['event_type'] ?? '') . '</strong><br>';
        echo projectEscape($event['event_title'] ?? '') . '</td>';
        echo '<td>' . nl2br(projectEscape($event['event_details'] ?? '')) . '</td>';
        echo '<td>' . projectEscape($event['actor'] ?? '—') . '</td>';
        echo '</tr>';
    }

    echo '</tbody></table></div>';
}

echo '</section>';

projectLayoutEnd();
