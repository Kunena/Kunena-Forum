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
 * The width of the header image of the mails (the configuration) was used in the mail of a subscription only: the one to the moderators and
 * the one of a report showed it at 560 pixels. (Their height follows the image: with a fixed one a wide banner would be stretched.)
 */
final class MailHeaderSizeTest extends UnitTestCase
{
    public function testEveryMailHasTheWidthOfTheConfiguration(): void
    {
        foreach (['aurelia', 'system'] as $template) {
            foreach (['subscription/default', 'subscription/moderator', 'report/default'] as $layout) {
                $code  = Files::read('src/site/template/' . $template . '/layouts/email/' . $layout . '.php');
                $image = substr($code, (int) strpos($code, 'ltrim($config->emailHeader,'), 900);

                $this->assertMatchesRegularExpression('/ width="<\?php echo (\(int\) )?\$config->emailHeaderSizeX/', $image, $template . '/' . $layout);
                // A height only for a mail program which does not know styles: the picture was stretched where the width of a phone is smaller.
                $this->assertSame(str_contains($image, ' height="'), str_contains($image, 'height: auto;'), $template . '/' . $layout);
                $this->assertMatchesRegularExpression('/max-width: <\?php echo (\(int\) )?\$config->emailHeaderSizeX/', $image, $template . '/' . $layout);
            }
        }
    }
}
