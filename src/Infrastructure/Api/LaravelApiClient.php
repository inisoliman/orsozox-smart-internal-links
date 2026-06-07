<?php

namespace Orsozox\SmartLinks\Infrastructure\Api;

class LaravelApiClient
{
    private RequestSigner $signer;

    public function __construct()
    {
        $this->signer = new RequestSigner();
    }

    public function ping(): array
    {
        return $this->post('/api/osl/ping', []);
    }

    public function health(): array
    {
        return $this->get('/api/osl/health', false);
    }

    public function deepHealth(): array
    {
        return $this->get('/api/osl/health/deep', true);
    }

    public function dashboardOverview(): array
    {
        return $this->get('/api/osl/dashboard/overview', true);
    }

    public function dashboardAnalytics(): array
    {
        return $this->get('/api/osl/dashboard/analytics', true);
    }

    public function semanticGraph(array $filters = []): array
    {
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== '' && $value !== null));

        return $this->get('/api/osl/dashboard/graph' . ($query ? '?' . $query : ''), true);
    }

    public function queueDashboard(): array
    {
        return $this->get('/api/osl/dashboard/queue', true);
    }

    public function systemLogs(array $filters = []): array
    {
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== '' && $value !== null));

        return $this->get('/api/osl/dashboard/logs' . ($query ? '?' . $query : ''), true);
    }

    public function scanPlans(array $filters = []): array
    {
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== '' && $value !== null));

        return $this->get('/api/osl/scan-plans' . ($query ? '?' . $query : ''), true);
    }

    public function scanPlanByExternalKey(string $externalKey): array
    {
        $result = $this->scanPlans([
            'external_key' => $externalKey,
            'limit' => 1,
        ]);

        if (! ($result['ok'] ?? false)) {
            return $result;
        }

        $plans = (array) ($result['plans'] ?? []);

        return [
            'ok' => true,
            'plan' => (array) ($plans[0] ?? []),
        ];
    }

    public function reportScanPlans(array $plans): array
    {
        return $this->post('/api/osl/scan-plans/report', [
            'plans' => array_values($plans),
        ]);
    }

    public function pauseLaravelScanPlans(array $types = []): array
    {
        return $this->post('/api/osl/scan-plans/pause-all', [
            'types' => array_values(array_map('sanitize_key', $types)),
        ]);
    }

    public function sendContentBatch(array $items): array
    {
        return $this->post('/api/osl/content/index-batch', [
            'source_type' => 'wordpress',
            'source_name' => get_bloginfo('name'),
            'source_base_url' => home_url('/'),
            'semantic_settings' => $this->semanticSettings(),
            'items' => $items,
        ]);
    }

    public function syncSettings(): array
    {
        return $this->post('/api/osl/sites/sync-settings', [
            'semantic_settings' => $this->semanticSettings(),
            'title_seo_settings' => $this->titleSeoSettings(),
        ]);
    }

    public function processIndexedContent(array $postTypes = ['post'], int $limit = 200, bool $reprocess = false): array
    {
        return $this->post('/api/osl/content/process-indexed', [
            'content_types' => array_values(array_map('sanitize_key', $postTypes)),
            'limit' => max(1, min(1000, $limit)),
            'reprocess' => $reprocess,
        ]);
    }

    public function suggestions(array $filters = []): array
    {
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== '' && $value !== null));

        return $this->get('/api/osl/suggestions' . ($query ? '?' . $query : ''), true);
    }

    public function reviewSuggestion(int $suggestionId, string $status, string $anchorText = '', string $targetUrl = ''): array
    {
        return $this->post('/api/osl/suggestions/' . $suggestionId . '/review', array_filter([
            'status' => $status,
            'anchor_text' => $anchorText,
            'target_url' => $targetUrl,
        ], static fn ($value): bool => $value !== '' && $value !== null));
    }

    public function markSuggestionApplied(int $suggestionId, int $postId, string $anchorText, string $targetUrl, string $oldHash, string $newHash, string $batchToken = ''): array
    {
        return $this->post('/api/osl/suggestions/' . $suggestionId . '/applied', [
            'wordpress_post_id' => $postId,
            'anchor_text' => $anchorText,
            'target_url' => $targetUrl,
            'old_content_hash' => $oldHash,
            'new_content_hash' => $newHash,
            'batch_token' => $batchToken,
        ]);
    }

    public function markSuggestionRolledBack(int $suggestionId, int $postId, string $restoredHash): array
    {
        return $this->post('/api/osl/suggestions/' . $suggestionId . '/rollback', [
            'wordpress_post_id' => $postId,
            'restored_content_hash' => $restoredHash,
        ]);
    }

    public function bulkReviewSuggestions(array $ids, string $status): array
    {
        return $this->post('/api/osl/suggestions/bulk-review', [
            'ids' => array_values(array_map('absint', $ids)),
            'status' => $status,
        ]);
    }

    public function titleSuggestions(array $filters = []): array
    {
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== '' && $value !== null));

        return $this->get('/api/osl/titles/suggestions' . ($query ? '?' . $query : ''), true);
    }

    public function titleQualityReport(int $limit = 20): array
    {
        return $this->get('/api/osl/titles/quality-report?limit=' . max(5, min(50, $limit)), true);
    }

    public function startTitleProcessing(array $payload): array
    {
        return $this->post('/api/osl/titles/process', $payload);
    }

    public function reviewTitleSuggestion(int $suggestionId, string $status, string $finalTitle = ''): array
    {
        return $this->post('/api/osl/titles/suggestions/' . $suggestionId . '/review', [
            'status' => $status,
            'final_title' => $finalTitle,
            'reviewed_by' => get_current_user_id(),
        ]);
    }

    public function bulkReviewTitleSuggestions(array $ids, string $status): array
    {
        return $this->post('/api/osl/titles/suggestions/bulk-review', [
            'ids' => array_values(array_map('absint', $ids)),
            'status' => $status,
        ]);
    }

    public function bulkReviewAllTitleSuggestions(string $status, array $filters = []): array
    {
        return $this->post('/api/osl/titles/suggestions/bulk-review', [
            'all_matching' => true,
            'status' => $status,
            'filters' => $filters,
        ]);
    }

    public function deleteTitleSuggestions(array $filters = []): array
    {
        return $this->post('/api/osl/titles/suggestions/bulk-delete', [
            'filters' => $filters,
        ]);
    }

    public function markTitleApplied(int $suggestionId, string $previousTitle, string $appliedTitle, int $postId, string $batchToken = ''): array
    {
        return $this->post('/api/osl/titles/suggestions/' . $suggestionId . '/applied', [
            'previous_title' => $previousTitle,
            'applied_title' => $appliedTitle,
            'wordpress_post_id' => $postId,
            'batch_token' => $batchToken,
        ]);
    }

    public function rollbackTitleSuggestion(int $suggestionId): array
    {
        return $this->post('/api/osl/titles/suggestions/' . $suggestionId . '/rollback', []);
    }

    public function dictionaryEntries(array $filters = []): array
    {
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== '' && $value !== null));

        return $this->get('/api/osl/dictionary' . ($query ? '?' . $query : ''), true);
    }

    public function seedDictionaryDefaults(): array
    {
        return $this->post('/api/osl/dictionary/seed-defaults', []);
    }

    public function expandDictionaryFromSite(int $limit = 20, bool $useAiReview = false, array $contentIds = []): array
    {
        return $this->post('/api/osl/dictionary/expand-from-site', [
            'limit' => max(1, min(50, $limit)),
            'use_ai_review' => $useAiReview,
            'content_ids' => array_values(array_filter(array_map('absint', $contentIds))),
        ], $this->longRunningTimeout());
    }

    public function sitemapSources(): array
    {
        return $this->get('/api/osl/sitemaps', true);
    }

    public function addSitemapSource(string $name, string $url, string $kind = 'sitemap'): array
    {
        return $this->post('/api/osl/sitemaps', [
            'name' => sanitize_text_field($name),
            'sitemap_url' => esc_url_raw($url),
            'source_kind' => sanitize_key($kind ?: 'sitemap'),
        ]);
    }

    public function discoverSitemap(int $sourceId, int $limit = 200, int $childLimit = 10, bool $reset = false): array
    {
        return $this->post('/api/osl/sitemaps/' . absint($sourceId) . '/discover', [
            'limit' => max(1, min(500, $limit)),
            'child_limit' => max(1, min(25, $childLimit)),
            'reset' => $reset,
        ], $this->sitemapTimeout());
    }

    public function indexSitemapUnmatched(int $sourceId, int $limit = 3, bool $retryFailed = false): array
    {
        return $this->post('/api/osl/sitemaps/' . absint($sourceId) . '/index-unmatched', [
            'limit' => max(1, min(5, $limit)),
            'retry_failed' => $retryFailed,
        ], $this->sitemapTimeout());
    }

    public function sitemapDetails(int $sourceId, array $filters = []): array
    {
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== '' && $value !== null));

        return $this->get('/api/osl/sitemaps/' . absint($sourceId) . ($query ? '?' . $query : ''), true);
    }

    private function get(string $path, bool $signed): array
    {
        $baseUrl = rtrim((string) get_option('osl_laravel_base_url', ''), '/');

        if ($baseUrl === '') {
            return ['ok' => false, 'message' => 'Laravel API URL is not configured.'];
        }

        $args = [
            'timeout' => $this->timeout(),
            'headers' => $signed ? $this->signer->headers('') : [],
        ];

        $response = wp_remote_get($baseUrl . $path, $args);

        return $this->decodeResponse($response);
    }

    private function post(string $path, array $payload, ?int $timeout = null): array
    {
        $baseUrl = rtrim((string) get_option('osl_laravel_base_url', ''), '/');

        if ($baseUrl === '') {
            return ['ok' => false, 'message' => 'Laravel API URL is not configured.'];
        }

        $body = wp_json_encode($payload, JSON_UNESCAPED_UNICODE);
        $response = wp_remote_post($baseUrl . $path, [
            'timeout' => $timeout ?? $this->timeout(),
            'headers' => $this->signer->headers((string) $body),
            'body' => $body,
        ]);

        return $this->decodeResponse($response);
    }

    private function decodeResponse($response): array
    {
        if (is_wp_error($response)) {
            return ['ok' => false, 'message' => $this->friendlyWpErrorMessage($response)];
        }

        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);

        return is_array($decoded) ? $decoded : [
            'ok' => false,
            'message' => 'Invalid JSON response.',
            'status' => wp_remote_retrieve_response_code($response),
        ];
    }

    private function semanticSettings(): array
    {
        return [
            'semantic_engine_mode' => (string) get_option('osl_semantic_engine_mode', 'minimal'),
            'embedding_mode' => (string) get_option('osl_embedding_mode', 'lightweight'),
            'safe_mode_enabled' => (int) get_option('osl_safe_mode_enabled', 1),
            'batch_size' => max(1, min(100, (int) get_option('osl_batch_size', 10))),
            'ai_execution_enabled' => (int) get_option('osl_ai_execution_enabled', 0),
            'ai_simulation_mode' => (int) get_option('osl_ai_simulation_mode', 1),
            'nlp_stemming_enabled' => (int) get_option('osl_nlp_stemming_enabled', 1),
            'nlp_synonym_expansion_enabled' => (int) get_option('osl_nlp_synonym_expansion_enabled', 1),
            'nlp_aggressive_normalization_enabled' => (int) get_option('osl_nlp_aggressive_normalization_enabled', 1),
            'church_dictionary_boost_enabled' => (int) get_option('osl_church_dictionary_boost_enabled', 1),
            'ai_phrase_enhancement_enabled' => (int) get_option('osl_ai_phrase_enhancement_enabled', 0),
            'max_candidates' => max(1, min(12, (int) get_option('osl_max_candidates', 12))),
            'max_anchors' => max(1, min(3, (int) get_option('osl_max_anchors', 3))),
            'minimum_confidence' => $this->minimumConfidence(),
            'forbidden_phrases' => (string) get_option('osl_forbidden_phrases', ''),
            'forbidden_urls' => (string) get_option('osl_forbidden_urls', ''),
            'source_content_types' => (array) get_option('osl_link_source_post_types', ['post']),
            'target_content_types' => (array) get_option('osl_link_target_post_types', ['post']),
            'ai_provider' => (string) get_option('osl_ai_provider', 'openai_compatible'),
            'ai_api_key' => (string) get_option('osl_ai_api_key', ''),
            'ai_base_url' => (string) get_option('osl_ai_base_url', ''),
            'ai_model' => (string) get_option('osl_ai_model', ''),
            'ai_fallback_models' => (string) get_option('osl_ai_fallback_models', ''),
            'ai_temperature' => (float) get_option('osl_ai_temperature', 0.2),
            'ai_max_tokens' => (int) get_option('osl_ai_max_tokens', 1200),
            'ai_timeout' => (int) get_option('osl_ai_timeout', 20),
            'ai_retry_count' => (int) get_option('osl_ai_retry_count', 2),
            'daily_token_budget' => (int) get_option('osl_daily_token_budget', 0),
            'monthly_token_budget' => (int) get_option('osl_monthly_token_budget', 0),
            'enforce_token_budget' => (int) get_option('osl_enforce_token_budget', 0),
            'ai_requests_per_minute' => (int) get_option('osl_ai_requests_per_minute', 60),
        ];
    }

    public function titleSeoSettings(): array
    {
        return [
            'mode' => (string) get_option('osl_title_seo_mode', 'lightweight'),
            'style' => (string) get_option('osl_title_style', 'balanced'),
            'safe_mode_enabled' => (int) get_option('osl_safe_mode_enabled', 1),
            'batch_size' => max(1, min(100, (int) get_option('osl_batch_size', 10))),
            'min_length' => (int) get_option('osl_title_min_length', 28),
            'max_length' => (int) get_option('osl_title_max_length', 68),
            'seo_strictness' => (float) get_option('osl_title_seo_strictness', 0.70),
            'theological_strictness' => (float) get_option('osl_title_theological_strictness', 0.90),
            'readability_level' => (string) get_option('osl_title_readability_level', 'clear'),
            'auto_mode_enabled' => (int) get_option('osl_title_auto_mode_enabled', 0),
            'auto_allowed_categories' => (string) get_option('osl_title_auto_allowed_categories', ''),
            'auto_confidence_threshold' => (float) get_option('osl_title_auto_confidence_threshold', 0.92),
            'review_required' => (int) get_option('osl_title_review_required', 1),
            'strict_safety' => (int) get_option('osl_title_strict_safety', 1),
            'allow_lightweight_fallback' => (int) get_option('osl_title_allow_lightweight_fallback', 1),
            'max_suggestions_per_article' => (int) get_option('osl_title_max_suggestions_per_article', 6),
            'ai_provider' => (string) get_option('osl_ai_provider', 'openai_compatible'),
            'ai_api_key' => (string) get_option('osl_ai_api_key', ''),
            'ai_base_url' => (string) get_option('osl_ai_base_url', ''),
            'ai_model' => (string) get_option('osl_ai_model', ''),
            'ai_fallback_models' => (string) get_option('osl_ai_fallback_models', ''),
            'ai_temperature' => (float) get_option('osl_ai_temperature', 0.2),
            'ai_max_tokens' => (int) get_option('osl_ai_max_tokens', 1200),
            'ai_timeout' => (int) get_option('osl_ai_timeout', 20),
            'ai_retry_count' => (int) get_option('osl_ai_retry_count', 2),
            'ai_simulation_mode' => (int) get_option('osl_ai_simulation_mode', 1),
            'ai_execution_enabled' => (int) get_option('osl_ai_execution_enabled', 0),
            'daily_token_budget' => (int) get_option('osl_daily_token_budget', 0),
            'monthly_token_budget' => (int) get_option('osl_monthly_token_budget', 0),
            'enforce_token_budget' => (int) get_option('osl_enforce_token_budget', 0),
            'ai_requests_per_minute' => (int) get_option('osl_ai_requests_per_minute', 60),
        ];
    }

    private function minimumConfidence(): float
    {
        $confidence = (float) get_option('osl_minimum_confidence', 0.60);

        if ($confidence <= 0 || $confidence > 1) {
            return 0.45;
        }

        return $confidence;
    }

    private function timeout(): int
    {
        return max(20, min(30, (int) get_option('osl_api_timeout', 20)));
    }

    private function longRunningTimeout(): int
    {
        return max(45, min(90, (int) get_option('osl_dictionary_expand_timeout', 60)));
    }

    private function sitemapTimeout(): int
    {
        return max(30, min(60, (int) get_option('osl_sitemap_timeout', 45)));
    }

    private function friendlyWpErrorMessage(\WP_Error $error): string
    {
        $message = $error->get_error_message();

        if (str_contains($message, 'cURL error 28') || str_contains(strtolower($message), 'timed out')) {
            return 'انتهت مهلة الاتصال أثناء توليد القاموس. جرّب تقليل عدد المقالات إلى 10 أو 20، واترك مراجعة AI مغلقة، ثم أعد المحاولة. إن تكرر الخطأ فغالبًا خادم Laravel مشغول أو يحتاج تشغيل العملية من Cron/Queue.';
        }

        return $message;
    }
}
