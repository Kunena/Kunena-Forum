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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;

/**
 * The tags of the four buttons for the alignment of a text, which both editors write, are known to the forum: [justify] was not, and the
 * post showed it as text.
 */
final class KunenaBBCodeJustifyTest extends UnitTestCase
{
    protected function setUp(): void
    {
        // As in KunenaBBCodeTableauTest: the parser is in the folder External of the library.
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }
    }

    private function html(string $bbcode): string
    {
        $parser = new BBCode(self::bare(KunenaBBCodeLibrary::class));

        return (string) preg_replace('/\s*\n\s*/', '', $parser->parse($bbcode));
    }

    public function testEachAlignmentOfTheEditorsIsShown(): void
    {
        foreach (['left', 'center', 'right', 'justify'] as $align) {
            $this->assertSame('<div class="bbcode_' . $align . '" style="text-align:' . $align . '">text</div>', $this->html("[$align]text[/$align]"));
        }
    }
}
