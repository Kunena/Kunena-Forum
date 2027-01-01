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

namespace Kunena\Tests\Unit\Plugin\Task\Kunena;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Assert;
use PlgTaskKunenaInstallerScript;

/**
 * An update leaves the plugin of the tasks switched off, and does not make a task again which an administrator deleted ("Trash purge" deletes
 * posts for good): it makes only the tasks which are new since the installed version.
 */
final class TaskUpdateKeepsChoiceTest extends UnitTestCase
{
    public function testAnUpdateMakesOnlyTheNewTasks(): void
    {
        $this->requireJoomla();
        require_once Files::path('src/plugins/plg_task_kunena/script.php');

        $script = new class () extends PlgTaskKunenaInstallerScript {
            public bool $update = true;

            public array $tasks = [];

            public function __construct()
            {
            }

            public function from(string $version): array
            {
                $this->previousVersion = $version;
                $this->postflight('update', null);

                return $this->tasks;
            }

            public function enablePlugin(string $pluginName): bool
            {
                Assert::assertFalse($this->update, 'An update does not switch the plugin on.');

                return true;
            }

            protected function addTasks(array $tasks): void
            {
                $this->tasks = $tasks;
            }
        };

        $new = ['addPublishScheduledRepliesTask', 'addSendDigestsTask'];

        $this->assertSame($new, $script->from('7.1.3'));
        $this->assertSame($new, $script->from('8.0.0-rc1'));
        $this->assertSame([], $script->from('8.0.0-rc2'));
        $this->assertSame([], $script->from('8.0.0'));
        $this->assertCount(6, $script->from('7.0.11'));
        $this->assertCount(7, $script->from('0'));

        $script->update = false;
        $script->postflight('install', null);
        $this->assertCount(7, $script->tasks);

        foreach ($script->tasks as $task) {
            $this->assertTrue(method_exists(PlgTaskKunenaInstallerScript::class, $task), $task);
        }
    }
}
