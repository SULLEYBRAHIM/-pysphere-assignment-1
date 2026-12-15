// Progressive enhancements only; every page works without JavaScript.
document.addEventListener('DOMContentLoaded', () => {
    // Ask before destructive or irreversible submissions.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    document.querySelectorAll('[data-print]').forEach((btn) => btn.addEventListener('click', () => window.print()));

    // Sidebar: on wide screens the menu button hides or shows it and the choice is remembered;
    // on phones it slides over the page and closes on the backdrop, the close button or Escape.
    const store = {
        get: (k) => { try { return localStorage.getItem(k); } catch { return null; } },
        set: (k, v) => { try { localStorage.setItem(k, v); } catch { /* storage blocked */ } },
    };
    const toggle = document.querySelector('[data-toggle-nav]');
    const sidebar = document.getElementById('sidebar');
    const phone = window.matchMedia('(max-width: 860px)');
    const isOpen = () => (phone.matches ? sidebar.classList.contains('open') : !document.body.classList.contains('nav-hidden'));
    const setNav = (open, remember) => {
        if (!sidebar) return;
        if (phone.matches) {
            sidebar.classList.toggle('open', open);
        } else {
            document.body.classList.toggle('nav-hidden', !open);
            if (remember) store.set('ayu-nav', open ? 'shown' : 'hidden');
        }
        toggle?.setAttribute('aria-expanded', String(open));
    };
    const reset = () => {
        sidebar?.classList.remove('open');
        document.body.classList.toggle('nav-hidden', !phone.matches && store.get('ayu-nav') === 'hidden');
        toggle?.setAttribute('aria-expanded', String(isOpen()));
    };
    if (toggle && sidebar) {
        reset();
        toggle.addEventListener('click', () => setNav(!isOpen(), true));
        document.querySelectorAll('[data-close-nav]').forEach((el) => el.addEventListener('click', () => { setNav(false, true); toggle.focus(); }));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && phone.matches && isOpen()) { setNav(false); toggle.focus(); }
        });
        phone.addEventListener('change', reset);
        sidebar.querySelectorAll('nav a').forEach((a) => a.addEventListener('click', () => { if (phone.matches) setNav(false); }));
    }

    // Section dropdowns: the current page's list starts open; lists the user opens stay open.
    const opened = new Set((store.get('ayu-nav-open') || '').split(',').filter(Boolean));
    document.querySelectorAll('[data-nav-item]').forEach((item) => {
        const button = item.querySelector('.nav-sub-toggle');
        const list = item.querySelector('.nav-sub');
        const show = (open) => {
            item.classList.toggle('open', open);
            list.hidden = !open;
            button.setAttribute('aria-expanded', String(open));
        };
        if (opened.has(item.dataset.navItem)) show(true);
        button.addEventListener('click', () => {
            const open = button.getAttribute('aria-expanded') !== 'true';
            show(open);
            if (open) opened.add(item.dataset.navItem); else opened.delete(item.dataset.navItem);
            store.set('ayu-nav-open', [...opened].join(','));
        });
    });

    // A link to a collapsed form (#new) opens it.
    const openTarget = () => {
        const id = decodeURIComponent(location.hash.slice(1));
        const target = id && document.getElementById(id);
        if (target instanceof HTMLDetailsElement) target.open = true;
    };
    openTarget();
    window.addEventListener('hashchange', openTarget);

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
