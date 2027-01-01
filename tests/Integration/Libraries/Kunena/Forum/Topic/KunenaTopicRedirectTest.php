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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic;

use Error;
use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Router\SiteRouter;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Controller\KunenaControllerDisplay;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicRedirect;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaGoneTopics;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\MockObject\Stub;
use RuntimeException;

/**
 * The address of a deleted topic is kept in com_redirect as gone (410), and taken away when the topic is restored.
 */
final class KunenaTopicRedirectTest extends LibraryTestCase
{
    protected array $settings = ['redirectDeletedTopics' => 1, 'ratingEnabled' => 0, 'readOnly' => 0];

    protected function setUp(): void
    {
        parent::setUp();

        // The table of com_redirect, as Joomla makes it, for this connection only.
        $this->getDBDriver()->setQuery('CREATE TEMPORARY TABLE #__redirect_links (id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, old_url varchar(2048) NOT NULL,
            new_url varchar(2048), referer varchar(2048) NOT NULL, comment varchar(255) NOT NULL DEFAULT "", hits int unsigned NOT NULL DEFAULT 0,
            published tinyint NOT NULL, created_date datetime NOT NULL, modified_date datetime NOT NULL, header smallint NOT NULL DEFAULT 301)')->execute();
    }

    protected function tearDown(): void
    {
        if (\defined('JVERSION')) {
            $this->getDBDriver()->setQuery('DROP TEMPORARY TABLE IF EXISTS #__redirect_links')->execute();
        }

        parent::tearDown();
    }

    private function rows(): array
    {
        return array_map(static fn (array $row): array => array_map(strval(...), array_values($row)), $this->fetchAll('SELECT old_url, new_url, header, published, comment FROM #__redirect_links ORDER BY id'));
    }

    public function testADeletedTopicIsGoneUntilItIsRestored(): void
    {
        KunenaTopicRedirect::add('https://example.org/forum/1-topic');
        KunenaTopicRedirect::add('https://example.org/forum/1-topic');
        $this->assertSame([['https://example.org/forum/1-topic', '', '410', '1', KunenaTopicRedirect::COMMENT]], $this->rows(), 'one row for one address');

        KunenaTopicRedirect::remove('https://example.org/forum/1-topic');
        $this->assertSame([], $this->rows());
    }

    public function testARedirectOfTheAdministratorIsNotRemoved(): void
    {
        $this->getDBDriver()->setQuery("INSERT INTO #__redirect_links (old_url, new_url, referer, comment, published, created_date, modified_date, header)
            VALUES ('https://example.org/a', '/b', '', 'mine', 1, NOW(), NOW(), 301)")->execute();

        KunenaTopicRedirect::remove('https://example.org/a');
        KunenaTopicRedirect::remove('');

        $this->assertCount(1, $this->rows());
    }

    public function testNothingIsWrittenWithoutAnAddress(): void
    {
        KunenaTopicRedirect::add('');

        $this->assertSame([], $this->rows());
    }

    /**
     * A topic deleted in the administrator: the address of the site, which visitors and search engines have.
     */
    public function testTheAddressInTheAdministratorIsTheOneOfTheSite(): void
    {
        $router = $this->createStub(SiteRouter::class);
        $router->method('build')->willReturnCallback(static fn ($url): Uri => new Uri(str_replace('index.php?option=com_kunena&view=topic&catid=3&id=12', 'https://example.org/forum/category/12-topic', (string) $url)));
        $topic = $this->createStub(KunenaTopic::class);
        $topic->method('getUrl')->willReturn('/index.php?option=com_kunena&view=topic&catid=3&id=12&Itemid=0');
        [$topic->id, $topic->category_id] = [12, 3];
        $this->replace(Route::class, '_router', ['site' => $router]);
        $this->replace(KunenaRoute::class, 'adminApp', true);

        // Joomla puts the host of the first request before it, which it remembers: only the path is compared.
        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri('https://example.org/administrator/index.php')]);
        $this->assertStringEndsWith('/forum/category/12-topic', KunenaTopicRedirect::getOldUrl($topic));
    }

    /**
     * An error (not an exception) in the router of the site: there is no address, and the topic is still deleted.
     */
    public function testAnErrorInTheRouterGivesNoAddress(): void
    {
        $router = $this->createStub(SiteRouter::class);
        $router->method('build')->willThrowException(new Error('A plugin of the router'));
        $this->replace(Route::class, '_router', ['site' => $router]);
        $this->replace(KunenaRoute::class, 'adminApp', true);

        try {
            $url = KunenaTopicRedirect::getOldUrl($this->createStub(KunenaTopic::class));
        } catch (Error) {
            $url = 'the error stops the deletion';
        }

        $this->assertSame('', $url);
    }

    /**
     * The prune of a category deletes its topics with one query: they had no entry, only a topic deleted by itself had one.
     */
    public function testPrunedTopicsAreGoneToo(): void
    {
        $router = $this->createStub(SiteRouter::class);
        $router->method('build')->willReturnCallback(static fn ($url): Uri => new Uri('https://example.org/forum/' . preg_replace('/^.*&id=(\d+).*$/', '$1', (string) $url)));
        $this->replace(Route::class, '_router', ['site' => $router]);
        $this->replace(KunenaRoute::class, 'adminApp', true);
        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri('https://example.org/administrator/index.php')]);

        // A topic, the shadow of a moved one, and one which is in the trash already.
        foreach ([[12, 0, 0], [13, 0, 12], [14, 2, 0], [15, 0, 0]] as [$id, $hold, $moved]) {
            $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 3, 'subject' => 'Topic', 'hold' => $hold, 'moved_id' => $moved, 'language' => '*']);
        }

        $gone = fn (): array => array_map(static fn (array $row): string => basename($row[0]), $this->rows());

        KunenaTopicHelper::trash([12, 13, 14]);
        $this->assertSame(['12'], $gone());

        // The tags of Joomla go with a topic which is deleted for good.
        $this->getDBDriver()->setQuery('CREATE TEMPORARY TABLE #__contentitem_tag_map (type_alias varchar(255), content_item_id int)')->execute();

        try {
            $this->assertSame(1, KunenaTopicHelper::delete([15]));
        } finally {
            $this->getDBDriver()->setQuery('DROP TEMPORARY TABLE IF EXISTS #__contentitem_tag_map')->execute();
        }

        $this->assertSame(['12', '15'], $gone());
    }

    /**
     * The tool "Deleted topic addresses" sends an address to another page: nothing did it, the visitor got the error page (without 410).
     */
    public function testAnAddressSentToAnotherPageGoesThere(): void
    {
        KunenaTopicRedirect::add('https://example.org/forum/20-sent');
        KunenaTopicRedirect::add('https://example.org/forum/21-itself');
        $this->getDBDriver()->setQuery("UPDATE #__redirect_links SET header = 301, new_url = IF(old_url LIKE '%20-sent', '/forum/new-page', old_url)")->execute();

        $this->assertSame('301 /forum/new-page', $this->answer('https://example.org/forum/20-sent'));
        $this->assertSame('404 Not Found', $this->answer('https://example.org/forum/21-itself'));
        $this->assertSame('404 Not Found', $this->answer('https://example.org/forum/22-other'));
    }

    /**
     * How a page of the forum which does not exist answers.
     */
    private function answer(string $address): string
    {
        $answer = '';
        $app    = $this->createStub(CMSApplication::class);
        $app->method('redirect')->willReturnCallback(static fn (string $url, int $status): never => throw new RuntimeException($status . ' ' . $url));
        $app->method('setHeader')->willReturnCallback(static function (string $name, string $value) use (&$answer, $app): Stub {
            $answer = $value;

            return $app;
        });
        $this->replace(Factory::class, 'application', $app);
        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri($address)]);

        try {
            (new class () extends KunenaControllerDisplay {
                public function __construct()
                {
                }
            })->setResponseStatus(404);
        } catch (RuntimeException $e) {
            return $e->getMessage();
        }

        return $answer;
    }

    /**
     * The option off: no new addresses, those in the list of the tool ("410 Gone") answered 404.
     */
    public function testTheAddressesOfTheListStayGoneWithoutTheOption(): void
    {
        KunenaTopicRedirect::add('https://example.org/forum/30-gone');
        KunenaConfig::getInstance()->redirectDeletedTopics = 0;

        $this->assertSame('410 Gone', $this->answer('https://example.org/forum/30-gone'));
    }

    /**
     * The tool lists the newest 500, and said that there are 500.
     */
    public function testTheToolCountsAllTheAddresses(): void
    {
        $rows = [];

        for ($i = 1; $i <= KunenaGoneTopics::LIST_LIMIT + 3; $i++) {
            $rows[] = "('https://example.org/$i', '', '', '" . KunenaTopicRedirect::COMMENT . "', 1, NOW(), NOW(), 410)";
        }

        $this->getDBDriver()->setQuery('INSERT INTO #__redirect_links (old_url, new_url, referer, comment, published, created_date, modified_date, header) VALUES ' . implode(',', $rows))->execute();
        $list = KunenaGoneTopics::listOnSite();

        $this->assertCount(KunenaGoneTopics::LIST_LIMIT, $list['items']);
        $this->assertSame(KunenaGoneTopics::LIST_LIMIT + 3, $list['total'] ?? null);
    }
}
