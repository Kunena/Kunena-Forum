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

namespace Kunena\Tests\Unit\Libraries\Kunena\Form;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\User\User;
use Joomla\Event\Dispatcher;
use Kunena\Forum\Libraries\Exception\KunenaValidationException;
use Kunena\Forum\Libraries\Form\KunenaFormValidator;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * The validation of a form as FormModel::validate() makes it, with an exception for refused data (FormModel keeps its reasons with
 * setError(), which the controllers read with the deprecated getError() and getErrors()).
 */
final class KunenaFormValidatorTest extends UnitTestCase
{
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireJoomla();

        // An application with its dispatcher, no plugin, and the texts as their keys.
        $application = $this->createStub(CMSApplicationInterface::class);
        $application->method('getDispatcher')->willReturn(new Dispatcher());
        $language = $this->createStub(Language::class);
        $language->method('_')->willReturnArgument(0);

        $plugins     = new ReflectionProperty(PluginHelper::class, 'plugins');
        $this->saved = ['application' => Factory::$application, 'language' => Factory::$language, 'plugins' => $plugins->getValue()];
        $plugins->setValue(null, []);
        Factory::$application = $application;
        Factory::$language    = $language;
    }

    protected function tearDown(): void
    {
        if ($this->saved) {
            Factory::$application = $this->saved['application'];
            Factory::$language    = $this->saved['language'];
            (new ReflectionProperty(PluginHelper::class, 'plugins'))->setValue(null, $this->saved['plugins']);
        }

        parent::tearDown();
    }

    private function form(): Form
    {
        $form = new Form('kunena-validator-test-' . bin2hex(random_bytes(4)));
        $form->load('<form><field name="title" type="text" label="TITLE" required="true" filter="string"/></form>');

        // A guest (the filters of the form ask for the current user, which needs a session otherwise).
        $form->setCurrentUser(new User());

        return $form;
    }

    public function testValidDataComesBackFiltered(): void
    {
        $this->assertSame(['title' => 'A title'], KunenaFormValidator::validate($this->form(), ['title' => 'A title']));
    }

    public function testRefusedDataIsAnExceptionWithItsReasons(): void
    {
        try {
            KunenaFormValidator::validate($this->form(), ['title' => '']);
            $this->fail('The empty required field is refused.');
        } catch (KunenaValidationException $e) {
            $this->assertNotSame([], $e->getMessages());
            $this->assertStringContainsString('JLIB_FORM_VALIDATE_FIELD_REQUIRED', $e->getMessage());
        }
    }
}
