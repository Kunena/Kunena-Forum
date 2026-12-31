<?php

/**
 * Kunena Tests
 *
 * @package        Kunena.UnitTest
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/

namespace Kunena\Tests\Unit\Forum;

use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The check and the save of a new message run for one message of a poster at a time: requests which were sent together all passed the
 * flood protection and the check for the same text again.
 */
class MessageLockTest extends UnitTestCase
{
    private array $saved = [];

    private array $queries = [];

    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->saved = [Factory::$application];

        Factory::$application = $this->createStub(CMSApplication::class);
        Factory::$application->method('get')->willReturn('joomla');
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [Factory::$application] = $this->saved;
        }
    }

    private function database(mixed $answer): DatabaseDriver
    {
        $db = $this->createStub(DatabaseDriver::class);
        $db->method('getPrefix')->willReturn('j_');
        $db->method('quote')->willReturnCallback(static fn (string $text): string => "'" . $text . "'");
        $db->method('setQuery')->willReturnCallback(function (string $query) use ($db): DatabaseDriver {
            $this->queries[] = $query;

            return $db;
        });
        $db->method('loadResult')->willReturnCallback(static fn () => $answer instanceof Exception ? throw $answer : $answer);

        return $db;
    }

    public function testTheSaveRunsBetweenTheLockAndItsRelease(): void
    {
        $result = KunenaMessageLock::run($this->database('1'), '42', function (): bool {
            $this->queries[] = 'save';

            return true;
        }, 'busy');

        $this->assertTrue($result);
        $this->assertCount(3, $this->queries);
        $this->assertMatchesRegularExpression("/^SELECT GET_LOCK\('kunena\.[0-9a-f]{32}', \d+\)$/", $this->queries[0]);
        $this->assertSame('save', $this->queries[1]);
        $this->assertStringStartsWith('SELECT RELEASE_LOCK(', $this->queries[2]);
    }

    public function testTheLockIsReleasedWhenTheSaveThrows(): void
    {
        try {
            KunenaMessageLock::run($this->database('1'), '42', static fn (): never => throw new Exception('refused', 409), 'busy');
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertSame(409, $e->getCode());
        }

        $this->assertStringStartsWith('SELECT RELEASE_LOCK(', end($this->queries));
    }

    public function testNothingIsSavedWithoutTheLock(): void
    {
        $this->expectExceptionCode(429);
        $this->expectExceptionMessage('busy');

        KunenaMessageLock::run($this->database('0'), '42', fn (): never => $this->fail('Saved.'), 'busy');
    }

    public function testAServerWithoutLocksSavesAsBefore(): void
    {
        $this->assertTrue(KunenaMessageLock::run($this->database(new ExecutionFailureException('', 'no locks')), '42', static fn (): bool => true, 'busy'));
        $this->assertTrue(KunenaMessageLock::run($this->database(null), '42', static fn (): bool => true, 'busy'));
    }

    public function testEveryPosterHasALockOfHisOwn(): void
    {
        KunenaMessageLock::run($this->database('1'), '42', static fn (): bool => true, 'busy');
        KunenaMessageLock::run($this->database('1'), '43', static fn (): bool => true, 'busy');

        $this->assertNotSame($this->queries[0], $this->queries[2]);
    }

    public function testTheSaveOfANewMessageAndOfARatingTakeTheLock(): void
    {
        $this->assertStringContainsString('$saved = $isNew ? KunenaMessageLock::run(', Files::read('src/libraries/kunena/src/Forum/Message/KunenaMessage.php'));

        // The read of the ratings and the insert are both inside the lock.
        $rate = Files::read('src/libraries/kunena/src/Forum/Topic/Rate/KunenaRate.php');
        $save = substr($rate, strpos($rate, 'public function save('), strpos($rate, 'private function saveOnce(') - strpos($rate, 'public function save('));
        $once = substr($rate, strpos($rate, 'private function saveOnce('));

        $this->assertStringContainsString('KunenaMessageLock::run(', $save);
        $this->assertStringNotContainsString('getUsers()', $save);
        $this->assertLessThan(strpos($once, '->insert('), strpos($once, '$this->getUsers();'));
    }
}
