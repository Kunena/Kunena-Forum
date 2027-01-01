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

namespace Kunena\Tests\Unit\Plugin\Kunena\Reports;

use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Plugin\Kunena\Reports\Extension\Reports;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * The report of a post quotes it, and is a post itself: with the quote of a long post it is longer than a post may be. The quote is
 * cut, else a long post could not be reported in the category of the reports, nor be held by its reports.
 */
final class ReportsLongPostTest extends UnitTestCase
{
    /**
     * In a process of its own: the class of this checkout, not the one of the plugin which is installed in Joomla.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheQuoteOfALongPostIsCut(): void
    {
        $this->requireJoomla();

        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_kunena_reports/src/Extension/Reports.php';

        $this->assertSame('A post', Reports::cutQuote('A post', 500));

        // With room for the line above a second report and for the line which says that the post is held.
        $quote = Reports::cutQuote(str_repeat("\u{1F600}", intdiv(KunenaMessage::MAX_LENGTH, 4)), 500);
        $this->assertSame(KunenaMessage::MAX_LENGTH - 3500, \strlen($quote) + (KunenaMessage::MAX_LENGTH - 3500) % 4);
        $this->assertTrue(mb_check_encoding($quote, 'UTF-8'));

        $this->assertSame('', Reports::cutQuote('A post', KunenaMessage::MAX_LENGTH));
    }
}
