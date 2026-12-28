<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      Email
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Email;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Language;
use Joomla\CMS\Language\LanguageFactoryInterface;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\Mail;
use Joomla\CMS\Mail\MailHelper;
use Joomla\CMS\Mail\MailTemplate;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Log\KunenaLog;

/**
 * The e-mails of the forum which are made from the mail templates of Joomla (Users, Mail Templates): the subject and the body
 * are edited there, the forum gives the values of the tags (like {TOPIC} and {URL}).
 *
 * @since   Kunena 8.0
 */
abstract class KunenaMailTemplate
{
    /**
     * The words in the HTML of the mail templates: the tags and their texts, which are filled in the language of the receiver (the
     * HTML itself is the same for all languages).
     *
     * @since   Kunena 8.0
     */
    public const LABELS = [
        'com_kunena.subscription' => self::NOTIFICATION_LABELS,
        'com_kunena.moderator'    => self::NOTIFICATION_LABELS,
        'com_kunena.mention'      => [
            'label_heading' => 'COM_KUNENA_POPUP_MENTION',
            'label_text'    => 'COM_KUNENA_MENTION_EMAIL_BODY',
            'label_url'     => 'COM_KUNENA_MENTION_EMAIL_LINK',
        ],
        'com_kunena.reportmessage' => [
            'label_heading' => 'COM_KUNENA_REPORT_MSG',
            'label_sender'  => 'COM_KUNENA_REPORT_RSENDER',
            'label_reason'  => 'COM_KUNENA_REPORT_RREASON',
            'label_report'  => 'COM_KUNENA_REPORT_RMESSAGE',
            'label_poster'  => 'COM_KUNENA_REPORT_POST_POSTER',
            'label_subject' => 'COM_KUNENA_REPORT_POST_SUBJECT',
            'label_url'     => 'COM_KUNENA_REPORT_POST_LINK',
        ],
        'com_kunena.ban'   => ['label_heading' => 'COM_KUNENA_USER_BANNED_MAIL_TITLE'],
        'com_kunena.unban' => ['label_heading' => 'COM_KUNENA_USER_UNBANNED_MAIL_TITLE'],
    ];

    /**
     * @since   Kunena 8.0
     */
    private const NOTIFICATION_LABELS = [
        'label_subject'  => 'COM_KUNENA_GEN_SUBJECT',
        'label_category' => 'COM_KUNENA_CATEGORY',
        'label_author'   => 'COM_KUNENA_GEN_AUTHOR',
        'label_url'      => 'COM_KUNENA_READMORE',
    ];

    /**
     * @var     boolean[]
     * @since   Kunena 8.0
     */
    protected static array $found = [];

    /**
     * @var     Language[]
     * @since   Kunena 8.0
     */
    protected static array $languages = [];

    /**
     * Is the mail made from the mail template of Joomla: the setting of the forum is on, and the template is in the database
     * (when it is not, the layouts of the template of the forum are used)?
     *
     * @param   string  $templateId  The id of the mail template, like com_kunena.mention.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function isUsed(string $templateId): bool
    {
        if (!KunenaConfig::getInstance()->useMailTemplates) {
            return false;
        }

        if (!isset(self::$found[$templateId])) {
            try {
                $db    = Factory::getContainer()->get(DatabaseInterface::class);
                $query = $db->createQuery()
                    ->select('COUNT(*)')
                    ->from($db->quoteName('#__mail_templates'))
                    ->where($db->quoteName('template_id') . ' = ' . $db->quote($templateId));
                $db->setQuery($query);

                self::$found[$templateId] = (int) $db->loadResult() > 0;
            } catch (Exception) {
                // Joomla without the table of the mail templates: the layouts are used.
                self::$found[$templateId] = false;
            }
        }

        return self::$found[$templateId];
    }

    /**
     * The values of the words of a mail template (LABELS) in a language: text, not HTML.
     *
     * @param   string    $templateId  The id of the mail template.
     * @param   Language  $language    The language (language()).
     * @param   array     $values      The values of the other tags: the texts of a mention have the author and the topic.
     *
     * @return  array<string, string>
     *
     * @since   Kunena 8.0
     */
    public static function labels(string $templateId, Language $language, array $values): array
    {
        $labels = [];
        $names  = [(string) ($values['author'] ?? ''), (string) ($values['topic'] ?? '')];

        foreach (self::LABELS[$templateId] ?? [] as $tag => $key) {
            // Some of the texts end with a colon, which the table of the HTML does not need.
            $text = preg_replace('/\s*[:\x{FF1A}]\s*$/u', '', (string) $language->_($key)) ?? '';
            $next = 0;

            // The texts of a mention: %s or %1$s is the author, the other one the topic.
            $labels[$tag] = (string) preg_replace_callback(
                '/%(?:(\d)\$)?s/',
                static function (array $match) use ($names, &$next): string {
                    return $names[isset($match[1]) ? (int) $match[1] - 1 : $next++] ?? '';
                },
                $text
            );
        }

        return $labels;
    }

    /**
     * The values of the tags of the mail to a user who is banned or unbanned (com_kunena.ban, com_kunena.unban).
     *
     * @param   string  $sitename    The name of the site.
     * @param   string  $boardtitle  The title of the forum.
     * @param   string  $name        The name of the user.
     * @param   string  $message     The text of the configuration (plain text, it may be empty).
     * @param   string  $url         The address of the forum.
     *
     * @return  array{html: array<string, string>, plain: array<string, string>, unsafe: string[]}  unsafe: the tags which Joomla
     *                                                                                             escapes in the HTML.
     *
     * @since   Kunena 8.0
     */
    public static function banValues(string $sitename, string $boardtitle, string $name, string $message, string $url): array
    {
        $plain = ['sitename' => $sitename, 'boardtitle' => $boardtitle, 'name' => $name, 'message' => $message, 'url' => $url];

        return [
            'html'   => ['message' => nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'), false)] + $plain,
            'plain'  => $plain,
            'unsafe' => ['sitename', 'boardtitle', 'name', 'url'],
        ];
    }

    /**
     * A language with the texts of the mails of Kunena: English first, the language over it (a text which is not translated yet
     * shows in English, not as its key). The texts are in the language file of the site of Kunena, in the language folder of the site
     * or in the folder of the component.
     *
     * @param   string  $language  The language tag.
     *
     * @return  Language
     *
     * @since   Kunena 8.0
     */
    public static function language(string $language): Language
    {
        if (!isset(self::$languages[$language])) {
            // As Joomla makes it when it sends the mail: it gets the same object, with the texts loaded.
            $lang = Factory::getContainer()->get(LanguageFactoryInterface::class)->createLanguage($language, Factory::getApplication()->get('debug_lang'));

            foreach (array_unique(['en-GB', $language]) as $tag) {
                foreach ([JPATH_SITE . '/components/com_kunena', JPATH_SITE] as $base) {
                    $lang->load('com_kunena', $base, $tag, true, false);
                }
            }

            self::$languages[$language] = $lang;
        }

        return self::$languages[$language];
    }

    /**
     * A text with a number in a language: as Text::plural(), but with the texts of this language only. The language of the page keeps
     * the texts of a language which was loaded over it: Polish has a text for 2 and for 3, and an English member who got his mail
     * after a Polish one read those.
     *
     * @param   Language  $language  The language (see language()).
     * @param   string    $key       The key of the text.
     * @param   int       $number    The number, the first value of the text.
     * @param   mixed     ...$values The other values of the text.
     *
     * @return  string
     *
     * @since   Kunena 8.0
     */
    public static function plural(Language $language, string $key, int $number, mixed ...$values): string
    {
        $suffixes = $language->getPluralSuffixes($number);

        if ($number !== 1) {
            array_unshift($suffixes, (string) $number);
        }

        foreach ($suffixes as $suffix) {
            if ($language->hasKey($key . '_' . $suffix)) {
                $key .= '_' . $suffix;

                break;
            }
        }

        return \sprintf($language->_($key), $number, ...$values);
    }

    /**
     * Does the mail template have its own html body: the one of the language, else the one for all languages (as Joomla reads it
     * when it sends the mail)?
     *
     * @param   string  $templateId  The id of the mail template.
     * @param   string  $language    The language of the mail.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    protected static function hasHtmlBody(string $templateId, string $language): bool
    {
        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->createQuery()
                ->select($db->quoteName('htmlbody'))
                ->from($db->quoteName('#__mail_templates'))
                ->where($db->quoteName('template_id') . ' = :id')
                ->whereIn($db->quoteName('language'), ['', $language], ParameterType::STRING)
                ->order($db->quoteName('language') . ' DESC')
                ->bind(':id', $templateId);

            return (string) $db->setQuery($query, 0, 1)->loadResult() !== '';
        } catch (Exception) {
            return false;
        }
    }

    /**
     * The sender of the e-mails of the forum: its address with the name of the option "Sender name" (emailSenderName), or the title of the forum.
     *
     * @return  array{0: string, 1: string}
     *
     * @since   Kunena 8.0
     */
    public static function sender(): array
    {
        $config = KunenaConfig::getInstance();
        $name   = !empty($config->emailSenderName) ? $config->emailSenderName : $config->boardTitle;

        return [(string) $config->email, MailHelper::cleanAddress((string) $name)];
    }

    /**
     * Send a mail which is made from a mail template of Joomla to one address.
     *
     * @param   string  $templateId  The id of the mail template.
     * @param   string  $language    The language of the receiver (the language of the site when it is empty).
     * @param   Mail    $mail        The mail: the sender, the headers and the reply address are set already.
     * @param   array   $html        The values of the tags for the html body and the subject.
     * @param   array   $plain       The values of the tags for the plain text body (the values of $html when it is empty).
     * @param   array   $unsafe      The tags with text of a user: they are escaped in the html body (all of them when the template
     *                               has no html body).
     * @param   string  $to          The address.
     *
     * @return  boolean
     *
     * @since   Kunena 8.0
     */
    public static function send(string $templateId, string $language, Mail $mail, array $html, array $plain, array $unsafe, string $to): bool
    {
        if (isset(KunenaEmail::$mailer_error_status)) {
            // Mailer is broken, so prevent any sending.
            Log::add(KunenaEmail::$mailer_error_status->getMessage(), Log::ERROR, 'kunena');

            return false;
        }

        if ($language === '') {
            $language = Factory::getApplication()->getLanguage()->getTag();
        }

        $success = false;

        $labels = self::labels($templateId, self::language($language), $html);
        $plain  = ($plain ?: $html) + $labels;
        $html += $labels;
        $unsafe = array_merge($unsafe, array_keys($labels));

        // Joomla makes the HTML of a template without a html body from the plain text, with the plain values: the message of a user
        // is text there, not the HTML which $html has, so every value is escaped.
        if (!self::hasHtmlBody($templateId, $language)) {
            $unsafe = array_keys($html + $plain);
        }

        try {
            $mail->clearAllRecipients();

            $template = new MailTemplate(
                $templateId,
                $language,
                $mail,
                Factory::getContainer()->get(LanguageFactoryInterface::class),
                Factory::getContainer()->get(DatabaseInterface::class)
            );
            $template->addTemplateData($html);
            $template->addTemplateData($plain, true);
            $template->addUnsafeTags($unsafe);
            $template->addRecipient($to);

            $success = (bool) $template->send();
        } catch (Exception $e) {
            Log::add($e->getMessage(), Log::ERROR, 'kunena');
        }

        KunenaLog::log(
            KunenaLog::TYPE_ACTION,
            $success ? KunenaLog::LOG_EMAIL_NOTIFICATION_SENT : KunenaLog::LOG_EMAIL_NOTIFICATION_NOTSENT,
            $success ? ['mail_subject' => $mail->Subject, 'emailsent' => 1] : ['mail_subject' => $mail->Subject, 'totalEmailsAttempted' => 1]
        );

        return $success;
    }
}
