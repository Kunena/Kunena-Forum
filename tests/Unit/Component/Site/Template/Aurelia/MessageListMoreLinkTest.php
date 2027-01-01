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

namespace Kunena\Tests\Unit\Component\Site\Template\Aurelia;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The lists of posts of a profile end with "More", the link to the whole list, as the lists of topics: only the readers with the
 * actions of a moderator had it. (The layout needs a whole site: its code is read.)
 */
final class MessageListMoreLinkTest extends UnitTestCase
{
    public function testTheLinkDoesNotDependOnTheActions(): void
    {
        $source  = Files::read('src/site/template/aurelia/layouts/message/list/default.php');
        $footer  = substr($source, strpos($source, '<tfoot>'));
        $actions = strpos($footer, '<?php if (!empty($this->actions)) : ?>');

        $this->assertStringContainsString('if (!empty($this->actions) || !empty($this->moreUri)) : ?>', $footer);

        // The actions themselves stay for those who have them.
        $this->assertNotFalse($actions);
        $this->assertGreaterThan(strpos($footer, "Text::_('COM_KUNENA_MORE')"), $actions);
        $this->assertGreaterThan($actions, strpos($footer, "'select.genericlist', \$this->actions"));
    }
}
