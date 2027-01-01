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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tables;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Tables\TableKunenaMessages;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use UnexpectedValueException;

/**
 * The text of a message has a maximum length: a few posts of several MB took all the memory of PHP on the pages and in the lists
 * which load them. A message which is longer already can still be saved, when its text does not grow.
 */
final class TableKunenaMessagesLengthTest extends UnitTestCase
{
    private mixed $categories = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        $category     = $this->createStub(KunenaCategory::class);
        $category->id = 2;
        $category->method('exists')->willReturn(true);

        $property         = new ReflectionProperty(KunenaCategoryHelper::class, '_instances');
        $this->categories = $property->getValue();
        $property->setValue(null, [2 => $category]);
    }

    protected function tearDown(): void
    {
        if ($this->categories !== null) {
            (new ReflectionProperty(KunenaCategoryHelper::class, '_instances'))->setValue(null, $this->categories);
        }

        parent::tearDown();
    }

    public static function texts(): array
    {
        $max = KunenaMessage::MAX_LENGTH;

        // text, the bytes of the saved text (null: a new message), may be saved
        return [
            'the maximum'                          => [str_repeat('a', $max), null, true],
            'the maximum with spaces around it'    => ['  ' . str_repeat('a', $max) . "\n", null, true],
            'one byte more'                        => [str_repeat('a', $max + 1), null, false],
            'several MB'                           => [str_repeat("a\n", 2000000), null, false],
            'bytes, not characters'                => [str_repeat("\u{1F600}", intdiv($max, 4) + 1), null, false],
            'an edit which makes it too long'      => [str_repeat('a', $max + 1), 20, false],
            'a long message, as it was'            => [str_repeat('a', 4000000), 4000000, true],
            'a long message which is made shorter' => [str_repeat('a', 3000000), 4000000, true],
            'a long message which grows'           => [str_repeat('a', 4000001), 4000000, false],
        ];
    }

    #[DataProvider('texts')]
    public function testTheLengthOfTheText(string $text, ?int $saved, bool $allowed): void
    {
        $table = $this->createPartialMock(TableKunenaMessages::class, ['getSavedLength']);
        $table->expects($saved === null ? $this->never() : $this->once())->method('getSavedLength')->willReturn((int) $saved);
        $table->exists($saved !== null);
        $table->catid   = 2;
        $table->subject = 'A subject';
        $table->time    = 1000;
        $table->message = $text;

        if (!$allowed) {
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionCode(400);
        }

        $this->assertTrue($table->check());
        $this->assertSame(trim($text), $table->message);
    }
}
