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

namespace Kunena\Tests\Unit\Libraries\Kunena\BBCode;

use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;

/**
 * KunenaBBCode::IsValidEmail() had an empty body, which replaced the check of the parser (the names of methods do not tell the
 * case apart): it gave null for every address. An address of a mailto: link ([url=mailto:...]) was never valid, and an address
 * found in the text was cloaked without its link.
 */
final class KunenaBBCodeValidEmailTest extends UnitTestCase
{
    private const string BBCODE = 'src/libraries/kunena/src/BBCode/KunenaBBCode.php';

    protected function setUp(): void
    {
        // The parser is in the folder External of the library, and the library of the tags is in the file of KunenaBBCode.
        spl_autoload_register(static function ($class): void {
            if (str_starts_with($class, 'Nbbc\\')) {
                $file = Files::path('src/libraries/kunena/External/Nbbc/src/' . substr($class, 5) . '.php');

                if (is_file($file)) {
                    require_once $file;
                }
            }
        });

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCode::class, false)) {
            require_once Files::path(self::BBCODE);
        }
    }

    public static function addresses(): array
    {
        return [
            'an address'                  => ['john.doe@example.com', true],
            'an address with a subdomain' => ['a+b@mail.example.org', true],
            'no @'                        => ['john.doe.example.com', false],
            'no domain'                   => ['john@', false],
            'a script'                    => ['javascript:alert(1)', false],
            'empty'                       => ['', false],
        ];
    }

    #[DataProvider('addresses')]
    public function testTheAddressIsChecked(string $email, bool $valid): void
    {
        $bbcode = (new ReflectionClass(KunenaBBCode::class))->newInstanceWithoutConstructor();

        $this->assertSame($valid, $bbcode->IsValidEmail($email));
    }

    public function testAMailtoLinkWithAnAddressIsAValidUrl(): void
    {
        $bbcode = (new ReflectionClass(KunenaBBCode::class))->newInstanceWithoutConstructor();

        $this->assertTrue($bbcode->IsValidURL('mailto:john.doe@example.com', true));
        $this->assertFalse($bbcode->IsValidURL('mailto:john.doe', true));
    }
}
