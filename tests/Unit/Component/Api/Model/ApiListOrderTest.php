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

namespace Kunena\Tests\Unit\Component\Api\Model;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The lists of the API (posts, topics) have the id after the time in their order: items of the same second came in another order
 * with each query (imports, merges, fast replies), so walking the pages gave an item twice and skipped another. (The lists need the
 * database: their code is read.)
 */
final class ApiListOrderTest extends UnitTestCase
{
    public function testTheOrderIsStable(): void
    {
        $posts  = Files::read('src/api/src/Model/PostsModel.php');
        $topics = Files::read('src/api/src/Model/TopicsModel.php');

        $this->assertStringContainsString("\$finder->order('time', 1)->order('id', 1);", $posts);
        $this->assertStringContainsString("\$finder->order('time', -1)->order('id', -1);", $posts);
        $this->assertStringContainsString("\$finder->order('last_post_time', -1)->order('id', -1)", $topics);
    }
}
