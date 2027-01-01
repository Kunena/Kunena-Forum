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

namespace Kunena\Tests\Unit\Component\Site\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The topics of a category are those of the page which its pagination shows. The pagination takes the start of a page (start=25
 * with 20 a page is page 2, from 20; a start after the last topic is the last page), the list was read from the start of the
 * address: the topics 21-25 were on no page, 41-45 on two, and the links of the page did not follow its topics. The lists of the
 * finder (recent, user, unread) read from the start of the pagination already. (The page needs a whole site: its code is read.)
 */
final class CategoryTopicsPageStartTest extends UnitTestCase
{
    public function testTheTopicsAreReadFromTheStartOfThePagination(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/site/src/Controller/Category/Topics/CategoryTopicsDisplay.php'));

        $first      = strpos($source, 'KunenaTopicHelper::getLatestTopics($catid, $limitstart, $limit, $params);');
        $pagination = strpos($source, '$this->pagination = new KunenaPagination($this->total, $limitstart, $limit);');
        $again      = strpos($source, 'KunenaTopicHelper::getLatestTopics($catid, (int) $this->pagination->limitstart, $limit, $params);');

        $this->assertNotFalse($pagination);
        $this->assertNotFalse($again);
        $this->assertLessThan($pagination, $first);
        $this->assertLessThan($again, $pagination);
        $this->assertSame(1, substr_count($source, 'new KunenaPagination('));
    }
}
