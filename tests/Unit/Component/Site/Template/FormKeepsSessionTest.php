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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The forms in which a longer text is written keep the session (the script "keepalive" of Joomla). Without it the token of the form was
 * refused after a pause longer than the session, and the text was gone: the quick reply had it only on a page with the login module.
 * (The layouts need a whole site: their code is read.)
 */
final class FormKeepsSessionTest extends UnitTestCase
{
    public static function forms(): array
    {
        return [
            ['aurelia/layouts/topic/edit/default.php'],
            ['aurelia/layouts/message/edit/quickreply.php'],
            ['aurelia/layouts/message/edit/full.php'],
            ['aurelia/layouts/user/edit/default.php'],
            ['aurelia/layouts/announcement/edit/default.php'],
            ['agora/layouts/announcement/edit/default.php'],
        ];
    }

    #[DataProvider('forms')]
    public function testTheFormKeepsTheSession(string $layout): void
    {
        $this->assertStringContainsString("HTMLHelper::_('behavior.keepalive');", Files::read('src/site/template/' . $layout));
    }
}
