<?php

/**
 * Kunena Component
 *
 * Regression test: a category has no get() and set(), its values are properties. Saving the order of the categories ended
 * with an error.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Controllers;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CategoryPropertyTest extends TestCase
{
    public static function controllers(): array
    {
        return [['CategoriesController'], ['CategoryController']];
    }

    #[DataProvider('controllers')]
    public function testTheValuesOfACategoryAreProperties(string $controller): void
    {
        $source = file_get_contents(__DIR__ . "/../../../src/admin/src/Controller/$controller.php");

        $this->assertDoesNotMatchRegularExpression('/\$category->(get|set)\(/', $source);
    }
}
