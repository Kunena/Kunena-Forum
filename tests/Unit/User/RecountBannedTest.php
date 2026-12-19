<?php

/**
 * Kunena Component
 *
 * @package  Kunena.Tests
 * @license  https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\User;

use Joomla\CMS\Factory;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class RecountBannedTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRecountTakesTheLatestBanOfEachUser(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The PDO SQLite extension is required.');
        }

        \defined('_JEXEC') || \define('_JEXEC', 1);
        require_once __DIR__ . '/fixtures/recount_banned_stubs.php';
        require_once __DIR__ . '/../../../src/libraries/kunena/src/User/KunenaUserHelper.php';

        $newQuery = static fn () => new class () {
            private array $parts = [];

            public function __call($name, $arguments)
            {
                $this->parts[$name] = $arguments[0];

                return $this;
            }

            public function __toString(): string
            {
                $sql = '';

                foreach (['update', 'set', 'select', 'from', 'where'] as $name) {
                    if (isset($this->parts[$name])) {
                        $sql .= ($sql === '' ? '' : ' ') . strtoupper($name) . ' ' . $this->parts[$name];
                    }
                }

                return $sql;
            }
        };
        $database = new class ($newQuery) {
            public bool $executed = false;
            public string $query = '';

            public function __construct(private \Closure $newQuery)
            {
            }

            public function createQuery()
            {
                return ($this->newQuery)();
            }

            public function quoteName($name, $alias = null)
            {
                $quoted = implode('.', array_map(static fn ($part) => '`' . $part . '`', explode('.', $name)));

                return $alias === null ? $quoted : $quoted . ' AS `' . $alias . '`';
            }

            public function setQuery($query)
            {
                $this->query = (string) $query;
            }

            public function execute()
            {
                $this->executed = true;
            }

            public function getAffectedRows()
            {
                return 2;
            }
        };
        Factory::$database = $database;

        $this->assertSame(2, KunenaUserHelper::recountBanned());
        $this->assertTrue($database->executed);
        $this->assertStringNotContainsString('JOIN', $database->query, 'An update joined to a derived table fails on MariaDB 10.11 (issue #10344).');

        $sqlite = new \PDO('sqlite::memory:');
        $sqlite->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $sqlite->exec('CREATE TABLE `#__kunena_users` (`userid` INTEGER, `banned` INTEGER)');
        $sqlite->exec('CREATE TABLE `#__kunena_users_banned` (`userid` INTEGER, `expiration` INTEGER)');
        $sqlite->exec('INSERT INTO `#__kunena_users` VALUES (1, 0), (2, 0), (3, 50)');
        $sqlite->exec('INSERT INTO `#__kunena_users_banned` VALUES (1, 100), (1, 300), (2, 200)');

        // SQLite takes no alias before the column which is set.
        $sqlite->exec(str_replace('SET `u`.`banned`', 'SET `banned`', $database->query));

        $this->assertSame(
            [['userid' => 1, 'banned' => 300], ['userid' => 2, 'banned' => 200], ['userid' => 3, 'banned' => 50]],
            $sqlite->query('SELECT `userid`, `banned` FROM `#__kunena_users` ORDER BY `userid`')->fetchAll(\PDO::FETCH_ASSOC),
            'The latest ban counts, and a user without a ban is left alone.'
        );
    }
}
