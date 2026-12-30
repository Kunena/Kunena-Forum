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

namespace Kunena\Tests\Unit\Libraries\Kunena\Tables;

use Kunena\Forum\Libraries\Tables\KunenaTable;

/**
 * A table of the test with a public column, an internal property and a protected one.
 */
class PropertiesTable extends KunenaTable
{
    public $id = 7;

    public $subject = 'A subject';

    public $_internal = 'internal';

    protected $secret = 'secret';
}
