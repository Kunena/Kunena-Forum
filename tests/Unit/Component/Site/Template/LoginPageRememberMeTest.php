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

/**
 * The page which asks a guest to log in had no "Remember me", which the login of the menu bar has.
 */
final class LoginPageRememberMeTest extends UnitTestCase
{
    public function testTheLoginPageHasTheBox(): void
    {
        foreach (['aurelia', 'system'] as $template) {
            $code = Files::read('src/site/template/' . $template . '/layouts/widget/login/login/login.php');

            $this->assertMatchesRegularExpression('/if \(\$login->getRememberMe\(\)\).*name="rememberme" id="klogin-remember-full" value="1".*for="klogin-remember-full".*endif/s', $code, $template);
        }
    }
    /**
     * "Show dropdown content" off: the user menu was an empty box, also without the modules for which the option hides its content, and without the logout.
     */
    public function testTheUserMenuKeepsItsModulesAndTheLogoutWithoutItsContent(): void
    {
        $code  = Files::read('src/site/template/aurelia/layouts/widget/login/logout/default.php');
        $start = strpos($code, "get('displayDropdownContent')");
        $after = strpos($code, '"Show dropdown content" off');

        $this->assertIsInt($start);
        $this->assertIsInt($after);
        $this->assertGreaterThan($start, $after);

        // Every condition which begins inside of the content ends there too.
        $content = substr($code, $start, $after - $start);
        $this->assertSame(1 + (int) preg_match_all('/\bif \(/', $content), (int) preg_match_all('/\bendif\b/', $content));

        foreach (["'kunena_logout')", "'kunena_logout_bottom')", 'id="logout-form"'] as $part) {
            $this->assertGreaterThan($after, strpos($code, $part), $part);
        }
    }

    /**
     * The box holds text, links and a form: as a "menu" without one menu item a screen reader told of an empty menu.
     */
    public function testTheUserMenuIsNoMenuOfAnApplication(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/widget/login/logout/default.php');

        $this->assertStringContainsString('id="nav-menu"', $code);
        $this->assertStringNotContainsString('role="menu"', $code);
    }
}
