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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * In read-only mode the tasks which write are refused first: the forms are hidden, but the rights of these tasks (tryAuthorise())
 * do not look at the mode, so a post, an edit, a draft or a follow sent with a token was saved. The thank you, the reactions, the
 * votes and the karma were refused so already. (The tasks need a whole site: their code is read; readonly-post.cy.js posts a reply.)
 */
final class ReadOnlyTasksTest extends UnitTestCase
{
    public static function tasks(): array
    {
        return [
            'post'        => ['src/site/src/Controllers/TopicController.php', 'post', 'if ($this->refusedInReadOnlyMode()) {'],
            'edit'        => ['src/site/src/Controllers/TopicController.php', 'edit', 'if ($this->refusedInReadOnlyMode()) {'],
            'savedraft'   => ['src/site/src/Controllers/TopicController.php', 'savedraft', 'if ($this->refusedInReadOnlyMode()) {'],
            'deletedraft' => ['src/site/src/Controllers/TopicController.php', 'deletedraft', 'if ($this->refusedInReadOnlyMode()) {'],
            'follow'      => ['src/site/src/Controllers/UserController.php', 'follow', 'if ($this->config->readOnly) {'],
            'unfollow'    => ['src/site/src/Controllers/UserController.php', 'unfollow', 'if ($this->config->readOnly) {'],
        ];
    }

    #[DataProvider('tasks')]
    public function testTheTaskIsRefusedFirst(string $file, string $task, string $check): void
    {
        $source = str_replace("\r\n", "\n", Files::read($file));

        $this->assertSame(1, preg_match('/    public function ' . $task . '\(\)\n    \{\n(.*?)\n    \}\n/s', $source, $method), $task);

        // The first statement of the task.
        $this->assertStringStartsWith($check, ltrim(preg_replace('/^\s*\/\/[^\n]*\n/m', '', $method[1])), $task);
    }
}
