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

use Kunena\Forum\Libraries\Api\KunenaApiReply;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\User\KunenaUser;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

/**
 * The rules of a reply posted through the REST API: its fields, the flood protection, the identical messages, the links and the
 * moderation of the new users.
 */
final class KunenaApiReplyTest extends UnitTestCase
{
    /**
     * The tags of the forum are in the parser, which loads its library from this folder.
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }
    }

    public function testTheFieldsAreReadFlat(): void
    {
        $this->assertSame(
            ['topic_id' => 12, 'parent_id' => 0, 'message' => 'Hello', 'subscribe' => true],
            KunenaApiReply::fields(['topic_id' => 12, 'message' => '  Hello ', 'subscribe' => 1]),
        );
    }

    public function testTheFieldsAreReadAsJsonApi(): void
    {
        $this->assertSame(
            ['topic_id' => 0, 'parent_id' => 7, 'message' => 'Hi', 'subscribe' => false],
            KunenaApiReply::fields(['data' => ['type' => 'posts', 'attributes' => ['parent_id' => '7', 'message' => 'Hi']]]),
        );
    }

    /**
     * The message is the text which is stored and which the parser reads: the parser drops the control characters, and the save of the
     * message takes out the tags of the temporary attachments. The checks of the text must see the tag which is on the page.
     */
    public static function storedTexts(): array
    {
        return [
            'control characters'             => ["\x00One\ttwo\r\n[u\x01rl=203.0.113.5]\u{e9}[/u\x1Frl]\x0B", "One\ttwo\r\n[url=203.0.113.5]\u{e9}[/url]"],
            'a temporary attachment'         => ['One[attachment:1]a.png[/attachment]', 'One'],
            'one in the name of a tag'       => ['[u[attachment:1][/attachment]rl=203.0.113.5]x', '[u rl=203.0.113.5]x'],
            'one in another one'             => ['x[attach[attachment:1]a[/attachment]ment:2]b[/attachment]', 'x[attach ment:2]b[/attachment]'],
            'one with a control character'   => ["x[attach\x02ment:1]a[/attachment]", 'x'],
            'an attachment which was stored' => ['[attachment=1]a.png[/attachment]', '[attachment=1]a.png[/attachment]'],
        ];
    }

    #[DataProvider('storedTexts')]
    public function testTheMessageIsTheTextWhichIsStored(string $message, string $text): void
    {
        $this->assertSame($text, KunenaApiReply::fields(['topic_id' => 12, 'message' => $message])['message']);
        $this->assertSame($text, trim(preg_replace('/\[attachment\:\d+\].*?\[\/attachment\]/u', '', $text)));
    }

    public static function badBodies(): array
    {
        return [
            'no body'                 => [null],
            'no topic'                => [['message' => 'Hello']],
            'a topic which is no id'  => [['topic_id' => '12abc', 'message' => 'Hello']],
            'a negative topic'        => [['topic_id' => -3, 'message' => 'Hello']],
            'no message'              => [['topic_id' => 12]],
            'a message which is no text' => [['topic_id' => 12, 'message' => ['Hello']]],
            'only tags'               => [['topic_id' => 12, 'message' => '[b] [/b]']],
            'a message which is too long' => [['topic_id' => 12, 'message' => str_repeat("a\n", 40000)]],
        ];
    }

    #[DataProvider('badBodies')]
    public function testABadBodyIsABadRequest(mixed $body): void
    {
        try {
            KunenaApiReply::fields($body);
            $this->fail('no exception');
        } catch (RuntimeException $e) {
            $this->assertSame(400, $e->getCode());
        }
    }

    public static function texts(): array
    {
        return [
            'text'                 => ['Hello', true],
            'text in tags'         => ['[b]Hello[/b]', true],
            'an image only'        => ['[img]https://example.com/a.png[/img]', true],
            'empty tags and space' => ["[i]\n [/i]  ", false],
            'nothing'              => ['', false],
            'a word in brackets'   => ['[Solved]', true],
            'a tag with a value'   => ['[size=4][/size][*]', false],
            'a character without a width' => ["\u{200B}", false],
            'a no-break space'     => ["[b]\u{A0}[/b]\u{FEFF}", false],
            'a video without address' => ['[video][/video]', false],
            'an attachment without a name' => ["[attachment] \n[/ATTACHMENT]", false],
            'a video with a type'  => ['[video type=youtube]abc[/video]', true],
            'an attachment by id'  => ['[attachment=12][/attachment]', true],
            'an emoji with a joiner' => ["\u{1F468}\u{200D}\u{1F469}", true],
        ];
    }

    #[DataProvider('texts')]
    public function testAMessageMustHaveText(string $message, bool $has): void
    {
        $this->assertSame($has, KunenaApiReply::hasText($message));
    }

    public static function floods(): array
    {
        // last post, now, option, moderator, flood
        return [
            'within the time'         => [995, 1000, 10, false, true],
            'after the time'          => [990, 1000, 10, false, false],
            'the option is off'       => [999, 1000, 0, false, false],
            'a moderator'             => [999, 1000, 10, true, false],
            'the first post'          => [0, 1000, 10, false, false],
        ];
    }

    #[DataProvider('floods')]
    public function testTheFloodProtection(int $last, int $now, int $seconds, bool $moderator, bool $flood): void
    {
        $this->assertSame($flood, KunenaApiReply::isFlood($last, $now, $seconds, $moderator));
    }

    public static function duplicates(): array
    {
        $now = 10000;

        // last author, last text, last time, user, text, duplicate
        return [
            'the same reply again'      => [5, 'Hello', $now - 10, 5, ' Hello ', true],
            'later'                     => [5, 'Hello', $now - KunenaApiReply::DUPLICATE_SECONDS - 1, 5, 'Hello', false],
            'another text'              => [5, 'Hello', $now - 10, 5, 'Hello!', false],
            'another user'              => [6, 'Hello', $now - 10, 5, 'Hello', false],
        ];
    }

    #[DataProvider('duplicates')]
    public function testAnIdenticalReplyIsNotPostedTwice(int $lastUser, string $lastText, int $lastTime, int $user, string $text, bool $duplicate): void
    {
        $this->assertSame($duplicate, KunenaApiReply::isDuplicate($lastUser, $lastText, $lastTime, $user, $text, 10000));
    }

    public function testTheNewUsersWaitForAModerator(): void
    {
        $this->assertTrue(KunenaApiReply::holdsNewUser(false, 2, 5));
        $this->assertFalse(KunenaApiReply::holdsNewUser(false, 5, 5));
        $this->assertFalse(KunenaApiReply::holdsNewUser(true, 0, 5));
        $this->assertFalse(KunenaApiReply::holdsNewUser(false, 0, 0));
    }

    public static function links(): array
    {
        return [
            'a url tag'    => ['See [url=https://example.com]this[/url]', true],
            'an image'     => ['[img]a.png[/img]', true],
            'a bare link'  => ['See https://example.com', true],
            'www'          => ['See www.example.com', true],
            'plain text'   => ['See the topic about www', false],
            // The site makes links of these too, and the form removes them.
            'ftp'          => ['Get ftp://files.example.com/a', true],
            'www2'         => ['See www2.example.com', true],
            'an e-mail'    => ['Write to spam@example.com', true],
        ];
    }

    /**
     * The links are counted as the site shows them: the form of the site counts the links of the shown text. Only the addresses
     * with a scheme were counted, so a reply of the API passed the limit with [url=example.com] or www.example.com, and an address
     * written as the text of its own [url] tag, or one in a block of code, was counted where the site shows no second link.
     */
    public static function counted(): array
    {
        return [
            'the site without a slash'  => ['[url=index.php?option=com_content&id=1]a[/url] [url]index.php[/url] [url=index.php.example/x]b[/url]', 1],
            'url tags without a scheme' => [str_repeat('[url=spam.example/x]x[/url] ', 3), 3],
            'www without a scheme'      => ['www.spam.example and www3.other.example', 2],
            'an address without scheme' => ['[url=//spam.example/a]a[/url]', 1],
            'a tag with its address'    => ['[url=https://a.example]https://a.example[/url]', 1],
            'a url tag with the link'   => ['[url]https://a.example/b[/url]', 1],
            'in a block of code'        => ['[code]https://a.example[/code]', 0],
            'a path of the site'        => ['[url=/forum/topic]here[/url]', 0],
            'the site without scheme'   => ['[url=forum.example.org/a]a[/url] www.forum.example.org/b', 0],
        ];
    }

    #[DataProvider('counted')]
    public function testTheLinksAreCountedAsTheSiteShowsThem(string $message, int $count): void
    {
        $this->assertSame($count, KunenaApiReply::externalLinks($message, 'forum.example.org'));
    }

    #[DataProvider('links')]
    public function testTheLinksAndImagesOfANewUser(string $message, bool $has): void
    {
        $this->assertSame($has, KunenaApiReply::hasLinksOrImages($message));
    }

    public function testTheLinksToTheSiteDoNotCount(): void
    {
        $message = 'https://forum.example.org/a https://www.forum.example.org/b [url=http://other.com/x]x[/url] https://third.net';

        $this->assertSame(2, KunenaApiReply::externalLinks($message, 'forum.example.org'));
        $this->assertSame(0, KunenaApiReply::externalLinks('no links', 'forum.example.org'));
    }

    public static function addresses(): array
    {
        return [
            'another site'                  => ['https://203.0.113.5/a', 1],
            'another site without a scheme' => ['//203.0.113.5/a', 1],
            'a backslash is a slash'        => ['/\203.0.113.5', 1],
            'the site as the user'          => ['https://forum.example.org:x@203.0.113.5/', 1],
            'the site after a backslash'    => ['https://203.0.113.5\@forum.example.org/', 1],
            'the site after a fragment'     => ['https://203.0.113.5#@forum.example.org/', 1],
            'an address which is broken'    => ['///203.0.113.5', 1],
            'one which only the page knows' => ['', 1],
            'the site'                      => ['https://www.Forum.example.org:8080/a?b=c', 0],
            'the site without a scheme'     => ['//forum.example.org/a', 0],
            'a path of the site'            => ['/forum/topic:80', 0],
        ];
    }

    #[DataProvider('addresses')]
    public function testTheAddressesOfOtherSites(string $address, int $count): void
    {
        $this->assertSame($count, KunenaApiReply::otherSites([$address], 'forum.example.org'));
        $this->assertSame(2 * $count, KunenaApiReply::otherSites([$address, '/a', $address], 'www.forum.example.org'));
    }

    public function testNoReplyInReadOnlyMode(): void
    {
        $this->requireJoomla();

        // The site hides the reply buttons in read-only mode (isAuthorised()), but reply() checked tryAuthorise() only, which does
        // not know the mode: a member with an API token posted his reply. It is refused before anything is read or saved.
        $config = (new ReflectionClass(KunenaConfig::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(KunenaConfig::class, 'config'))->setValue($config, ['readOnly' => 1]);
        $instance = new ReflectionProperty(KunenaConfig::class, 'instance');
        $saved    = $instance->getValue();
        $instance->setValue(null, $config);

        try {
            KunenaApiReply::reply(self::bare(KunenaUser::class, ['userid' => 50, '_exists' => true]), [
                'topic_id' => 99999999, 'parent_id' => 0, 'message' => 'Hello', 'subscribe' => false,
            ]);
            $this->fail('no exception');
        } catch (RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        } finally {
            $instance->setValue(null, $saved);
        }
    }

    /**
     * The answer of the flood protection tells the seconds which are left, as the form of the site: it gave the whole window ("wait 30
     * seconds" 25 seconds after the last post). (The reply needs a whole forum: its code is read.)
     */
    public function testTheFloodAnswerHasTheSecondsLeft(): void
    {
        $source = Files::read('src/libraries/kunena/src/Api/KunenaApiReply.php');

        $this->assertStringContainsString("Text::sprintf('COM_KUNENA_POST_TOPIC_FLOOD', KunenaFloodPolicy::secondsToWait(\$now, (int) \$config->floodProtection, [\$lastPost]))", $source);
        $this->assertStringNotContainsString("Text::sprintf('COM_KUNENA_POST_TOPIC_FLOOD', (int) \$config->floodProtection)", $source);
    }
    /**
     * A client which sends the choice as a text: "false" is not empty, and the user was subscribed.
     */
    public function testSubscribeAsAText(): void
    {
        foreach ([[true, true], [1, true], ['1', true], ['true', true], [false, false], ['false', false], ['0', false], [0, false], [null, false], [[], false]] as [$value, $subscribe]) {
            $this->assertSame($subscribe, KunenaApiReply::fields(['topic_id' => 12, 'message' => 'Hello', 'subscribe' => $value])['subscribe'], json_encode($value));
        }
    }
}
