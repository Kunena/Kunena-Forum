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

namespace Kunena\Tests\Integration\Component;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\Exception\ExecutionFailureException;
use Joomla\Database\Mysqli\MysqliDriver;

/**
 * The database of the tests, of which one query fails (a deadlock, a connection which is lost).
 */
class FailingQueryDriver extends MysqliDriver
{
    /**
     * The query which fails, a regular expression.
     */
    public string $pattern = '';

    /**
     * Which of the queries with that pattern fails.
     */
    public int $at = 1;

    /**
     * How many of them fail, one after the other.
     */
    public int $times = 1;

    public int $seen = 0;

    /**
     * As after a real deadlock: the server has undone the whole transaction, and what is stored after it is stored on its own.
     */
    public bool $undone = false;

    /**
     * A driver of the same database, in the container of Joomla.
     */
    public static function install(DatabaseDriver $driver): self
    {
        $failing = new self($driver->options);
        // It connects now, not in the middle of a request.
        $failing->setQuery('SELECT 1')->loadResult();

        foreach (['DatabaseDriver', DatabaseInterface::class] as $name) {
            Factory::getContainer()->share($name, static fn (): self => $failing);
        }

        return $failing;
    }

    public function execute()
    {
        if ($this->pattern !== '' && preg_match($this->pattern, (string) $this->sql)) {
            $this->seen++;

            if ($this->seen >= $this->at && $this->seen < $this->at + $this->times) {
                if ($this->undone) {
                    $this->connection->rollback();
                }

                throw new ExecutionFailureException((string) $this->sql, 'Deadlock found when trying to get lock', 1213);
            }
        }

        return parent::execute();
    }
}
