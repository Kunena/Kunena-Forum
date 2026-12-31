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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * [hidetext], which the button "Hide text" of SCEditor wrote, was no tag of the forum: the text was shown to everyone.
 */
class KunenaBBCodeHidetextTest extends UnitTestCase
{
    public function testItIsTheTagHide(): void
    {
        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        spl_autoload_register(static function ($class) {
            $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

            if (strpos($class, 'Nbbc\\') === 0 && is_file($file)) {
                require_once $file;
            }
        });

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }

        $rules = self::bare(KunenaBBCodeLibrary::class)->default_tag_rules;

        $this->assertSame($rules['hide'], $rules['hidetext'] ?? null);
    }

    public function testTheButtonWritesTheTagHide(): void
    {
        $this->assertStringNotContainsString('[hidetext]', Files::read('src/site/template/aurelia/assets/js/sceditor.js'));
    }
}
