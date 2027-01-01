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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The boxes of the tools "Recount" and "Synchronise users", the file of a new template and the choice of a CSS file: the text beside the
 * field is its label. The labels were empty (or named no field), so a click on the text did nothing and a screen reader said only "box".
 */
final class ToolLabelsTest extends UnitTestCase
{
    #[DataProvider('forms')]
    public function testEveryFieldHasALabelWithAText(string $file, int $fields): void
    {
        $source = Files::read('src/admin/tmpl/' . $file . '.php');

        preg_match_all('/<input\b(?=[^>]*type="(?:checkbox|radio|file)")(?:[^>]|(?<=\?)>)*? id="((?:[^"<]|<\?php.*?\?>)+)"/s', $source, $ids);

        $this->assertCount($fields, $ids[1]);

        foreach ($ids[1] as $id) {
            $this->assertMatchesRegularExpression('/<label for="' . preg_quote($id, '/') . '">\s*<\?php echo /', $source, $id);
        }

        $this->assertDoesNotMatchRegularExpression('/<label[^>]*>\s*(?:<input[^>]*>\s*)?<\/label>/', $source);
    }

    public static function forms(): array
    {
        return [
            'recount'     => ['tools/recount', 4],
            'syncusers'   => ['tools/syncusers', 4],
            'addnew'      => ['template/addnew', 1],
            'choosecss'   => ['template/choosecss', 1],
            'choosescss'  => ['template/choosescss', 1],
        ];
    }
}
