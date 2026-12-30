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

namespace Kunena\Tests\Integration\Component\Administrator\Controller;

use Joomla\CMS\Factory;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Kunena\Forum\Administrator\Controller\TrashsController;
use Kunena\Forum\Administrator\Model\TrashsModel;

/**
 * The controller with its model: the factory of the component is not there in the tests.
 */
class PurgeTestController extends TrashsController
{
    public function getModel($name = '', $prefix = '', $config = []): BaseDatabaseModel
    {
        return new TrashsModel();
    }
}
