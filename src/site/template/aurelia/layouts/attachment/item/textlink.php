<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaLightbox;
use Kunena\Forum\Libraries\Icons\KunenaIcons;

$attachment = $this->attachment;

if (!$attachment->getPath()) {
    return;
}

$config = KunenaConfig::getInstance();

$attributesLink = $attachment->isImage() ? KunenaLightbox::attributes('none', $attachment->getUrl(false, false, false), $attachment->getFilename(false)) : '';
?>

<a class="btn btn-outline-primary border btn-sm" data-bs-toggle="popover" data-bs-placement="bottom" data-bs-trigger="hover"
    target="_blank"
    rel="noopener noreferrer"
    data-bs-content="<?php echo Text::_('COM_KUNENA_FILESIZE') . ' ' . HTMLHelper::_('kunenaforum.formatfilesize', $attachment->size, 2); ?>
" data-original-title="<?php echo $attachment->getShortName(); ?>"
    href="<?php echo $attachment->getUrl(false, false, true); ?>"
    title="<?php echo htmlspecialchars(KunenaAttachmentHelper::shortenFilename($attachment->getFilename(false), (int) $config->attachStart, (int) $config->attachEnd), ENT_QUOTES, 'UTF-8'); ?>" <?php echo $attributesLink; ?>>
    <?php echo KunenaIcons::info(); ?>
</a>