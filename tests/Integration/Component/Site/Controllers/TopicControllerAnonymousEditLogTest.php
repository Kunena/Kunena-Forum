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

namespace Kunena\Tests\Integration\Component\Site\Controllers;

use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Log\KunenaLog;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controllers\TopicController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionProperty;

/**
 * A member who makes his own post anonymous with an edit: the moderation log, which the moderators of the category read, does not name
 * him with the topic of an anonymous post.
 */
class TopicControllerAnonymousEditLogTest extends ControllerTestCase
{
    private const AUTHOR = 42;

    protected array $settings = ['logModeration' => 1, 'pubWrite' => 1, 'userEdit' => 1, 'userEditTime' => 0, 'floodProtection' => 0];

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
        // The entries are written at the end of the request: the test reads them before.
        $this->replace(KunenaLog::class, 'entries', []);
        $this->replace(KunenaLog::class, 'flushRegistered', true);
        $this->user(self::AUTHOR);
        $this->getDBDriver()->setQuery('UPDATE #__kunena_categories SET allowAnonymous = 1')->execute();
        $this->insertRow('#__kunena_topics', [
            'id'            => 1, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'hold' => 0, 'posts' => 1, 'language' => '*',
            'first_post_id' => 1, 'first_post_time' => 1000, 'first_post_userid' => self::AUTHOR,
            'last_post_id'  => 1, 'last_post_time' => 1000, 'last_post_userid' => self::AUTHOR,
        ]);
        $this->insertRow('#__kunena_messages', [
            'id'   => 1, 'parent' => 0, 'thread' => 1, 'catid' => self::CATEGORY, 'userid' => self::AUTHOR, 'name' => 'Author', 'subject' => 'Topic',
            'time' => 1000, 'hold' => 0, 'ip' => '', 'notified' => 1,
        ]);
        $this->insertRow('#__kunena_messages_text', ['mesid' => 1, 'message' => 'Message']);
    }

    private function edit(int $anonymous): array
    {
        $this->runTask('edit', self::AUTHOR, ['mesid' => 1, 'subject' => 'Topic', 'message' => 'Changed text', 'anonymous' => $anonymous], 'post', 'site');
        $this->assertSame([['message' => 'Changed text']], $this->fetchAll('SELECT message FROM #__kunena_messages_text'), json_encode($this->messages));

        return array_map(static fn ($entry) => [$entry->getData()['operation'], (int) $entry->getData()['type']], (new ReflectionProperty(KunenaLog::class, 'entries'))->getValue());
    }

    public function testTheEditOfAnOwnPostIsAnAction(): void
    {
        $this->assertSame([[KunenaLog::LOG_POST_EDIT, KunenaLog::TYPE_ACTION]], $this->edit(0));
    }

    public function testTheEditWhichMakesThePostAnonymousDoesNotNameItsAuthor(): void
    {
        $this->assertSame([], $this->edit(1));
        $this->assertSame([1 => 0], $this->column('#__kunena_messages', 'userid'));
    }

    /**
     * An imported post can have the e-mail address of its author.
     */
    public function testTheAnonymousPostHasNoAddressOfItsAuthor(): void
    {
        $this->getDBDriver()->setQuery("UPDATE #__kunena_messages SET email = 'author@example.org', ip = '192.0.2.1'")->execute();
        $this->edit(1);

        $this->assertSame([['email' => '', 'ip' => '']], $this->fetchAll('SELECT email, ip FROM #__kunena_messages'));
    }
}
