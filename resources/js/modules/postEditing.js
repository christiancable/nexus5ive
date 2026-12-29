import { setEditing } from './cogMenu';

/**
 * Editing a post in place, from the cog button above it.
 *
 * - While any post is being edited, the new-post editor is hidden, so only one editor shows.
 * - Cancel in the editor (PostCompose::cancel) dispatches post-edit-cancelled; the post is shown again.
 */
const SELECTORS = {
    NEW_POST: '#new-post',
    ACTIVE_EDIT_PANE: '.tab-pane.active[id^="post-"][id$="-edit"]',
};

const syncNewPostEditor = () => {
    const newPost = document.querySelector(SELECTORS.NEW_POST);
    if (newPost) {
        newPost.classList.toggle('d-none', document.querySelector(SELECTORS.ACTIVE_EDIT_PANE) !== null);
    }
};

export const handlePostEditing = () => {
    document.addEventListener('nexus:editing-changed', syncNewPostEditor);

    window.addEventListener('post-edit-cancelled', (event) => {
        const editToggle = document.getElementById(`post-${event.detail.postId}-tab-edit`);
        if (editToggle) {
            setEditing(editToggle, false);
        }
    });

    syncNewPostEditor();
};
