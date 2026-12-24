import { askToConfirm } from './ask.js';
import './forms.js';
import './hotels.js';
import './payments.js';
import './suppliers.js';
import './templates.js';
import './builder.js';
import './search.js';
import './print.js';

// The pages allow no code inside HTML attributes, so small behaviours are named
// by a data attribute and live here. The question is asked while the event is
// still on its way down, before anything else reacts to the form being sent.
// Forms that undo or remove something ask first, in the page's own dialog.
document.addEventListener('submit', (event) => {
    const form = event.target;
    const question = form.dataset?.confirm;
    if (!question || form.dataset.confirmed === 'yes') return;

    event.preventDefault();
    event.stopPropagation();
    askToConfirm(question).then((yes) => {
        if (!yes) return;
        form.dataset.confirmed = 'yes';
        form.requestSubmit(event.submitter);
        delete form.dataset.confirmed;
    });
}, true);

document.addEventListener('change', (event) => {
    if (event.target.matches('[data-auto-submit]')) event.target.form.submit();
});

document.addEventListener('focusin', (event) => {
    if (event.target.matches('[data-select-all]')) event.target.select();
});

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-set-name]');
    if (button) button.form.elements[button.dataset.setName].value = button.dataset.setValue;
});

// A button names the dialog it opens; anything marked data-dialog-close inside shuts it.
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-dialog-open]');
    if (opener) {
        const dialog = document.getElementById(opener.dataset.dialogOpen);
        if (dialog) {
            event.preventDefault();
            dialog.showModal();
            dialog.querySelector('[autofocus], input:not([type="hidden"])')?.focus();
        }
        return;
    }
    if (event.target.closest('[data-dialog-close]')) event.target.closest('dialog')?.close();
});

// A dialog whose form came back with mistakes opens again, showing them.
document.querySelectorAll('dialog[data-dialog-auto]').forEach((dialog) => dialog.showModal());

// Global duplicate-submission guard: disables submit controls while a form
// request is in flight, and restores them on back/forward-cache restore.
// Skips forms that already had their submission cancelled (e.g. a dismissed
// data-confirm question) since defaultPrevented
// is already set by the time this bubble-phase listener runs.
document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;

    const form = event.target;
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-busy')) return;

    // Wait until the browser has read the form: a disabled button's own
    // name and value would otherwise be left out of what is sent.
    setTimeout(() => {
        form.querySelectorAll('button[type="submit"]:not([disabled]), input[type="submit"]:not([disabled])').forEach((control) => {
            const isButton = control.tagName === 'BUTTON';
            control.dataset.busyOriginal = isButton ? control.innerHTML : control.value;
            const busyText = control.dataset.busyText || 'Processing…';
            if (isButton) {
                control.innerHTML = busyText;
            } else {
                control.value = busyText;
            }
            control.disabled = true;
            control.setAttribute('aria-busy', 'true');
        });
    });
});

// Browsers ignore autofocus when the address points at a part of the page, and
// jumping to that part clears the focus, so set it once the page has settled.
if (location.hash) {
    window.addEventListener('load', () => setTimeout(() => {
        if (document.activeElement === document.body) document.querySelector('[autofocus]')?.focus({ preventScroll: true });
    }));
}

// Date and time boxes open their calendar from a click anywhere in the box,
// not only on the small icon. Typing a date still works.
document.addEventListener('click', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !['date', 'datetime-local', 'month', 'week', 'time'].includes(input.type)) return;
    if (input.disabled || input.readOnly) return;

    try {
        input.showPicker();
    } catch {
        // Older browsers: the icon still opens it.
    }
});

// Application shell interactions — sidebar collapse, mobile drawer, theme
// toggle. Preferences persist to localStorage; the actual initial
// data-theme/data-sidebar-collapsed attributes are set synchronously in an
// inline <head> script (see layouts/app.blade.php) to avoid a flash.
document.addEventListener('DOMContentLoaded', () => {
    const root = document.documentElement;

    const syncThemeIcons = () => {
        const isDark = root.getAttribute('data-theme') === 'dark';
        document.querySelectorAll('.theme-icon-light').forEach((el) => { el.style.display = isDark ? 'none' : ''; });
        document.querySelectorAll('.theme-icon-dark').forEach((el) => { el.style.display = isDark ? '' : 'none'; });
    };
    syncThemeIcons();

    document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
        button.addEventListener('click', () => {
            const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            root.setAttribute('data-theme', next);
            localStorage.setItem('meridian-theme', next);
            syncThemeIcons();
        });
    });

    const collapseToggle = document.querySelector('[data-sidebar-collapse-toggle]');
    if (collapseToggle) {
        collapseToggle.addEventListener('click', () => {
            const collapsed = root.getAttribute('data-sidebar-collapsed') === 'true';
            if (collapsed) {
                root.removeAttribute('data-sidebar-collapsed');
            } else {
                root.setAttribute('data-sidebar-collapsed', 'true');
            }
            localStorage.setItem('meridian-sidebar-collapsed', String(!collapsed));
        });
    }

    const openMobileNav = () => { root.setAttribute('data-mobile-nav-open', 'true'); };
    const closeMobileNav = () => { root.removeAttribute('data-mobile-nav-open'); };

    document.querySelectorAll('[data-mobile-nav-open]').forEach((button) => {
        button.addEventListener('click', openMobileNav);
    });
    document.querySelectorAll('[data-mobile-nav-backdrop]').forEach((backdrop) => {
        backdrop.addEventListener('click', closeMobileNav);
    });
    const mobileLinks = document.querySelector('[data-mobile-nav-links]');
    if (mobileLinks) {
        mobileLinks.addEventListener('click', (event) => {
            if (event.target.closest('a')) closeMobileNav();
        });
    }
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeMobileNav();
    });
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-busy-original]').forEach((control) => {
        const isButton = control.tagName === 'BUTTON';
        if (isButton) {
            control.innerHTML = control.dataset.busyOriginal;
        } else {
            control.value = control.dataset.busyOriginal;
        }
        delete control.dataset.busyOriginal;
        control.disabled = false;
        control.removeAttribute('aria-busy');
    });
});

// Dashboard action desk: filter the worklist by type.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-desk-filter]');
    if (!button) return;

    const desk = button.closest('[data-desk]');
    const key = button.dataset.deskFilter;

    desk.querySelectorAll('[data-desk-filter]').forEach((el) => el.setAttribute('aria-pressed', String(el === button)));
    desk.querySelectorAll('[data-desk-row]').forEach((el) => { el.hidden = key !== '' && el.dataset.deskRow !== key; });
});

// "Add price", "Choose supplier" and the like: open the folded form they point
// at, bring it into view and put the cursor in the field to fill in.
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-open-target]');
    const target = link && document.getElementById(link.hash.slice(1));
    if (!target) return;

    event.preventDefault();
    for (let fold = target.closest('details'); fold; fold = fold.parentElement.closest('details')) fold.open = true;
    target.scrollIntoView({ behavior: 'smooth', block: 'center' });

    const field = link.dataset.focus && target.querySelector(`[name="${link.dataset.focus}"]`);
    (field || target.querySelector('summary, input, textarea, select'))?.focus({ preventScroll: true });
    target.classList.remove('is-pointed');
    void target.offsetWidth;
    target.classList.add('is-pointed');
});
