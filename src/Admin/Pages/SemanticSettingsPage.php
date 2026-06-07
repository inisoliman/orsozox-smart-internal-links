<?php

namespace Orsozox\SmartLinks\Admin\Pages;

class SemanticSettingsPage
{
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        include OSL_PLUGIN_DIR . 'templates/semantic-settings.php';
    }
}
