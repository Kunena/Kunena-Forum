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
 * The star of the newest announcement, which is shown when none is chosen: its text said "click to show the newest one instead", and the click
 * chose this one for good.
 */
final class AnnouncementBannerStarTest extends UnitTestCase
{
    public function testTheTextOfTheStarFollowsTheChoice(): void
    {
        $code = Files::read('src/site/template/aurelia/layouts/announcement/listing/row/default.php');

        $this->assertStringContainsString("\$isChosen ? 'COM_KUNENA_ANN_BANNER_NEWEST_ACTION' : 'COM_KUNENA_ANN_BANNER_ACTION'", $code);
        $this->assertStringContainsString('KunenaConfig::getInstance()->bannerAnnouncement === (int) $announcement->id', $code);
    }
}
