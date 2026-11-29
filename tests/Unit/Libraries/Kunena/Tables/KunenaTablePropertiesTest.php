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
use Kunena\Tests\Unit\UnitTestCase;
use ReflectionClass;

/**
 * The columns of a row of a table of Kunena, as the getProperties() of Joomla gave them (deprecated since Joomla 4.3, removed in
 * 7.0): the public properties without the internal ones (their names start with "_"); all of them with $public false.
 */
class KunenaTablePropertiesTest extends UnitTestCase
{
    public function testThePublicColumnsOnly(): void
    {
        $this->requireJoomla();

        $table = (new ReflectionClass(PropertiesTable::class))->newInstanceWithoutConstructor();

        $properties = $table->getProperties();

        // The public properties of Table itself (typeAlias) are there too, as with the method of Joomla.
        $this->assertSame(7, $properties['id']);
        $this->assertSame('A subject', $properties['subject']);
        $this->assertArrayNotHasKey('_internal', $properties);
        $this->assertArrayNotHasKey('secret', $properties);
        $this->assertArrayNotHasKey('_exists', $properties);
        $this->assertArrayHasKey('secret', $table->getProperties(false));
        $this->assertArrayHasKey('_internal', $table->getProperties(false));
    }
}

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
