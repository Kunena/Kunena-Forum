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

namespace Kunena\Tests\Integration\Libraries\Kunena\Forum\Topic;

use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicRedirect;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The address of a deleted topic is kept in com_redirect as gone (410), and taken away when the topic is restored.
 */
class KunenaTopicRedirectTest extends LibraryTestCase
{
    protected array $settings = ['redirectDeletedTopics' => 1];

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
        return array_map(static fn (array $row) => array_map('strval', array_values($row)), $this->fetchAll('SELECT old_url, new_url, header, published, comment FROM #__redirect_links ORDER BY id'));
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
}
