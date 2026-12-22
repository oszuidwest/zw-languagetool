<?php
/**
 * Plugin Name:       ZuidWest LanguageTool
 * Plugin URI:        https://github.com/oszuidwest/zw-languagetool
 * Description:       Checks spelling and grammar with LanguageTool in the block editor.
 * Version:           0.0.2
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            Streekomroep ZuidWest
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       zw-languagetool
 * Domain Path:       /languages
 * Update URI:        https://github.com/oszuidwest/zw-languagetool
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

require_once __DIR__ . '/src/Plugin.php';
require_once __DIR__ . '/src/Updater.php';

\ZWLanguageTool\Updater::init(__FILE__);

add_action('enqueue_block_editor_assets', [\ZWLanguageTool\Plugin::class, 'enqueueEditor']);
add_action('enqueue_block_assets', [\ZWLanguageTool\Plugin::class, 'enqueueStyle']);
add_action('admin_init', [\ZWLanguageTool\Plugin::class, 'registerSettings']);
add_action('wp_abilities_api_init', [\ZWLanguageTool\Plugin::class, 'registerAbility']);
