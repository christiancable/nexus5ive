<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Restores bring back only the children whose deleted_at matches their parent's exactly
 * (SoftDeleteCascade). The old cascade deleted children one by one just before their parent,
 * so their times are a few seconds earlier. This gives those children their parent's exact
 * time, once, so they are restored with it.
 *
 * In the live data, posts were at most 1 second before their topic and topics at most
 * 4 seconds before their section. Anything deleted more than WINDOW_SECONDS before its parent
 * was deleted on its own and keeps its time, so it stays deleted when the parent is restored.
 */
return new class extends Migration
{
    private const WINDOW_SECONDS = 10;

    public function up(): void
    {
        DB::transaction(function () {
            foreach (DB::table('topics')->whereNotNull('deleted_at')->get(['id', 'deleted_at']) as $topic) {
                $this->alignTopicChildren($topic->id, $topic->deleted_at, $topic->deleted_at);
            }

            $trashedSections = DB::table('sections')->whereNotNull('deleted_at')->get(['id', 'parent_id', 'deleted_at'])->keyBy('id');

            foreach ($trashedSections as $section) {
                $parent = $trashedSections->get($section->parent_id);

                if ($parent === null || ! $this->deletedWith($section->deleted_at, $parent->deleted_at)) {
                    $this->alignSection($section, $trashedSections, $section->deleted_at);
                }
            }
        });
    }

    /**
     * The children's original times aren't kept, so this can't be undone.
     */
    public function down(): void {}

    /**
     * Gives a section, and everything deleted with it, the given deletion time.
     *
     * @param  Collection<array-key, stdClass>  $trashedSections  rows with id, parent_id and deleted_at
     */
    private function alignSection(stdClass $section, Collection $trashedSections, string $deletedAt): void
    {
        $originalDeletedAt = $section->deleted_at;
        DB::table('sections')->where('id', $section->id)->update(['deleted_at' => $deletedAt]);

        foreach ($trashedSections->where('parent_id', $section->id) as $childSection) {
            if ($this->deletedWith($childSection->deleted_at, $originalDeletedAt)) {
                $this->alignSection($childSection, $trashedSections, $deletedAt);
            }
        }

        $topics = DB::table('topics')
            ->where('section_id', $section->id)
            ->whereBetween('deleted_at', $this->window($originalDeletedAt))
            ->get(['id', 'deleted_at']);

        foreach ($topics as $topic) {
            DB::table('topics')->where('id', $topic->id)->update(['deleted_at' => $deletedAt]);
            $this->alignTopicChildren($topic->id, $topic->deleted_at, $deletedAt);
        }
    }

    /**
     * Gives the posts and views deleted with a topic the given deletion time.
     */
    private function alignTopicChildren(int $topicId, string $topicDeletedAt, string $deletedAt): void
    {
        foreach (['posts', 'views'] as $table) {
            DB::table($table)
                ->where('topic_id', $topicId)
                ->whereBetween('deleted_at', $this->window($topicDeletedAt))
                ->update(['deleted_at' => $deletedAt]);
        }
    }

    private function deletedWith(string $childDeletedAt, string $parentDeletedAt): bool
    {
        return Carbon::parse($childDeletedAt)->between(...$this->window($parentDeletedAt));
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function window(string $parentDeletedAt): array
    {
        $parent = Carbon::parse($parentDeletedAt);

        return [$parent->copy()->subSeconds(self::WINDOW_SECONDS), $parent];
    }
};
