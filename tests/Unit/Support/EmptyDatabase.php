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

namespace Kunena\Tests\Unit\Support;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Mysqli\MysqliDriver;
use Joomla\Database\Mysqli\MysqliQuery;
use Joomla\DI\Container;
use stdClass;

/**
 * A database without a server and without rows, for a unit test of code which reads something on its way to what is tested.
 * Without it such a test read the database of the Joomla installation of the tests, and failed where that has none (the CI).
 */
class EmptyDatabase extends MysqliDriver
{
    public $name = 'mysqli';

    public function __construct()
    {
    }

    public function __destruct()
    {
    }

    /**
     * Use this database from now on.
     *
     * @return  ?Container  The container until now, to set it back in Factory::$container after the test.
     */
    public static function install(): ?Container
    {
        $saved     = Factory::$container;
        $db        = new self();
        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): EmptyDatabase => $db);
        $container->alias('DatabaseDriver', DatabaseInterface::class);
        Factory::$container = $container;

        return $saved;
    }

    public function createQuery(): MysqliQuery
    {
        return new MysqliQuery($this);
    }

    public function getPrefix()
    {
        return 'jos_';
    }

    public function escape($text, $extra = false)
    {
        return addslashes((string) $text);
    }

    public function setQuery($query, $offset = 0, $limit = 0)
    {
        return $this;
    }

    public function execute()
    {
        return true;
    }

    public function getTableColumns($table, $typeOnly = true)
    {
        // The key of the table of the users: a table without any column is an error for Joomla.
        return ['userid' => (object) ['Field' => 'userid', 'Type' => 'int', 'Default' => '0', 'Key' => 'PRI']];
    }

    public function loadResult()
    {
        return null;
    }

    public function loadObject($class = stdClass::class)
    {
        return null;
    }

    public function loadObjectList($key = '', $class = stdClass::class)
    {
        return [];
    }

    public function loadAssoc()
    {
        return null;
    }

    public function loadAssocList($key = null, $column = null)
    {
        return [];
    }
}
