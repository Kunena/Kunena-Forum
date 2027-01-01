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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Exception;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\Exception\ExecutionFailureException;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageLock;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The check and the save of a new message run for one message of a poster at a time: requests which were sent together all passed the
 * flood protection and the check for the same text again.
 */
final class KunenaMessageLockTest extends UnitTestCase
{
    private array $saved = [];

    private array $queries = [];

    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->saved = [Factory::$application, Factory::$language];

        Factory::$application = $this->createStub(CMSApplication::class);
        Factory::$application->method('get')->willReturn('joomla');
        Factory::$language = $this->createStub(Language::class);
        Factory::$language->method('_')->willReturnArgument(0);
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            [Factory::$application, Factory::$language] = $this->saved;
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
        });

        $this->assertTrue($result);
        $this->assertCount(3, $this->queries);
        $this->assertMatchesRegularExpression("/^SELECT GET_LOCK\('kunena\.[0-9a-f]{32}', \d+\)$/", $this->queries[0]);
        $this->assertSame('save', $this->queries[1]);
        $this->assertStringStartsWith('SELECT RELEASE_LOCK(', $this->queries[2]);
    }

    public function testTheLockIsReleasedWhenTheSaveThrows(): void
    {
        try {
            KunenaMessageLock::run($this->database('1'), '42', static fn (): never => throw new Exception('refused', 409));
            $this->fail('No exception.');
        } catch (Exception $e) {
            $this->assertSame(409, $e->getCode());
        }

        $this->assertStringStartsWith('SELECT RELEASE_LOCK(', end($this->queries));
    }

    public function testNothingIsSavedWithoutTheLock(): void
    {
        $this->expectExceptionCode(429);

        KunenaMessageLock::run($this->database('0'), '42', fn (): never => $this->fail('Saved.'));
    }

    public function testAServerWithoutLocksSavesAsBefore(): void
    {
        $this->assertTrue(KunenaMessageLock::run($this->database(new ExecutionFailureException('', 'no locks')), '42', static fn (): bool => true));
        $this->assertTrue(KunenaMessageLock::run($this->database(null), '42', static fn (): bool => true));
    }

    public function testEveryPosterHasALockOfHisOwn(): void
    {
        KunenaMessageLock::run($this->database('1'), '42', static fn (): bool => true);
        KunenaMessageLock::run($this->database('1'), '43', static fn (): bool => true);

        $this->assertNotSame($this->queries[0], $this->queries[2]);
    }

    public function testTheSaveOfANewMessageTakesTheLock(): void
    {
        $this->assertStringContainsString(
            '$isNew ? KunenaMessageLock::run($this->_db, (string) $poster, fn () => parent::save()) : parent::save();',
            Files::read('src/libraries/kunena/src/Forum/Message/KunenaMessage.php'),
        );
    }
}
