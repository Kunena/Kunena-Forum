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

use Kunena\Forum\Libraries\Upload\KunenaUpload;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The small security fixes of the medium and low faults which came from Kunena 8.0. The rules which need a whole site to run are
 * read in the code.
 */
class SmallSecurityFixesTest extends TestCase
{
    private const SRC = __DIR__ . '/../../../src/';

    public static function setUpBeforeClass(): void
    {
        if (!\defined('_JEXEC')) {
            \define('_JEXEC', 1);
        }

        if (!class_exists(KunenaUpload::class, false)) {
            require_once self::SRC . 'libraries/kunena/src/Upload/KunenaUpload.php';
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

    public static function uploadTypes(): array
    {
        return [
            'a script'                => [['php'], []],
            'a script, upper case'    => [['PHP'], []],
            'a page'                  => [['html', 'svg'], []],
            'a script in a long type' => [['php.txt', 'tar.php'], []],
            'normal types'            => [['jpg', 'tar.gz', '.png'], ['.jpg', '.tar.gz', '.png']],
        ];
    }

    #[DataProvider('uploadTypes')]
    public function testAScriptIsNeverAnUploadType(array $types, array $expected): void
    {
        $upload = KunenaUpload::getInstance($types);
        $valid  = (new \ReflectionProperty(KunenaUpload::class, 'validExtensions'))->getValue($upload);

        $this->assertSame($expected, array_values($valid));
    }

    public function testAFileInAHiddenPartOfItsMessageIsRefused(): void
    {
        $code = $this->method('libraries/kunena/src/Attachment/KunenaAttachment.php', 'authoriseRead');

        $this->assertStringContainsString('$this->isInHiddenPart($user)', $code);

        $hidden = $this->method('libraries/kunena/src/Attachment/KunenaAttachment.php', 'isInHiddenPart');

        $this->assertStringContainsString("['hide']", $hidden);
        $this->assertStringContainsString("'confidential'", $hidden);
        $this->assertStringContainsString('KunenaParser::removeBlocks($text, $tags)', $hidden);
    }

    public function testThePrivateFileOfAReplyNeedsTheReply(): void
    {
        $code = $this->source('libraries/kunena/src/Attachment/KunenaAttachment.php');

        $rule = "/authorisePrivate\(\\\$user, \\\$action\);.*?getMessage\(\)->isAuthorised\('read', \\\$user\)/s";

        $this->assertMatchesRegularExpression($rule, $code);
    }

    public function testAFileIsRemovedByWhoMayEditItsMessage(): void
    {
        $code = $this->method('site/src/Controllers/TopicController.php', 'removeattachments');

        $this->assertStringContainsString("\$message->isAuthorised('edit')", $code);
        $this->assertStringContainsString('if ($editable && $this->canManageAttachment($instance->userid))', $code);
    }

    public function testABannedUserReportsNothing(): void
    {
        $code = $this->method('site/src/Controllers/TopicController.php', 'report');

        $this->assertStringContainsString('$this->me->isBanned()', $code);
    }

    public static function tools(): array
    {
        return [['trashMenu'], ['fixLegacy'], ['purgeReStatements'], ['cleanupIP']];
    }

    #[DataProvider('tools')]
    public function testAToolOfTheWholeForumNeedsTheAdministrator(string $tool): void
    {
        $code = $this->method('admin/src/Controller/ToolsController.php', $tool);

        $this->assertStringContainsString("authorise('core.admin', 'com_kunena')", $code);
    }

    public function testARenderingErrorIsEscaped(): void
    {
        $code = $this->source('libraries/kunena/src/Layout/KunenaBase.php');

        $this->assertStringNotContainsString('<b>{$this->_name}</b>: {$e->getMessage()}', $code);
        $this->assertStringContainsString('{$html($e->getMessage())}', $code);
        $layout = $this->source('site/template/system/layouts/bbcode/attachment/unauthorised.php');

        $this->assertStringContainsString('$this->escape($exception->getMessage())', $layout);
    }

    public function testTheAttachmentPageSendsNoScript(): void
    {
        $code = $this->source('site/src/Controller/Application/Attachment/Initial/AttachmentDisplay.php');

        $this->assertStringContainsString('X-Content-Type-Options: nosniff', $code);
        $this->assertStringContainsString("Content-Security-Policy: default-src 'none'", $code);
    }

    public static function listModels(): array
    {
        return [['AttachmentsModel'], ['LogsModel']];
    }

    #[DataProvider('listModels')]
    public function testTheDirectionOfAListIsAscOrDesc(string $model): void
    {
        $this->assertMatchesRegularExpression("/\['ASC', 'DESC'\]/", $this->source('admin/src/Model/' . $model . '.php'));
    }

    public function testARatingIsOneToFiveStars(): void
    {
        $code = $this->method('site/src/Controllers/TopicController.php', 'setrate');

        $this->assertStringContainsString('if ($starid < 1 || $starid > 5)', $code);
    }

    public function testAMoveNeedsTheRightToWriteInTheTarget(): void
    {
        $code = $this->method('site/src/Controllers/TopicController.php', 'move');

        $this->assertStringContainsString("\$target->isAuthorised('reply') || \$target->getCategory()->isAuthorised('moderate')", $code);
        $this->assertStringContainsString("\$target->isAuthorised('topic.create') || \$target->isAuthorised('moderate')", $code);
    }
}
