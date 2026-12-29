/**
 * Editing a post in place, from its cog menu's Edit tab.
 *
 * - While any post is being edited, the new-post editor is hidden, so only one editor shows.
 * - Cancel in the editor (PostCompose::cancel) dispatches post-edit-cancelled; the post's View tab is shown again.
 */
const SELECTORS = {
    NEW_POST: '#new-post',
    ACTIVE_EDIT_PANE: '.tab-pane.active[id^="post-"][id$="-edit"]',
};

const POST_TAB = /^post-\d+-tab-(view|edit)$/;

const syncNewPostEditor = () => {
    const newPost = document.querySelector(SELECTORS.NEW_POST);
    if (newPost) {
        newPost.classList.toggle('d-none', document.querySelector(SELECTORS.ACTIVE_EDIT_PANE) !== null);
    }
};

export const handlePostEditing = (bootstrap) => {
    document.addEventListener('shown.bs.tab', (event) => {
        if (POST_TAB.test(event.target.id)) {
            syncNewPostEditor();
        }
    });

    window.addEventListener('post-edit-cancelled', (event) => {
        const viewTab = document.getElementById(`post-${event.detail.postId}-tab-view`);
        if (!viewTab) {
            return;
        }
        bootstrap.Tab.getOrCreateInstance(viewTab).show();

        // Showing a tab that lives in a dropdown also opens the dropdown; a click on an item would have closed it.
        const cogToggle = viewTab.closest('.dropdown')?.querySelector('[data-bs-toggle="dropdown"]');
        if (cogToggle) {
            bootstrap.Dropdown.getOrCreateInstance(cogToggle).hide();
        }
    });

    syncNewPostEditor();
};
