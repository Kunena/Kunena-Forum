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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Category;

use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Site\Controllers\UserController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;
use ReflectionProperty;

/**
 * The numbers of the topics and posts of a category on a multilingual site: they counted all the languages, and the list under them showed
 * the topics of the language of the page only.
 */
final class KunenaCategoryLanguageCountsTest extends ControllerTestCase
{
    protected function controller(): string
    {
        return UserController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $topics = [
            // language, hold, moved to, posts
            ['en-GB', 0, 0, 2], ['en-GB', 0, 0, 1], ['nl-NL', 0, 0, 5], ['nl-NL', 0, 0, 5], ['nl-NL', 0, 0, 5], ['*', 0, 0, 3],
            // Waiting, deleted, and the link of a moved topic: in no number.
            ['en-GB', 1, 0, 9], ['*', 2, 0, 9], ['*', 0, 1, 9],
        ];

        foreach ($topics as $i => [$language, $hold, $moved, $posts]) {
            $this->insertRow('#__kunena_topics', ['id' => $i + 1, 'category_id' => self::CATEGORY, 'subject' => 'T', 'language' => $language, 'hold' => $hold, 'moved_id' => $moved, 'posts' => $posts]);
        }

        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET numTopics = 6, numPosts = 21 WHERE id = ' . self::CATEGORY)->execute();
        $this->user(10);
        // The application, with a visitor.
        $this->runTask('ban', 10, [], 'wrong', 'site');
    }

    /**
     * The numbers of a category when the page lists the topics of a language (null: of all of them).
     */
    private function numbers(int $category, ?string $language): array
    {
        $this->replace(KunenaCategoryHelper::class, 'languageCounts', $language === null ? null : KunenaCategoryHelper::countOfLanguage($language));

        foreach (KunenaCategoryHelper::$_instances as $instance) {
            foreach (['_topics', '_posts', '_lastcat'] as $property) {
                (new ReflectionProperty(KunenaCategory::class, $property))->setValue($instance, false);
            }
        }

        $object = KunenaCategoryHelper::get($category);

        return [$object->getTopics(), $object->getPosts()];
    }

    public function testTheNumbersAreOfTheLanguageOfThePage(): void
    {
        $this->assertSame([3, 6], $this->numbers(self::CATEGORY, 'en-GB'));
        $this->assertSame([4, 18], $this->numbers(self::CATEGORY, 'nl-NL'));
        $this->assertSame([1, 3], $this->numbers(self::CATEGORY, 'fr-FR'));
        $this->assertSame([6, 21], $this->numbers(self::CATEGORY, null));
        // The section has the ones of its categories, a category without topics none.
        $this->assertSame([3, 6], $this->numbers(self::SECTION, 'en-GB'));
        $this->assertSame([0, 0], $this->numbers(self::OTHER_CATEGORY, 'en-GB'));
    }

    public function testTheStoredTotalsStay(): void
    {
        $this->numbers(self::CATEGORY, 'en-GB');

        $this->assertSame([6, 21], [(int) KunenaCategoryHelper::get(self::CATEGORY)->numTopics, (int) KunenaCategoryHelper::get(self::CATEGORY)->numPosts]);
    }

    /**
     * A site with one language counts nothing: the stored numbers.
     */
    public function testWithoutTheLanguageFilterNothingIsCounted(): void
    {
        $this->replace(KunenaCategoryHelper::class, 'languageCounts', false);

        $this->assertNull(KunenaCategoryHelper::getLanguageCounts());
    }

    /**
     * The delete of a category takes the topics of all languages: its question names all of them.
     */
    public function testTheQuestionBeforeADeleteNamesAllTheTopics(): void
    {
        $this->assertStringContainsString(
            '(int) $this->category->numTopics, (int) $this->category->numPosts',
            Files::read('src/site/template/aurelia/layouts/category/manage/default.php'),
        );
    }

    /**
     * Whether a category is a section needs no numbers: the forms and the modules which ask it had the topics of the forum counted.
     */
    public function testTheQuestionForASectionCountsNothing(): void
    {
        $this->numbers(self::CATEGORY, null);
        $section = KunenaCategoryHelper::get(self::SECTION);
        $counted = new ReflectionProperty(KunenaCategory::class, '_topics');
        $counted->setValue($section, false);

        $this->assertTrue($section->isSection());
        $this->assertFalse(KunenaCategoryHelper::get(self::CATEGORY)->isSection());
        $this->assertFalse($counted->getValue($section));
    }
}
