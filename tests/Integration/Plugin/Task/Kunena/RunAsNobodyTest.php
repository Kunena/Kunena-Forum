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

use Joomla\Component\Scheduler\Administrator\Event\ExecuteTaskEvent;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Plugin\Task\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\LibraryTestCase;
use ReflectionClass;
use RuntimeException;

/**
 * The tasks run in the request of any visitor, and as nobody: the visitor himself sees only the categories of the language of his page, so
 * his own scheduled reply in a category of another language was refused, and his digest and e-mails were left out.
 */
final class RunAsNobodyTest extends LibraryTestCase
{
    /**
     * Run the task "Remove the expired bans" up to its first question, in the request of the user 5.
     */
    private function userOfTheTask(bool $fails): int
    {
        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_task_kunena/src/Extension/Kunena.php';

        $user  = -1;
        $event = $this->createStub(ExecuteTaskEvent::class);
        $event->method('getArgument')->willReturn((object) ['logCategory' => 'task']);
        $event->method('getRoutineId')->willReturnCallback(static function () use (&$user, $fails): string {
            if (!\in_array('removeExpiredBans', array_column(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS), 'function'), true)) {
                return 'remove.expiredbans';
            }

            $user = (int) KunenaUserHelper::getMyself()->userid;

            return $fails ? throw new RuntimeException('The task fails.') : 'no task';
        });

        $plugin = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();

        try {
            $plugin->{Kunena::getSubscribedEvents()['onExecuteTask']}($event);
        } catch (RuntimeException) {
            $this->assertTrue($fails);
        }

        return $user;
    }

    public function testATaskRunsAsNobodyAndTheVisitorComesBack(): void
    {
        $this->user(5);
        $visitor = KunenaUserHelper::get(5);
        $this->replace(KunenaUserHelper::class, '_me', $visitor);

        foreach ([false, true] as $fails) {
            $this->assertSame(0, $this->userOfTheTask($fails));
            $this->assertSame($visitor, KunenaUserHelper::getMyself());
        }
    }
}
