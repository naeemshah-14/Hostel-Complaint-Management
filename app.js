// HostelDesk — small UI enhancements (no framework needed)
document.addEventListener('DOMContentLoaded', () => {
    // Mobile menu toggle
    const menuBtn = document.getElementById('menuBtn');
    const mobileNav = document.getElementById('mobileNav');
    menuBtn?.addEventListener('click', () => mobileNav.classList.toggle('hidden'));

    // Auto-dismiss flash messages
    document.querySelectorAll('.flash').forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity .4s';
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 400);
        }, 5000);
    });

    // Confirm dialogs: <form data-confirm="Are you sure?">
    document.querySelectorAll('form[data-confirm]').forEach(form => {
        form.addEventListener('submit', e => {
            if (!confirm(form.dataset.confirm)) e.preventDefault();
        });
    });

    // Category tile picker on the "File complaint" page
    const tiles = document.querySelectorAll('[data-category-tile]');
    tiles.forEach(tile => {
        tile.addEventListener('click', () => {
            tiles.forEach(t => t.classList.remove('ring-2', 'ring-indigo-500', 'bg-indigo-50'));
            tile.classList.add('ring-2', 'ring-indigo-500', 'bg-indigo-50');
            tile.querySelector('input').checked = true;
        });
        if (tile.querySelector('input').checked) tile.click();
    });

    // Character counter: <textarea data-maxlength="1000"> + <span data-counter-for="id">
    document.querySelectorAll('textarea[maxlength]').forEach(ta => {
        const counter = document.querySelector(`[data-counter-for="${ta.id}"]`);
        if (!counter) return;
        const update = () => counter.textContent = `${ta.value.length}/${ta.maxLength}`;
        ta.addEventListener('input', update);
        update();
    });

    // Instant client-side search filter on complaint table rows
    const quick = document.getElementById('quickSearch');
    quick?.addEventListener('input', () => {
        const q = quick.value.trim().toLowerCase();
        let visible = 0;
        document.querySelectorAll('[data-row]').forEach(row => {
            const match = row.textContent.toLowerCase().includes(q);
            row.classList.toggle('hidden', !match);
            if (match) visible++;
        });
        document.getElementById('noResults')?.classList.toggle('hidden', visible !== 0);
    });

    // Auto-submit filter selects
    document.querySelectorAll('select[data-autosubmit]').forEach(sel =>
        sel.addEventListener('change', () => sel.form.submit())
    );

    // Show the note box as required when resolving
    const statusSel = document.getElementById('statusSelect');
    const noteBox = document.getElementById('noteBox');
    statusSel?.addEventListener('change', () => {
        noteBox.placeholder = statusSel.value === 'Resolved'
            ? 'Describe how the issue was fixed (required)…'
            : 'Add a note for the resident (optional)…';
        noteBox.required = statusSel.value === 'Resolved';
    });
});
