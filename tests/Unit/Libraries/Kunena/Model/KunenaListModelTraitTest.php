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

namespace Kunena\Tests\Unit\Libraries\Kunena\Model;

use Joomla\CMS\MVC\Model\ListModel;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use RuntimeException;

/**
 * A list model of Kunena throws the errors of the database: ListModel of Joomla caught them and kept them with setError(), which
 * the views read with getErrors() (deprecated). The items and the total are read once.
 */
final class KunenaListModelTraitTest extends UnitTestCase
{
    private function model(?RuntimeException $error = null): ListModel
    {
        $model        = (new ReflectionClass(TraitListModel::class))->newInstanceWithoutConstructor();
        $model->error = $error;

        return $model;
    }

    public function testAnErrorOfTheDatabaseIsThrown(): void
    {
        $this->requireJoomla();

        $model = $this->model(new RuntimeException('Table is missing'));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Table is missing');

        $model->getItems();
    }

    public function testTheTotalThrowsTheErrorToo(): void
    {
        $this->requireJoomla();

        $this->expectException(RuntimeException::class);

        $this->model(new RuntimeException('Table is missing'))->getTotal();
    }

    public function testTheItemsAndTheTotalAreReadOnce(): void
    {
        $this->requireJoomla();

        $model = $this->model();

        $this->assertSame(['a', 'b'], $model->getItems());
        $this->assertSame(['a', 'b'], $model->getItems());
        $this->assertSame(2, $model->getTotal());
        $this->assertSame(2, $model->getTotal());
        $this->assertSame(1, $model->lists);
        $this->assertSame(1, $model->counts);
    }
}
