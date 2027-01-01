<?php

declare(strict_types=1);

/**
 * Kunena Component
 *
 * @package         Kunena.Tests
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/
namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Kunena\Forum\Site\Controllers\CategoryController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * A category whose save was refused in the form of the forum: it went to the page of the category, or to an empty form, and everything had to be
 * typed again. The form of the backend keeps it.
 */
final class CategoryControllerRefusedTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return CategoryController::class;
    }

    #[TestWith([self::CATEGORY, 'layout=manage&catid=2'])]
    #[TestWith([0, 'layout=create'])]
    public function testTheFormKeepsWhatWasTyped(int $id, string $address): void
    {
        \defined('JPATH_COMPONENT') || \define('JPATH_COMPONENT', JPATH_ROOT . '/components/com_kunena');
        $this->superUsers = [10];
        $this->user(10);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->runTask('save', 10, ['task' => 'save', 'catid' => $id, 'parentid' => self::SECTION, 'name' => '', 'description' => 'A long text', 'accesstype' => 'joomla.level'], 'post', 'site');

        $this->assertOnlyMessage('COM_KUNENA_CATEGORY_MANAGER_PLEASE_SET_A_TITLE', 'error');
        $this->assertStringContainsString("view=category&$address", (string) $this->redirect);
        $refused = $this->userState['com_kunena.category.refused'] ?? [];
        $this->assertSame([$id, 'A long text'], [$refused['id'] ?? null, $refused['description'] ?? null]);
        $this->assertSame([], $this->fetchAll("SELECT id FROM #__kunena_categories WHERE description = 'A long text'"));
    }
}
