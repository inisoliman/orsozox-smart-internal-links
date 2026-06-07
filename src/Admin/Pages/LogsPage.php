<?php

namespace Orsozox\SmartLinks\Admin\Pages;

use Orsozox\SmartLinks\Infrastructure\Api\LaravelApiClient;

class LogsPage
{
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        $logs = (new LaravelApiClient())->systemLogs([
            'level' => sanitize_text_field((string) ($_GET['level'] ?? '')),
            'channel' => sanitize_text_field((string) ($_GET['channel'] ?? '')),
            'search' => sanitize_text_field((string) ($_GET['s'] ?? '')),
            'page' => max(1, absint($_GET['paged'] ?? 1)),
            'per_page' => max(5, min(100, absint($_GET['per_page'] ?? 25))),
        ]);

        include OSL_PLUGIN_DIR . 'templates/logs.php';
    }
}
