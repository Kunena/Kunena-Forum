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

namespace Kunena\Tests\Unit\Component\Administrator\View;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * What cannot be undone asks first, as the other deletes of the backend: the files of the attachments, the folder of a template, and all the
 * settings of a template ("Restore") went at one click. (A toolbar needs a site: its code is read.)
 */
final class DeletesAskFirstTest extends UnitTestCase
{
    public static function buttons(): array
    {
        return [
            'the attachments'            => ['Attachments', 'attachments.delete'],
            'uninstall a template'       => ['Templates', 'template.uninstall'],
            'the settings of a template' => ['Template', 'template.restore'],
        ];
    }

    #[DataProvider('buttons')]
    public function testTheButtonAsksFirst(string $view, string $task): void
    {
        $this->assertMatchesRegularExpression(
            "/confirmButton\\([^;]*'" . preg_quote($task) . "'[^;]*->message\\('\\w+'\\)|deleteList\\('\\w+', '" . preg_quote($task) . "'/",
            Files::read("src/admin/src/View/$view/HtmlView.php"),
        );
    }
}
