<?php
require __DIR__ . '/config.php';
$u = require_login(['resident']);

$categories = db()->query('SELECT id, slug, name FROM categories ORDER BY id')->fetchAll();
$catIds = array_map(fn($c) => (int)$c['id'], $categories);

$errors = [];
$old = ['category_id' => 0, 'title' => '', 'description' => '', 'room_no' => $u['room_no'] ?? '', 'priority' => 'Medium'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $old['category_id'] = (int)($_POST['category_id'] ?? 0);
    $old['title']       = trim($_POST['title'] ?? '');
    $old['description'] = trim($_POST['description'] ?? '');
    $old['room_no']     = trim($_POST['room_no'] ?? '');
    $old['priority']    = $_POST['priority'] ?? 'Medium';

    if (!in_array($old['category_id'], $catIds, true))        $errors[] = 'Choose a complaint type.';
    if (mb_strlen($old['title']) < 5)                         $errors[] = 'Title must be at least 5 characters.';
    if (mb_strlen($old['title']) > 150)                       $errors[] = 'Title is too long (max 150).';
    if (mb_strlen($old['description']) < 10)                  $errors[] = 'Please describe the problem (at least 10 characters).';
    if ($old['room_no'] === '')                               $errors[] = 'Room number is required.';
    if (!in_array($old['priority'], PRIORITIES, true))        $errors[] = 'Invalid priority.';

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $ts = now();
            $st = $pdo->prepare('INSERT INTO complaints (ticket_no, resident_id, category_id, title, description, room_no, priority, status, created_at, updated_at)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, \'Pending\', ?, ?)');
            $st->execute(['TMP-' . bin2hex(random_bytes(6)), $u['id'], $old['category_id'], $old['title'], $old['description'], $old['room_no'], $old['priority'], $ts, $ts]);
            $id = (int)$pdo->lastInsertId();
            $ticket = 'HC-' . (1000 + $id);
            $pdo->prepare('UPDATE complaints SET ticket_no = ? WHERE id = ?')->execute([$ticket, $id]);
            $pdo->prepare('INSERT INTO complaint_updates (complaint_id, user_id, old_status, new_status, note, created_at) VALUES (?, ?, NULL, \'Pending\', \'Complaint filed.\', ?)')
                ->execute([$id, $u['id'], $ts]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        flash("Complaint $ticket filed. You'll see updates here as staff work on it.");
        redirect('complaint.php?id=' . $id);
    }
}

$pageTitle = 'File a complaint';
require __DIR__ . '/partials/header.php';
$input = 'w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30';
?>
<div class="mx-auto max-w-3xl">
    <a href="index.php" class="text-sm text-slate-500 hover:text-slate-800">← Back to dashboard</a>
    <h1 class="mt-2 text-2xl font-bold tracking-tight">File a complaint</h1>
    <p class="mb-6 text-sm text-slate-500">Tell us what's wrong. The hostel team will be notified on the complaint desk.</p>

    <?php if ($errors): ?>
        <ul class="mb-6 list-inside list-disc rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" class="space-y-6 rounded-xl bg-white p-6 ring-1 ring-slate-200 sm:p-8">
        <?= csrf_field() ?>

        <div>
            <label class="mb-2 block text-sm font-medium">What type of issue is it?</label>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <?php foreach ($categories as $c): ?>
                    <label data-category-tile class="flex cursor-pointer flex-col items-center gap-1 rounded-xl border border-slate-200 p-4 text-center transition hover:border-indigo-300">
                        <input type="radio" name="category_id" value="<?= $c['id'] ?>" class="sr-only" <?= $old['category_id'] === (int)$c['id'] ? 'checked' : '' ?> required>
                        <span class="text-2xl"><?= category_icon($c['slug']) ?></span>
                        <span class="text-sm font-medium"><?= e($c['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>

        <div>
            <label class="mb-1 block text-sm font-medium" for="title">Short title</label>
            <input id="title" name="title" maxlength="150" required placeholder="e.g. No water in 2nd floor washroom" value="<?= e($old['title']) ?>" class="<?= $input ?>">
        </div>

        <div>
            <div class="mb-1 flex justify-between">
                <label class="text-sm font-medium" for="description">Details</label>
                <span class="text-xs text-slate-400" data-counter-for="description"></span>
            </div>
            <textarea id="description" name="description" rows="5" maxlength="1000" required
                      placeholder="When did it start? Where exactly? Anything you've already tried?"
                      class="<?= $input ?>"><?= e($old['description']) ?></textarea>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="mb-1 block text-sm font-medium" for="room_no">Room / location</label>
                <input id="room_no" name="room_no" required value="<?= e($old['room_no']) ?>" class="<?= $input ?>">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Priority</label>
                <div class="flex gap-2">
                    <?php foreach (PRIORITIES as $p): ?>
                        <label class="flex-1">
                            <input type="radio" name="priority" value="<?= $p ?>" class="peer sr-only" <?= $old['priority'] === $p ? 'checked' : '' ?>>
                            <span class="block cursor-pointer rounded-lg border border-slate-300 py-2.5 text-center text-sm font-medium peer-checked:border-indigo-500 peer-checked:bg-indigo-50 peer-checked:text-indigo-700"><?= $p ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-3 border-t border-slate-100 pt-6">
            <a href="index.php" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium hover:bg-slate-50">Cancel</a>
            <button class="rounded-lg bg-indigo-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-indigo-700">Submit complaint</button>
        </div>
    </form>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
