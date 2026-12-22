# ZuidWest LanguageTool

A WordPress plugin that checks spelling and grammar with [LanguageTool](https://languagetool.org) in the block editor.

An editor opens the LanguageTool sidebar and clicks Check text. The plugin sends the text of the post to the public LanguageTool API and lists what it finds, grouped by type. Clicking a word selects it in the text. A suggestion replaces the word in place, keeps links and bold text around it, and can be undone. The words found get a wavy red line in the text until they are handled.

Names and local words that LanguageTool does not know can go on a shared word list. Editors and administrators add a word from the sidebar; anyone who opens a post after that no longer gets it reported as a spelling mistake. Adding a word runs through the ability `zw-languagetool/add-word`, so other clients of the WordPress Abilities API can use it too.

## Settings

Settings > Writing has a LanguageTool section:

- Show on: the post types that get the sidebar, when the post opens in the block editor. Until you save a choice, every public post type that can use the block editor gets it.
- Pin icon: keeps the LanguageTool icon in the editor toolbar for everyone, so editors can no longer unpin it. A change applies the next time the editor opens.
- Word list: the shared word list, one word per line. Remove a word here if it went on the list by mistake.

Deleting the plugin removes these settings, the word list included.

## Updates

New releases show up on the Plugins screen like any other update. WordPress reads them from the `zw-languagetool.json` file the release workflow attaches to each GitHub release, and only offers a release whose WordPress and PHP minimums the site meets.

## Requirements

WordPress 7.2 and PHP 8.4. The browser of the editor needs to reach api.languagetool.org.

## Development

```sh
composer install
npm ci
npx wp-env start
npm run env:composer
npm run test:php
composer quality
```

`npm run pot` regenerates `languages/zw-languagetool.pot` after a text change. The Dutch translation is in `languages/zw-languagetool-nl_NL.po`.

## Known limits

- Text in table cells and in Classic blocks is not checked.
- A suggestion applied to several places at once takes one undo step per place.
- Results show the text at the moment of the check. After rewriting a sentence, check again.
