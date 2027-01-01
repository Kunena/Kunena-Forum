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

use Joomla\CMS\HTML\HTMLHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The addresses which the parser finds in the text of a post. The patterns tried a text which is no address in every possible split:
 * a small post with many pieces like "www.;;;;;;;;;;;;;;;;;;" took seconds at every view. Nothing opens an address here.
 */
final class KunenaBBCodeAutoDetectUrlsTest extends UnitTestCase
{
    /**
     * The steps PCRE may take for one match of a short text (a hundredth of its default): a pattern which doubles its work for each
     * character, or reads the rest again from each character, soon passes it.
     */
    private const string FEW_STEPS = '10000';

    /**
     * The default of PCRE, for a long text: a few steps for each character are fine.
     */
    private const string DEFAULT_STEPS = '1000000';

    /**
     * The time for a long text, in seconds. The patterns need some milliseconds; with the rest read again from each character it is
     * far more than this. (PCRE does not count every character it reads, so the steps alone do not show that.)
     */
    private const int TIME = 3;

    private string|false $steps = false;

    protected function setUp(): void
    {
        $this->requireJoomla();

        // The parser is in the folder External of the library, and the library of the tags is in the file of KunenaBBCode.
        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        if (!class_exists(KunenaBBCodeLibrary::class, false)) {
            require_once Files::path('src/libraries/kunena/External/Nbbc/src/BBCode.php');
            require_once Files::path('src/libraries/kunena/External/Nbbc/src/BBCodeLibrary.php');
            require_once Files::path('src/libraries/kunena/src/BBCode/KunenaBBCode.php');
        }

        $this->steps = ini_set('pcre.backtrack_limit', self::FEW_STEPS);
    }

    protected function tearDown(): void
    {
        if ($this->steps !== false) {
            ini_set('pcre.backtrack_limit', $this->steps);
        }
    }

    /**
     * The chunks of a text: text, address, text, address... An address is shown as {address}.
     */
    private function detect(string $text): array
    {
        // Without the plugin which cloaks the e-mail addresses (it needs a site): an address is its text.
        $parser = new class () extends KunenaBBCode {
            public function __construct()
            {
            }

            public function canCloakEmail(&$params): bool
            {
                return false;
            }
        };
        $parser->setURLPattern([self::class, 'mark']);

        return self::invoke($parser, 'autoDetectURLs', $text);
    }

    public static function mark(array $params): string
    {
        return '{' . $params['url'] . '}';
    }

    /**
     * The text of a post, the text with its addresses marked.
     */
    public static function texts(): array
    {
        $letters = str_repeat('a', 65);
        $dots    = 'a' . str_repeat('.', 65);
        $words   = str_repeat('a.', 40);

        return [
            'an address'                        => ['see http://192.0.2.1/a here', 'see {http://192.0.2.1/a} here'],
            'two addresses'                     => ['http://192.0.2.1/a https://192.0.2.2/b', '{http://192.0.2.1/a} {https://192.0.2.2/b}'],
            'without a scheme'                  => ['see www.example.org/a.', 'see {http://www.example.org/a}.'],
            'a name with an @ in the path'      => ['www.example.org/@some.name', '{http://www.example.org/@some.name}'],
            'an e-mail address'                 => ['joe@example.org', 'joe@example.org'],
            'a number after www'                => ['www2.example.org', '{http://www2.example.org}'],
            'hyphens in the name'               => ['www.my-own-site.example.org', '{http://www.my-own-site.example.org}'],
            'punctuation after it is text'      => ['http://192.0.2.1/a?!...™', '{http://192.0.2.1/a}?!...™'],
            'punctuation inside it'             => ['http://192.0.2.1/a;b,c:d.e?f=[1]&g', '{http://192.0.2.1/a;b,c:d.e?f=[1]&g}'],
            'between parentheses'               => ['(http://192.0.2.1/a)', '({http://192.0.2.1/a})'],
            'a group at its end'                => ['http://192.0.2.1/a_(b).', '{http://192.0.2.1/a_(b)}.'],
            'punctuation before a group'        => ['http://192.0.2.1/a;;(b);;', '{http://192.0.2.1/a;;(b)};;'],
            'a group in a group'                => ['http://192.0.2.1/a(b(c)d)e,', '{http://192.0.2.1/a(b(c)d)e},'],
            'a group which is not closed'       => ['http://192.0.2.1/a(b', '{http://192.0.2.1/a}(b'],
            'quoted'                            => ['"http://192.0.2.1/a"', '"{http://192.0.2.1/a}"'],
            'letters of another language'       => ['http://192.0.2.1/é/日本', '{http://192.0.2.1/é/日本}'],
            // The sign and the words behind it were in the link.
            'a Chinese full stop behind it'     => ['见 http://192.0.2.1/x。', '见 {http://192.0.2.1/x}。'],
            'a Chinese comma behind it'         => ['http://192.0.2.1/x，然后', '{http://192.0.2.1/x}，然后'],
            'Chinese brackets around it'        => ['（http://192.0.2.1/x）', '（{http://192.0.2.1/x}）'],
            'three dots, an Arabic question'    => ['http://192.0.2.1/x… http://192.0.2.1/x؟', '{http://192.0.2.1/x}… {http://192.0.2.1/x}؟'],
            // These stayed text: only some of the signs were known.
            'behind a colon'                    => ['Site:http://192.0.2.1/a', 'Site:{http://192.0.2.1/a}'],
            'behind a German quotation mark'    => ['„http://192.0.2.1/a“', '„{http://192.0.2.1/a}“'],
            'behind a dash, a dot, a hand'      => ['–http://192.0.2.1/a •http://192.0.2.1/a 👉http://192.0.2.1/a', '–{http://192.0.2.1/a} •{http://192.0.2.1/a} 👉{http://192.0.2.1/a}'],
            'behind a Chinese colon'            => ['见：http://192.0.2.1/a', '见：{http://192.0.2.1/a}'],
            'in the middle of a word'           => ['a=http://192.0.2.1/a', 'a=http://192.0.2.1/a'],
            'a user'                            => ['http://me@192.0.2.1/a', '{http://me@192.0.2.1/a}'],
            'a user with a password'            => ['http://me:word@192.0.2.1/a', 'http://me:word@192.0.2.1/a'],
            'an @ in the path'                  => ['http://192.0.2.1/@me/a', '{http://192.0.2.1/@me/a}'],
            'a part which ends with a hyphen'   => ['http://example-.org/', 'http://example-.org/'],
            'two hyphens in a row'              => ['http://exa--mple.org/', '{http://exa--mple.org/}'],
            // These were refused: the address stayed text, and [url=...] lost it.
            'a name with other letters'         => ['https://xn--mller-kva.de/a', '{https://xn--mller-kva.de/a}'],
            'a country with other letters'      => ['https://a.xn--p1ai/', '{https://a.xn--p1ai/}'],
            'an underscore in the name'         => ['https://my_shop.example.org/', '{https://my_shop.example.org/}'],
            'a query behind the name'           => ['https://example.org?ref=1', '{https://example.org?ref=1}'],
            'a place behind the name'           => ['https://example.org#top', '{https://example.org#top}'],
            'a name without a domain'           => ['http://example/', 'http://example/'],
            'only one character after the www.' => ['www.a', 'www.a'],
            // An e-mail address stays text, with everything which is written after it without a space.
            'an e-mail address in a sentence'   => ['mail me@example.org now', 'mail me@example.org now'],
            'an address after an e-mail'        => ['my.name@x,http://192.0.2.1/a', 'my.name@x,http://192.0.2.1/a'],
            'one letter is no name'             => ['a@x,http://192.0.2.1/a', 'a@x,{http://192.0.2.1/a}'],
            'a name after a hyphen'             => ['-my.name@x,http://192.0.2.1/a', '-my.name@x,http://192.0.2.1/a'],
            'a name after another letter'       => ['émy.name@x,http://192.0.2.1/a', 'émy.name@x,http://192.0.2.1/a'],
            'a name of many letters'            => [$letters . '@x,http://192.0.2.1/a', $letters . '@x,http://192.0.2.1/a'],
            'a name of many letters, and a dot' => [$letters . '@x.http://192.0.2.1/a', $letters . '@x.http://192.0.2.1/a'],
            'a name of many dots'               => [$dots . '@x,http://192.0.2.1/a', $dots . '@x,http://192.0.2.1/a'],
            'a name of many words'              => [$words . '@x,http://192.0.2.1/a', $words . '@x,http://192.0.2.1/a'],
            'many letters after a hyphen'       => ['-' . $letters . '@x,http://192.0.2.1/a', '-' . $letters . '@x,http://192.0.2.1/a'],
        ];
    }

    #[DataProvider('texts')]
    public function testTheAddressesOfAText(string $text, string $expected): void
    {
        $this->assertSame($expected, implode('', $this->detect($text)));
    }

    /**
     * Pieces of text which are no address, and which were tried in every possible split.
     */
    public static function pieces(): array
    {
        return [
            'punctuation after www.'         => ['www.' . str_repeat(';', 18)],
            'a long run of punctuation'      => ['www.' . str_repeat(';', 5000)],
            'punctuation after a scheme'     => ['http://' . str_repeat('.', 60)],
            'punctuation after an @'         => ['me@' . str_repeat('!', 60)],
            'punctuation after a group'      => ['www.(a)' . str_repeat(';', 60)],
            'a group which is not closed'    => ['www.(' . str_repeat('b', 60)],
            'a group in it, not closed'      => ['www.(a(' . str_repeat('b', 60)],
            'a name with a wrong end'        => ['http://' . str_repeat('a', 60) . '.1'],
            'a wrong end after the www.'     => ['www.' . str_repeat('a', 60) . '1'],
            'a wrong part after a good part' => ['http://a.' . str_repeat('b', 60) . '.1'],
            'hyphens and a wrong end'        => ['http://' . str_repeat('a-', 60) . 'a.1'],
        ];
    }

    #[DataProvider('pieces')]
    public function testATextWhichIsNoAddressIsKeptWithinFewSteps(string $piece): void
    {
        $text = 'start ' . str_repeat($piece . ' ', 20) . 'http://192.0.2.1/a end';

        $this->assertSame(str_replace('http://192.0.2.1/a', '{http://192.0.2.1/a}', $text), implode('', $this->detect($text)));
    }

    /**
     * Half a megabyte which was read to its end again from each word.
     */
    public static function longTexts(): array
    {
        return [
            'many words'               => [str_repeat('a.', 250000)],
            'punctuation after a name' => [str_repeat('a.', 1000) . '@' . str_repeat(';', 498000)],
        ];
    }

    #[DataProvider('longTexts')]
    public function testALongTextIsNotReadAgainFromEachWord(string $text): void
    {
        ini_set('pcre.backtrack_limit', self::DEFAULT_STEPS);

        $start = hrtime(true);

        $this->assertSame([$text], $this->detect($text));
        $this->assertLessThan(self::TIME, (hrtime(true) - $start) / 1e9);
    }

    public function testALongAddressIsFound(): void
    {
        ini_set('pcre.backtrack_limit', self::DEFAULT_STEPS);

        foreach ([str_repeat('a', 50000), str_repeat('a;', 25000) . 'b', str_repeat('a(b)', 12500)] as $path) {
            $address = 'http://192.0.2.1/' . $path;

            $this->assertSame(['', '{' . $address . '}', ''], $this->detect($address));
        }
    }

    /**
     * An address, whether it is valid.
     */
    public static function addresses(): array
    {
        return [
            'a number'                    => ['http://192.0.2.1', true],
            'a name, a port and a path'   => ['https://www.my-site.example.org:8080/a?b=c#d', true],
            'a user'                      => ['http://me@192.0.2.1/', true],
            'a user with a password'      => ['ftp://me:word@192.0.2.1/', true],
            'colons in the password'      => ['http://me:a:b::c@192.0.2.1/', true],
            'an @ in the user'            => ['http://me@home:word@192.0.2.1/', true],
            'only a colon before the @'   => ['http://:@192.0.2.1/', true],
            'a slash in the user'         => ['http://me/you@192.0.2.1/', true],
            'an @ in the path'            => ['http://192.0.2.1/me@home/a', true],
            'an @ and a name in the path' => ['http://192.0.2.1/me@example.org/a', true],
            'nothing before the @'        => ['http://@192.0.2.1/', false],
            'a space in the user'         => ['http://me too@192.0.2.1/', false],
            'a space in the path'         => ['http://192.0.2.1/a b', false],
            'a user, a space in the path' => ['http://me@192.0.2.1/a b', false],
            'a user without a host'       => ['http://me@/', false],
            'a name without a domain'     => ['http://me@example/', false],
            'a number of a local network' => ['http://me@10.0.0.1/', false],
        ];
    }

    #[DataProvider('addresses')]
    public function testAnAddressIsValid(string $address, bool $valid): void
    {
        $this->assertSame($valid, self::bare(KunenaBBCode::class)->IsValidURL($address, false));
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
    }

    /**
     * Addresses which are not valid, as in [url=...] and [img]: a refused address looks the same when PCRE gave up, so its error is
     * checked too.
     */
    public static function wrongAddresses(): array
    {
        return [
            'colons'                  => ['http://' . str_repeat(':', 1400) . 'a'],
            'colons and letters'      => ['http://' . str_repeat('a:', 700)],
            'colons before an @'      => ['http://' . str_repeat(':', 1400) . '@a'],
            'colons and many @'       => ['http://' . str_repeat('a:@', 450)],
            'many @ and a space'      => ['http://' . str_repeat('a@b.cc/', 200) . ' a'],
            'a name with a wrong end' => ['http://me@' . str_repeat('a', 1000) . '.1'],
            'hyphens and a wrong end' => ['http://me@' . str_repeat('a-', 500) . 'a.1'],
            'many names, a wrong end' => ['http://me@' . str_repeat('aa.', 100) . '1'],
        ];
    }

    #[DataProvider('wrongAddresses')]
    public function testAWrongAddressIsRefusedWithinFewSteps(string $address): void
    {
        $this->assertFalse(self::bare(KunenaBBCode::class)->IsValidURL($address, false));
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
    }

    /**
     * Wrong addresses of which the rest was read again from each colon, or from each @.
     */
    public static function longAddresses(): array
    {
        return [
            'colons'             => ['http://' . str_repeat(':', 300000) . 'a'],
            'many @ and a space' => ['http://' . str_repeat('a@b.cc/', 100000) . ' a'],
        ];
    }

    #[DataProvider('longAddresses')]
    public function testALongWrongAddressIsReadOnce(string $address): void
    {
        ini_set('pcre.backtrack_limit', self::DEFAULT_STEPS);

        $parser = self::bare(KunenaBBCode::class);
        $start  = hrtime(true);

        $this->assertFalse($parser->IsValidURL($address, false));
        $this->assertSame(PREG_NO_ERROR, preg_last_error());
        $this->assertLessThan(self::TIME, (hrtime(true) - $start) / 1e9);
    }

    /**
     * The address in [email]...[/email] was replaced by the script which hides it from robots: the tag got no address, and the page showed "[email]" and "[/email]".
     */
    public function testTheAddressOfAnEmailTagIsItsText(): void
    {
        $parser = new class () extends KunenaBBCode {
            public function __construct()
            {
                $this->start_tags = ['email' => [0]];
            }

            public function canCloakEmail(&$params): bool
            {
                return true;
            }
        };
        HTMLHelper::register('email.cloak', static fn (): string => '<script>hidden</script>');

        try {
            $this->assertSame('joe@example.com', implode('', self::invoke($parser, 'autoDetectURLs', 'joe@example.com')));

            // An [email] which is never closed is text: the addresses behind it are links.
            $parser->setURLPattern([self::class, 'mark']);
            $this->assertSame('tag. {http://192.0.2.1/a}', implode('', self::invoke($parser, 'autoDetectURLs', 'tag. http://192.0.2.1/a')));
        } finally {
            HTMLHelper::unregister('email.cloak');
        }
    }
}
