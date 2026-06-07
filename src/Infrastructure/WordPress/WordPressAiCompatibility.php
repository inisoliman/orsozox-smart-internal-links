<?php

namespace Orsozox\SmartLinks\Infrastructure\WordPress;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;

class WordPressAiCompatibility
{
    private const CATEGORY = 'orsozox-smart-links';

    public static function register(): void
    {
        add_action('wp_abilities_api_categories_init', [self::class, 'registerAbilityCategory']);
        add_action('wp_abilities_api_init', [self::class, 'registerAbilities']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueueAbilitiesModule']);
    }

    public static function enqueueAbilitiesModule(string $hook): void
    {
        if (! str_contains($hook, 'orsozox-smart-links') || ! function_exists('wp_enqueue_script_module')) {
            return;
        }

        wp_enqueue_script_module('@wordpress/core-abilities');
    }

    public static function registerAbilityCategory(): void
    {
        if (! function_exists('wp_register_ability_category')) {
            return;
        }

        if (function_exists('wp_has_ability_category') && wp_has_ability_category(self::CATEGORY)) {
            return;
        }

        wp_register_ability_category(self::CATEGORY, [
            'label' => __('Orsozox Smart Links', 'orsozox-smart-internal-links'),
            'description' => __('Safe AI and background-processing abilities for Orsozox Smart Internal Links.', 'orsozox-smart-internal-links'),
        ]);
    }

    public static function registerAbilities(): void
    {
        if (! function_exists('wp_register_ability')) {
            return;
        }

        self::registerAbility('get-runtime-status', [
            'label' => __('Get Orsozox runtime status', 'orsozox-smart-internal-links'),
            'description' => __('Returns WordPress AI compatibility, Laravel API configuration state, and queue health without changing content.', 'orsozox-smart-internal-links'),
            'output_schema' => self::objectSchema(),
            'execute_callback' => [self::class, 'runtimeStatus'],
        ]);

        self::registerAbility('get-background-workflows', [
            'label' => __('Get Orsozox background workflows', 'orsozox-smart-internal-links'),
            'description' => __('Returns saved background workflow states for full scan, sitemap discovery/indexing, SEO titles, and church dictionary.', 'orsozox-smart-internal-links'),
            'output_schema' => self::objectSchema(),
            'execute_callback' => [self::class, 'backgroundWorkflowStatus'],
        ]);

        self::registerAbility('list-sitemap-sources', [
            'label' => __('List Orsozox sitemap sources', 'orsozox-smart-internal-links'),
            'description' => __('Lists sitemap sources and discovery counters through the signed Laravel API.', 'orsozox-smart-internal-links'),
            'output_schema' => self::objectSchema(),
            'execute_callback' => [self::class, 'sitemapSources'],
        ]);
    }

    public static function runtimeStatus(): array
    {
        $client = new LaravelApiClient();
        $queue = $client->queueDashboard();

        return [
            'ok' => true,
            'plugin' => [
                'version' => defined('OSL_PLUGIN_VERSION') ? OSL_PLUGIN_VERSION : '',
                'laravel_api_configured' => rtrim((string) get_option('osl_laravel_base_url', ''), '/') !== '',
                'site_id_configured' => (string) get_option('osl_site_id', '') !== '',
                'safe_mode_enabled' => (int) get_option('osl_safe_mode_enabled', 1) === 1,
            ],
            'wordpress' => self::platformStatus(),
            'ai_settings' => [
                'provider' => (string) get_option('osl_ai_provider', 'openai_compatible'),
                'execution_enabled' => (int) get_option('osl_ai_execution_enabled', 0) === 1,
                'simulation_mode' => (int) get_option('osl_ai_simulation_mode', 1) === 1,
                'daily_token_budget' => (int) get_option('osl_daily_token_budget', 0),
                'monthly_token_budget' => (int) get_option('osl_monthly_token_budget', 0),
                'ai_requests_per_minute' => (int) get_option('osl_ai_requests_per_minute', 60),
            ],
            'queue' => [
                'ok' => (bool) ($queue['ok'] ?? false),
                'pending_jobs' => (int) ($queue['queue']['pending_jobs'] ?? 0),
                'failed_jobs' => (int) ($queue['queue']['failed_jobs'] ?? 0),
                'message' => (string) ($queue['message'] ?? ''),
            ],
        ];
    }

    public static function backgroundWorkflowStatus(): array
    {
        return [
            'ok' => true,
            'workflows' => [
                'full_scan' => self::optionArray('osl_background_scan_state'),
                'sitemap_discovery' => self::optionArray('osl_background_sitemap_state'),
                'sitemap_indexing' => self::optionArray('osl_background_sitemap_index_state'),
                'seo_titles' => self::optionArray('osl_background_title_state'),
                'church_dictionary' => self::optionArray('osl_background_dictionary_state'),
            ],
        ];
    }

    public static function sitemapSources(): array
    {
        return (new LaravelApiClient())->sitemapSources();
    }

    public static function platformStatus(): array
    {
        return [
            'version' => get_bloginfo('version'),
            'abilities_api_available' => function_exists('wp_register_ability'),
            'client_side_abilities_available' => function_exists('wp_enqueue_script_module'),
            'ai_client_available' => self::hasAnyFunction([
                'wp_ai_client',
                'wp_get_ai_client',
                'wp_generate_text',
                'wp_ai_generate_text',
            ]),
            'connectors_api_available' => self::hasAnyFunction([
                'wp_register_connector',
                'wp_get_connector',
                'wp_get_connectors',
            ]),
            'core_abilities_module_enqueued' => function_exists('wp_enqueue_script_module'),
        ];
    }

    private static function registerAbility(string $slug, array $args): void
    {
        $name = self::CATEGORY . '/' . $slug;

        if (function_exists('wp_has_ability') && wp_has_ability($name)) {
            return;
        }

        wp_register_ability($name, array_merge([
            'category' => self::CATEGORY,
            'input_schema' => [
                'type' => 'object',
                'additionalProperties' => false,
            ],
            'permission_callback' => static fn (): bool => current_user_can('manage_options'),
            'meta' => [
                'show_in_rest' => true,
                'annotations' => [
                    'readOnlyHint' => true,
                    'destructiveHint' => false,
                ],
            ],
        ], $args));
    }

    private static function objectSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => true,
        ];
    }

    private static function optionArray(string $option): array
    {
        $value = get_option($option, []);

        return is_array($value) ? $value : [];
    }

    /**
     * @param array<int, string> $functions
     */
    private static function hasAnyFunction(array $functions): bool
    {
        foreach ($functions as $function) {
            if (function_exists($function)) {
                return true;
            }
        }

        return false;
    }
}
