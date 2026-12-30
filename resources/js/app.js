import './bootstrap';
import * as bootstrap from 'bootstrap';

import { handleSpoilers } from './modules/spoilers';
import { handleCollapseIcons } from './modules/collapseIcons';
import { handleCogMenu } from './modules/cogMenu';
import { handlePopovers } from './modules/popover';
import { handlePostEditing } from './modules/postEditing';
import { handleConfirmToggles } from './modules/confirmToggles';
import { handleSettingsFolds } from './modules/settingsFold';

// Initialize all handlers
const init = () => {
    try {
        handleSpoilers();
        handleCollapseIcons();
        handleCogMenu();
        handlePopovers(bootstrap);
        handlePostEditing();
        handleConfirmToggles();
        handleSettingsFolds();
    } catch (error) {
        console.error('Error initializing event handlers:', error);
    }
};

// Run initialization when DOM is ready
document.addEventListener('DOMContentLoaded', init);