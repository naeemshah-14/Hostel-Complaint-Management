<?php
require __DIR__ . '/config.php';
$u = require_login();
$uid = (int)$u['id'];

/* ---------- Role scope ---------- */
$scope = '1=1';
$scopeParams = [];
if ($u['role'] === 'resident') {
    $scope = 'c.resident_id = ?';
    $scopeParams = [$uid];
} elseif ($u['role'] === 'staff') {
    $scope = '(c.assigned_to = ? OR c.assigned_to IS NULL)';
    $scopeParams = [$uid];
}

/* ---------- Filters ---------- */
$fStatus   = in_array($_GET['status'] ?? '', STATUSES, true) ? $_GET['status'] : '';
$fCategory = (int)($_GET['category'] ?? 0);
$fAssigned = in_array($_GET['assigned'] ?? '', ['me', 'unassigned'], true) ? $_GET['assigned'] : '';
$fSearch   = trim($_GET['q'] ?? '');

$where  = [$scope];
$params = $scopeParams;
if ($fStatus)   { $where[] = 'c.status = ?';      $params[] = $fStatus; }
if ($fCategory) { $where[] = 'c.category_id = ?'; $params[] = $fCategory; }
if ($fAssigned === 'me')         { $where[] = 'c.assigned_to = ?'; $params[] = $uid; }
if ($fAssigned === 'unassigned') { $where[] = 'c.assigned_to IS NULL'; }
if ($fSearch !== '') {
    $where[] = '(c.ticket_no LIKE ? OR c.title LIKE ? OR c.room_no LIKE ? OR r.name LIKE ?)';
    array_push($params, ...array_fill(0, 4, '%' . $fSearch . '%'));
}

$sql = "SELECT c.*, cat.name AS category, cat.slug AS cat_slug, r.name AS resident_name, s.name AS staff_name
        FROM complaints c
        JOIN categories cat ON cat.id = c.category_id
        JOIN users r ON r.id = c.resident_id
        LEFT JOIN users s ON s.id = c.assigned_to
        WHERE " . implode(' AND ', $where) . "
        ORDER BY CASE c.status WHEN 'Pending' THEN 0 WHEN 'In Progress' THEN 1 ELSE 2 END,
                 CASE c.priority WHEN 'High' THEN 0 WHEN 'Medium' THEN 1 ELSE 2 END,
                 c.created_at DESC";
$st = db()->prepare($sql);
$st->execute($params);
$complaints = $st->fetchAll();

/* ---------- Stats (scoped, unfiltered) ---------- */
$st = db()->prepare("SELECT c.status, COUNT(*) AS n FROM complaints c WHERE $scope GROUP BY c.status");
$st->execute($scopeParams);
$counts = array_fill_keys(STATUSES, 0);
foreach ($st->fetchAll() as $r) $counts[$r['status']] = (int)$r['n'];
$total = array_sum($counts);

$categories = db()->query('SELECT id, slug, name FROM categories ORDER BY id')->fetchAll();

// Admin: per-category breakdown of open complaints
$breakdown = [];
if ($u['role'] === 'admin') {
    $breakdown = db()->query("SELECT cat.name, cat.slug, COUNT(c.id) AS n
        FROM categories cat LEFT JOIN complaints c ON c.category_id = cat.id AND c.status <> 'Resolved'
        GROUP BY cat.id, cat.name, cat.slug ORDER BY n DESC, cat.id")->fetchAll();
}

$pageTitle = 'Dashboard';
require __DIR__ . '/partials/header.php';

$greeting = ['resident' => 'Your complaints', 'staff' => 'Work queue', 'admin' => 'All complaints'][$u['role']];
$cards = [
    ['Total',       $total,                 'text-slate-900', 'bg-white',      ''],
    ['Pending',     $counts['Pending'],     'text-amber-700', 'bg-amber-50',   'Pending'],
    ['In Progress', $counts['In Progress'], 'text-sky-700',   'bg-sky-50',     'In Progress'],
    ['Resolved',    $counts['Resolved'],    'text-emerald-700','bg-emerald-50','Resolved'],
];
$sel = 'rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none';
?>
<div class="mb-8 flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
    <div>
        <p class="text-sm text-slate-500">Hello, <?= e(explode(' ', $u['name'])[0]) ?> 👋</p>
        <h1 class="text-2xl font-bold tracking-tight"><?= $greeting ?></h1>
    </div>
    <?php if ($u['role'] === 'resident'): ?>
        <a href="new_complaint.php" class="inline-flex items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2.5 text-sm font-medium text-white shadow-sm hover:bg-indigo-700">＋ File a complaint</a>
    <?php endif; ?>
</div>

<!-- Stat cards (click to filter) -->
<div class="mb-8 grid grid-cols-2 gap-4 lg:grid-cols-4">
    <?php foreach ($cards as [$label, $n, $txt, $bg, $statusVal]): ?>
        <a href="?status=<?= urlencode($statusVal) ?>"
           class="rounded-xl <?= $bg ?> p-5 ring-1 ring-slate-200 transition hover:shadow-md <?= $fStatus === $statusVal && $statusVal !== '' ? 'ring-2 ring-indigo-500' : '' ?>">
            <p class="text-sm font-medium text-slate-500"><?= $label ?></p>
            <p class="mt-1 text-3xl font-bold <?= $txt ?>"><?= $n ?></p>
        </a>
    <?php endforeach; ?>
</div>

<div class="grid gap-6 <?= $breakdown ? 'lg:grid-cols-[1fr_280px]' : '' ?>">
<section class="overflow-hidden rounded-xl bg-white ring-1 ring-slate-200">
    <!-- Filters -->
    <form method="get" class="flex flex-wrap items-center gap-3 border-b border-slate-200 p-4">
        <input type="search" name="q" value="<?= e($fSearch) ?>" placeholder="Search ticket, title, room…" class="<?= $sel ?> min-w-[200px] flex-1">
        <select name="status" data-autosubmit class="<?= $sel ?>">
            <option value="">All statuses</option>
            <?php foreach (STATUSES as $s): ?><option <?= $fStatus === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
        </select>
        <select name="category" data-autosubmit class="<?= $sel ?>">
            <option value="0">All types</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= $c['id'] ?>" <?= $fCategory === (int)$c['id'] ? 'selected' : '' ?>><?= category_icon($c['slug']) . ' ' . e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if ($u['role'] !== 'resident'): ?>
            <select name="assigned" data-autosubmit class="<?= $sel ?>">
                <option value="">Anyone</option>
                <option value="me" <?= $fAssigned === 'me' ? 'selected' : '' ?>>Assigned to me</option>
                <option value="unassigned" <?= $fAssigned === 'unassigned' ? 'selected' : '' ?>>Unassigned</option>
            </select>
        <?php endif; ?>
        <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-medium text-white hover:bg-slate-900">Apply</button>
        <?php if ($fStatus || $fCategory || $fAssigned || $fSearch): ?>
            <a href="index.php" class="text-sm text-slate-500 hover:text-slate-800">Clear</a>
        <?php endif; ?>
    </form>

    <?php if (!$complaints): ?>
        <div class="p-12 text-center">
            <div class="text-4xl">📭</div>
            <p class="mt-3 font-medium">No complaints found</p>
            <p class="text-sm text-slate-500"><?= $u['role'] === 'resident' ? 'Something broken? File your first complaint.' : 'Nothing matches these filters.' ?></p>
        </div>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Ticket</th>
                    <th class="px-4 py-3">Complaint</th>
                    <?php if ($u['role'] !== 'resident'): ?><th class="px-4 py-3">Resident</th><?php endif; ?>
                    <th class="px-4 py-3">Priority</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Assigned</th>
                    <th class="px-4 py-3">Filed</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                <?php foreach ($complaints as $c): ?>
                    <tr data-row class="cursor-pointer hover:bg-slate-50" onclick="location.href='complaint.php?id=<?= $c['id'] ?>'">
                        <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-500"><?= e($c['ticket_no']) ?></td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <span class="text-lg"><?= category_icon($c['cat_slug']) ?></span>
                                <div>
                                    <a href="complaint.php?id=<?= $c['id'] ?>" class="font-medium text-slate-900 hover:text-indigo-600"><?= e($c['title']) ?></a>
                                    <div class="text-xs text-slate-500"><?= e($c['category']) ?> · Room <?= e($c['room_no']) ?></div>
                                </div>
                            </div>
                        </td>
                        <?php if ($u['role'] !== 'resident'): ?><td class="whitespace-nowrap px-4 py-3"><?= e($c['resident_name']) ?></td><?php endif; ?>
                        <td class="px-4 py-3"><?= priority_badge($c['priority']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3"><?= status_badge($c['status']) ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600"><?= $c['staff_name'] ? e($c['staff_name']) : '<span class="text-slate-400">Unassigned</span>' ?></td>
                        <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500"><?= fmt_date($c['created_at']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="border-t border-slate-100 px-4 py-3 text-xs text-slate-400"><?= count($complaints) ?> complaint(s)</p>
    <?php endif; ?>
</section>

<?php if ($breakdown): $max = max(1, ...array_map(fn($b) => (int)$b['n'], $breakdown)); ?>
<aside class="h-fit rounded-xl bg-white p-5 ring-1 ring-slate-200">
    <h3 class="font-semibold">Open issues by type</h3>
    <p class="mb-4 text-xs text-slate-500">Pending + In Progress</p>
    <ul class="space-y-3">
        <?php foreach ($breakdown as $b): ?>
            <li>
                <div class="mb-1 flex justify-between text-sm">
                    <span><?= category_icon($b['slug']) ?> <?= e($b['name']) ?></span>
                    <span class="font-medium"><?= (int)$b['n'] ?></span>
                </div>
                <div class="h-2 rounded-full bg-slate-100">
                    <div class="h-2 rounded-full bg-indigo-500" style="width: <?= round((int)$b['n'] / $max * 100) ?>%"></div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</aside>
<?php endif; ?>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
