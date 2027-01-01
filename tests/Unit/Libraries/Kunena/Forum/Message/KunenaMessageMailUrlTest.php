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

namespace Kunena\Tests\Unit\Libraries\Kunena\Forum\Message;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Cache\Controller\OutputController;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\DI\Container;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Api\KunenaApi;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Tools\KunenaModerationQueue;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\Stub;
use ReflectionProperty;

/**
 * The link of an e-mail to a post in a category of one language, which the backend or the scheduler makes: it had no language, or the one of the
 * visitor whose page ran the task, and the category is not found in another language.
 */
final class KunenaMessageMailUrlTest extends UnitTestCase
{
    private const string LINK = 'https://example.org/forum/index.php?option=com_kunena&view=topic&catid=2&id=1&mesid=5';

    private function message(string $client, bool $multilingual, string $language): KunenaMessage
    {
        $this->requireJoomla();

        // The routes start with the application (the one of the site needs a menu): in the backend first.
        Factory::$application = self::bare(AdministratorApplication::class, ['name' => 'administrator']);
        (new ReflectionProperty(KunenaConfig::class, 'instance'))->setValue(null, self::bare(KunenaConfig::class));
        class_exists(KunenaRoute::class);
        Factory::$application   = self::bare($client, ['name' => $client === SiteApplication::class ? 'site' : 'administrator', 'config' => new Registry(['live_site' => '']), 'language_filter' => $multilingual]);
        Multilanguage::$enabled = $multilingual;

        // The languages of the site, as Joomla keeps them in its cache.
        $cache = new class () extends OutputController {
            public function __construct()
            {
            }

            public function __call($name, $args)
            {
                return true;
            }

            public function get($id, $group = null)
            {
                return ['lang_code' => ['fr-FR' => (object) ['sef' => 'fr'], 'en-GB' => (object) ['sef' => 'en']]];
            }
        };
        $factory = $this->createStub(CacheControllerFactoryInterface::class);
        $factory->method('createCacheController')->willReturn($cache);

        // The language filter is off: the backend asks the database for it.
        $query = $this->createStub(DatabaseQuery::class);

        foreach (['select', 'from', 'where'] as $method) {
            $query->method($method)->willReturnSelf();
        }

        $database = $this->createStub(DatabaseInterface::class);
        $database->method('createQuery')->willReturn($query);
        $database->method('loadResult')->willReturn('0');

        Factory::$container = (new Container())
            ->share(CacheControllerFactoryInterface::class, static fn (): Stub => $factory)
            ->share(DatabaseInterface::class, static fn (): Stub => $database);

        $_SERVER['HTTP_HOST'] = 'example.org';
        (new ReflectionProperty(Uri::class, 'root'))->setValue(null, ['prefix' => 'https://example.org', 'path' => '/forum']);
        (new ReflectionProperty(Uri::class, 'instances'))->setValue(null, ['SERVER' => new Uri('https://example.org/forum/index.php/en/page')]);

        $message = $this->getStubBuilder(KunenaMessage::class)->disableOriginalConstructor()
            ->onlyMethods(['getCategory', 'exists', 'processNotification', 'sendApprovalMentionNotifications'])->getStub();
        $message->method('exists')->willReturn(true);
        $message->method('getCategory')->willReturn(self::bare(KunenaCategory::class, ['_exists' => true, 'id' => 2, 'language' => $language]));
        $message->id     = 5;
        $message->thread = 1;

        return $message;
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith([true, 'fr-FR', '&lang=fr'])]
    #[TestWith([true, '*', ''])]
    #[TestWith([true, 'de-DE', ''])]
    #[TestWith([false, 'fr-FR', ''])]
    public function testTheLinkOfAnApprovalInTheBackendHasTheLanguageOfTheCategory(bool $multilingual, string $language, string $expected): void
    {
        $message = $this->message(AdministratorApplication::class, $multilingual, $language);
        $links   = [];
        $message->method('processNotification')->willReturnCallback(static function (?string $url) use (&$links): bool {
            $links[] = $url;

            return true;
        });

        KunenaModerationQueue::notifyApproved($message);

        $this->assertSame([self::LINK . $expected], $links);
    }

    /**
     * The scheduler runs in the page of an English visitor.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTheLinkOfTheSchedulerHasTheLanguageOfTheCategory(): void
    {
        $this->assertSame(self::LINK . '&lang=fr', $this->message(SiteApplication::class, true, 'fr-FR')->getMailUrl());
    }

    /**
     * The addresses of the API: the router gave the page of the forum in any language.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    #[TestWith(['fr-FR', '&lang=fr'])]
    #[TestWith(['*', ''])]
    public function testTheAddressOfTheApiHasTheLanguageOfTheCategory(string $language, string $expected): void
    {
        $category = $this->message(AdministratorApplication::class, true, $language)->getCategory();
        $topic    = $this->getStubBuilder(KunenaTopic::class)->disableOriginalConstructor()->onlyMethods(['getCategory', 'getAuthor'])->getStub();
        $topic->method('getCategory')->willReturn($category);
        $author = $this->createStub(KunenaUser::class);
        $author->method('exists')->willReturn(true);
        $author->method('getName')->willReturn('Anna');
        $topic->method('getAuthor')->willReturn($author);
        $topic->id                = 1;
        $topic->category_id       = 2;
        $topic->first_post_userid = 4;

        $this->assertSame('https://example.org/forum/index.php?option=com_kunena&view=topic&catid=2&id=1' . $expected, KunenaApi::topic($topic)->url);
    }

    /**
     * The digest, the scheduled replies and the API need a whole site: their code is read.
     */
    public function testTheOtherEmailsUseTheSameLink(): void
    {
        $root = 'src/libraries/kunena/src/';
        $this->assertSame(2, substr_count(Files::read($root . 'Email/KunenaDigest.php'), 'getMailUrl()'));
        $this->assertStringContainsString('$url = $message->getMailUrl();', Files::read($root . 'Forum/Message/KunenaMessageSchedule.php'));
        $this->assertMatchesRegularExpression('/\$url = \$message->getLanguageQuery\(\) !== \'\'\s+\? \$message->getMailUrl\(\)\s+: KunenaApi::siteUrl\([^;]+->id\);/', Files::read($root . 'Api/KunenaApiReply.php'));
    }
}
