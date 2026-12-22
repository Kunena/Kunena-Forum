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

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The security fixes which came from Kunena 8.0: the rules which need a whole site to run are read in the code.
 */
class PortedSecurityFixesTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src/';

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

    public function testTheFilesOfARefusedTopicAreNotDeleted(): void
    {
        $code = $this->method('site/src/Controllers/TopicsController.php', 'permdel');

        $this->assertStringContainsString("!\$topic->tryAuthorise('permdelete', null, false)", $code);
        $this->assertStringNotContainsString('getMessagesByTopics($ids)', $code);
        $this->assertStringContainsString("array_keys(\$messages) ?: [0]", $code);
    }

    public static function loginForms(): array
    {
        return [['desktop'], ['mobile']];
    }

    #[DataProvider('loginForms')]
    public function testTheAddressOfTheLoginFormIsEscaped(string $layout): void
    {
        $code = $this->source('site/template/aurelia/layouts/widget/login/login/' . $layout . '.php');

        $this->assertSame(1, preg_match('/<form [^\n]*action="([^\n]*?)" method/', $code, $match));
        $this->assertSame('<?php echo $this->escape((string) KunenaRoute::current(true)); ?>', $match[1]);
    }

    public static function namesInAddresses(): array
    {
        return [['$category->alias'], ['$topic->subject'], ['$profile->getName()']];
    }

    #[DataProvider('namesInAddresses')]
    public function testAnAddressNamesOnlyWhatTheVisitorMayRead(string $name): void
    {
        $code = $this->method('site/src/Service/Router.php', 'build');

        foreach (explode("\n", $code) as $line) {
            if (str_contains($line, $name)) {
                $this->assertStringContainsString('self::mayName(' . strtok($name, '-') . ') ?', $line);
            }
        }

        $this->assertStringContainsString($name, $code);
        $this->assertStringNotContainsString('Helper::get($catid)->alias', $code);
        $this->assertStringNotContainsString('Helper::get($id)->subject', $code);
    }

    public static function hiddenTextPlaces(): array
    {
        return [
            ['libraries/kunena/src/Forum/Message/KunenaMessage.php'],
            ['libraries/kunena/src/Forum/Topic/KunenaTopic.php'],
            ['libraries/kunena/src/Html/KunenaParser.php'],
            ['site/src/Controller/Application/Category/Feed/CategoryDisplay.php'],
            ['site/src/Controller/Application/Topics/Feed/TopicsDisplay.php'],
            ['site/src/Controller/Topic/Item/TopicItemDisplay.php'],
            ['site/src/View/Category/HtmlViewFeed.php'],
        ];
    }

    #[DataProvider('hiddenTextPlaces')]
    public function testTheHiddenPartsAreTakenOutWithTheParser(string $file): void
    {
        $code = $this->source($file);

        $this->assertStringContainsString('::removeBlocks(', $code);
        $this->assertDoesNotMatchRegularExpression('/preg_replace\([^\n]*(?:confidential|hide)/', $code);
    }

    public function testThePluginManagerAsksForTheRightOfJoomla(): void
    {
        $file = 'admin/src/Controller/PluginsController.php';
        $code = $this->method($file, 'execute');

        $this->assertLessThan(strpos($code, 'parent::execute('), strpos($code, 'mayManagePlugins('));
        $this->assertStringContainsString("authorise('core.manage', 'com_plugins')", $this->method($file, 'mayManagePlugins'));
    }

    public function testTheSyncOfTheUsersDeletesNoAccountsWithoutTheRight(): void
    {
        $code  = $this->method('admin/src/Controller/ToolsController.php', 'syncUsers');
        $right = strpos($code, "authorise('core.admin', 'com_kunena')");

        $this->assertNotFalse($right);
        $this->assertLessThan(strpos($code, 'if ($userAdd)'), $right);
        $this->assertStringContainsString("\$userDelLife && !\$my->authorise('core.delete', 'com_users')", $code);
        $this->assertStringContainsString("\$user->authorise('core.admin')", $code);
        $this->assertDoesNotMatchRegularExpression("/delete\\(\\\$db->quoteName\\('#__users'\\)\\)/", $code);
    }

    public function testABanDoesNotUnblockAnAccountOfJoomla(): void
    {
        $code = $this->method('libraries/kunena/src/User/KunenaBan.php', 'save');

        $this->assertStringNotContainsString('$user->block != ', $code);
        $this->assertMatchesRegularExpression('/elseif \(!\$blocks && \$blockedBy && \$user->block && self::forumBlocked\(\$this->params\)\) \{\s+\$user->block = 0;/', $code);
        $this->assertSame(1, substr_count($code, '$user->block = 0;'));
    }

    public function testTheTitleInSmartSearchIsText(): void
    {
        $code = $this->source('plugins/plg_finder_kunena/src/Extension/Kunena.php');

        $this->assertMatchesRegularExpression('/\$item->title = htmlspecialchars\(/', $code);
        $this->assertSame(1, substr_count($code, '$item->title = '));
    }
}
