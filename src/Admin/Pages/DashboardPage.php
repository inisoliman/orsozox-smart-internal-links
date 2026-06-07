<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;

class DashboardPage
{
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $client = new LaravelApiClient();
        $overview = $client->dashboardOverview();
        $analytics = $client->dashboardAnalytics();
        $graph = $client->semanticGraph([
            'min_confidence' => sanitize_text_field((string) ($_GET['min_confidence'] ?? '0.45')),
            'per_page' => 80,
        ]);

        include OSL_PLUGIN_DIR . 'templates/dashboard.php';
    }
}
