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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * A quick reply which is refused (the flood protection, a word which is not allowed...) opens the form of the reply, which shows what was
 * written: the member came back to the topic, with an empty box, and the text turned up in a later reply in the place of its quote.
 */
final class TopicControllerRefusedQuickReplyTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    protected array $settings = ['pubWrite' => 1, 'quickReply' => 1, 'floodProtection' => 1000];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // The file of the parser loads its library.
        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        // The parser of the checks of the text reads the settings of the template.
        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        $this->user(self::AUTHOR);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id'   => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => 'Topic',
            'time' => time(), 'hold' => 0, 'ip' => '', 'notified' => 1,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
    }

    /**
     * @param   array<string, int>  $request
     */
    private function reply(array $request): void
    {
        $this->runTask('post', self::AUTHOR, $request + ['catid' => self::CATEGORY, 'parentid' => 1, 'subject' => 'Re: Topic', 'message' => 'My long answer'], 'post', 'site');
        $this->assertSame([1], array_column($this->fetchAll('SELECT id FROM #__kunena_messages'), 'id'), 'The flood protection refuses the reply.');
    }

    public function testARefusedQuickReplyOpensTheFormOfTheReply(): void
    {
        $this->reply(['quickreply' => 1]);

        $this->assertStringContainsString('layout=reply&catid=' . self::CATEGORY . '&id=1&mesid=1', (string) $this->redirect);
        $this->assertSame(2, substr_count(Files::read('src/site/template/aurelia/layouts/message/edit/quickreply.php'), '<input type="hidden" name="quickreply" value="1" />'));
    }

    public function testARefusedReplyOfTheFormGoesBackToItsPage(): void
    {
        $this->reply([]);

        $this->assertStringNotContainsString('layout=reply', (string) $this->redirect);
    }

    /**
     * The box which is always under the posts (the option "Quick reply" of the template) is a quick reply too.
     */
    public function testTheBoxUnderThePostsIsAQuickReply(): void
    {
        $this->assertSame(1, substr_count(Files::read('src/site/template/aurelia/layouts/message/edit/full.php'), '<input type="hidden" name="quickreply" value="1" />'));
    }

    /**
     * "Save draft" of the quick reply, refused (here: no text), went back to the empty box.
     */
    public function testARefusedDraftOfAQuickReplyOpensTheFormOfTheReply(): void
    {
        KunenaConfig::getInstance()->enableDrafts = 1;

        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'parentid' => 1, 'subject' => '', 'message' => ' ', 'savedraft' => 1, 'quickreply' => 1], 'post', 'site');

        $this->assertStringContainsString('layout=reply&catid=' . self::CATEGORY . '&id=1&mesid=1', (string) $this->redirect);
    }
}
