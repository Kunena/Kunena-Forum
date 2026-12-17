<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.System
 * @subpackage      BBCode
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Kunena\Forum\Libraries\Attachment\KunenaAttachmentHelper;
use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Icons\KunenaIcons;

$attachment = $this->attachment;

$config = KunenaConfig::getInstance();
?>

<a class="btn btn-sm" data-bs-toggle="popover" data-bs-placement="bottom" data-bs-trigger="hover" target="_blank"
    rel="noopener noreferrer"
    data-bs-content="Filesize: <?php echo HTMLHelper::_('kunenaforum.formatfilesize', $attachment->size, 2); ?>
" data-original-title="<?php echo $attachment->getShortName(); ?>" href="<?php echo $attachment->getUrl(); ?>"
    title="<?php echo htmlspecialchars(KunenaAttachmentHelper::shortenFilename($attachment->getFilename(false), (int) $config->attachStart, (int) $config->attachEnd), ENT_QUOTES, 'UTF-8'); ?>">
    <?php echo KunenaIcons::info(); ?>
</a>