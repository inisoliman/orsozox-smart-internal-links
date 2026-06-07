<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;
use Orsozox\SmartLinks\Infrastructure\WordPress\PostBatchReader;
use Orsozox\SmartLinks\Support\BackgroundPlanControl;
use Orsozox\SmartLinks\Support\Logger;

class QueuePage
{
    private const BACKGROUND_SCAN_OPTION = 'osl_background_scan_state';
    private const BACKGROUND_SCAN_HOOK = 'osl_background_full_scan_event';
    private const MAX_PENDING_BEFORE_SCAN_WAIT = 40;
    private const MAX_SCAN_BATCH_SIZE = 100;

    public static function ajaxFullScanStep(): void
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.'], 403);
        }

        check_ajax_referer('osl_admin_ajax', 'nonce');

        $reader = new PostBatchReader();
        $batchSize = self::scanBatchSize($_POST['batch_size'] ?? get_option('osl_batch_size', 10));
        $page = max(1, absint($_POST['scan_page'] ?? 1));
        $selectedCategoryIds = array_values(array_filter(array_map('absint', (array) ($_POST['categories'] ?? []))));
        $selectedPostTypes = self::postTypes((array) ($_POST['post_types'] ?? get_option('osl_index_post_types', ['post'])));
        $totalItems = $reader->count($selectedCategoryIds, $selectedPostTypes);
        $totalPages = max(1, (int) ceil($totalItems / $batchSize));
        $items = $reader->read($page, $batchSize, $selectedCategoryIds, $selectedPostTypes);
        update_option('osl_batch_size', $batchSize);

        if ($items === []) {
            wp_send_json_success([
                'complete' => true,
                'page' => $page,
                'next_page' => $page,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'sent_items' => 0,
                'message' => 'No more content items.',
            ]);
        }

        $result = (new LaravelApiClient())->sendContentBatch($items);

        if (! ($result['ok'] ?? false)) {
            wp_send_json_error([
                'message' => (string) ($result['message'] ?? wp_json_encode($result, JSON_UNESCAPED_UNICODE)),
                'page' => $page,
            ], 422);
        }

        $nextPage = $page + 1;
        update_option('osl_full_scan_next_page', min($totalPages + 1, $nextPage));

        wp_send_json_success([
            'complete' => $nextPage > $totalPages,
            'page' => $page,
            'next_page' => $nextPage,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'sent_items' => count($items),
            'queued_batches' => $result['queued_batches'] ?? null,
        ]);
    }

    public static function ajaxBackgroundScanStatus(): void
    {
        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Permission denied.'], 403);
        }

        check_ajax_referer('osl_admin_ajax', 'nonce');

        wp_send_json_success(self::backgroundScanStateForOutput());
    }

    public static function runBackgroundFullScan(): void
    {
        $state = self::backgroundScanState();

        if (($state['status'] ?? '') !== 'running') {
            self::clearBackgroundCron();
            return;
        }

        $reader = new PostBatchReader();
        $batchSize = self::scanBatchSize($state['batch_size'] ?? get_option('osl_batch_size', 10));
        $postTypes = self::postTypes((array) ($state['post_types'] ?? ['post']));
        $categoryIds = array_values(array_filter(array_map('absint', (array) ($state['category_ids'] ?? []))));
        $totalItems = $reader->count($categoryIds, $postTypes);
        $totalPages = max(1, (int) ceil($totalItems / $batchSize));
        $page = max(1, (int) ($state['current_page'] ?? 1));

        $state['total_items'] = $totalItems;
        $state['total_pages'] = $totalPages;
        $state['updated_at'] = current_time('mysql');
        $client = new LaravelApiClient();

        if (BackgroundPlanControl::pauseIfRemoteStopped($client, 'wp:full_site_scan:default', $state, self::BACKGROUND_SCAN_OPTION)) {
            self::clearBackgroundCron();
            Logger::write('Background full index scan paused by Laravel scan plan.', $state);
            return;
        }

        BackgroundPlanControl::report($client, 'full_site_scan', 'مسح الموقع الكامل', 'wp:full_site_scan:default', $state, [
            'processed_items' => (int) ($state['sent_items'] ?? 0),
            'scope' => [
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
            ],
        ]);

        if ($totalItems === 0 || $page > $totalPages) {
            self::completeBackgroundScan($state);
            return;
        }

        $pressure = self::queuePressure();

        if (! ($pressure['ok'] ?? false)) {
            $state['last_error'] = (string) ($pressure['message'] ?? 'Laravel queue is busy. Background scan will retry later.');
            $state['queue_pressure_json'] = $pressure;
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SCAN_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'full_site_scan', 'مسح الموقع الكامل', 'wp:full_site_scan:default', $state, [
                'processed_items' => (int) ($state['sent_items'] ?? 0),
                'scope' => [
                    'post_types' => $postTypes,
                    'category_ids' => $categoryIds,
                ],
            ]);
            self::scheduleBackgroundCron();

            Logger::write('Background full index scan waiting for queue capacity.', $state);
            return;
        }

        $items = $reader->read($page, $batchSize, $categoryIds, $postTypes);

        if ($items === []) {
            self::completeBackgroundScan($state);
            return;
        }

        $result = $client->sendContentBatch($items);

        if (! ($result['ok'] ?? false)) {
            $message = (string) ($result['message'] ?? wp_json_encode($result, JSON_UNESCAPED_UNICODE));
            $state['status'] = 'failed';
            $state['last_error'] = $message;
            $state['errors'] = array_slice(array_merge((array) ($state['errors'] ?? []), [$message]), -10);
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_SCAN_OPTION, $state, false);
            self::clearBackgroundCron();
            Logger::write('Background full index scan failed.', $state);
            return;
        }

        $state['sent_items'] = (int) ($state['sent_items'] ?? 0) + count($items);
        $state['sent_batches'] = (int) ($state['sent_batches'] ?? 0) + 1;
        $state['last_error'] = '';
        $state['current_page'] = $page + 1;
        $state['updated_at'] = current_time('mysql');

        if ($state['current_page'] > $totalPages) {
            self::completeBackgroundScan($state);
            return;
        }

        update_option(self::BACKGROUND_SCAN_OPTION, $state, false);
        BackgroundPlanControl::report($client, 'full_site_scan', 'مسح الموقع الكامل', 'wp:full_site_scan:default', $state, [
            'processed_items' => (int) ($state['sent_items'] ?? 0),
            'scope' => [
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
            ],
        ]);
        self::scheduleBackgroundCron();

        Logger::write('Background full index scan batch sent.', [
            'page' => $page,
            'next_page' => $state['current_page'],
            'sent_items' => count($items),
            'total_pages' => $totalPages,
        ]);
    }

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $result = null;
        $scanState = null;
        $requestedBatchSize = self::scanBatchSize($_POST['osl_index_batch_size'] ?? get_option('osl_batch_size', 10));
        $selectedCategoryIds = array_values(array_filter(array_map('absint', (array) ($_POST['osl_index_categories'] ?? []))));
        $selectedPostTypes = self::postTypes((array) ($_POST['osl_index_post_types'] ?? get_option('osl_index_post_types', ['post'])));
        $categories = get_categories([
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);
        $availablePostTypes = PostBatchReader::availablePostTypes();
        $client = new LaravelApiClient();
        $queueStatus = $client->queueDashboard();

        if (isset($_POST['osl_send_index_batch']) && check_admin_referer('osl_send_index_batch')) {
            $batchSize = $requestedBatchSize;
            update_option('osl_batch_size', $batchSize);
            update_option('osl_index_post_types', $selectedPostTypes);
            $items = (new PostBatchReader())->read(1, $batchSize, $selectedCategoryIds, $selectedPostTypes);
            $result = (new LaravelApiClient())->sendContentBatch($items);
            Logger::write('Test index batch sent.', [
                'items' => count($items),
                'requested_batch_size' => $batchSize,
                'selected_category_ids' => $selectedCategoryIds,
                'selected_post_types' => $selectedPostTypes,
                'ok' => (bool) ($result['ok'] ?? false),
            ]);
        }

        if (isset($_POST['osl_start_background_scan']) && check_admin_referer('osl_send_index_batch')) {
            update_option('osl_batch_size', $requestedBatchSize);
            update_option('osl_index_post_types', $selectedPostTypes);
            $result = self::startBackgroundFullScan(
                $requestedBatchSize,
                $selectedCategoryIds,
                $selectedPostTypes,
                max(1, absint($_POST['osl_full_scan_start_page'] ?? 1))
            );
        }

        if (isset($_POST['osl_stop_background_scan']) && check_admin_referer('osl_send_index_batch')) {
            $result = self::pauseBackgroundFullScan();
        }

        if (isset($_POST['osl_pause_all_background_workflows']) && check_admin_referer('osl_send_index_batch')) {
            $result = self::pauseAllBackgroundWorkflows();
        }

        if (isset($_POST['osl_send_full_index']) && check_admin_referer('osl_send_index_batch')) {
            $reader = new PostBatchReader();
            $batchSize = $requestedBatchSize;
            $startPage = max(1, absint($_POST['osl_full_scan_start_page'] ?? get_option('osl_full_scan_next_page', 1)));
            $maxBatches = max(1, min(20, absint($_POST['osl_full_scan_max_batches'] ?? 10)));
            $totalItems = $reader->count($selectedCategoryIds, $selectedPostTypes);
            $totalPages = max(1, (int) ceil($totalItems / $batchSize));
            $sentItems = 0;
            $sentBatches = 0;
            $errors = [];

            update_option('osl_index_post_types', $selectedPostTypes);
            update_option('osl_batch_size', $batchSize);

            for ($page = $startPage; $page <= $totalPages && $sentBatches < $maxBatches; $page++) {
                $items = $reader->read($page, $batchSize, $selectedCategoryIds, $selectedPostTypes);

                if ($items === []) {
                    break;
                }

                $batchResult = (new LaravelApiClient())->sendContentBatch($items);

                if (! ($batchResult['ok'] ?? false)) {
                    $errors[] = (string) ($batchResult['message'] ?? wp_json_encode($batchResult, JSON_UNESCAPED_UNICODE));
                    break;
                }

                $sentItems += count($items);
                $sentBatches++;
            }

            $nextPage = min($totalPages + 1, $startPage + $sentBatches);
            update_option('osl_full_scan_next_page', $nextPage);

            $scanState = [
                'ok' => $errors === [],
                'sent_items' => $sentItems,
                'sent_batches' => $sentBatches,
                'start_page' => $startPage,
                'next_page' => $nextPage,
                'total_pages' => $totalPages,
                'total_items' => $totalItems,
                'complete' => $nextPage > $totalPages,
                'errors' => $errors,
            ];

            Logger::write('Full index scan batch sent.', $scanState);
        }

        if (isset($_POST['osl_process_indexed_content']) && check_admin_referer('osl_send_index_batch')) {
            $result = (new LaravelApiClient())->processIndexedContent(
                $selectedPostTypes,
                max(10, min(1000, absint($_POST['osl_process_indexed_limit'] ?? 300))),
                true
            );

            Logger::write('Indexed content semantic processing requested.', [
                'selected_post_types' => $selectedPostTypes,
                'ok' => (bool) ($result['ok'] ?? false),
            ]);
        }

        $backgroundScanState = self::backgroundScanStateForOutput();
        $scanPlanMirror = self::mirrorBackgroundPlans($client);
        $scanPlans = $client->scanPlans(['limit' => 12]);

        include OSL_PLUGIN_DIR . 'templates/queue.php';
    }

    private static function startBackgroundFullScan(int $batchSize, array $categoryIds, array $postTypes, int $startPage): array
    {
        $reader = new PostBatchReader();
        $categoryIds = array_values(array_filter(array_map('absint', $categoryIds)));
        $postTypes = self::postTypes($postTypes);
        $batchSize = self::scanBatchSize($batchSize);
        $totalItems = $reader->count($categoryIds, $postTypes);
        $totalPages = max(1, (int) ceil($totalItems / $batchSize));
        $startPage = max(1, min($startPage, $totalPages));

        $state = [
            'status' => $totalItems > 0 ? 'running' : 'completed',
            'batch_size' => $batchSize,
            'post_types' => $postTypes,
            'category_ids' => $categoryIds,
            'current_page' => $startPage,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'sent_items' => 0,
            'sent_batches' => 0,
            'last_error' => '',
            'errors' => [],
            'queue_pressure_json' => [],
            'started_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
            'completed_at' => $totalItems > 0 ? '' : current_time('mysql'),
        ];

        update_option(self::BACKGROUND_SCAN_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'full_site_scan', 'مسح الموقع الكامل', 'wp:full_site_scan:default', $state, [
            'processed_items' => (int) ($state['sent_items'] ?? 0),
            'scope' => [
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
            ],
            'metrics' => [
                'force_resume' => true,
            ],
        ]);

        if ($totalItems > 0) {
            self::scheduleBackgroundCron();
        } else {
            self::clearBackgroundCron();
        }

        Logger::write('Background full index scan started.', $state);

        return [
            'ok' => true,
            'message' => $totalItems > 0
                ? 'بدأ المسح الخلفي وسيستمر عبر WP-Cron حتى بعد إغلاق صفحة الإدارة.'
                : 'لا يوجد محتوى منشور مطابق للفلاتر المختارة.',
            'background_scan' => self::backgroundScanStateForOutput(),
        ];
    }

    private static function pauseBackgroundFullScan(): array
    {
        $state = self::backgroundScanState();
        $state['status'] = 'paused';
        $state['updated_at'] = current_time('mysql');
        update_option(self::BACKGROUND_SCAN_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'full_site_scan', 'مسح الموقع الكامل', 'wp:full_site_scan:default', $state, [
            'processed_items' => (int) ($state['sent_items'] ?? 0),
            'scope' => [
                'post_types' => (array) ($state['post_types'] ?? ['post']),
                'category_ids' => (array) ($state['category_ids'] ?? []),
            ],
        ]);
        self::clearBackgroundCron();

        Logger::write('Background full index scan paused.', $state);

        return [
            'ok' => true,
            'message' => 'تم إيقاف المسح الخلفي مؤقتا.',
            'background_scan' => self::backgroundScanStateForOutput(),
        ];
    }

    private static function pauseAllBackgroundWorkflows(): array
    {
        $workflows = [
            ['option' => 'osl_background_scan_state', 'hook' => 'osl_background_full_scan_event', 'label' => 'full_scan'],
            ['option' => 'osl_background_sitemap_state', 'hook' => 'osl_background_sitemap_discovery_event', 'label' => 'sitemap'],
            ['option' => 'osl_background_sitemap_index_state', 'hook' => 'osl_background_sitemap_index_event', 'label' => 'sitemap_indexing'],
            ['option' => 'osl_background_title_state', 'hook' => 'osl_background_title_process_event', 'label' => 'seo_titles'],
            ['option' => 'osl_background_dictionary_state', 'hook' => 'osl_background_dictionary_expand_event', 'label' => 'church_dictionary'],
        ];
        $paused = [];

        foreach ($workflows as $workflow) {
            $state = get_option($workflow['option'], []);

            if (! is_array($state)) {
                $state = [];
            }

            if ($state !== []) {
                $state['status'] = 'paused';
                $state['updated_at'] = current_time('mysql');
                update_option($workflow['option'], $state, false);
            }

            wp_clear_scheduled_hook($workflow['hook']);
            $paused[] = $workflow['label'];
        }

        Logger::write('All WordPress background workflows paused.', [
            'workflows' => $paused,
        ]);

        $laravel = (new LaravelApiClient())->pauseLaravelScanPlans([
            'full_site_scan',
            'sitemap_discovery',
            'sitemap_indexing',
            'seo_titles',
            'church_dictionary',
        ]);

        return [
            'ok' => true,
            'message' => 'تم إيقاف كل عمليات الخلفية في WordPress. يمكنك الآن بدء المسح أو العناوين أو sitemap أو فهرسة روابطه أو القاموس من جديد من الصفحة الخاصة بكل مسار.',
            'paused_workflows' => $paused,
            'laravel_scan_plans' => $laravel,
        ];
    }

    private static function mirrorBackgroundPlans(LaravelApiClient $client): array
    {
        $plans = self::backgroundPlanPayloads();

        if ($plans === []) {
            return ['ok' => true, 'message' => 'No local background plans to mirror.', 'plans' => []];
        }

        return $client->reportScanPlans($plans);
    }

    private static function backgroundPlanPayloads(): array
    {
        $plans = [];
        $scan = self::optionArray('osl_background_scan_state');
        $sitemap = self::optionArray('osl_background_sitemap_state');
        $sitemapIndex = self::optionArray('osl_background_sitemap_index_state');
        $titles = self::optionArray('osl_background_title_state');
        $dictionary = self::optionArray('osl_background_dictionary_state');

        if ($scan !== []) {
            $plans[] = self::planPayload('full_site_scan', 'مسح الموقع الكامل', 'wp:full_site_scan:default', $scan, [
                'total_items' => (int) ($scan['total_items'] ?? 0),
                'sent_items' => (int) ($scan['sent_items'] ?? 0),
                'processed_items' => (int) ($scan['sent_items'] ?? 0),
                'current_page' => (int) ($scan['current_page'] ?? 1),
                'total_pages' => (int) ($scan['total_pages'] ?? 0),
                'batch_size' => (int) ($scan['batch_size'] ?? get_option('osl_batch_size', 10)),
                'scope' => [
                    'post_types' => (array) ($scan['post_types'] ?? ['post']),
                    'category_ids' => (array) ($scan['category_ids'] ?? []),
                ],
                'metrics' => [
                    'sent_batches' => (int) ($scan['sent_batches'] ?? 0),
                ],
            ]);
        }

        if ($sitemap !== []) {
            $sourceId = absint($sitemap['source_id'] ?? 0);
            $plans[] = self::planPayload('sitemap_discovery', 'مسح sitemap', 'wp:sitemap_discovery:source_' . $sourceId, $sitemap, [
                'total_items' => (int) ($sitemap['total_discovered_urls'] ?? 0),
                'discovered_items' => (int) ($sitemap['created_urls'] ?? 0) + (int) ($sitemap['updated_urls'] ?? 0),
                'processed_items' => (int) ($sitemap['matched_urls'] ?? 0),
                'current_page' => max(1, (int) ($sitemap['runs'] ?? 0) + 1),
                'batch_size' => (int) ($sitemap['batch_size'] ?? 200),
                'scope' => [
                    'source_id' => $sourceId,
                    'child_limit' => (int) ($sitemap['child_limit'] ?? 10),
                    'reset_next_run' => (bool) ($sitemap['reset_next_run'] ?? false),
                ],
                'metrics' => [
                    'runs' => (int) ($sitemap['runs'] ?? 0),
                    'created_urls' => (int) ($sitemap['created_urls'] ?? 0),
                    'updated_urls' => (int) ($sitemap['updated_urls'] ?? 0),
                    'matched_urls' => (int) ($sitemap['matched_urls'] ?? 0),
                    'cursor' => (array) ($sitemap['cursor'] ?? []),
                ],
            ]);
        }

        if ($sitemapIndex !== []) {
            $sourceId = absint($sitemapIndex['source_id'] ?? 0);
            $total = (int) ($sitemapIndex['total_items'] ?? 0);
            $processed = (int) ($sitemapIndex['processed_urls'] ?? 0);
            $remaining = (int) ($sitemapIndex['remaining_unmatched'] ?? 0);

            if ($total <= 0 && ($processed > 0 || $remaining > 0)) {
                $total = $processed + $remaining;
            }

            $plans[] = self::planPayload('sitemap_indexing', 'فهرسة روابط sitemap', 'wp:sitemap_indexing:source_' . $sourceId, $sitemapIndex, [
                'total_items' => $total,
                'processed_items' => $processed,
                'failed_items' => (int) ($sitemapIndex['failed_urls'] ?? 0),
                'current_page' => max(1, (int) ($sitemapIndex['runs'] ?? 0) + 1),
                'batch_size' => (int) ($sitemapIndex['batch_size'] ?? 3),
                'scope' => [
                    'source_id' => $sourceId,
                    'retry_failed' => (bool) ($sitemapIndex['retry_failed'] ?? false),
                    'same_domain_only' => true,
                    'html_only' => true,
                ],
                'metrics' => [
                    'runs' => (int) ($sitemapIndex['runs'] ?? 0),
                    'processed_urls' => $processed,
                    'indexed_urls' => (int) ($sitemapIndex['indexed_urls'] ?? 0),
                    'failed_urls' => (int) ($sitemapIndex['failed_urls'] ?? 0),
                    'remaining_unmatched' => $remaining,
                ],
            ]);
        }

        if ($titles !== []) {
            $plans[] = self::planPayload('seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $titles, [
                'total_items' => (int) ($titles['total_items'] ?? 0),
                'sent_items' => (int) ($titles['queued_items'] ?? 0),
                'current_page' => (int) ($titles['current_page'] ?? 1),
                'total_pages' => (int) ($titles['total_pages'] ?? 0),
                'batch_size' => (int) ($titles['batch_size'] ?? 10),
                'scope' => [
                    'scope' => (string) ($titles['scope'] ?? 'only_weak_titles'),
                    'post_types' => (array) ($titles['post_types'] ?? ['post']),
                    'category_ids' => (array) ($titles['category_ids'] ?? []),
                ],
                'metrics' => [
                    'queued_batches' => (int) ($titles['queued_batches'] ?? 0),
                ],
            ]);
        }

        if ($dictionary !== []) {
            $plans[] = self::planPayload('church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $dictionary, [
                'total_items' => (int) ($dictionary['total_items'] ?? 0),
                'processed_items' => (int) ($dictionary['processed_items'] ?? 0),
                'current_page' => (int) ($dictionary['current_page'] ?? 1),
                'total_pages' => (int) ($dictionary['total_pages'] ?? 0),
                'batch_size' => (int) ($dictionary['batch_size'] ?? 10),
                'scope' => [
                    'post_types' => (array) ($dictionary['post_types'] ?? ['post']),
                    'category_ids' => (array) ($dictionary['category_ids'] ?? []),
                    'use_ai_review' => (bool) ($dictionary['use_ai_review'] ?? false),
                ],
                'metrics' => [
                    'created_terms' => (int) ($dictionary['created_terms'] ?? 0),
                    'updated_terms' => (int) ($dictionary['updated_terms'] ?? 0),
                ],
            ]);
        }

        return $plans;
    }

    private static function planPayload(string $type, string $name, string $externalKey, array $state, array $overrides): array
    {
        $metrics = array_merge((array) ($overrides['metrics'] ?? []), [
            'wp_status' => (string) ($state['status'] ?? 'idle'),
            'wp_option_updated_at' => (string) ($state['updated_at'] ?? ''),
        ]);

        return [
            'external_key' => $externalKey,
            'plan_type' => $type,
            'name' => $name,
            'status' => self::planStatus((string) ($state['status'] ?? 'idle'), (array) ($state['queue_pressure_json'] ?? [])),
            'batch_size' => max(1, (int) ($overrides['batch_size'] ?? 10)),
            'total_items' => max(0, (int) ($overrides['total_items'] ?? 0)),
            'discovered_items' => max(0, (int) ($overrides['discovered_items'] ?? 0)),
            'sent_items' => max(0, (int) ($overrides['sent_items'] ?? 0)),
            'processed_items' => max(0, (int) ($overrides['processed_items'] ?? 0)),
            'failed_items' => max(0, (int) ($overrides['failed_items'] ?? count((array) ($state['errors'] ?? [])))),
            'current_page' => max(1, (int) ($overrides['current_page'] ?? 1)),
            'total_pages' => max(0, (int) ($overrides['total_pages'] ?? 0)),
            'scope' => (array) ($overrides['scope'] ?? []),
            'metrics' => $metrics,
            'queue_pressure' => (array) ($state['queue_pressure_json'] ?? []),
            'last_error' => (string) ($state['last_error'] ?? ''),
            'started_at' => (string) ($state['started_at'] ?? ''),
            'paused_at' => ((string) ($state['status'] ?? '') === 'paused') ? (string) ($state['updated_at'] ?? '') : '',
            'completed_at' => (string) ($state['completed_at'] ?? ''),
        ];
    }

    private static function planStatus(string $status, array $queuePressure): string
    {
        if ($status === 'idle') {
            return 'draft';
        }

        if ($status === 'running' && ! empty($queuePressure) && ! ($queuePressure['ok'] ?? true)) {
            return 'waiting_queue';
        }

        return in_array($status, ['running', 'paused', 'completed', 'failed'], true) ? $status : 'draft';
    }

    private static function optionArray(string $option): array
    {
        $state = get_option($option, []);

        return is_array($state) ? $state : [];
    }

    private static function completeBackgroundScan(array $state): void
    {
        $state['status'] = 'completed';
        $state['current_page'] = (int) ($state['total_pages'] ?? 1) + 1;
        $state['updated_at'] = current_time('mysql');
        $state['completed_at'] = current_time('mysql');
        update_option(self::BACKGROUND_SCAN_OPTION, $state, false);
        update_option('osl_full_scan_next_page', 1);
        BackgroundPlanControl::report(new LaravelApiClient(), 'full_site_scan', 'مسح الموقع الكامل', 'wp:full_site_scan:default', $state, [
            'processed_items' => (int) ($state['sent_items'] ?? 0),
            'scope' => [
                'post_types' => (array) ($state['post_types'] ?? ['post']),
                'category_ids' => (array) ($state['category_ids'] ?? []),
            ],
        ]);
        self::clearBackgroundCron();

        Logger::write('Background full index scan completed.', $state);
    }

    private static function scheduleBackgroundCron(): void
    {
        if (! wp_next_scheduled(self::BACKGROUND_SCAN_HOOK)) {
            wp_schedule_event(time() + 60, 'osl_five_minutes', self::BACKGROUND_SCAN_HOOK);
        }
    }

    private static function clearBackgroundCron(): void
    {
        wp_clear_scheduled_hook(self::BACKGROUND_SCAN_HOOK);
    }

    private static function backgroundScanState(): array
    {
        $state = get_option(self::BACKGROUND_SCAN_OPTION, []);

        if (! is_array($state)) {
            $state = [];
        }

        return array_merge([
            'status' => 'idle',
            'batch_size' => self::scanBatchSize(get_option('osl_batch_size', 10)),
            'post_types' => ['post'],
            'category_ids' => [],
            'current_page' => 1,
            'total_pages' => 0,
            'total_items' => 0,
            'sent_items' => 0,
            'sent_batches' => 0,
            'last_error' => '',
            'errors' => [],
            'queue_pressure_json' => [],
            'started_at' => '',
            'updated_at' => '',
            'completed_at' => '',
        ], $state);
    }

    private static function backgroundScanStateForOutput(): array
    {
        $state = self::backgroundScanState();
        $totalPages = max(1, (int) ($state['total_pages'] ?? 1));
        $currentPage = max(1, min((int) ($state['current_page'] ?? 1), $totalPages + 1));
        $percent = ($state['status'] ?? '') === 'completed'
            ? 100
            : (int) min(100, max(0, round((($currentPage - 1) / $totalPages) * 100)));

        $state['progress_percent'] = $percent;
        $state['is_scheduled'] = (bool) wp_next_scheduled(self::BACKGROUND_SCAN_HOOK);

        return $state;
    }

    private static function postTypes(array $values): array
    {
        $types = array_values(array_intersect(PostBatchReader::availablePostTypeNames(), array_map('sanitize_key', $values)));

        return $types === [] ? ['post'] : $types;
    }

    private static function scanBatchSize(mixed $value): int
    {
        return max(1, min(self::MAX_SCAN_BATCH_SIZE, absint($value)));
    }

    private static function queuePressure(): array
    {
        $status = (new LaravelApiClient())->queueDashboard();

        if (! ($status['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => (string) ($status['message'] ?? 'Unable to read Laravel queue status.'),
            ];
        }

        $queue = (array) ($status['queue'] ?? []);
        $pending = (int) ($queue['pending_jobs'] ?? 0);

        if ($pending >= self::MAX_PENDING_BEFORE_SCAN_WAIT) {
            return [
                'ok' => false,
                'pending_jobs' => $pending,
                'max_pending_before_wait' => self::MAX_PENDING_BEFORE_SCAN_WAIT,
                'message' => 'طابور Laravel ممتلئ حاليا. سيتم استئناف المسح تلقائيا بعد انخفاض المهام المعلقة.',
            ];
        }

        return [
            'ok' => true,
            'pending_jobs' => $pending,
            'max_pending_before_wait' => self::MAX_PENDING_BEFORE_SCAN_WAIT,
        ];
    }
}
