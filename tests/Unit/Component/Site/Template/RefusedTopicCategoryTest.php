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
 * A new topic which was refused comes back with the category which was chosen: its box "post as anonymous" was the one of the category of
 * the address, hidden and not ticked, and the topic was sent again with the name of the member (anonymous-category-change.cy.js).
 */
final class RefusedTopicCategoryTest extends UnitTestCase
{
    public function testTheFormIsOfTheChosenCategory(): void
    {
        $source = Files::read('src/site/src/Controller/Topic/Form/Create/TopicFormCreateDisplay.php');

        $this->assertMatchesRegularExpression(
            '/\$chosen = KunenaCategoryHelper::get\(\(int\) \(\$saved\[\'catid\'\] \?\? 0\)\);\s+if \(\$chosen->exists\(\) && \$chosen->isAuthorised\(\'topic\.create\'\)\) \{\s+\$this->category = \$chosen;\s+\}\s+\[\$this->topic, \$this->message\] = \$this->category->newTopic\(\$saved\);/',
            $source,
        );
    }
}
