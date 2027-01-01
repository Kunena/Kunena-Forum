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

use Joomla\CMS\Uri\Uri;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The filter of the moderation log stays on the page of the log. A form which is sent with GET loses the parameters of its address:
 * on a site without search engine friendly addresses the filter and the button Reset opened the home page of the site.
 */
final class ModerationLogFilterAddressTest extends UnitTestCase
{
    public function testTheOtherParametersOfTheAddressStay(): void
    {
        $this->requireJoomla();

        $source = Files::read('src/site/template/aurelia/layouts/topic/modlog/default.php');

        // The head of the layout which makes the addresses, run for the address of a site without friendly addresses.
        $this->assertSame(1, preg_match('/^\$base\b.*?(?=\n\n)/ms', $source, $code));

        $uri = new Uri('http://example.org/index.php?option=com_kunena&view=topic&layout=modlog&Itemid=5&fop=LOG_TOPIC_LOCK&fuser=a%26b&start=20');
        $run = static function (string $code) use ($uri): array {
            $keep = null;
            $resetUrl = null;
            $base = null;
            eval(str_replace('Uri::getInstance()', '$uri', $code));

            return [$base, $keep, $resetUrl];
        };

        [$base, $keep, $resetUrl] = $run($code[0]);

        $this->assertSame('http://example.org/index.php', $base);
        $this->assertSame(['option' => 'com_kunena', 'view' => 'topic', 'layout' => 'modlog', 'Itemid' => '5'], $keep);
        $this->assertSame('http://example.org/index.php?option=com_kunena&view=topic&layout=modlog&Itemid=5', $resetUrl);
    }

    public function testTheFormAndTheButtonResetUseThem(): void
    {
        $source = Files::read('src/site/template/aurelia/layouts/topic/modlog/default.php');

        $this->assertMatchesRegularExpression('/<form [^\n]*id="kmodlog-filter"[^\n]*>\s*<\?php foreach \(\$keep as \$name => \$value\) : \?>\s*<input type="hidden"/', $source);
        $this->assertStringContainsString('<a href="<?php echo $this->escape($resetUrl); ?>" class="btn btn-sm btn-outline-secondary" data-kmodlog-reset>', $source);
    }
}
