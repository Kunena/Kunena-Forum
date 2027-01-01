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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * "Edit" without a chosen file goes back to the files of the template: the layout is of the view of one template, the list of the templates
 * does not have it. (The task needs a whole site: its code is read.)
 */
final class TemplateWrongFileTest extends UnitTestCase
{
    public function testTheListOfFilesIsOfTheViewOfTheTemplate(): void
    {
        $source = Files::read('src/admin/src/Controller/TemplateController.php');

        foreach (['choosescss', 'choosecss'] as $layout) {
            $this->assertStringContainsString("? \$this->baseurlTemplate . '&layout=$layout&id=' . \$templatename : \$this->baseurl;", $source);
        }

        $this->assertFileDoesNotExist(Files::path('src/admin/tmpl/templates/choosescss.php'));
    }
}
