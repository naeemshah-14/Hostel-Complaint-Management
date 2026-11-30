<?php
require __DIR__ . '/config.php';
$u = require_login(['admin']);
$uid = (int)$u['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $target = (int)($_POST['user_id'] ?? 0);

    if ($action === 'create') {
        $name  = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role  = $_POST['role'] ?? 'staff';
        $room  = trim($_POST['room_no'] ?? '');
        $pass  = $_POST['password'] ?? '';

        $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $st->execute([$email]);
        if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($role, ROLES, true) || strlen($pass) < 8) {
            flash('Please fill all fields correctly (password min 8 characters).', 'error');
        } elseif ($st->fetch()) {
            flash('That email is already registered.', 'error');
        } else {
            db()->prepare('INSERT INTO users (name, email, password, role, room_no, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, ?)')
                ->execute([$name, $email, password_hash($pass, PASSWORD_DEFAULT), $role, $room ?: null, now()]);
            flash(ucfirst($role) . " account created for $name.");
        }
    } elseif ($target === $uid) {
        flash("You can't change your own role or status.", 'error');
    } elseif ($action === 'role') {
        $role = $_POST['role'] ?? '';
        if (in_array($role, ROLES, true)) {
            db()->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $target]);
            if ($role === 'resident') {
                // A demoted staff member shouldn't keep complaints in their queue
                db()->prepare('UPDATE complaints SET assigned_to = NULL WHERE assigned_to = ? AND status <> \'Resolved\'')->execute([$target]);
            }
            flash('Role updated.');
        }
    } elseif ($action === 'toggle') {
        db()->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?')->execute([$target]);
        flash('Account status updated.');
    }
    redirect('users.php');
}

$fRole = in_array($_GET['role'] ?? '', ROLES, true) ? $_GET['role'] : '';
$sql = "SELECT u.*,
          (SELECT COUNT(*) FROM complaints c WHERE c.resident_id = u.id) AS filed,
          (SELECT COUNT(*) FROM complaints c WHERE c.assigned_to = u.id AND c.status <> 'Resolved') AS open_assigned,
          (SELECT COUNT(*) FROM complaints c WHERE c.assigned_to = u.id AND c.status = 'Resolved') AS resolved
        FROM users u " . ($fRole ? 'WHERE u.role = ?' : '') . " ORDER BY CASE u.role WHEN 'admin' THEN 0 WHEN 'staff' THEN 1 ELSE 2 END, u.name";
$st = db()->prepare($sql);
$st->execute($fRole ? [$fRole] : []);
$users = $st->fetchAll();

$pageTitle = 'Users';
require __DIR__ . '/partials/header.php';
$input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30';
$roleColor = ['admin' => 'bg-violet-100 text-violet-700', 'staff' => 'bg-sky-100 text-sky-700', 'resident' => 'bg-emerald-100 text-emerald-700'];
?>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <h1 class="text-2xl font-bold tracking-tight">Users &amp; roles</h1>
        <p class="text-sm text-slate-500">Create staff accounts, change roles and deactivate users.</p>
    </div>
    <div class="flex gap-1 rounded-lg bg-white p-1 ring-1 ring-slate-200">
        <?php foreach (['' => 'All', 'admin' => 'Admins', 'staff' => 'Staff', 'resident' => 'Residents'] as $k => $lbl): ?>
            <a href="?role=<?= $k ?>" class="rounded-md px-3 py-1.5 text-sm font-medium <?= $fRole === $k ? 'bg-indigo-600 text-white' : 'text-slate-600 hover:bg-slate-100' ?>"><?= $lbl ?></a>
        <?php endforeach; ?>
    </div>
</div>

<div class="grid gap-6 lg:grid-cols-[1fr_320px]">
    <section class="overflow-x-auto rounded-xl bg-white ring-1 ring-slate-200">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
            <tr>
                <th class="px-4 py-3">User</th>
                <th class="px-4 py-3">Role</th>
                <th class="px-4 py-3">Activity</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3"></th>
            </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
            <?php foreach ($users as $row): $self = (int)$row['id'] === $uid; ?>
                <tr class="<?= (int)$row['is_active'] ? '' : 'opacity-50' ?>">
                    <td class="px-4 py-3">
                        <div class="font-medium"><?= e($row['name']) ?> <?= $self ? '<span class="text-xs text-slate-400">(you)</span>' : '' ?></div>
                        <div class="text-xs text-slate-500"><?= e($row['email']) ?><?= $row['room_no'] ? ' · Room ' . e($row['room_no']) : '' ?></div>
                    </td>
                    <td class="px-4 py-3">
                        <?php if ($self): ?>
                            <span class="rounded px-2 py-0.5 text-xs font-semibold uppercase <?= $roleColor[$row['role']] ?>"><?= $row['role'] ?></span>
                        <?php else: ?>
                            <form method="post" data-confirm="Change this user's role?">
                                <?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="<?= $row['id'] ?>">
                                <select name="role" onchange="this.form.requestSubmit()" class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs">
                                    <?php foreach (ROLES as $r): ?><option value="<?= $r ?>" <?= $row['role'] === $r ? 'selected' : '' ?>><?= ucfirst($r) ?></option><?php endforeach; ?>
                                </select>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-xs text-slate-600">
                        <?php if ($row['role'] === 'resident'): ?>
                            <?= (int)$row['filed'] ?> filed
                        <?php else: ?>
                            <?= (int)$row['open_assigned'] ?> open · <?= (int)$row['resolved'] ?> resolved
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3">
                        <?= (int)$row['is_active']
                            ? '<span class="text-xs font-medium text-emerald-700">● Active</span>'
                            : '<span class="text-xs font-medium text-slate-500">○ Inactive</span>' ?>
                    </td>
                    <td class="px-4 py-3 text-right">
                        <?php if (!$self): ?>
                            <form method="post" data-confirm="<?= (int)$row['is_active'] ? 'Deactivate' : 'Reactivate' ?> this account?">
                                <?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="<?= $row['id'] ?>">
                                <button class="text-xs font-medium <?= (int)$row['is_active'] ? 'text-rose-600 hover:text-rose-800' : 'text-indigo-600 hover:text-indigo-800' ?>">
                                    <?= (int)$row['is_active'] ? 'Deactivate' : 'Reactivate' ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <form method="post" class="h-fit space-y-3 rounded-xl bg-white p-5 ring-1 ring-slate-200">
        <?= csrf_field() ?><input type="hidden" name="action" value="create">
        <h2 class="font-semibold">Add a user</h2>
        <input name="name" required placeholder="Full name" class="<?= $input ?>">
        <input name="email" type="email" required placeholder="Email" class="<?= $input ?>">
        <select name="role" class="<?= $input ?>">
            <option value="staff">Staff</option>
            <option value="admin">Admin</option>
            <option value="resident">Resident</option>
        </select>
        <input name="room_no" placeholder="Room no. (residents)" class="<?= $input ?>">
        <input name="password" type="password" minlength="8" required placeholder="Temporary password" class="<?= $input ?>">
        <button class="w-full rounded-lg bg-indigo-600 py-2 text-sm font-medium text-white hover:bg-indigo-700">Create account</button>
    </form>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
