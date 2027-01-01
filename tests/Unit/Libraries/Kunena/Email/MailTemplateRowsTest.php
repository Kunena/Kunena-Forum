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

namespace Kunena\Tests\Unit\Libraries\Kunena\Email;

use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The mail templates of Joomla which the update of 7.2 adds: every text of a template is in the language file, and every tag
 * which the texts use is declared for the template (Joomla shows the declared tags to the editor of the template).
 */
final class MailTemplateRowsTest extends UnitTestCase
{
    /**
     * @return  array<string,array{subject:string,body:string,htmlbody:string,tags:string[]}>
     */
    private static function rows(): array
    {
        $sql = Files::read('src/admin/sql/updates/mysql/8.0.0-DEV.sql');

        preg_match_all(
            "/INSERT IGNORE INTO `#__mail_templates` \([^)]*\)\s*VALUES \('(com_kunena\.\w+)', 'com_kunena', '', '(\w+)', '(\w+)', '([^']*)', '', '(\{.*?\})'\);/s",
            $sql,
            $matches,
            PREG_SET_ORDER,
        );

        $rows = [];

        foreach ($matches as $match) {
            $params = json_decode($match[5], true);

            $rows[$match[1]] = ['subject' => $match[2], 'body' => $match[3], 'htmlbody' => $match[4], 'tags' => $params['tags'] ?? []];
        }

        return $rows;
    }

    public static function templates(): array
    {
        return array_map(static fn (string $id): array => [$id], array_keys(self::rows()));
    }

    public function testTheTemplatesAreAdded(): void
    {
        $this->assertSame(
            ['com_kunena.subscription', 'com_kunena.moderator', 'com_kunena.mention', 'com_kunena.reportmessage', 'com_kunena.digest', 'com_kunena.ban', 'com_kunena.unban'],
            array_keys(self::rows()),
        );
    }

    #[DataProvider('templates')]
    public function testTheTagsAreAListOfNames(string $id): void
    {
        $tags = self::rows()[$id]['tags'];

        $this->assertNotEmpty($tags);

        foreach ($tags as $tag) {
            $this->assertMatchesRegularExpression('/^[a-z_]+$/', $tag);
        }

        $this->assertSame($tags, array_values(array_unique($tags)));
    }

    #[DataProvider('templates')]
    public function testEveryTextOfTheTemplateIsInTheLanguageFile(string $id): void
    {
        $strings = Files::language('src/site/language/en-GB/com_kunena.ini');

        foreach (['subject', 'body'] as $part) {
            $key = self::rows()[$id][$part];

            $this->assertArrayHasKey($key, $strings, "$id: the text $key is missing in the language file.");
            $this->assertNotSame('', $strings[$key]);
        }
    }

    #[DataProvider('templates')]
    public function testTheTextsUseOnlyDeclaredTags(string $id): void
    {
        $strings = Files::language('src/site/language/en-GB/com_kunena.ini');
        $tags    = array_map(strtoupper(...), self::rows()[$id]['tags']);

        foreach (['subject', 'body'] as $part) {
            $key = self::rows()[$id][$part];

            preg_match_all('/\{([A-Z_]+)\}/', $strings[$key], $used);

            foreach (array_unique($used[1]) as $tag) {
                $this->assertContains($tag, $tags, "$id: the text $key uses {{$tag}}, which the template does not declare.");
            }
        }
    }

    #[DataProvider('templates')]
    public function testTheLinkOfTheMailIsInTheText(string $id): void
    {
        $strings = Files::language('src/site/language/en-GB/com_kunena.ini');
        $row     = self::rows()[$id];

        $this->assertStringContainsString('{URL}', $strings[$row['body']]);
    }

    /**
     * The HTML is in the template, for all languages: it was in the language files, with its styles, to translate 66 times.
     */
    #[DataProvider('templates')]
    public function testTheHtmlIsInTheTemplateAndItsWordsAreTags(string $id): void
    {
        $row = self::rows()[$id];

        $this->assertStringStartsWith('<div style="', $row['htmlbody']);
        $this->assertStringContainsString('href="{URL}"', $row['htmlbody']);
        // The mail programs ignore stylesheets: the styles are on the elements. A script never belongs in a mail.
        $this->assertDoesNotMatchRegularExpression('/<(style|script)/', $row['htmlbody']);
        // A word in the HTML would be English for everybody.
        $this->assertSame('', trim((string) preg_replace('/\{[A-Z_]+\}/', '', strip_tags($row['htmlbody']))));

        preg_match_all('/\{([A-Z_]+)\}/', $row['htmlbody'], $used);
        $used = array_unique(array_map(strtolower(...), $used[1]));

        $this->assertSame([], array_diff($used, $row['tags']), 'Tags which the template does not declare.');
        $this->assertSame([], array_diff(preg_grep('/^label_/', $used), array_keys(KunenaMailTemplate::LABELS[$id] ?? [])), 'Words without a text.');
        $this->assertSame([], array_diff(array_keys(KunenaMailTemplate::LABELS[$id] ?? []), $used), 'Texts which the HTML does not use.');
    }

    /**
     * The list of the mail templates of Joomla shows a title and a description of each template, in every language.
     */
    #[DataProvider('templates')]
    public function testTheTemplateHasATitleAndADescription(string $id): void
    {
        $name = strtoupper(substr($id, \strlen('com_kunena.')));

        foreach (glob(Files::path('src/site/language') . '/*/com_kunena.ini') as $file) {
            $text = file_get_contents($file);

            foreach (['TITLE', 'DESC'] as $part) {
                $this->assertMatchesRegularExpression('/^COM_KUNENA_MAIL_' . $name . '_' . $part . '\s*=\s*"[^"]/m', $text, basename(\dirname($file)));
            }
        }
    }

    /**
     * The text of the configuration is plain text: its lines are kept in the HTML, a "<" of it is no tag.
     */
    public function testTheMailOfABanHasTheTextOfTheConfiguration(): void
    {
        $values = KunenaMailTemplate::banValues('My site', 'My forum', 'Anna', "Rules & <b>\nSecond line", 'https://forum.example/forum');

        $this->assertSame('Rules &amp; &lt;b&gt;<br>' . "\n" . 'Second line', $values['html']['message']);
        $this->assertSame("Rules & <b>\nSecond line", $values['plain']['message']);
        $this->assertNotContains('message', $values['unsafe']);
        $this->assertSame([], array_diff(['sitename', 'boardtitle', 'name', 'url'], $values['unsafe']));

        foreach (['com_kunena.ban', 'com_kunena.unban'] as $id) {
            $this->assertSame([], array_diff(array_keys($values['plain']), self::rows()[$id]['tags']), $id);
        }
    }

    /**
     * Every word has a text in the language file which the mails load (com_kunena.ini of the site), in every language.
     */
    public function testEveryWordIsInEveryLanguage(): void
    {
        $missing = [];

        foreach (glob(Files::path('src/site/language') . '/*/com_kunena.ini') as $file) {
            $text = file_get_contents($file);

            foreach (array_unique(array_merge(...array_values(array_map(array_values(...), KunenaMailTemplate::LABELS)))) as $key) {
                if (!preg_match('/^' . $key . '\s*=\s*"[^"]/m', $text)) {
                    $missing[] = basename(\dirname($file)) . ': ' . $key;
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function testTheTextsOfAMentionHaveTheAuthorAndTheTopic(): void
    {
        $texts    = ['COM_KUNENA_POPUP_MENTION' => '%s mentioned you', 'COM_KUNENA_MENTION_EMAIL_BODY' => 'In %2$s: %1$s', 'COM_KUNENA_REPORT_RSENDER' => 'Report Sender:'];
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn (string $key): string => $texts[$key] ?? $key);

        $labels = KunenaMailTemplate::labels('com_kunena.mention', $language, ['author' => 'Anna %s', 'topic' => 'My topic']);

        $this->assertSame('Anna %s mentioned you', $labels['label_heading']);
        $this->assertSame('In My topic: Anna %s', $labels['label_text']);
        $this->assertSame('Report Sender', KunenaMailTemplate::labels('com_kunena.reportmessage', $language, [])['label_sender']);
    }

    public function testNoTextOfAMailTemplateHasHtml(): void
    {
        $found = [];

        foreach (glob(Files::path('src/site/language') . '/*/com_kunena.ini') as $file) {
            foreach (file($file) as $line) {
                if (str_starts_with($line, 'COM_KUNENA_MAILTPL_') && (str_contains($line, '_HTMLBODY') || preg_match('/<\/?[a-z]/i', $line))) {
                    $found[] = basename(\dirname($file)) . ': ' . substr($line, 0, 60);
                }
            }
        }

        $this->assertSame([], $found);
    }

    /**
     * A site with a test version of 8.0 has the names of the removed texts in its templates: they would be sent as the mail.
     */
    public function testTheRemovedTextsAreTakenOutOfTheTemplatesOfASite(): void
    {
        foreach (['src/admin/sql/updates/mysql/8.0.0-DEV.sql', 'src/admin/install/kunena.install.upgrade.xml'] as $file) {
            $this->assertMatchesRegularExpression(
                "/UPDATE `#__mail_templates` SET `htmlbody` = '' WHERE `htmlbody` IN \('COM_KUNENA_MAILTPL_NOTIFICATION_HTMLBODY', 'COM_KUNENA_MAILTPL_MENTION_HTMLBODY', 'COM_KUNENA_MAILTPL_REPORT_HTMLBODY'\)/",
                Files::read($file),
                $file,
            );
        }
    }

    public function testTheSubscriptionAndTheModeratorShareTheirTexts(): void
    {
        $rows = self::rows();

        $this->assertSame($rows['com_kunena.subscription']['subject'], $rows['com_kunena.moderator']['subject']);
        $this->assertSame($rows['com_kunena.subscription']['body'], $rows['com_kunena.moderator']['body']);
    }

    /**
     * The templates of Kunena 6.0 which the new ones replace: nothing sends them, and Joomla listed them with the names of missing texts.
     */
    public function testTheOldTemplatesAreRemovedByTheUpgrade(): void
    {
        foreach (['src/admin/sql/updates/mysql/8.0.0-DEV.sql', 'src/admin/install/kunena.install.upgrade.xml'] as $file) {
            $this->assertStringContainsString(
                "DELETE FROM `#__mail_templates` WHERE `template_id` IN ('com_kunena.reply', 'com_kunena.replymoderator', 'com_kunena.report')",
                Files::read($file),
                $file,
            );
        }

        $this->assertSame([], array_intersect(['com_kunena.reply', 'com_kunena.replymoderator', 'com_kunena.report'], array_keys(self::rows())));
    }

    public function testTheTemplatesAreRemovedWhenKunenaIsRemoved(): void
    {
        // The uninstall of the component (the one of the old web installer was never run).
        $script = Files::read('src/admin/script.php');

        $this->assertSame(1, preg_match('/public function uninstall\(\$parent\): bool\s*\{(.*?)\n    \}/s', $script, $m));
        $this->assertStringContainsString("->delete(\$db->quoteName('#__mail_templates'))", $m[1]);
        $this->assertStringContainsString("quoteName('extension') . ' = ' . \$db->quote('com_kunena')", $m[1]);
        $this->assertStringContainsString("quoteName('template_id') . ' LIKE ' . \$db->quote('com\\_kunena.%')", $m[1]);
    }
}
