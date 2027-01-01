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
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The labels of the form of an announcement: each names its field. In Aurelia five of them named the box around the field, so a click
 * on the label did nothing and a screen reader did not name the field (and two boxes had the same id).
 */
final class AnnouncementFormLabelsTest extends UnitTestCase
{
    #[DataProvider('templates')]
    public function testEveryLabelNamesAField(string $template): void
    {
        $source = Files::read('src/site/template/' . $template . '/layouts/announcement/edit/default.php');

        foreach (['title', 'short', 'long'] as $id) {
            $this->assertStringContainsString('for="ann-' . $id . '"', $source);
            $this->assertMatchesRegularExpression("/displayInput\\('\\w+', '[^']*id=\"ann-" . $id . '"/', $source);
        }

        foreach (['showdate', 'publish'] as $id) {
            $this->assertStringContainsString('for="ann-' . $id . '"', $source);
            $this->assertMatchesRegularExpression("/displayInput\\('\\w+', '[^']*', 'ann-" . $id . "'\\)/", $source);
        }

        $this->assertDoesNotMatchRegularExpression('/<div[^>]*id="ann-(title|short|long|showdate|publish)"/', $source);
    }

    public static function templates(): array
    {
        return ['aurelia' => ['aurelia'], 'agora' => ['agora']];
    }
}
