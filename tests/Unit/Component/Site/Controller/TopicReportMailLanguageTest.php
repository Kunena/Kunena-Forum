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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The e-mail of a report (without the mail templates of Joomla, the default) is made in the language of each moderator: it was made
 * once, in the language of the reporter, so a French report went in French to every moderator. The branch of the mail templates did
 * so already. (The task needs a whole site: its code is read.)
 */
final class TopicReportMailLanguageTest extends UnitTestCase
{
    public function testTheMailIsMadeInTheLanguageOfTheModerators(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/TopicController.php'));

        $this->assertSame(1, preg_match('/public function report\(\).*?\n    \}\n/s', $source, $method));
        $this->assertStringContainsString('$groups[$language][] = $emailTo->email;', $method[0]);
        $this->assertStringContainsString("KunenaFactory::loadLanguageMail('com_kunena', 'site', \$language);", $method[0]);
        $this->assertStringContainsString("KunenaFactory::loadLanguageMail('com_kunena', 'site', \$currentLanguage);", $method[0]);

        // The layout is rendered in the loop of the languages, after the switch.
        $this->assertLessThan(
            strpos($method[0], "KunenaLayout::factory('Email/Report')"),
            strpos($method[0], "KunenaFactory::loadLanguageMail('com_kunena', 'site', \$language);"),
        );
    }
}
