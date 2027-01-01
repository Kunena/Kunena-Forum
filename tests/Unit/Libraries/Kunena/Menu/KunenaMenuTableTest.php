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

namespace Kunena\Tests\Unit\Libraries\Kunena\Menu;

use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Menu\KunenaMenuTable;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The menu table throws the reason which the table of Joomla gives (instead of getError() of Joomla, deprecated).
 */
final class KunenaMenuTableTest extends UnitTestCase
{
    private function table(bool $check): KunenaMenuTable
    {
        $table = self::getStubBuilder(KunenaMenuTable::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['bind', 'check', 'store'])
            ->getStub();
        $table->method('bind')->willReturn(true);
        $table->method('check')->willReturnCallback(static function () use ($table, $check): bool {
            if (!$check) {
                $table->setError('Another menu item has the same alias');
            }

            return $check;
        });
        $table->method('store')->willReturn(true);

        return $table;
    }

    public function testARefusalIsThrownWithTheReasonOfJoomla(): void
    {
        $this->requireJoomla();

        $this->expectException(KunenaException::class);
        $this->expectExceptionMessage('Another menu item has the same alias');

        $this->table(false)->storeOrFail(['alias' => 'forum']);
    }

    public function testAStoredItemThrowsNothing(): void
    {
        $this->requireJoomla();

        $table = $this->table(true);
        $table->storeOrFail(['alias' => 'forum']);

        $this->addToAssertionCount(1);
    }

    public function testTheReasonOfAnEarlierRefusalIsNotThrownAgain(): void
    {
        $this->requireJoomla();

        $table = self::getStubBuilder(KunenaMenuTable::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['bind', 'check', 'store'])
            ->getStub();
        $table->method('bind')->willReturn(true);
        $table->method('check')->willReturn(true);
        $table->method('store')->willReturnCallback(static function () use ($table): bool {
            static $calls = 0;

            if (++$calls === 1) {
                $table->setError('First refusal');

                return false;
            }

            return true;
        });

        try {
            $table->storeOrFail();
            $this->fail('The first store was refused.');
        } catch (KunenaException $e) {
            $this->assertSame('First refusal', $e->getMessage());
        }

        $table->storeOrFail();
        $this->addToAssertionCount(1);
    }
}
