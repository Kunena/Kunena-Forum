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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The change of the rank in a profile opens with a pencil button: the list, always open in the narrow column of Aurelia, was cut
 * off and looked like an error message (#10560). (The layouts need a whole site: their code is read.)
 */
final class ProfileRankEditTest extends UnitTestCase
{
    public static function layouts(): array
    {
        return [
            'aurelia' => ['src/site/template/aurelia/layouts/user/item/summary/default.php'],
            'agora'   => ['src/site/template/agora/layouts/user/item/summary/default.php'],
        ];
    }

    #[DataProvider('layouts')]
    public function testTheFormOfTheRankIsInAClosedDetails(string $file): void
    {
        [$attributes, $content] = $this->details($file);

        $this->assertDoesNotMatchRegularExpression('/\bopen\b/', $attributes, 'The list is closed until a click on the pencil.');
        $this->assertMatchesRegularExpression('~</summary>\s*<form [^\n]*task=changerank.*<select name="rank".*<button type="submit".*</form>\s*$~s', $content);
        $this->assertSame(1, substr_count(Files::read($file), 'task=changerank'), 'There is no second form outside the details.');
    }

    #[DataProvider('layouts')]
    public function testTheSummaryIsAPencilWithALabel(string $file): void
    {
        [, $content] = $this->details($file);
        $label       = "<?php echo \$this->escape(Text::_('COM_KUNENA_USER_RANK_CHANGE_LABEL')); ?>";

        $this->assertSame(1, preg_match('~<summary\b(.*)</summary>~s', $content, $summary));
        $this->assertStringContainsString(' title="' . $label . '"', $summary[1]);
        $this->assertStringContainsString(' aria-label="' . $label . '"', $summary[1]);
        $this->assertStringEndsWith('"><?php echo KunenaIcons::pencil(); ?>', $summary[1], 'The pencil is the only content.');
    }

    /**
     * The details element of the rank, printed only for who may change it: its attributes and its content.
     *
     * @return  array{string, string}
     */
    private function details(string $file): array
    {
        $pattern = '~<\?php if \(\$rankChoices\) : \?>\s*(?:<\?php //[^\n]*\?>\s*)?<details\b([^>]*)>(.*?)</details>\s*<\?php endif; \?>~s';

        $this->assertSame(1, preg_match($pattern, Files::read($file), $details), 'The change of the rank is in a details element.');

        return [$details[1], $details[2]];
    }
}
