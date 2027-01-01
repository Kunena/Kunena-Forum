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
 * Only an installed template becomes the default: the task "Default" (publish) saved any name of letters (cid[]=nosuch, or the
 * folder of the fallback layouts "system"), and every page of the forum fell back to the template of a new install with the
 * notice of an incompatible template. (The task needs a whole site: its code is read.)
 */
final class TemplatePublishInstalledTest extends UnitTestCase
{
    public function testTheTemplateIsInstalledBeforeItIsTheDefault(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/TemplateController.php'));

        $this->assertSame(1, preg_match('/public function publish\(\): void\n    \{(.*?)\n    \}\n/s', $source, $m));

        $check = strpos($m[1], 'KunenaTemplateHelper::parseXmlFile($id)');

        $this->assertNotFalse($check, 'The template has the file of a Kunena template.');
        $this->assertLessThan(strpos($m[1], '$this->config->template = $id;'), $check, 'Checked before it is saved.');
    }

    /**
     * The default template is a setting: who may not change the settings of the forum (only "Access Administration Interface") changed it here.
     */
    public function testTheDefaultTemplateNeedsTheRightToTheSettings(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/TemplateController.php'));

        $this->assertSame(1, preg_match('/public function publish\(\): void\n    \{(.*?)\n    \}\n/s', $source, $m));

        $check = strpos($m[1], "!\$user->authorise('core.admin', 'com_kunena') && !\$user->authorise('core.options', 'com_kunena')");

        $this->assertNotFalse($check);
        $this->assertLessThan(strpos($m[1], '$this->config->template = $id;'), $check);
    }

    /**
     * A template whose folder is a link to a checkout: "Uninstall" deleted the files of the checkout.
     */
    public function testTheFilesBehindALinkAreNotDeleted(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/admin/src/Controller/TemplateController.php'));

        $this->assertSame(1, preg_match('/public function uninstall\(\): void\n    \{(.*?)\n    \}\n/s', $source, $m));

        $check = strpos($m[1], 'is_link($tpl)');

        $this->assertNotFalse($check);
        $this->assertLessThan(strpos($m[1], 'Folder::delete($tpl)'), $check);
    }
}
