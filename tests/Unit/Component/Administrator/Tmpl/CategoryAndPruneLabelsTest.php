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

namespace Kunena\Tests\Unit\Component\Administrator\Tmpl;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The form of a category and the tool "Prune": the text beside a list is its label. It was plain text, so a screen reader said only the
 * chosen value ("Yes") of the lists, and not what they set.
 */
final class CategoryAndPruneLabelsTest extends UnitTestCase
{
    public function testTheTextsOfTheCategoryFormAreLabels(): void
    {
        $source = Files::read('src/admin/tmpl/category/edit.php');
        $model  = Files::read('src/admin/src/Model/CategoriesModel.php');

        foreach (['parentid', 'published', 'locked', 'review', 'allowAnonymous', 'postAnonymous', 'allowPolls', 'channels', 'topicOrdering', 'iconset', 'allowRatings', 'params[display][index][parent]', 'params[display][index][children]'] as $name) {
            // The id of a list of Joomla is its name without the brackets.
            $this->assertStringContainsString("'" . $name . ($name === 'channels' ? '[]' : '') . "'", $model, $name);
            $this->assertStringContainsString('<label for="' . str_replace(['[', ']'], '', $name) . '"><?php echo Text::_(', $source, $name);
        }

        $this->assertStringContainsString('<label for="jform_aliases"><?php echo Text::_(', $source);
        $this->assertStringContainsString('<label for="accesstype"><?php echo Text::_(', $source);
    }

    public function testTheTextsOfThePruneToolAreLabels(): void
    {
        $source = Files::read('src/admin/tmpl/tools/prune.php');

        foreach (['trashDelete', 'PruneSelectCats', 'controlOptions', 'keepsticky'] as $id) {
            $this->assertStringContainsString('<label for="' . $id . '"><?php echo Text::_(', $source);
        }
    }
    /**
     * The icon of a category has 50 characters in the database: a longer one was an error of the database, and the category was not saved.
     */
    public function testTheIconIsNoLongerThanItsColumn(): void
    {
        $this->assertMatchesRegularExpression('/`icon`\s+varchar\(50\)/', Files::read('src/admin/sql/install/mysql/create_tables.utf8.sql'));
        $this->assertStringContainsString('name="icon" maxlength="50"', Files::read('src/admin/tmpl/category/edit.php'));
    }
}
