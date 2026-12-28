<?php

namespace App\Helpers;

use App\Models\Section;
use App\Models\Topic;

class RestoreHelper
{
    /**
     * Restores a trashed topic to a section, along with the posts and views that were deleted with it.
     * Posts a moderator deleted before the topic stay deleted.
     */
    public static function restoreTopicToSection(Topic $topic, Section $section): void
    {
        if ($topic->deleted_at !== null) {
            SoftDeleteCascade::deletedWith($topic->posts(), $topic->deleted_at)->restore();
            SoftDeleteCascade::deletedWith($topic->views(), $topic->deleted_at)->restore();
            $topic->restore();
        }

        $topic->section_id = $section->id;
        $topic->save();
    }

    /**
     * Restores a trashed section into a destination section, along with the child sections,
     * topics and posts that were deleted with it.
     */
    public static function restoreSectionToSection(Section $deletedSection, Section $destinationSection): void
    {
        self::restoreSectionTree($deletedSection);

        $deletedSection->parent_id = $destinationSection->id;
        $deletedSection->save();
    }

    /**
     * Restores a section and, recursively, everything that was deleted with it, in place.
     */
    private static function restoreSectionTree(Section $section): void
    {
        $deletedAt = $section->deleted_at;

        if ($deletedAt === null) {
            return;
        }

        $childSections = SoftDeleteCascade::deletedWith(Section::where('parent_id', $section->id), $deletedAt)->get();
        $topics = SoftDeleteCascade::deletedWith($section->topics(), $deletedAt)->get();

        $section->restore();

        foreach ($topics as $topic) {
            self::restoreTopicToSection($topic, $section);
        }

        foreach ($childSections as $childSection) {
            self::restoreSectionTree($childSection);
        }
    }
}
