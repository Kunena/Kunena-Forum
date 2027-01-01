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
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The icon of a poll in the lists of the topics: with the polls switched off in the settings the topic shows none, but the lists still
 * had the icon of the older polls.
 */
final class PollIconOfTheListsTest extends UnitTestCase
{
    #[TestWith(['aurelia/layouts/topic/row/default.php'])]
    #[TestWith(['aurelia/layouts/topic/row/category.php'])]
    #[TestWith(['aurelia/layouts/topic/row/user.php'])]
    #[TestWith(['aurelia/layouts/message/row/default.php'])]
    #[TestWith(['agora/layoutsets/cards/layouts/topic/row/default.php'])]
    #[TestWith(['agora/layoutsets/dense/layouts/topic/row/default.php'])]
    public function testTheIconFollowsTheSwitchOfThePolls(string $layout): void
    {
        $this->assertMatchesRegularExpression(
            '/poll_id && \$config->pollEnabled && \$category->allowPolls\)/',
            Files::read('src/site/template/' . $layout),
        );
    }
}
