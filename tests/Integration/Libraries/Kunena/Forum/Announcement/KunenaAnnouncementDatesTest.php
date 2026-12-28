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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Announcement;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncement;
use Kunena\Forum\Libraries\Forum\Announcement\KunenaAnnouncementHelper;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * An announcement which is not published, starts later or has ended is for the moderators only: in the list and by its id.
 */
class KunenaAnnouncementDatesTest extends LibraryTestCase
{
    private const string NONE = '1000-01-01 00:00:00';

    protected function setUp(): void
    {
        parent::setUp();

        $past   = Factory::getDate('-1 day')->toSql();
        $future = Factory::getDate('+1 day')->toSql();

        foreach ([1 => [1, self::NONE, self::NONE], 2 => [1, $past, $future], 3 => [1, $future, self::NONE], 4 => [1, self::NONE, $past], 5 => [0, self::NONE, self::NONE]] as $id => [$published, $up, $down]) {
            $this->insertRow('#__kunena_announcement', [
                'id'        => $id, 'title' => "Announcement $id", 'created_by' => 10, 'sdescription' => '', 'description' => '', 'created' => $past,
                'published' => $published, 'publish_up' => $up, 'publish_down' => $down, 'ordering' => 0, 'showdate' => 1,
            ]);
        }

        $this->replace(KunenaAnnouncementHelper::class, 'rows', []);
        $this->replace(KunenaAnnouncementHelper::class, '_instances', []);
    }

    private function reader(bool $moderator): KunenaUser
    {
        $user = $this->createStub(KunenaUser::class);
        $user->method('isModerator')->willReturn($moderator);
        $user->method('exists')->willReturn(true);

        return $user;
    }

    public function testTheListHasTheAnnouncementsOfNowOnly(): void
    {
        $ids = array_map(static fn (KunenaAnnouncement $announcement): int => (int) $announcement->id, array_values(KunenaAnnouncementHelper::getAnnouncements(0, 10)));

        $this->assertSame([2, 1], $ids);
    }

    public static function announcements(): array
    {
        return ['without dates' => [1, true], 'now' => [2, true], 'starts later' => [3, false], 'has ended' => [4, false], 'not published' => [5, false]];
    }

    #[DataProvider('announcements')]
    public function testOnlyAModeratorReadsTheOthersByTheirId(int $id, bool $public): void
    {
        foreach ([[false, $public], [true, true]] as [$moderator, $may]) {
            // A new object: it remembers the answer for a user.
            $announcement = new KunenaAnnouncement($this->fetchAll("SELECT * FROM #__kunena_announcement WHERE id = $id")[0]);

            $this->assertSame($may, $announcement->isAuthorised('read', $this->reader($moderator)));
        }
    }
}
