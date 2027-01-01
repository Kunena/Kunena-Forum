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

namespace Kunena\Tests\Unit\Component\Api\Controller;

use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A filter of the API which is no id (filter[topic]=abc, 0, -3, or a list) gives an empty list: it was cast to 0 (or a list to 1), so
 * the answer was the list of the whole forum (or of the topic 1) as if it were the filtered one. (The lists need the database:
 * their code is read.)
 */
final class ApiFilterInvalidTest extends UnitTestCase
{
    public static function filters(): array
    {
        return [
            'the posts of a topic'      => ['Posts', 'topic', 'PostsModel', '$topicId !== 0'],
            'the topics of a category'  => ['Topics', 'category', 'TopicsModel', '$category !== 0'],
        ];
    }

    #[DataProvider('filters')]
    public function testAFilterWhichIsNoIdGivesNothing(string $controller, string $name, string $model, string $condition): void
    {
        $source = Files::read('src/api/src/Controller/' . $controller . 'Controller.php');

        $this->assertStringContainsString('$id    = \is_scalar($value) && ctype_digit((string) $value) ? (int) $value : 0;', $source);
        $this->assertStringContainsString("\$this->modelState->set('filter." . $name . "', \$id > 0 ? \$id : -1);", $source);

        // The model gives nothing for -1, as for a topic or a category which the user may not read.
        $this->assertStringContainsString('if (' . $condition . ') {', Files::read('src/api/src/Model/' . $model . '.php'));
    }

    /**
     * The categories below another one: 0 is a value there (the sections), a text or a list is none and gives nothing.
     */
    public function testAParentWhichIsNoIdGivesNoCategories(): void
    {
        $source = Files::read('src/api/src/Controller/CategoriesController.php');

        $this->assertStringContainsString("\$this->modelState->set('filter.parent', \is_scalar(\$value) && ctype_digit((string) \$value) ? (int) \$value : -1);", $source);
    }
}
