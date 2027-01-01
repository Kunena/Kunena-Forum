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

namespace Kunena\Tests\Unit\Libraries\Kunena\Email;

use Joomla\CMS\Language\Language;
use Kunena\Forum\Libraries\Email\KunenaMailTemplate;
use Kunena\Tests\Unit\Support\Files;
use Kunena\Tests\Unit\UnitTestCase;

/**
 * The digest is in the language and the time zone of the user who gets it, as the e-mails of the subscriptions: it was written in
 * those of whoever ran the task (the visitor whose page ran the scheduler of Joomla, an administrator, the command line), so a
 * German member got an English digest with the times of the administrator. The language of the request is put back afterwards.
 * (The digest sends e-mails: its code is read.)
 */
final class KunenaDigestLanguageTest extends UnitTestCase
{
    public function testTheDigestIsInTheLanguageAndTimeZoneOfItsReader(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Email/KunenaDigest.php'));

        $start = strpos($source, '    public static function send(KunenaUser $user, array $ids): bool');
        $this->assertNotFalse($start);
        $send = substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);

        // The language of the user, loaded before the text is made and put back in a finally.
        $load    = strpos($send, "KunenaFactory::loadLanguageMail('com_kunena', 'site', \$mailLanguage);");
        $text    = strpos($send, "::plural(\$texts, 'COM_KUNENA_DIGEST_INTRO'");
        $restore = strpos($send, "KunenaFactory::loadLanguageMail('com_kunena', 'site', \$currentLanguage);");

        $this->assertNotFalse($load);
        $this->assertNotFalse($restore);
        $this->assertLessThan($text, $load);
        $this->assertLessThan($restore, strpos($send, '} finally {'));

        // The times of the posts in his time zone.
        $this->assertStringContainsString("toKunena('datetime', \$timezone)", $send);
        $this->assertStringContainsString("KunenaUserHelper::getJoomlaParam((int) \$user->userid, 'timezone', '')", $send);
    }

    /**
     * The date of each post is in the format of the language (COM_KUNENA_LIB_DATETIME_FMT, in com_kunena.libraries of the
     * administrator): the task which sends the digest does not run the pages of the forum, which load that file, so the name of the
     * key was the format and the e-mail showed a jumble of date parts ("C", "O", "M"... are letters of a date format).
     */
    public function testTheDatesHaveTheFormatOfTheLanguage(): void
    {
        $source = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Email/KunenaDigest.php'));

        $start = strpos($source, '    public static function sendDue(');
        $this->assertNotFalse($start);
        $due = substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);
        $this->assertStringContainsString("KunenaFactory::loadLanguage('com_kunena.libraries', 'admin');", $due);

        $start = strpos($source, '    public static function send(KunenaUser $user, array $ids): bool');
        $send  = substr($source, $start, (int) strpos($source, "\n    }\n", $start) - $start);
        $this->assertStringContainsString("KunenaFactory::loadLanguageMail('com_kunena.libraries', 'admin', \$mailLanguage);", $send);
        $this->assertStringContainsString("KunenaFactory::loadLanguageMail('com_kunena.libraries', 'admin', \$currentLanguage);", $send);
    }

    /**
     * Polish has a text for 3 posts, English only one for several: the English digest after a Polish one had the Polish text.
     */
    public function testTheNumbersAreInTheLanguageOfTheReader(): void
    {
        $this->requireJoomla();
        $this->assertStringNotContainsString('Text::plural(', Files::read('src/libraries/kunena/src/Email/KunenaDigest.php'));

        $texts = static function (string $tag): Language {
            $language = new Language($tag);
            $language->load('com_kunena', Files::path('src/site'), $tag, true, false);

            return $language;
        };

        $this->assertSame('Forum: 3 new posts in your subscriptions', KunenaMailTemplate::plural($texts('en-GB'), 'COM_KUNENA_DIGEST_SUBJECT', 3, 'Forum'));
        $this->assertSame('Forum: 1 new post in your subscriptions', KunenaMailTemplate::plural($texts('en-GB'), 'COM_KUNENA_DIGEST_SUBJECT', 1, 'Forum'));
        $this->assertSame('Forum: 3 nowych postów w twoich subskrypcjach', KunenaMailTemplate::plural($texts('pl-PL'), 'COM_KUNENA_DIGEST_SUBJECT', 3, 'Forum'));
    }

    /**
     * The names of the months are texts of Joomla (OCTOBER_SHORT): a German digest had "12 Oct 2026" when an English visitor ran the task.
     */
    public function testTheNamesOfTheMonthsAreInTheLanguageOfTheReader(): void
    {
        $source  = str_replace("\r\n", "\n", Files::read('src/libraries/kunena/src/Email/KunenaDigest.php'));
        $load    = strpos($source, "\$language->load('joomla', JPATH_SITE, \$mailLanguage, true, false);");
        $restore = strpos($source, "\$language->load('joomla', JPATH_BASE, \$currentLanguage, true, false);");

        $this->assertNotFalse($load);
        $this->assertNotFalse($restore);
        $this->assertLessThan(strpos($source, "toKunena('datetime', \$timezone)"), $load);
        $this->assertLessThan($restore, strpos($source, '} finally {', $load));
    }
}
