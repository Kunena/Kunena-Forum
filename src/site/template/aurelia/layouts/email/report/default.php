<?php

/**
 * Kunena Component
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Email
 *
 * @copyright   Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaParser;
use Kunena\Forum\Libraries\Route\KunenaRoute;

$config            = KunenaConfig::getInstance();
$user              = $this->message->getAuthor();
$this->messageLink = KunenaRoute::siteHost() . $this->message->getUrl(null, false);

// The address of the site for the header image: from the command line (a queued mail) there is no request to take it from,
// so the live site of the configuration is used when it is set.
if (PHP_SAPI === 'cli') {
    $liveSite   = trim((string) Factory::getApplication()->get('live_site', ''));
    $headerBase = $liveSite !== '' ? rtrim($liveSite, '/') : rtrim(Uri::root(), '/');
} else {
    $headerBase = rtrim(Uri::root(), '/');
}

// Report moderator email (plain text)
$alt = <<<EOS
{$this->text('COM_KUNENA_REPORT_RSENDER')} {$this->me->username} ({$this->me->name})
{$this->text('COM_KUNENA_REPORT_RREASON')} {$this->title}
{$this->text('COM_KUNENA_REPORT_RMESSAGE')} {$this->content}

{$this->text('COM_KUNENA_REPORT_POST_POSTER')} {$user->username} ({$user->name})
{$this->text('COM_KUNENA_REPORT_POST_SUBJECT')}: {$this->message->getTopic()->subject}

{$this->text('COM_KUNENA_REPORT_POST_MESSAGE')}
-----
{$this->message->displayField('message', false)}
-----

{$this->text('COM_KUNENA_REPORT_POST_LINK')} {$this->messageLink}
EOS;

// Report moderator email (HTML)
if (!$config->plainEmail) :
    $this->mail->isHTML(true);
    $this->mail->Encoding = 'base64';
    // With the text next to the HTML: a mail with HTML only counts as a sign of spam for the mail servers.
    $this->mail->AltBody = $alt;
    ?>
    <html xmlns="http://www.w3.org/1999/xhtml" lang="<?php echo htmlspecialchars(Factory::getApplication()->getLanguage()->getTag(), ENT_QUOTES, 'UTF-8'); ?>">
    <head>
        <meta http-equiv="content-type" content="text/html; charset=utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0;">
        <meta name="format-detection" content="telephone=no"/>

        <style>
            body {
                margin: 0;
                padding: 0;
                min-width: 100%;
                width: 100% !important;
                height: 100% !important;
            }

            body, table, td, div, p, a {
                -webkit-font-smoothing: antialiased;
                text-size-adjust: 100%;
                -ms-text-size-adjust: 100%;
                -webkit-text-size-adjust: 100%;
                line-height: 100%;
            }

            /*noinspection CssUnknownProperty*/
            table, td {
                mso-table-lspace: 0;
                mso-table-rspace: 0;
                border-collapse: collapse !important;
                border-spacing: 0;
            }

            img {
                border: 0;
                line-height: 100%;
                outline: none;
                text-decoration: none;
                -ms-interpolation-mode: bicubic;
            }

            #outlook a {
                padding: 0;
            }

            .ExternalClass p, .ExternalClass span, .ExternalClass font, .ExternalClass td, .ExternalClass div {
                line-height: 100%;
            }

            @media all and (min-width: 560px) {
                .container {
                    border-radius: 8px;
                    -webkit-border-radius: 8px;
                }
            }

            a, a:hover {
                color: #127DB3;
            }

            .footer a, .footer a:hover {
                color: #999999;
            }

        </style>

        <title><?php echo Text::_('COM_KUNENA_REPORT_MSG') . " " . $config->boardTitle; ?></title>

    </head>

    <body topmargin="0" rightmargin="0" bottommargin="0" leftmargin="0" marginwidth="0" marginheight="0" width="100%"
          style="border-collapse: collapse; border-spacing: 0; margin: 0; padding: 0; width: 100%; height: 100%; -webkit-font-smoothing: antialiased; text-size-adjust: 100%; -ms-text-size-adjust: 100%; -webkit-text-size-adjust: 100%; line-height: 100%;
    background-color: #F0F0F0;
    color: #000000;"
          bgcolor="#F0F0F0"
          text="#000000">

    <table border="0" cellpadding="0" cellspacing="0" align="center"
           style="border-collapse: collapse; border-spacing: 0; padding: 0; width: 100%; background-color: #f0f0f0;"
           class="wrapper">

        <tr>
            <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; width: 87.5%;
            background-color: #F0F0F0;
            padding: 20px 6.25%;">

                <p>
                </p>
            </td>
        </tr>

    </table>

    <table width="100%" align="center" border="0" cellpadding="0" cellspacing="0"
           style="border-collapse: collapse; border-spacing: 0; margin: 0; padding: 0; width: 100%;" class="background">
        <tr>
            <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; padding: 0;"
                bgcolor="#F0F0F0">

                <table border="0" cellpadding="0" cellspacing="0" align="center"
                       bgcolor="#FFFFFF"
                       width="560" style="border-collapse: collapse; border-spacing: 0; padding: 0; width: inherit;
    max-width: 560px;" class="container">

                    <tr>
                        <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; width: 87.5%; font-size: 16px; font-weight: bold; line-height: 130%;
            padding: 25px 6.25% 0;color: #999999;font-family: sans-serif;" class="header">
                            <?php echo Text::_('COM_KUNENA_REPORT_RSENDER') . ' ' . $this->escape($this->me->username . ' (' . $this->me->name . ')'); ?>
                        </td>
                    </tr>

                    <?php if (!empty($config->emailHeader)) : ?>
                        <tr>
                            <td align="center" valign="top"
                                style="border-collapse: collapse; border-spacing: 0; margin: 0; padding: 20px 0 0;"
                                class="hero"><a target="_blank" style="text-decoration: none;"
                                                href="#"><img border="0" vspace="0" hspace="0"
                                                              src="<?php echo htmlspecialchars($headerBase . '/' . ltrim($config->emailHeader, '/'), ENT_QUOTES, 'UTF-8'); ?>"
                                                              alt="Please enable images to view this content"
                                                              title="Forum"
                                                              width="<?php echo (int) $config->emailHeaderSizeX; ?>"
                                                              style="
            width: 100%;
            max-width: <?php echo (int) $config->emailHeaderSizeX; ?>px;
            color: #000000; font-size: 13px; margin: 0; padding: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; border: none; display: block;"/></a>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <tr>
                        <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; width: 87.5%; font-size: 17px;
            padding: 25px 6.25% 0;color: #999999;font-family: sans-serif;text-align:left;" class="paragraph">
                            <div><?php echo Text::_('COM_KUNENA_REPORT_RREASON') . ' ' . $this->escape($this->title); ?></div>
                            <div><?php echo Text::_('COM_KUNENA_REPORT_RMESSAGE') . ' ' . $this->escape($this->content); ?></div>

                            <div><?php echo Text::_('COM_KUNENA_REPORT_POST_POSTER') . ' ' . $this->escape($user->username . ' (' . $user->name . ')'); ?></div>
                            <div><?php echo Text::_('COM_KUNENA_REPORT_POST_SUBJECT') . ': ' . $this->escape($this->message->getTopic()->subject); ?></div>
                            <br/>
                            <div><?php echo Text::_('COM_KUNENA_REPORT_POST_MESSAGE'); ?></div>
                            <hr/>
                            <div><?php echo KunenaParser::absoluteUrls((string) $this->message->displayField('message'), KunenaRoute::siteHost()); ?></div>
                        </td>
                    </tr>

                    <tr>
                        <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; width: 87.5%;
            padding: 25px 6.25% 5px;" class="button"><a
                                    href="<?php echo htmlspecialchars((string) $this->messageLink, ENT_QUOTES, 'UTF-8'); ?>" target="_blank"
                                    style="text-decoration: underline;">
                                <table border="0" cellpadding="0" cellspacing="0" align="center"
                                       style="max-width: 240px; min-width: 120px; border-collapse: collapse; border-spacing: 0; padding: 0;">
                                    <tr>
                                        <td align="center" valign="middle"
                                            style="padding: 12px 24px; margin: 0; text-decoration: underline; border-collapse: collapse; border-spacing: 0; border-radius: 4px; -webkit-border-radius: 4px;"
                                            bgcolor="#0072C6"><a target="_blank" style="text-decoration: underline;
                    color: #FFFFFF; font-family: sans-serif; font-size: 17px; font-weight: 400; line-height: 120%;"
                                                                 href="<?php echo htmlspecialchars((string) $this->messageLink, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo Text::_('COM_KUNENA_REPORT_POST_LINK'); ?>
                                            </a>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td></td>
                                    </tr>
                                </table>
                            </a>
                        </td>
                    </tr>

                </table>

                <table border="0" cellpadding="0" cellspacing="0" align="center"
                       width="560" style="border-collapse: collapse; border-spacing: 0; padding: 0; width: inherit;
    max-width: 560px;" class="wrapper">

                    <tr>
                        <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; width: 87.5%; font-size: 13px; font-weight: 400; line-height: 150%;
            padding: 20px 6.25%;color: #999999;font-family: sans-serif;" class="footer">
                            <?php echo Text::_('COM_KUNENA_POST_EMAIL_NOTIFICATION3'); ?><br/>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    </body>
    </html>
<?php else : ?>
    <?php
    $this->mail->isHTML(false);
    echo $alt;
endif; ?>
