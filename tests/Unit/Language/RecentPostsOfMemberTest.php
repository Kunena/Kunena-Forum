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

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Site\Controller\Message\Listing\Recent\MessageListingRecentDisplay;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The title of the recent posts of a member. The code added the English "'s" to the name in every language ("John's aktuelle
 * Beiträge"), and nothing to a name on s or z ("James recent posts").
 */
final class RecentPostsOfMemberTest extends UnitTestCase
{
    private const string KEY = 'COM_KUNENA_VIEW_TOPICS_POSTS_MODE_DEFAULT_NEW';

    private ?Language $language = null;

    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->language = Factory::$language;
    }

    protected function tearDown(): void
    {
        Factory::$language = $this->language;
    }

    private function header(string $text, string $name): string
    {
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnCallback(static fn ($key) => $key === self::KEY ? $text : $key);
        Factory::$language = $language;

        return $this->invoke($this->bare(MessageListingRecentDisplay::class), 'getMemberHeader', $name);
    }

    private static function text(string $file): string
    {
        return parse_ini_file($file, false, INI_SCANNER_RAW)[self::KEY];
    }

    public static function titles(): array
    {
        return [
            'English'            => ['en-GB', 'John', "John's recent posts"],
            'a name on s'        => ['en-GB', 'James', "James's recent posts"],
            'a name with a sign' => ['en-GB', '100%s', "100%s's recent posts"],
            'German'             => ['de-DE', 'John', 'Aktuelle Beiträge von John'],
            'French'             => ['fr-FR', 'John', 'Messages récents de John'],
        ];
    }

    #[DataProvider('titles')]
    public function testTheTitleIsTheTextOfTheLanguage(string $language, string $name, string $title): void
    {
        $this->assertSame($title, $this->header(self::text(Files::path("src/site/language/$language/com_kunena.views.ini")), $name));
    }

    public function testAnOldOverrideWithTwoValuesStillWorks(): void
    {
        $this->assertSame('John recent posts', $this->header('%s%s recent posts', 'John'));
    }

    public function testEveryLanguageHasTheNameOnceAndOnlyEnglishTheApostrophe(): void
    {
        $files = glob(Files::path('src/site/language') . '/*/com_kunena.views.ini');
        $this->assertGreaterThan(60, \count($files));

        foreach ($files as $file) {
            $text = self::text($file);
            $this->assertSame(1, substr_count($text, '%s'), $file);

            if (!str_contains($file, 'en-GB')) {
                $this->assertStringNotContainsString("%s's", $text, $file);
            }
        }
    }
}
