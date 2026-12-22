<?php
/**
 * Updates from GitHub releases.
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

namespace ZWLanguageTool;

/**
 * Offers the latest GitHub release through core's Update URI support.
 */
final class Updater
{
    /** Written by the release workflow next to the zip. */
    private const MANIFEST_URL = 'https://github.com/oszuidwest/zw-languagetool/releases/latest/download/zw-languagetool.json';

    /**
     * Hooks the update check and the details popup.
     *
     * @param string $plugin_file The main plugin file.
     */
    public static function init(string $plugin_file): void
    {
        $plugin = plugin_basename($plugin_file);

        // Every plugin with a github.com Update URI shares this hook.
        add_filter(
            'update_plugins_github.com',
            static fn ($update, $data, $file) => $file === $plugin ? self::release() : $update,
            10,
            3
        );

        // Without this the details popup asks WordPress.org about the slug.
        add_filter(
            'plugins_api',
            static fn ($result, $action, $args) => 'zw-languagetool' === ($args->slug ?? '') && ($release = self::release()) ? (object) $release : $result,
            10,
            3
        );
    }

    /**
     * The latest release, unless this site is too old for it.
     *
     * @return array<string, mixed>|false
     */
    private static function release(): array|false
    {
        $release = json_decode(wp_remote_retrieve_body(wp_remote_get(self::MANIFEST_URL)), true);

        // Core checks these minimums on some upgrade paths only.
        return isset($release['version'], $release['requires'], $release['requires_php'])
            && is_wp_version_compatible($release['requires'])
            && is_php_version_compatible($release['requires_php']) ? $release : false;
    }
}
