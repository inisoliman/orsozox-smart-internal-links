<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;
use Orsozox\SmartLinks\Infrastructure\WordPress\PostBatchReader;
use Orsozox\SmartLinks\Support\BackgroundPlanControl;

class DiscoveryPage
{
    private const BACKGROUND_SITEMAP_OPTION = 'osl_background_sitemap_state';
    private const BACKGROUND_SITEMAP_HOOK = 'osl_background_sitemap_discovery_event';
    private const BACKGROUND_SITEMAP_INDEX_OPTION = 'osl_background_sitemap_index_state';
    private const BACKGROUND_SITEMAP_INDEX_HOOK = 'osl_background_sitemap_index_event';

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $client = new LaravelApiClient();
        $actionResult = null;
        $selectedSourceId = max(0, absint($_GET['source_id'] ?? 0));

        if (isset($_POST['osl_add_sitemap_source']) && check_admin_referer('osl_add_sitemap_source')) {
            $actionResult = $client->addSitemapSource(
                sanitize_text_field((string) ($_POST['osl_sitemap_name'] ?? '')),
                esc_url_raw((string) ($_POST['osl_sitemap_url'] ?? '')),
                sanitize_key((string) ($_POST['osl_sitemap_kind'] ?? 'sitemap'))
            );

            $selectedSourceId = (int) ($actionResult['source']['id'] ?? $selectedSourceId);
        }

        if (isset($_POST['osl_start_sitemap_background']) && check_admin_referer('osl_discover_sitemap')) {
            $selectedSourceId = absint($_POST['osl_sitemap_source_id'] ?? $selectedSourceId);
            $actionResult = self::startBackgroundSitemapDiscovery(
                $selectedSourceId,
                absint($_POST['osl_sitemap_limit'] ?? 200),
                absint($_POST['osl_sitemap_child_limit'] ?? 10),
                (int) ($_POST['osl_sitemap_reset'] ?? 0) === 1
            );
        }

        if (isset($_POST['osl_pause_sitemap_background']) && check_admin_referer('osl_discover_sitemap')) {
            $selectedSourceId = absint($_POST['osl_sitemap_source_id'] ?? $selectedSourceId);
            $actionResult = self::pauseBackgroundSitemapDiscovery();
        }

        if (isset($_POST['osl_start_sitemap_index_background']) && check_admin_referer('osl_index_sitemap_unmatched')) {
            $selectedSourceId = absint($_POST['osl_sitemap_source_id'] ?? $selectedSourceId);
            $actionResult = self::startBackgroundSitemapIndexing(
                $selectedSourceId,
                absint($_POST['osl_sitemap_index_limit'] ?? 3),
                (int) ($_POST['osl_sitemap_retry_failed'] ?? 0) === 1
            );
        }

        if (isset($_POST['osl_pause_sitemap_index_background']) && check_admin_referer('osl_index_sitemap_unmatched')) {
            $selectedSourceId = absint($_POST['osl_sitemap_source_id'] ?? $selectedSourceId);
            $actionResult = self::pauseBackgroundSitemapIndexing();
        }

        $sourcesResult = $client->sitemapSources();
        $sources = (array) ($sourcesResult['sources'] ?? []);

        if ($selectedSourceId <= 0 && $sources !== []) {
            $selectedSourceId = (int) ($sources[0]['id'] ?? 0);
        }

        $details = $selectedSourceId > 0
            ? $client->sitemapDetails($selectedSourceId, [
                'status' => sanitize_text_field((string) ($_GET['status'] ?? '')),
                'match_status' => sanitize_text_field((string) ($_GET['match_status'] ?? '')),
                's' => sanitize_text_field((string) ($_GET['s'] ?? '')),
                'page' => max(1, absint($_GET['paged'] ?? 1)),
                'per_page' => max(10, min(100, absint($_GET['per_page'] ?? 25))),
            ])
            : [];

        $inventory = self::wordpressInventory();
        $sitemapBackgroundState = self::backgroundSitemapStateForOutput();
        $sitemapIndexBackgroundState = self::backgroundSitemapIndexStateForOutput();

        include OSL_PLUGIN_DIR . 'templates/discovery.php';
    }

    public static function runBackgroundSitemapDiscovery(): void
    {
        $state = self::backgroundSitemapState();

        if (($state['status'] ?? '') !== 'running') {
            self::clearBackgroundCron();
            return;
        }

        $client = new LaravelApiClient();
        $sourceId = absint($state['source_id'] ?? 0);

        if ($sourceId <= 0) {
            $state['status'] = 'failed';
            $state['last_error'] = 'Missing sitemap source id.';
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SITEMAP_OPTION, $state, false);
            self::clearBackgroundCron();
            return;
        }

        $externalKey = 'wp:sitemap_discovery:source_' . $sourceId;
        if (BackgroundPlanControl::pauseIfRemoteStopped($client, $externalKey, $state, self::BACKGROUND_SITEMAP_OPTION)) {
            self::clearBackgroundCron();
            return;
        }

        BackgroundPlanControl::report($client, 'sitemap_discovery', 'مسح sitemap', $externalKey, $state, [
            'total_items' => (int) ($state['total_discovered_urls'] ?? 0),
            'processed_items' => (int) ($state['matched_urls'] ?? 0),
            'scope' => [
                'source_id' => $sourceId,
                'child_limit' => (int) ($state['child_limit'] ?? 10),
                'reset_next_run' => (bool) ($state['reset_next_run'] ?? false),
            ],
        ]);

        $result = $client->discoverSitemap(
            $sourceId,
            self::batchSize($state['batch_size'] ?? 200),
            self::childLimit($state['child_limit'] ?? 10),
            (bool) ($state['reset_next_run'] ?? false)
        );

        if (! ($result['ok'] ?? false)) {
            $state['status'] = 'failed';
            $state['last_error'] = (string) ($result['message'] ?? wp_json_encode($result, JSON_UNESCAPED_UNICODE));
            $state['errors'] = array_slice(array_merge((array) ($state['errors'] ?? []), [$state['last_error']]), -10);
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SITEMAP_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'sitemap_discovery', 'مسح sitemap', $externalKey, $state, [
                'total_items' => (int) ($state['total_discovered_urls'] ?? 0),
                'processed_items' => (int) ($state['matched_urls'] ?? 0),
            ]);
            self::clearBackgroundCron();
            return;
        }

        $discovery = (array) ($result['result'] ?? []);
        $source = (array) ($result['source'] ?? []);
        $state['reset_next_run'] = false;
        $state['runs'] = (int) ($state['runs'] ?? 0) + 1;
        $state['created_urls'] = (int) ($state['created_urls'] ?? 0) + (int) ($discovery['created'] ?? 0);
        $state['updated_urls'] = (int) ($state['updated_urls'] ?? 0) + (int) ($discovery['updated'] ?? 0);
        $state['matched_urls'] = (int) ($state['matched_urls'] ?? 0) + (int) ($discovery['matched'] ?? 0);
        $state['total_discovered_urls'] = (int) ($source['discovered_urls'] ?? $state['total_discovered_urls'] ?? 0);
        $state['cursor'] = (array) ($discovery['cursor'] ?? []);
        $state['last_error'] = '';
        $state['updated_at'] = current_time('mysql');

        if ((bool) ($discovery['complete'] ?? false)) {
            $state['status'] = 'completed';
            $state['completed_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SITEMAP_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'sitemap_discovery', 'مسح sitemap', $externalKey, $state, [
                'total_items' => (int) ($state['total_discovered_urls'] ?? 0),
                'processed_items' => (int) ($state['matched_urls'] ?? 0),
            ]);
            self::clearBackgroundCron();
            return;
        }

        update_option(self::BACKGROUND_SITEMAP_OPTION, $state, false);
        BackgroundPlanControl::report($client, 'sitemap_discovery', 'مسح sitemap', $externalKey, $state, [
            'total_items' => (int) ($state['total_discovered_urls'] ?? 0),
            'processed_items' => (int) ($state['matched_urls'] ?? 0),
            'scope' => [
                'source_id' => $sourceId,
                'child_limit' => (int) ($state['child_limit'] ?? 10),
                'reset_next_run' => (bool) ($state['reset_next_run'] ?? false),
            ],
        ]);
        self::scheduleBackgroundCron();
    }

    public static function scheduleBackgroundSitemapDiscovery(): void
    {
        $state = get_option(self::BACKGROUND_SITEMAP_OPTION, []);

        if (! is_array($state) || ($state['status'] ?? '') !== 'running') {
            return;
        }

        self::scheduleBackgroundCron();
    }

    public static function runBackgroundSitemapIndexing(): void
    {
        $state = self::backgroundSitemapIndexState();

        if (($state['status'] ?? '') !== 'running') {
            self::clearBackgroundIndexCron();
            return;
        }

        $sourceId = absint($state['source_id'] ?? 0);

        if ($sourceId <= 0) {
            $state['status'] = 'failed';
            $state['last_error'] = 'Missing sitemap source id.';
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, $state, false);
            self::clearBackgroundIndexCron();
            return;
        }

        $client = new LaravelApiClient();
        $externalKey = 'wp:sitemap_indexing:source_' . $sourceId;
        if (BackgroundPlanControl::pauseIfRemoteStopped($client, $externalKey, $state, self::BACKGROUND_SITEMAP_INDEX_OPTION)) {
            self::clearBackgroundIndexCron();
            return;
        }

        BackgroundPlanControl::report($client, 'sitemap_indexing', 'فهرسة روابط sitemap', $externalKey, $state, [
            'total_items' => max((int) ($state['total_items'] ?? 0), (int) ($state['processed_urls'] ?? 0) + (int) ($state['remaining_unmatched'] ?? 0)),
            'processed_items' => (int) ($state['processed_urls'] ?? 0),
            'failed_items' => (int) ($state['failed_urls'] ?? 0),
            'scope' => [
                'source_id' => $sourceId,
                'retry_failed' => (bool) ($state['retry_failed'] ?? false),
                'same_domain_only' => true,
                'html_only' => true,
            ],
        ]);

        $result = $client->indexSitemapUnmatched(
            $sourceId,
            self::indexBatchSize($state['batch_size'] ?? 3),
            (bool) ($state['retry_failed'] ?? false)
        );

        if (! ($result['ok'] ?? false)) {
            $state['status'] = 'failed';
            $state['last_error'] = (string) ($result['message'] ?? wp_json_encode($result, JSON_UNESCAPED_UNICODE));
            $state['errors'] = array_slice(array_merge((array) ($state['errors'] ?? []), [$state['last_error']]), -10);
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'sitemap_indexing', 'فهرسة روابط sitemap', $externalKey, $state, [
                'processed_items' => (int) ($state['processed_urls'] ?? 0),
                'failed_items' => (int) ($state['failed_urls'] ?? 0),
            ]);
            self::clearBackgroundIndexCron();
            return;
        }

        $processed = (int) ($result['processed_urls'] ?? 0);
        $remaining = (int) ($result['remaining_unmatched'] ?? 0);
        $state['runs'] = (int) ($state['runs'] ?? 0) + 1;
        $state['processed_urls'] = (int) ($state['processed_urls'] ?? 0) + $processed;
        $state['indexed_urls'] = (int) ($state['indexed_urls'] ?? 0) + (int) ($result['indexed'] ?? 0);
        $state['failed_urls'] = (int) ($state['failed_urls'] ?? 0) + (int) ($result['failed'] ?? 0);
        $state['remaining_unmatched'] = $remaining;
        $state['total_items'] = max((int) ($state['total_items'] ?? 0), (int) ($state['processed_urls'] ?? 0) + $remaining);
        $state['retry_failed'] = false;
        $state['last_error'] = '';
        $state['updated_at'] = current_time('mysql');

        if ((bool) ($result['complete'] ?? false) || ($processed === 0 && $remaining === 0)) {
            $state['status'] = 'completed';
            $state['completed_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'sitemap_indexing', 'فهرسة روابط sitemap', $externalKey, $state, [
                'total_items' => (int) ($state['total_items'] ?? 0),
                'processed_items' => (int) ($state['processed_urls'] ?? 0),
                'failed_items' => (int) ($state['failed_urls'] ?? 0),
            ]);
            self::clearBackgroundIndexCron();
            return;
        }

        update_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, $state, false);
        BackgroundPlanControl::report($client, 'sitemap_indexing', 'فهرسة روابط sitemap', $externalKey, $state, [
            'total_items' => (int) ($state['total_items'] ?? 0),
            'processed_items' => (int) ($state['processed_urls'] ?? 0),
            'failed_items' => (int) ($state['failed_urls'] ?? 0),
            'scope' => [
                'source_id' => $sourceId,
                'retry_failed' => (bool) ($state['retry_failed'] ?? false),
                'same_domain_only' => true,
                'html_only' => true,
            ],
        ]);
        self::scheduleBackgroundIndexCron();
    }

    public static function scheduleBackgroundSitemapIndexing(): void
    {
        $state = get_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, []);

        if (! is_array($state) || ($state['status'] ?? '') !== 'running') {
            return;
        }

        self::scheduleBackgroundIndexCron();
    }

    private static function startBackgroundSitemapDiscovery(int $sourceId, int $batchSize, int $childLimit, bool $reset): array
    {
        if ($sourceId <= 0) {
            return ['ok' => false, 'message' => 'اختر مصدر sitemap أولا.'];
        }

        $state = self::backgroundSitemapState();

        if ((int) ($state['source_id'] ?? 0) !== $sourceId || $reset) {
            $state = [];
        }

        $state = array_merge(self::backgroundSitemapDefaults(), $state, [
            'status' => 'running',
            'source_id' => $sourceId,
            'batch_size' => self::batchSize($batchSize),
            'child_limit' => self::childLimit($childLimit),
            'reset_next_run' => $reset,
            'last_error' => '',
            'updated_at' => current_time('mysql'),
        ]);

        if (empty($state['started_at'])) {
            $state['started_at'] = current_time('mysql');
        }

        update_option(self::BACKGROUND_SITEMAP_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'sitemap_discovery', 'مسح sitemap', 'wp:sitemap_discovery:source_' . $sourceId, $state, [
            'total_items' => (int) ($state['total_discovered_urls'] ?? 0),
            'processed_items' => (int) ($state['matched_urls'] ?? 0),
            'scope' => [
                'source_id' => $sourceId,
                'child_limit' => (int) ($state['child_limit'] ?? 10),
                'reset_next_run' => (bool) ($state['reset_next_run'] ?? false),
            ],
            'metrics' => [
                'force_resume' => true,
            ],
        ]);
        self::scheduleBackgroundCron();

        return [
            'ok' => true,
            'message' => $reset
                ? 'بدأ مسح sitemap في الخلفية من البداية وسيكمل على دفعات آمنة.'
                : 'تم استكمال مسح sitemap في الخلفية من آخر نقطة محفوظة.',
            'background_sitemap' => self::backgroundSitemapStateForOutput(),
        ];
    }

    private static function pauseBackgroundSitemapDiscovery(): array
    {
        $state = self::backgroundSitemapState();
        $state['status'] = 'paused';
        $state['updated_at'] = current_time('mysql');
        update_option(self::BACKGROUND_SITEMAP_OPTION, $state, false);
        $sourceId = absint($state['source_id'] ?? 0);
        BackgroundPlanControl::report(new LaravelApiClient(), 'sitemap_discovery', 'مسح sitemap', 'wp:sitemap_discovery:source_' . $sourceId, $state, [
            'total_items' => (int) ($state['total_discovered_urls'] ?? 0),
            'processed_items' => (int) ($state['matched_urls'] ?? 0),
        ]);
        self::clearBackgroundCron();

        return [
            'ok' => true,
            'message' => 'تم إيقاف مسح sitemap مؤقتا.',
            'background_sitemap' => self::backgroundSitemapStateForOutput(),
        ];
    }

    private static function startBackgroundSitemapIndexing(int $sourceId, int $batchSize, bool $retryFailed): array
    {
        if ($sourceId <= 0) {
            return ['ok' => false, 'message' => 'اختر مصدر sitemap أولا.'];
        }

        $state = [
            'status' => 'running',
            'source_id' => $sourceId,
            'batch_size' => self::indexBatchSize($batchSize),
            'retry_failed' => $retryFailed,
            'runs' => 0,
            'processed_urls' => 0,
            'indexed_urls' => 0,
            'failed_urls' => 0,
            'remaining_unmatched' => 0,
            'total_items' => 0,
            'last_error' => '',
            'errors' => [],
            'started_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
            'completed_at' => '',
        ];

        update_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'sitemap_indexing', 'فهرسة روابط sitemap', 'wp:sitemap_indexing:source_' . $sourceId, $state, [
            'total_items' => (int) ($state['total_items'] ?? 0),
            'processed_items' => (int) ($state['processed_urls'] ?? 0),
            'failed_items' => (int) ($state['failed_urls'] ?? 0),
            'scope' => [
                'source_id' => $sourceId,
                'retry_failed' => $retryFailed,
                'same_domain_only' => true,
                'html_only' => true,
            ],
            'metrics' => [
                'force_resume' => true,
            ],
        ]);
        self::scheduleBackgroundIndexCron();

        return [
            'ok' => true,
            'message' => 'بدأت فهرسة روابط sitemap غير المطابقة في الخلفية على دفعات صغيرة وآمنة.',
            'background_sitemap_index' => self::backgroundSitemapIndexStateForOutput(),
        ];
    }

    private static function pauseBackgroundSitemapIndexing(): array
    {
        $state = self::backgroundSitemapIndexState();
        $state['status'] = 'paused';
        $state['updated_at'] = current_time('mysql');
        update_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, $state, false);
        $sourceId = absint($state['source_id'] ?? 0);
        BackgroundPlanControl::report(new LaravelApiClient(), 'sitemap_indexing', 'فهرسة روابط sitemap', 'wp:sitemap_indexing:source_' . $sourceId, $state, [
            'total_items' => (int) ($state['total_items'] ?? 0),
            'processed_items' => (int) ($state['processed_urls'] ?? 0),
            'failed_items' => (int) ($state['failed_urls'] ?? 0),
        ]);
        self::clearBackgroundIndexCron();

        return [
            'ok' => true,
            'message' => 'تم إيقاف فهرسة روابط sitemap مؤقتا.',
            'background_sitemap_index' => self::backgroundSitemapIndexStateForOutput(),
        ];
    }

    private static function scheduleBackgroundCron(): void
    {
        if (! wp_next_scheduled(self::BACKGROUND_SITEMAP_HOOK)) {
            wp_schedule_event(time() + 60, 'osl_five_minutes', self::BACKGROUND_SITEMAP_HOOK);
        }
    }

    private static function clearBackgroundCron(): void
    {
        wp_clear_scheduled_hook(self::BACKGROUND_SITEMAP_HOOK);
    }

    private static function scheduleBackgroundIndexCron(): void
    {
        if (! wp_next_scheduled(self::BACKGROUND_SITEMAP_INDEX_HOOK)) {
            wp_schedule_event(time() + 60, 'osl_five_minutes', self::BACKGROUND_SITEMAP_INDEX_HOOK);
        }
    }

    private static function clearBackgroundIndexCron(): void
    {
        wp_clear_scheduled_hook(self::BACKGROUND_SITEMAP_INDEX_HOOK);
    }

    private static function backgroundSitemapState(): array
    {
        $state = get_option(self::BACKGROUND_SITEMAP_OPTION, []);

        if (! is_array($state)) {
            $state = [];
        }

        return array_merge(self::backgroundSitemapDefaults(), $state);
    }

    private static function backgroundSitemapStateForOutput(): array
    {
        $state = self::backgroundSitemapState();
        $cursor = (array) ($state['cursor'] ?? []);
        $percent = 0;

        if (($state['status'] ?? '') === 'completed') {
            $percent = 100;
        } elseif (($cursor['mode'] ?? '') === 'sitemapindex' && (int) ($cursor['total_children'] ?? 0) > 0) {
            $percent = (int) min(100, max(0, round(((int) ($cursor['child_offset'] ?? 0) / max(1, (int) $cursor['total_children'])) * 100)));
        } elseif (($cursor['mode'] ?? '') === 'urlset' && (int) ($cursor['total_urls'] ?? 0) > 0) {
            $percent = (int) min(100, max(0, round(((int) ($cursor['url_offset'] ?? 0) / max(1, (int) $cursor['total_urls'])) * 100)));
        }

        $state['progress_percent'] = $percent;
        $state['is_scheduled'] = (bool) wp_next_scheduled(self::BACKGROUND_SITEMAP_HOOK);

        return $state;
    }

    private static function backgroundSitemapDefaults(): array
    {
        return [
            'status' => 'idle',
            'source_id' => 0,
            'batch_size' => 200,
            'child_limit' => 10,
            'reset_next_run' => false,
            'runs' => 0,
            'created_urls' => 0,
            'updated_urls' => 0,
            'matched_urls' => 0,
            'total_discovered_urls' => 0,
            'cursor' => [],
            'last_error' => '',
            'errors' => [],
            'started_at' => '',
            'updated_at' => '',
            'completed_at' => '',
        ];
    }

    private static function backgroundSitemapIndexState(): array
    {
        $state = get_option(self::BACKGROUND_SITEMAP_INDEX_OPTION, []);

        if (! is_array($state)) {
            $state = [];
        }

        return array_merge([
            'status' => 'idle',
            'source_id' => 0,
            'batch_size' => 3,
            'retry_failed' => false,
            'runs' => 0,
            'processed_urls' => 0,
            'indexed_urls' => 0,
            'failed_urls' => 0,
            'remaining_unmatched' => 0,
            'total_items' => 0,
            'last_error' => '',
            'errors' => [],
            'started_at' => '',
            'updated_at' => '',
            'completed_at' => '',
        ], $state);
    }

    private static function backgroundSitemapIndexStateForOutput(): array
    {
        $state = self::backgroundSitemapIndexState();
        $total = max(1, (int) ($state['total_items'] ?? 0));
        $processed = max(0, (int) ($state['processed_urls'] ?? 0));
        $percent = ($state['status'] ?? '') === 'completed'
            ? 100
            : (int) min(100, max(0, round(($processed / $total) * 100)));

        $state['progress_percent'] = $percent;
        $state['is_scheduled'] = (bool) wp_next_scheduled(self::BACKGROUND_SITEMAP_INDEX_HOOK);

        return $state;
    }

    private static function batchSize(mixed $value): int
    {
        return max(1, min(500, absint($value)));
    }

    private static function childLimit(mixed $value): int
    {
        return max(1, min(25, absint($value)));
    }

    private static function indexBatchSize(mixed $value): int
    {
        return max(1, min(5, absint($value)));
    }

    private static function wordpressInventory(): array
    {
        $reader = new PostBatchReader();
        $types = PostBatchReader::availablePostTypes();
        $rows = [];
        $total = 0;

        foreach ($types as $type => $label) {
            $count = $reader->count([], [(string) $type]);
            $rows[] = [
                'type' => (string) $type,
                'label' => (string) $label,
                'count' => $count,
            ];
            $total += $count;
        }

        return [
            'total' => $total,
            'types' => $rows,
        ];
    }
}
