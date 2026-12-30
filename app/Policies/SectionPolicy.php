<?php

namespace App\Policies;

use App\Models\Section;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class SectionPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view the section.
     *
     * @return mixed
     */
    public function view(User $user, Section $section)
    {
        //
    }

    /**
     * a user can create a section if they moderate the current section (admins moderate every section)
     *
     * @return bool
     */
    public function create(User $user, Section $currentSection)
    {
        return $user->canModerate($currentSection);
    }

    /**
     * a section can only be updated by the moderator or the moderator of the parent section
     *
     * @return bool
     */
    public function update(User $user, Section $section)
    {
        if ($user->canModerate($section)) {
            return true;
        }

        // note the section might not have a parent
        return $section->parent !== null && $user->canModerate($section->parent);
    }

    /**
     * Who looks after a section is decided from above it: by whoever moderates its parent.
     * The home section has no parent, so only an admin can change its moderator.
     */
    public function changeModerator(User $user, Section $section): bool
    {
        return $section->parent !== null ? $user->canModerate($section->parent) : $user->isAdmin();
    }

    /**
     * A section's order is its place among its parent's sections, so whoever moderates the parent sets it.
     * The home section has nothing to sit among.
     */
    public function reorder(User $user, Section $section): bool
    {
        return $section->parent !== null && $user->canModerate($section->parent);
    }

    /**
     * can a user move the section into the destinationSection
     *   - only if the user moderates the sections parent and the destination section
     *
     * @return bool
     */
    public function move(User $user, Section $section, Section $destinationSection)
    {
        // the home section has no parent and cannot be moved
        return $section->parent !== null
            && $user->canModerate($section->parent)
            && $user->canModerate($destinationSection);
    }

    /**
     * Determine whether the user can delete the section.
     * - a user can delete a section if they are the moderator of the parent section
     *
     * @return bool
     */
    public function delete(User $user, Section $section)
    {
        // the home section has no parent and cannot be deleted, even by an admin
        return $section->parent !== null && $user->canModerate($section->parent);
    }

    /**
     * Determine whether the user can restore the section
     *
     * a section can only be restored by user who
     * - moderates the trashed section
     * - moderates the destination section
     *
     * @return bool
     */
    public function restore(User $user, Section $trashedSection, Section $destinationSection)
    {
        return $user->canModerate($trashedSection) && $user->canModerate($destinationSection);
    }
}
