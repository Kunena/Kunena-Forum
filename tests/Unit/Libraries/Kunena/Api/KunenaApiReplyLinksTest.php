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

namespace Kunena\Tests\Unit\Libraries\Kunena\Api;

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\DatabaseQuery;
use Joomla\DI\Container;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Api\KunenaApiReply;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessageHelper;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopicHelper;
use Kunena\Forum\Libraries\Integration\KunenaAvatar;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use RuntimeException;

/**
 * The link rules of a reply of the REST API, from the body of the request to the answer: reply() runs until the rules refuse the reply
 * or the next step (the spam check of the plugins) starts. KunenaBBCodeLinksTest has the messages themselves.
 */
final class KunenaApiReplyLinksTest extends UnitTestCase
{
    /**
     * The answer when the links are allowed: the next step of the reply.
     */
    private const int SPAM_CHECK = 299;

    private const array CONFIG = [
        'readOnly'          => 0,
        'floodProtection'   => 0,
        'holdNewUsersPosts' => 0,
        'ipTracking'        => 1,
        'maxLinks'          => 2,
        'autoLink'          => 1,
        'template'          => 'aurelia',
        'debug'             => 0,
        'fallbackEnglish'   => 0,
    ];

    private array $saved = [];

    /**
     * The static properties which the test replaces: the class, the name and the value.
     */
    private function replace(string $class, string $name, mixed $value): void
    {
        $property = new ReflectionProperty($class, $name);

        $this->saved[] = [$property, $property->getValue()];
        $property->setValue(null, $value);
    }

    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);
        $language->method('getTag')->willReturn('en-GB');

        $api = $this->createStub(CMSApplication::class);
        $api->method('isClient')->willReturn(false);
        $api->method('get')->willReturnArgument(1);
        $api->method('getInput')->willReturn(new Input([]));
        $api->method('getLanguage')->willReturn($language);
        $api->method('getDispatcher')->willReturn(new Dispatcher());

        $query = $this->createStub(DatabaseQuery::class);
        $query->method($this->logicalOr('select', 'from', 'where', 'bind'))->willReturnSelf();

        $db = $this->createStub(DatabaseDriver::class);
        $db->method('createQuery')->willReturn($query);
        $db->method('setQuery')->willReturnSelf();
        $db->method('getTableColumns')->willReturn(['userid' => 'int']);

        // The template has no emoticons: they are in the database.
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => 1]);

        $this->replace(KunenaConfig::class, 'instance', self::bare(KunenaConfig::class, ['config' => self::CONFIG]));
        $this->replace(Factory::class, 'application', $api);
        $this->replace(Factory::class, 'language', $language);
        $this->replace(Factory::class, 'container', (new Container())->set(DatabaseInterface::class, $db)->set('DatabaseDriver', $db)->set('config', new Registry()));
        $this->replace(PluginHelper::class, 'plugins', []);
        $this->replace(KunenaTemplate::class, '_instances', ['aurelia' => $template]);
        $this->replace(Uri::class, 'base', ['prefix' => 'https://198.51.100.1', 'path' => '/forum/api']);
        $this->replace(Uri::class, 'root', ['prefix' => 'https://198.51.100.1', 'path' => '/forum']);
        // Loading the helper makes the current user, with his avatar.
        $this->replace(KunenaAvatar::class, 'instance', new KunenaAvatar());
        $this->replace(KunenaUserHelper::class, '_me', self::bare(KunenaUser::class, ['userid' => 50, '_exists' => true]));
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->saved) as [$property, $value]) {
            $property->setValue(null, $value);
        }

        $this->saved = [];
    }

    /**
     * The status of the answer to a reply: of the rules, or SPAM_CHECK when they let it through.
     */
    private function post(string $message, bool $mayPostLinks = true, string $role = 'member'): int
    {
        $me = $this->createStub(KunenaUser::class);
        $me->method('exists')->willReturn(true);
        $me->method('canDoCaptcha')->willReturn(false);
        $me->method('checkUserAllowedLinksImages')->willReturn($mayPostLinks);
        $me->method('isModerator')->willReturn($role === 'moderator');
        $me->method('isAdmin')->willReturn($role === 'administrator');
        $me->userid = 50;

        $topic = $this->createStub(KunenaTopic::class);
        $topic->method('exists')->willReturn(true);
        $topic->method('getCategory')->willReturn($this->createStub(KunenaCategory::class));
        $topic->method('isAuthorised')->willReturn($role === 'approver');
        $topic->first_post_id = 80;

        $reply = $this->createStub(KunenaMessage::class);
        $reply->method('dispatchSpamCheck')->willThrowException(new RuntimeException('the spam check', self::SPAM_CHECK));

        $parent = $this->createStub(KunenaMessage::class);
        $parent->method('exists')->willReturn(true);
        $parent->method('isAuthorised')->willReturn(true);
        $parent->method('newReply')->willReturn([$topic, $reply]);
        $parent->thread = 62;
        $parent->hold   = 0;

        $this->replace(KunenaTopicHelper::class, '_instances', [62 => $topic]);
        $this->replace(KunenaMessageHelper::class, '_instances', [80 => $parent]);

        try {
            KunenaApiReply::reply($me, KunenaApiReply::fields(['topic_id' => 62, 'message' => $message]));
        } catch (RuntimeException $e) {
            return $e->getCode();
        }

        return 0;
    }

    /**
     * A message with a link which the patterns of the text did not see.
     */
    public static function hiddenLinks(): array
    {
        return [
            'a control character in the name'   => ["[u\x01rl=203.0.113.5]Offer[/u\x01rl] "],
            'an attachment in the name'         => ['[u[attachment:1][/attachment]rl=203.0.113.5]Offer[/u[attachment:1][/attachment]rl] ', false],
            'an attachment in an attachment'    => ['[u[attach[attachment:1][/attachment]ment:2][/attachment]rl=203.0.113.5]Offer[/url] ', false],
            'a space after the name'            => ['[url =203.0.113.5]Offer[/url] '],
            'the text [code x] is no tag'       => ['[code x]https://203.0.113.5/a[/code] '],
            'an address in an acronym'          => ['[url ][acronym=\'">203.0.113.5/x<x \']Cheap offer here[/acronym][/url] '],
            'an address in the alt of an image' => ['[url ][img alt=\'" >203.0.113.5<b "\']/a.png[/img][/url ] '],
        ];
    }

    /**
     * @param   string  $message  The message.
     * @param   bool    $link     The stored text has a link (not when the tag around a temporary attachment is text).
     */
    #[DataProvider('hiddenLinks')]
    public function testALinkWhichIsHiddenInTheTextCounts(string $message, bool $link = true): void
    {
        // The maximum of links is 2.
        $this->assertSame(self::SPAM_CHECK, $this->post(str_repeat($message, 2)));
        $this->assertSame($link ? 400 : self::SPAM_CHECK, $this->post(str_repeat($message, 3)));

        // No link at all for a new user.
        $this->assertSame($link ? 403 : self::SPAM_CHECK, $this->post($message, false));

        // The text which is checked is the one which is stored: the save of the message takes nothing out of it.
        $text = KunenaApiReply::fields(['topic_id' => 62, 'message' => $message])['message'];

        $this->assertSame($text, trim(preg_replace('/\[attachment\:\d+\].*?\[\/attachment\]/u', '', $text)));
        $this->assertDoesNotMatchRegularExpression('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text);
        $this->assertSame($link, stripos($text, '[url') !== false || stripos($text, '[code') !== false);
    }

    public function testTheOtherRepliesAreAsBefore(): void
    {
        $links = 'https://203.0.113.5/a https://203.0.113.5/b https://203.0.113.5/c';

        $this->assertSame(self::SPAM_CHECK, $this->post('Hello', false));
        $this->assertSame(self::SPAM_CHECK, $this->post('[b]Hello[/b] https://198.51.100.1/forum/a [url=/forum]x[/url] https://198.51.100.1 [url=/a]y[/url]'));
        $this->assertSame(400, $this->post($links));
        $this->assertSame(403, $this->post('https://203.0.113.5/a', false));
        $this->assertSame(self::SPAM_CHECK, $this->post('[code]' . $links . '[/code]'));

        // Who may approve the replies has no maximum.
        $this->assertSame(self::SPAM_CHECK, $this->post($links, role: 'moderator'));
        $this->assertSame(self::SPAM_CHECK, $this->post($links, role: 'administrator'));
        $this->assertSame(self::SPAM_CHECK, $this->post($links, role: 'approver'));
    }
}
