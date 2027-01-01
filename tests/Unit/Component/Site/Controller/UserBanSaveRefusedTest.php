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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * A ban which is refused (KunenaBan::save() throws the reason, the check of the table) is a message: the saves were outside of the
 * try, which was empty, so the moderator got an error page; and the user was logged out although the ban was not saved. (The
 * task needs a whole site: its code is read.)
 */
final class UserBanSaveRefusedTest extends UnitTestCase
{
    public function testARefusedBanIsAMessageAndLogsNobodyOut(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controllers/UserController.php'));

        $this->assertSame(1, preg_match('/public function ban\(\).*?\n    \}\n/s', $source, $method));
        $this->assertStringNotContainsString("try {\n        } catch", $method[0], 'No empty try.');
        $this->assertSame(1, preg_match('/try \{(.*?)\} catch \(Exception \$e\) \{\s*\$this->app->enqueueMessage\(\$e->getMessage\(\), \'error\'\);/s', $method[0], $try));
        $this->assertSame(3, substr_count($try[1], '$success = $ban->save();'), 'The three saves are in the try.');
        $this->assertMatchesRegularExpression('/if \(\$success\) \{\s*\$this->app->logout\(\$user->userid\);/', $method[0]);
    }
}
