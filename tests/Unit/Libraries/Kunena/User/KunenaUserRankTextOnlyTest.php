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

namespace Kunena\Tests\Unit\Libraries\Kunena\User;

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;

/**
 * "Ranking images" set to "Title": the image of a rank is not shown. It was taken off the rank of the list, which all the users share, and
 * the ranks of the staff, the guests and the banned users are found by the name of their image: from the second question on they had the
 * built-in title ("Moderator") in place of the one which the administrator gave the rank.
 */
final class KunenaUserRankTextOnlyTest extends UnitTestCase
{
    private mixed $ranks = null;

    protected function setUp(): void
    {
        $this->requireJoomla();
        $this->ranks = (new ReflectionProperty(KunenaUser::class, '_ranks'))->getValue();
    }

    protected function tearDown(): void
    {
        (new ReflectionProperty(KunenaUser::class, '_ranks'))->setValue(null, $this->ranks);
    }

    public static function types(): array
    {
        return [
            'a guest'       => ['guest', 10],
            'a banned user' => ['banned', 9],
            'a blocked user' => ['blocked', 11],
            'a moderator'   => ['moderator', 8],
            'an admin'      => ['admin', 7],
        ];
    }

    #[DataProvider('types')]
    public function testTheRankIsTheSameAfterItsImageWasAskedFor(string $type, int $id): void
    {
        $ranks = [];

        foreach ([7 => 'rankadmin.svg', 8 => 'rankmod.svg', 9 => 'rankbanned.svg', 10 => 'rankguest.svg', 11 => 'rankdisabled.svg'] as $rankId => $image) {
            $ranks[$rankId] = (object) ['rankId' => $rankId, 'rankTitle' => 'Rank ' . $rankId, 'rankMin' => 0, 'rankSpecial' => 1, 'rankImage' => $image];
        }

        (new ReflectionProperty(KunenaUser::class, '_ranks'))->setValue(null, $ranks);

        $user = new class ($type) extends KunenaUser {
            public function __construct(private readonly string $type)
            {
            }

            public function getType($catid = 0, $code = false): string
            {
                return $this->type;
            }
        };
        $user->userid = 0;
        $user->rank   = 0;
        $user->posts  = 0;
        (new ReflectionProperty(KunenaUser::class, '_config'))->setValue($user, self::bare(KunenaConfig::class, ['config' => ['showRanking' => 1, 'rankImages' => 0]]));

        $this->assertSame($id, $user->getRank(0, 'id'));
        $this->assertNull($user->getRank(0, 'image'));
        $this->assertSame($id, $user->getRank(0, 'id'));
    }
}
