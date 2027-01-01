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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The karma which a member gives to another one.
 */
final class UserControllerKarmaTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MEMBER = 20;

    protected array $settings = ['showKarma' => 1, 'activity' => 0];

    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $this->user(self::ADMIN);
        $this->user(self::MEMBER);
    }

    /**
     * A vote whose time cannot be stored gives no karma, and is not told as given: it was, without the waiting time.
     */
    public function testAVoteWhichIsNotStoredGivesNoKarma(): void
    {
        $driver = $this->getDBDriver();
        $driver->setQuery('UPDATE #__kunena_users SET karma = 5 WHERE userid = ' . self::MEMBER)->execute();
        $driver->getConnection()->query($driver->replacePrefix("CREATE TRIGGER kunena_karma_test BEFORE INSERT ON #__kunena_karma FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Refused'"));

        try {
            $this->runTask('karmaup', self::ADMIN, ['userid' => self::MEMBER], 'get', 'site');
        } finally {
            $driver->getConnection()->query($driver->replacePrefix('DROP TRIGGER IF EXISTS kunena_karma_test'));
        }

        $this->assertNotContains('COM_KUNENA_KARMA_INCREASED', array_column($this->messages, 0));
        $this->assertSame(5, $this->karma());
    }

    public function testAVoteCountsOnceInItsTime(): void
    {
        $this->runTask('karmaup', self::ADMIN, ['userid' => self::MEMBER], 'get', 'site');
        $this->assertOnlyMessage('COM_KUNENA_KARMA_INCREASED', 'success');
        $this->runTask('karmaup', self::ADMIN, ['userid' => self::MEMBER], 'get', 'site');
        $this->assertOnlyMessage('COM_KUNENA_KARMA_WAIT', 'warning');
        $this->assertSame(1, $this->karma());
        $this->runTask('karmaup', self::MEMBER, ['userid' => self::MEMBER], 'get', 'site');
        $this->assertOnlyMessage('COM_KUNENA_KARMA_SELF_INCREASE', 'warning');
        $this->assertSame(-9, $this->karma());
    }

    private function karma(): int
    {
        return (int) $this->fetchAll('SELECT karma FROM #__kunena_users WHERE userid = ' . self::MEMBER)[0]['karma'];
    }
}
