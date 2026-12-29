<?php

use Tests\BrowserTestCase;

// BrowserTestCase truncates the tables before and after each test, and recreates the
// migration-seeded default theme.
uses(BrowserTestCase::class)->in('Browser');

// Global browser timeout (ms) — generous for Docker
pest()->browser()->timeout(20000);
