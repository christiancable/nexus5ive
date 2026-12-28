<?php

namespace App\Helpers;

use App\Models\Section;
use App\Models\Topic;
use App\Models\User;

/**
 * Breadcrumb trails, from the home section to the current page. Each crumb has a title and
 * a route; the current page comes last with a null route, so it is shown unlinked.
 */
class BreadcrumbHelper
{
    /**
     * Home → each parent section → the topic.
     *
     * @return list<array{title: string, route: string|null}>
     */
    public static function breadcrumbForTopic(Topic $topic): array
    {
        return [...self::sectionTrail($topic->section), self::crumb($topic->title)];
    }

    /**
     * Home → each parent section → the section.
     *
     * @return list<array{title: string, route: string|null}>
     */
    public static function breadcrumbForSection(Section $section): array
    {
        return [...self::sectionTrail($section->parent), self::crumb($section->title)];
    }

    /**
     * Home → a page which isn't a topic or a section, such as Search.
     *
     * @return list<array{title: string, route: string|null}>
     */
    public static function breadcrumbForUtility(string $location): array
    {
        return [...self::homeTrail(), self::crumb($location)];
    }

    /**
     * Home → Users → the user's profile.
     *
     * @return list<array{title: string, route: string|null}>
     */
    public static function breadcrumbForUser(User $user): array
    {
        return [...self::homeTrail(), self::crumb('Users', route('users.index')), self::crumb($user->username)];
    }

    /**
     * @return array{title: string, route: string|null}
     */
    private static function crumb(string $title, ?string $route = null): array
    {
        return ['title' => $title, 'route' => $route];
    }

    /**
     * Linked crumbs for a section and every section above it, home first.
     *
     * @return list<array{title: string, route: string|null}>
     */
    private static function sectionTrail(?Section $section): array
    {
        $trail = [];

        while ($section !== null) {
            array_unshift($trail, self::crumb($section->title, route('section.show', ['section' => $section->id])));
            $section = $section->parent;
        }

        return $trail;
    }

    /**
     * A linked crumb for the home section, or nothing before the BBS has one.
     *
     * @return list<array{title: string, route: string|null}>
     */
    private static function homeTrail(): array
    {
        $home = Section::home();

        return $home ? self::sectionTrail($home) : [];
    }
}
