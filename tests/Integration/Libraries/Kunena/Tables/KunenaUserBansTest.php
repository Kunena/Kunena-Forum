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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tables;

use Joomla\CMS\Date\Date;
use Kunena\Forum\Libraries\Tables\KunenaUserBans;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * The ban which counts now of a user or an address, and the last ban of all.
 */
final class KunenaUserBansTest extends LibraryTestCase
{
    public static function people(): array
    {
        return ['a user' => ['loadByUserid', 'userid', 20], 'an address' => ['loadByIP', 'ip', '10.0.0.7']];
    }

    private function ban(int $id, string $column, int|string $value, string $end): void
    {
        $this->insertRow('#__kunena_users_banned', ['id' => $id, $column => $value, 'blocked' => 0, 'expiration' => $end, 'created_by' => 1, 'created_time' => '2026-01-01 00:00:00', 'comments' => '[]', 'params' => '{}']);
    }

    #[DataProvider('people')]
    public function testTheLastBanWhichHasNotEnded(string $method, string $column, int|string $value): void
    {
        $table = new KunenaUserBans($this->getDBDriver());
        $later = (new Date('+1 day'))->toSql();

        $this->assertFalse($table->{$method}($value));
        $this->assertSame((string) $value, (string) $table->{$column});

        $this->ban(1, $column, $value, $later);
        $this->ban(2, $column, $value, (new Date('-1 day'))->toSql());

        $this->assertTrue($table->{$method}($value));
        $this->assertSame(1, (int) $table->id);
        $this->assertTrue($table->{$method}($value, KunenaUserBans::ANY));
        $this->assertSame(2, (int) $table->id, 'the last one, ended or not');

        $this->ban(3, $column, $value, '9999-12-31 23:59:59');
        $this->assertTrue($table->{$method}($value));
        $this->assertSame(3, (int) $table->id);
    }

    public function testAnEmptyAddressOrAGuestIsNotBanned(): void
    {
        // A ban of an address has no user, one of a user no address.
        $this->ban(1, 'ip', '10.0.0.7', '9999-12-31 23:59:59');
        $this->ban(2, 'userid', 20, '9999-12-31 23:59:59');

        $table = new KunenaUserBans($this->getDBDriver());

        $this->assertFalse($table->loadByUserid(0));
        $this->assertFalse($table->loadByIP(''));
    }

    public function testABanNeedsAUserOrAnAddress(): void
    {
        $table         = new KunenaUserBans($this->getDBDriver());
        $table->userid = 0;
        $table->ip     = '10.0.0.7';

        $this->assertTrue($table->check());

        $table->ip     = null;
        $table->userid = 999;

        $this->expectException(RuntimeException::class);
        $table->check();
    }

    public function testTheCommentsAreWrittenAsJson(): void
    {
        $table = new KunenaUserBans($this->getDBDriver());
        $table->bind(['userid' => 20, 'comments' => [['comment' => 'x']], 'params' => '{"a":1}']);

        $this->assertSame(['[{"comment":"x"}]', '{"a":1}'], [$table->comments, $table->params]);
    }
}
