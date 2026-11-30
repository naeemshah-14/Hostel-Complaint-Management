<?php
/** @var string $pageTitle */
$u = current_user();
$active = basename($_SERVER['SCRIPT_NAME']);
$nav = [];
if ($u) {
    $nav[] = ['index.php', 'Dashboard'];
    if ($u['role'] === 'resident') $nav[] = ['new_complaint.php', 'File Complaint'];
    if ($u['role'] === 'admin')    $nav[] = ['users.php', 'Users'];
}
$roleColor = ['admin' => 'bg-violet-100 text-violet-700', 'staff' => 'bg-sky-100 text-sky-700', 'resident' => 'bg-emerald-100 text-emerald-700'];
?>
<!DOCTYPE html>
<html lang="en" class="h-full bg-slate-50">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e(($pageTitle ?? 'Home') . ' · ' . APP_NAME) ?></title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui'] } } } }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body class="h-full font-sans text-slate-800 antialiased">
<?php if ($u): ?>
<header class="sticky top-0 z-30 border-b border-slate-200 bg-white/90 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between px-4 sm:px-6">
        <a href="index.php" class="flex items-center gap-2">
            <span class="grid h-9 w-9 place-items-center rounded-lg bg-indigo-600 text-lg text-white">🏠</span>
            <span class="text-lg font-semibold tracking-tight"><?= APP_NAME ?></span>
        </a>
        <nav class="hidden items-center gap-1 md:flex">
            <?php foreach ($nav as [$href, $label]): ?>
                <a href="<?= $href ?>" class="rounded-md px-3 py-2 text-sm font-medium <?= $active === $href ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600 hover:bg-slate-100' ?>"><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
        <div class="flex items-center gap-3">
            <div class="hidden text-right sm:block">
                <div class="text-sm font-medium"><?= e($u['name']) ?></div>
                <span class="rounded px-1.5 py-0.5 text-[11px] font-semibold uppercase tracking-wide <?= $roleColor[$u['role']] ?>"><?= e($u['role']) ?></span>
            </div>
            <a href="logout.php" class="rounded-md border border-slate-300 px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-100">Sign out</a>
            <button id="menuBtn" class="rounded-md p-2 text-slate-600 hover:bg-slate-100 md:hidden" aria-label="Menu">☰</button>
        </div>
    </div>
    <nav id="mobileNav" class="hidden border-t border-slate-200 px-4 py-2 md:hidden">
        <?php foreach ($nav as [$href, $label]): ?>
            <a href="<?= $href ?>" class="block rounded-md px-3 py-2 text-sm font-medium <?= $active === $href ? 'bg-indigo-50 text-indigo-700' : 'text-slate-600' ?>"><?= $label ?></a>
        <?php endforeach; ?>
    </nav>
</header>
<?php endif; ?>

<main class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
    <div id="flashes" class="mb-6 space-y-2">
        <?php
        $flashCls = [
            'success' => 'border-emerald-200 bg-emerald-50 text-emerald-800',
            'error'   => 'border-rose-200 bg-rose-50 text-rose-800',
            'warning' => 'border-amber-200 bg-amber-50 text-amber-800',
        ];
        foreach (take_flashes() as $f): ?>
            <div class="flash flex items-start justify-between rounded-lg border px-4 py-3 text-sm <?= $flashCls[$f['type']] ?? $flashCls['success'] ?>">
                <span><?= e($f['msg']) ?></span>
                <button type="button" class="ml-4 opacity-60 hover:opacity-100" onclick="this.parentElement.remove()">✕</button>
            </div>
        <?php endforeach; ?>
    </div>
