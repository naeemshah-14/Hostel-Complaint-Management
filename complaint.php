<?php
require __DIR__ . '/config.php';
$u = require_login();
$uid = (int)$u['id'];
$id = (int)($_GET['id'] ?? 0);

function load_complaint(int $id): ?array
{
    $st = db()->prepare("SELECT c.*, cat.name AS category, cat.slug AS cat_slug,
                                r.name AS resident_name, r.email AS resident_email, r.phone AS resident_phone,
                                s.name AS staff_name
                         FROM complaints c
                         JOIN categories cat ON cat.id = c.category_id
                         JOIN users r ON r.id = c.resident_id
                         LEFT JOIN users s ON s.id = c.assigned_to
                         WHERE c.id = ?");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function log_update(int $cid, int $uid, ?string $old, ?string $new, ?string $note): void
{
    db()->prepare('INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note, created_at) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$cid, $uid, $old, $new, $note, now()]);
}

$c = load_complaint($id);
if (!$c || !can_view_complaint($u, $c)) {
    flash('Complaint not found or you do not have access to it.', 'error');
    redirect('index.php');
}

$isStaff = in_array($u['role'], ['staff', 'admin'], true);

/* ---------- Actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $note   = trim($_POST['note'] ?? '');
    $pdo = db();

    switch ($action) {
        case 'status':
            if (!$isStaff) break;
            $new = $_POST['status'] ?? '';
            if (!in_array($new, STATUSES, true)) { flash('Invalid status.', 'error'); break; }
            if ($new === $c['status'] && $note === '') { flash('Nothing changed.', 'warning'); break; }
            if ($new === 'Resolved' && $note === '') { flash('Please add a note describing the fix before resolving.', 'error'); break; }

            $pdo->beginTransaction();
            $resolvedAt = $new === 'Resolved' ? now() : null;
            // Staff who act on an unassigned complaint take ownership of it
            $assignee = $c['assigned_to'] ?? ($u['role'] === 'staff' ? $uid : null);
            $pdo->prepare('UPDATE complaints SET status = ?, assigned_to = ?, resolved_at = ?, updated_at = ? WHERE id = ?')
                ->execute([$new, $assignee, $resolvedAt, now(), $id]);
            if ($c['assigned_to'] === null && $assignee !== null) {
                log_update($id, $uid, null, null, $u['name'] . ' took ownership of this complaint.');
            }
            log_update($id, $uid, $new !== $c['status'] ? $c['status'] : null, $new !== $c['status'] ? $new : null, $note ?: null);
            $pdo->commit();
            flash($new !== $c['status'] ? "Status updated to $new." : 'Note added.');
            break;

        case 'take':
            if ($u['role'] !== 'staff' || $c['assigned_to'] !== null) break;
            $pdo->prepare('UPDATE complaints SET assigned_to = ?, updated_at = ? WHERE id = ? AND assigned_to IS NULL')->execute([$uid, now(), $id]);
            log_update($id, $uid, null, null, $u['name'] . ' took ownership of this complaint.');
            flash('Complaint assigned to you.');
            break;

        case 'assign':
            if ($u['role'] !== 'admin') break;
            $staffId = (int)($_POST['assigned_to'] ?? 0);
            if ($staffId) {
                $st = $pdo->prepare("SELECT name FROM users WHERE id = ? AND role IN ('staff','admin') AND is_active = 1");
                $st->execute([$staffId]);
                $staffName = $st->fetchColumn();
                if (!$staffName) { flash('Invalid staff member.', 'error'); break; }
            }
            if ((int)$c['assigned_to'] === $staffId) { flash('Already assigned there.', 'warning'); break; }
            $pdo->prepare('UPDATE complaints SET assigned_to = ?, updated_at = ? WHERE id = ?')->execute([$staffId ?: null, now(), $id]);
            log_update($id, $uid, null, null, $staffId ? "Assigned to $staffName." : 'Unassigned.');
            flash($staffId ? "Assigned to $staffName." : 'Complaint unassigned.');
            break;

        case 'comment':
            if ($note === '') { flash('Comment cannot be empty.', 'error'); break; }
            log_update($id, $uid, null, null, mb_substr($note, 0, 1000));
            $pdo->prepare('UPDATE complaints SET updated_at = ? WHERE id = ?')->execute([now(), $id]);
            flash('Comment added.');
            break;

        case 'reopen':
            if ($u['role'] !== 'resident' || $c['status'] !== 'Resolved') break;
            if ($note === '') { flash('Please say why the issue is not fixed.', 'error'); break; }
            $pdo->prepare("UPDATE complaints SET status = 'Pending', resolved_at = NULL, updated_at = ? WHERE id = ?")->execute([now(), $id]);
            log_update($id, $uid, 'Resolved', 'Pending', 'Reopened: ' . $note);
            flash('Complaint reopened. Staff will take another look.');
            break;
    }
    redirect('complaint.php?id=' . $id);
}

/* ---------- History ---------- */
$st = db()->prepare('SELECT h.*, u.name, u.role FROM complaint_updates h JOIN users u ON u.id = h.user_id WHERE h.complaint_id = ? ORDER BY h.created_at ASC, h.id ASC');
$st->execute([$id]);
$history = $st->fetchAll();

$staffList = [];
if ($u['role'] === 'admin') {
    $staffList = db()->query("SELECT id, name, role FROM users WHERE role IN ('staff','admin') AND is_active = 1 ORDER BY role DESC, name")->fetchAll();
}

$pageTitle = $c['ticket_no'];
require __DIR__ . '/partials/header.php';

$steps = STATUSES;
$currentStep = array_search($c['status'], $steps, true);
$input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30';
$dot = ['resident' => 'bg-emerald-500', 'staff' => 'bg-sky-500', 'admin' => 'bg-violet-500'];
?>
<a href="index.php" class="text-sm text-slate-500 hover:text-slate-800">← Back to dashboard</a>

<div class="mt-3 grid gap-6 lg:grid-cols-[1fr_340px]">
    <div class="space-y-6">
        <!-- Header card -->
        <section class="rounded-xl bg-white p-6 ring-1 ring-slate-200">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex items-start gap-3">
                    <span class="grid h-12 w-12 shrink-0 place-items-center rounded-xl bg-slate-100 text-2xl"><?= category_icon($c['cat_slug']) ?></span>
                    <div>
                        <p class="font-mono text-xs text-slate-500"><?= e($c['ticket_no']) ?> · <?= e($c['category']) ?></p>
                        <h1 class="text-xl font-bold"><?= e($c['title']) ?></h1>
                    </div>
                </div>
                <div class="flex items-center gap-2"><?= priority_badge($c['priority']) ?> <?= status_badge($c['status']) ?></div>
            </div>

            <!-- Progress tracker -->
            <ol class="mt-6 flex items-center">
                <?php foreach ($steps as $i => $s): $done = $i <= $currentStep; ?>
                    <li class="flex flex-1 items-center <?= $i === count($steps) - 1 ? 'flex-none' : '' ?>">
                        <div class="flex flex-col items-center">
                            <span class="grid h-8 w-8 place-items-center rounded-full text-sm font-semibold <?= $done ? 'bg-indigo-600 text-white' : 'bg-slate-200 text-slate-500' ?>"><?= $done ? '✓' : $i + 1 ?></span>
                            <span class="mt-1 whitespace-nowrap text-xs <?= $done ? 'font-medium text-slate-800' : 'text-slate-400' ?>"><?= $s ?></span>
                        </div>
                        <?php if ($i < count($steps) - 1): ?>
                            <div class="mx-2 mb-5 h-0.5 flex-1 <?= $i < $currentStep ? 'bg-indigo-600' : 'bg-slate-200' ?>"></div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>

            <div class="mt-6 whitespace-pre-line rounded-lg bg-slate-50 p-4 text-sm leading-relaxed text-slate-700"><?= e($c['description']) ?></div>
        </section>

        <!-- History timeline -->
        <section class="rounded-xl bg-white p-6 ring-1 ring-slate-200">
            <h2 class="mb-5 font-semibold">Complaint history</h2>
            <ol class="relative ml-2 border-l border-slate-200">
                <?php foreach ($history as $h): ?>
                    <li class="mb-6 ml-6 last:mb-0">
                        <span class="absolute -left-[7px] mt-1.5 h-3.5 w-3.5 rounded-full ring-4 ring-white <?= $dot[$h['role']] ?? 'bg-slate-400' ?>"></span>
                        <div class="flex flex-wrap items-center gap-x-2 text-sm">
                            <span class="font-medium"><?= e($h['name']) ?></span>
                            <span class="text-xs capitalize text-slate-400"><?= e($h['role']) ?></span>
                            <span class="text-xs text-slate-400">· <?= fmt_date($h['created_at']) ?></span>
                        </div>
                        <?php if ($h['new_status']): ?>
                            <div class="mt-1 flex items-center gap-2 text-sm">
                                <?php if ($h['old_status']): ?><?= status_badge($h['old_status']) ?> <span class="text-slate-400">→</span><?php endif; ?>
                                <?= status_badge($h['new_status']) ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($h['note']): ?>
                            <p class="mt-1.5 whitespace-pre-line text-sm text-slate-600"><?= e($h['note']) ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>

            <!-- Comment box (everyone with access) -->
            <form method="post" class="mt-6 border-t border-slate-100 pt-5">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="comment">
                <textarea name="note" rows="2" maxlength="1000" required placeholder="Add a comment…" class="<?= $input ?>"></textarea>
                <div class="mt-2 flex justify-end">
                    <button class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-medium hover:bg-slate-50">Post comment</button>
                </div>
            </form>
        </section>
    </div>

    <!-- Sidebar -->
    <aside class="space-y-6">
        <section class="rounded-xl bg-white p-5 text-sm ring-1 ring-slate-200">
            <h3 class="mb-3 font-semibold">Details</h3>
            <dl class="space-y-2.5">
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Resident</dt><dd class="text-right font-medium"><?= e($c['resident_name']) ?></dd></div>
                <?php if ($isStaff): ?>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Contact</dt><dd class="text-right"><?= e($c['resident_phone'] ?: $c['resident_email']) ?></dd></div>
                <?php endif; ?>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Room</dt><dd class="font-medium"><?= e($c['room_no']) ?></dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Assigned to</dt><dd class="text-right"><?= $c['staff_name'] ? e($c['staff_name']) : '<span class="text-slate-400">Unassigned</span>' ?></dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Filed</dt><dd class="text-right"><?= fmt_date($c['created_at']) ?></dd></div>
                <div class="flex justify-between gap-4"><dt class="text-slate-500">Last update</dt><dd class="text-right"><?= fmt_date($c['updated_at']) ?></dd></div>
                <?php if ($c['resolved_at']): ?>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Resolved</dt><dd class="text-right text-emerald-700"><?= fmt_date($c['resolved_at']) ?></dd></div>
                <?php endif; ?>
            </dl>
        </section>

        <?php if ($isStaff): ?>
            <?php if ($u['role'] === 'staff' && $c['assigned_to'] === null): ?>
                <form method="post" class="rounded-xl bg-indigo-50 p-5 ring-1 ring-indigo-200">
                    <?= csrf_field() ?><input type="hidden" name="action" value="take">
                    <p class="mb-3 text-sm text-indigo-900">This complaint isn't assigned to anyone yet.</p>
                    <button class="w-full rounded-lg bg-indigo-600 py-2 text-sm font-medium text-white hover:bg-indigo-700">Assign to me</button>
                </form>
            <?php endif; ?>

            <form method="post" class="rounded-xl bg-white p-5 ring-1 ring-slate-200">
                <?= csrf_field() ?><input type="hidden" name="action" value="status">
                <h3 class="mb-3 font-semibold">Update status</h3>
                <select id="statusSelect" name="status" class="<?= $input ?> mb-3">
                    <?php foreach (STATUSES as $s): ?><option <?= $c['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?>
                </select>
                <textarea id="noteBox" name="note" rows="3" maxlength="1000" placeholder="Add a note for the resident (optional)…" class="<?= $input ?>"></textarea>
                <button class="mt-3 w-full rounded-lg bg-slate-900 py-2 text-sm font-medium text-white hover:bg-black">Save update</button>
            </form>
        <?php endif; ?>

        <?php if ($u['role'] === 'admin'): ?>
            <form method="post" class="rounded-xl bg-white p-5 ring-1 ring-slate-200">
                <?= csrf_field() ?><input type="hidden" name="action" value="assign">
                <h3 class="mb-3 font-semibold">Assign staff</h3>
                <select name="assigned_to" class="<?= $input ?> mb-3">
                    <option value="0">— Unassigned —</option>
                    <?php foreach ($staffList as $s): ?>
                        <option value="<?= $s['id'] ?>" <?= (int)$c['assigned_to'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?> (<?= $s['role'] ?>)</option>
                    <?php endforeach; ?>
                </select>
                <button class="w-full rounded-lg border border-slate-300 py-2 text-sm font-medium hover:bg-slate-50">Save assignment</button>
            </form>
        <?php endif; ?>

        <?php if ($u['role'] === 'resident' && $c['status'] === 'Resolved'): ?>
            <form method="post" data-confirm="Reopen this complaint?" class="rounded-xl bg-amber-50 p-5 ring-1 ring-amber-200">
                <?= csrf_field() ?><input type="hidden" name="action" value="reopen">
                <h3 class="mb-1 font-semibold text-amber-900">Still not fixed?</h3>
                <p class="mb-3 text-sm text-amber-800">Reopen the complaint and tell staff what's still wrong.</p>
                <textarea name="note" rows="2" required maxlength="500" placeholder="What's still wrong?" class="<?= $input ?>"></textarea>
                <button class="mt-3 w-full rounded-lg bg-amber-600 py-2 text-sm font-medium text-white hover:bg-amber-700">Reopen complaint</button>
            </form>
        <?php endif; ?>
    </aside>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
