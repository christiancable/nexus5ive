<?php

namespace App\Helpers;

use App\Models\Section;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class TreeHelper
{
    public const CACHE_KEY = 'tree';

    /**
     * a flat index of all sections and topics
     *
     * @todo add in indication of age of sections and topics
     *
     * @return array
     */
    public static function tree()
    {
        $locations = Section::with(['topics' => function ($query) {
            $query->withoutGlobalScope('with_most_recent_post')
                ->select('id', 'title', 'intro', 'section_id', 'created_at')
                ->withLatestPostTime();
        }])->orderBy('title')->get(['id', 'title', 'intro']);
        $destinations = [];
        $oldenDays = now()->subMonths(12);
        $keyIndex = 0;
        foreach ($locations as $section) {
            $keyIndex++;
            if (
                $section['most_recent_post']
                && $section['most_recent_post']->updated_at->greaterThanOrEqualTo($oldenDays)
            ) {
                $recent = true;
            } else {
                $recent = false;
            }
            $destinations[] = [
                'key' => $keyIndex,
                'id' => $section['id'],
                'title' => $section['title'],
                'intro' => $section['intro'],
                'is_section' => true,
                'is_recent' => $recent,
            ];
            foreach ($section['topics'] as $topic) {
                $keyIndex++;
                $latestPostTime = $topic->most_recent_post_time;
                $recent = $latestPostTime !== null && $latestPostTime->greaterThanOrEqualTo($oldenDays);

                $destinations[] = [
                    'key' => $keyIndex,
                    'id' => $topic['id'],
                    'title' => $topic['title'],
                    'intro' => $topic['intro'],
                    'is_section' => false,
                    'is_recent' => $recent,
                ];
            }
        }

        return $destinations;
    }

    /**
     * The tree from the cache, building it first if it isn't there.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function cached(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => self::tree());
    }

    /**
     * Builds the tree again and caches it, after sections or topics change.
     */
    public static function rebuild(): void
    {
        Log::debug('Rebuilding Tree Cache');

        Cache::forget(self::CACHE_KEY);
        self::cached();
    }
}
