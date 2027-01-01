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

namespace Kunena\Tests\Integration\Plugin\Task\Kunena;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Joomla\Component\Scheduler\Administrator\Task\Status;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Plugin\Task\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\Component\FailingQueryDriver;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use mysqli;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Joomla starts a task again when its run takes more than five minutes, also when that run is still busy: both runs of the mail queue
 * sent the e-mail to the same subscribers.
 */
final class SendAloneTest extends LibraryTestCase
{
    /**
     * "Send Mail" of Joomla.
     */
    private int $mailonline = 1;

    /**
     * Run the task as the scheduler does: the method which its list has for it.
     */
    private function runTask(string $routine): int
    {
        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_task_kunena/src/Extension/Kunena.php';

        $event = $this->createStub(ExecuteTaskEvent::class);
        $event->method('getRoutineId')->willReturn($routine);

        $class  = new ReflectionClass(Kunena::class);
        $plugin = $class->newInstanceWithoutConstructor();
        $plugin->setDatabase($this->getDBDriver());
        $class->getProperty('snapshot')->setValue($plugin, ['logCategory' => 'task']);

        return (new ReflectionMethod(Kunena::class, $class->getConstant('TASKS_MAP')[$routine]['method']))->invoke($plugin, $event);
    }

    private function sent(): int
    {
        return (int) $this->fetchAll('SELECT send FROM #__kunena_notifications_mailsqueue')[0]['send'];
    }

    /**
     * The forum with one entry in the queue whose message is gone: a run marks it as done and sends nothing.
     */
    private function queue(int $sendEmails): void
    {
        Factory::$application->method('get')->willReturnCallback(fn ($name, $default = null) => $name === 'mailonline' ? $this->mailonline : $default);

        // The log of the task, and the address of the site which the API of the forum reads.
        Factory::$application->method('getLanguage')->willReturn(Factory::$language);
        $_SERVER['HTTP_HOST'] ??= 'localhost';
        Factory::$container->share('config', static fn (): Registry => new Registry());
        $this->replace(ComponentHelper::class, 'components', ['com_kunena' => (object) ['id' => 1, 'enabled' => 1]]);
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['email' => 'forum@example.org', 'sendEmails' => $sendEmails, 'emailBatchSize' => 50, 'profiler' => 0, 'fallbackEnglish' => 0, 'debug' => 0]);
        $this->replace(KunenaConfig::class, 'instance', $config);

        $this->insertRow('#__kunena_notifications_mailsqueue', [
            'subject' => 'Topic', 'messageId' => 999, 'url' => '', 'emailListJson' => '[]', 'categoryName' => '', 'once' => '0', 'sentusers' => '[]', 'send' => 0,
        ]);
    }

    /**
     * "Send E-mails to Users: No" was read only when a post was written: the task still sent what was in the queue.
     */
    public function testTheQueueWaitsWhileTheForumSendsNoEmails(): void
    {
        $this->queue(0);

        $this->assertSame(Status::OK, $this->runTask('add.mailsqueue'));
        $this->assertSame(0, $this->sent());
    }

    public function testASecondRunLeavesTheQueueToTheFirst(): void
    {
        $this->queue(1);

        // The first run is still busy: it has the lock on its own connection.
        $settings = DBTestHelper::settings();
        $busy     = new mysqli($settings['host'], $settings['user'], $settings['password'], $settings['name'], $settings['port']);
        $name     = 'kunena.' . md5(Factory::getApplication()->get('db') . '.' . $this->getDBDriver()->getPrefix() . '.add.mailsqueue');
        $this->assertSame('1', (string) $busy->query("SELECT GET_LOCK('$name', 0)")->fetch_row()[0]);

        $this->assertSame(Status::OK, $this->runTask('add.mailsqueue'));
        $this->assertSame(0, $this->sent());

        // It has ended: the next run works, and leaves no lock behind.
        $busy->close();
        usleep(200000);

        $this->assertSame(Status::OK, $this->runTask('add.mailsqueue'));
        $this->assertSame(1, $this->sent());
        $this->assertSame('1', (string) $this->fetchAll("SELECT IS_FREE_LOCK('$name') AS free")[0]['free']);
    }
    /**
     * The post of the entry is there, but could not be read in this run: the entry waits for the next run.
     */
    public function testAnEntryWhosePostCouldNotBeReadWaits(): void
    {
        $this->queue(1);
        $this->insertRow('#__kunena_messages', ['id' => 999, 'thread' => 1, 'catid' => 2, 'time' => 1000, 'hold' => 0]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 999, 'message' => 'Text']);
        $this->replace(KunenaMessageHelper::class, '_instances', []);
        $driver          = FailingQueryDriver::install($this->getDBDriver());
        $driver->pattern = '/SELECT .*#__kunena_messages`/s';
        $this->runTask('add.mailsqueue');

        $this->assertGreaterThan(0, $driver->seen);
        $this->assertSame(0, $this->sent());
    }

    /**
     * The post was deleted before its e-mail was sent: the names and addresses of all its subscribers stayed in the queue for good.
     */
    public function testAnEntryWhosePostIsGoneKeepsNoAddresses(): void
    {
        $this->queue(1);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_notifications_mailsqueue SET emailListJson = ' . $this->getDBDriver()->quote('[{"id":5,"name":"A","email":"a@example.org"}]'))->execute();
        $this->runTask('add.mailsqueue');

        $this->assertSame(1, $this->sent());
        $this->assertSame('[]', $this->fetchAll('SELECT emailListJson FROM #__kunena_notifications_mailsqueue')[0]['emailListJson']);
    }

    /**
     * The entry has recipients whose address the mail server refuses, in each run.
     */
    private function refused(string $recipients): array
    {
        $this->queue(1);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_notifications_mailsqueue SET emailListJson = ' . $this->getDBDriver()->quote($recipients))->execute();
        $this->replace(KunenaMessageHelper::class, '_instances', [999 => new class () extends KunenaMessage {
            public function __construct()
            {
            }

            public function exists($exists = null): bool
            {
                return true;
            }

            public function sendNotificationNow($emailToList, $subject, $url, $once, $sentusers, ?callable $onRecipientSent = null): bool
            {
                return false;
            }
        }]);
        $this->runTask('add.mailsqueue');

        return json_decode((string) $this->fetchAll('SELECT emailListJson FROM #__kunena_notifications_mailsqueue')[0]['emailListJson'], true);
    }

    /**
     * An address which is refused for days was tried again at every run, for good.
     */
    public function testAnAddressWhichIsRefusedForDaysIsGivenUp(): void
    {
        $this->assertSame([], $this->refused('[{"id":5,"email":"a@example.org","failed":' . (time() - 4 * 86400) . '}]'));
        $this->assertSame(1, $this->sent());
    }

    /**
     * "Send Mail" of Joomla is off for days (the mail server moves): every e-mail was refused, and the whole queue was given up.
     */
    public function testNobodyIsGivenUpWhileJoomlaSendsNoMail(): void
    {
        $this->mailonline = 0;

        $this->assertCount(1, $this->refused('[{"id":5,"email":"a@example.org","failed":' . (time() - 4 * 86400) . '}]'));
        $this->assertSame(0, $this->sent());
    }

    public function testAnAddressWhichIsRefusedIsTriedAgain(): void
    {
        $left = $this->refused('[{"id":5,"email":"a@example.org"},{"id":6,"email":"b@example.org","failed":' . (time() - 86400) . '}]');

        $this->assertSame([5, 6], array_column($left, 'id'));
        $this->assertEqualsWithDelta(time(), $left[0]['failed'], 30);
        $this->assertEqualsWithDelta(time() - 86400, $left[1]['failed'], 30);
        $this->assertSame(0, $this->sent());
    }
}
