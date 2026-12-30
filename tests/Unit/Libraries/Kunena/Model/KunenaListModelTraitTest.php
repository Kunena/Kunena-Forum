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

namespace Kunena\Tests\Unit\Libraries\Kunena\Model;

use Joomla\CMS\MVC\Model\ListModel;
use Kunena\Forum\Libraries\Model\KunenaListModelTrait;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;
use RuntimeException;

/**
 * A list model of Kunena throws the errors of the database: ListModel of Joomla caught them and kept them with setError(), which
 * the views read with getErrors() (deprecated). The items and the total are read once.
 */
class KunenaListModelTraitTest extends UnitTestCase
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

/**
 * A list model of the test: its list and its count without a database (or with the error of the test).
 */
class TraitListModel extends ListModel
{
    use KunenaListModelTrait;

    public ?RuntimeException $error = null;

    public int $lists = 0;

    public int $counts = 0;

    protected function getStoreId($id = '')
    {
        return 'test:' . $id;
    }

    protected function _getListQuery()
    {
        return 'SELECT 1';
    }

    public function getStart()
    {
        return 0;
    }

    public function getState($property = null, $default = null)
    {
        return $default;
    }

    protected function _getList($query, $limitstart = 0, $limit = 0)
    {
        if ($this->error instanceof \RuntimeException) {
            throw $this->error;
        }

        $this->lists++;

        return ['a', 'b'];
    }

    protected function _getListCount($query)
    {
        if ($this->error instanceof \RuntimeException) {
            throw $this->error;
        }

        $this->counts++;

        return 2;
    }
}
