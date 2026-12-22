<?php
/**
 * The updater offers the latest GitHub release, and only one this site can run.
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

namespace ZWLanguageTool\Tests\Integration;

final class UpdaterTest extends \WP_UnitTestCase
{
    private const FILE = 'zw-languagetool/zw-languagetool.php';

    private const RELEASE = ['slug' => 'zw-languagetool', 'version' => '9.0.0', 'requires' => '7.2', 'requires_php' => '8.4'];

    public function test_offers_the_latest_release_to_this_plugin_only(): void
    {
        $this->serve(self::RELEASE);

        $this->assertSame(self::RELEASE, apply_filters('update_plugins_github.com', false, [], self::FILE));
        $this->assertSame('theirs', apply_filters('update_plugins_github.com', 'theirs', [], 'other/other.php'));
        $this->assertEquals((object) self::RELEASE, apply_filters('plugins_api', false, 'plugin_information', (object) ['slug' => 'zw-languagetool']));
        $this->assertFalse(apply_filters('plugins_api', false, 'plugin_information', (object) ['slug' => 'other']));
    }

    public function test_withholds_a_release_this_site_cannot_run(): void
    {
        $releases = [
            'newer WordPress'      => ['requires' => '99.0'] + self::RELEASE,
            'newer PHP'            => ['requires_php' => '99.0'] + self::RELEASE,
            'no version'           => array_diff_key(self::RELEASE, ['version' => 0]),
            'no WordPress minimum' => array_diff_key(self::RELEASE, ['requires' => 0]),
            'no manifest'          => null,
        ];
        foreach ($releases as $case => $release) {
            $this->serve($release);
            $this->assertFalse(apply_filters('update_plugins_github.com', false, [], self::FILE), $case);
        }
    }

    /**
     * Answers the manifest request with this release, or a 404 for null.
     *
     * @param array<string, string>|null $release
     */
    private function serve(?array $release): void
    {
        remove_all_filters('pre_http_request');
        add_filter('pre_http_request', static fn ($pre, $args, $url) => str_ends_with($url, '/zw-languagetool.json')
            ? ['body' => null === $release ? 'Not Found' : wp_json_encode($release), 'response' => ['code' => null === $release ? 404 : 200, 'message' => ''], 'headers' => [], 'cookies' => []]
            : $pre, 10, 3);
    }
}
