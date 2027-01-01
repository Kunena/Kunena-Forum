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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Kunena\Forum\Libraries\Access\KunenaAccess;
use Kunena\Forum\Libraries\Tools\KunenaProfileSpam;
use Kunena\Forum\Libraries\Tools\KunenaSpamFinder;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The two spam tools leave out the moderators of the forum, also a moderator of one category: he was a suspect, and "Clear the
 * profiles" emptied his signature and the other texts of his profile.
 */
final class KunenaSpamToolsStaffTest extends LibraryTestCase
{
    private const int MODERATOR = 42;

    private const int MEMBER = 43;

    private const string SIGNATURE = 'https://one.example https://two.example https://three.example';

    private array $userColumns = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The table of the users of the tests has not all the columns of Joomla.
        $driver  = $this->getDBDriver();
        $columns = array_column($this->fetchAll('SHOW COLUMNS FROM #__users'), 'Field');

        foreach (['registerDate' => 'datetime NULL', 'lastvisitDate' => 'datetime NULL'] as $column => $type) {
            if (!\in_array($column, $columns, true)) {
                $driver->setQuery("ALTER TABLE #__users ADD $column $type")->execute();
                $this->userColumns[] = $column;
            }
        }

        foreach ([self::MODERATOR, self::MEMBER] as $id) {
            $this->user($id, ['signature' => self::SIGNATURE]);
            $driver->setQuery("UPDATE #__users SET registerDate = '" . gmdate('Y-m-d H:i:s') . "' WHERE id = $id")->execute();
            $this->insertRow('#__kunena_messages', ['id' => $id, 'thread' => $id, 'catid' => 7, 'userid' => $id, 'name' => 'N', 'subject' => 'Cheap', 'time' => time(), 'ip' => '']);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => self::SIGNATURE . ' https://four.example casino viagra']);
        }

        $access = (new ReflectionClass(KunenaAccess::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaAccess::class, 'adminsByUserid'))->setValue($access, []);
        (new ReflectionProperty(KunenaAccess::class, 'moderatorsByUserid'))->setValue($access, [self::MODERATOR => [7 => 1]]);
        $this->replace(KunenaAccess::class, 'instance', $access);
    }

    protected function tearDown(): void
    {
        foreach ($this->userColumns as $column) {
            $this->getDBDriver()->setQuery("ALTER TABLE #__users DROP $column")->execute();
        }

        parent::tearDown();
    }

    public function testTheMessagesOfAModeratorOfOneCategoryAreNoSuspects(): void
    {
        $this->assertSame([self::MEMBER], array_map(intval(...), array_column(KunenaSpamFinder::findOnSite(7), 'userid')));
    }

    public function testTheProfileOfAModeratorOfOneCategoryIsNoSuspect(): void
    {
        $this->assertSame([self::MEMBER], array_map(intval(...), array_column(KunenaProfileSpam::findOnSite(0), 'userid')));
    }

    public function testTheProfileOfAModeratorOfOneCategoryIsNotEmptied(): void
    {
        $this->assertSame(['cleared' => 1, 'skipped' => 1], KunenaProfileSpam::clearOnSite([self::MODERATOR, self::MEMBER]));
        $this->assertSame(
            [self::MODERATOR => self::SIGNATURE, self::MEMBER => ''],
            array_column($this->fetchAll('SELECT userid, signature FROM #__kunena_users ORDER BY userid'), 'signature', 'userid'),
        );
    }
    /**
     * The profile makes a link of a website without "http://" and "www.": the tool did not list it.
     */
    public function testAWebsiteWithoutAProtocolIsALink(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_users SET signature = '', websiteurl = 'casino.example' WHERE userid = " . self::MEMBER)->execute();

        $found = KunenaProfileSpam::findOnSite(1000000);
        $this->assertSame([self::MEMBER => ['websiteurl' => 1]], array_column($found, 'links', 'userid'));
    }
}
