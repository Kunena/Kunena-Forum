<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

declare(strict_types=1);

namespace Kunena\Tests\Unit\Language;

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The English language files: every line is valid (a wrong quote breaks the file for Joomla), and the texts of the features of
 * 7.2 are there.
 */
final class LanguageFilesTest extends UnitTestCase
{
    public static function files(): array
    {
        $files = [];

        foreach (['src/admin/language/en-GB', 'src/site/language/en-GB', 'src/plugins/plg_kunena_geoip/language/en-GB'] as $folder) {
            foreach (glob(Files::path($folder) . '/*.ini') ?: [] as $file) {
                $files[$folder . '/' . basename($file)] = [$folder . '/' . basename($file)];
            }
        }

        return $files;
    }

    #[DataProvider('files')]
    public function testEveryLineIsAStringOrAComment(string $file): void
    {
        foreach (explode("\n", Files::read($file)) as $number => $line) {
            $line = trim($line);

            if ($line === '' || $line[0] === ';' || $line[0] === '[') {
                continue;
            }

            $this->assertMatchesRegularExpression(
                '/^[A-Za-z0-9_.]+\s*=\s*".*"$/',
                $line,
                $file . ' line ' . ($number + 1) . ' is not a string of a language file.',
            );

            // A double quote inside the text must be escaped (\").
            $text = str_replace('\\"', '', (string) preg_replace('/^[A-Za-z0-9_.]+\s*=\s*"(.*)"$/', '$1', $line));

            $this->assertStringNotContainsString('"', $text, $file . ' line ' . ($number + 1) . ' has a double quote inside the text.');
        }
    }

    /**
     * Joomla 4 and later show "_QQ_", the quote of the language files of old Joomla versions, as it is written: a quote is \".
     */
    public function testNoLanguageUsesTheQuotesOfOldJoomlaVersions(): void
    {
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'ini' && str_contains((string) file_get_contents($file->getPathname()), '_QQ_')) {
                $found[] = basename(\dirname($file->getPathname())) . '/' . $file->getFilename();
            }
        }

        $this->assertSame([], $found, 'Language files with "_QQ_" in a text: write \" instead.');
    }

    public static function newTexts(): array
    {
        $site  = 'src/site/language/en-GB/com_kunena.ini';
        $admin = 'src/admin/language/en-GB/com_kunena.views.ini';

        return [
            'ban box title'            => [$site, 'COM_KUNENA_BAN_QUICK_TITLE'],
            'ban button'               => [$site, 'COM_KUNENA_BUTTON_MESSAGE_BAN'],
            'default announcement'     => [$site, 'COM_KUNENA_ANN_BANNER'],
            'default set message'      => [$site, 'COM_KUNENA_ANN_BANNER_SET'],
            'default not visible'      => [$site, 'COM_KUNENA_ANN_BANNER_NOT_VISIBLE'],
            'popup mention'            => [$site, 'COM_KUNENA_POPUP_MENTION'],
            'popup reply own'          => [$site, 'COM_KUNENA_POPUP_REPLY_OWN'],
            'popup reply subscribed'   => [$site, 'COM_KUNENA_POPUP_REPLY_SUBSCRIBED'],
            'popup new topic'          => [$site, 'COM_KUNENA_POPUP_NEW_TOPIC'],
            'popup open'               => [$site, 'COM_KUNENA_POPUP_OPEN'],
            'popup user setting'       => [$site, 'COM_KUNENA_USER_POPUP_NOTIFICATIONS'],
            'mail subject'             => [$site, 'COM_KUNENA_MAILTPL_NOTIFICATION_SUBJECT'],
            'mail mention body'        => [$site, 'COM_KUNENA_MAILTPL_MENTION_BODY'],
            'mail report body'         => [$site, 'COM_KUNENA_MAILTPL_REPORT_BODY'],
            'mail templates option'    => [$admin, 'COM_KUNENA_A_USE_MAIL_TEMPLATES'],
            'popup option'             => [$admin, 'COM_KUNENA_A_POPUP_NOTIFICATIONS'],
            'alias option'             => [$admin, 'COM_KUNENA_SEF_CATEGORY_ALIAS_ID'],
            'link cards option'        => [$admin, 'COM_KUNENA_CONFIGURATION_LINKPREVIEW'],
            'spotify option'           => [$admin, 'COM_KUNENA_CONFIGURATION_AUTOEMBEDSPOTIFY'],
            'deezer option'            => [$admin, 'COM_KUNENA_CONFIGURATION_AUTOEMBEDDEEZER'],
            'topic delete confirm'     => [$site, 'COM_KUNENA_TOPIC_DELETE_CONFIRM'],
            'topic permdelete confirm' => [$site, 'COM_KUNENA_TOPIC_PERMDELETE_CONFIRM'],
            'message delete confirm'   => [$site, 'COM_KUNENA_MESSAGE_DELETE_CONFIRM'],
            'message permdel confirm'  => [$site, 'COM_KUNENA_MESSAGE_PERMDELETE_CONFIRM'],
        ];
    }

    #[DataProvider('newTexts')]
    public function testTheTextOfAFeatureIsThere(string $file, string $key): void
    {
        $strings = Files::language($file);

        $this->assertArrayHasKey($key, $strings);
        $this->assertNotSame('', $strings[$key]);
    }

    public function testTheTextsOfThePopupsTakeTheNameOfTheAuthor(): void
    {
        $strings = Files::language('src/site/language/en-GB/com_kunena.ini');

        foreach (['COM_KUNENA_POPUP_MENTION', 'COM_KUNENA_POPUP_REPLY_OWN', 'COM_KUNENA_POPUP_REPLY_SUBSCRIBED', 'COM_KUNENA_POPUP_NEW_TOPIC'] as $key) {
            $this->assertStringContainsString('%s', $strings[$key], $key . ' has no place for the name.');
        }

        $this->assertStringContainsString('%d', $strings['COM_KUNENA_POPUP_MORE']);
    }

    public function testTheHeadingsOfTheNotificationEmailsTakeTheForumName(): void
    {
        $strings = Files::language('src/admin/language/en-GB/com_kunena.libraries.ini');

        foreach (['COM_KUNENA_POST_EMAIL_MOD1', 'COM_KUNENA_POST_EMAIL_MOD3', 'COM_KUNENA_POST_EMAIL_NOTIFICATION1', 'COM_KUNENA_POST_EMAIL_NOTIFICATION1_CAT'] as $key) {
            $this->assertStringContainsString('%1$s', $strings[$key], $key . ' has no place for the forum name.');
        }
    }

    /**
     * The strings of the template settings have one definition: the frontend file, which the template also loads in the backend.
     */
    public function testNoTemplateSettingIsInTheBackendAndTheFrontendFile(): void
    {
        $admin = Files::language('src/admin/language/en-GB/com_kunena.views.ini');
        $site  = Files::language('src/site/language/en-GB/com_kunena.templates.ini');

        $shared = array_filter(
            array_keys(array_intersect_key($admin, $site)),
            static fn (string $key): bool => str_starts_with($key, 'COM_KUNENA_TEMPLATE_'),
        );

        $this->assertSame([], array_values($shared), 'Template settings which are in both com_kunena.views.ini and com_kunena.templates.ini.');
    }

    /**
     * Every COM_KUNENA_TEMPLATE_ text of the settings of a template is in a language file which the settings screen loads.
     */
    public function testEveryTemplateSettingOfAConfigHasAText(): void
    {
        // The backend dispatcher and the frontend also load the site com_kunena.ini, which has COM_KUNENA_TEMPLATE_ICON_SET.
        $strings = Files::language('src/site/language/en-GB/com_kunena.templates.ini')
            + Files::language('src/site/language/en-GB/com_kunena.ini')
            + Files::language('src/admin/language/en-GB/com_kunena.views.ini');

        foreach (glob(Files::path('src/site/language/en-GB') . '/kunena_tmpl_*.ini') ?: [] as $file) {
            $strings += Files::language('src/site/language/en-GB/' . basename($file));
        }

        $missing = [];

        foreach (glob(Files::path('src/site/template') . '/*/config/config.xml') ?: [] as $file) {
            preg_match_all(
                '#(?:label|description)="(COM_KUNENA_TEMPLATE_[A-Z0-9_]+)"|<option[^>]*>\s*(COM_KUNENA_TEMPLATE_[A-Z0-9_]+)\s*</option>#',
                (string) file_get_contents($file),
                $matches,
            );

            foreach (array_filter(array_merge($matches[1], $matches[2])) as $key) {
                if (!isset($strings[$key])) {
                    $missing[] = $key . ' (' . basename(\dirname($file, 2)) . ')';
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Template settings which no English language file has.');
    }

    public function testTheDefaultCategoryIconTextSaysWhatToEnter(): void
    {
        $text = Files::language('src/site/language/en-GB/com_kunena.templates.ini')['COM_KUNENA_TEMPLATE_DEFAULT_ICON_DESC'];

        foreach (['fa-folder', 'icon-folder', 'glyphicon-folder-open'] as $example) {
            $this->assertStringContainsString($example, $text);
        }

        $this->assertStringNotContainsString('*-folder', $text);
    }

    public function testTheGuestsPostTextNamesTheCategoryPermissions(): void
    {
        $text = Files::language('src/admin/language/en-GB/com_kunena.views.ini')['COM_KUNENA_A_PUBWRITE_DESC'];

        foreach (['User Groups Allowed To Post', 'User Groups Allowed To Reply', 'Category Permissions', 'Public', 'Guest'] as $name) {
            $this->assertStringContainsString($name, $text);
        }
    }

    /**
     * Every text which the code asks for (Text::_('COM_KUNENA_...'), Text::sprintf(...), the _1 and _MORE forms of Text::plural(...))
     * is in an English language file of the package: a missing one is shown as its key (for example the messages of the steps of an
     * update in the installer).
     * Keys which the code puts together (a prefix which ends with "_") and code in comments are left out.
     */
    public function testEveryTextOfTheCodeIsInALanguageFile(): void
    {
        $keys = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'ini' && str_contains(str_replace('\\', '/', $file->getPathname()), '/en-GB/')) {
                foreach (file($file->getPathname()) ?: [] as $line) {
                    if (preg_match('/^\s*([A-Z0-9_]+)\s*=/', $line, $match)) {
                        $keys[$match[1]] = true;
                    }
                }
            }
        }

        $missing = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(Files::path('src'), FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = str_replace('\\', '/', $file->getPathname());

            if ($file->getExtension() !== 'php' || str_contains($name, '/External/')) {
                continue;
            }

            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                // Code in a comment does not ask for a text.
                $code = preg_replace('#(//|^\s*\*|^\s*/\*).*$#', '', $line);

                if (!preg_match_all("/Text::(_|sprintf|plural|script)\(\s*'((?:COM|PLG)_KUNENA[A-Z0-9_]*)'/", (string) $code, $matches)) {
                    continue;
                }

                foreach ($matches[2] as $i => $key) {
                    // Text::plural() asks for the key with the suffix of the number (_1, _MORE) before the key itself.
                    $plural = $matches[1][$i] === 'plural' && isset($keys[$key . '_1'], $keys[$key . '_MORE']);

                    if (!str_ends_with($key, '_') && !isset($keys[$key]) && !$plural) {
                        $missing[] = $key . ' (' . substr($name, \strlen(str_replace('\\', '/', Files::path('src'))) + 1) . ':' . ($number + 1) . ')';
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'Texts which the code uses and no English language file has.');
    }

    /**
     * Joomla loads only the language of the open component: a text of another one ("COM_USERS_SEARCH_USERS") is shown as its key. The
     * labels of the search fields are hidden, so only a screen reader read that key.
     */
    public function testTheFormsUseNoTextOfAnotherComponent(): void
    {
        $foreign = [];

        foreach (glob(Files::path('src/{admin,site}/forms/*.xml'), GLOB_BRACE) ?: [] as $file) {
            // The page of the plugins loads the language of com_plugins.
            if (basename($file) !== 'filter_plugins.xml' && preg_match_all('/"(COM_(?!KUNENA)[A-Z]+_[A-Z0-9_]+)"/', (string) file_get_contents($file), $matches)) {
                $foreign[basename($file)] = $matches[1];
            }
        }

        $this->assertSame([], $foreign);
    }
}
