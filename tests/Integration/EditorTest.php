<?php
/**
 * The sidebar loads only in the block editor of the chosen post types.
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

namespace ZWLanguageTool\Tests\Integration;

use ZWLanguageTool\Plugin;

final class EditorTest extends \WP_UnitTestCase
{
    public function set_up(): void
    {
        parent::set_up();
        // Screens and the Settings API live in wp-admin.
        require_once ABSPATH . 'wp-admin/includes/admin.php';
    }

    public function tear_down(): void
    {
        wp_dequeue_script('zw-languagetool-editor');
        set_current_screen('front');
        parent::tear_down();
    }

    public function test_all_block_editor_types_until_a_choice_is_saved(): void
    {
        $this->assertContains('post', Plugin::postTypes());
        $this->assertContains('page', Plugin::postTypes());
        $this->assertNotContains('attachment', Plugin::postTypes(), 'Attachments have no editor.');
    }

    public function test_only_the_chosen_types_get_the_sidebar(): void
    {
        update_option(Plugin::POST_TYPES, ['post']);

        set_current_screen('page');
        Plugin::enqueueEditor();
        $this->assertFalse(wp_script_is('zw-languagetool-editor'));

        set_current_screen('post');
        Plugin::enqueueEditor();
        $this->assertTrue(wp_script_is('zw-languagetool-editor'));
    }

    public function test_saving_keeps_only_types_that_can_have_the_sidebar(): void
    {
        Plugin::registerSettings();
        update_option(Plugin::POST_TYPES, ['post', 'attachment', 'nonsense']);
        $this->assertSame(['post'], get_option(Plugin::POST_TYPES));
    }
}
