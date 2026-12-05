<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.Message
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Forum\Message\KunenaMessage;

/*
 * The list of the attachments under a message, for each place of the profile (template option avatarPosition): the files which the user
 * may read (KunenaMessage::getAttachments()) and which are not in the text. A sound or a video is always in the list. Nothing when there
 * is none. The property attachments has the files of the message.
 */

// A file is in the text when its tag is there. "Insert" of the editor marks it (inline) at once: with the edit cancelled, or the tag taken out
// again, the file was neither in the text nor in this list.
$inText = static function ($attachment): bool {
    // A private file can be in the text of the private part, which is not the one of the message.
    if ($attachment->protected >= 32) {
        return (bool) $attachment->inline;
    }

    $text = (string) $attachment->getMessage()->message;

    return $attachment->inline && (\in_array((int) $attachment->id, KunenaMessage::getAttachmentIdsInText($text), true)
        || str_contains($text, (string) ($attachment->filename_real ?: $attachment->filename)));
};

$listed = array_filter(
    (array) $this->attachments,
    // A protected file which is in the text is not for the list; a private file only for the users of its private message.
    static fn ($attachment) => !$attachment->protected || $attachment->isAuthorised('private')
        ? !$inText($attachment) || $attachment->isAudio() || $attachment->isVideo()
        : $attachment->protected < 32 && !$inText($attachment)
);

if (!$listed) {
    return;
}
?>
<div class="card mx-2 mb-4">
    <div class="card-header px-4"><?php echo Text::_('COM_KUNENA_ATTACHMENTS'); ?></div>
    <div class="card-body kattach p-4">
        <ul class="thumbnails list-unstyled d-flex flex-wrap gap-3 mb-0">
            <?php foreach ($listed as $attachment) : ?>
                <?php if ($attachment->isAudio()) : ?>
                    <li class="w-100"><?php echo $attachment->getLayout()->render('audio'); ?></li>
                <?php elseif ($attachment->isVideo()) : ?>
                    <li class="w-100"><?php echo $attachment->getLayout()->render('video'); ?></li>
                <?php else : ?>
                    <li class="text-center">
                        <div class="thumbnail">
                            <?php echo $attachment->getLayout()->render('thumbnail'); ?>
                            <?php echo $attachment->getLayout()->render('textlink'); ?>
                        </div>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>
</div>
<div class="clearfix"></div>
