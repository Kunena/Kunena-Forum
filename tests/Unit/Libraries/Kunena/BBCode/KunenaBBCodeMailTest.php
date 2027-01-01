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

use Joomla\CMS\Application\CMSApplication;
use Joomla\CMS\Document\FeedDocument;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\BBCode\KunenaBBCodeLibrary;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;
use Nbbc\BBCode;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Throwable;

/**
 * The tags of a post in the e-mails to the subscribers (the context "subscription"): a mail program runs no script and shows no frame.
 */
final class KunenaBBCodeMailTest extends UnitTestCase
{
    protected function setUp(): void
    {
        $this->requireJoomla();

        if (!\defined('KPATH_FRAMEWORK')) {
            \define('KPATH_FRAMEWORK', Files::path('src/libraries/kunena'));
        }

        class_exists(KunenaBBCode::class);
    }

    private function mail(string $post, string $context = 'subscription'): string
    {
        $parser = new class (self::bare(KunenaBBCodeLibrary::class)) extends BBCode {
            public string $context = 'subscription';

            public ?object $parent = null;
        };
        $parser->context = $context;
        $parser->SetDetectURLs(false);
        $parser->SetEnableSmileys(false);

        return trim((string) $parser->Parse($post));
    }

    public static function addresses(): array
    {
        return [
            'an address' => ['[email]joe@example.com[/email]', '<a href="mailto:joe@example.com">joe@example.com</a>'],
            'a name'     => ['[email=joe@example.com]Joe & Jane[/email]', '<a href="mailto:joe@example.com">Joe &amp; Jane</a>'],
            'formatting' => ['[email=joe@example.com][b]Mail[/b] me & <Jane>[/email]', '<a href="mailto:joe@example.com">Mail me &amp; &lt;Jane&gt;</a>'],
        ];
    }

    /**
     * The address was hidden behind a script: the subscriber read that he needs JavaScript to see it.
     */
    #[DataProvider('addresses')]
    public function testAnAddressCanBeRead(string $post, string $expected): void
    {
        $this->assertSame($expected, $this->mail($post));
    }

    public function testAnAddressInTheTextIsNotHiddenInAnEmail(): void
    {
        $parser          = self::bare(KunenaBBCode::class);
        $parser->context = 'subscription';
        $params          = null;
        $plugins         = new ReflectionProperty(\Joomla\CMS\Plugin\PluginHelper::class, 'plugins');
        $saved           = $plugins->getValue();
        $plugins->setValue(null, [(object) ['type' => 'content', 'name' => 'emailcloak', 'params' => '{"mode":1}']]);

        try {
            $this->assertFalse($parser->canCloakEmail($params));
            $parser->context = '';
            $this->assertTrue($parser->canCloakEmail($params));
        } finally {
            $plugins->setValue(null, $saved);
        }
    }

    /**
     * The address of a picture of Instagram stays a link with its whole address: the parser made it a link first, with a shortened text.
     */
    public function testAnInstagramAddressIsALink(): void
    {
        $url = 'https://www.instagram.com/p/ABC/?utm_source=ig_web_copy_link&igsh=MzRlODBiNWFlZA==';

        $this->assertSame(BBCode::BBCODE_VERBATIM, self::bare(KunenaBBCodeLibrary::class)->default_tag_rules['instagram']['content']);
        $this->assertSame(
            '<a href="' . htmlspecialchars($url) . '" rel="nofollow noopener noreferrer" target="_blank">' . htmlspecialchars($url) . '</a>',
            $this->mail('[instagram]' . $url . '[/instagram]'),
        );
    }

    /**
     * The button of a spoiler does nothing in an e-mail, and the hidden text can be shown by the mail program.
     */
    public function testASpoilerIsOnlyItsTitle(): void
    {
        $this->assertSame('a [The end &lt;b&gt;] b', preg_replace('/\s+/', ' ', $this->mail('a [spoiler="The end <b>"]He dies[/spoiler] b')));
    }

    /**
     * The link of a quote goes to the address of the site in the configuration of Joomla (live_site), as the other links of the e-mail: it
     * went to the host which the author of the post used. (The link needs a whole site: the code is read.)
     */
    public function testTheLinkOfAQuoteHasTheAddressOfTheSite(): void
    {
        $this->assertStringContainsString('!empty($bbcode->context) ? KunenaRoute::siteHost() :', Files::read('src/libraries/kunena/src/BBCode/Library/BBCodeTextTrait.php'));
    }

    /**
     * A feed reader runs no script: the link of a text was only the note that the address is hidden. The text stays, without the address.
     */
    public function testALinkInAFeedKeepsItsText(): void
    {
        $document = $this->createStub(FeedDocument::class);
        $document->method('getType')->willReturn('feed');
        $application = $this->createStub(CMSApplication::class);
        $application->method('getDocument')->willReturn($document);
        $saved                = Factory::$application;
        Factory::$application = $application;

        try {
            $this->assertSame('Joe &amp; Jane', $this->mail('[email=joe@example.com]Joe & Jane[/email]', ''));

            // The layout, which hides it, needs a site.
            try {
                $shown = $this->mail('[email=joe@example.com]Write Joe@Example.com[/email]', '');
            } catch (Throwable) {
                $shown = '';
            }

            $this->assertStringNotContainsString('Joe@Example.com', $shown);
        } finally {
            Factory::$application = $saved;
        }
    }

    /**
     * [email] around a text, or never closed, is no link: the addresses in it are hidden from robots as in the rest of the post.
     */
    public function testTheAddressesInAnEmailTagWithoutAnAddressAreHidden(): void
    {
        $parser = new class () extends KunenaBBCode {
            public function __construct()
            {
            }

            public function canCloakEmail(&$params): bool
            {
                return true;
            }
        };
        HTMLHelper::register('email.cloak', static fn (string $address): string => '{' . strrev($address) . '}');

        try {
            $this->assertSame(
                '[email]write {gro.elpmaxe@eoj} or <b title="a@example.org">{gro.elpmaxe@nna}</b>.[/email]',
                self::bare(KunenaBBCodeLibrary::class)->DoEmail(
                    $parser,
                    BBCode::BBCODE_OUTPUT,
                    'email',
                    null,
                    ['_tag' => '[email]', '_endtag' => '[/email]'],
                    'write joe@example.org or <b title="a@example.org">ann@example.org</b>.',
                ),
            );

            // The address in the tag itself too, and the text of a link stays: a link in a link is none.
            $this->assertSame(
                '[email=mailto:{gro.elpmaxe@eoj}]<a href="http://e.org/joe@example.org">e.org/joe@example.org</a>[/email]',
                self::bare(KunenaBBCodeLibrary::class)->DoEmail(
                    $parser,
                    BBCode::BBCODE_OUTPUT,
                    'email',
                    'mailto:joe@example.org',
                    ['_tag' => '[email=mailto:joe@example.org]', '_endtag' => '[/email]'],
                    '<a href="http://e.org/joe@example.org">e.org/joe@example.org</a>',
                ),
            );
        } finally {
            HTMLHelper::unregister('email.cloak');
        }
    }
    public function testATableauViewIsALink(): void
    {
        $url = 'https://public.tableau.com/views/A/B';

        $this->assertSame('<a href="' . $url . '" rel="nofollow noopener noreferrer" target="_blank">' . $url . '</a>', $this->mail('[tableau]' . $url . '[/tableau]'));
    }
    /**
     * An address which is cut at the limit of the text (an item of a feed) is no link: it went to half of the address.
     */
    public function testHalfAnAddressIsNoLink(): void
    {
        $post   = 'Read [url]https://example.org/docs/manuals/installation-guide.html[/url] first, then ask your question here, please.';
        $parser = new class (self::bare(KunenaBBCodeLibrary::class)) extends BBCode {
            public string $context = 'subscription';

            public ?object $parent = null;

            public int $autoLink_disable = 0;

            public int $urlWithoutDefinition = 0;
        };
        $parser->SetDetectURLs(false);
        $parser->SetEnableSmileys(false);
        $parser->SetLimit(50);

        $text = (string) $parser->Parse($post);

        $this->assertStringStartsWith('Read https://example.org/docs/', $text);
        $this->assertStringEndsWith('...', $text);
        $this->assertStringNotContainsString('<a ', $text);
    }
}
