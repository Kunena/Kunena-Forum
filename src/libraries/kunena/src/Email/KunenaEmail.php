<?php

/**
 * Kunena Component
 *
 * @package       Kunena.Framework
 * @subpackage    Email
 *
 * @copyright     Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license       https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link          https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\Email;

\defined('_JEXEC') or die();

use Exception;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Mail\Mail;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Log\KunenaLog;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * @since   Kunena 6.0
 */
abstract class KunenaEmail
{
    /**
     * @var     object
     * @since   Kunena 6.0
     */
    public static mixed $mailer_error_status = null;

    /**
     * @param   integer  $errno    error number
     * @param   string   $errstr   error string
     * @param   string   $errfile  error file
     * @param   string   $errline  error line
     *
     * @since   Kunena 6.0
     */
    public static function onMailError(int $errno, string $errstr, string $errfile, string $errline): bool
    {
        if (str_contains($errstr, "mail(): Failed to connect to mail server")) {
            static::$mailer_error_status = new MailerBrokenException(
                $errstr,
                $errno,
                Log::ERROR,
                $errfile,
                $errline,
            );

            Log::add(static::$mailer_error_status->errorMessage(), Log::ERROR, 'kunena');
        }

        return false;
    }

    /**
     * The address of a link in an e-mail of the forum with the source of the visit (utm_source=kunena&utm_medium=email), for the
     * statistics of the site, when the option "UTM Source" is on. The option was in the configuration and nothing read it.
     *
     * @param   string     $url      The address.
     * @param   bool|null  $enabled  The option; null reads the configuration.
     *
     * @since   Kunena 8.0
     */
    public static function utm(string $url, ?bool $enabled = null): string
    {
        $enabled ??= (bool) (KunenaConfig::getInstance()->utmSource ?? false);

        if (!$enabled || $url === '' || preg_match('/[?&]utm_source=/', $url)) {
            return $url;
        }

        // The values go before the part after # (the place in the page).
        $parts = explode('#', $url, 2);

        return $parts[0] . (str_contains($parts[0], '?') ? '&' : '?') . 'utm_source=kunena&utm_medium=email' . (isset($parts[1]) ? '#' . $parts[1] : '');
    }

    /**
     * The text of an e-mail which the code makes (the mentions, the digest): the HTML with its plain text next to it, as a mail with
     * HTML only counts as a sign of spam for the mail servers, or the plain text only with the option "Plain Text Emails".
     *
     * @param   Mail       $mail   The mail.
     * @param   string     $html   The HTML.
     * @param   string     $text   The plain text.
     * @param   bool|null  $plain  The option; null reads the configuration.
     *
     * @since   Kunena 8.0
     */
    public static function setBody(Mail $mail, string $html, string $text, ?bool $plain = null): void
    {
        $plain ??= (bool) (KunenaConfig::getInstance()->plainEmail ?? false);

        $mail->isHtml(!$plain);
        $mail->setBody($plain ? $text : $html);
        $mail->AltBody = $plain ? '' : $text;
    }

    /**
     * @param   Mail   $mail       mail
     * @param   array  $receivers  receivers
     *
     * @return boolean
     * @throws Exception
     * @since Kunena 6.0
     */
    public static function send($mail, array $receivers)
    {
        if (isset(static::$mailer_error_status)) {
            // Mailer is broken, so prevent any sending
            Log::add(static::$mailer_error_status->getMessage(), Log::ERROR, 'kunena');

            return false;
        }

        $chunks = array_chunk($receivers, 1);

        $success     = true;
        $totalEmails = \count($receivers);
        $emailsSent  = 0;

        if ($mail instanceof PHPMailer) {
            $mail->SMTPKeepAlive = true;
        }

        foreach ($chunks as $emails) {
            try {
                // An address which the mailer refuses (it is stricter than Joomla's check) must not stop the e-mails to the others: the queue
                // ended at it at every run, and nobody behind it on the list got the e-mail.
                $mail->ClearAddresses();
                $mail->addRecipient($emails);

                if ($mail->Send()) {
                    $emailsSent += \count($emails);
                } else {
                    $success = false;
                }
            } catch (Exception $e) {
                $success = false;
                Log::add($e->getMessage(), Log::ERROR, 'kunena');
            }
        }

        if ($mail instanceof PHPMailer) {
            $mail->smtpClose();
        }

        // Log email sending result
        if ($success && $emailsSent > 0) {
            KunenaLog::log(
                KunenaLog::TYPE_ACTION,
                KunenaLog::LOG_EMAIL_NOTIFICATION_SENT,
                ['mail_subject' => $mail->Subject, 'emailsent' => $emailsSent],
            );
        } elseif (!$success) {
            KunenaLog::log(
                KunenaLog::TYPE_ACTION,
                KunenaLog::LOG_EMAIL_NOTIFICATION_NOTSENT,
                ['mail_subject' => $mail->Subject, 'totalEmailsAttempted' => $totalEmails],
            );
        }

        return $success;
    }

    /**
     * The recipients who get the e-mail: not those without the system e-mails of Joomla when the forum respects that ("Treat as System Email"). The
     * option is about the e-mails: an inbox is told for all of them before.
     *
     * @param   array  $recipients  The rows of KunenaAccess::getSubscribers() or KunenaUserFollow::getRecipients().
     *
     * @since   Kunena 8.0
     */
    public static function withSystemEmails(array $recipients): array
    {
        return array_values(array_filter($recipients, static fn (object $recipient): bool => (bool) ($recipient->sendEmail ?? true)));
    }
}
