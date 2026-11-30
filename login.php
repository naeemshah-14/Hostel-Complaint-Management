<?php
require __DIR__ . '/config.php';

if (current_user()) redirect('index.php');

$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';

    $st = db()->prepare('SELECT id, password, is_active FROM users WHERE email = ?');
    $st->execute([$email]);
    $row = $st->fetch();

    if (!$row || !password_verify($pass, $row['password'])) {
        $error = 'Incorrect email or password.';
    } elseif ((int)$row['is_active'] !== 1) {
        $error = 'This account has been deactivated. Contact the hostel office.';
    } else {
        session_regenerate_id(true);
        $_SESSION['uid'] = (int)$row['id'];
        redirect('index.php');
    }
}

$pageTitle = 'Sign in';
require __DIR__ . '/partials/header.php';
?>
<div class="mx-auto mt-8 grid max-w-5xl overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-slate-200 md:grid-cols-2">
    <div class="hidden flex-col justify-between bg-gradient-to-br from-indigo-600 to-violet-700 p-10 text-white md:flex">
        <div>
            <div class="mb-6 grid h-12 w-12 place-items-center rounded-xl bg-white/15 text-2xl">🏠</div>
            <h1 class="text-3xl font-bold leading-tight">Hostel complaints,<br>handled properly.</h1>
            <p class="mt-4 text-indigo-100">Report water, Wi-Fi and electricity issues in seconds and follow every update until it's fixed.</p>
        </div>
        <ul class="space-y-3 text-sm text-indigo-100">
            <li>💧 Water &nbsp; 📶 Wi-Fi &nbsp; ⚡ Electricity &nbsp; 🔧 Plumbing</li>
            <li>✓ Live status: Pending → In Progress → Resolved</li>
            <li>✓ Full history of every complaint</li>
        </ul>
    </div>

    <div class="p-8 sm:p-10">
        <h2 class="text-2xl font-semibold">Sign in to <?= APP_NAME ?></h2>
        <p class="mt-1 text-sm text-slate-500">Residents, staff and admins all sign in here.</p>

        <?php if ($error): ?>
            <div class="mt-6 rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" class="mt-6 space-y-4">
            <?= csrf_field() ?>
            <div>
                <label class="mb-1 block text-sm font-medium" for="email">Email</label>
                <input id="email" name="email" type="email" required value="<?= e($email) ?>"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            </div>
            <div>
                <label class="mb-1 block text-sm font-medium" for="password">Password</label>
                <input id="password" name="password" type="password" required
                       class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            </div>
            <button class="w-full rounded-lg bg-indigo-600 py-2.5 font-medium text-white hover:bg-indigo-700">Sign in</button>
        </form>

        <p class="mt-6 text-center text-sm text-slate-500">New resident? <a href="register.php" class="font-medium text-indigo-600 hover:underline">Create an account</a></p>

        <div class="mt-8 rounded-lg bg-slate-50 p-4 text-xs text-slate-600">
            <p class="mb-2 font-semibold text-slate-700">Demo accounts (password: <code>password123</code>)</p>
            <div class="grid grid-cols-1 gap-1 sm:grid-cols-3">
                <?php foreach (['resident@hostel.test' => 'Resident', 'staff@hostel.test' => 'Staff', 'admin@hostel.test' => 'Admin'] as $em => $lbl): ?>
                    <button type="button" class="rounded border border-slate-200 bg-white px-2 py-1.5 text-left hover:border-indigo-300"
                            onclick="document.getElementById('email').value='<?= $em ?>';document.getElementById('password').value='password123';">
                        <span class="font-medium"><?= $lbl ?></span><br><span class="text-slate-400"><?= $em ?></span>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/partials/footer.php'; ?>
