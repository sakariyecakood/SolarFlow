
<?php

require_once __DIR__ . '/common.php';

projectRequire('projects.view');

$search = trim((string)($_GET['q'] ?? ''));
$status = trim((string)($_GET['status'] ?? ''));

$sql = "
SELECT
p.id,
p.project_code,
p.project_name,
p.project_type,
p.location,
p.system_capacity,
p.project_status,
p.start_date,
p.expected_end_date,
c.full_name AS customer_name
FROM projects p
LEFT JOIN customers c ON c.id = p.customer_id
WHERE 1=1
";

$args = [];

if ($search !== '') {
$sql .= "
AND (
    p.project_code LIKE ?
    OR p.project_name LIKE ?
    OR p.location LIKE ?
    OR c.full_name LIKE ?
)
";

$like = "%$search%";
array_push($args, $like, $like, $like, $like);
}

if (in_array($status, projectStatuses(), true)) {
$sql .= " AND p.project_status = ?";
$args[] = $status;
}

$sql .= " ORDER BY p.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($args);
$rows = $stmt->fetchAll();

$flash = projectGetFlash();

projectLayoutStart('Projects');

if ($flash) {
echo '<div class="alert">'
. projectEscape($flash['message'] ?? '')
. '</div>';
}

echo '<section class="card">';

echo '<div class="top">';

echo '<form method="get" class="actions">';

echo '<input style="width:230px;margin:0" 
name="q" 
placeholder="Search projects..." 
value="' . projectEscape($search) . '">';

echo '<select style="width:180px;margin:0" name="status">';

echo '<option value="">All statuses</option>';

foreach (projectStatuses() as $s) {
echo '<option value="' . projectEscape($s) . '" '
. ($status === $s ? 'selected' : '')
. '>'
. projectEscape(ucwords(str_replace('_', ' ', $s)))
. '</option>';
}

echo '</select>';

echo '<button class="btn">Search</button>';

echo '</form>';

if (projectCan('projects.create')) {
echo '<a class="btn" href="create.php">+ New Project</a>';
}

echo '</div>';

echo '<div style="overflow:auto">';

echo '<table>';

echo '<thead>
<tr>
<th>Code / Project</th>
<th>Customer</th>
<th>Location</th>
<th>Capacity</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>';

echo '<tbody>';

if (!$rows) {
echo '<tr>
<td colspan="6" class="muted-text">No projects found.</td>
</tr>';
}

foreach ($rows as $r) {

echo '<tr>';

echo '<td>
<strong>' . projectEscape($r['project_code']) . '</strong>
<br>'
. projectEscape($r['project_name'])
. '</td>';

echo '<td>'
. projectEscape($r['customer_name'] ?? '')
. '</td>';

echo '<td>'
. projectEscape($r['location'])
. '</td>';

echo '<td>'
. projectEscape($r['system_capacity'])
. ' kW</td>';

echo '<td>
<span class="tag">'
. projectEscape($r['project_status'])
. '</span>
</td>';

echo '<td><div class="actions">';

echo '<a class="btn muted" href="view.php?id='
. (int)$r['id']
. '">View</a>';

if (projectCan('projects.update')) {
echo '<a class="btn" href="edit.php?id='
    . (int)$r['id']
    . '">Edit</a>';
}

if (projectCan('projects.delete')) {
echo '<form method="post" action="delete.php"
    onsubmit="return confirm(\'Delete this project? This cannot be undone.\')">';

echo '<input type="hidden" name="csrf" value="'
    . projectEscape(projectCsrfToken())
    . '">';

echo '<input type="hidden" name="id" value="'
    . (int)$r['id']
    . '">';

echo '<button class="btn danger">Delete</button>';

echo '</form>';
}

echo '</div></td>';

echo '</tr>';
}

echo '</tbody>';

echo '</table>';

echo '</div>';

echo '</section>';

projectLayoutEnd();
