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

namespace Kunena\Tests\Integration\Libraries\Kunena\User;

use Exception;
use Joomla\Database\QueryMonitorInterface;
use Kunena\Forum\Libraries\User\KunenaUserFollow;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Libraries\User\KunenaUserIgnore;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A double click on "Follow" or "Ignore": the other request stores the row between the check and the insert of this one, and the user read
 * "Duplicate entry ..." although it was done.
 */
final class KunenaUserFollowTwiceTest extends LibraryTestCase
{
    protected array $settings = ['enableFollow' => 1, 'enableIgnore' => 1];

    public static function lists(): array
    {
        return [
            'follow' => ['#__kunena_user_follow', 'followed_id', [KunenaUserFollow::class, 'follow']],
            'ignore' => ['#__kunena_user_ignore', 'ignored_id', [KunenaUserIgnore::class, 'ignore']],
        ];
    }

    #[DataProvider('lists')]
    public function testAnotherRequestWhichWasFasterIsNoError(string $table, string $column, callable $put): void
    {
        $this->user(20);
        $this->user(30);
        $this->replace(KunenaUserFollow::class, 'lists', []);
        $this->replace(KunenaUserIgnore::class, 'lists', []);

        $driver = $this->getDBDriver();
        $driver->setMonitor(new readonly class ($driver->getConnection(), $driver->replacePrefix($table), $column) implements QueryMonitorInterface {
            public function __construct(private object $connection, private string $table, private string $column)
            {
            }

            public function startQuery(string $sql, ?array $boundParams = null): void
            {
                if (stripos($sql, 'INSERT') !== false) {
                    $this->connection->query("INSERT INTO $this->table (user_id, $this->column, created_time) VALUES (20, 30, 1)");
                }
            }

            public function stopQuery(): void
            {
            }
        });

        try {
            $done = $put(KunenaUserHelper::get(20), KunenaUserHelper::get(30));
        } catch (Exception $e) {
            $done = $e->getMessage();
        } finally {
            $driver->setMonitor(null);
        }

        $this->assertTrue($done);
        $this->assertCount(1, $this->fetchAll("SELECT user_id FROM $table"));
    }
}
