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

namespace Kunena\Tests\Unit\Security;

use Kunena\Forum\Libraries\Route\KunenaSiteHost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The larger security fixes which came from Kunena 8.0: the host of the links in the e-mails, the names of private files, the
 * notifications, the version of DOMPurify and a few rights. The rules which need a whole site to run are read in the code.
 */
class LargerSecurityFixesTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src/';

    public static function setUpBeforeClass(): void
    {
        if (!\defined('_JEXEC')) {
            \define('_JEXEC', 1);
        }

        if (!class_exists(KunenaSiteHost::class, false) && is_file(self::SRC . 'libraries/kunena/src/Route/KunenaSiteHost.php')) {
            require_once self::SRC . 'libraries/kunena/src/Route/KunenaSiteHost.php';
        }
    }

    private function source(string $file): string
    {
        return (string) file_get_contents(self::SRC . $file);
    }

    /**
     * The code of a method, without its comments.
     */
    private function method(string $file, string $name): string
    {
        $this->assertSame(1, preg_match('/function ' . $name . '\(.*?\n    \}\n/s', $this->source($file), $match), $name);

        return (string) preg_replace('#^\s*//.*$#m', '', $match[0]);
    }

    public static function siteHosts(): array
    {
        return [
            'no address in the configuration'  => ['', 'http://evil.example.test', 'http://evil.example.test'],
            'the configured address'           => ['https://forum.example.test/sub', 'http://evil.example.test', 'https://forum.example.test'],
            'the configured address, a port'   => ['http://forum.example.test:8080/', 'http://evil.example.test', 'http://forum.example.test:8080'],
            'upper case scheme'                => ['HTTPS://forum.example.test', 'http://evil.example.test', 'https://forum.example.test'],
            'no http address configured'       => ['javascript:alert(1)', 'http://forum.example.test', 'http://forum.example.test'],
            'no host configured'               => ['/just/a/path', 'http://forum.example.test', 'http://forum.example.test'],
        ];
    }

    #[DataProvider('siteHosts')]
    public function testTheLinksOfTheMailsUseTheConfiguredSite(string $liveSite, string $request, string $expected): void
    {
        $this->assertSame($expected, KunenaSiteHost::of($liveSite, $request));
    }

    public static function mailFiles(): array
    {
        $files = [];

        foreach (['aurelia', 'system'] as $template) {
            foreach (['report/default', 'subscription/default', 'subscription/moderator'] as $layout) {
                $files[$template . ' ' . $layout] = ['site/template/' . $template . '/layouts/email/' . $layout . '.php'];
            }
        }

        return $files;
    }

    #[DataProvider('mailFiles')]
    public function testAMailTakesNoHostFromTheRequest(string $file): void
    {
        $code = $this->source($file);

        $this->assertDoesNotMatchRegularExpression("/Uri::getInstance\\(\\)->toString\\((\\[|array\\()'scheme', 'host', 'port'/", $code);
        $this->assertStringContainsString('KunenaRoute::siteHost()', $code);
    }

    public function testTheNotificationAddressUsesTheConfiguredSite(): void
    {
        $code = $this->source('libraries/kunena/src/Forum/Message/KunenaMessage.php');

        $this->assertDoesNotMatchRegularExpression("/\\\$url = Uri::getInstance\(\)->toString\(\['scheme', 'host', 'port'\]\)/", $code);
        $this->assertStringContainsString('$url = KunenaRoute::siteHost() . $this->getPermaUrl();', $code);
        $this->assertStringContainsString('return KunenaSiteHost::of(', $this->method('libraries/kunena/src/Route/KunenaRoute.php', 'siteHost'));
    }

    public function testAPrivateFileGetsANameNobodyCanGuess(): void
    {
        $save = $this->method('libraries/kunena/src/Attachment/KunenaAttachment.php', 'save');

        $this->assertStringContainsString('self::PROTECTION_PRIVATE', $save);
        $this->assertStringContainsString('KunenaAttachmentHelper::getAvailableFilename((string) $this->folder, \'\', \'\', true)', $save);
        $this->assertStringContainsString('parent::save()', $save);

        $url = $this->method('libraries/kunena/src/Attachment/KunenaAttachment.php', 'getUrl');

        $this->assertStringContainsString('if (!$protect && !((int) $this->protected & self::PROTECTION_PRIVATE))', $url);
    }

    public function testTheSubscribersOfAnUnpublishedCategoryGetNoNotification(): void
    {
        $code = $this->source('libraries/kunena/src/Access/KunenaAccess.php');

        $this->assertMatchesRegularExpression('/\$subsList = array_diff\(\$allow, \$deny\);.*?\(int\) \$parent->published !== 1.*?\$subsList = \[\];/s', $code);
    }

    private function communityFile(string $class): string
    {
        $file = 'plugins/plg_kunena_community/src/Helper/' . $class . '.php';

        return is_file(self::SRC . $file) ? $file : 'plugins/plg_kunena_community/' . $class . '.php';
    }

    public function testTheJomSocialNotificationHasNoHiddenText(): void
    {
        $code = $this->source($this->communityFile('KunenaActivityCommunity'));

        $this->assertStringContainsString("\$params->set('message', \$message->displayField('message', true, 'email'));", $code);
        $this->assertStringNotContainsString("\$params->set('message', \$message->displayField('message'));", $code);
    }

    public function testTheJomSocialGroupNotificationGoesToTheMembers(): void
    {
        $code = $this->method($this->communityFile('KunenaAccessCommunity'), 'authoriseUsers');

        $this->assertStringContainsString("\$query->select(\$db->quoteName('g.memberid'))", $code);
        $this->assertStringContainsString("\$db->quote('jomsocial')", $code);
        $this->assertStringContainsString("array_map('intval', \$userids)", $code);
    }

    public function testTheTopPollsAreOnlyOfReadableTopics(): void
    {
        $code = $this->method('libraries/kunena/src/Forum/KunenaStatistics.php', 'loadTopPolls');

        $this->assertStringContainsString('getAllowedCategories()', $code);
        $this->assertStringContainsString("whereIn(\$this->_db->quoteName('topic.category_id'), \$categories)", $code);
        $this->assertStringContainsString("quoteName('topic.hold') . ' = 0'", $code);
    }

    public static function feeds(): array
    {
        return [['site/src/Controller/Application/Category/Feed/CategoryDisplay.php'], ['site/src/View/Category/HtmlViewFeed.php']];
    }

    #[DataProvider('feeds')]
    public function testTheNameInAFeedIsEscapedOnce(string $file): void
    {
        $code = $this->source($file);

        $this->assertStringContainsString('->getName($topic->last_post_guest_name, false))', $code, 'the description');
        $this->assertStringContainsString('$username    = KunenaFactory::getUser($userid)->getName($topic->last_post_guest_name, false);', $code, 'the title and the author');
    }

    public function testAProfileGivesTheNameAsTextWhenAsked(): void
    {
        $this->assertStringContainsString('return $profile->getProfileName($this, $visitorname, $escape);', $this->method('libraries/kunena/src/User/KunenaUser.php', 'getName'));
    }

    public static function subscriptionMails(): array
    {
        $files = [];

        foreach (['aurelia', 'system'] as $template) {
            foreach (['default', 'moderator'] as $layout) {
                $files[$template . ' ' . $layout] = ['site/template/' . $template . '/layouts/email/subscription/' . $layout . '.php'];
            }
        }

        return $files;
    }

    #[DataProvider('subscriptionMails')]
    public function testTheHtmlMailEscapesTheNameOfTheAuthor(string $file): void
    {
        $code = $this->source($file);

        $this->assertStringContainsString("htmlspecialchars((string) \$author->getName('???', false), ENT_QUOTES, 'UTF-8')", $code);
        $this->assertStringNotContainsString("\" : \" . \$author->getName('???', false); ?>", $code);
    }

    public static function editors(): array
    {
        return [
            'unminified' => ['media/kunena/core/js/dev/sceditor/sceditor.js', 'media/kunena/core/js/sceditor/sceditor.js'],
            'minified'   => ['media/kunena/core/js/sceditor/sceditor.min.js', null],
        ];
    }

    #[DataProvider('editors')]
    public function testTheEditorHasDomPurifyWithTheFixes(string $file, ?string $other): void
    {
        if (!is_file(self::SRC . $file)) {
            if ($other === null) {
                $this->assertFileDoesNotExist(self::SRC . $file);

                return;
            }

            $file = $other;
        }

        $code = $this->source($file);

        $this->assertMatchesRegularExpression('/version ?= ?"3\.5\.0"/', $code);
        $this->assertStringNotContainsString("version = '2.4.3'", $code);
        $this->assertStringNotContainsString('"3.2.7"', $code);
    }

    public function testAMemberMayNotReportHisOwnPostWhenTheOptionIsOff(): void
    {
        $form = $this->source('site/src/Controller/Topic/Report/TopicReportDisplay.php');
        $task = $this->method('site/src/Controllers/TopicController.php', 'report');

        $this->assertStringContainsString('!$this->config->userReport && (int) $reported->userid === (int) $me->userid', $form);
        $this->assertStringContainsString('!$this->config->userReport && (int) $message->userid === (int) $this->me->userid', $task);
    }

    public function testTheTopicTemplateIsForWhoMayStartATopic(): void
    {
        $code = $this->source('site/src/Controller/Topic/Json/TopicJsonDisplay.php');

        $this->assertStringContainsString("\$category->exists() && \$category->isAuthorised('topic.create')", $code);
        $this->assertStringNotContainsString("tryAuthorise('read')", $code);
    }
}
