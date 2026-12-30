<?php

use Tests\BrowserTestCase;

// BrowserTestCase truncates the tables before and after each test, and recreates the
// migration-seeded default theme.
uses(BrowserTestCase::class)->in('Browser');

// Global browser timeout (ms) — generous for Docker
pest()->browser()->timeout(20000);

/**
 * Opens a panel's folded settings (<x-settings-fold>, #726) from its toggle, waiting out the slide.
 */
function openSettings(mixed $page, string $box): mixed
{
    return $page->click("[data-bs-target=\"#{$box}\"]")
        ->assertVisible("#{$box}")
        ->wait(0.4);
}
