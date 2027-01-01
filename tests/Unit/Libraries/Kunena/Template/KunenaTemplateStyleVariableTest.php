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

namespace Kunena\Tests\Unit\Libraries\Kunena\Template;

use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A template sets a style variable to any value its settings can have. Only a whole number was accepted: a colour stopped the
 * page with a TypeError.
 */
final class KunenaTemplateStyleVariableTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();
    }

    public static function values(): array
    {
        return [
            'a colour'       => ['#5388b4'],
            'a size'         => ['12px'],
            'a whole number' => [12],
            'a fraction'     => [1.5],
        ];
    }

    #[DataProvider('values')]
    public function testAStyleVariableKeepsItsValue(string|int|float $value): void
    {
        $template = self::bare(KunenaTemplate::class);

        $this->assertSame($value, $template->setStyleVariable('styleTest', $value));
        $this->assertSame((string) $value, $template->getStyleVariable('styleTest'));
        $this->assertSame(['styleTest' => $value], $template->getStyleVariables());
    }
}
