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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Utilities\IpHelper;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A ban of an IP address without a user: a guest from that address writes nothing. (The ban did nothing.) Not the members: such a ban is old,
 * nobody sees it in the list of the banned users, and an address can be the one of a whole provider.
 */
final class IpBanTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    private const int MEMBER = 20;

    private const string LIFETIME = '9999-12-31 23:59:59';

    protected array $settings = ['pubWrite' => 1];

    private ?string $address = null;

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->address = $_SERVER['REMOTE_ADDR'] ?? null;
        array_map($this->user(...), [self::ADMIN, self::MEMBER, 30]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);

        if (property_exists(KunenaBan::class, 'ipBans')) {
            $this->replace(KunenaBan::class, 'ipBans', null);
        }
    }

    protected function tearDown(): void
    {
        unset($_SERVER['REMOTE_ADDR']);

        if ($this->address !== null) {
            $_SERVER['REMOTE_ADDR'] = $this->address;
        }

        parent::tearDown();
    }

    public static function bans(): array
    {
        return [
            'the address'                       => ['203.0.113.9', null, self::LIFETIME, 0, false],
            'the address, for a time'           => ['203.0.113.9', 0, '2099-01-01 00:00:00', 0, false],
            'another way to write it'           => ['2001:db8:0:0:0:0:0:7', null, self::LIFETIME, 0, false, '2001:db8::7'],
            'a ban which is over'               => ['203.0.113.9', null, '2020-01-01 00:00:00', 0, true],
            'another address'                   => ['203.0.113.8', null, self::LIFETIME, 0, true],
            'a banned user of the same address' => ['203.0.113.9', 30, self::LIFETIME, 0, true],
            'a member'                          => ['203.0.113.9', null, self::LIFETIME, self::MEMBER, true],
            'an administrator'                  => ['203.0.113.9', null, self::LIFETIME, self::ADMIN, true],
        ];
    }

    #[DataProvider('bans')]
    public function testWhoMayWrite(string $banned, ?int $of, string $until, int $userid, bool $expected, string $address = '203.0.113.9'): void
    {
        $this->insertRow('#__kunena_users_banned', [
            'id'      => 1, 'userid' => $of, 'ip' => $banned, 'blocked' => 0, 'expiration' => $until, 'created_by' => self::ADMIN,
            'created_time' => '2026-01-01 00:00:00', 'comments' => '[]', 'params' => '[]',
        ]);
        // The application and the user of a task.
        $this->runTask('post', $userid, [], 'wrong', 'site');
        $_SERVER['REMOTE_ADDR'] = $address;
        // Joomla reads the address once.
        $this->replace(IpHelper::class, 'ip', null);

        $category = KunenaCategoryHelper::get(self::CATEGORY);
        $user     = KunenaUserHelper::get($userid);

        $this->assertSame($expected, $category->isAuthorised('topic.create', $user));
        $this->assertSame($expected, $category->isAuthorised('topic.reply', $user));
        $this->assertTrue($category->isAuthorised('read', $user));
    }
}
