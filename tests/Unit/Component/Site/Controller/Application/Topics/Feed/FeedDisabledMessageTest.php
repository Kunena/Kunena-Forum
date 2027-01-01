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

namespace Kunena\Tests\Unit\Component\Site\Controller\Application\Topics\Feed;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The answer of a feed when the feeds are turned off: its text is in a language file which the feed loads itself, and which it loaded
 * after the message, so the answer was "COM_KUNENA_RSS_DISABLED".
 */
final class FeedDisabledMessageTest extends UnitTestCase
{
    #[DataProvider('feeds')]
    public function testTheLanguageFileIsLoadedBeforeTheMessage(string $file): void
    {
        $source  = Files::read('src/site/src/Controller/Application/' . $file);
        $load    = strpos($source, "KunenaFactory::loadLanguage('com_kunena.views');");
        $message = strpos($source, "Text::_('COM_KUNENA_RSS_DISABLED')");

        $this->assertIsInt($load);
        $this->assertIsInt($message);
        $this->assertLessThan($message, $load);
        $this->assertStringContainsString("\nCOM_KUNENA_RSS_DISABLED = ", Files::read('src/site/language/en-GB/com_kunena.views.ini'));
    }

    public static function feeds(): array
    {
        return ['topics' => ['Topics/Feed/TopicsDisplay.php'], 'category' => ['Category/Feed/CategoryDisplay.php']];
    }
}
