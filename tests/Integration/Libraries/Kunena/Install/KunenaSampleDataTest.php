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

namespace Kunena\Tests\Integration\Libraries\Kunena\Install;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Install\KunenaSampleData;
use Kunena\Tests\Integration\DBTestHelper;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * The sample data on an empty forum: the section and its two categories, with the welcome topic in the first one. Only the section
 * went in (the check "the table is empty" ran for each insert, and after the section the table of the categories was not empty), so
 * the welcome topic had no category.
 */
final class KunenaSampleDataTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private array $saved = [];

    /**
     * @return  string[]
     */
    public function getSchemasToLoad(): array
    {
        return ['kunena', 'joomla'];
    }

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        // The texts are their keys; the user who installs is the user 42.
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');

        $user     = new User();
        $user->id = 42;

        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getLanguage')->willReturn($language);
        $application->method('getIdentity')->willReturn($user);

        // The aliases of the categories are made by the router, which needs a configuration and stops at once in an application
        // of the command line.
        $application->method('isClient')->willReturn(true);
        $application->method('get')->willReturnCallback(static fn ($name, $default = null) => $name === 'unicodeslugs' ? 1 : $default);
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, []);
        $instance = new ReflectionProperty(KunenaConfig::class, 'instance');

        $this->saved = ['container' => Factory::$container, 'application' => Factory::$application, 'language' => Factory::$language,
            'config' => $instance->getValue()];
        $instance->setValue(null, $config);

        Factory::$container   = $container;
        Factory::$application = $application;
        Factory::$language    = $language;
    }

    protected function tearDown(): void
    {
        // The sample data wrote these tables itself (not with insertRow()): they are emptied before the next test.
        foreach (['ranks', 'smileys', 'categories', 'aliases', 'messages', 'messages_text', 'topics', 'users', 'user_topics'] as $table) {
            DBTestHelper::markDirty('#__kunena_' . $table);
        }

        if ($this->saved) {
            Factory::$container   = $this->saved['container'];
            Factory::$application = $this->saved['application'];
            Factory::$language    = $this->saved['language'];
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->saved['config']);
        }

        parent::tearDown();
    }

    public function testTheSectionAndBothCategoriesAreInstalled(): void
    {
        KunenaSampleData::installSampleData();

        $this->assertSame(
            [1, 2, 3],
            array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_categories ORDER BY id'), 'id')),
        );
    }

    /**
     * The welcome topic has its owner: without his row of the topic the diagnostics of a new forum listed a topic without an owner and a
     * wrong count of posts, and the repair of the count took the post off the user.
     */
    public function testTheWelcomeTopicHasItsOwner(): void
    {
        KunenaSampleData::installSampleData();

        $this->assertEquals(
            [['user_id' => 42, 'topic_id' => 1, 'category_id' => 2, 'posts' => 1, 'owner' => 1]],
            $this->fetchAll('SELECT user_id, topic_id, category_id, posts, owner FROM #__kunena_user_topics'),
        );
    }

    /**
     * On a forum which has its categories but no post yet: the welcome topic goes in only with the categories of the sample data (it
     * went into the category 2 of the forum, whatever that category was, without its counters), and the count of the posts of the
     * user who installs is his own (it was set to 1: an administrator of 800 posts had 1).
     */
    public function testAForumWithItsCategoriesKeepsThemAndThePostsOfTheUser(): void
    {
        $this->insertRow('#__kunena_categories', ['id' => 5, 'parentid' => 0, 'name' => 'Our section', 'alias' => 'our-section', 'published' => 1]);
        $this->insertRow('#__kunena_users', ['userid' => 42, 'posts' => 800]);

        KunenaSampleData::installSampleData();

        $this->assertSame([5], array_map(intval(...), array_column($this->fetchAll('SELECT id FROM #__kunena_categories ORDER BY id'), 'id')));
        $this->assertSame(0, (int) $this->fetchAll('SELECT COUNT(*) AS n FROM #__kunena_messages')[0]['n']);
        $this->assertSame(0, (int) $this->fetchAll('SELECT COUNT(*) AS n FROM #__kunena_topics')[0]['n']);
        $this->assertSame(0, (int) $this->fetchAll('SELECT COUNT(*) AS n FROM #__kunena_user_topics')[0]['n']);
        $this->assertSame(800, (int) $this->fetchAll('SELECT posts FROM #__kunena_users WHERE userid = 42')[0]['posts']);
    }

    /**
     * The profiles of the users who have none get the choice of the configuration for the birthdate, a profile keeps its own.
     */
    public function testTheAddedProfilesHaveTheBirthdateChoiceOfTheConfiguration(): void
    {
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue(KunenaConfig::getInstance(), ['defaultDisplayAgeBirthdate' => '3']);

        foreach ([42, 43] as $id) {
            $this->insertRow('#__users', ['id' => $id, 'name' => "User $id", 'username' => "user$id", 'params' => '']);
        }

        $this->insertRow('#__kunena_users', ['userid' => 42, 'displayAgeBirthdate' => 1]);

        KunenaSampleData::installSampleData();

        $this->assertEquals(
            [42 => 1, 43 => 3],
            array_column($this->fetchAll('SELECT userid, displayAgeBirthdate FROM #__kunena_users WHERE userid IN (42, 43)'), 'displayAgeBirthdate', 'userid'),
        );
    }
}
