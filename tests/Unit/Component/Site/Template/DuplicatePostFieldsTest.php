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
 * A post which was sent twice is ignored the second time: its text is posted already, and is not for the next form of a reply.
 */
final class DuplicatePostFieldsTest extends UnitTestCase
{
    public function testTheFieldsOfAnIgnoredDuplicateAreForgotten(): void
    {
        $this->assertMatchesRegularExpression(
            '/COM_KUNENA_POST_DUPLICATE_IGNORED[^}]*setUserState\(\'com_kunena\.postfields\', null\);[^}]*\{\$category->id\}/',
            Files::read('src/site/src/Controllers/TopicController.php'),
        );
    }
}
