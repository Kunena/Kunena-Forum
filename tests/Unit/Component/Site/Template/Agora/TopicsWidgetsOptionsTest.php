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

namespace Kunena\Tests\Unit\Component\Site\Template\Agora;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Agora shows who is online and the statistics under the lists of topics (Recent Topics and its modes), each one with an option of
 * the template which is No by default: the page and the one of the layout Dense left both blocks out, which the index has.
 */
final class TopicsWidgetsOptionsTest extends UnitTestCase
{
    public function testTheOptionsAreNoByDefault(): void
    {
        $xml = simplexml_load_string(Files::read('src/site/template/agora/config/config.xml'));

        foreach (['topicsWhoIsOnline', 'topicsStatistics'] as $name) {
            $fields = $xml->xpath('//fieldset[@name="COM_KUNENA_TEMPLATE_TAB_FEATURES"]/field[@name="' . $name . '"]');

            $this->assertCount(1, $fields, $name);
            $this->assertSame('0', (string) $fields[0]['default'], $name);
        }
    }

    public static function pages(): array
    {
        return [
            'Agora' => ['src/site/template/agora/pages/topics/default/default.php'],
            'Dense' => ['src/site/template/agora/layoutsets/dense/pages/topics/default/default.php'],
        ];
    }

    #[DataProvider('pages')]
    public function testThePageShowsTheWidgetsByTheirOptions(string $path): void
    {
        $page = Files::read($path);

        $this->assertStringContainsString("->get('topicsWhoIsOnline', 0)", $page);
        $this->assertStringContainsString("->get('topicsStatistics', 0)", $page);

        $whoIsOnline = strpos($page, "subRequest('Widget/WhoIsOnline')");
        $statistics  = strpos($page, "subRequest('Widget/Statistics')");

        $this->assertNotFalse($whoIsOnline);
        $this->assertNotFalse($statistics);
        $this->assertLessThan($statistics, $whoIsOnline, 'Who is online comes before the statistics, as on the index');
        // A block with the space above them: the list ends without a margin and the blocks have no top margin.
        $this->assertStringContainsString('<div class="agora-topics-widgets">', $page);
    }

    public function testDenseShowsTheWidgetsUnderTheColumns(): void
    {
        $page = Files::read('src/site/template/agora/layoutsets/dense/pages/topics/default/default.php');

        // The closing of .agora-list-columns, the last </div> at the start of a line.
        $this->assertGreaterThan(strrpos($page, "\n</div>\n"), strpos($page, "subRequest('Widget/WhoIsOnline')"));
        $this->assertGreaterThan(strpos($page, '</aside>'), strpos($page, "subRequest('Widget/WhoIsOnline')"));
    }

    public function testTheBlockOfTheWidgetsHasTheSpaceOfASection(): void
    {
        $scss = Files::read('src/site/template/agora/assets/scss/lists.scss');

        $this->assertMatchesRegularExpression('/\.agora-topics-widgets \{\s*margin-top: var\(--agora-gap-section\);/', $scss);
    }

    public function testThePageNoLongerLeavesTheWidgetsOut(): void
    {
        $page = Files::read('src/site/template/agora/pages/topics/default/default.php');

        $this->assertStringNotContainsString('shows who is online and the statistics only on the', $page);
    }
}
