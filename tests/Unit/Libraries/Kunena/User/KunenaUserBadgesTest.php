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

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserBadges;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The badges of the backend (Badges): a row is used when it is complete, and its colour is never more than a colour.
 */
final class KunenaUserBadgesTest extends UnitTestCase
{
    private mixed $components = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        $this->components = (new ReflectionProperty(ComponentHelper::class, 'components'))->getValue();
    }

    protected function tearDown(): void
    {
        if ($this->components !== null) {
            (new ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, $this->components);
        }

        parent::tearDown();
    }

    private function definitions(mixed $badges): array
    {
        (new ReflectionProperty(ComponentHelper::class, 'components'))->setValue(null, ['com_kunena' => new ComponentRecord(['params' => new Registry(['badges' => $badges]), 'enabled' => 1])]);

        return array_map(static fn (object $badge): array => array_values((array) $badge), KunenaUserBadges::getDefinitions());
    }

    public function testARowWithoutATitleOrWithoutAGroupAndARankIsNoBadge(): void
    {
        $this->assertSame([['Team', '#ff0000', 8, 0], ['Expert', '#6c757d', 0, 3]], $this->definitions([
            'badges0' => ['title' => ' Team ', 'color' => '#ff0000', 'usergroup' => '8'],
            'badges1' => ['title' => 'Nobody', 'color' => '#ff0000'],
            'badges2' => ['title' => ' ', 'usergroup' => '8'],
            'badges3' => ['title' => 'Expert', 'rank' => '3'],
        ]));
        $this->assertSame([], $this->definitions([]));
    }

    public function testAnythingElseThanAColourIsTheGrey(): void
    {
        foreach (['red', '#fff', '#ff0000;background:url(x)', ''] as $color) {
            $this->assertSame('#6c757d', $this->definitions([['title' => 'A', 'rank' => 1, 'color' => $color]])[0][1], $color);
        }
    }

    public function testTheTextIsDarkOnALightBadge(): void
    {
        $this->assertSame('#000000', self::invoke(KunenaUserBadges::class, 'getTextColor', '#ffff00'));
        $this->assertSame('#ffffff', self::invoke(KunenaUserBadges::class, 'getTextColor', '#000080'));
    }

    public function testAGuestHasNoBadges(): void
    {
        $this->assertSame([], KunenaUserBadges::get(self::bare(KunenaUser::class, ['userid' => 0])));
    }
}
