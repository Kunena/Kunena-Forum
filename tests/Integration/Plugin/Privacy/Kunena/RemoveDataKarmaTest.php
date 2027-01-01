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

namespace Kunena\Tests\Integration\Plugin\Privacy\Kunena;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Event\Privacy\ExportRequestEvent;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\User\User;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Kunena\Forum\Libraries\Cache\KunenaLayoutCache;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Plugin\Privacy\Kunena\Extension\Kunena;
use Kunena\Tests\Integration\DBTestInterface;
use Kunena\Tests\Integration\DBTestTrait;
use Kunena\Tests\Integration\IntegrationTestCase;
use ReflectionClass;
use ReflectionProperty;

/**
 * A request to remove the data of a user (the privacy tools of Joomla) removes the karma he gave and the karma he got, as it does
 * for the thank yous, the follows and the ignores. The karma which other users gave him stayed, with his id.
 */
final class RemoveDataKarmaTest extends IntegrationTestCase implements DBTestInterface
{
    use DBTestTrait;

    private ?Container $savedContainer = null;

    private ?KunenaConfig $savedConfig = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (!\defined('JVERSION')) {
            $this->markTestSkipped('The framework of Joomla is not loaded: set KUNENA_TEST_JOOMLA to a Joomla installation.');
        }

        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_privacy_kunena/src/Helper/KunenaHelper.php';
        require_once \dirname(__DIR__, 5) . '/src/plugins/plg_privacy_kunena/src/Extension/Kunena.php';

        $driver    = $this->getDBDriver();
        $container = new Container();
        $container->share(DatabaseInterface::class, static fn (): DatabaseDriver => $driver);
        $container->share('DatabaseDriver', static fn (): DatabaseDriver => $driver);

        $this->savedContainer = Factory::$container;
        Factory::$container   = $container;

        // The recount of the thank yous reads the choice for the birthdate of a new profile: a bare configuration.
        $instance          = new ReflectionProperty(KunenaConfig::class, 'instance');
        $this->savedConfig = $instance->getValue();
        $instance->setValue(null, (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor());
    }

    protected function tearDown(): void
    {
        if ($this->savedContainer instanceof Container) {
            Factory::$container = $this->savedContainer;
            (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, $this->savedConfig);
        }

        parent::tearDown();
    }

    public function testTheKarmaGivenByAndToTheUserIsRemoved(): void
    {
        // The user 42 gave karma to 7, got karma from 8; and 7 gave karma to 8.
        foreach ([[42, 7], [8, 42], [7, 8]] as [$from, $to]) {
            $this->insertRow('#__kunena_karma', ['userid' => $from, 'target_userid' => $to, 'time' => 1000]);
        }

        $user     = new User();
        $user->id = 42;

        $event = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($user);

        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        $this->assertEquals(
            [['userid' => 7, 'target_userid' => 8]],
            $this->fetchAll('SELECT userid, target_userid FROM #__kunena_karma ORDER BY id'),
        );
    }

    /**
     * The copies of the widgets go: his name was in them until their time ended.
     */
    public function testTheCopiesOfTheWidgetsAreRemoved(): void
    {
        $cleared = new ReflectionProperty(KunenaLayoutCache::class, 'cleared');
        $before  = $cleared->getValue();
        $cleared->setValue(null, false);

        $user     = new User();
        $user->id = 42;

        $event = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($user);

        try {
            (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);
            $this->assertTrue($cleared->getValue());
        } finally {
            $cleared->setValue(null, $before);
        }
    }

    /**
     * Joomla exports the data of a request through its web services (the API) too: the data of the forum was not in it.
     */
    public function testTheRequestsOfTheApiHaveTheDataOfTheForum(): void
    {
        $before      = Factory::$application;
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('isClient')->willReturnCallback(static fn ($client): bool => $client === 'api');
        Factory::$application = $application;

        try {
            $this->assertArrayHasKey('onPrivacyExportRequest', Kunena::getSubscribedEvents());
        } finally {
            Factory::$application = $before;
        }
    }

    /**
     * The e-mail address which is stored with a post goes with the name and the address of the computer: it stayed.
     */
    public function testTheEmailOfThePostsIsRemoved(): void
    {
        foreach ([1 => 42, 2 => 7] as $id => $userid) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => 0, 'thread' => $id, 'catid' => 2, 'subject' => 'a', 'time' => 1000, 'userid' => $userid, 'email' => "user$userid@example.invalid"]);
        }

        $user     = new User();
        $user->id = 42;

        $event = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($user);

        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        $this->assertSame(['1' => '', '2' => 'user7@example.invalid'], array_column($this->fetchAll('SELECT id, email FROM #__kunena_messages ORDER BY id'), 'email', 'id'));
    }

    /**
     * His votes are taken off the options of the polls: the results had a vote more than the voters.
     */
    public function testTheVotesOfTheUserAreTakenOffThePolls(): void
    {
        $this->insertRows('#__kunena_polls_options', [
            ['id' => 1, 'pollid' => 1, 'text' => 'Yes', 'votes' => 2],
            ['id' => 2, 'pollid' => 1, 'text' => 'No', 'votes' => 1],
        ]);
        $this->insertRows('#__kunena_polls_users', [
            ['pollid' => 1, 'userid' => 42, 'votes' => 1, 'lasttime' => '2026-01-01 00:00:00', 'lastvote' => 1],
            ['pollid' => 1, 'userid' => 7, 'votes' => 1, 'lasttime' => '2026-01-01 00:00:00', 'lastvote' => 1],
            ['pollid' => 1, 'userid' => 8, 'votes' => 1, 'lasttime' => '2026-01-01 00:00:00', 'lastvote' => 2],
        ]);

        $user     = new User();
        $user->id = 42;

        $event = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($user);

        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        $this->assertSame(
            ['1' => 1, '2' => 1],
            array_map(intval(...), array_column($this->fetchAll('SELECT id, votes FROM #__kunena_polls_options ORDER BY id'), 'votes', 'id')),
        );
    }

    /**
     * The topics which he rated get the rating of the ratings which are left, and the users whom he thanked the number of the
     * thanks which are left: both numbers are stored, and kept his ratings and his thanks. The removal of the user 42, who
     * rated two topics and thanked the user 7 twice: the ratings of the topics and the thanks of the users after it.
     */
    private function removeWithRatingsAndThanks(): array
    {
        $this->insertRows('#__users', [
            ['id' => 7, 'name' => 'Seven', 'username' => 'seven', 'email' => 'seven@example.invalid', 'params' => ''],
            ['id' => 8, 'name' => 'Eight', 'username' => 'eight', 'email' => 'eight@example.invalid', 'params' => ''],
        ]);
        $this->insertRows('#__kunena_users', [['userid' => 7, 'thankyou' => 2], ['userid' => 8, 'thankyou' => 0]]);
        $this->insertRows('#__kunena_topics', [
            ['id' => 1, 'category_id' => 2, 'subject' => 'Rated by him only', 'rating' => 1],
            ['id' => 2, 'category_id' => 2, 'subject' => 'Rated by him and 7', 'rating' => 3],
        ]);
        $this->insertRows('#__kunena_rate', [
            ['topic_id' => 1, 'userid' => 42, 'rate' => 1, 'time' => '2026-01-01 00:00:00'],
            ['topic_id' => 2, 'userid' => 42, 'rate' => 1, 'time' => '2026-01-01 00:00:00'],
            ['topic_id' => 2, 'userid' => 7, 'rate' => 5, 'time' => '2026-01-01 00:00:00'],
        ]);
        // He thanked 7 twice; 8 thanked 7 once.
        $this->insertRows('#__kunena_thankyou', [
            ['postid' => 100, 'userid' => 42, 'targetuserid' => 7, 'time' => '2026-01-01 00:00:00'],
            ['postid' => 101, 'userid' => 42, 'targetuserid' => 7, 'time' => '2026-01-01 00:00:00'],
            ['postid' => 101, 'userid' => 8, 'targetuserid' => 7, 'time' => '2026-01-01 00:00:00'],
        ]);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_users SET thankyou = 3 WHERE userid = 7')->execute();

        $user     = new User();
        $user->id = 42;

        $event = $this->createStub(RemoveDataEvent::class);
        $event->method('getUser')->willReturn($user);

        (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

        return [
            'ratings' => array_map(intval(...), array_column($this->fetchAll('SELECT id, rating FROM #__kunena_topics ORDER BY id'), 'rating', 'id')),
            'thanks'  => array_map(intval(...), array_column($this->fetchAll('SELECT userid, thankyou FROM #__kunena_users ORDER BY userid'), 'thankyou', 'userid')),
        ];
    }

    public function testTheTopicsWhichHeRatedAreRatedAgain(): void
    {
        $this->assertSame(['1' => 0, '2' => 5], $this->removeWithRatingsAndThanks()['ratings']);
    }

    public function testTheUsersWhomHeThankedHaveTheThanksWhichAreLeft(): void
    {
        $this->assertSame(['7' => 1, '8' => 0], $this->removeWithRatingsAndThanks()['thanks']);
    }

    /**
     * His uploaded avatar (and its resized copies) is deleted with his profile: the removal only deleted the row of the profile, and
     * the photo stayed at its address in the media folder (Joomla's removal keeps the account, so the deletion of the user, which
     * deletes the files, does not run).
     */
    public function testTheFilesOfHisAvatarAreDeleted(): void
    {
        $id    = 99999991;
        $files = [
            JPATH_ROOT . '/media/kunena/avatars/users/avatar' . $id . '.png',
            JPATH_ROOT . '/media/kunena/avatars/resized/size36/users/avatar' . $id . '.png',
        ];
        $other = JPATH_ROOT . '/media/kunena/avatars/users/avatar' . ($id + 1) . '.png';

        try {
            foreach (array_merge($files, [$other]) as $file) {
                if (!is_dir(\dirname($file))) {
                    mkdir(\dirname($file), 0755, true);
                }

                file_put_contents($file, 'x');
            }

            $user     = new User();
            $user->id = $id;

            $event = $this->createStub(RemoveDataEvent::class);
            $event->method('getUser')->willReturn($user);

            (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor()->onPrivacyRemoveData($event);

            foreach ($files as $file) {
                $this->assertFileDoesNotExist($file);
            }

            $this->assertFileExists($other, 'The avatar of another user stays.');
        } finally {
            foreach (array_merge($files, [$other]) as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * The export of the data of a user has what the removal deletes: also the karma he gave and his subscriptions and
     * favourites, of categories and of topics. They were left out.
     */
    public function testTheExportHasTheKarmaAndTheSubscriptions(): void
    {
        $this->insertRow('#__kunena_karma', ['userid' => 42, 'target_userid' => 7, 'time' => 1000]);
        $this->insertRow('#__kunena_user_categories', ['user_id' => 42, 'category_id' => 3, 'subscribed' => 1, 'params' => '']);
        $this->insertRow('#__kunena_user_topics', ['user_id' => 42, 'topic_id' => 9, 'category_id' => 3, 'subscribed' => 1, 'favorite' => 1]);

        $user     = new User();
        $user->id = 42;

        $domains = [];
        $event   = $this->createStub(ExportRequestEvent::class);
        $event->method('getUser')->willReturn($user);
        $event->method('addResult')->willReturnCallback(static function ($result) use (&$domains): void {
            $domains = $result;
        });

        // The user has no profile of the forum (he never used it): the export is made all the same.
        $plugin = (new ReflectionClass(Kunena::class))->newInstanceWithoutConstructor();
        $plugin->setDatabase($this->getDBDriver());
        $plugin->onPrivacyExportRequest($event);

        $items = [];

        foreach ($domains as $domain) {
            $items[$domain->name] = \count($domain->getItems());
        }

        $this->assertSame(1, $items['kunena_user_karma'] ?? null);
        $this->assertSame(1, $items['kunena_user_categories'] ?? null);
        $this->assertSame(1, $items['kunena_user_topic_subscriptions'] ?? null);
    }
}
