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

namespace Kunena\Tests\Unit\Plugin\Kunena\Inbox;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * "Show older entries" after a new message arrived: the last entry of the list was shown a second time. (The script of the page is read.)
 */
final class InboxOlderEntriesTest extends UnitTestCase
{
    public function testAnEntryOfTheListIsNotAddedAgain(): void
    {
        $this->assertMatchesRegularExpression(
            '/data\.items\.filter\(function \(item\) \{\s*return !append \|\| !list\.querySelector\(\'\.kinbox-row\[data-id="\' \+ Number\(item\.id\) \+ \'"\]\'\);\s*\}\)\.map\(row\)/',
            Files::read('src/plugins/plg_kunena_inbox/tmpl/inbox.php'),
        );
    }
}
