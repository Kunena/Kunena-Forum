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
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * An anonymous post in a category where the users see only their own topics: it had no author, so its starter could never open his topic again.
 */
final class AnonymousInHelpdeskTest extends ControllerTestCase
{
    private const int AUTHOR = 42;

    protected array $settings = ['pubWrite' => 1, 'userEdit' => 1, 'userEditTime' => 0, 'floodProtection' => 0];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        \defined('KPATH_FRAMEWORK') || \define('KPATH_FRAMEWORK', \dirname(__DIR__, 5) . '/src/libraries/kunena');

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry(['disableEmoticons' => '1']);
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);
        // A site without the plugin of the inbox: its missing table ended the save.
        $this->getDBDriver()->setQuery('DROP TABLE IF EXISTS #__kunena_inbox')->execute();
        $this->user(self::AUTHOR);
    }

    private function allowAnonymous(int $ownTopicsOnly): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_categories SET allowAnonymous = 1, params = '{\"ownTopicsOnly\":$ownTopicsOnly}' WHERE id = " . self::CATEGORY)->execute();
    }

    /**
     * The authors of the messages after a new topic.
     */
    private function post(int $anonymous): array
    {
        $this->runTask('post', self::AUTHOR, ['catid' => self::CATEGORY, 'subject' => 'Topic', 'message' => 'A text', 'anonymous' => $anonymous], 'post', 'site');

        return array_map(intval(...), array_values($this->column('#__kunena_messages', 'userid')));
    }

    /**
     * With the box of an old form: nothing is posted, not even with the name of the member.
     */
    public function testAnAnonymousTopicIsRefusedWhereTheUsersSeeOnlyTheirOwn(): void
    {
        $this->allowAnonymous(1);

        $this->assertSame([], $this->post(1));
        $this->assertContains('COM_KUNENA_POST_ERROR_ANONYMOUS_FORBITTEN', array_column($this->messages, 0));
    }

    #[TestWith([1, 0, self::AUTHOR])]
    #[TestWith([0, 1, 0])]
    public function testTheOtherPostsStayAsTheyWere(int $ownTopicsOnly, int $anonymous, int $author): void
    {
        $this->allowAnonymous($ownTopicsOnly);

        $this->assertSame([$author], $this->post($anonymous), json_encode($this->messages));
    }

    /**
     * An edit took the topic from its author in the same way.
     */
    public function testAnEditDoesNotMakeThePostAnonymous(): void
    {
        $this->allowAnonymous(1);
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR, 'last_post_id' => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', ['id' => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Name', 'subject' => 'Topic', 'ip' => '', 'time' => 1000, 'hold' => 0, 'notified' => 1]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);

        $this->runTask('edit', self::AUTHOR, ['mesid' => 1, 'subject' => 'Topic', 'message' => 'Changed', 'anonymous' => 1], 'post', 'site');

        $this->assertSame([self::AUTHOR], array_map(intval(...), array_values($this->column('#__kunena_messages', 'userid'))));
        $this->assertSame('Message', $this->fetchAll('SELECT message FROM #__kunena_messages_text')[0]['message']);
    }

    /**
     * The forms need a whole site: their code is read.
     */
    public function testTheFormsAskTheCategory(): void
    {
        foreach (['topic/edit/default', 'message/edit/full', 'message/edit/quickreply'] as $layout) {
            $code = Files::read("src/site/template/aurelia/layouts/$layout.php");

            $this->assertStringContainsString('->allowsAnonymous()', $code, $layout);
            $this->assertStringNotContainsString('->allowAnonymous', $code, $layout);
        }
    }
}
