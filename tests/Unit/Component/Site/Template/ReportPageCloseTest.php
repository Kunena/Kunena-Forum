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
 * The button Close of the page of a report leads back to the post: it closed a dialog, which this page does not have. (The layout needs a
 * whole site: its code is read.)
 */
final class ReportPageCloseTest extends UnitTestCase
{
    public function testThePageHasALinkAndTheDialogItsButton(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/topic/report/default.php');

        $this->assertMatchesRegularExpression(
            '/if \(Factory::getApplication\(\)->getInput\(\)->getCmd\(\'layout\'\) === \'report\'\) : \?>.*<a [^>]*href=.*else : \?>.*formmethod="dialog"/s',
            $code,
        );
        // The layout escapes the address: getUrl() gives it not escaped (it was escaped twice, "&amp;amp;").
        $this->assertStringContainsString('$this->escape($this->message ? $this->message->getUrl(null, false) : $this->topic->getUrl(null, false))', $code);
    }
}
