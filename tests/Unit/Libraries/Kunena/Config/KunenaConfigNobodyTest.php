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

namespace Kunena\Tests\Unit\Libraries\Kunena\Config;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionProperty;

/**
 * "Allow Image Uploads" and "Allow File Uploads" on "Nobody" (the empty value) gave the default: every registered user could upload.
 */
class KunenaConfigNobodyTest extends UnitTestCase
{
    /**
     * The options as the forum reads them from the parameters of the component.
     */
    private function options(array $params): array
    {
        $this->requireJoomla();

        $components = new ReflectionProperty(ComponentHelper::class, 'components');
        $before     = $components->getValue();
        $components->setValue(null, ['com_kunena' => new ComponentRecord(['enabled' => 1, 'params' => new Registry($params)])]);

        try {
            return self::invoke(KunenaConfig::class, 'buildConfig');
        } finally {
            $components->setValue(null, $before);
        }
    }

    public function testNobodyIsNotTheDefault(): void
    {
        $options = $this->options(['imageUpload' => '', 'fileUpload' => '']);

        $this->assertSame('', $options['imageUpload']);
        $this->assertSame('', $options['fileUpload']);
    }

    public function testAnotherChoiceAndNoChoiceStay(): void
    {
        $this->assertSame('admin', $this->options(['imageUpload' => 'admin'])['imageUpload']);
        $this->assertSame('registered', $this->options([])['fileUpload']);
    }
}
