<?php
/**
 * PHPUnit bootstrap: WordPress test library with the plugin loaded as an mu-plugin.
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/vendor/autoload.php';

// Prefer wp-env's matching test library and fall back to wp-phpunit.
$zw_languagetool_tests_dir = getenv('WP_TESTS_DIR') ?: getenv('WP_PHPUNIT__DIR');
define('WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-config.php');

require_once $zw_languagetool_tests_dir . '/includes/functions.php';

tests_add_filter('muplugins_loaded', static function (): void {
    require dirname(__DIR__) . '/zw-languagetool.php';
});

// The test library unhooks core's ability categories; the ability needs the content one.
tests_add_filter('wp_abilities_api_categories_init', 'wp_register_core_ability_categories', 2);

require $zw_languagetool_tests_dir . '/includes/bootstrap.php';
