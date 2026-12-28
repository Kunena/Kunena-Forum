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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The page which asks a guest to log in had no "Remember me", which the login of the menu bar has.
 */
class LoginPageRememberMeTest extends UnitTestCase
{
    public function testTheLoginPageHasTheBox(): void
    {
        foreach (['aurelia', 'system'] as $template) {
            $code = Files::read('src/site/template/' . $template . '/layouts/widget/login/login/login.php');

            $this->assertMatchesRegularExpression('/if \(\$login->getRememberMe\(\)\).*name="rememberme" id="klogin-remember-full" value="1".*for="klogin-remember-full".*endif/s', $code, $template);
        }
    }
}
