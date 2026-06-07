<?php
/**
 * Plugin Name: Orsozox Smart Internal Links
 * Description: Lightweight foundation for Arabic AI-powered internal linking workflows.
 * Version: 0.3.0
 * Author: Orsozox
 * Text Domain: orsozox-smart-internal-links
 * Requires PHP: 8.1
 */

if (! defined('ABSPATH')) {
    exit;
}

define('OSL_PLUGIN_FILE', __FILE__);
define('OSL_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('OSL_PLUGIN_URL', plugin_dir_url(__FILE__));
define('OSL_PLUGIN_VERSION', '0.3.0');

require_once OSL_PLUGIN_DIR . 'src/Autoloader.php';

\Orsozox\SmartLinks\Autoloader::register();
\Orsozox\SmartLinks\Plugin::boot();
