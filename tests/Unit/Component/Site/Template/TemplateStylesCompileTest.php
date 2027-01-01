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

namespace Kunena\Tests\Unit\Component\Site\Template;

use Kunena\Tests\Unit\UnitTestCase;
use KunenaScssPhp\ScssPhp\Compiler;
use KunenaScssPhp\ScssPhp\OutputStyle;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The style sheets of the templates compile with the compiler of the forum. A source which does not compile keeps the style
 * sheet of before (KunenaTemplateScssErrorTest), so a mistake in one is not seen on a site: its style just never changes.
 */
final class TemplateStylesCompileTest extends UnitTestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function templates(): array
    {
        return [
            'agora'   => ['agora', '#kunena.layout.agora'],
            'aurelia' => ['aurelia', '#kunena.layout'],
        ];
    }

    #[DataProvider('templates')]
    public function testTheStyleSheetCompiles(string $template, string $selector): void
    {
        $root = \dirname(__DIR__, 5);

        // The compiler of the forum is in its own autoloader (its namespace is prefixed).
        if (!class_exists(Compiler::class)) {
            require_once $root . '/src/libraries/kunena/External/autoload.php';
        }

        $file = $root . '/src/site/template/' . $template . '/assets/scss/' . $template . '.scss';
        $scss = new Compiler();
        $scss->addImportPath(\dirname($file));
        $scss->setOutputStyle(OutputStyle::COMPRESSED);

        // As KunenaTemplate::compileScss() does; a mistake is an exception with the file and the line.
        $css = $scss->compileString((string) file_get_contents($file), $file)->getCss();

        $this->assertStringContainsString($selector . ' ', $css);
        $this->assertStringNotContainsString('@import "', $css, 'An imported file was not found.');

        // The icons of a topic can be chosen with the keyboard, in the editor and in the moderation of the topic: their radio buttons were "display: none".
        $this->assertMatchesRegularExpression('/\.kmoderate-topicIcons input\[type="?radio"?\]\{display:inline-block;position:absolute/', $css);

        // The avatar beside a message is never wider than its column.
        $this->assertMatchesRegularExpression('/\.profilebox \.kavatar-default\{max-width:100%;height:auto ?!important;aspect-ratio:1/', $css);

        // A list looks like a list: its arrow was taken away.
        $this->assertDoesNotMatchRegularExpression('/\.form-select,[^{]*\.custom-select\{background:none/', $css);
        $this->assertMatchesRegularExpression('/\.form-select:not\(\[multiple\]\):not\(\[size\]\)[^{]*\{[^}]*background-image:url\([^}]*svg/', $css);

        // The quote with the link to its message has a light background in its layout (for the mails): Agora has a dark scheme.
        if ($template === 'agora') {
            $this->assertMatchesRegularExpression('/blockquote\[style\]\{background:var\(--agora-surface-2\) ?!important/', $css);
            // In a right-to-left language the time in the history of the topic does not lie on the subject, and the folded bar of the tabs not under the
            // button "Back to top" of the site template.
            $this->assertMatchesRegularExpression('/\.khistory\)>small\.float-end\{position:absolute;top:calc\([^)]*\);inset-inline-end:1rem/', $css);
            $this->assertMatchesRegularExpression('/\.agora-tabbar\.is-folded\{bottom:0?\.75rem;inset-inline-start:1rem/', $css);
            // A held or deleted post looks like one in the layout Chat too.
            $this->assertMatchesRegularExpression('/\[data-agora-layout="?chat"?\] \.agora-chat \.agora-chat-bubble\.message-unapproved\{background:color-mix/', $css);
            $this->assertMatchesRegularExpression('/\[data-agora-layout="?chat"?\] \.agora-chat \.agora-chat-bubble\.message-deleted\{background:color-mix/', $css);
            // The main button stays readable under the pointer in the dark scheme: its background was the accent mixed with white.
            $this->assertMatchesRegularExpression('/--agora-accent-hover: ?color-mix\(in srgb, ?var\(--agora-accent\) 82%, ?#000\)/', $css);
            $this->assertStringNotContainsString('var(--agora-accent-strong)', implode('', preg_match_all('/--bs-btn-hover-bg:[^;}]*/', $css, $found) ? $found[0] : []));
            $this->assertMatchesRegularExpression('/--bs-btn-hover-bg: ?var\(--agora-accent-hover\)/', $css);
            $this->assertMatchesRegularExpression('/\[data-bs-theme="?dark"?\] \.btn-danger\{--bs-btn-color: ?#1c0b0b\}/', $css);
            // A link or a title under the pointer stays readable in the dark scheme.
            $this->assertMatchesRegularExpression('/\[data-bs-theme="?dark"?\]\{[^}]*--agora-link-hover: ?var\(--agora-text\)/', $css);
            $this->assertMatchesRegularExpression('/ a:hover,[^{]*a:focus-visible\{color:var\(--agora-link-hover\)/', $css);
            $this->assertMatchesRegularExpression('/\.topictitle:hover\{color:var\(--agora-link-hover\)/', $css);
            // The bar of the multi-quote is above the tab bar of small screens.
            $this->assertMatchesRegularExpression('/@media ?\(max-width: ?991\.98px\)\{[^@]*\.kmultiquote-bar\{bottom:calc\(5\.5rem \+ env/', $css);
            // On a tablet the tabs of the layout App are not at the bottom.
            $this->assertMatchesRegularExpression('/@media ?\(min-width: ?768px\) ?and \(max-width: ?991\.98px\)\{[^@]*data-agora-layout="?app"?\] \.kmultiquote-bar\{bottom:1rem/', $css);
            $this->assertMatchesRegularExpression('/data-agora-layout="?dense"?\] \.agora-state-moved[^}]*background:var\(--agora-text-muted\)/', $css);
            // The layout App keeps room for its bar under the whole page.
            $this->assertMatchesRegularExpression('/@media ?\(max-width: ?767\.98px\)\{body:has\(#kunena\.layout\.agora \.agora-tonal-nav\)\{padding-bottom:calc\(5rem/', $css);
            // The tick of a box is dark on the lime of Midnight, and so is the chosen entry of the lists of the editor.
            $this->assertMatchesRegularExpression('/\[data-agora-style="?midnight"?\]\[data-bs-theme="?dark"?\] input\[type="?checkbox"?\]:not\(\.form-check-input\):not\(\.btn-check\):checked[^}]*%230b1020/', $css);
            $this->assertMatchesRegularExpression('/--ck-color-list-button-on-text: ?var\(--agora-accent-text\)/', $css);
            // Right-to-left: the arrow of a list and the button of a block are on the side which has room for them.
            $this->assertMatchesRegularExpression('/:dir\(rtl\)[^{]*\{background-position:left 1rem center ?!important\}/', $css);
            $this->assertMatchesRegularExpression('/\.kfrontend>\.btn-toolbar\.float-end[^}]*inset-inline-end:\.?0?\.?5rem/', $css);
            $this->assertMatchesRegularExpression('/padding:1rem;padding-inline-end:3\.5rem/', $css);
            // A held or deleted topic looks like one in the layouts with cards, and in Dense.
            $this->assertMatchesRegularExpression('/\.agora-row-card\.unapproved \.agora-card\{background:color-mix/', $css);
            $this->assertMatchesRegularExpression('/\.agora-row-card\.deleted \.agora-card\{background:color-mix/', $css);
            $this->assertMatchesRegularExpression('/\.agora-state-deleted\{background:var\(--agora-danger\)/', $css);
            // The menus of the tab bar open over their tab in a language from right to left too.
            $this->assertMatchesRegularExpression('/\.knav-offcanvas\.offcanvas-start ?\{[^}]*inset-inline: ?max\(/', $css);
            $this->assertMatchesRegularExpression('/\.agora-tabbar-account ?\{[^}]*inset-inline: ?auto max\(/', $css);
            // "Onderwerpen" and "Berichten" fit in the index, and the badge of the author of the topic stays in its column.
            $this->assertMatchesRegularExpression('/\.agora-cat-stats dl\{display:grid;grid-template-columns:repeat\(2, ?auto\)/', $css);
            $this->assertDoesNotMatchRegularExpression('/\.agora-cat-stats dt\{[^}]*uppercase/', $css);
            $this->assertMatchesRegularExpression('/\.topic-starter,[^{]*\.topic-moderator\{[^}]*max-width:100%[^}]*white-space:normal/', $css);
            // The date of a message is not printed over its title or the badge of the accepted answer.
            $this->assertMatchesRegularExpression('/\.message-published \.mykmsg-header,[^{]*\.message-published \.kmsg-answer\{padding-inline-end:18rem ?!important\}/', $css);
            $this->assertMatchesRegularExpression('/blockquote\[style\] ?> ?div\[style\]\{background:(transparent|rgba\(0,0,0,0\)) ?!important/', $css);
        }
    }
}
