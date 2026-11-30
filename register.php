<?php
require __DIR__ . '/config.php';

if (current_user()) redirect('index.php');

$errors = [];
$old = ['name' => '', 'email' => '', 'room_no' => '', 'phone' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($old as $k => $_) $old[$k] = trim($_POST[$k] ?? '');
    $pass  = $_POST['password'] ?? '';
    $pass2 = $_POST['password_confirm'] ?? '';

    if (mb_strlen($old['name']) < 2)                      $errors[] = 'Please enter your full name.';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Please enter a valid email.';
    if ($old['room_no'] === '')                            $errors[] = 'Room number is required.';
    if (strlen($pass) < 8)                                 $errors[] = 'Password must be at least 8 characters.';
    if ($pass !== $pass2)                                  $errors[] = 'Passwords do not match.';

    if (!$errors) {
        $st = db()->prepare('SELECT 1 FROM users WHERE email = ?');
        $st->execute([$old['email']]);
        if ($st->fetch()) $errors[] = 'An account with that email already exists.';
    }

    if (!$errors) {
        // Self-registration always creates a resident. Staff/admin are created by an admin.
        $st = db()->prepare('INSERT INTO users (name, email, password, role, room_no, phone, is_active, created_at) VALUES (?, ?, ?, \'resident\', ?, ?, 1, ?)');
        $st->execute([$old['name'], $old['email'], password_hash($pass, PASSWORD_DEFAULT), $old['room_no'], $old['phone'] ?: null, now()]);
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)db()->lastInsertId();
        flash('Welcome, ' . $old['name'] . '! Your account is ready.');
        redirect('index.php');
    }
}

$pageTitle = 'Register';
require __DIR__ . '/partials/header.php';
$input = 'w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30';
?>
<div class="mx-auto mt-4 max-w-lg rounded-2xl bg-white p-8 shadow-xl ring-1 ring-slate-200 sm:p-10">
    <div class="mb-6 flex items-center gap-3">
        <span class="grid h-10 w-10 place-items-center rounded-lg bg-indigo-600 text-white">🏠</span>
        <div>
            <h2 class="text-xl font-semibold">Create a resident account</h2>
            <p class="text-sm text-slate-500">You'll be able to file and track complaints.</p>
        </div>
    </div>

    <?php if ($errors): ?>
        <ul class="mb-6 list-inside list-disc rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            <?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" class="space-y-4">
        <?= csrf_field() ?>
        <div>
            <label class="mb-1 block text-sm font-medium">Full name</label>
            <input name="name" required value="<?= e($old['name']) ?>" class="<?= $input ?>">
        </div>
        <div>
            <label class="mb-1 block text-sm font-medium">Email</label>
            <input name="email" type="email" required value="<?= e($old['email']) ?>" class="<?= $input ?>">
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="mb-1 block text-sm font-medium">Room no.</label>
                <input name="room_no" required placeholder="e.g. B-204" value="<?= e($old['room_no']) ?>" class="<?= $input ?>">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Phone <span class="text-slate-400">(optional)</span></label>
                <input name="phone" value="<?= e($old['phone']) ?>" class="<?= $input ?>">
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
            <div>
                <label class="mb-1 block text-sm font-medium">Password</label>
                <input name="password" type="password" minlength="8" required class="<?= $input ?>">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium">Confirm</label>
                <input name="password_confirm" type="password" minlength="8" required class="<?= $input ?>">
            </div>
        </div>
        <button class="w-full rounded-lg bg-indigo-600 py-2.5 font-medium text-white hover:bg-indigo-700">Create account</button>
    </form>
    <p class="mt-6 text-center text-sm text-slate-500">Already registered? <a href="login.php" class="font-medium text-indigo-600 hover:underline">Sign in</a></p>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
