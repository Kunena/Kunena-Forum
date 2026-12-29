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

use Kunena\Forum\Libraries\Config\KunenaConfig;
use Kunena\Forum\Libraries\Html\KunenaLightbox;

$attachment = $this->attachment;

$name = preg_replace('/\.html/', '', $attachment->getUrl());

if (!$attachment->isImage()) {
    return;
}

$config = KunenaConfig::getInstance();

// No size for 0, which is no limit: the picture was 0 pixels high, nobody saw it.
$attributesSize = ((int) $config->thumbWidth > 0 ? ' width="' . (int) $config->thumbWidth . '"' : '')
    . ((int) $config->thumbHeight > 0 ? ' height="' . (int) $config->thumbHeight . '"' : '');

// The lightbox of Kunena, when the configuration enables it
if ($config->lightbox == 1) {
    echo $this->subLayout('Widget/Lightbox');

    $attributesLink = KunenaLightbox::attributes('gallery', $attachment->getUrl(false, false, false), $attachment->getFilename(false));
    // No height for "Maximum Image Height" 0, which is no limit: max-height:0px hid the picture.
    $attributesImg  = (int) $config->imageHeight > 0 ? ' style="max-height:' . (int) $config->imageHeight . 'px;"' : '';

    ?>
    <?php // A box around the whole image (kattach-imagelink): the tooltip goes above the image, not over it. ?>
    <a href="<?php echo $attachment->getUrl(); ?>" class="kattach-imagelink"
       data-bs-toggle="tooltip" title="<?php echo $attachment->getShortName($config->attachStart, $config->attachEnd); ?>"<?php echo $attributesLink; ?>>
        <img loading=lazy src="<?php echo $attachment->getUrl(); ?>"<?php echo $attributesImg; ?>
             width="<?php echo $attachment->width; ?>"
             height="<?php echo $attachment->height; ?>"
             alt="<?php echo $attachment->getFilename(); ?>"/>
    </a>
    <?php
} else {
    // The lightbox of the site template when the configuration chooses it (2): its attributes, as the thumbnails have them
    // (the value 2 gave a plain link). Nothing when the lightbox is off.
    $attributesLink = KunenaLightbox::attributes('gallery', $attachment->getUrl(false, false, false), $attachment->getFilename(false));
    ?>
    <a href="<?php echo $name; ?>" class="kattach-imagelink"
       data-bs-toggle="tooltip" title="<?php echo $attachment->getShortName($config->attachStart, $config->attachEnd); ?>"<?php echo $attributesLink; ?>>
        <img loading=lazy class="kmsimage" src="<?php echo $name; ?>"<?php echo $attributesSize; ?> alt="<?php echo $attachment->getFilename(); ?>"/>
    </a>
    <?php
}
