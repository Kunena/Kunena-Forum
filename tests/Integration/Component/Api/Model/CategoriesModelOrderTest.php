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

namespace Kunena\Tests\Integration\Component\Api\Model;

use Kunena\Forum\Api\Model\CategoriesModel;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionMethod;

/**
 * The list of the categories of the API comes in the order of the forum: the categories of all sections were mixed, by their number
 * within their own section.
 */
final class CategoriesModelOrderTest extends ControllerTestCase
{
    protected function controller(): string
    {
        // The request which asks the list.
        return (new class () {
            public static array $ids = [];

            protected ?string $redirect = null;

            public function categories(): void
            {
                $model = new class () extends CategoriesModel {
                    public function __construct()
                    {
                        // Without the factory of the component.
                        $this->__state_set = true;
                    }
                };

                self::$ids = array_map(static fn (object $category): int => (int) $category->id, (new ReflectionMethod($model, 'load'))->invoke($model, 0, 20)[0]);
            }
        })::class;
    }

    public function testEachCategoryIsBelowItsSection(): void
    {
        $this->insertRows('#__kunena_categories', [
            ['id' => 9, 'parentid' => 0, 'name' => 'Second section', 'alias' => '9-second', 'ordering' => 2] + self::category(),
            ['id' => 8, 'parentid' => 9, 'name' => 'Alpha', 'alias' => '8-alpha', 'ordering' => 1] + self::category(),
            // Below the closed category: the reader of it does not see its parent.
            ['id' => 23, 'parentid' => self::CLOSED_CATEGORY, 'name' => 'Open', 'alias' => '23-open', 'ordering' => 1] + self::category(),
        ]);

        $this->runTask('categories', 0, [], '', 'site');

        $this->assertSame([self::SECTION, self::CATEGORY, self::OTHER_CATEGORY, 23, 9, 8], $this->controller()::$ids);
    }
}
