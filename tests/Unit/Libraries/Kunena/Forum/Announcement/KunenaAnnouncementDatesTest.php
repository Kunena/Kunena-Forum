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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Announcement;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * An announcement which starts later or which has ended was left out of the list, but everybody could read it on its own page.
 */
class KunenaAnnouncementDatesTest extends UnitTestCase
{
    private ?Language $language = null;

    protected function setUp(): void
    {
        $this->requireJoomla();

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $this->language    = Factory::$language;
        Factory::$language = $language;
    }

    protected function tearDown(): void
    {
        Factory::$language = $this->language;
    }

    public static function dates(): array
    {
        $none = '1000-01-01 00:00:00';

        return [
            'no dates'         => [$none, $none, true],
            'empty dates'      => ['', null, true],
            'an old null date' => ['0000-00-00 00:00:00', '0000-00-00 00:00:00', true],
            'inside its dates' => ['2001-01-01 00:00:00', '2999-01-01 00:00:00', true],
            'starts later'     => ['2999-01-01 00:00:00', $none, false],
            'has ended'        => [$none, '2001-01-01 00:00:00', false],
        ];
    }

    #[DataProvider('dates')]
    public function testReadersSeeItInsideItsDatesOnlyAndAModeratorAlways(?string $up, ?string $down, bool $readable): void
    {
        $announcement = static::bare(KunenaAnnouncement::class, ['id' => 3, 'published' => 1, 'publish_up' => $up, 'publish_down' => $down]);
        (new ReflectionProperty($announcement, '_exists'))->setValue($announcement, true);

        $reader = $this->createStub(KunenaUser::class);
        $reader->method('isModerator')->willReturn(false);
        $moderator = $this->createStub(KunenaUser::class);
        $moderator->method('isModerator')->willReturn(true);

        $answer = static::invoke($announcement, 'authoriseRead', $reader);

        $readable ? $this->assertNull($answer) : $this->assertInstanceOf(KunenaExceptionAuthorise::class, $answer);
        $this->assertNull(static::invoke($announcement, 'authoriseRead', $moderator));
    }
}
