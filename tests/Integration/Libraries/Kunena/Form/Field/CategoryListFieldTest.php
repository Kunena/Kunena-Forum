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

namespace Kunena\Tests\Integration\Libraries\Kunena\Form\Field;

use Joomla\CMS\HTML\HTMLHelper;
use Kunena\Forum\Administrator\Controller\CategoriesController;
use Kunena\Forum\Libraries\Form\Field\CategoryListField;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use SimpleXMLElement;

/**
 * The field of the categories in the configuration (RSS excluded, latest category): a chosen category which is not published at the moment
 * had no option, so the browser did not send it, and the next save of the configuration lost it.
 */
class CategoryListFieldTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return CategoriesController::class;
    }

    public function testAChosenCategoryWhichIsNotPublishedStaysInTheList(): void
    {
        // The list gives the published ones.
        HTMLHelper::register('kunenaforum.categorylist', static fn (): array => [(object) ['value' => 2, 'text' => 'Published']]);

        HTMLHelper::register('select.option', static fn ($value, $text): object => (object) ['value' => $value, 'text' => $text]);

        $unpublished       = $this->createStub(KunenaCategory::class);
        $unpublished->id   = 3;
        $unpublished->name = 'Closed for now';
        $unpublished->method('exists')->willReturn(true);
        $this->replace(KunenaCategoryHelper::class, '_instances', [3 => $unpublished]);

        try {
            $field = (new ReflectionClass(CategoryListField::class))->newInstanceWithoutConstructor();
            (new ReflectionProperty($field, 'element'))->setValue($field, new SimpleXMLElement('<field/>'));
            (new ReflectionProperty($field, 'value'))->setValue($field, ['2', '3', '99999999', '0']);
            $options = (new ReflectionMethod($field, 'getOptions'))->invoke($field);
        } finally {
            HTMLHelper::unregister('kunenaforum.categorylist');
            HTMLHelper::unregister('select.option');
        }

        $this->assertSame([2, 3], array_map(static fn ($option): int => (int) $option->value, $options));
        $this->assertStringContainsString('Closed for now', $options[1]->text);
    }
}
