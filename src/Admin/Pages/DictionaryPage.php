<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;
use Orsozox\SmartLinks\Infrastructure\WordPress\PostBatchReader;
use Orsozox\SmartLinks\Support\BackgroundPlanControl;

class DictionaryPage
{
    private const BACKGROUND_DICTIONARY_OPTION = 'osl_background_dictionary_state';
    private const BACKGROUND_DICTIONARY_HOOK = 'osl_background_dictionary_expand_event';
    private const MAX_PENDING_BEFORE_WAIT = 40;
    private const MAX_BATCH_SIZE = 50;

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $client = new LaravelApiClient();
        $actionResult = null;

        if (isset($_POST['osl_seed_dictionary_defaults']) && check_admin_referer('osl_seed_dictionary_defaults')) {
            $actionResult = $client->seedDictionaryDefaults();
        }

        if (isset($_POST['osl_expand_dictionary_from_site']) && check_admin_referer('osl_expand_dictionary_from_site')) {
            $actionResult = self::startBackgroundDictionaryExpansion(
                self::postTypes((array) ($_POST['osl_dictionary_post_types'] ?? ['post'])),
                array_values(array_filter(array_map('absint', (array) ($_POST['osl_dictionary_categories'] ?? [])))),
                self::batchSize($_POST['osl_dictionary_expand_limit'] ?? 10),
                (int) ($_POST['osl_dictionary_ai_review'] ?? 0) === 1
            );
        }

        if (isset($_POST['osl_pause_dictionary_background']) && check_admin_referer('osl_expand_dictionary_from_site')) {
            $actionResult = self::pauseBackgroundDictionaryExpansion();
        }

        $dictionary = $client->dictionaryEntries([
            'search' => sanitize_text_field((string) ($_GET['s'] ?? '')),
            'type' => sanitize_text_field((string) ($_GET['type'] ?? '')),
            'sort' => sanitize_text_field((string) ($_GET['sort'] ?? 'priority')),
            'direction' => sanitize_text_field((string) ($_GET['direction'] ?? 'desc')),
            'page' => max(1, absint($_GET['paged'] ?? 1)),
            'per_page' => max(5, min(100, absint($_GET['per_page'] ?? 25))),
        ]);
        $categories = get_categories(['hide_empty' => false]);
        $availablePostTypes = PostBatchReader::availablePostTypes();
        $dictionaryBackgroundState = self::backgroundDictionaryStateForOutput();

        include OSL_PLUGIN_DIR . 'templates/dictionary.php';
    }

    public static function runBackgroundDictionaryExpansion(): void
    {
        $state = self::backgroundDictionaryState();

        if (($state['status'] ?? '') !== 'running') {
            self::clearBackgroundCron();
            return;
        }

        $client = new LaravelApiClient();
        $postTypes = self::postTypes((array) ($state['post_types'] ?? ['post']));
        $categoryIds = array_values(array_filter(array_map('absint', (array) ($state['category_ids'] ?? []))));
        $batchSize = self::batchSize($state['batch_size'] ?? 10);
        $totalItems = self::countPostsForScope($categoryIds, $postTypes);
        $totalPages = max(1, (int) ceil($totalItems / $batchSize));
        $page = max(1, (int) ($state['current_page'] ?? 1));

        $state['total_items'] = $totalItems;
        $state['total_pages'] = $totalPages;
        $state['updated_at'] = current_time('mysql');

        if (BackgroundPlanControl::pauseIfRemoteStopped($client, 'wp:church_dictionary:site', $state, self::BACKGROUND_DICTIONARY_OPTION)) {
            self::clearBackgroundCron();
            return;
        }

        BackgroundPlanControl::report($client, 'church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $state, [
            'processed_items' => (int) ($state['processed_items'] ?? 0),
            'scope' => [
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
                'use_ai_review' => (bool) ($state['use_ai_review'] ?? false),
            ],
        ]);

        if ($totalItems === 0 || $page > $totalPages) {
            self::completeBackgroundDictionaryExpansion($state);
            return;
        }

        $pressure = self::queuePressure($client);

        if (! ($pressure['ok'] ?? false)) {
            $state['last_error'] = (string) ($pressure['message'] ?? 'Laravel queue is busy. Dictionary expansion will retry later.');
            $state['queue_pressure_json'] = $pressure;
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_DICTIONARY_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $state, [
                'processed_items' => (int) ($state['processed_items'] ?? 0),
                'scope' => [
                    'post_types' => $postTypes,
                    'category_ids' => $categoryIds,
                    'use_ai_review' => (bool) ($state['use_ai_review'] ?? false),
                ],
            ]);
            self::scheduleBackgroundCron();
            return;
        }

        $ids = self::postIdsForScope($categoryIds, $postTypes, $page, $batchSize);

        if ($ids === []) {
            self::completeBackgroundDictionaryExpansion($state);
            return;
        }

        $result = $client->expandDictionaryFromSite(count($ids), (bool) ($state['use_ai_review'] ?? false), $ids);

        if (! ($result['ok'] ?? false)) {
            $message = (string) ($result['message'] ?? wp_json_encode($result, JSON_UNESCAPED_UNICODE));
            $state['status'] = 'failed';
            $state['last_error'] = $message;
            $state['errors'] = array_slice(array_merge((array) ($state['errors'] ?? []), [$message]), -10);
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_DICTIONARY_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $state, [
                'processed_items' => (int) ($state['processed_items'] ?? 0),
            ]);
            self::clearBackgroundCron();
            return;
        }

        $state['processed_items'] = (int) ($state['processed_items'] ?? 0) + (int) ($result['source_items'] ?? count($ids));
        $state['created_terms'] = (int) ($state['created_terms'] ?? 0) + (int) ($result['created'] ?? 0);
        $state['updated_terms'] = (int) ($state['updated_terms'] ?? 0) + (int) ($result['updated'] ?? 0);
        $state['current_page'] = $page + 1;
        $state['last_error'] = '';
        $state['queue_pressure_json'] = $pressure;
        $state['updated_at'] = current_time('mysql');

        if ($state['current_page'] > $totalPages) {
            self::completeBackgroundDictionaryExpansion($state);
            return;
        }

        update_option(self::BACKGROUND_DICTIONARY_OPTION, $state, false);
        BackgroundPlanControl::report($client, 'church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $state, [
            'processed_items' => (int) ($state['processed_items'] ?? 0),
            'scope' => [
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
                'use_ai_review' => (bool) ($state['use_ai_review'] ?? false),
            ],
        ]);
        self::scheduleBackgroundCron();
    }

    public static function scheduleBackgroundDictionaryExpansion(): void
    {
        $state = get_option(self::BACKGROUND_DICTIONARY_OPTION, []);

        if (! is_array($state) || ($state['status'] ?? '') !== 'running') {
            return;
        }

        self::scheduleBackgroundCron();
    }

    private static function startBackgroundDictionaryExpansion(array $postTypes, array $categoryIds, int $batchSize, bool $useAiReview): array
    {
        $categoryIds = array_values(array_filter(array_map('absint', $categoryIds)));
        $postTypes = self::postTypes($postTypes);
        $batchSize = self::batchSize($batchSize);
        $totalItems = self::countPostsForScope($categoryIds, $postTypes);
        $totalPages = max(1, (int) ceil($totalItems / $batchSize));

        $state = [
            'status' => $totalItems > 0 ? 'running' : 'completed',
            'post_types' => $postTypes,
            'category_ids' => $categoryIds,
            'batch_size' => $batchSize,
            'use_ai_review' => $useAiReview,
            'current_page' => 1,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'processed_items' => 0,
            'created_terms' => 0,
            'updated_terms' => 0,
            'last_error' => '',
            'errors' => [],
            'queue_pressure_json' => [],
            'started_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
            'completed_at' => $totalItems > 0 ? '' : current_time('mysql'),
        ];

        update_option(self::BACKGROUND_DICTIONARY_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $state, [
            'processed_items' => (int) ($state['processed_items'] ?? 0),
            'scope' => [
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
                'use_ai_review' => $useAiReview,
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

        return [
            'ok' => true,
            'message' => $totalItems > 0
                ? 'بدأ توسيع القاموس في الخلفية وسيعمل على كل العناصر المطابقة على دفعات آمنة.'
                : 'لا يوجد محتوى منشور مطابق للفلاتر المختارة.',
            'background_dictionary' => self::backgroundDictionaryStateForOutput(),
        ];
    }

    private static function pauseBackgroundDictionaryExpansion(): array
    {
        $state = self::backgroundDictionaryState();
        $state['status'] = 'paused';
        $state['updated_at'] = current_time('mysql');
        update_option(self::BACKGROUND_DICTIONARY_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $state, [
            'processed_items' => (int) ($state['processed_items'] ?? 0),
        ]);
        self::clearBackgroundCron();

        return [
            'ok' => true,
            'message' => 'تم إيقاف توسيع القاموس مؤقتا.',
            'background_dictionary' => self::backgroundDictionaryStateForOutput(),
        ];
    }

    private static function completeBackgroundDictionaryExpansion(array $state): void
    {
        $state['status'] = 'completed';
        $state['current_page'] = (int) ($state['total_pages'] ?? 1) + 1;
        $state['updated_at'] = current_time('mysql');
        $state['completed_at'] = current_time('mysql');
        update_option(self::BACKGROUND_DICTIONARY_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'church_dictionary', 'توسيع القاموس الكنسي', 'wp:church_dictionary:site', $state, [
            'processed_items' => (int) ($state['processed_items'] ?? 0),
        ]);
        self::clearBackgroundCron();
    }

    private static function scheduleBackgroundCron(): void
    {
        if (! wp_next_scheduled(self::BACKGROUND_DICTIONARY_HOOK)) {
            wp_schedule_event(time() + 60, 'osl_five_minutes', self::BACKGROUND_DICTIONARY_HOOK);
        }
    }

    private static function clearBackgroundCron(): void
    {
        wp_clear_scheduled_hook(self::BACKGROUND_DICTIONARY_HOOK);
    }

    private static function backgroundDictionaryState(): array
    {
        $state = get_option(self::BACKGROUND_DICTIONARY_OPTION, []);

        if (! is_array($state)) {
            $state = [];
        }

        return array_merge([
            'status' => 'idle',
            'post_types' => ['post'],
            'category_ids' => [],
            'batch_size' => 10,
            'use_ai_review' => false,
            'current_page' => 1,
            'total_pages' => 0,
            'total_items' => 0,
            'processed_items' => 0,
            'created_terms' => 0,
            'updated_terms' => 0,
            'last_error' => '',
            'errors' => [],
            'queue_pressure_json' => [],
            'started_at' => '',
            'updated_at' => '',
            'completed_at' => '',
        ], $state);
    }

    private static function backgroundDictionaryStateForOutput(): array
    {
        $state = self::backgroundDictionaryState();
        $totalPages = max(1, (int) ($state['total_pages'] ?? 1));
        $currentPage = max(1, min((int) ($state['current_page'] ?? 1), $totalPages + 1));
        $percent = ($state['status'] ?? '') === 'completed'
            ? 100
            : (int) min(100, max(0, round((($currentPage - 1) / $totalPages) * 100)));

        $state['progress_percent'] = $percent;
        $state['is_scheduled'] = (bool) wp_next_scheduled(self::BACKGROUND_DICTIONARY_HOOK);

        return $state;
    }

    /**
     * @param array<int, int> $categoryIds
     * @param array<int, string> $postTypes
     * @return array<int, int>
     */
    private static function postIdsForScope(array $categoryIds, array $postTypes, int $page, int $perPage): array
    {
        $postTypes = self::postTypes($postTypes);

        if ($categoryIds !== [] && ! in_array('post', $postTypes, true)) {
            return [];
        }

        $args = [
            'post_type' => $categoryIds === [] ? $postTypes : ['post'],
            'post_status' => 'publish',
            'posts_per_page' => self::batchSize($perPage),
            'paged' => max(1, $page),
            'fields' => 'ids',
            'no_found_rows' => true,
        ];

        if ($categoryIds !== []) {
            $args['category__in'] = $categoryIds;
        }

        $query = new \WP_Query($args);

        return array_values(array_map('absint', $query->posts));
    }

    /**
     * @param array<int, int> $categoryIds
     * @param array<int, string> $postTypes
     */
    private static function countPostsForScope(array $categoryIds, array $postTypes): int
    {
        $postTypes = self::postTypes($postTypes);

        if ($categoryIds !== [] && ! in_array('post', $postTypes, true)) {
            return 0;
        }

        $args = [
            'post_type' => $categoryIds === [] ? $postTypes : ['post'],
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'paged' => 1,
            'fields' => 'ids',
            'no_found_rows' => false,
        ];

        if ($categoryIds !== []) {
            $args['category__in'] = $categoryIds;
        }

        $query = new \WP_Query($args);

        return (int) $query->found_posts;
    }

    private static function postTypes(array $values): array
    {
        $types = array_values(array_intersect(PostBatchReader::availablePostTypeNames(), array_map('sanitize_key', $values)));

        return $types === [] ? ['post'] : $types;
    }

    private static function batchSize(mixed $value): int
    {
        return max(1, min(self::MAX_BATCH_SIZE, absint($value)));
    }

    private static function queuePressure(LaravelApiClient $client): array
    {
        $status = $client->queueDashboard();

        if (! ($status['ok'] ?? false)) {
            return [
                'ok' => false,
                'message' => (string) ($status['message'] ?? 'Unable to read Laravel queue status.'),
            ];
        }

        $queue = (array) ($status['queue'] ?? []);
        $pending = (int) ($queue['pending_jobs'] ?? 0);

        if ($pending >= self::MAX_PENDING_BEFORE_WAIT) {
            return [
                'ok' => false,
                'pending_jobs' => $pending,
                'max_pending_before_wait' => self::MAX_PENDING_BEFORE_WAIT,
                'message' => 'طابور Laravel ممتلئ حاليا. سيتم استئناف القاموس تلقائيا بعد انخفاض المهام المعلقة.',
            ];
        }

        return [
            'ok' => true,
            'pending_jobs' => $pending,
            'max_pending_before_wait' => self::MAX_PENDING_BEFORE_WAIT,
        ];
    }
}
