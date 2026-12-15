// Progressive enhancements only; every page works without JavaScript.
document.addEventListener('DOMContentLoaded', () => {
    // Ask before destructive or irreversible submissions.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    document.querySelectorAll('[data-print]').forEach((btn) => btn.addEventListener('click', () => window.print()));

    const toggle = document.querySelector('[data-toggle-nav]');
    const sidebar = document.getElementById('sidebar');
    if (toggle && sidebar) {
        toggle.addEventListener('click', () => {
            const open = sidebar.classList.toggle('open');
            toggle.setAttribute('aria-expanded', String(open));
        });
    }

    // Show fields only relevant to the chosen option: <div data-show-when="category=monthly">
    document.querySelectorAll('[data-show-when]').forEach((el) => {
        const [name, values] = el.dataset.showWhen.split('=');
        const control = document.querySelector(`[name="${name}"]`);
        if (!control) return;
        const allowed = values.split('|');
        const update = () => { el.hidden = !allowed.includes(control.value); };
        control.addEventListener('change', update);
        update();
    });

    // Filter long <select> lists: <input data-filter-select="obligation_id">
    document.querySelectorAll('[data-filter-select]').forEach((input) => {
        const select = document.getElementById(input.dataset.filterSelect);
        if (!select) return;
        input.addEventListener('input', () => {
            const q = input.value.trim().toLowerCase();
            let first = null;
            Array.from(select.options).forEach((opt) => {
                const match = !q || opt.text.toLowerCase().includes(q) || opt.value === '';
                opt.hidden = !match;
                if (match && !first && opt.value !== '') first = opt;
            });
            if (first && select.selectedOptions[0]?.hidden) select.value = first.value;
        });
    });

    // Mark every attendance radio in a column at once.
    document.querySelectorAll('[data-mark-all]').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.querySelectorAll(`input[type=radio][value="${btn.dataset.markAll}"]`).forEach((r) => { r.checked = true; });
        });
    });
});
