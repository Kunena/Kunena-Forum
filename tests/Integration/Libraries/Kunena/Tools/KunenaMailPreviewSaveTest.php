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

namespace Kunena\Tests\Integration\Libraries\Kunena\Tools;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Component\ComponentRecord;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\LanguageFactory;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\Registry\Registry;
use Kunena\Forum\Libraries\Tools\KunenaMailPreview;
use Kunena\Tests\Integration\LibraryTestCase;

/**
 * The tool "Mail preview" saves a text while Joomla sends plain text: the HTML body of the language was saved empty the first time, so the
 * layout of the mail was gone as soon as Joomla sent HTML.
 */
final class KunenaMailPreviewSaveTest extends LibraryTestCase
{
    public function testTheHtmlOfKunenaStays(): void
    {
        $id = array_key_first(KunenaMailPreview::TEMPLATES);
        $db = $this->getDBDriver();
        $db->setQuery('CREATE TEMPORARY TABLE #__mail_templates (template_id varchar(127) NOT NULL, extension varchar(127) NOT NULL DEFAULT "", language char(7) NOT NULL DEFAULT "",
            subject varchar(255) NOT NULL DEFAULT "", body text NOT NULL, htmlbody mediumtext NOT NULL, attachments text NOT NULL, params text NOT NULL)')->execute();

        $component = new ComponentRecord(['id' => 1, 'option' => 'com_mails', 'enabled' => 1]);
        $component->setParams(new Registry(['mail_style' => 'plaintext']));
        $this->replace(ComponentHelper::class, 'components', ['com_mails' => $component]);

        Factory::getContainer()->share(LanguageFactoryInterface::class, static fn (): LanguageFactory => new LanguageFactory());

        try {
            $this->insertRow('#__mail_templates', ['template_id' => $id, 'extension' => 'com_kunena', 'language' => '', 'subject' => 'A', 'body' => 'B',
                'htmlbody' => '<p>The layout</p>', 'attachments' => '', 'params' => '{"tags":[]}']);

            $this->assertSame('', KunenaMailPreview::saveOnSite($id, 'en-GB', ['subject' => 'Mine', 'body' => 'My text']));
            $this->assertSame('<p>The layout</p>', $this->html());

            // One which was emptied on purpose stays empty.
            $db->setQuery("UPDATE #__mail_templates SET htmlbody = '' WHERE language = 'en-GB'")->execute();
            $this->assertSame('', KunenaMailPreview::saveOnSite($id, 'en-GB', ['subject' => 'Mine', 'body' => 'My text 2']));
            $this->assertSame('', $this->html());
        } finally {
            $db->setQuery('DROP TEMPORARY TABLE IF EXISTS #__mail_templates')->execute();
        }
    }

    private function html(): string
    {
        return (string) $this->getDBDriver()->setQuery("SELECT htmlbody FROM #__mail_templates WHERE language = 'en-GB'")->loadResult();
    }
}
