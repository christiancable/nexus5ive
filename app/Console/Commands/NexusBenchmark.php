<?php

namespace App\Console\Commands;

use App\Helpers\TopicHelper;
use App\Helpers\TreeHelper;
use App\Models\Post;
use App\Models\Section;
use App\Models\Topic;
use App\Models\User;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionMethod;
use RuntimeException;

class NexusBenchmark extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'nexus:benchmark
        {--migration=database/migrations/2026_12_28_192926_add_post_ordering_indexes.php : The migration to compare before and after}
        {--database=testing_benchmark : Scratch database to seed and benchmark against (must start with "testing")}
        {--posts=300000 : Number of posts to seed}
        {--iterations=15 : Timed runs per query}
        {--fresh : Drop and re-seed the scratch database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Benchmark hot queries before and after a migration, against a seeded scratch database';

    /**
     * Ids of the rows each benchmark targets.
     *
     * @var array<string, int>
     */
    private array $targets = [];

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to run in production.');

            return self::FAILURE;
        }

        $database = (string) $this->option('database');
        $migration = (string) $this->option('migration');

        if (! Str::startsWith($database, 'testing') || $database === config('database.connections.mysql.database')) {
            $this->error('The scratch database name must start with "testing" and differ from the app database.');

            return self::FAILURE;
        }

        if (! file_exists(base_path($migration))) {
            $this->error("Migration not found: {$migration}");

            return self::FAILURE;
        }

        $this->useScratchDatabase($database);

        $postCount = (int) $this->option('posts');
        $isSeeded = Schema::hasTable('posts') && DB::table('posts')->count() >= $postCount;
        if ($this->option('fresh') || ! $isSeeded) {
            $this->callSilently('migrate:fresh', ['--force' => true]);
            $this->seed($postCount);
        } else {
            $this->callSilently('migrate', ['--force' => true]);
        }

        $this->pickTargets();

        $this->info('Rolling back the migration under test…');
        $this->callSilently('migrate:rollback', ['--path' => $migration, '--force' => true]);
        $before = $this->runBenchmarks();

        $this->info('Applying the migration under test…');
        $this->callSilently('migrate', ['--path' => $migration, '--force' => true]);
        $after = $this->runBenchmarks();

        $this->report($before, $after);

        return self::SUCCESS;
    }

    /**
     * Points the default connection at the scratch database, creating it if needed.
     */
    private function useScratchDatabase(string $database): void
    {
        DB::statement("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        config([
            'database.connections.benchmark' => array_merge(config('database.connections.mysql'), ['database' => $database]),
            'database.default' => 'benchmark',
            'cache.default' => 'array',
            'session.driver' => 'array',
        ]);

        DB::purge('benchmark');
        DB::setDefaultConnection('benchmark');

        $this->info("Using scratch database {$database}");
    }

    /**
     * Seeds a skewed, BBS-shaped dataset with bulk inserts.
     */
    private function seed(int $postCount): void
    {
        $userCount = 300;
        $sectionCount = 40;
        $topicCount = 2000;
        $now = Carbon::now();
        $start = $now->copy()->subYears(20);
        $paragraphs = collect(range(1, 50))->map(fn () => fake()->paragraph(4))->all();

        $this->info("Seeding {$userCount} users, {$sectionCount} sections, {$topicCount} topics, {$postCount} posts…");

        $this->bulkInsert('users', $userCount, fn (int $i) => [
            'name' => "User {$i}",
            'email' => "user{$i}@example.test",
            'username' => "user{$i}",
            'password' => 'not-a-real-hash',
            'email_verified_at' => $now,
            'created_at' => $start,
            'updated_at' => $now,
        ]);

        $this->bulkInsert('sections', $sectionCount, fn (int $i) => [
            'title' => "Section {$i}",
            'intro' => "About section {$i}",
            'user_id' => 1,
            'parent_id' => $i === 1 ? null : 1,
            'weight' => $i,
            'allow_user_topics' => $i % 2 === 0,
            'created_at' => $start,
            'updated_at' => $now,
        ]);

        $this->bulkInsert('topics', $topicCount, fn (int $i) => [
            'title' => "Topic {$i}",
            'intro' => "About topic {$i}",
            'section_id' => ($i % $sectionCount) + 1,
            'weight' => $i,
            'sticky' => $i % 97 === 0,
            'created_at' => $start,
            'updated_at' => $now,
        ]);

        // Topic popularity follows a power law: a few topics hold most of the posts.
        $secondsPerPost = max(1, intdiv($now->timestamp - $start->timestamp, $postCount));
        $this->bulkInsert('posts', $postCount, function (int $i) use ($topicCount, $userCount, $start, $secondsPerPost, $paragraphs) {
            $time = $start->copy()->addSeconds($i * $secondsPerPost);

            return [
                'title' => "Post {$i}",
                'text' => $paragraphs[$i % 50],
                'popname' => 'popname',
                'time' => $time,
                'user_id' => mt_rand(1, $userCount),
                'topic_id' => (int) ceil($topicCount * (mt_rand() / mt_getrandmax()) ** 3) ?: 1,
                'created_at' => $time,
                'updated_at' => $time,
                'deleted_at' => mt_rand(1, 50) === 1 ? $time : null,
            ];
        });

        $viewsPerUser = 100;
        $this->bulkInsert('views', $userCount * $viewsPerUser, fn (int $i) => [
            'user_id' => intdiv($i - 1, $viewsPerUser) + 1,
            'topic_id' => (($i - 1) % $viewsPerUser) * intdiv($topicCount, $viewsPerUser) + 1,
            'latest_view_date' => $start,
            'unsubscribed' => false,
            'created_at' => $start,
            'updated_at' => $start,
        ]);

        DB::statement('ANALYZE TABLE users, sections, topics, posts, views');
    }

    /**
     * Inserts $count rows built by $row, in chunks.
     */
    private function bulkInsert(string $table, int $count, Closure $row): void
    {
        $bar = $this->output->createProgressBar($count);
        $bar->setFormat(" {$table}: %current%/%max% [%bar%] %percent:3s%%");

        foreach (array_chunk(range(1, $count), 1000) as $ids) {
            DB::table($table)->insert(array_map($row, $ids));
            $bar->advance(count($ids));
        }

        $bar->finish();
        $this->newLine();
    }

    /**
     * Picks the busiest rows so each benchmark hits a realistic worst case,
     * and prepares the read state the request benchmarks rely on.
     */
    private function pickTargets(): void
    {
        $busiestTopic = (int) DB::table('posts')->select('topic_id')->groupBy('topic_id')->orderByRaw('COUNT(*) DESC')->value('topic_id');
        $busiestSection = (int) DB::table('topics')->where('id', $busiestTopic)->value('section_id');

        $this->targets = [
            'busiestTopic' => $busiestTopic,
            'userTopicSection' => $busiestSection % 2 === 0 ? $busiestSection : $busiestSection + 1,
            'moderatedSection' => $busiestSection % 2 === 1 ? $busiestSection : $busiestSection + 1,
            'lastSection' => (int) DB::table('sections')->max('id'),
            'deepPost' => (int) DB::table('posts')->where('topic_id', $busiestTopic)->whereNull('deleted_at')->orderBy('id')->value('id'),
            'nextTopicUser' => 2,
            'unreadUser' => 3,
        ];

        $this->prepareNextTopicUser($this->targets['nextTopicUser']);

        DB::table('views')->updateOrInsert(
            ['user_id' => $this->targets['unreadUser'], 'topic_id' => $busiestTopic],
            ['unsubscribed' => false, 'deleted_at' => null]
        );

        $this->table(['Target', 'Id'], collect($this->targets)->map(fn ($id, $name) => [$name, $id])->values());
    }

    /**
     * Worst case for Next (leap): every subscription is read except the last one,
     * so leap has to check the latest post of every subscribed topic.
     */
    private function prepareNextTopicUser(int $userId): void
    {
        DB::table('views')->where('user_id', $userId)->update([
            'unsubscribed' => false,
            'latest_view_date' => DB::raw('COALESCE(
                (SELECT MAX(posts.time) FROM posts WHERE posts.topic_id = views.topic_id AND posts.deleted_at IS NULL),
                (SELECT topics.created_at FROM topics WHERE topics.id = views.topic_id))'),
        ]);

        DB::table('views')->where('user_id', $userId)->orderByDesc('id')->limit(1)
            ->update(['latest_view_date' => Carbon::create(2000)]);
    }

    /**
     * Marks the busiest topic as read up to its 30th most recent post, so it has unread posts.
     */
    private function resetUnreadPosts(): void
    {
        $readUpTo = DB::table('posts')->where('topic_id', $this->targets['busiestTopic'])->whereNull('deleted_at')
            ->orderByDesc('time')->offset(30)->value('time');

        DB::table('views')
            ->where('user_id', $this->targets['unreadUser'])
            ->where('topic_id', $this->targets['busiestTopic'])
            ->update(['latest_view_date' => $readUpTo]);
    }

    /**
     * Sends a GET request through the HTTP kernel as the given user and returns the status code.
     */
    private function get(string $uri, int $userId): int
    {
        Auth::guard('web')->setUser(User::findOrFail($userId));

        $kernel = app(HttpKernel::class);
        $request = Request::create($uri, 'GET');
        $response = $kernel->handle($request);
        $kernel->terminate($request, $response);

        if (isset($response->exception)) {
            throw new RuntimeException("GET {$uri} failed: {$response->exception->getMessage()}", 0, $response->exception);
        }

        return $response->getStatusCode();
    }

    /**
     * The benchmarks to time, each mirroring a real page or action in the app.
     * 'setup' runs untimed before every run; 'expect' is the HTTP status a request benchmark must return.
     *
     * @return array<string, array{run: Closure, setup?: Closure, expect?: int}>
     */
    private function benchmarks(): array
    {
        $t = $this->targets;

        return [
            'Section page: user-topic section (sticky + latest post)' => ['run' => fn () => Section::findOrFail($t['userTopicSection'])->topics()->get()],
            'Section page: moderated section (by weight)' => ['run' => fn () => Section::findOrFail($t['moderatedSection'])->topics()->get()],
            'Latest Posts (TopicHelper::recentTopics)' => ['run' => fn () => TopicHelper::recentTopics()],
            'Topic most recent post time' => ['run' => fn () => Topic::findOrFail($t['busiestTopic'])->most_recent_post_time],
            'Topic page: first page of posts' => ['run' => fn () => Topic::findOrFail($t['busiestTopic'])->posts()->paginate(config('nexus.pagination'))],
            'Route to post (pagination depth)' => ['run' => fn () => TopicHelper::routeToPost(Post::findOrFail($t['deepPost']))],
            'Section most recent post (recalculated)' => ['run' => function () use ($t) {
                $section = Section::findOrFail($t['lastSection']);

                return (new ReflectionMethod($section, 'recalculateMostRecentPost'))->invoke($section);
            }],
            'Tree rebuild (TreeHelper::tree, after any topic change)' => ['run' => fn () => TreeHelper::tree()],
            'HTTP: Next topic (GET /leap, last subscription updated)' => [
                'run' => fn () => $this->get(route('leap', absolute: false), $t['nextTopicUser']),
                'expect' => 302,
            ],
            'HTTP: Jump to unread posts (GET /topic, 30 unread)' => [
                'setup' => fn () => $this->resetUnreadPosts(),
                'run' => fn () => $this->get(route('topic.show', ['topic' => $t['busiestTopic']], absolute: false), $t['unreadUser']),
                'expect' => 200,
            ],
        ];
    }

    /**
     * Times each benchmark and records the indexes used by its slowest query.
     *
     * @return array<string, array{median: float, queries: int, keys: string}>
     */
    private function runBenchmarks(): array
    {
        $results = [];

        foreach ($this->benchmarks() as $name => $benchmark) {
            $setup = $benchmark['setup'] ?? fn () => null;

            // Warm up first so caches (tree, section latest post) are as they would be in production.
            $setup();
            $outcome = $benchmark['run']();
            if (isset($benchmark['expect']) && $outcome !== $benchmark['expect']) {
                throw new RuntimeException("{$name}: expected HTTP {$benchmark['expect']}, got {$outcome}");
            }

            $setup();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $benchmark['run']();
            $log = DB::getQueryLog();
            DB::disableQueryLog();

            $timings = [];
            for ($i = 0; $i < (int) $this->option('iterations'); $i++) {
                $setup();
                $startedAt = hrtime(true);
                $benchmark['run']();
                $timings[] = (hrtime(true) - $startedAt) / 1e6;
            }
            sort($timings);

            $results[$name] = [
                'median' => $timings[intdiv(count($timings), 2)],
                'queries' => count($log),
                'keys' => $this->explainSlowest($log),
            ];
            $this->line(sprintf('  %-58s %9.2f ms', $name, $results[$name]['median']));
        }

        return $results;
    }

    /**
     * Returns the indexes MySQL picks for the slowest SELECT in a query log, as "table:index" pairs.
     *
     * @param  array<int, array{query: string, bindings: array<int, mixed>, time: float}>  $log
     */
    private function explainSlowest(array $log): string
    {
        $slowest = collect($log)
            ->filter(fn (array $entry) => Str::startsWith(strtolower(ltrim($entry['query'])), 'select'))
            ->sortByDesc('time')
            ->first();

        if ($slowest === null) {
            return '';
        }

        return collect(DB::select('EXPLAIN '.$slowest['query'], $slowest['bindings']))
            ->map(fn ($row) => "{$row->table}:".($row->key ?? 'none'))
            ->implode(' ');
    }

    /**
     * @param  array<string, array{median: float, queries: int, keys: string}>  $before
     * @param  array<string, array{median: float, queries: int, keys: string}>  $after
     */
    private function report(array $before, array $after): void
    {
        $this->newLine();
        $this->table(
            ['Query', 'Queries', 'Before (ms)', 'After (ms)', 'Speedup', 'Slowest query: index after'],
            collect($before)->map(fn ($result, $name) => [
                $name,
                $result['queries'],
                number_format($result['median'], 2),
                number_format($after[$name]['median'], 2),
                number_format($result['median'] / max($after[$name]['median'], 0.001), 1).'x',
                $after[$name]['keys'],
            ])->values()
        );

        $this->line('Indexes used by the slowest query before the migration:');
        foreach ($before as $name => $result) {
            $this->line("  {$name}: {$result['keys']}");
        }
    }
}
