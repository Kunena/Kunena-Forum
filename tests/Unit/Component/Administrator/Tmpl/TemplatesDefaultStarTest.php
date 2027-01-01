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
 * The star of the default template in the list of the templates is no button: it sent the task template.unpublish, which the
 * controller does not have (a FormController), and the click gave the error page "Task [unpublish] not found". The default is
 * changed by choosing another template.
 */
final class TemplatesDefaultStarTest extends UnitTestCase
{
    public function testOnlyATemplateWhichIsNotTheDefaultHasAButton(): void
    {
        $list = Files::read('src/admin/tmpl/templates/default.php');

        $this->assertStringNotContainsString('template.unpublish', $list);
        $this->assertStringContainsString('data-kunena-item-task="template.publish"', $list);
        $this->assertFalse(method_exists('Kunena\Forum\Administrator\Controller\TemplateController', 'unpublish'), 'The controller has no task to unset the default.');
    }
}
