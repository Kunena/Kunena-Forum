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

namespace Kunena\Tests\Unit\Libraries\Kunena\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;

/**
 * In read-only mode ("Allow users only to read messages") the tasks which change the forum are refused by the controller: their
 * buttons are hidden then (isAuthorised() refuses all but reading), but the rights of the tasks (tryAuthorise()) do not look at
 * the mode, so a request with a token was done (a subscription, a lock, a move, a profile...). Each list names real tasks of its
 * controller; the opt-outs (unsubscribe, unfavorite) stay. (readonly-post.cy.js sends a reply and a subscription.)
 */
final class KunenaControllerReadOnlyTest extends UnitTestCase
{
    public static function controllers(): array
    {
        return [
            'topic'        => ['Kunena\Forum\Site\Controllers\TopicController', ['post', 'edit', 'subscribe', 'lock', 'delete', 'move', 'upload', 'thankyou'], ['unsubscribe', 'unfavorite']],
            'topics'       => ['Kunena\Forum\Site\Controllers\TopicsController', ['delete', 'approve', 'move', 'permdel'], ['unsubscribe', 'unfavorite']],
            // With the writing tasks which the site controller inherits from the one of the backend: the batch (move, access) checks
            // isAdmin(), which does not look at the mode, so it was done in read-only mode.
            'category'     => ['Kunena\Forum\Site\Controllers\CategoryController', ['subscribe', 'delete', 'batchcategories', 'publish', 'lock', 'trash', 'saveorderajax'], ['unsubscribe', 'markread']],
            'announcement' => ['Kunena\Forum\Site\Controllers\AnnouncementController', ['save', 'delete', 'publish'], []],
            'user'         => ['Kunena\Forum\Site\Controllers\UserController', ['save', 'ban', 'karmaup', 'follow', 'upload'], ['login', 'logout', 'unignore']],
        ];
    }

    #[DataProvider('controllers')]
    public function testTheTasksWhichChangeTheForumAreListed(string $class, array $refused, array $allowed): void
    {
        $this->requireJoomla();

        $reflection = new ReflectionClass($class);
        $tasks      = $reflection->getProperty('readOnlyRefusedTasks')->getDefaultValue();
        $methods    = array_map(strtolower(...), array_map(static fn (ReflectionMethod $method): string => $method->getName(), $reflection->getMethods()));

        foreach ($tasks as $task) {
            $this->assertContains($task, $methods, "$task is a task of $class");
        }

        foreach ($refused as $task) {
            $this->assertContains($task, $tasks, $task);
        }

        foreach ($allowed as $task) {
            $this->assertNotContains($task, $tasks, $task);
        }
    }

    public function testTheControllerRefusesThemInReadOnlyMode(): void
    {
        $source = Files::read('src/libraries/kunena/src/Controller/KunenaController.php');

        $this->assertStringContainsString("if (\$this->config->readOnly && \in_array(\$name, \$this->readOnlyRefusedTasks, true)) {
                    throw new KunenaExceptionAuthorise(", $source);
    }

    /**
     * "topic.post" runs the task post (the name after the dot), but the name with the view in front of it was compared with the
     * lists: it was in none of them, so the read only mode did not stop it.
     */
    public function testTheRulesAreForTheNameOfTheTaskWhichIsRun(): void
    {
        $source = Files::read('src/libraries/kunena/src/Controller/KunenaController.php');

        $this->assertSame(1, preg_match('/public function execute\(\$task\)\s*\{(.*?)
    \}
/s', $source, $m));

        $name = strpos($m[1], "\$name = strtolower(\$dot ? substr((string) \$task, \$dot + 1) : (string) \$task);");
        $this->assertIsInt($name);
        $this->assertLessThan(strpos($m[1], '$this->config->readOnly'), $name);
        $this->assertStringContainsString("if (\$name !== 'display') {", $m[1]);
        $this->assertStringContainsString('!$this->isRegOnlyGuestTask($name)', $m[1]);
        $this->assertStringNotContainsString('strtolower($task), $this->readOnlyRefusedTasks', $m[1]);
    }
}
