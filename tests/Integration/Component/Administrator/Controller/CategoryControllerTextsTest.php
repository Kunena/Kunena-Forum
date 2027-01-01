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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Kunena\Forum\Administrator\Controller\CategoryController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The texts of a category are stored as they were typed: each one was filtered with its own value as the name of the filter, so "Int"
 * became 0, and a text lost all between a "<" and the next ">".
 */
final class CategoryControllerTextsTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    protected function controller(): string
    {
        return CategoryController::class;
    }

    private function save(array $values): array
    {
        $this->user(self::ADMIN);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [self::ADMIN];
        $this->runTask('apply', self::ADMIN, $values + ['task' => 'category.apply', 'catid' => self::CATEGORY, 'parentid' => self::SECTION,
            'name' => 'Category', 'alias' => '2-category', 'accesstype' => 'joomla.level', 'published' => 1], 'post', 'administrator');

        return $this->fetchAll('SELECT name, description, headerdesc, topictemplate FROM #__kunena_categories WHERE id = ' . self::CATEGORY)[0];
    }

    #[TestWith(['Prices < 100 euro'])]
    #[TestWith(['I <3 cats'])]
    #[TestWith(['Type &lt;b&gt; here'])]
    #[TestWith(['Int'])]
    #[TestWith(['Array'])]
    #[TestWith(['Boolean'])]
    public function testTheTextsStayAsTheyWereTyped(string $text): void
    {
        $this->assertSame(
            ['name' => 'Category', 'description' => $text, 'headerdesc' => $text, 'topictemplate' => $text],
            $this->save(['description' => $text, 'headerdesc' => $text, 'topictemplate' => $text]),
        );
    }

    #[TestWith(['Array', 'Array'])]
    #[TestWith(['Boolean', 'Boolean'])]
    // A name has no tags.
    #[TestWith(['<b>News</b>', 'News'])]
    public function testTheNameIsAText(string $name, string $stored): void
    {
        $this->assertSame($stored, $this->save(['name' => $name])['name']);
    }
}
