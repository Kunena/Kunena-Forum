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

namespace Kunena\Tests\Unit\Component\Site\Dispatcher;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The language of the forum was loaded by the dispatcher of Joomla, which reads the file of the component only when the language
 * folder of the site has none: after an update, the pack of the older Kunena (Kunena 7.1 installs English there too) hid every new
 * text, and a topic showed COM_KUNENA_TOPIC_NEW_REPLIES. The dispatcher of the forum loads it through KunenaFactory, which reads the
 * file of the component and the pack over it (KunenaFactoryLoadLanguageTest). (The dispatcher needs a whole site: its code is read.)
 */
final class SiteLanguageTest extends UnitTestCase
{
    public function testTheDispatcherLoadsTheLanguageThroughKunena(): void
    {
        $source = Files::read('src/site/src/Dispatcher/Dispatcher.php');

        $this->assertMatchesRegularExpression(
            "/protected function loadLanguage\\(\\): void\\s*\\{\\s*KunenaFactory::loadLanguage\\('com_kunena', 'site'\\);\\s*\\}/",
            $source,
        );
    }
}
