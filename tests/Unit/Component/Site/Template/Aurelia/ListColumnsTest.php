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
 * The cells of a list stand under their heading. (The layouts need a whole site: their code is read.)
 */
final class ListColumnsTest extends UnitTestCase
{
    /**
     * A phone hides the cells with the date and the id of an announcement, but it kept the headings: the titles stood under "Date".
     */
    public function testAPhoneHidesTheHeadingsOfTheHiddenCellsOfTheAnnouncements(): void
    {
        $row     = Files::read('src/site/template/aurelia/layouts/announcement/listing/row/default.php');
        $heading = Files::read('src/site/template/aurelia/layouts/announcement/listing/default.php');

        foreach (['created' => 'COM_KUNENA_ANN_DATE', 'id' => 'COM_KUNENA_ANN_ID'] as $field => $key) {
            $this->assertMatchesRegularExpression('/<td class="[^"]*d-none d-md-table-cell">\s*<\?php echo \$announcement->displayField\(\'' . $field . "'/", $row);
            $this->assertMatchesRegularExpression('/<th scope="col" class="[^"]*d-none d-md-table-cell">\s*<\?php echo Text::_\(\'' . $key . '\'\)/', $heading);
        }
    }

    /**
     * A category without a topic had one cell less: its box stood under the last post, not under the box which selects all.
     */
    public function testACategoryWithoutATopicHasAllColumns(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/category/list/row/default.php');

        $this->assertMatchesRegularExpression('/<td colspan="2">\s*<\?php echo Text::_\(\'COM_KUNENA_NO_POSTS\'\)/', $source);
    }

    /**
     * A phone hides the heading of the numbers of the members, but it kept the numbers: they stood under "Username", the names beside it.
     */
    public function testAPhoneHidesTheNumbersOfTheMembersWithTheirHeading(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/user/list/default.php');

        $this->assertMatchesRegularExpression('/<th scope="col" class="[^"]*d-none d-md-table-cell">\s*<a href="#forumbottom"/', $source);
        $this->assertMatchesRegularExpression('/<td class="[^"]*d-none d-md-table-cell">\s*<\?php echo \+\+\$i;/', $source);
    }

    /**
     * The box which selects all is shown on a phone, the heading of the subjects was not: the box stood above the subjects.
     */
    public function testAPhoneKeepsTheHeadingOfTheSubjectsWithTheBoxWhichSelectsAll(): void
    {
        foreach (['topic/list' => 'actions', 'message/list' => 'actions', 'category/item' => 'topicActions'] as $layout => $actions) {
            $source = Files::read('src/site/template/aurelia/layouts/' . $layout . '/default.php');

            $this->assertStringContainsString(
                '<th scope="col"<?php echo empty($this->' . $actions . ') ? \' class="d-none d-md-table-cell"\' : \'\'; ?>><?php echo Text::_(\'COM_KUNENA_GEN_SUBJECT\')',
                $source,
                $layout,
            );
        }
    }

    /**
     * The arrow "Go to top" in the foot of a list: its target was in the head of the table, which a phone and the cards of Agora do not show, so
     * nothing happened.
     */
    public function testTheTargetOfTheArrowToTheTopIsNotInTheTable(): void
    {
        foreach (['agora/layouts/topic/list', 'aurelia/layouts/topic/list', 'aurelia/layouts/category/item', 'aurelia/layouts/message/list', 'aurelia/layouts/user/list'] as $layout) {
            $this->assertMatchesRegularExpression('~<a id="(?:forumtop|<\?php echo \$ids\[\'top\'\]; \?>)"></a>\s*<table ~', Files::read("src/site/template/$layout/default.php"), $layout);
        }
    }
}
