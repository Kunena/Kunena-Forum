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

namespace Kunena\Tests\Unit\Plugin\Kunena\Easysocial;

use Kunena\Forum\Plugin\Kunena\Easysocial\Helper\KunenaProfileEasySocial;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionMethod;

/**
 * A birthday of the old format of EasySocial is a JSON text, and the method which reads it is called only for such a text: its
 * parameter was an int, so the text gave a TypeError ("must be of type int, string given") on the topic page and the profile of
 * that user. (The method needs EasySocial: its signature is checked.)
 */
class KunenaProfileEasySocialBirthdayTest extends UnitTestCase
{
    public function testTheLegacyBirthdayIsAText(): void
    {
        $this->requireJoomla();

        $parameter = (new ReflectionMethod(KunenaProfileEasySocial::class, 'getLegacyDate'))->getParameters()[0];

        $this->assertSame('string', (string) $parameter->getType());
    }
}
