<?php

namespace Orsozox\SmartLinks;

class Autoloader
{
    public static function register(): void
    {
        spl_autoload_register(static function (string $class): void {
            $prefix = 'Orsozox\\SmartLinks\\';

            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }

            $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
            $file = OSL_PLUGIN_DIR . 'src' . DIRECTORY_SEPARATOR . $relative . '.php';

            if (is_readable($file)) {
                require_once $file;
            }
        });
    }
}

