<?php

/**
 * Kunena Component
 *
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
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Route\KunenaRoute;

$config            = KunenaConfig::getInstance();
$author            = $this->message->getAuthor();
$subject           = $this->message->subject ? $this->message->subject : $this->message->getTopic()->subject;
$this->messageLink = ($this->messageUrl ?? '') ?: KunenaRoute::siteHost() . $this->message->getUrl(null, false);
if (PHP_SAPI === 'cli') {
    $liveSite   = trim((string) Factory::getApplication()->get('live_site', ''));
    $headerBase = $liveSite !== ''
        ? rtrim($liveSite, '/')
        : ((($this->messageUrl ?? '') !== '') ? (new Uri($this->messageUrl))->toString(['scheme', 'host', 'port']) : rtrim(Uri::root(), '/'));
} else {
    $headerBase = rtrim(Uri::root(), '/');
}

// The author of an approved message gets the approved heading, without the subscription texts and the unsubscribe part.
$approved = !empty($this->approved);

if ($approved) {
    $msg1 = Text::_(KunenaMessage::subscriptionHeadingKey((bool) $this->message->parent, true));
    $msg2 = '';
    $more = '';
} else {
    $msg1 = KunenaMessage::formatEmailHeading(Text::_(KunenaMessage::subscriptionHeadingKey((bool) $this->message->parent, false)), $config->boardTitle, $author->getName('???', false));
    $msg2 = $this->message->parent ? Text::_('COM_KUNENA_POST_EMAIL_NOTIFICATION2') : Text::_('COM_KUNENA_POST_EMAIL_NOTIFICATION2_CAT');
    $more = ($this->once ?
        Text::_(
            $this->message->parent ? 'COM_KUNENA_POST_EMAIL_NOTIFICATION_MORE_READ' :
                'COM_KUNENA_POST_EMAIL_NOTIFICATION_MORE_SUBSCRIBE'
        ) . "\n" : '');
}

// New post email for subscribers (plain text)
if ($config->mailFull) {
    $full = Text::_('COM_KUNENA_MESSAGE') . ': ';
    $full .= "\n";
    $full .= $this->message->displayField('message', false);
} else {
    $full = '';
}

$unsubscribe = '';

if (!$approved && !empty($this->unsubscribeUrl)) {
    $unsubscribe = "

" . Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC') . "
" . $this->unsubscribeUrl;
}

$alt = <<<EOS
{$msg1}

{$this->text('COM_KUNENA_MESSAGE_SUBJECT')} : {$subject}

{$this->text('COM_KUNENA_CATEGORY')} : {$this->message->getCategory()->name}

{$this->text('COM_KUNENA_VIEW_POSTED')} : {$author->getName('???', false)}

{$this->text('COM_KUNENA_EMAIL_MESSAGE_LINK_URL')} : {$this->messageLink}
{$full}

{$msg2}
{$more}

{$this->text('COM_KUNENA_POST_EMAIL_NOTIFICATION3')}{$unsubscribe}
EOS;

if (!$config->plainEmail) :
// New post email for subscribers (HTML)
    $this->mail->isHtml(true);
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

        <title><?php echo htmlspecialchars((string) $msg1, ENT_QUOTES, 'UTF-8'); ?></title>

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
                            <?php echo htmlspecialchars((string) $msg1, ENT_QUOTES, 'UTF-8'); ?>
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
                                                              height="<?php echo (int) $config->emailHeaderSizeY; ?>"
                                                              style="width: 100%;
            max-width: <?php echo (int) $config->emailHeaderSizeX; ?>px;
            height: auto;
            color: #000000; font-size: 13px; margin: 0; padding: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; border: none; display: block;"/></a>
                            </td>
                        </tr>
                    <?php endif; ?>

                    <tr>
                        <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; width: 87.5%; font-size: 17px;
            padding: 25px 6.25% 0;color: #999999;font-family: sans-serif;text-align:left;" class="paragraph">
                            <div>
                                <p><?php echo Text::_('COM_KUNENA_MESSAGE_SUBJECT') . " : " . htmlspecialchars((string) $subject, ENT_QUOTES, 'UTF-8'); ?></p>
                                <p><?php echo Text::_('COM_KUNENA_CATEGORY') . " : " . htmlspecialchars((string) $this->message->getCategory()->name, ENT_QUOTES, 'UTF-8'); ?></p>
                                <p><?php echo Text::_('COM_KUNENA_VIEW_POSTED') . " : " . htmlspecialchars((string) $author->getName('???', false), ENT_QUOTES, 'UTF-8'); ?></p>

                                <p><?php echo Text::_('COM_KUNENA_EMAIL_MESSAGE_LINK_URL');?> :
                                    <a href="<?php echo htmlspecialchars((string) $this->messageLink, ENT_QUOTES, 'UTF-8'); ?>"><b><?php echo htmlspecialchars((string) $this->messageLink, ENT_QUOTES, 'UTF-8'); ?></b></a>
                                </p>
                            </div>

                            <?php if ($config->mailFull == 1) :
                                echo Text::_('COM_KUNENA_MESSAGE'); ?>:
                                <div>
                                    <p><?php echo $this->message->displayField('message', true, 'subscription'); ?></p>
                                </div>
                            <?php endif; ?>

                            <?php if ($more) : ?>
                                <div>
                                    <p><?php echo $more; ?></p>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" valign="top" style="border-collapse: collapse; border-spacing: 0; margin: 0; width: 87.5%;
            padding: 25px 6.25% 5px;" class="button"><a
                                    href="<?php echo htmlspecialchars((string) $this->messageLink, ENT_QUOTES, 'UTF-8'); ?>"
                                    target="_blank" style="text-decoration: underline;">
                                <table border="0" cellpadding="0" cellspacing="0" align="center"
                                       style="max-width: 240px; min-width: 120px; border-collapse: collapse; border-spacing: 0; padding: 0;">
                                    <tr>
                                        <td align="center" valign="middle"
                                            style="padding: 12px 24px; margin: 0; text-decoration: underline; border-collapse: collapse; border-spacing: 0; border-radius: 4px; -webkit-border-radius: 4px;"
                                            bgcolor="#0072C6">
                                            <a target="_blank" style="text-decoration: underline;
                    color: #FFFFFF; font-family: sans-serif; font-size: 17px; font-weight: 400; line-height: 120%;"
                                               href="<?php echo htmlspecialchars((string) $this->messageLink, ENT_QUOTES, 'UTF-8'); ?>">
                                                <?php echo Text::_('COM_KUNENA_READMORE'); ?>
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
                            <?php echo Text::_('COM_KUNENA_POST_EMAIL_NOTIFICATION3'); ?>
                            <?php if (!$approved) : ?>
                                <br/>
                                <?php echo htmlspecialchars((string) $msg2, ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                            <?php if (!$approved && !empty($this->unsubscribeUrl)) : ?>
                                <br/><br/>
                                <?php echo Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE_DESC'); ?>
                                <a href="<?php echo htmlspecialchars($this->unsubscribeUrl, ENT_QUOTES, 'UTF-8'); ?>" style="color: #999999;"><?php echo Text::_('COM_KUNENA_EMAIL_UNSUBSCRIBE'); ?></a>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    </body>
    </html>
<?php else :
    $this->mail->isHTML(false);
    echo $alt;
endif; ?>
