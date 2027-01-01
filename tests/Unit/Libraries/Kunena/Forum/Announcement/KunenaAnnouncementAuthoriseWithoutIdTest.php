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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Announcement;

use Kunena\Forum\Libraries\Exception\KunenaExceptionAuthorise;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Tests\Unit\Support\AuthoriseWithoutIdTrait;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A user without an id is a guest for an announcement (issue #10610).
 */
final class KunenaAnnouncementAuthoriseWithoutIdTest extends UnitTestCase
{
    use AuthoriseWithoutIdTrait;

    private static function announcement(): KunenaAnnouncement
    {
        return self::bare(KunenaAnnouncement::class, ['id' => 1, 'published' => 1, '_exists' => true]);
    }

    public function testHeReadsAPublishedAnnouncement(): void
    {
        $this->assertAnswerOfAGuest(self::announcement(...), 'read', null, 0, ['_authcache', '_authfcache']);
    }

    public function testHeDoesNotEditIt(): void
    {
        $this->assertAnswerOfAGuest(self::announcement(...), 'edit', 'COM_KUNENA_POST_NOT_MODERATOR', 401, ['_authcache', '_authfcache']);
    }

    public function testTheRefusalIsThrown(): void
    {
        $this->expectException(KunenaExceptionAuthorise::class);
        $this->expectExceptionMessage('COM_KUNENA_POST_NOT_MODERATOR');
        $this->expectExceptionCode(401);

        self::announcement()->tryAuthorise('edit', self::visitor(null));
    }
}
