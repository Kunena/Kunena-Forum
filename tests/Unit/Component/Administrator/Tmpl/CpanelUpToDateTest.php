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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The dashboard says "Up to date" only when it knows: an administrator who may not see the updates of Joomla (the group
 * Administrator has no right to its installer) read it while an update waited.
 */
final class CpanelUpToDateTest extends UnitTestCase
{
    /**
     * The pill of the updates, as the page prints it for an answer of CpanelController::getUpdateInfo() (the page itself needs the backend).
     */
    private static function pill(mixed $updateInfo): string
    {
        preg_match('#<div class="kd-hero__status">(.*?)</div>#s', Files::read('src/admin/tmpl/cpanel/default.php'), $m);

        $page = new class () {
            public function run(string $code, mixed $updateInfo): string
            {
                $hasUpdate = false;
                ob_start();
                eval('use Joomla\CMS\Language\Text; ?>' . $code);

                return (string) ob_get_clean();
            }
        };

        return $page->run($m[1], $updateInfo);
    }

    public function testWhoMayNotSeeTheUpdatesIsNotToldThatThereAreNone(): void
    {
        $this->requireJoomla();

        $this->assertStringNotContainsString('kd-pill', self::pill(null), 'No right to know.');
        $this->assertStringNotContainsString('kd-pill', self::pill(false), 'The updates are turned off.');
        $this->assertStringContainsString('kd-pill--ok', self::pill(true));
        $this->assertStringContainsString('kd-pill--ok', self::pill((object) ['version' => '0', 'addons' => 0]));
    }
}
