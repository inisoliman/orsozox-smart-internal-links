<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;
use Orsozox\SmartLinks\Infrastructure\WordPress\PostBatchReader;
use Orsozox\SmartLinks\Support\BackgroundPlanControl;

class TitleOptimizationPage
{
    private const BACKGROUND_TITLE_OPTION = 'osl_background_title_state';
    private const BACKGROUND_TITLE_HOOK = 'osl_background_title_process_event';
    private const MAX_PENDING_BEFORE_WAIT = 40;
    private const MAX_BATCH_SIZE = 50;

    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $client = new LaravelApiClient();
        $notice = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && check_admin_referer('osl_title_action', 'osl_title_nonce')) {
            $notice = self::handleAction($client);
        }

        $filters = [
            'status' => sanitize_text_field((string) ($_GET['status'] ?? 'pending')),
            'search' => sanitize_text_field((string) ($_GET['s'] ?? '')),
            'type' => sanitize_text_field((string) ($_GET['type'] ?? '')),
            'category' => sanitize_text_field((string) ($_GET['category'] ?? '')),
            'min_confidence' => sanitize_text_field((string) ($_GET['min_confidence'] ?? '')),
            'sort' => sanitize_text_field((string) ($_GET['sort'] ?? 'confidence')),
            'direction' => sanitize_text_field((string) ($_GET['direction'] ?? 'desc')),
            'page' => max(1, absint($_GET['paged'] ?? 1)),
            'per_page' => max(5, min(100, absint($_GET['per_page'] ?? 25))),
        ];

        $suggestions = $client->titleSuggestions($filters);

        if (! isset($_GET['status']) && ($suggestions['ok'] ?? false)) {
            $summary = (array) ($suggestions['summary'] ?? []);

            if ((int) ($summary['pending'] ?? 0) === 0 && (int) ($summary['rejected'] ?? 0) > 0) {
                $filters['status'] = '';
                $_GET['status'] = '';
                $suggestions = $client->titleSuggestions($filters);
                $notice = [
                    'ok' => false,
                    'message' => 'لا توجد اقتراحات عناوين قيد المراجعة حاليا، لذلك تم عرض كل الحالات تلقائيا حتى تظهر النتائج المرفوضة أو المطبقة.',
                ];
            }
        }
        $categories = get_categories(['hide_empty' => false]);
        $availablePostTypes = PostBatchReader::availablePostTypes();
        $titleBackgroundState = self::backgroundTitleStateForOutput();
        $titleQualityReport = $client->titleQualityReport(20);

        include OSL_PLUGIN_DIR . 'templates/title-optimization.php';
    }

    private static function handleAction(LaravelApiClient $client): array
    {
        $action = sanitize_text_field((string) ($_POST['osl_title_action'] ?? ''));

        if ($action === 'process') {
            $categoryIds = array_values(array_filter(array_map('absint', (array) ($_POST['categories'] ?? []))));
            $postTypes = self::postTypes((array) ($_POST['post_types'] ?? ['post']));

            return self::startBackgroundTitleProcessing(
                sanitize_text_field((string) ($_POST['scope'] ?? 'only_weak_titles')),
                $postTypes,
                $categoryIds,
                self::batchSize($_POST['batch_size'] ?? 10)
            );
        }

        if ($action === 'pause_background' || $action === 'stop_background') {
            return self::pauseBackgroundTitleProcessing();
        }

        if ($action === 'review') {
            return self::reviewSingle($client);
        }

        if ($action === 'bulk_review') {
            return self::bulkReview($client);
        }

        if ($action === 'bulk_reject_all') {
            return $client->bulkReviewAllTitleSuggestions('rejected', self::titleFiltersFromPost());
        }

        if ($action === 'bulk_reopen_rejected') {
            $filters = self::titleFiltersFromPost();
            $filters['status'] = 'rejected';

            return $client->bulkReviewAllTitleSuggestions('pending', $filters);
        }

        if ($action === 'bulk_delete_all') {
            return $client->deleteTitleSuggestions(self::titleFiltersFromPost());
        }

        if ($action === 'rollback') {
            return self::rollbackSingle($client);
        }

        return ['ok' => false, 'message' => 'Unknown title action.'];
    }

    public static function runBackgroundTitleProcessing(): void
    {
        $state = self::backgroundTitleState();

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

        if (BackgroundPlanControl::pauseIfRemoteStopped($client, 'wp:seo_titles:site', $state, self::BACKGROUND_TITLE_OPTION)) {
            self::clearBackgroundCron();
            return;
        }

        BackgroundPlanControl::report($client, 'seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $state, [
            'sent_items' => (int) ($state['queued_items'] ?? 0),
            'scope' => [
                'scope' => (string) ($state['scope'] ?? 'only_weak_titles'),
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
            ],
        ]);

        if ($totalItems === 0 || $page > $totalPages) {
            self::completeBackgroundTitleProcessing($state);
            return;
        }

        $pressure = self::queuePressure($client);

        if (! ($pressure['ok'] ?? false)) {
            $state['last_error'] = (string) ($pressure['message'] ?? 'Laravel queue is busy. Title processing will retry later.');
            $state['queue_pressure_json'] = $pressure;
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_TITLE_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $state, [
                'sent_items' => (int) ($state['queued_items'] ?? 0),
                'scope' => [
                    'scope' => (string) ($state['scope'] ?? 'only_weak_titles'),
                    'post_types' => $postTypes,
                    'category_ids' => $categoryIds,
                ],
            ]);
            self::scheduleBackgroundCron();
            return;
        }

        $ids = self::postIdsForScope($categoryIds, $postTypes, $page, $batchSize);

        if ($ids === []) {
            self::completeBackgroundTitleProcessing($state);
            return;
        }

        $result = $client->startTitleProcessing([
            'scope' => (string) ($state['scope'] ?? 'only_weak_titles'),
            'post_types' => $postTypes,
            'content_ids' => $ids,
            'title_seo_settings' => $client->titleSeoSettings(),
            'reprocess' => true,
            'process_now' => false,
            'immediate_limit' => 1,
        ]);

        if (! ($result['ok'] ?? false)) {
            $message = (string) ($result['message'] ?? wp_json_encode($result, JSON_UNESCAPED_UNICODE));
            $state['status'] = 'failed';
            $state['last_error'] = $message;
            $state['errors'] = array_slice(array_merge((array) ($state['errors'] ?? []), [$message]), -10);
            $state['updated_at'] = current_time('mysql');
            update_option(self::BACKGROUND_TITLE_OPTION, $state, false);
            BackgroundPlanControl::report($client, 'seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $state, [
                'sent_items' => (int) ($state['queued_items'] ?? 0),
            ]);
            self::clearBackgroundCron();
            return;
        }

        $state['queued_items'] = (int) ($state['queued_items'] ?? 0) + (int) ($result['queued_items'] ?? count($ids));
        $state['queued_batches'] = (int) ($state['queued_batches'] ?? 0) + (int) ($result['queued_batches'] ?? 1);
        $state['current_page'] = $page + 1;
        $state['last_error'] = '';
        $state['queue_pressure_json'] = $pressure;
        $state['updated_at'] = current_time('mysql');

        if ($state['current_page'] > $totalPages) {
            self::completeBackgroundTitleProcessing($state);
            return;
        }

        update_option(self::BACKGROUND_TITLE_OPTION, $state, false);
        BackgroundPlanControl::report($client, 'seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $state, [
            'sent_items' => (int) ($state['queued_items'] ?? 0),
            'scope' => [
                'scope' => (string) ($state['scope'] ?? 'only_weak_titles'),
                'post_types' => $postTypes,
                'category_ids' => $categoryIds,
            ],
        ]);
        self::scheduleBackgroundCron();
    }

    private static function reviewSingle(LaravelApiClient $client): array
    {
        $suggestionId = absint($_POST['suggestion_id'] ?? 0);
        $status = sanitize_text_field((string) ($_POST['review_status'] ?? ''));
        $finalTitle = sanitize_text_field((string) ($_POST['final_title'] ?? ''));

        if ($suggestionId <= 0 || ! in_array($status, ['approved', 'rejected', 'edited'], true)) {
            return ['ok' => false, 'message' => 'Invalid review request.'];
        }

        $review = $client->reviewTitleSuggestion($suggestionId, $status === 'edited' ? 'approved' : $status, $finalTitle);

        if (! ($review['ok'] ?? false) || $status === 'rejected') {
            return $review;
        }

        $postId = absint($review['external_id'] ?? 0);
        $approvedTitle = sanitize_text_field((string) ($review['approved_title'] ?? $finalTitle));

        if ($postId <= 0 || $approvedTitle === '') {
            return ['ok' => false, 'message' => 'Approved title has no matching WordPress post.'];
        }

        $post = get_post($postId);

        if (! $post) {
            return ['ok' => false, 'message' => 'WordPress post was not found.'];
        }

        $previousTitle = get_the_title($post);
        $originalSlug = (string) $post->post_name;
        $updated = wp_update_post([
            'ID' => $postId,
            'post_title' => $approvedTitle,
            'post_name' => $originalSlug,
        ], true);

        if (is_wp_error($updated)) {
            return ['ok' => false, 'message' => $updated->get_error_message()];
        }

        $applied = $client->markTitleApplied($suggestionId, $previousTitle, $approvedTitle, $postId);

        if (! ($applied['ok'] ?? false)) {
            wp_update_post([
                'ID' => $postId,
                'post_title' => $previousTitle,
                'post_name' => $originalSlug,
            ], true);
            $client->reviewTitleSuggestion($suggestionId, 'pending', $approvedTitle);

            return $applied;
        }

        return [
            'ok' => true,
            'message' => 'Title applied safely. Slug was preserved.',
        ];
    }

    private static function bulkReview(LaravelApiClient $client): array
    {
        $ids = array_map('absint', (array) ($_POST['suggestion_ids'] ?? []));
        $status = sanitize_text_field((string) ($_POST['bulk_status'] ?? ''));

        if ($ids === [] || ! in_array($status, ['pending', 'approved', 'rejected'], true)) {
            return ['ok' => false, 'message' => 'Invalid bulk review request.'];
        }

        return $client->bulkReviewTitleSuggestions($ids, $status);
    }

    private static function rollbackSingle(LaravelApiClient $client): array
    {
        $suggestionId = absint($_POST['suggestion_id'] ?? 0);

        if ($suggestionId <= 0) {
            return ['ok' => false, 'message' => 'Invalid rollback request.'];
        }

        $rollback = $client->rollbackTitleSuggestion($suggestionId);

        if (! ($rollback['ok'] ?? false)) {
            return $rollback;
        }

        $postId = absint($rollback['external_id'] ?? 0);
        $restoreTitle = sanitize_text_field((string) ($rollback['restore_title'] ?? ''));
        $post = $postId > 0 ? get_post($postId) : null;

        if (! $post || $restoreTitle === '') {
            return ['ok' => false, 'message' => 'Rollback target was not found in WordPress.'];
        }

        $updated = wp_update_post([
            'ID' => $postId,
            'post_title' => $restoreTitle,
            'post_name' => (string) $post->post_name,
        ], true);

        if (is_wp_error($updated)) {
            return ['ok' => false, 'message' => $updated->get_error_message()];
        }

        return ['ok' => true, 'message' => 'Previous title restored safely. Slug was preserved.'];
    }

    private static function titleFiltersFromPost(): array
    {
        return [
            'status' => sanitize_text_field((string) ($_POST['filter_status'] ?? 'pending')),
            'search' => sanitize_text_field((string) ($_POST['filter_search'] ?? '')),
            'type' => sanitize_text_field((string) ($_POST['filter_type'] ?? '')),
            'category' => sanitize_text_field((string) ($_POST['filter_category'] ?? '')),
            'min_confidence' => sanitize_text_field((string) ($_POST['filter_min_confidence'] ?? '')),
        ];
    }

    private static function startBackgroundTitleProcessing(string $scope, array $postTypes, array $categoryIds, int $batchSize): array
    {
        $categoryIds = array_values(array_filter(array_map('absint', $categoryIds)));
        $postTypes = self::postTypes($postTypes);
        $batchSize = self::batchSize($batchSize);
        $totalItems = self::countPostsForScope($categoryIds, $postTypes);
        $totalPages = max(1, (int) ceil($totalItems / $batchSize));

        $state = [
            'status' => $totalItems > 0 ? 'running' : 'completed',
            'scope' => $scope,
            'post_types' => $postTypes,
            'category_ids' => $categoryIds,
            'batch_size' => $batchSize,
            'current_page' => 1,
            'total_pages' => $totalPages,
            'total_items' => $totalItems,
            'queued_items' => 0,
            'queued_batches' => 0,
            'last_error' => '',
            'errors' => [],
            'queue_pressure_json' => [],
            'started_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
            'completed_at' => $totalItems > 0 ? '' : current_time('mysql'),
        ];

        update_option(self::BACKGROUND_TITLE_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $state, [
            'sent_items' => (int) ($state['queued_items'] ?? 0),
            'scope' => [
                'scope' => (string) ($state['scope'] ?? 'only_weak_titles'),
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

        return [
            'ok' => true,
            'message' => $totalItems > 0
                ? 'بدأت معالجة العناوين في الخلفية وسترسل كل العناصر المطابقة على دفعات آمنة عبر WP-Cron.'
                : 'لا يوجد محتوى منشور مطابق للفلاتر المختارة.',
            'background_title' => self::backgroundTitleStateForOutput(),
        ];
    }

    private static function pauseBackgroundTitleProcessing(): array
    {
        $state = self::backgroundTitleState();
        $state['status'] = 'paused';
        $state['updated_at'] = current_time('mysql');
        update_option(self::BACKGROUND_TITLE_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $state, [
            'sent_items' => (int) ($state['queued_items'] ?? 0),
        ]);
        self::clearBackgroundCron();

        return [
            'ok' => true,
            'message' => 'تم إيقاف معالجة العناوين مؤقتا.',
            'background_title' => self::backgroundTitleStateForOutput(),
        ];
    }

    private static function completeBackgroundTitleProcessing(array $state): void
    {
        $state['status'] = 'completed';
        $state['current_page'] = (int) ($state['total_pages'] ?? 1) + 1;
        $state['updated_at'] = current_time('mysql');
        $state['completed_at'] = current_time('mysql');
        update_option(self::BACKGROUND_TITLE_OPTION, $state, false);
        BackgroundPlanControl::report(new LaravelApiClient(), 'seo_titles', 'تحسين عناوين SEO', 'wp:seo_titles:site', $state, [
            'sent_items' => (int) ($state['queued_items'] ?? 0),
        ]);
        self::clearBackgroundCron();
    }

    public static function scheduleBackgroundTitleProcessing(): void
    {
        $state = get_option(self::BACKGROUND_TITLE_OPTION, []);

        if (! is_array($state) || ($state['status'] ?? '') !== 'running') {
            return;
        }

        self::scheduleBackgroundCron();
    }

    private static function scheduleBackgroundCron(): void
    {
        if (! wp_next_scheduled(self::BACKGROUND_TITLE_HOOK)) {
            wp_schedule_event(time() + 60, 'osl_five_minutes', self::BACKGROUND_TITLE_HOOK);
        }
    }

    private static function clearBackgroundCron(): void
    {
        wp_clear_scheduled_hook(self::BACKGROUND_TITLE_HOOK);
    }

    private static function backgroundTitleState(): array
    {
        $state = get_option(self::BACKGROUND_TITLE_OPTION, []);

        if (! is_array($state)) {
            $state = [];
        }

        return array_merge([
            'status' => 'idle',
            'scope' => 'only_weak_titles',
            'post_types' => ['post'],
            'category_ids' => [],
            'batch_size' => 10,
            'current_page' => 1,
            'total_pages' => 0,
            'total_items' => 0,
            'queued_items' => 0,
            'queued_batches' => 0,
            'last_error' => '',
            'errors' => [],
            'queue_pressure_json' => [],
            'started_at' => '',
            'updated_at' => '',
            'completed_at' => '',
        ], $state);
    }

    private static function backgroundTitleStateForOutput(): array
    {
        $state = self::backgroundTitleState();
        $totalPages = max(1, (int) ($state['total_pages'] ?? 1));
        $currentPage = max(1, min((int) ($state['current_page'] ?? 1), $totalPages + 1));
        $percent = ($state['status'] ?? '') === 'completed'
            ? 100
            : (int) min(100, max(0, round((($currentPage - 1) / $totalPages) * 100)));

        $state['progress_percent'] = $percent;
        $state['is_scheduled'] = (bool) wp_next_scheduled(self::BACKGROUND_TITLE_HOOK);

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
                'message' => 'طابور Laravel ممتلئ حاليا. سيتم استئناف معالجة العناوين تلقائيا بعد انخفاض المهام المعلقة.',
            ];
        }

        return [
            'ok' => true,
            'pending_jobs' => $pending,
            'max_pending_before_wait' => self::MAX_PENDING_BEFORE_WAIT,
        ];
    }
}
