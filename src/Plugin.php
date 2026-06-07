<?php

namespace Orsozox\SmartLinks;

use Orsozox\SmartLinks\Admin\MenuRegistrar;
use Orsozox\SmartLinks\Admin\Pages\DictionaryPage;
use Orsozox\SmartLinks\Admin\Pages\DiscoveryPage;
use Orsozox\SmartLinks\Admin\Pages\QueuePage;
use Orsozox\SmartLinks\Admin\Pages\TitleOptimizationPage;
use Orsozox\SmartLinks\Infrastructure\WordPress\TitleAutoApplier;
use Orsozox\SmartLinks\Infrastructure\WordPress\WordPressAiCompatibility;

class Plugin
{
    public static function boot(): void
    {
        add_action('admin_menu', [MenuRegistrar::class, 'register']);
        add_action('admin_init', [MenuRegistrar::class, 'registerSettings']);
        add_action('admin_init', [self::class, 'normalizeSemanticDefaults']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAdminAssets']);
        add_filter('cron_schedules', [self::class, 'cronSchedules']);
        add_action('init', [self::class, 'scheduleTitleAutoMode']);
        add_action('init', [self::class, 'scheduleBackgroundFullScan']);
        add_action('init', [DiscoveryPage::class, 'scheduleBackgroundSitemapDiscovery']);
        add_action('init', [DiscoveryPage::class, 'scheduleBackgroundSitemapIndexing']);
        add_action('init', [TitleOptimizationPage::class, 'scheduleBackgroundTitleProcessing']);
        add_action('init', [DictionaryPage::class, 'scheduleBackgroundDictionaryExpansion']);
        add_action('osl_title_auto_apply_event', [TitleAutoApplier::class, 'run']);
        add_action('osl_background_full_scan_event', [QueuePage::class, 'runBackgroundFullScan']);
        add_action('osl_background_sitemap_discovery_event', [DiscoveryPage::class, 'runBackgroundSitemapDiscovery']);
        add_action('osl_background_sitemap_index_event', [DiscoveryPage::class, 'runBackgroundSitemapIndexing']);
        add_action('osl_background_title_process_event', [TitleOptimizationPage::class, 'runBackgroundTitleProcessing']);
        add_action('osl_background_dictionary_expand_event', [DictionaryPage::class, 'runBackgroundDictionaryExpansion']);
        add_action('wp_ajax_osl_full_scan_step', [QueuePage::class, 'ajaxFullScanStep']);
        add_action('wp_ajax_osl_background_scan_status', [QueuePage::class, 'ajaxBackgroundScanStatus']);
        WordPressAiCompatibility::register();
    }

    public static function enqueueAdminAssets(string $hook): void
    {
        if (! str_contains($hook, 'orsozox-smart-links')) {
            return;
        }

        wp_enqueue_style(
            'orsozox-smart-links-admin',
            OSL_PLUGIN_URL . 'assets/admin.css',
            [],
            OSL_PLUGIN_VERSION
        );

        wp_enqueue_script(
            'orsozox-smart-links-admin',
            OSL_PLUGIN_URL . 'assets/admin.js',
            [],
            OSL_PLUGIN_VERSION,
            true
        );

        wp_localize_script('orsozox-smart-links-admin', 'OSL_ADMIN', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('osl_admin_ajax'),
        ]);
    }

    public static function scheduleTitleAutoMode(): void
    {
        if ((int) get_option('osl_title_auto_mode_enabled', 0) !== 1 || (int) get_option('osl_title_review_required', 1) === 1) {
            return;
        }

        if (! wp_next_scheduled('osl_title_auto_apply_event')) {
            wp_schedule_event(time() + 300, 'hourly', 'osl_title_auto_apply_event');
        }
    }

    public static function cronSchedules(array $schedules): array
    {
        if (! isset($schedules['osl_five_minutes'])) {
            $schedules['osl_five_minutes'] = [
                'interval' => 300,
                'display' => 'Orsozox every five minutes',
            ];
        }

        return $schedules;
    }

    public static function scheduleBackgroundFullScan(): void
    {
        $state = get_option('osl_background_scan_state', []);

        if (! is_array($state) || ($state['status'] ?? '') !== 'running') {
            return;
        }

        if (! wp_next_scheduled('osl_background_full_scan_event')) {
            wp_schedule_event(time() + 60, 'osl_five_minutes', 'osl_background_full_scan_event');
        }
    }

    public static function normalizeSemanticDefaults(): void
    {
        if ((int) get_option('osl_api_timeout', 20) < 20) {
            update_option('osl_api_timeout', 20);
        }

        if (! in_array((string) get_option('osl_semantic_engine_mode', 'minimal'), ['minimal', 'ai_assisted', 'giant'], true)) {
            update_option('osl_semantic_engine_mode', 'minimal');
        }

        if (! in_array((string) get_option('osl_embedding_mode', 'lightweight'), ['lightweight', 'advanced', 'multilingual', 'arabic_focused'], true)) {
            update_option('osl_embedding_mode', 'lightweight');
        }

        foreach (['osl_ai_execution_enabled' => 0, 'osl_ai_simulation_mode' => 1, 'osl_enforce_token_budget' => 0] as $option => $default) {
            $value = get_option($option, $default);

            if (! in_array((int) $value, [0, 1], true)) {
                update_option($option, $default);
            }
        }

        if ((int) get_option('osl_ai_phrase_enhancement_enabled', 0) !== 0) {
            update_option('osl_ai_phrase_enhancement_enabled', 0);
        }

        if ((int) get_option('osl_max_candidates', 12) <= 0 || (int) get_option('osl_max_candidates', 12) > 12) {
            update_option('osl_max_candidates', 12);
        }

        if ((int) get_option('osl_max_anchors', 3) <= 0 || (int) get_option('osl_max_anchors', 3) > 3) {
            update_option('osl_max_anchors', 3);
        }

        $confidence = (float) get_option('osl_minimum_confidence', 0.60);

        if ($confidence < 0.45 || $confidence > 1) {
            update_option('osl_minimum_confidence', 0.60);
        }

        foreach (['osl_index_post_types', 'osl_link_source_post_types', 'osl_link_target_post_types'] as $option) {
            $value = get_option($option, ['post']);

            if (! is_array($value) || $value === []) {
                update_option($option, ['post']);
            }
        }
    }
}
