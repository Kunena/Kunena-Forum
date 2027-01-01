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

use Joomla\CMS\Factory;
use Joomla\Input\Input;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Template\KunenaTemplate;
use Kunena\Forum\Site\Controller\Announcement\Edit\AnnouncementEditDisplay;
use Kunena\Forum\Site\Controllers\AnnouncementController;
use Kunena\Tests\Integration\Component\ControllerTestCase;
use ReflectionClass;

/**
 * An announcement which is refused (without a title): the form was shown again without its text.
 */
final class AnnouncementControllerRefusedTest extends ControllerTestCase
{
    private const int ADMIN = 10;

    protected array $settings = ['showAnnouncement' => 1, 'logModeration' => 0, 'sefRedirect' => 0];

    protected function controller(): string
    {
        return AnnouncementController::class;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $template         = $this->createStub(KunenaTemplate::class);
        $template->params = new Registry();
        $this->replace(KunenaTemplate::class, '_instances', ['agora' => $template]);

        $this->user(self::ADMIN);
        $this->insertRow('#__kunena_user_categories', ['user_id' => self::ADMIN, 'category_id' => 0, 'role' => 2, 'params' => '']);
    }

    /**
     * The text in the form of a new announcement.
     */
    private function form(): string
    {
        $class   = new ReflectionClass(AnnouncementEditDisplay::class);
        $display = $class->newInstanceWithoutConstructor();

        foreach (['input' => new Input([]), 'options' => new Registry(), 'app' => Factory::$application, 'config' => KunenaConfig::getInstance()] as $name => $value) {
            $class->getProperty($name)->setValue($display, $value);
        }

        $class->getMethod('before')->invoke($display);

        return (string) $display->announcement->description;
    }

    public function testTheTextOfARefusedAnnouncementIsShownAgainOnce(): void
    {
        $this->runTask('save', self::ADMIN, ['title' => '', 'description' => 'A long [b]text[/b]', 'sdescription' => 'Short'], 'post', 'site');

        $this->assertOnlyMessage('COM_KUNENA_LIB_TABLE_ANNOUNCEMENTS_ERROR_NO_TITLE', 'error');
        $this->assertSame('A long [b]text[/b]', $this->form());
        $this->assertSame('', $this->form());
    }
}
