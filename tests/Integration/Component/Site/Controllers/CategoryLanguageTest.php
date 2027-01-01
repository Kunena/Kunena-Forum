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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Closure;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\Registry\Registry;
use Kunena\Forum\Administrator\Controller\CategoryController;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageFinder;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Language\KunenaMultilanguage;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\Tools\KunenaCategoryTransfer;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * The language of the categories and of their topics, on a site with three languages.
 */
final class CategoryLanguageTest extends ControllerTestCase
{
    public static ?Closure $do = null;

    protected function controller(): string
    {
        return (new class () {
            protected ?string $redirect = null;

            public function go(): void
            {
                (CategoryLanguageTest::$do)();
            }
        })::class;
    }

    protected function tearDown(): void
    {
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__languages')->execute();

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        $db = $this->getDBDriver();
        $db->setQuery('CREATE TABLE IF NOT EXISTS #__languages (lang_id int, lang_code varchar(7), title varchar(50), published int)')->execute();
        $db->setQuery('DELETE FROM #__languages')->execute();
        $db->setQuery("INSERT INTO #__languages VALUES (1, 'en-GB', 'English', 1), (2, 'nl-NL', 'Nederlands', 1), (3, 'fr-FR', 'Francais', 1)")->execute();
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(10);
        $this->user(11);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 10, 'category_id' => 0, 'role' => 2, 'params' => '']);
        $this->superUsers = [10];
        $this->replace(KunenaMultilanguage::class, 'enabled', true);
    }

    /**
     * @param   array<string, int|string>  $request
     */
    private function on(string $tag, int $userid, Closure $do, array $request = []): void
    {
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('transliterate')->willReturnArgument(0);
        $language->method('getTag')->willReturn($tag);
        Factory::$language = $language;
        $this->replace(KunenaCategoryHelper::class, 'languageCounts', false);
        self::$do = $do;
        $this->runTask('go', $userid, $request, $request !== [] ? 'post' : '', 'site');
    }

    private function topic(int $id, int $category, string $language, int $posts = 1, array $more = []): void
    {
        $first = $id * 100;
        $this->insertRow('#__kunena_topics', $more + [
            'id' => $id, 'category_id' => $category, 'subject' => "Topic $id", 'hold' => 0, 'posts' => $posts, 'language' => $language,
            'first_post_id' => $first, 'first_post_time' => time() - 5000 + $id, 'first_post_userid' => 10,
            'last_post_id' => $first + $posts - 1, 'last_post_time' => time() - 5000 + $id + $posts - 1, 'last_post_userid' => 10,
        ]);

        for ($i = 0; $i < $posts; $i++) {
            $this->insertRow('#__kunena_messages', ['id' => $first + $i, 'parent' => $i ? $first : 0, 'thread' => $id, 'catid' => $category, 'userid' => 10,
                'subject' => "Topic $id", 'name' => 'Name', 'time' => time() - 5000 + $id + $i, 'hold' => $more['hold'] ?? 0, 'ip' => '', 'notified' => 1]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $first + $i, 'message' => 'Text']);
        }
    }

    private function language(int $category, string $language): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET language = '$language' WHERE id = $category")->execute();
    }

    /**
     * A category of one language gets another one (in the form of the category).
     */
    public function testTheTopicsOfACategoryWhichChangesItsLanguageStayInItsList(): void
    {
        $this->language(self::CATEGORY, 'nl-NL');
        $this->topic(1, self::CATEGORY, 'nl-NL');
        $this->on('nl-NL', 10, static function (): void {
            (new CategoryController(['base_path' => JPATH_ROOT . '/administrator/components/com_kunena']))->saveCategory();
        }, ['catid' => 2, 'parentid' => 1, 'name' => 'Category', 'alias' => '2-category', 'language' => 'en-GB']);
        $this->assertSame('en-GB', $this->fetchAll('SELECT language FROM #__kunena_categories WHERE id = 2')[0]['language'], json_encode($this->messages));
        $seen = [];

        foreach (['en-GB', 'nl-NL', 'fr-FR'] as $tag) {
            $this->on($tag, 11, static function () use (&$seen, $tag): void {
                [$seen[$tag]] = KunenaTopicHelper::getLatestTopics(2, 0, 20);
            });
        }

        $this->assertSame(1, array_sum($seen), json_encode($seen));
    }
    /**
     * The recent posts: those of the French topics were in the list of an English page, not in its feed.
     */
    public function testTheRecentPostsAreOfTheLanguageOfThePage(): void
    {
        $this->topic(1, self::CATEGORY, 'en-GB');
        $this->topic(2, self::CATEGORY, '*');
        $this->topic(3, self::CATEGORY, 'fr-FR');
        $seen = [];

        foreach (['en-GB', 'fr-FR'] as $tag) {
            $this->on($tag, 11, static function () use (&$seen, $tag): void {
                $finder     = (new KunenaMessageFinder())->filterByHold([0])->filterByLanguage()->filterByUserAccess(KunenaUserHelper::getMyself());
                $seen[$tag] = array_map(static fn ($message): int => (int) $message->thread, array_values($finder->order('id', 1)->find()));
                sort($seen[$tag]);
            });
        }

        $this->assertSame(['en-GB' => [1, 2], 'fr-FR' => [2, 3]], $seen);
        // The list needs a whole site: its code is read.
        $source = Files::read('src/site/src/Controller/Message/Listing/Recent/MessageListingRecentDisplay.php');
        $this->assertMatchesRegularExpression('/filterOutAuthors\([^\n]+\n[^\n]*\n\s*\$finder->filterByLanguage\(\);/', $source);
    }
    /**
     * The last post of a category, beside the numbers of its topics: the newest topic is French, and an English page named it.
     */
    public function testTheLastTopicIsOfTheLanguageOfThePage(): void
    {
        $this->topic(1, self::CATEGORY, 'en-GB');
        $this->topic(2, self::CATEGORY, '*');
        $this->topic(3, self::CATEGORY, 'fr-FR');
        $this->topic(4, self::OTHER_CATEGORY, 'fr-FR');

        foreach ([self::CATEGORY => 3, self::OTHER_CATEGORY => 4] as $category => $last) {
            $this->getDBDriver()->setQuery("UPDATE #__kunena_categories c, #__kunena_topics t SET c.last_topic_id = t.id, c.last_post_id = t.last_post_id, c.last_post_time = t.last_post_time, c.numTopics = 1, c.numPosts = 1 WHERE c.id = $category AND t.id = $last")->execute();
        }

        $seen = [];

        foreach (['en-GB', 'nl-NL', 'fr-FR'] as $tag) {
            $this->on($tag, 11, static function () use (&$seen, $tag): void {
                $seen[$tag] = array_map(static fn (int $id): int => (int) KunenaCategoryHelper::get($id)->getLastTopic()->id, [self::SECTION, self::CATEGORY, self::OTHER_CATEGORY]);
            });
        }

        $this->assertSame(['en-GB' => [2, 2, 0], 'nl-NL' => [2, 2, 0], 'fr-FR' => [4, 3, 4]], $seen);
        // The lists of all languages, and a site with one language: the last topic of the category.
        $this->on('en-GB', 11, static function () use (&$seen): void {
            $seen = (int) KunenaCategoryHelper::get(self::SECTION)->getLastTopic()->id;
        }, ['flang' => 'all']);
        $this->assertSame(4, $seen);
    }
    /**
     * The "moved" link left by a move into a category of one language.
     */
    public function testTheLinkOfAMovedTopicIsShownWhereItOpens(): void
    {
        $this->language(self::OTHER_CATEGORY, 'nl-NL');
        $this->topic(1, self::CATEGORY, '*');
        $this->on('nl-NL', 10, static function (): void {
            KunenaTopicHelper::get(1)->move(KunenaCategoryHelper::get(3), false, true);
        });
        $seen = [];

        foreach (['en-GB', 'nl-NL'] as $tag) {
            $this->on($tag, 11, static function () use (&$seen, $tag): void {
                [$total, $topics] = KunenaTopicHelper::getLatestTopics(2, 0, 20, ['moved' => 1]);
                $seen[$tag]       = [$total, array_values(array_map(static fn ($t): bool => $t->getTopic()->isAuthorised('read'), $topics))];
            });
        }

        $this->assertSame(['en-GB' => [0, []], 'nl-NL' => [1, [true]]], $seen);
    }
    /**
     * The category without an alias: its alias is made from its own name, whatever page saved it.
     */
    public function testTheAliasIsNotMadeFromTheTranslation(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET alias = '' WHERE id = 2")->execute();
        $this->getDBDriver()->setQuery('DELETE FROM #__kunena_aliases WHERE item = 2')->execute();
        $this->insertRow('#__kunena_categories_translations', ['category_id' => 2, 'language' => 'nl-NL', 'name' => 'Rubriek', 'description' => '', 'headerdesc' => '']);
        $this->topic(1, self::CATEGORY, '*');
        $this->on('nl-NL', 10, static function (): void {
            KunenaCategoryHelper::get(2)->update(KunenaTopicHelper::get(1), 1, 1);
        });
        $row = $this->fetchAll('SELECT name, alias FROM #__kunena_categories WHERE id = 2')[0];
        $this->assertSame('Category', $row['name']);
        $this->assertStringNotContainsStringIgnoringCase('rubriek', (string) $row['alias']);
    }
    /**
     * A file of another site, with a language which this site has not.
     */
    public function testAnImportedCategoryIsShownSomewhere(): void
    {
        $this->language(self::CATEGORY, 'de-DE');
        $file = json_decode((string) json_encode(KunenaCategoryTransfer::export(KunenaCategoryTransfer::rowsOnSite(true), self::CATEGORY)), true);
        $this->on('en-GB', 10, static function () use ($file): void {
            KunenaCategoryTransfer::importOnSite($file, 0, false, false);
        });
        $row = $this->fetchAll('SELECT language FROM #__kunena_categories ORDER BY id DESC LIMIT 1')[0];
        $this->assertContains($row['language'], ['*', 'en-GB', 'nl-NL', 'fr-FR']);
    }

    /**
     * What a member sees of a category, on the pages of each language: the number of topics, and which of them open.
     */
    private function listed(int $category): array
    {
        $seen = [];

        foreach (['en-GB', 'nl-NL', 'fr-FR'] as $tag) {
            $this->on($tag, 11, static function () use (&$seen, $tag, $category): void {
                [$total, $topics] = KunenaTopicHelper::getLatestTopics($category, 0, 20, ['moved' => 1]);
                $seen[$tag]       = [$total, array_values(array_map(static fn ($t): bool => $t->getTopic()->isAuthorised('read'), $topics))];
            });
        }

        return $seen;
    }

    /**
     * The first link leads to the topic, which has the language of its last category.
     */
    public function testTheLinkOfATopicWhichMovesTwice(): void
    {
        $this->language(self::OTHER_CATEGORY, 'nl-NL');
        $this->language(self::CLOSED_CATEGORY, 'fr-FR');
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET access = 1 WHERE id = 4')->execute();
        $this->topic(1, self::CATEGORY, '*');
        $this->on('nl-NL', 10, static function (): void {
            KunenaTopicHelper::get(1)->move(KunenaCategoryHelper::get(3), false, true);
        });
        $this->assertSame([1, [true]], $this->listed(2)['nl-NL'], 'premise');
        $id = (int) $this->fetchAll('SELECT moved_id FROM #__kunena_topics WHERE id = 1')[0]['moved_id'];
        $this->on('nl-NL', 10, static function () use ($id): void {
            KunenaTopicHelper::get($id)->move(KunenaCategoryHelper::get(4), false, false);
        });
        $this->assertSame(['en-GB' => [0, []], 'nl-NL' => [0, []], 'fr-FR' => [1, [true]]], $this->listed(2));
    }

    /**
     * A link in another category, to a topic of the category which gets another language.
     */
    public function testTheLinkToACategoryWhichChangesItsLanguage(): void
    {
        $this->language(self::OTHER_CATEGORY, 'nl-NL');
        $this->topic(1, self::CATEGORY, '*');
        $this->on('nl-NL', 10, static function (): void {
            KunenaTopicHelper::get(1)->move(KunenaCategoryHelper::get(3), false, true);
        });
        $this->on('nl-NL', 10, static function (): void {
            (new CategoryController(['base_path' => JPATH_ROOT . '/administrator/components/com_kunena']))->saveCategory();
        }, ['catid' => 3, 'parentid' => 1, 'name' => 'Other', 'alias' => '3-other', 'language' => 'fr-FR']);
        $this->assertSame(['en-GB' => [0, []], 'nl-NL' => [0, []], 'fr-FR' => [1, [true]]], $this->listed(2));
    }
    /**
     * First to all languages, then to another one: the topics still had the first language.
     */
    public function testTheTopicsFollowACategoryWhichWasForAllLanguagesInBetween(): void
    {
        $this->language(self::CATEGORY, '*');
        $this->topic(1, self::CATEGORY, 'nl-NL');
        $this->on('en-GB', 10, static function (): void {
            (new CategoryController(['base_path' => JPATH_ROOT . '/administrator/components/com_kunena']))->saveCategory();
        }, ['catid' => 2, 'parentid' => 1, 'name' => 'Category', 'alias' => '2-category', 'language' => 'en-GB']);

        $this->assertSame([1, [true]], $this->listed(2)['en-GB']);
    }
}
