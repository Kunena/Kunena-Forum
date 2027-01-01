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

namespace Kunena\Tests\Integration\Component\Administrator\Model;

use Joomla\CMS\Factory;
use Kunena\Forum\Administrator\Controller\CategoriesController;
use Kunena\Forum\Administrator\Model\CategoriesModel;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The list of the categories of the backend with the filter of a category which was deleted (the session keeps it): it had one empty row.
 */
final class CategoriesModelGoneCategoryTest extends ControllerTestCase
{
    protected array $superUsers = [10];

    protected function controller(): string
    {
        return CategoriesController::class;
    }

    /**
     * The ids of the list, and the filter afterwards.
     */
    private function listOf(int $category, int $start = 0, int $limit = 0, ?string $direction = 'asc'): array
    {
        $this->user(10);
        $this->runTask('publish', 10, [], 'wrong', 'administrator');

        $model = (new ReflectionClass(CategoriesModel::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty($model, 'app'))->setValue($model, Factory::$application);
        (new ReflectionProperty($model, 'me'))->setValue($model, KunenaUserHelper::getMyself());
        (new ReflectionProperty($model, '__state_set'))->setValue($model, true);
        $model->setState('list.ordering', 'ordering');
        $model->setState('list.direction', $direction);
        $model->setState('filter.category', (string) $category);
        $model->setState('list.start', $start);
        $model->setState('list.limit', $limit);

        $ids = array_map(static fn (KunenaCategory $row): int => (int) $row->id, array_values($model->getAdminCategories()));

        return [$ids, $model->getState('filter.category')];
    }

    public function testTheFilterOfAGoneCategoryIsNone(): void
    {
        $this->assertSame([[self::SECTION, self::CATEGORY, self::OTHER_CATEGORY, self::CLOSED_CATEGORY], ''], $this->listOf(99999999));
    }

    public function testAPageBeyondTheEndIsTheLastPage(): void
    {
        $this->assertSame([self::CLOSED_CATEGORY], $this->listOf(0, 60, 3)[0]);
    }

    public function testAPageOfTheListStays(): void
    {
        $this->assertSame([self::OTHER_CATEGORY, self::CLOSED_CATEGORY], $this->listOf(0, 2, 2)[0]);
    }

    public function testTheFilterOfACategoryStays(): void
    {
        $this->assertSame([[self::SECTION, self::OTHER_CATEGORY], '3'], $this->listOf(self::OTHER_CATEGORY));
    }
    /**
     * A request with only the length of the list (list[limit]=20) has no direction: the categories were in the opposite order.
     */
    public function testWithoutADirectionTheOrderIsAscending(): void
    {
        $this->assertSame([self::SECTION, self::CATEGORY, self::OTHER_CATEGORY, self::CLOSED_CATEGORY], $this->listOf(0, 0, 0, null)[0]);
    }
    public function testDescendingTurnsTheListAround(): void
    {
        $this->assertSame([self::SECTION, self::CLOSED_CATEGORY, self::OTHER_CATEGORY, self::CATEGORY], $this->listOf(0, 0, 0, 'desc')[0]);
    }
}
