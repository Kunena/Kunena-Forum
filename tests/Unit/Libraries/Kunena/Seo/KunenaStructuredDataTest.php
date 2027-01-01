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

namespace Kunena\Tests\Unit\Libraries\Kunena\Seo;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Dispatcher;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Date\KunenaDate;
use Kunena\Forum\Libraries\Forum\Category\KunenaCategory;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Forum\Topic\KunenaTopic;
use Kunena\Forum\Libraries\Seo\KunenaStructuredData;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The structured data of the forum (JSON-LD, as Google reads it): the DiscussionForumPosting of a topic (issue #9668: the author
 * is the first poster, the interaction type is a type of schema.org, the addresses are absolute, the values are plain text and
 * the hidden text is left out), its replies as comments, and the ProfilePage of a user.
 */
final class KunenaStructuredDataTest extends UnitTestCase
{
    private const string HOST = 'https://forum.test';

    /**
     * The values of the static properties which the test replaces, to put back afterwards.
     */
    private array $saved = [];

    protected function setUp(): void
    {
        $this->requireJoomla();

        // The parser is in the folder External of the library.
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        // The address of the request and of the site, an application without plugins, the configuration and the template:
        // what KunenaParser::stripBBCode() and the parser need without a site.
        $config = $this->bare(KunenaConfig::class, ['config' => [
            'boardTitle' => 'The Board', 'template' => 'aurelia', 'debug' => 0, 'fallbackEnglish' => 0,
            'pubProfile' => 1, 'username' => 0, 'personal' => 1, 'signature' => 1,
        ]]);
        $this->replace(Uri::class, 'instances', ['SERVER' => new Uri(self::HOST . '/forum/topic?x=1')]);
        $this->replace(Uri::class, 'root', ['prefix' => self::HOST, 'path' => '']);
        $this->replace(Uri::class, 'base', ['prefix' => self::HOST, 'path' => '']);
        $this->replace(PluginHelper::class, 'plugins', []);
        $this->replace(KunenaConfig::class, 'instance', $config);
        $this->replace(KunenaTemplate::class, '_instances', ['aurelia' => $this->bare(KunenaTemplate::class, ['params' => new Registry(['disableEmoticons' => 1])])]);

        $language    = $this->createStub(Language::class);
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $application->method('getLanguage')->willReturn($language);
        $application->method('getInput')->willReturn(new Input([]));
        $application->method('isClient')->willReturn(false);
        $this->replace(Factory::class, 'application', $application);
        $this->replace(Factory::class, 'language', $language);
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as [$property, $value]) {
            $property->setValue(null, $value);
        }

        $this->saved = [];
    }

    private function replace(string $class, string $name, mixed $value): void
    {
        $property      = new ReflectionProperty($class, $name);
        $this->saved[] = [$property, $property->getValue()];
        $property->setValue(null, $value);
    }

    private function user(string $name, string|false $url): KunenaUser
    {
        $user = $this->createStub(KunenaUser::class);
        $user->method('getName')->willReturn($name);
        $user->method('getURL')->willReturn($url);

        return $user;
    }

    /**
     * A topic with its first and last poster, its category and its number of replies.
     */
    private function topic(array $values = []): KunenaTopic
    {
        $values += [
            'subject' => 'A topic',
            'first'   => $this->user('First Poster', '/forum/user/5'),
            'last'    => $this->user('Last Poster', '/forum/user/9'),
            'replies' => 3,
            'hits'    => 0,
        ];

        $category = $this->createStub(KunenaCategory::class);
        $category->method('getUrl')->willReturn('/forum/category?a=1&b=2');
        $category->name = 'News & <Views>';

        $topic = $this->createStub(KunenaTopic::class);
        $topic->method('getPermaUrl')->willReturn('/forum/category/12-a-topic?a=1&b=2');
        $topic->method('getFirstPostTime')->willReturn(new KunenaDate('2024-05-06 07:08:09'));
        $topic->method('getFirstPostAuthor')->willReturn($values['first']);
        $topic->method('getLastPostAuthor')->willReturn($values['last']);
        $topic->method('getReplies')->willReturn($values['replies']);
        $topic->method('getCategory')->willReturn($category);
        $topic->subject       = $values['subject'];
        $topic->hits          = $values['hits'];
        $topic->first_post_id = 1;

        return $topic;
    }

    private function message(string $text = 'The first message', mixed $modified = null): KunenaMessage
    {
        return $this->bare(KunenaMessage::class, ['id' => 1, 'hold' => 0, 'message' => $text, 'modified_time' => $modified]);
    }

    /**
     * A reply of the page.
     *
     * @param   string[]  $thankyou
     */
    private function reply(int $id, string $text, int $hold = 0, array $thankyou = []): KunenaMessage
    {
        $reply = $this->createStub(KunenaMessage::class);
        $reply->method('getPermaUrl')->willReturn('/forum/category/12-a-topic?mesid=' . $id);
        $reply->method('getTime')->willReturn(new KunenaDate('2024-05-07 08:00:00'));
        $reply->method('getAuthor')->willReturn($this->user('Replier ' . $id, '/forum/user/' . $id));
        $reply->id            = $id;
        $reply->hold          = $hold;
        $reply->message       = $text;
        $reply->modified_time = null;
        $reply->thankyou      = $thankyou;

        return $reply;
    }

    private function data(?KunenaTopic $topic = null, ?KunenaMessage $first = null, string $image = '', array $messages = [], array $options = []): array
    {
        return KunenaStructuredData::discussionForumPosting($topic ?? $this->topic(), $first ?? $this->message(), $messages, ['image' => $image] + $options);
    }

    private static function json(array $data): string
    {
        return KunenaStructuredData::encode($data);
    }

    public function testTheTypeOfTheData(): void
    {
        $data = $this->data();

        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('DiscussionForumPosting', $data['@type']);
        $this->assertSame('2024-05-06T07:08:09+00:00', $data['datePublished']);
        $this->assertSame(['@type' => 'Organization', 'name' => 'The Board', 'url' => self::HOST . '/'], $data['publisher']);
    }

    public function testTheAuthorIsTheFirstPoster(): void
    {
        $data = $this->data();

        $this->assertSame(['@type' => 'Person', 'name' => 'First Poster', 'url' => self::HOST . '/forum/user/5'], $data['author']);
    }

    public function testAGuestAuthorHasNoAddress(): void
    {
        $data = $this->data($this->topic(['first' => $this->user('A guest', false)]));

        $this->assertSame(['@type' => 'Person', 'name' => 'A guest'], $data['author']);
    }

    public function testAnAbsoluteProfileAddressIsKept(): void
    {
        $data = $this->data($this->topic(['first' => $this->user('Someone', 'https://social.test/profile/5')]));

        $this->assertSame('https://social.test/profile/5', $data['author']['url']);
    }

    public function testTheRepliesAreCommentActions(): void
    {
        $data = $this->data($this->topic(['replies' => 7]));

        $this->assertSame(
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => 7],
            $data['interactionStatistic'],
        );
        $this->assertSame(7, $data['commentCount']);
    }

    public function testTheHiddenTextIsLeftOut(): void
    {
        $data = $this->data(null, $this->message(
            "Visible [hide]secret-hide[/hide] [confidential]secret-conf[/confidential]\n\n [private]secret-priv[/private] end",
        ));

        $this->assertStringContainsString('Visible', $data['text']);
        $this->assertStringContainsString('end', $data['text']);
        $this->assertSame('Visible end', $data['text']);

        foreach (['secret-hide', 'secret-conf', 'secret-priv', '[', '<'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $data['text']);
        }
    }

    public function testAnEmptyTextIsLeftOut(): void
    {
        $data = $this->data(null, $this->message('[hide]only hidden[/hide]'));

        $this->assertArrayNotHasKey('text', $data);
    }

    public function testTheHeadlineIsTheRawSubject(): void
    {
        $data = $this->data($this->topic(['subject' => 'A & B <i>x</i>']));

        $this->assertSame('A & B <i>x</i>', $data['headline']);
    }

    public function testTheUserTextCannotCloseTheScript(): void
    {
        $script = '</script><script>alert(1)</script>';
        $json   = self::json($this->data($this->topic(['subject' => $script]), $this->message('Look ' . $script . ' here')));

        $this->assertStringNotContainsString('<', $json);
        $this->assertStringNotContainsString('</script', $json);
        $this->assertSame($script, json_decode($json, true)['headline']);
    }

    public function testTheAddressesAreAbsolute(): void
    {
        $data = $this->data();

        $this->assertArrayNotHasKey('aggregateRating', $data);
        $this->assertSame(['@type' => 'WebPage', '@id' => $data['url']], $data['mainEntityOfPage']);
        $this->assertSame(['@type' => 'CollectionPage', 'name' => 'News & <Views>', 'url' => self::HOST . '/forum/category?a=1&b=2'], $data['isPartOf']);

        foreach ([$data['url'], $data['discussionUrl'], $data['mainEntityOfPage']['@id'], $data['isPartOf']['url']] as $url) {
            $this->assertStringStartsWith('http', $url);
            $this->assertStringNotContainsString('&amp;', $url);
        }

        $this->assertSame(self::HOST . '/forum/category/12-a-topic?a=1&b=2', $data['url']);
        $this->assertSame($data['url'], $data['discussionUrl']);
    }

    public function testNoDateModifiedWithoutAModification(): void
    {
        $this->assertArrayNotHasKey('dateModified', $this->data(null, $this->message('Text', 0)));
        $this->assertArrayNotHasKey('dateModified', $this->data(null, $this->message('Text', null)));
    }

    public function testTheDateModifiedOfTheFirstMessage(): void
    {
        $data = $this->data(null, $this->message('Text', strtotime('2025-01-02 03:04:05 UTC')));

        $this->assertSame('2025-01-02T03:04:05+00:00', $data['dateModified']);
    }

    public function testAnEmptyImageIsLeftOut(): void
    {
        $this->assertArrayNotHasKey('image', $this->data(null, null, ''));
        $this->assertSame('https://forum.test/a.png', $this->data(null, null, 'https://forum.test/a.png')['image']);
    }

    public function testTheViewsAndTheLikesAreCounted(): void
    {
        $data = $this->data($this->topic(['replies' => 2, 'hits' => 40]), null, '', [], ['firstLikes' => 5]);

        $this->assertSame([
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/CommentAction', 'userInteractionCount' => 2],
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/ViewAction', 'userInteractionCount' => 40],
            ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/LikeAction', 'userInteractionCount' => 5],
        ], $data['interactionStatistic']);
    }

    public function testNoLikesWhenTheyAreNotKnownOrNone(): void
    {
        foreach ([null, 0] as $likes) {
            $data = $this->data($this->topic(['hits' => 40]), null, '', [$this->reply(6, 'Visible')], ['likes' => true, 'firstLikes' => $likes]);

            $this->assertNotContains('https://schema.org/LikeAction', array_column($data['interactionStatistic'], 'interactionType'));
            $this->assertArrayNotHasKey('interactionStatistic', $data['comment'][0]);
        }
    }

    public function testTheRepliesOfThePageAreCommentsInTheOrderOfThePage(): void
    {
        $data = $this->data(null, null, '', [$this->message(), $this->reply(8, 'Second [b]reply[/b]'), $this->reply(5, 'First reply', 0, [3 => 'x', 4 => 'y'])], ['likes' => true]);

        $this->assertCount(2, $data['comment']);
        $this->assertSame(['Second reply', 'First reply'], array_column($data['comment'], 'text'));

        $comment = $data['comment'][1];
        $this->assertSame('Comment', $comment['@type']);
        $this->assertSame(self::HOST . '/forum/category/12-a-topic?mesid=5', $comment['url']);
        $this->assertSame('2024-05-07T08:00:00+00:00', $comment['datePublished']);
        $this->assertSame(['@type' => 'Person', 'name' => 'Replier 5', 'url' => self::HOST . '/forum/user/5'], $comment['author']);
        $this->assertSame(2, $comment['interactionStatistic']['userInteractionCount']);
        $this->assertSame('https://schema.org/LikeAction', $comment['interactionStatistic']['interactionType']);
    }

    public function testNoCommentOfAMessageWhichAGuestDoesNotSee(): void
    {
        $data = $this->data(null, null, '', [
            $this->reply(1, 'The first message is the posting itself'),
            $this->reply(2, 'Waits for approval', 1),
            $this->reply(3, 'Deleted', 2),
            $this->reply(4, '[hide]Only for the users[/hide]'),
            $this->reply(6, 'Visible'),
        ]);

        $this->assertSame(['Visible'], array_column($data['comment'], 'text'));
        $this->assertStringNotContainsString('Only for the users', self::json($data));
    }

    public function testNoCommentWhereTheRepliesAreHiddenForGuests(): void
    {
        $data = $this->data(null, null, '', [$this->reply(6, 'Visible')], ['hideReplies' => true]);

        $this->assertArrayNotHasKey('comment', $data);
        $this->assertStringNotContainsString('Visible', self::json($data));
    }

    public function testNoProfileAddressWhenGuestsMayNotSeeTheProfiles(): void
    {
        KunenaConfig::getInstance()->pubProfile = 0;

        $this->assertSame(['@type' => 'Person', 'name' => 'First Poster'], $this->data()['author']);
    }

    public function testTheTextIsTheWholeMessage(): void
    {
        $text = str_repeat('word ', 300) . 'end';

        $this->assertSame($text, $this->data(null, $this->message($text))['text']);
    }

    /**
     * @param   array<string, string>  $values
     */
    private function profile(array $values = []): KunenaUser
    {
        $values += ['name' => 'Jane Doe', 'username' => 'jdoe', 'personalText' => '', 'signature' => '', 'posts' => 12, 'registerDate' => '2020-01-02 03:04:05'];

        $user = $this->createStub(KunenaUser::class);
        $user->method('getName')->willReturn($values['name']);
        $user->method('getRegisterDate')->willReturn(new KunenaDate($values['registerDate']));
        $user->userid       = 42;
        $user->username     = $values['username'];
        $user->personalText = $values['personalText'];
        $user->signature    = $values['signature'];
        $user->posts        = $values['posts'];
        $user->registerDate = $values['registerDate'];

        return $user;
    }

    public function testTheProfilePage(): void
    {
        $data = KunenaStructuredData::profilePage($this->profile(), ['url' => '/forum/user/42', 'image' => 'https://forum.test/media/kunena/avatars/users/a.png', 'joinDate' => true]);

        $this->assertSame('https://schema.org', $data['@context']);
        $this->assertSame('ProfilePage', $data['@type']);
        $this->assertSame('2020-01-02T03:04:05+00:00', $data['dateCreated']);
        $this->assertSame([
            '@type'                     => 'Person',
            'name'                      => 'Jane Doe',
            'identifier'                => '42',
            'url'                       => self::HOST . '/forum/user/42',
            'image'                     => 'https://forum.test/media/kunena/avatars/users/a.png',
            'agentInteractionStatistic' => ['@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/WriteAction', 'userInteractionCount' => 12],
        ], $data['mainEntity']);
    }

    public function testNoJoinDateNorImageWhichTheForumDoesNotShow(): void
    {
        $data = KunenaStructuredData::profilePage($this->profile());

        $this->assertArrayNotHasKey('dateCreated', $data);
        $this->assertArrayNotHasKey('image', $data['mainEntity']);
        $this->assertArrayNotHasKey('url', $data['mainEntity']);
    }

    public function testTheNameWhichTheForumDoesNotShowIsLeftOut(): void
    {
        foreach ([0, 1] as $username) {
            KunenaConfig::getInstance()->username = $username;

            $data = KunenaStructuredData::profilePage($this->profile());

            $this->assertArrayNotHasKey('alternateName', $data['mainEntity']);
            $this->assertStringNotContainsString('jdoe', KunenaStructuredData::encode($data));
        }
    }

    public function testTheDescriptionIsThePersonalTextElseTheSignature(): void
    {
        $data = KunenaStructuredData::profilePage($this->profile(['personalText' => 'About me', 'signature' => 'My [b]sig[/b]']));
        $this->assertSame('About me', $data['mainEntity']['description']);

        $data = KunenaStructuredData::profilePage($this->profile(['signature' => 'My [b]sig[/b] [hide]secret[/hide]']));
        $this->assertSame('My sig', $data['mainEntity']['description']);
    }

    public function testNoDescriptionWhichTheForumDoesNotShow(): void
    {
        KunenaConfig::getInstance()->personal  = 0;
        KunenaConfig::getInstance()->signature = 0;

        $data = KunenaStructuredData::profilePage($this->profile(['personalText' => 'About me', 'signature' => 'My sig']));

        $this->assertArrayNotHasKey('description', $data['mainEntity']);
    }

    public function testAnEmptyRegisterDateIsNoDateCreated(): void
    {
        // The page gives both choices of the forum: the number of posts stayed in the page without "Show User Statistics".
        $page = Files::read('src/site/src/Controller/User/Item/UserItemDisplay.php');
        $this->assertStringContainsString("'joinDate' => (bool) \$this->config->userlistJoinDate,", $page);
        $this->assertStringContainsString("'posts'    => (bool) \$this->config->showUserStats,", $page);

        $data = KunenaStructuredData::profilePage($this->profile(['registerDate' => '0000-00-00 00:00:00']), ['joinDate' => true]);

        $this->assertArrayNotHasKey('dateCreated', $data);
    }

    public function testTheEncodingKeepsTheLettersAndCannotCloseTheScript(): void
    {
        $json = KunenaStructuredData::encode(['text' => "Café </script> & \xff"]);

        $this->assertStringContainsString('Café', $json);
        $this->assertStringNotContainsString('</', $json);
        $this->assertStringNotContainsString('&', $json);
        $this->assertNotSame('', $json);
    }

    public function testAnAbsoluteUrl(): void
    {
        $this->assertSame(self::HOST . '/forum/x', KunenaStructuredData::absoluteUrl('/forum/x'));
        $this->assertSame(self::HOST . '/forum/x', KunenaStructuredData::absoluteUrl('forum/x'));
        $this->assertSame('http://other.test/a', KunenaStructuredData::absoluteUrl('http://other.test/a'));
        $this->assertSame('', KunenaStructuredData::absoluteUrl(''));
    }
}
