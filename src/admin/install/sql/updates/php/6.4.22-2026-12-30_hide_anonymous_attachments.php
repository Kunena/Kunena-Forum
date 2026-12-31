<?php

/**
 * Kunena Component
 *
 * @package        Kunena.Installer
 *
 * @copyright      Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license        https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link           https://www.kunena.org
 **/
defined('_JEXEC') or die();

use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;

/**
 * The files of the anonymous messages had the name of their upload, in the folder of the user who uploaded them: that address told
 * who wrote the message. They get a name which nobody can guess.
 *
 * @param   mixed  $parent  The installer.
 *
 * @return  array
 *
 * @throws  Exception
 * @since   Kunena 6.4.22
 */
function kunena_6422_2026_12_30_hide_anonymous_attachments($parent)
{
    KunenaAttachmentHelper::hideAnonymousFiles();

    return ['action' => '', 'name' => '6.4.22-2026-12-30_hide_anonymous_attachments.php', 'success' => true];
}
