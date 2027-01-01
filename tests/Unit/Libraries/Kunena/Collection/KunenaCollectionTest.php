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

namespace Kunena\Tests\Unit\Libraries\Kunena\Collection;

use Kunena\Forum\Libraries\Collection\KunenaCollection;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The list which the finders give (the log of the moderators, the attachments): the keys are the ids of the rows.
 */
final class KunenaCollectionTest extends UnitTestCase
{
    public function testItIsAnArrayWithItsKeys(): void
    {
        $list = new KunenaCollection([7 => 'a', 3 => 'b']);

        $this->assertCount(2, $list);
        $this->assertSame([7 => 'a', 3 => 'b'], iterator_to_array($list));
        $this->assertSame(['a', 'b'], [$list->first(), $list->last()]);
        $this->assertTrue(isset($list[3]));
        $this->assertFalse(isset($list[4]));

        $list[] = 'c';
        unset($list[7]);

        $this->assertSame([3 => 'b', 8 => 'c'], $list->all());
    }

    public function testAnEmptyListHasNoFirstAndNoLast(): void
    {
        $list = new KunenaCollection();

        $this->assertNull($list->first());
        $this->assertNull($list->last());
        $this->assertSame([], $list->map(static fn ($value) => $value)->all());
    }

    public function testAFilterAndAMapMakeANewListWithTheSameKeys(): void
    {
        $list = new KunenaCollection([7 => 1, 3 => 2]);

        $this->assertSame([3 => 2], $list->filter(static fn (int $value): bool => $value > 1)->all());
        $this->assertSame([7 => '7:1', 3 => '3:2'], $list->map(static fn (int $value, int $key): string => "$key:$value")->all());
        $this->assertSame([7 => 1, 3 => 2], $list->all());

        $seen = [];

        $this->assertSame($list, $list->each(static function (int $value) use (&$seen): void {
            $seen[] = $value;
        }));
        $this->assertSame([1, 2], $seen);
    }
}
