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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Joomla\CMS\Factory;
use Kunena\Forum\Administrator\Controller\TopicController;
use Kunena\Forum\Libraries\Tools\KunenaTopicEditor;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use Kunena\Tests\Unit\Support\Files;

/**
 * The topic editor of the backend: a message which is not saved (without a subject, or changed by somebody else meanwhile) keeps what was
 * typed. "Save & Close" went to the list and "Save" opened the form with the text of the database.
 */
final class TopicControllerRefusedTextTest extends ControllerTestCase
{
    protected array $rights = ['core.admin:com_kunena'];

    protected function controller(): string
    {
        return TopicController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        Factory::$language->method('getPluralSuffixes')->willReturn([]);

        $this->user(4545);
        $this->insertRow('#__kunena_topics', ['id' => 90, 'category_id' => self::CATEGORY, 'subject' => 'Topic', 'posts' => 2, 'first_post_id' => 900, 'last_post_id' => 901]);

        foreach ([900 => 0, 901 => 900] as $id => $parent) {
            $this->insertRow('#__kunena_messages', ['id' => $id, 'parent' => $parent, 'thread' => 90, 'catid' => self::CATEGORY, 'userid' => 4545, 'subject' => 'Topic', 'time' => $id]);
            $this->insertRow('#__kunena_messages_text', ['mesid' => $id, 'message' => "Text $id"]);
        }
    }

    public function testTheTypedTextOfARefusedMessageIsKept(): void
    {
        $changed = KunenaTopicEditor::hash('Topic', 'The text before the edit of another');
        $this->runTask('save', 4545, ['id' => 90, 'topic' => [], 'reason' => 'Typo', 'messages' => [
            900 => ['subject' => '', 'message' => 'A long new text', 'opened' => KunenaTopicEditor::hash('Topic', 'Text 900')],
            901 => ['subject' => 'Topic', 'message' => 'My edit', 'opened' => $changed],
        ]], 'post', 'administrator');

        $this->assertStringContainsString('view=topic&layout=edit&id=90', (string) $this->redirect, 'The form does not close.');
        $this->assertSame(
            ['topic' => 90, 'reason' => 'Typo', 'messages' => [
                900 => ['subject' => '', 'message' => 'A long new text', 'opened' => KunenaTopicEditor::hash('Topic', 'Text 900')],
                901 => ['subject' => 'Topic', 'message' => 'My edit', 'opened' => $changed],
            ]],
            $this->userState[TopicController::REFUSED],
        );
        $this->assertSame([['message' => 'Text 900'], ['message' => 'Text 901']], $this->fetchAll('SELECT message FROM #__kunena_messages_text ORDER BY mesid'));

        // The next save refuses the message of another again: the user is told which one it is and what to do, not only that it failed.
        $shown = array_column($this->messages, 0);
        $this->assertContains('COM_KUNENA_TOPIC_EDIT_CHANGED_MEANWHILE', $shown);
        $this->assertNotContains('COM_KUNENA_TOPIC_EDIT_N_FAILED', $shown);
        $this->assertStringContainsString('value="<?php echo $this->escape($this->reason) ?>"', Files::read('src/admin/tmpl/topic/edit.php'));

        // The form: the typed text, and the rest of the row.
        $this->assertSame(
            [900 => ['subject' => '', 'message' => 'A long new text', 'opened' => 'x', 'name' => 'Ann'], 902 => ['subject' => 'S']],
            KunenaTopicEditor::withRefused(
                [900 => ['subject' => 'Topic', 'message' => 'Text 900', 'name' => 'Ann'], 902 => ['subject' => 'S']],
                [900 => ['subject' => '', 'message' => 'A long new text', 'opened' => 'x'], 77 => ['subject' => 'Of another page']],
            ),
        );
        $this->assertStringContainsString('KunenaTopicEditor::withRefused($this->data[\'messages\']', Files::read('src/admin/src/View/Topic/HtmlView.php'));

        // A save without a refused message forgets it, and closes.
        $this->runTask('save', 4545, ['id' => 90, 'topic' => [], 'messages' => []], 'post', 'administrator');
        $this->assertNull($this->userState[TopicController::REFUSED]);
        $this->assertStringContainsString('view=topics', (string) $this->redirect);
    }
}
