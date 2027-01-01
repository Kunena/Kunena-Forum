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
 * A category with topics is not saved as a section ("Top level"): a section shows no topics, and the repair of the diagnostics deletes them.
 */
final class CategoryControllerToSectionTest extends ControllerTestCase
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
    }

    private function saveAtTheTop(): void
    {
        $this->runTask('save', self::ADMIN, ['catid' => self::CATEGORY, 'name' => 'New name', 'parentid' => '0', 'task' => 'category.save'], 'post', 'administrator');
        $this->assertSame([self::CATEGORY => 'New name'], array_column($this->fetchAll('SELECT id, name FROM #__kunena_categories WHERE id = ' . self::CATEGORY), 'name', 'id'));
    }

    public function testACategoryWithATopicInTheTrashKeepsItsParent(): void
    {
        $this->insertRow('#__kunena_topics', ['id' => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 2]);
        $this->saveAtTheTop();

        $this->assertSame([self::CATEGORY => self::SECTION], $this->column('#__kunena_categories', 'parentid', 'id = ' . self::CATEGORY));
        $this->assertStringContainsString('COM_KUNENA_TOOLS_CATMERGE_SECTIONS', json_encode($this->messages));
    }

    public function testAnEmptyCategoryBecomesASection(): void
    {
        $this->saveAtTheTop();

        $this->assertSame([self::CATEGORY => 0], $this->column('#__kunena_categories', 'parentid', 'id = ' . self::CATEGORY));
    }
}
