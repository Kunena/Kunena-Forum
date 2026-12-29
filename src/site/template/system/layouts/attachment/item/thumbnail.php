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

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaLightbox;
use Kunena\Forum\Libraries\Icons\KunenaIcons;

$attachment = $this->attachment;

echo $this->subLayout('Widget/Lightbox');

$config = KunenaConfig::getInstance();

$attributesLink = $attachment->isImage() ? KunenaLightbox::attributes('gallery', $attachment->getUrl(false, false, false), $attachment->getFilename(false)) : '';
$attributesImg  = (int) $config->thumbHeight > 0 ? ' style="max-height: ' . (int) $config->thumbHeight . 'px;"' : '';

// No size for 0, which is no limit: the picture was 0 pixels high, nobody saw it.
$attributesSize = ((int) $config->thumbWidth > 0 ? ' width="' . (int) $config->thumbWidth . '"' : '')
    . ((int) $config->thumbHeight > 0 ? ' height="' . (int) $config->thumbHeight . '"' : '');

$name = $attachment->getUrl();

if ($attachment->isImage()) {
    ?>
    <a href="<?php echo $name; ?>"
       data-bs-toggle="tooltip" title="<?php echo $attachment->getShortName($config->attachStart, $config->attachEnd); ?>"<?php echo $attributesLink; ?>>
        <img loading=lazy src="<?php echo $name; ?>"<?php echo $attributesImg; ?><?php echo $attributesSize; ?> alt="<?php echo $attachment->getFilename(); ?>"/>
    </a>
    <?php
} else {
    ?>
    <a href="<?php echo $attachment->getUrl(); ?>"
       data-bs-toggle="tooltip" title="<?php echo $attachment->getShortName($config->attachStart, $config->attachEnd); ?>"<?php echo $attributesLink; ?>>
        <?php echo KunenaIcons::file(); ?>
    </a>
    <?php
}
