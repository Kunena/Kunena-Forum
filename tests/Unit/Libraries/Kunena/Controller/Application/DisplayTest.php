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

namespace Kunena\Tests\Unit\Libraries\Kunena\Controller\Application;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A visitor of a forum for registered users only gets the 403 page with the login form of the forum below the message
 * (issue #9675), and the offline page stays as it was.
 */
final class DisplayTest extends UnitTestCase
{
    private const string FILE = 'src/libraries/kunena/src/Controller/Application/Display.php';

    /**
     * The code of one branch of execute(): from its condition to the next branch.
     */
    private function branch(string $condition, string $next): string
    {
        $source = Files::read(self::FILE);
        $start  = strpos($source, $condition);

        $this->assertNotFalse($start, 'The branch ' . $condition . ' is in execute().');

        $end = strpos($source, $next, $start + \strlen($condition));

        $this->assertNotFalse($end, 'The branch ' . $condition . ' ends with ' . $next . '.');

        return substr($source, $start, $end - $start);
    }

    private function regOnlyBranch(): string
    {
        return $this->branch('} elseif ($this->config->regOnly && !$this->me->exists() && !KunenaEmailUnsubscribe::isLink($this->input)) {', '} else {');
    }

    public function testTheRegisteredOnlyPageKeepsStatus403AndThePageLayoutOffline(): void
    {
        $branch = $this->regOnlyBranch();

        $this->assertStringContainsString('$this->setResponseStatus(403);', $branch);
        $this->assertStringContainsString("\$this->output->setLayout('offline');", $branch);
    }

    public function testTheRegisteredOnlyPageShowsTheMessageAndThenTheLoginFormInTheBodyOfTheBox(): void
    {
        $branch = $this->regOnlyBranch();

        $custom  = strpos($branch, "KunenaLayout::factory('Widget/Custom')");
        $body    = strpos($branch, "'body',");
        $message = strpos($branch, "Text::_('COM_KUNENA_LOGIN_FORUM')");
        $login   = strpos($branch, "KunenaLayout::factory('Widget/Login/Login')->setLayout('login')");

        $this->assertNotFalse($custom);
        $this->assertNotFalse($body);
        $this->assertNotFalse($message);
        $this->assertNotFalse($login);
        $this->assertLessThan($body, $custom);
        $this->assertLessThan($message, $body);
        $this->assertLessThan($login, $message);
        $this->assertStringContainsString("->set('header', Text::_('COM_KUNENA_LOGIN_NOTIFICATION'))", $branch);
        $this->assertStringNotContainsString('appendAfter(', $branch);
    }

    public function testTheLoginFormOfTheRegisteredOnlyPageDoesNotRepeatTheMessage(): void
    {
        $branch = $this->regOnlyBranch();

        $this->assertSame(1, substr_count($branch, 'COM_KUNENA_LOGIN_FORUM'));
        $this->assertStringContainsString("->setLayout('login')->set('showHeading', false)->render()", $branch);
    }

    public function testTheRegisteredOnlyPageRendersNothingElseOfTheForum(): void
    {
        $branch = $this->regOnlyBranch();

        $this->assertStringNotContainsString('$this->display()', $branch);
        $this->assertStringNotContainsString('breadcrumb', $branch);
    }

    /**
     * A refused page of a visitor without an account (a guest, the profile of a member who no longer exists): the error box says
     * why, as the one of the logged-in user does. Since the general list of reasons left the box, the guest saw only
     * "403 Forbidden".
     *
     * @since   Kunena 8.0
     */
    public function testTheRefusedPageOfAGuestSaysWhy(): void
    {
        $branch = $this->branch('} elseif (!KunenaUserHelper::get($userid)->exists()) {', '} else {');

        $this->assertStringContainsString("KunenaLayout::factory('Widget/Error')", $branch);
        $this->assertStringContainsString('->set(\'message\', $e->getMessage())', $branch);
    }

    public function testTheOfflinePageHasNoLoginForm(): void
    {
        $branch = $this->branch('if ($this->config->boardOffline && !$this->me->isAdmin()) {', '} elseif (');

        $this->assertStringContainsString('$this->setResponseStatus(503);', $branch);
        $this->assertStringContainsString("->set('header', Text::_('COM_KUNENA_FORUM_IS_OFFLINE'))", $branch);
        $this->assertStringNotContainsString('Widget/Login/Login', $branch);
    }
}
