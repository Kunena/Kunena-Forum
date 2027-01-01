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

namespace Kunena\Tests\Unit\Component\Site\Layout\Topic;

use Joomla\CMS\HTML\Helpers\Select;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The titles in the list of topics of the moderation form are escaped once: by the list of Joomla.
 */
final class TopicModerateOptionsTest extends UnitTestCase
{
    public function testTheTitlesAreGivenToTheListAsTheyAre(): void
    {
        $source = Files::read('src/site/src/Layout/Topic/TopicModerate.php');

        $this->assertSame(1, preg_match_all('/HTMLHelper::_\(\'select\.option\', \$topic->id, ([^\n]+)\);/', $source, $texts));
        $this->assertStringContainsString('$topic->subject', $texts[1][0]);
        $this->assertStringNotContainsString('escape', $texts[1][0]);
        $this->assertStringNotContainsString('htmlspecialchars', $texts[1][0]);
    }

    public function testTheListOfJoomlaEscapesATitleOnce(): void
    {
        $this->requireJoomla();

        $title = 'Don\'t use <b> & "quotes"';
        $list  = Select::options([Select::option(5, $title)]);

        $this->assertStringContainsString('>' . htmlspecialchars($title, ENT_COMPAT, 'UTF-8') . '</option>', $list);
        $this->assertStringNotContainsString('<b>', $list);
    }

    /**
     * On a multilingual site the list had only the topics of the language of the page.
     */
    public function testTheTopicsOfEveryLanguageAreInTheList(): void
    {
        $source = Files::read('src/site/src/Layout/Topic/TopicModerate.php');
        $call   = strpos($source, 'KunenaTopicHelper::getLatestTopics($this->category->id, 0, 30, $params)');

        $this->assertIsInt($call);
        $this->assertMatchesRegularExpression("/'language'\s*=> 'all'/", substr($source, 0, $call));
    }

    /**
     * The topics of another category, which is chosen on the page: links of moved topics and topics in the trash were offered as a target, which is always refused,
     * and the topics of another language were missing.
     */
    public function testAnotherCategoryGivesTheSameKindOfTopics(): void
    {
        $code = Files::read('src/site/src/Controller/Application/Category/Raw/CategoryDisplay.php');

        $this->assertStringContainsString("KunenaTopicHelper::getLatestTopics(\$category->id, 0, 30, ['orderby' => 'tt.last_post_time DESC', 'language' => 'all'])", $code);
        $this->assertStringNotContainsString('$model->getTopics()', $code);
    }
}
