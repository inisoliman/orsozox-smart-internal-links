<?php

namespace Orsozox\SmartLinks\Admin\Pages;

class SettingsPage
{
    public static function render(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        include OSL_PLUGIN_DIR . 'templates/settings.php';
    }
}

