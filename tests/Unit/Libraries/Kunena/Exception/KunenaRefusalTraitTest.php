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

namespace Kunena\Tests\Unit\Libraries\Kunena\Exception;

use Exception;
use Kunena\Forum\Libraries\Exception\KunenaException;
use Kunena\Forum\Libraries\Exception\KunenaRefusalTrait;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The reason of a refused save (a plugin which stops it calls setError()) reaches the message of the exception.
 */
final class KunenaRefusalTraitTest extends UnitTestCase
{
    private function object(): object
    {
        return new class () {
            use KunenaRefusalTrait;

            public function fail(string $fallback): never
            {
                $this->failWithRefusal($fallback);
            }

            public function begin(): void
            {
                $this->resetRefusal();
            }
        };
    }

    private function messageOf(object $object): string
    {
        try {
            $object->fail('Fallback');
        } catch (KunenaException $e) {
            return $e->getMessage();
        }
    }

    public function testTheReasonIsTheMessage(): void
    {
        $object = $this->object();

        $this->assertSame('Fallback', $this->messageOf($object));

        $object->setError('Not allowed');
        $this->assertSame('Not allowed', $this->messageOf($object));

        $object->setError(new Exception('Broken'));
        $this->assertSame('Broken', $this->messageOf($object));

        $object->begin();
        $this->assertSame('Fallback', $this->messageOf($object), 'a reason of an earlier save is not used again');
    }

    public function testTheErrorsAreReadAsJoomlaDoes(): void
    {
        $object = $this->object();
        $broken = new Exception('Broken');

        $this->assertFalse($object->getError());

        $object->setError('First');
        $object->setError($broken);

        $this->assertSame('Broken', $object->getError());
        $this->assertSame($broken, $object->getError(null, false));
        $this->assertSame('First', $object->getError(0));
        $this->assertFalse($object->getError(2));
    }
}
