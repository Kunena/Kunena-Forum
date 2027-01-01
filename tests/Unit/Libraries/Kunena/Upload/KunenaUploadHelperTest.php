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

namespace Kunena\Tests\Unit\Libraries\Kunena\Upload;

use Kunena\Forum\Libraries\Upload\KunenaUploadHelper as T;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * An uploaded file gets a safe name in lower case which is not taken in its folder.
 */
final class KunenaUploadHelperTest extends UnitTestCase
{
    public function testAFreeName(): void
    {
        $taken  = ['smile.png' => true, 'smile-2.png' => true, 'readme' => true];
        $exists = static fn (string $name): bool => isset($taken[$name]);

        $this->assertSame('grin.png', T::uniqueName('Grin.PNG', $exists));
        $this->assertSame('smile-3.png', T::uniqueName('smile.png', $exists));
        $this->assertSame('readme-2', T::uniqueName('README', $exists));
    }

    public function testAnUnsafeName(): void
    {
        $none = static fn (): false => false;

        // The folders of the name are gone (File::makeSafe()): it stays in the folder of the upload.
        $this->assertSame('etcpasswd', T::uniqueName('../../etc/passwd', $none));
        $this->assertNull(T::uniqueName('...', $none));
        $this->assertNull(T::uniqueName('', $none));
    }

    public function testNoFreeNameLeft(): void
    {
        $this->assertNull(T::uniqueName('smile.png', static fn (): true => true));
    }

    /**
     * The database keeps 50 characters of the picture of a smiley: one with a longer name was uploaded, and no smiley could use it.
     */
    public function testALongNameIsShortened(): void
    {
        $long = str_repeat('a', 80) . '.png';

        $this->assertSame(str_repeat('a', 42) . '.png', T::uniqueName($long, static fn (): false => false));
        $this->assertSame(str_repeat('a', 42) . '-999.png', T::uniqueName($long, static fn (string $name): bool => !str_contains($name, '-999')));
    }
}
