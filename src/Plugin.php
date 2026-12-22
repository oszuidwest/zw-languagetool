<?php
/**
 * The LanguageTool sidebar, its settings and the word list ability.
 *
 * @package ZW_LanguageTool
 */

declare(strict_types=1);

namespace ZWLanguageTool;

/**
 * Hooks for the block editor, Settings > Writing and the Abilities API.
 */
final class Plugin
{
    /** Post types the sidebar shows on. Unset means every type that can open in the block editor. */
    public const POST_TYPES = 'ltc_post_types';

    /** Whether editors always get the icon in the editor toolbar. */
    public const PINNED = 'ltc_pinned';

    /** Words LanguageTool never reports as a spelling mistake, one per line. */
    public const WORDS = 'ltc_words';

    /** Who may add words from the sidebar: editors and administrators. */
    public const ADD_WORDS = 'edit_others_posts';

    public const ABILITY = 'zw-languagetool/add-word';

    /**
     * Public post types that can open in the block editor, as name => label.
     * Not use_block_editor_for_post_type(): the Classic Editor plugin forces that to false
     * while another plugin picks the block editor per post.
     *
     * @return array<string, string>
     */
    public static function blockEditorPostTypes(): array
    {
        $types = [];
        foreach (get_post_types(['public' => true, 'show_in_rest' => true], 'objects') as $type) {
            if (post_type_supports($type->name, 'editor')) {
                $types[$type->name] = $type->labels->name;
            }
        }
        return $types;
    }

    /**
     * The chosen post types; while nothing is saved, every type from blockEditorPostTypes().
     *
     * @return list<string>
     */
    public static function postTypes(): array
    {
        $saved = get_option(self::POST_TYPES);
        return is_array($saved) ? array_values($saved) : array_keys(self::blockEditorPostTypes());
    }

    /**
     * The words of a word list.
     *
     * @param mixed $text One word per line, or any whitespace between words.
     * @return list<string>
     */
    public static function words($text): array
    {
        return preg_split('/\s+/u', is_string($text) ? $text : '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * A clean word list: each word once, sorted, one per line.
     *
     * @param mixed $value The textarea or the stored list with a word added.
     */
    public static function sanitizeWords($value): string
    {
        $words = array_unique(self::words(is_string($value) ? sanitize_textarea_field($value) : ''));
        sort($words, SORT_NATURAL | SORT_FLAG_CASE);
        return implode("\n", $words);
    }

    /**
     * Whether this screen is the block editor for one of the chosen post types.
     */
    private static function onChosenEditor(): bool
    {
        $screen = is_admin() ? get_current_screen() : null;
        return $screen instanceof \WP_Screen && 'post' === $screen->base && in_array($screen->post_type, self::postTypes(), true);
    }

    /**
     * Block editor: the sidebar.
     */
    public static function enqueueEditor(): void
    {
        if (!self::onChosenEditor()) {
            return;
        }
        $file = dirname(__DIR__) . '/assets/editor.js';
        wp_enqueue_script(
            'zw-languagetool-editor',
            plugins_url('assets/editor.js', __DIR__),
            ['wp-annotations', 'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-data', 'wp-editor', 'wp-element', 'wp-i18n', 'wp-plugins', 'wp-rich-text'],
            (string) filemtime($file),
            true
        );
        wp_localize_script('zw-languagetool-editor', 'zwLanguageTool', [
            'pinned'   => (bool) get_option(self::PINNED),
            'words'    => self::words(get_option(self::WORDS, '')),
            'canAdd'   => current_user_can(self::ADD_WORDS),
            'language' => strtok(get_user_locale(), '_'),
            'ability'  => self::ABILITY,
            'strings'  => [
                'types'    => [
                    'misspelling'      => __('Spelling', 'zw-languagetool'),
                    'grammar'          => __('Grammar', 'zw-languagetool'),
                    'typographical'    => __('Punctuation', 'zw-languagetool'),
                    'style'            => __('Style', 'zw-languagetool'),
                    'duplication'      => __('Repetition', 'zw-languagetool'),
                    'whitespace'       => __('Spacing', 'zw-languagetool'),
                    'inconsistency'    => __('Inconsistency', 'zw-languagetool'),
                    'register'         => __('Tone', 'zw-languagetool'),
                    'locale-violation' => __('Regional spelling', 'zw-languagetool'),
                    'other'            => __('Other', 'zw-languagetool'),
                ],
                'intro'    => __('Checks the spelling and grammar of this post.', 'zw-languagetool'),
                'empty'    => __('This post has no text yet.', 'zw-languagetool'),
                'noText'   => __('No text found to check.', 'zw-languagetool'),
                'tooMany'  => __('Too many checks in a row. Try again in a minute.', 'zw-languagetool'),
                /* translators: %d: HTTP status code. */
                'failed'   => __('LanguageTool returned an error (%d).', 'zw-languagetool'),
                'changed'  => __('The text changed during the check. Check again.', 'zw-languagetool'),
                'offline'  => __('LanguageTool cannot be reached. Check your internet connection.', 'zw-languagetool'),
                'clean'    => __('No issues found.', 'zw-languagetool'),
                'stale'    => __('Not every issue could be shown or fixed. Fix it yourself or check again.', 'zw-languagetool'),
                /* translators: %s: language name. */
                'language' => __('Text recognised as %s. The check used that language.', 'zw-languagetool'),
                'notAdded' => __('The word was not added to the word list. Try again.', 'zw-languagetool'),
                'busy'     => __('Checking…', 'zw-languagetool'),
                'check'    => __('Check text', 'zw-languagetool'),
                'again'    => __('Check again', 'zw-languagetool'),
                /* translators: %s: time of day. */
                'checked'  => __('Last checked at %s.', 'zw-languagetool'),
                /* translators: %s: the word. */
                'show'     => __('Show “%s” in the text', 'zw-languagetool'),
                /* translators: 1: the word, 2: the suggestion. */
                'replace'  => __('Replace “%1$s” with “%2$s”', 'zw-languagetool'),
                'remove'   => __('Remove', 'zw-languagetool'),
                'ignore'   => __('Ignore', 'zw-languagetool'),
                'add'      => __('Add to word list', 'zw-languagetool'),
                'space'    => __('1 space', 'zw-languagetool'),
                /* translators: %d: number of spaces, 2 or more. */
                'spaces'   => __('%d spaces', 'zw-languagetool'),
            ],
        ]);
    }

    /**
     * The stylesheet, in the editor and in its canvas (for the wavy lines under the words found).
     */
    public static function enqueueStyle(): void
    {
        if (self::onChosenEditor()) {
            $file = dirname(__DIR__) . '/assets/editor.css';
            wp_enqueue_style('zw-languagetool-editor', plugins_url('assets/editor.css', __DIR__), [], (string) filemtime($file));
        }
    }

    /**
     * Adds a word to the word list: for the sidebar, and for any other client of the Abilities API.
     */
    public static function registerAbility(): void
    {
        wp_register_ability(self::ABILITY, [
            'label'                 => __('Add a word to the word list', 'zw-languagetool'),
            'description'           => __('Adds a word to the shared LanguageTool word list, so it is no longer reported as a spelling mistake.', 'zw-languagetool'),
            'category'              => 'content',
            'required_capabilities' => [self::ADD_WORDS],
            'input_schema'          => [
                'type'                 => 'object',
                'properties'           => [
                    'word' => [
                        'type'        => 'string',
                        'description' => __('One word, without spaces or HTML.', 'zw-languagetool'),
                        'pattern'     => '^[^\\s<>]{1,100}$',
                    ],
                ],
                'required'             => ['word'],
                'additionalProperties' => false,
            ],
            'output_schema'         => ['type' => 'boolean'],
            'execute_callback'      => [self::class, 'addWord'],
            'meta'                  => [
                'show_in_rest' => true,
                'annotations'  => ['destructive' => false, 'idempotent' => true],
            ],
        ]);
    }

    /**
     * Adds the word and says whether it is on the list now.
     *
     * @param array{word: string} $input The word, validated against the input schema.
     */
    public static function addWord(array $input): bool
    {
        // Sanitized here: outside Settings > Writing the setting is not registered.
        update_option(self::WORDS, self::sanitizeWords(get_option(self::WORDS, '') . "\n" . $input['word']));
        return in_array($input['word'], self::words(get_option(self::WORDS, '')), true);
    }

    /**
     * Settings > Writing: a LanguageTool section.
     */
    public static function registerSettings(): void
    {
        register_setting('writing', self::POST_TYPES, [
            'sanitize_callback' => static fn ($value): array => array_values(array_intersect((array) $value, array_keys(self::blockEditorPostTypes()))),
        ]);
        register_setting('writing', self::PINNED, ['sanitize_callback' => 'rest_sanitize_boolean']);
        register_setting('writing', self::WORDS, ['sanitize_callback' => [self::class, 'sanitizeWords']]);
        add_settings_section('zw-languagetool', 'LanguageTool', '__return_null', 'writing');
        add_settings_field(self::POST_TYPES, __('Show on', 'zw-languagetool'), [self::class, 'renderPostTypes'], 'writing', 'zw-languagetool');
        add_settings_field(self::PINNED, __('Pin icon', 'zw-languagetool'), [self::class, 'renderPinned'], 'writing', 'zw-languagetool', ['label_for' => self::PINNED]);
        add_settings_field(self::WORDS, __('Word list', 'zw-languagetool'), [self::class, 'renderWords'], 'writing', 'zw-languagetool', ['label_for' => self::WORDS]);
    }

    /**
     * The post types.
     */
    public static function renderPostTypes(): void
    {
        $chosen = self::postTypes();
        printf('<fieldset><legend class="screen-reader-text">%s</legend>', esc_html__('Show on', 'zw-languagetool'));
        foreach (self::blockEditorPostTypes() as $name => $label) {
            printf(
                '<label><input type="checkbox" name="%s[]" value="%s" %s> %s</label><br>',
                esc_attr(self::POST_TYPES),
                esc_attr($name),
                checked(in_array($name, $chosen, true), true, false),
                esc_html($label)
            );
        }
        printf('<p class="description">%s</p></fieldset>', esc_html__('Only when the post opens in the block editor.', 'zw-languagetool'));
    }

    /**
     * Pinning the icon.
     */
    public static function renderPinned(): void
    {
        printf(
            '<label><input type="checkbox" id="%1$s" name="%1$s" value="1" %2$s> %3$s</label><p class="description">%4$s</p>',
            esc_attr(self::PINNED),
            checked((bool) get_option(self::PINNED), true, false),
            esc_html__('Always show the LanguageTool icon in the editor toolbar', 'zw-languagetool'),
            esc_html__('Editors can then no longer unpin it. A change applies the next time the editor opens.', 'zw-languagetool')
        );
    }

    /**
     * The word list.
     */
    public static function renderWords(): void
    {
        printf(
            '<textarea name="%1$s" id="%1$s" rows="10" cols="50" class="large-text code">%2$s</textarea><p class="description">%3$s</p>',
            esc_attr(self::WORDS),
            esc_textarea((string) get_option(self::WORDS, '')),
            esc_html__('Words LanguageTool never reports as a spelling mistake, one per line. Editors add them from the sidebar.', 'zw-languagetool')
        );
    }
}
