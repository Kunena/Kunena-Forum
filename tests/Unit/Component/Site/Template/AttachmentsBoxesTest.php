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
 * The bin of one file in the list of the attachments of a user: the script of Joomla (listItemTask) clears cb0, cb1... up to the first box
 * which is missing. The boxes began at cb1 (cb31 on the second page), so the bin deleted every ticked file too.
 */
final class AttachmentsBoxesTest extends UnitTestCase
{
    public function testTheBoxesAreNumberedFromZero(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/user/attachments/default.php');

        $this->assertSame(1, preg_match('/grid\.id\', \$(\w+), /', $code, $match));
        $this->assertStringContainsString('data-kunena-item="cb<?php echo $' . $match[1] . '; ?>"', $code);
        $this->assertMatchesRegularExpression('/\$' . $match[1] . '\s*= 0;/', $code);
        $this->assertStringContainsString('$' . $match[1] . '++;', $code);
    }

    /**
     * A file which may not be deleted (the list of a banned user) has the cells of the two columns too: the others moved under wrong headings.
     */
    public function testEveryRowHasTheCellsOfTheHeadings(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/user/attachments/default.php');

        $this->assertSame(2, preg_match_all('/if \(\$mayDelete\) :\s+\?>\s+<th /', $code));
        $this->assertMatchesRegularExpression('/if \(\$mayDelete\) :\s+\?>\s+<td /', $code);
        $this->assertMatchesRegularExpression('/elseif \(\$mayDelete\) : \?>\s+<td><\/td>/', $code);
    }

    /**
     * The task (UserController::delfile()) leaves the file of a message which the user may edit no more: such a file has no box and no bin. (The layout
     * needs a site: its code is read.)
     */
    public function testAFileOfAMessageWhichMayNotBeEditedHasNoBox(): void
    {
        $this->assertStringContainsString('$attachment->isAuthorised(\'delete\') && (!$message->exists() || $message->isAuthorised(\'edit\'))', file_get_contents(\dirname(__DIR__, 5) . '/src/site/template/aurelia/layouts/user/attachments/default.php'));
    }

    /**
     * The whole name of a file was only in the dialog of its bin: a file without a bin had its short name alone.
     */
    public function testTheWholeNameIsToldWithoutTheBin(): void
    {
        $this->assertStringContainsString('<td title="<?php echo $attachment->getFilename(); ?>">', file_get_contents(\dirname(__DIR__, 5) . '/src/site/template/aurelia/layouts/user/attachments/default.php'));
    }
}
