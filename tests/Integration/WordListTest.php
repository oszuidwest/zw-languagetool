<?php
/**
 * The shared word list: cleaning it up and adding words through the ability.
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

namespace ZWLanguageTool\Tests\Integration;

use ZWLanguageTool\Plugin;

final class WordListTest extends \WP_UnitTestCase
{
    public function test_sanitize_keeps_each_word_once_sorted_one_per_line(): void
    {
        $this->assertSame(
            "Oudenbosch\nThomashuis\nthomashuis\nzuidwest",
            Plugin::sanitizeWords("Thomashuis\n  zuidwest Oudenbosch\n\nThomashuis\nthomashuis\n<b></b>")
        );
        $this->assertSame('', Plugin::sanitizeWords(['not', 'a', 'string']));
    }

    public function test_editors_add_words_and_authors_cannot(): void
    {
        $ability = wp_get_ability(Plugin::ABILITY);
        $this->assertNotNull($ability);
        update_option(Plugin::WORDS, 'Oudenbosch');

        wp_set_current_user(self::factory()->user->create(['role' => 'author']));
        $this->assertWPError($ability->execute(['word' => 'Thomashuis']));
        $this->assertSame('Oudenbosch', get_option(Plugin::WORDS));

        wp_set_current_user(self::factory()->user->create(['role' => 'editor']));
        $this->assertTrue($ability->execute(['word' => 'Thomashuis']));
        $this->assertTrue($ability->execute(['word' => 'Thomashuis']), 'A word already on the list is a success.');
        $this->assertSame("Oudenbosch\nThomashuis", get_option(Plugin::WORDS));

        foreach (['twee woorden', '<b>nieuw</b>', ''] as $word) {
            $this->assertWPError($ability->execute(['word' => $word]), $word);
        }
        $this->assertSame("Oudenbosch\nThomashuis", get_option(Plugin::WORDS));
    }
}
