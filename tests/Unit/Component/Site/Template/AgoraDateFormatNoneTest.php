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

use FilesystemIterator;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * With the date format "None" (postDateFormat 'none') the Dense and Columns layout sets of Agora showed no date, as the other
 * layouts do: the link to the last post of a Dense row had the empty date as its only text (an invisible link on a phone and in the
 * last-post column), and the topic of Columns showed "Topic started" alone and "Topic started on  by X". (Layouts: their code is
 * read.)
 */
final class AgoraDateFormatNoneTest extends UnitTestCase
{
    public function testTheDenseRowLinksTheLastPostWithAText(): void
    {
        $source = Files::read('src/site/template/agora/layoutsets/dense/layouts/topic/row/default.php');

        $this->assertStringContainsString("\$config->postDateFormat != 'none' ? \$topic->getLastPostTime()->toKunena('config_postDateFormat') : Text::_('COM_KUNENA_GEN_LAST_POST')", $source);
        $this->assertStringNotContainsString("getTopicLink(\$topic, 'last', \$topic->getLastPostTime()", $source);
    }

    /**
     * The list of the App home page and the pane of topics of Chat: "Name · " with nothing after the dot.
     */
    public function testNoSeparatorBeforeAnEmptyDate(): void
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(\dirname(__DIR__, 5) . '/src/site/template/agora/layoutsets', FilesystemIterator::SKIP_DOTS));
        $found    = 0;

        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all("/(.{0,60})' · ' \\. \\\$\\w+->get\\w*Time\\(\\)->toKunena\\('config_postDateFormat'\\)/u", file_get_contents($file->getPathname()), $matches);

            foreach ($matches[1] as $before) {
                $found++;
                $this->assertStringContainsString("!= 'none' ?", $before, $file->getPathname());
            }
        }

        $this->assertGreaterThanOrEqual(2, $found);
    }

    public function testTheColumnsTopicShowsNoEmptyDate(): void
    {
        $source = Files::read('src/site/template/agora/layoutsets/columns/layouts/topic/item/default.php');

        foreach (["getFirstPostTime()->toKunena('config_postDateFormat')", "getLastPostTime()->toKunena('config_postDateFormat')"] as $date) {
            $offset = 0;

            while (($position = strpos($source, $date, $offset)) !== false) {
                $before = substr($source, 0, $position);
                $this->assertGreaterThan(
                    (int) strrpos($before, 'endif;'),
                    (int) strrpos($before, "postDateFormat != 'none'"),
                    $date . ' at ' . $position . ' is not inside a check of the date format',
                );
                $offset = $position + 1;
            }
        }
    }
}
