const SELECTORS = {
    COG_MENU: '.cog-menu',
    COG_TOGGLE: '#cog-menu-toggle'
};

/**
 * The page's Moderate/Edit switch shows the cog menus while it is on.
 * Menus forced on by the server (an author's own latest post) have no d-none to begin with and are left alone.
 */
export const handleCogMenu = () => {
    const cogToggle = document.querySelector(SELECTORS.COG_TOGGLE);
    if (!cogToggle) {
        return;
    }

    const hiddenMenus = [...document.querySelectorAll(SELECTORS.COG_MENU)].filter(menu => menu.classList.contains('d-none'));
    const sync = () => hiddenMenus.forEach(menu => menu.classList.toggle('d-none', !cogToggle.checked));

    cogToggle.addEventListener('change', sync);
    sync();
};
