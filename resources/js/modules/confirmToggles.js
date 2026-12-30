/**
 * A button that opens a confirmation step (such as Archive… in the edit topic panel), or a panel in its place
 * (such as "Start a new topic"), steps aside while it is open and comes back when it is closed.
 *
 * Mark the button with data-confirm-toggle and point it at the confirmation with data-bs-target, as for any collapse.
 * Focus moves into it when it opens (to the element marked data-autofocus, or else its first button), and back to the
 * toggle when it closes.
 */
const CONFIRM_TOGGLE = '[data-confirm-toggle]';

export const handleConfirmToggles = () => {
    document.querySelectorAll(CONFIRM_TOGGLE).forEach((toggle) => {
        const confirmation = document.querySelector(toggle.dataset.bsTarget);
        if (!confirmation) {
            return;
        }

        confirmation.addEventListener('show.bs.collapse', (event) => {
            if (event.target === confirmation) {
                toggle.classList.add('d-none');
            }
        });
        confirmation.addEventListener('shown.bs.collapse', (event) => {
            if (event.target === confirmation) {
                (confirmation.querySelector('[data-autofocus]') ?? confirmation.querySelector('button'))?.focus();
            }
        });
        confirmation.addEventListener('hidden.bs.collapse', (event) => {
            if (event.target === confirmation) {
                toggle.classList.remove('d-none');
                toggle.focus();
            }
        });
    });
};
