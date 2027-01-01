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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Category;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * A category whose channels are all taken away in the form shows its own topics again. The browser sends nothing for a list without
 * a choice, so the old channels stayed: the forms send an empty value with it.
 */
final class KunenaCategoryChannelsEmptyTest extends UnitTestCase
{
    public function testTheEmptyValueOfTheFormIsNoChannel(): void
    {
        $category           = (new ReflectionClass(KunenaCategory::class))->newInstanceWithoutConstructor();
        $category->channels = '4,5';
        $category->params   = new Registry();

        $category->bind(['channels' => ['', 'THIS', '7']]);
        $this->assertSame('THIS,7', $category->channels);

        $category->bind(['channels' => ['']]);
        $this->assertSame('', $category->channels);
    }

    public function testTheFormsSendTheEmptyValue(): void
    {
        foreach (['src/admin/tmpl/category/edit.php', 'src/site/template/aurelia/layouts/category/manage/default.php'] as $file) {
            $this->assertMatchesRegularExpression('~<input type="hidden" name="channels\[\]" value="" ?/><\?php echo \$this->(options|lists) ?\[\'channels\'\]~', Files::read($file));
        }
    }
}
