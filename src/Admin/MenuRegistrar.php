<?php

namespace Orsozox\SmartLinks\Admin;

use Orsozox\SmartLinks\Admin\Pages\ConnectionPage;
use Orsozox\SmartLinks\Admin\Pages\DashboardPage;
use Orsozox\SmartLinks\Admin\Pages\DictionaryPage;
use Orsozox\SmartLinks\Admin\Pages\DiscoveryPage;
use Orsozox\SmartLinks\Admin\Pages\LogsPage;
use Orsozox\SmartLinks\Admin\Pages\QueuePage;
use Orsozox\SmartLinks\Admin\Pages\ReviewPage;
use Orsozox\SmartLinks\Admin\Pages\SemanticSettingsPage;
use Orsozox\SmartLinks\Admin\Pages\SettingsPage;
use Orsozox\SmartLinks\Admin\Pages\TitleOptimizationPage;
use Orsozox\SmartLinks\Infrastructure\WordPress\PostBatchReader;

class MenuRegistrar
{
    public static function register(): void
    {
        add_menu_page(
            'Orsozox Smart Links',
            'Orsozox Links',
            'manage_options',
            'orsozox-smart-links',
            [DashboardPage::class, 'render'],
            'dashicons-admin-links'
        );

        add_submenu_page(
            'orsozox-smart-links',
            'AI Control Center',
            'AI Control Center',
            'manage_options',
            'orsozox-smart-links',
            [DashboardPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'API Settings',
            'API Settings',
            'manage_options',
            'orsozox-smart-links-settings',
            [SettingsPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'Semantic Engine',
            'Semantic Engine',
            'manage_options',
            'orsozox-smart-links-semantic',
            [SemanticSettingsPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'Church Dictionary',
            'Church Dictionary',
            'manage_options',
            'orsozox-smart-links-dictionary',
            [DictionaryPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'Discovery & Sitemaps',
            'Discovery & Sitemaps',
            'manage_options',
            'orsozox-smart-links-discovery',
            [DiscoveryPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'Review Suggestions',
            'Review Suggestions',
            'manage_options',
            'orsozox-smart-links-review',
            [ReviewPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'SEO Titles',
            'SEO Titles',
            'manage_options',
            'orsozox-smart-links-titles',
            [TitleOptimizationPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'Connection Test',
            'Connection Test',
            'manage_options',
            'orsozox-smart-links-connection',
            [ConnectionPage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'Queue Status',
            'Queue Status',
            'manage_options',
            'orsozox-smart-links-queue',
            [QueuePage::class, 'render']
        );

        add_submenu_page(
            'orsozox-smart-links',
            'Logs',
            'Logs',
            'manage_options',
            'orsozox-smart-links-logs',
            [LogsPage::class, 'render']
        );
    }

    public static function registerSettings(): void
    {
        register_setting('osl_api_settings', 'osl_laravel_base_url', ['sanitize_callback' => 'esc_url_raw']);
        register_setting('osl_api_settings', 'osl_site_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('osl_api_settings', 'osl_shared_secret', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('osl_api_settings', 'osl_api_timeout', ['sanitize_callback' => [self::class, 'sanitizeApiTimeout']]);
        register_setting('osl_api_settings', 'osl_batch_size', ['sanitize_callback' => [self::class, 'sanitizeBatchSize']]);
        register_setting('osl_api_settings', 'osl_safe_mode_enabled', ['sanitize_callback' => 'absint']);

        register_setting('osl_semantic_settings', 'osl_semantic_engine_mode', ['sanitize_callback' => [self::class, 'sanitizeEngineMode']]);
        register_setting('osl_semantic_settings', 'osl_embedding_mode', ['sanitize_callback' => [self::class, 'sanitizeEmbeddingMode']]);
        register_setting('osl_semantic_settings', 'osl_ai_execution_enabled', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_ai_simulation_mode', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_nlp_stemming_enabled', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_nlp_synonym_expansion_enabled', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_nlp_aggressive_normalization_enabled', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_church_dictionary_boost_enabled', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_ai_phrase_enhancement_enabled', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_max_candidates', ['sanitize_callback' => [self::class, 'sanitizeMaxCandidates']]);
        register_setting('osl_semantic_settings', 'osl_max_anchors', ['sanitize_callback' => [self::class, 'sanitizeMaxAnchors']]);
        register_setting('osl_semantic_settings', 'osl_minimum_confidence', ['sanitize_callback' => [self::class, 'sanitizeConfidence']]);
        register_setting('osl_semantic_settings', 'osl_forbidden_phrases', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('osl_semantic_settings', 'osl_forbidden_urls', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('osl_semantic_settings', 'osl_indexing_scope', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('osl_semantic_settings', 'osl_dry_run_mode', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_ai_provider', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('osl_semantic_settings', 'osl_ai_api_key', ['sanitize_callback' => [self::class, 'sanitizeSecret']]);
        register_setting('osl_semantic_settings', 'osl_ai_base_url', ['sanitize_callback' => 'esc_url_raw']);
        register_setting('osl_semantic_settings', 'osl_ai_model', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('osl_semantic_settings', 'osl_ai_fallback_models', ['sanitize_callback' => [self::class, 'sanitizeModelList']]);
        register_setting('osl_semantic_settings', 'osl_ai_temperature', ['sanitize_callback' => [self::class, 'sanitizeFloat']]);
        register_setting('osl_semantic_settings', 'osl_ai_max_tokens', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_ai_timeout', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_ai_retry_count', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_daily_token_budget', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_monthly_token_budget', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_enforce_token_budget', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_ai_requests_per_minute', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_max_links_per_article', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_max_repeated_links', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_ignore_headings', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_no_self_linking', ['sanitize_callback' => 'absint']);
        register_setting('osl_semantic_settings', 'osl_no_duplicate_linking', ['sanitize_callback' => 'absint']);

        register_setting('osl_scope_settings', 'osl_index_post_types', ['sanitize_callback' => [self::class, 'sanitizePostTypes']]);
        register_setting('osl_scope_settings', 'osl_link_source_post_types', ['sanitize_callback' => [self::class, 'sanitizePostTypes']]);
        register_setting('osl_scope_settings', 'osl_link_target_post_types', ['sanitize_callback' => [self::class, 'sanitizePostTypes']]);

        register_setting('osl_title_settings', 'osl_title_seo_mode', ['sanitize_callback' => [self::class, 'sanitizeTitleMode']]);
        register_setting('osl_title_settings', 'osl_title_style', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('osl_title_settings', 'osl_title_min_length', ['sanitize_callback' => 'absint']);
        register_setting('osl_title_settings', 'osl_title_max_length', ['sanitize_callback' => 'absint']);
        register_setting('osl_title_settings', 'osl_title_seo_strictness', ['sanitize_callback' => [self::class, 'sanitizeFloat']]);
        register_setting('osl_title_settings', 'osl_title_theological_strictness', ['sanitize_callback' => [self::class, 'sanitizeFloat']]);
        register_setting('osl_title_settings', 'osl_title_readability_level', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('osl_title_settings', 'osl_title_auto_mode_enabled', ['sanitize_callback' => 'absint']);
        register_setting('osl_title_settings', 'osl_title_auto_allowed_categories', ['sanitize_callback' => 'sanitize_textarea_field']);
        register_setting('osl_title_settings', 'osl_title_auto_confidence_threshold', ['sanitize_callback' => [self::class, 'sanitizeFloat']]);
        register_setting('osl_title_settings', 'osl_title_review_required', ['sanitize_callback' => 'absint']);
        register_setting('osl_title_settings', 'osl_title_strict_safety', ['sanitize_callback' => 'absint']);
        register_setting('osl_title_settings', 'osl_title_allow_lightweight_fallback', ['sanitize_callback' => 'absint']);
        register_setting('osl_title_settings', 'osl_title_max_suggestions_per_article', ['sanitize_callback' => 'absint']);
    }

    public static function sanitizeEngineMode($value): string
    {
        $value = (string) $value;

        return in_array($value, ['minimal', 'ai_assisted', 'giant'], true) ? $value : 'minimal';
    }

    public static function sanitizeEmbeddingMode($value): string
    {
        $value = (string) $value;

        return in_array($value, ['lightweight', 'advanced', 'multilingual', 'arabic_focused'], true) ? $value : 'lightweight';
    }

    public static function sanitizeTitleMode($value): string
    {
        $value = (string) $value;

        return in_array($value, ['lightweight', 'giant'], true) ? $value : 'lightweight';
    }

    public static function sanitizePostTypes($value): array
    {
        $values = is_array($value) ? $value : [$value];
        $allowed = PostBatchReader::availablePostTypeNames();
        $types = array_values(array_intersect($allowed, array_map('sanitize_key', $values)));

        return $types === [] ? ['post'] : $types;
    }

    public static function sanitizeFloat($value): float
    {
        return (float) $value;
    }

    public static function sanitizeMaxCandidates($value): int
    {
        return max(1, min(12, absint($value)));
    }

    public static function sanitizeMaxAnchors($value): int
    {
        return max(1, min(3, absint($value)));
    }

    public static function sanitizeConfidence($value): float
    {
        $confidence = (float) $value;

        if ($confidence <= 0 || $confidence > 1) {
            return 0.60;
        }

        return max(0.45, $confidence);
    }

    public static function sanitizeApiTimeout($value): int
    {
        return max(20, min(30, absint($value)));
    }

    public static function sanitizeBatchSize($value): int
    {
        return max(1, min(100, absint($value)));
    }

    public static function sanitizeSecret($value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return (string) get_option('osl_ai_api_key', '');
        }

        return sanitize_text_field($value);
    }

    public static function sanitizeModelList($value): string
    {
        $models = preg_split('/[\r\n,]+/', (string) $value) ?: [];
        $models = array_values(array_unique(array_filter(array_map(static function ($model): string {
            return sanitize_text_field(trim((string) $model));
        }, $models))));

        return implode("\n", $models);
    }
}
