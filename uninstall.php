<?php
/**
 * Remove plugin-owned data on uninstall.
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

delete_option('ltc_post_types');
delete_option('ltc_pinned');
delete_option('ltc_words');
