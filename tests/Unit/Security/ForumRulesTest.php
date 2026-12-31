<?php

/**
 * Kunena Component
 *
 * The rules of the read only mode, of the search, of the lists of topics, of the bans, of the uploads, of the plugin manager and of
 * the images and files which are hidden from the guests.
 *
 * @package         Kunena.Tests
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 **/

namespace Kunena\Tests\Unit\Security;

use Kunena\Forum\Administrator\Controller\PluginsController;
use Kunena\Forum\Libraries\Image\KunenaImageHelper;
use Kunena\Forum\Libraries\Upload\KunenaUpload;
use Kunena\Forum\Libraries\User\KunenaBan;
use Kunena\Forum\Site\Model\CategoryModel;
use Kunena\Forum\Site\Model\SearchModel;
use PHPUnit\Framework\TestCase;

class ForumRulesTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src/';

    private function source(string $file): string
    {
        return str_replace("\r\n", "\n", file_get_contents(self::SRC . $file));
    }

    private function needs(string $class): void
    {
        try {
            $there = class_exists($class);
        } catch (\Throwable $e) {
            $there = false;
        }

        if (!$there) {
            $this->markTestSkipped($class . ' needs Joomla.');
        }
    }

    public function testEveryTaskWhichIsRefusedInReadOnlyModeExists(): void
    {
        $parent = $this->source('admin/src/Controller/CategoriesController.php');

        foreach (['Announcement', 'Topic', 'Topics', 'Category', 'User'] as $name) {
            $code = $this->source("site/src/Controllers/{$name}Controller.php");
            $this->assertSame(1, preg_match('/array \$readOnlyRefusedTasks = \[(.*?)\];/s', $code, $list), $name);
            preg_match_all("/'(\w+)'/", $list[1], $tasks);
            $this->assertNotEmpty($tasks[1]);

            foreach ($tasks[1] as $task) {
                $this->assertSame(strtolower($task), $task, 'The names are compared in lower case.');

                if ($task === 'save' && $name === 'Category') {
                    continue;
                }

                $this->assertMatchesRegularExpression('/public function ' . $task . '\(/i', $name === 'Category' ? $code . $parent : $code, "{$name}: {$task}");
            }
        }
    }

    public function testTheTaskIsRefusedByTheNameWhichIsRun(): void
    {
        $code = $this->source('libraries/kunena/src/Controller/KunenaController.php');

        $this->assertStringContainsString("\$name = strtolower(\$dot ? substr((string) \$task, \$dot + 1) : (string) \$task);", $code);
        $this->assertStringContainsString('if ($this->config->readOnly && \in_array($name, $this->readOnlyRefusedTasks, true)) {', $code);
    }

    public function testASearchHasALimitedNumberOfWords(): void
    {
        $this->needs(SearchModel::class);

        $this->assertSame(['one', 'Two', '-three'], SearchModel::limitWords(['one', 'a', 'Two', 'ONE', '-three', 'two']));
        $this->assertCount(SearchModel::MAX_SEARCH_WORDS, SearchModel::limitWords(array_map(static fn (int $i): string => 'word' . $i, range(1, 1500))));
    }

    public function testTheTopicsOfAChannelAreListedByTheRightsInThatChannel(): void
    {
        $this->needs(CategoryModel::class);

        $this->assertSame(
            ' AND ((tt.category_id = 3 AND tt.hold IN (0,1)) OR (tt.category_id = 4 AND tt.hold IN (0)))',
            CategoryModel::holdOfChannels([3, 4], static fn (int $id): string => $id === 3 ? '0,1' : '0')
        );
        $this->assertSame('', CategoryModel::holdOfChannels([], static fn (int $id): string => '0'));
    }

    public function testOnlyTheBanWhichBlockedTheAccountUnblocksIt(): void
    {
        $this->needs(KunenaBan::class);

        $this->assertTrue(KunenaBan::forumBlocked(['blockedByForum' => 1]));
        $this->assertFalse(KunenaBan::forumBlocked(['blockedByForum' => 0]));
        $this->assertFalse(KunenaBan::forumBlocked('{"blockedByForum":0}'));
        $this->assertTrue(KunenaBan::forumBlocked([]), 'A ban of before the note was kept unblocks as before.');
        $this->assertTrue(KunenaBan::forumBlocked(null));
    }

    public function testTheUnfinishedUploadsOfOneOwnerAreCounted(): void
    {
        $this->needs(KunenaUpload::class);

        $folder = sys_get_temp_dir() . '/kunena-unfinished-' . bin2hex(random_bytes(4));
        mkdir($folder);

        foreach (['guest-1', 'guest-2', 'guest-3', 'u12-1', 'guests-1'] as $name) {
            touch($folder . '/' . $name);
        }

        $now = time();
        touch($folder . '/guest-3', $now - 3700);

        $this->assertSame(2, KunenaUpload::unfinished($folder, 'guest', $now));
        $this->assertFileDoesNotExist($folder . '/guest-3', 'An upload which was left an hour ago is removed.');
        $this->assertSame(1, KunenaUpload::unfinished($folder, 'u12', $now));
        $this->assertSame(0, KunenaUpload::unfinished($folder . '/none', 'guest', $now));

        array_map('unlink', glob($folder . '/*'));
        rmdir($folder);
    }

    public function testThePluginManagerIsForThePluginsOfKunena(): void
    {
        $this->needs(PluginsController::class);

        $this->assertTrue(PluginsController::allKunenaPlugins([10, 11], [11, 10]));
        $this->assertFalse(PluginsController::allKunenaPlugins([10, 99], [10]));
        $this->assertFalse(PluginsController::allKunenaPlugins([99], []));
    }

    public function testAPhotoWhichIsTurnedNeedsMoreMemory(): void
    {
        $this->needs(KunenaImageHelper::class);

        $this->assertTrue(KunenaImageHelper::isSafeSize(4000, 3000, 134217728));
        $this->assertFalse(KunenaImageHelper::isSafeSize(4000, 3000, 134217728, 0, KunenaImageHelper::BYTES_PER_PIXEL_TURNED));
        $this->assertFalse(KunenaImageHelper::isTurned(__FILE__));
    }

    public function testAGuestGetsNoAddressOfAHiddenImage(): void
    {
        foreach (['site/src/Controller/Application/Category/Feed/CategoryDisplay.php', 'site/src/Controller/Application/Topics/Feed/TopicsDisplay.php', 'site/src/View/Category/HtmlViewFeed.php'] as $file) {
            $this->assertStringContainsString('KunenaGuestMedia::remove((string) $description)', $this->source($file), $file);
        }

        foreach (['libraries/kunena/src/Forum/Message/KunenaMessage.php', 'libraries/kunena/src/Forum/Topic/KunenaTopic.php'] as $file) {
            $this->assertStringContainsString('KunenaGuestMedia::remove($text)', $this->source($file), $file);
        }

        $this->assertStringContainsString('$this->config->showImgForGuest', $this->source('site/src/Controller/Topic/Item/TopicItemDisplay.php'));
    }

    public function testTheToolsAskForAnAdministratorOfTheForum(): void
    {
        $code = $this->source('admin/src/Controller/ToolsController.php');

        foreach (['diagnostics', 'trashMenu', 'setupcolumnlanguage', 'setupsocials', 'modifysocials', 'deletesocials'] as $method) {
            $this->assertStringContainsString("authorise('core.admin', 'com_kunena')", substr($code, strpos($code, "public function {$method}("), 900), $method);
        }
    }

    /**
     * The links with formatted text count too: the plain text of the message leaves out their addresses.
     */
    public function testTheLinksAreCountedInTheHtml(): void
    {
        $source = $this->source('site/src/Controllers/TopicController.php');

        $this->assertSame(2, substr_count($source, '$this->checkMaxLinks($html . \' \' . KunenaParser::parseBBCode($private), $topic)'));
        $this->assertSame(2, substr_count($source, '$html = KunenaParser::parseBBCode($message->message);'));
        $this->assertStringNotContainsString('checkMaxLinks($text, $topic);', $source);
    }

    /**
     * A message shows 10 articles, and none in a mail: before anything of an article is read.
     */
    public function testTheArticlesOfAMessage(): void
    {
        $source = $this->source('libraries/kunena/src/BBCode/KunenaBBCode.php');
        $start  = (int) strpos($source, 'function DoArticle(');
        $read   = strpos($source, '#__content', $start);
        $mail   = strpos($source, '!empty($bbcode->context)', $start);
        $cap    = strpos($source, '++$bbcode->articles > KunenaBBCode::MAX_ARTICLES', $start);

        $this->assertIsInt($cap);
        $this->assertLessThan($read, $cap);
        $this->assertLessThan($cap, $mail);
        $this->assertMatchesRegularExpression('/public function parse\(\$string\)\s*\{\s*\$this->articles = 0;/', $source);
    }
}
