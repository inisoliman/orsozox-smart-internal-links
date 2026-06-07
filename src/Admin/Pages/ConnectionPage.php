<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;
use Orsozox\SmartLinks\Infrastructure\WordPress\WordPressAiCompatibility;
use Orsozox\SmartLinks\Support\Logger;

class ConnectionPage
{
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $result = null;

        if (isset($_POST['osl_test_connection']) && check_admin_referer('osl_test_connection')) {
            $result = (new LaravelApiClient())->ping();
            Logger::write('Connection ping test executed.', ['ok' => (bool) ($result['ok'] ?? false)]);
        }

        if (isset($_POST['osl_test_health']) && check_admin_referer('osl_test_health')) {
            $result = (new LaravelApiClient())->health();
            Logger::write('Public health test executed.', ['ok' => (bool) ($result['ok'] ?? false)]);
        }

        if (isset($_POST['osl_test_deep_health']) && check_admin_referer('osl_test_deep_health')) {
            $result = (new LaravelApiClient())->deepHealth();
            Logger::write('Deep health test executed.', ['ok' => (bool) ($result['ok'] ?? false)]);
        }

        if (isset($_POST['osl_sync_settings']) && check_admin_referer('osl_sync_settings')) {
            $result = (new LaravelApiClient())->syncSettings();
            Logger::write('Settings sync executed.', ['ok' => (bool) ($result['ok'] ?? false)]);
        }

        $wpAiStatus = WordPressAiCompatibility::platformStatus();

        include OSL_PLUGIN_DIR . 'templates/connection.php';
    }
}
