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

namespace Kunena\Tests\Unit\Component\Administrator\Controller;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The controllers of the categories call only methods which a category has: Publish and Unpublish of a category and Save Order of
 * the list called get() and set(), which KunenaCategory does not have (no magic __call either), and stopped with "Call to undefined
 * method". (The tasks need a whole site: their code is read.)
 */
final class CategoryMethodsExistTest extends UnitTestCase
{
    public static function controllers(): array
    {
        return [
            'category'   => ['src/admin/src/Controller/CategoryController.php'],
            'categories' => ['src/admin/src/Controller/CategoriesController.php'],
        ];
    }

    #[DataProvider('controllers')]
    public function testTheMethodsCalledOnACategoryExist(string $file): void
    {
        $this->requireJoomla();

        preg_match_all('/\$category->(\w+)\(/', Files::read($file), $calls);

        $this->assertNotEmpty($calls[1], "$file calls no method of a category.");

        foreach (array_unique($calls[1]) as $method) {
            $this->assertTrue(method_exists(KunenaCategory::class, $method), "$file calls KunenaCategory::$method(), which does not exist.");
        }
    }
}
