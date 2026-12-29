<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Framework
 * @subpackage      BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Libraries\BBCode\Library;

\defined('_JEXEC') or die();

// phpcs:disable PSR1.Methods.CamelCapsMethodName.NotCamelCaps -- The parser of NBBC calls the methods of the tags by the names in the list of the tags (DoQuote...).

use Exception;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Attachment\KunenaAttachment;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\BBCode\KunenaBBCode;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;
use Kunena\Forum\Libraries\Html\KunenaGuestMedia;
use Kunena\Forum\Libraries\Layout\KunenaLayout;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\User\KunenaUserHelper;
use Nbbc\BBCode;
use Nbbc\BBCodeLibrary;

/**
 * The tags of the files: attachments, files and images. A part of the KunenaBBCodeLibrary.
 *
 * @psalm-require-extends BBCodeLibrary
 *
 * @since   Kunena 8.0
 */
trait BBCodeFilesTrait
{
    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoAttachment($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $attachments = null;

        if ($bbcode->parent instanceof KunenaMessage) {
            $attachments = $bbcode->parent->getAttachments();
        } elseif (\is_object($bbcode->parent) && isset($bbcode->parent->attachments) && \is_array($bbcode->parent->attachments)) {
            // A list only: the private part of a message is shown with the private message as its parent, whose attachments are
            // the number of its files (a column). An empty tag took the first file of that number, a TypeError, and the message
            // was an error for its readers.
            $attachments = &$bbcode->parent->attachments;
        }

        $attachment = null;

        // A guest does not get the name of an image or a file which is hidden from him: the list of the attachments leaves it out, so
        // the tag showed its text, the name of the file, which makes its address. Also the tag in a quote of another message.
        $isGuest = !Factory::getApplication()->getIdentity()?->id;

        if (!empty($default)) {
            $attachment = KunenaAttachmentHelper::get($default);

            if ($isGuest && KunenaGuestMedia::hides($attachment, $bbcode->UnHTMLEncode(strip_tags($content)))) {
                return $this->hiddenAttachment(KunenaGuestMedia::isImage($attachment, $bbcode->UnHTMLEncode(strip_tags($content))));
            }

            // Only an attachment of this message (or one which the user has just uploaded for it) is shown: a number in the text
            // must not show the file of another message, which the reader may not see.
            $mine = !$attachment->mesid && $attachment->userid && (int) $attachment->userid === (int) KunenaUserHelper::getMyself()->userid;

            if (!$attachment->exists() || (!isset($attachments[$attachment->id]) && !$mine)) {
                // The text of the tag is HTML already.
                return $content;
            }

            unset($attachments[$attachment->id]);
        } elseif (empty($content) && !empty($attachments)) {
            $attachment = array_shift($attachments);
        } elseif (!empty($attachments)) {
            foreach ($attachments as $att) {
                if ($att->getFilename() == $content) {
                    $attachment = $att;
                    unset($attachments[$att->id]);
                    break;
                }
            }
        } else {
            return '';
        }

        // Display tag in activity streams etc.. A name which is no file of the message goes on as on the page (its text): the missing
        // attachment was asked whether it is an image, an Error, and the activity stream did not show.
        if ($attachment && (!isset($attachments) || !empty($bbcode->parent->forceMinimal))) {
            if ($attachment->isImage()) {
                $hide = $this->config->showImgForGuest == 0 && Factory::getApplication()->getIdentity()->id == 0;

                if (!$hide) {
                    return "<div class=\"kmsgimage\">{$attachment->getImageLink()}</div>";
                }
            } elseif ($attachment->isVideo()) {
                $hide = $this->config->showFileForGuest == 0 && Factory::getApplication()->getIdentity()->id == 0;

                if (!$hide) {
                    return "<div class=\"kmsgvideo\">{$attachment->getUrl()}</div>";
                }
            } else {
                $hide = $this->config->showFileForGuest == 0 && Factory::getApplication()->getIdentity()->id == 0;

                if (!$hide) {
                    return "<div class=\"kmsgattach\"><h4>" . Text::_('COM_KUNENA_FILEATTACH') . "</h4>" . Text::_('COM_KUNENA_FILENAME') . " <a href=\"" . $attachment->getUrl() . "\" target=\"_blank\" rel=\"nofollow noopener noreferrer\">" . $attachment->getFilename() . "</a><br />" . Text::_('COM_KUNENA_FILESIZE') . ' ' . number_format(\intval($attachment->size) / 1024, 0, '', ',') . ' KB' . "</div>";
                }
            }
        }

        if (!$attachment && !empty($bbcode->parent->inline_attachments)) {
            foreach ($bbcode->parent->inline_attachments as $att) {
                if ($att->getFilename() == trim(strip_tags($content))) {
                    $attachment = $att;
                    break;
                }
            }
        }

        if (!$attachment) {
            if ($isGuest && KunenaGuestMedia::hides(null, $bbcode->UnHTMLEncode(strip_tags($content)))) {
                return $this->hiddenAttachment(KunenaGuestMedia::isImage(null, $bbcode->UnHTMLEncode(strip_tags($content))));
            }

            return $content;
        }

        return $this->renderAttachment($attachment, $bbcode);
    }

    /**
     * The note in the place of an attachment which is hidden from the guests.
     *
     * @param   bool  $image  The attachment is an image.
     *
     * @return  string  HTML.
     *
     * @throws  Exception
     * @since   Kunena 8.0
     */
    private function hiddenAttachment(bool $image): string
    {
        return (string) KunenaLayout::factory($image ? 'BBCode/Image' : 'BBCode/File')
            ->set('title', Text::_($image ? 'COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG' : 'COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE'))
            ->setLayout('unauthorised');
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoFile($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            // The name parameter is the text of the member as it was written (the content is encoded by the parser already).
            $minimalName = !empty($params["name"])
                ? htmlspecialchars(basename((string) $params["name"]), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                : basename(trim(strip_tags($content)));

            return '[ ' . $minimalName . ' ]';
        }

        // Make sure that filename does not contain path or URL.
        $filename = basename(!empty($params['name']) ? $params['name'] : $bbcode->UnHTMLEncode(trim(strip_tags($content))));
        $path     = "attachments/legacy/files/{$filename}";
        $filepath = KPATH_MEDIA . '/' . $path;
        $fileurl  = KURL_MEDIA . '/' . $path;

        // Legacy attachments support. A list only: the attachments of a private part are the number of its files (see DoAttachment()).
        if (isset($bbcode->parent->attachments) && \is_array($bbcode->parent->attachments)) {
            $attachments = &$bbcode->parent->attachments;

            foreach ($attachments as $id => $attachment) {
                if ($attachment->getFilename() == $filename && $attachment->folder == 'media/kunena/attachments/legacy/files') {
                    unset($attachments[$id]);

                    return $this->renderAttachment($attachment, $bbcode, false);
                }
            }
        }

        $layout = KunenaLayout::factory('BBCode/File')
            ->set('url', null)
            ->set('filename', null)
            ->set('size', 0)
            ->set('canLink', $bbcode->autoLink_disable == 0);

        if (Factory::getApplication()->getIdentity()->id == 0 && $this->config->showFileForGuest == 0) {
            // Hide between content from non-registered users
            return (string) $layout
                ->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEFILE'))
                ->setLayout('unauthorised');
        }

        $layout->set('filename', $filename);
        $layout->set('size', $params['size'] ?? 0);

        if (!is_file($filepath)) {
            // File does not exist (or URL was pointing somewhere else).
            $layout
                ->set('title', Text::sprintf('COM_KUNENA_ATTACHMENT_DELETED', $bbcode->HTMLEncode($filename)))
                ->setLayout('deleted');
        } else {
            $layout
                ->set('title', Text::_('COM_KUNENA_FILEATTACH'))
                ->set('url', $fileurl)
                ->set('size', fileSize($filepath));
        }

        return (string) $layout;
    }

    /**
     * @param   mixed  $bbcode   bbcode
     * @param   mixed  $action   action
     * @param   mixed  $name     name
     * @param   mixed  $default  default
     * @param   mixed  $params   params
     * @param   mixed  $content  content
     *
     * @return  boolean|string
     *
     * @since   Kunena 6.0
     * @throws  Exception
     */
    public function DoImage($bbcode, $action, $name, $default, $params, $content)
    {
        if ($action == BBCode::BBCODE_CHECK) {
            return true;
        }

        $fileurl = $bbcode->UnHTMLEncode(trim(strip_tags($content)));

        if (!$bbcode->IsValidURL($fileurl, false, true)) {
            return htmlspecialchars($params['_tag'], ENT_COMPAT, 'UTF-8') . $content . htmlspecialchars($params['_endtag'], ENT_COMPAT, 'UTF-8');
        }

        // Emoticons inserted by the editor are stored as an image path in the message: rebuild it with the address of the
        // current site, so they keep working after the site moved to another (sub)folder or domain.
        $emoticonUrl = KunenaBBCode::emoticonUrl($fileurl, $bbcode->getSmileyURL(), $bbcode->getSmileyDir());

        if ($emoticonUrl !== null) {
            $fileurl = $emoticonUrl;
        }

        $filename = basename($fileurl);

        // Display tag in activity streams etc..
        if (!empty($bbcode->parent->forceMinimal)) {
            return "<a href=\"" . $bbcode->HTMLEncode($fileurl) . "\" rel=\"nofollow noopener noreferrer\" target=\"_blank\">" . $bbcode->HTMLEncode($filename) . '</a>';
        }

        // Legacy attachments support (a list only, see DoAttachment()).
        if (isset($bbcode->parent->attachments) && \is_array($bbcode->parent->attachments) && str_contains($fileurl, '/media/kunena/attachments/legacy/images/')) {
            // Remove attachment from the attachments list and show it if it exists.
            $attachments = &$bbcode->parent->attachments;

            foreach ($attachments as $id => $attachment) {
                if ($attachment->getFilename() == $filename && $attachment->folder == 'media/kunena/attachments/legacy/images') {
                    unset($attachments[$id]);

                    return $this->renderAttachment($attachment, $bbcode);
                }
            }
        }

        // The words of alt=..., also several words without quotes (alt=my words, issue #6751).
        $altText = KunenaBBCode::imageAlt((string) $params['_tag']);

        $layout = KunenaLayout::factory('BBCode/Image')
            ->set('title', Text::_('COM_KUNENA_FILEATTACH'))
            ->set('url', null)
            ->set('filename', null)
            ->set('size', $params['size'] ?? 0)
            ->set('float', $params['float'] ?? 0)
            ->set('alt', $altText ?? 0)
            ->set('canLink', $bbcode->autoLink_disable == 0);

        // When image is set to don't show to guest, it should display the smilies: an emoticon of the site (emoticonUrl() above,
        // which finds its file), not any address with "media/kunena/emoticons" in it, which showed any picture to the guests.
        if (Factory::getApplication()->getIdentity()->id == 0 && $this->config->showImgForGuest == 0 && $emoticonUrl === null) {
            // Hide between content from non-registered users.
            return (string) $layout->set('title', Text::_('COM_KUNENA_SHOWIMGFORGUEST_HIDEIMG'))->setLayout('unauthorised');
        }

        // Obey image security settings.
        if ($this->config->bbcodeImgSecure != 'image') {
            // WebP and AVIF as the uploads and the media manager of Joomla take them: they were shown as their address.
            if ($bbcode->autoLink_disable == 0 && !preg_match("/\\.(?:gif|jpeg|jpg|jpe|png|webp|avif)$/ui", $fileurl)) {
                // If the image has not legal extension, return it as link or text.
                if ($this->config->bbcodeImgSecure == 'link') {
                    if (!preg_match('`^(/|https?://)`', $fileurl)) {
                        $fileurl = 'http://' . $fileurl;
                    }

                    // The link of the template (BBCode/URL), as the other links of the message: a link of the site or of an own
                    // domain gets no rel="nofollow", a template can change how it looks.
                    $link = KunenaLayout::factory('BBCode/URL');

                    if ($link->getPath()) {
                        $internal = KunenaRoute::isInternal($fileurl);

                        return (string) $link
                            ->set('content', $bbcode->HTMLEncode($fileurl))
                            ->set('url', $fileurl)
                            ->set('target', '_blank')
                            ->set('internal', $internal)
                            ->set('ownDomain', !$internal && KunenaBBCode::isOwnDomain($fileurl, (string) $this->config->ownDomains));
                    }

                    return "<a href=\"" . $bbcode->HTMLEncode($fileurl) . "\" rel=\"nofollow noopener noreferrer\" target=\"_blank\">" . $bbcode->HTMLEncode($fileurl) . '</a>';
                }

                return $bbcode->HTMLEncode($fileurl);
            }
        }

        return (string) $layout->set('url', $fileurl);
    }

    /**
     * @param   KunenaAttachment  $attachment    attachment
     * @param   object            $bbcode        bbcode
     * @param   bool              $displayImage  display image
     *
     * @return  string|void
     *
     * @since   Kunena 6.0
     * @throws Exception
     */
    protected function renderAttachment(KunenaAttachment $attachment, object $bbcode, $displayImage = true)
    {
        // Display nothing in subscription mails
        if (!empty($bbcode->context)) {
            return '';
        }

        $layout = KunenaLayout::factory('BBCode/Attachment')
            ->set('attachment', $attachment)
            ->set('canLink', $bbcode->autoLink_disable == 0);
        $bbcode->parent->inline_attachments[$attachment->id] = $attachment;

        if (!$attachment->exists() || !$attachment->getPath()) {
            return (string) $layout->setLayout('deleted');
        }

        if (!$attachment->isAuthorised() && !$this->config->showImgForGuest && $attachment->id != '0') {
            return (string) $layout->setLayout('unauthorised');
        }

        if (!$attachment->isAuthorised()) {
            return (string) $layout->setLayout('unauthorised');
        }

        if ($displayImage && $attachment->isImage()) {
            $layout->setLayout('image');
        }

        return (string) $layout;
    }
}
