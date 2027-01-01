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

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * Translations which said something else than the English text: a date without a date ("year month day" in Persian), "3 hours days ago" in
 * Norwegian, "Lock" on the button which unlocks, two choices of a list with the same text.
 */
final class TranslationsSayTheSameTest extends UnitTestCase
{
    /**
     * @return  array<string, array<string, string>>  The texts of a file, for each language.
     */
    private static function texts(string $folder, string $file): array
    {
        $texts = [];

        foreach (glob(Files::path($folder) . '/*/' . $file) as $path) {
            preg_match_all('/^([A-Z0-9_]+)\s*=\s*"(.*)"\s*$/m', (string) file_get_contents($path), $found);
            $texts[basename(\dirname($path))] = array_combine($found[1], array_map(trim(...), $found[2]));
        }

        return $texts;
    }

    public function testTheFormatOfADateIsOne(): void
    {
        foreach (self::texts('src/admin/language', 'com_kunena.libraries.ini') as $language => $texts) {
            foreach (['COM_KUNENA_LIB_DATE_FMT', 'COM_KUNENA_LIB_DATETIME_FMT'] as $key) {
                if (isset($texts[$key])) {
                    $this->assertMatchesRegularExpression('/[dj]/', $texts[$key], "$language $key");
                    $this->assertMatchesRegularExpression('/[Yy]/', $texts[$key], "$language $key");
                    $this->assertDoesNotMatchRegularExpression('/B|A:m/', $texts[$key], "$language $key");
                }
            }
        }
    }

    public function testTheTimeAgoHasNoUnitOfItsOwn(): void
    {
        $texts = self::texts('src/admin/language', 'com_kunena.libraries.ini');

        $this->assertSame('%s siden', $texts['nb-NO']['COM_KUNENA_LIB_TIME_AGO']);
        $this->assertSame($texts['ar-AA']['COM_KUNENA_DATE_DAYS'], $texts['ar-SA']['COM_KUNENA_DATE_DAYS']);
    }

    public function testTwoChoicesAreNotTheSame(): void
    {
        $pairs = [
            ['src/admin/language', 'com_kunena.models.ini', 'COM_KUNENA_CFG_OPTION_30_MINUTES', 'COM_KUNENA_CFG_OPTION_60_MINUTES'],
            ['src/admin/language', 'com_kunena.models.ini', 'COM_KUNENA_OPTION_CATEGORY_SUBSCRIPTIONS_POST', 'COM_KUNENA_OPTION_CATEGORY_SUBSCRIPTIONS_TOPIC'],
            ['src/admin/language', 'com_kunena.sys.ini', 'COM_KUNENA_COM_A_LATESTCATEGORY_IN_SHOW', 'COM_KUNENA_COM_A_LATESTCATEGORY_IN_HIDE'],
            ['src/admin/language', 'com_kunena.sys.ini', 'COM_KUNENA_USERS_REMOVE_TOPIC_SUBSCRIPTIONS_DONE', 'COM_KUNENA_USERS_REMOVE_CAT_SUBSCRIPTIONS_DONE'],
            ['src/admin/language', 'com_kunena.views.ini', 'COM_KUNENA_REMOVE_TOPICSUBSCRIPTIONS', 'COM_KUNENA_REMOVE_CATSUBSCRIPTIONS'],
            ['src/admin/language', 'com_kunena.views.ini', 'COM_KUNENA_LOG_POST_DELETE', 'COM_KUNENA_LOG_TOPIC_DELETE'],
            ['src/site/language', 'com_kunena.ini', 'COM_KUNENA_BUTTON_TOPIC_LOCK_LONG', 'COM_KUNENA_BUTTON_TOPIC_UNLOCK_LONG'],
        ];

        foreach ($pairs as [$folder, $file, $one, $other]) {
            foreach (self::texts($folder, $file) as $language => $texts) {
                if (isset($texts[$one], $texts[$other])) {
                    $this->assertNotSame($texts[$one], $texts[$other], "$language $one");
                }
            }
        }
    }

    public function testABanWithoutAnEndIsPermanent(): void
    {
        $permanent = self::texts('src/site/language', 'com_kunena.ini');
        $lifetime  = self::texts('src/site/language', 'com_kunena.templates.ini');

        foreach (['fr-FR', 'ru-RU', 'uk-UA', 'pl-PL', 'el-GR', 'mk-MK', 'vi-VN', 'pt-BR', 'hr-HR'] as $language) {
            $this->assertSame($permanent[$language]['COM_KUNENA_BAN_QUICK_PERMANENT'], $lifetime[$language]['COM_KUNENA_BAN_LIFETIME'], $language);
        }
    }

    public function testThreeMonthsAreMonths(): void
    {
        foreach (['es-ES', 'es-GT'] as $language) {
            $this->assertStringContainsString('meses', self::texts('src/site/language', 'com_kunena.views.ini')[$language]['COM_KUNENA_SEARCH_DATE_3MONTHS']);
        }
    }
}
