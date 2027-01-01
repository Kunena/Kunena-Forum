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
 * The tools which are started by a button of the toolbar have a form with one field: Enter in it sent the form with a task which does not exist.
 * The list of the tools opened as if the tool had run (Remove stored IP addresses). A default button which is disabled stops Enter.
 */
final class ToolsEnterKeyTest extends UnitTestCase
{
    public function testEnterDoesNotSendAFormWithoutItsTask(): void
    {
        $checked = [];
        $wrong = [];

        foreach (glob(\dirname(Files::path('src/admin/tmpl/tools/prune.php')) . '/*.php') as $file) {
            $code = (string) file_get_contents($file);

            if (preg_match('/name="task" value="(?!tools\.)\w+"/', $code) && preg_match('/<input[^>]*type="(text|number)"/', $code)) {
                $checked[] = basename($file, '.php');

                if (!preg_match('/<form[^>]*(?:\?>[^>]*)*>(?:(?!<button|<input[^>]*type="submit").)*<button type="submit" disabled hidden>/s', $code)) {
                    $wrong[] = basename($file, '.php');
                }
            }
        }

        $this->assertSame(['cleanupip', 'prune', 'purgerestatements'], $checked);
        $this->assertSame([], $wrong);
    }
}
