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

namespace Kunena\Tests\Unit\Component\Site\Controller\Topic\Listing;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The unread topics of one category without the filter bar (the template option "ajaxTopicList" off): the list was that of the whole
 * forum, as the category was read only with the filters of the bar.
 */
class ListDisplayCategoryTest extends UnitTestCase
{
    public function testTheCategoryIsReadWithoutTheFilterBar(): void
    {
        $code = Files::read('src/site/src/Controller/Topic/Listing/ListDisplay.php');

        $this->assertLessThan(strpos($code, "params->get('ajaxTopicList'"), strpos($code, 'filterByCategories(KunenaCategoryHelper::getCategories([$catid]'));
    }
}
