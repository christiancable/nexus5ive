import { foldSettings } from './settingsFold';

const SELECTORS = {
    COG_MENU: '.cog-menu',
    COG_TOGGLE: '#cog-menu-toggle',
    EDIT_TOGGLE: '[data-edit-toggle]',
    EDIT_CANCEL: '[data-edit-cancel]',
    INTRO_EDITOR: '[data-intro-editor]',
};

/**
 * Shows a record's edit form (editing = true) or its view, and marks its cog button to match.
 * Announces the change with a bubbling `nexus:editing-changed` event from the button.
 */
export const setEditing = (button, editing) => {
    for (const [paneId, showing] of [[button.dataset.viewPane, !editing], [button.dataset.editPane, editing]]) {
        document.getElementById(paneId)?.classList.toggle('show', showing);
        document.getElementById(paneId)?.classList.toggle('active', showing);
    }
    button.classList.toggle('active', editing);
    button.setAttribute('aria-pressed', editing ? 'true' : 'false');
    button.dispatchEvent(new CustomEvent('nexus:editing-changed', { bubbles: true, detail: { editing } }));
};

/**
 * Cancel in an edit form puts back what the form opened with, intro editors included, folds its settings again,
 * and shows the record again.
 * The button names its record's cog button: data-edit-cancel="topic-12-tab-edit". A form for something new
 * (New topic, New section) leaves the value empty: Cancel clears it, and its own collapse closes the panel.
 */
const cancelEditing = (cancelButton) => {
    const form = cancelButton.closest('form');
    form?.reset();
    foldSettings(form);
    form?.querySelectorAll(SELECTORS.INTRO_EDITOR).forEach((editor) => {
        window.Livewire?.dispatch('intro-editor-revert', { inputId: editor.dataset.introEditor });
    });

    const editToggle = document.getElementById(cancelButton.dataset.editCancel);
    if (editToggle) {
        setEditing(editToggle, false);
    }
};

/**
 * Each record's cog button switches its edit form on and off.
 */
const handleEditToggles = () => {
    document.addEventListener('click', (event) => {
        const button = event.target.closest(SELECTORS.EDIT_TOGGLE);
        if (button) {
            setEditing(button, button.getAttribute('aria-pressed') !== 'true');
            return;
        }

        const cancelButton = event.target.closest(SELECTORS.EDIT_CANCEL);
        if (cancelButton) {
            cancelEditing(cancelButton);
        }
    });
};

/**
 * The page's Moderate/Edit switch shows the cog buttons while it is on.
 * Buttons forced on by the server (an author's own latest post) have no d-none to begin with and are left alone.
 */
export const handleCogMenu = () => {
    handleEditToggles();

    const cogToggle = document.querySelector(SELECTORS.COG_TOGGLE);
    if (!cogToggle) {
        return;
    }

    const hiddenMenus = [...document.querySelectorAll(SELECTORS.COG_MENU)].filter(menu => menu.classList.contains('d-none'));
    const sync = () => hiddenMenus.forEach(menu => menu.classList.toggle('d-none', !cogToggle.checked));

    cogToggle.addEventListener('change', sync);
    sync();
};
