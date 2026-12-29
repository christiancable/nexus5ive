<?php

namespace App\Helpers;

use App\Models\Section;
use App\Models\Topic;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * Soft deletes cascade from sections to their child sections and topics, and from topics
 * to their posts and views. Children deleted by a cascade get exactly the parent's deleted_at,
 * which is how a restore tells them apart from children that were deleted on their own earlier,
 * however shortly before. Deletions made before this rule were given the same exact times by
 * the align_legacy_cascade_deletion_times migration.
 */
class SoftDeleteCascade
{
    /**
     * Soft deletes a topic's posts and views at the given time.
     * Posts and views that are already deleted keep their own time.
     */
    public static function deleteTopicChildren(Topic $topic, CarbonInterface $deletedAt): void
    {
        $topic->posts()->update(['deleted_at' => $deletedAt]);
        $topic->views()->update(['deleted_at' => $deletedAt]);
    }

    /**
     * Soft deletes a section's child sections and topics, and everything under them, at the given time.
     */
    public static function deleteSectionChildren(Section $section, CarbonInterface $deletedAt): void
    {
        foreach ($section->sections as $childSection) {
            self::markDeleted($childSection, $deletedAt);
            self::deleteSectionChildren($childSection, $deletedAt);
        }

        foreach ($section->topics as $topic) {
            self::markDeleted($topic, $deletedAt);
            self::deleteTopicChildren($topic, $deletedAt);
        }
    }

    /**
     * Narrows a query to trashed rows that were deleted along with a parent deleted at the given time.
     *
     * @template TQuery of Builder|Relation
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public static function deletedWith(Builder|Relation $query, CarbonInterface $parentDeletedAt): Builder|Relation
    {
        // a deleted_at equal to the parent's is never null, so this only ever matches trashed rows
        return $query->withoutGlobalScope(SoftDeletingScope::class)
            ->where($query->getModel()->qualifyColumn('deleted_at'), $parentDeletedAt);
    }

    /**
     * Sets deleted_at without firing model events: the parent's own events already
     * cover the cache invalidation for everything beneath it.
     */
    private static function markDeleted(Model $model, CarbonInterface $deletedAt): void
    {
        $model->forceFill(['deleted_at' => $deletedAt])->saveQuietly();
    }
}
