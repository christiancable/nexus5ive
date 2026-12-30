const FOLD = '[data-settings-fold]';

/**
 * Opens or folds a panel's settings box (<x-settings-fold>) at once, without the slide,
 * keeping its toggle's aria-expanded and chevron in step.
 */
const setFolded = (box, folded) => {
    box.classList.toggle('show', !folded);
    const toggle = document.querySelector(`[data-bs-target="#${box.id}"]`);
    toggle?.setAttribute('aria-expanded', folded ? 'false' : 'true');
    toggle?.querySelector('.collapse-icon')?.classList.toggle('rotate-90', !folded);
};

/**
 * Cancel folds the settings again (cogMenu.js calls this after putting the form back).
 */
export const foldSettings = (form) => {
    form?.querySelectorAll(FOLD).forEach((box) => setFolded(box, true));
};

/**
 * The browser's own checks (a required moderator, Order below 0) can't show their message on a folded field,
 * so a folded box opens when one of its fields fails them, as it does for the server's errors.
 */
export const handleSettingsFolds = () => {
    document.addEventListener('invalid', (event) => {
        const box = event.target.closest?.(FOLD);
        if (box && !box.classList.contains('show')) {
            setFolded(box, false);
        }
    }, true);
};
