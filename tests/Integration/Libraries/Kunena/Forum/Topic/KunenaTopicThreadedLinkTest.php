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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategoryHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Integration\LibraryTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * The threaded layout shows one post of the topic: a link to a reply with its anchor only opened the first post.
 */
final class KunenaTopicThreadedLinkTest extends LibraryTestCase
{
    protected array $settings = ['messagesPerPage' => 6, 'topicLayout' => 'flat', 'defaultSort' => 'asc'];

    #[TestWith([21, 'threaded', 'site', '22'])]
    #[TestWith([31, 'flat', 'site', null])]
    #[TestWith([41, 'threaded', 'api', null])]
    public function testTheLinkToTheLastPostNamesThePost(int $id, string $layout, string $client, ?string $expected): void
    {
        // Another topic for each case: Joomla keeps one object for each address.
        $this->insertRow('#__kunena_categories', ['id' => 2, 'name' => 'Category', 'alias' => 'category', 'published' => 1]);
        $this->insertRow('#__kunena_topics', ['id' => $id, 'category_id' => 2, 'subject' => 'Topic', 'posts' => 2, 'first_post_id' => $id, 'last_post_id' => 22]);
        $this->user(50, ['view' => $layout]);
        $this->replace(KunenaCategoryHelper::class, '_instances', false);

        $application = $this->createStub(CMSApplication::class);
        $application->method('isClient')->willReturnCallback(static fn ($name): bool => $name === $client);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('getUserState')->willReturn(null);
        Factory::$application = $application;
        $this->replace(KunenaUserHelper::class, '_instances', []);
        $this->replace(KunenaUserHelper::class, '_me', KunenaUserHelper::get(50));

        $uri = KunenaTopicHelper::get($id)->getUri(null, 'last', 1);

        $this->assertSame('22', (string) $uri->getFragment());
        $this->assertSame($expected, $uri->getVar('mesid') === null ? null : (string) $uri->getVar('mesid'));
    }
}
