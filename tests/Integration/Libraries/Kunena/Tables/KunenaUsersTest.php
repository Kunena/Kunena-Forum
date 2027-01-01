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

use Kunena\Forum\Libraries\Tables\KunenaUsers;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use UnexpectedValueException;

/**
 * The row of a user: the one of Joomla and the profile of Kunena together.
 */
final class KunenaUsersTest extends LibraryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->replace(KunenaUserHelper::class, 'joomlaParams', []);
    }

    public static function profiles(): array
    {
        return ['with a profile' => [['posts' => 3]], 'without a profile' => [null]];
    }

    #[DataProvider('profiles')]
    public function testTheUserOfJoomlaIsRead(?array $profile): void
    {
        $this->user(20, $profile);

        $table = new KunenaUsers($this->getDBDriver());

        $this->assertSame($profile !== null, $table->load(20), 'it exists when it has a profile');
        $this->assertSame(['Name 20', 'user20', 'user20@example.org'], [$table->name, $table->username, $table->email]);
        // The parameters of Joomla come along: the timezone costs no query of its own.
        $this->assertSame([20 => '{"timezone":"Europe/Amsterdam"}'], (new ReflectionProperty(KunenaUserHelper::class, 'joomlaParams'))->getValue());
    }

    public function testAProfileWithoutAUserOfJoomlaIsNotLoaded(): void
    {
        $this->insertRow('#__kunena_users', ['userid' => 20, 'posts' => 3]);

        $table = new KunenaUsers($this->getDBDriver());

        $this->assertFalse($table->load(20));
        $this->assertSame(0, $table->userid);
        $this->assertFalse($table->load(0));
        $this->assertFalse($table->load(-5));
    }

    public function testAnUnknownStatusIsRefused(): void
    {
        $table         = new KunenaUsers($this->getDBDriver());
        $table->status = 3;

        $this->assertTrue($table->check());

        $table->status = 4;

        $this->expectException(UnexpectedValueException::class);
        $table->check();
    }
}
