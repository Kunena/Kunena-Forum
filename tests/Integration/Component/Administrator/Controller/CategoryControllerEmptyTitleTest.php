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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\CategoryController;
use Kunena\Tests\Integration\Component\ControllerTestCase;

/**
 * The form of a category without its title is refused: the administrator comes back to the form of that category (it was the form of a new
 * one, and the next save made a second category), and the category is not locked for the others.
 */
final class CategoryControllerEmptyTitleTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    protected function controller(): string
    {
        return CategoryController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->user(self::ADMIN);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [self::ADMIN];
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET checked_out = ' . self::ADMIN . ", checked_out_time = '2026-01-01 00:00:00' WHERE id = " . self::CATEGORY)->execute();
    }

    public function testApplyComesBackToTheFormOfTheCategory(): void
    {
        $this->runTask('apply', self::ADMIN, ['catid' => self::CATEGORY, 'name' => '', 'task' => 'category.apply'], 'post', 'administrator');

        $this->assertOnlyMessage('COM_KUNENA_CATEGORY_MANAGER_PLEASE_SET_A_TITLE', 'error');
        $this->assertStringContainsString('layout=edit&catid=' . self::CATEGORY, (string) $this->redirect);
    }

    /**
     * "Save as Copy" went to the list of the categories, and everything which was typed was lost.
     */
    public function testSaveAsCopyComesBackToTheFormOfTheCategory(): void
    {
        $this->runTask('save2copycategory', self::ADMIN, ['catid' => self::CATEGORY, 'name' => '', 'alias' => 'typed', 'task' => 'category.save2copycategory'], 'post', 'administrator');

        $this->assertOnlyMessage('COM_KUNENA_CATEGORY_MANAGER_PLEASE_SET_A_TITLE', 'error');
        $this->assertStringContainsString('layout=edit&catid=' . self::CATEGORY, (string) $this->redirect);
    }

    public function testTheCategoryIsNotLockedForTheOthers(): void
    {
        $this->runTask('save', self::ADMIN, ['catid' => self::CATEGORY, 'name' => '', 'task' => 'category.save'], 'post', 'administrator');

        $this->assertSame([self::CATEGORY => 0], $this->column('#__kunena_categories', 'checked_out', 'id = ' . self::CATEGORY));
    }

    public function testANewCategoryStaysNew(): void
    {
        $this->runTask('apply', self::ADMIN, ['catid' => 0, 'name' => '', 'task' => 'category.apply'], 'post', 'administrator');

        $this->assertStringContainsString('layout=create', (string) $this->redirect);
    }
}
