<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Template.Aurelia
 * @subpackage      Layout.User
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

namespace Kunena\Forum\Site;

\defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Session\Session;
use Kunena\Forum\Libraries\Icons\KunenaIcons;
use Kunena\Forum\Libraries\Route\KunenaRoute;

Text::script('COM_KUNENA_GEN_REMOVE_AVATAR');
Text::script('JERROR_AN_ERROR_HAS_OCCURRED');
Text::script('COM_KUNENA_UPLOAD_ERROR_NOT_UPLOADED');
Text::script('COM_KUNENA_UPLOADED_LABEL_ERROR_REACHED_MAX_NUMBER_AVATAR');

// Add assets
$this->wa->registerAndUseStyle('kunena.upload', 'media/kunena/core/css/upload.css')
    ->registerAndUseScript('kunena.uploader', 'media/kunena/core/js/uploader.js')
    ->registerAndUseScript('upload.avatar', 'media/kunena/core/js/upload.avatar.js');

$this->doc->addScriptOptions('com_kunena.avatar_remove_url', KunenaRoute::_('index.php?option=com_kunena&view=user&task=removeavatar&format=json&' . Session::getFormToken() . '=1', false));
$this->doc->addScriptOptions('com_kunena.avatar_preload_url', KunenaRoute::_('index.php?option=com_kunena&view=user&task=loadavatar&format=json&' . Session::getFormToken() . '=1', false));
$this->doc->addScriptOptions('com_kunena.avatar_upload_url', KunenaRoute::_('index.php?option=com_kunena&view=user&task=upload&format=json&' . Session::getFormToken() . '=1', false));
$this->doc->addScriptOptions('com_kunena.avatar_gallery_url', KunenaRoute::_('index.php?option=com_kunena&view=user&task=galleryimages&format=json&' . Session::getFormToken() . '=1', false));
$this->doc->addScriptOptions('com_kunena.avatar_delete', KunenaIcons::delete());
?>
<h2 class="h3">
    <?php echo $this->headerText; ?>
</h2>

<!-- Placeholder to display errors messages or exception for attachments  -->
<div id="kavatars-message-container" aria-live="polite"></div>
<!-- End of placeholder -->

<table class="table table-bordered table-striped" role="presentation">

    <?php // The avatar which the member has, with its button "Remove avatar" (upload.avatar.js): with the gallery only it was not there. ?>
    <tr>
        <td colspan="2">
            <div id="files" class="files"></div>
            <input id="kunena_userid" type="hidden" value="<?php echo (int) $this->user->id; ?>"/>
        </td>
    </tr>

    <?php if ($this->config->allowAvatarUpload) : ?>
        <tr>
            <td>
                <label for="fileupload"><?php echo Text::_('COM_KUNENA_PROFILE_AVATAR_UPLOAD'); ?></label>
            </td>
            <td>
                    <span class="btn btn-outline-primary fileinput-button">
                        <?php echo KunenaIcons::plus(); ?>
                        <span><?php echo Text::_('COM_KUNENA_UPLOADED_LABEL_ADD_AVATAR_BUTTON') ?></span>
                        <!-- The file input field used as target for the file upload widget -->
                        <input id="fileupload" type="file" name="file" accept="image/*">
                        </span>

                <div id="dropzone">
                    <div class="dropzone">
                        <div class="default message">
                            <span id="klabel_info_drop_browse">
                                <?php echo Text::_('COM_KUNENA_UPLOADED_LABEL_DRAG_AND_DROP_OR_BROWSE') ?>
                            </span>
                        </div>
                    </div>
                </div>
                <div id="kattach-list"></div>
            </td>
        </tr>
    <?php endif; ?>

    <?php if ($this->config->allowAvatarGallery && ($this->galleryOptions || $this->galleryImages)) : ?>
        <tr>
            <td class="col-md-3">
                <label<?php echo $this->galleryOptions ? ' for="avatar_gallery_select"' : ''; ?>><?php echo Text::_('COM_KUNENA_PROFILE_AVATAR_GALLERY'); ?></label>
            </td>
            <td>

                <?php if ($this->galleryOptions) : ?>
                    <div>
                        <?php echo HTMLHelper::_(
                            'select.genericlist',
                            $this->galleryOptions,
                            'gallery',
                            '',
                            'value',
                            'text',
                            $this->gallery,
                            'avatar_gallery_select'
                        ); ?>
                    </div>
                <?php endif; ?>

                <ul id="gallery_list" class="thumbnails">

                    <?php foreach (($this->galleryImages ?: []) as $index => $image) : ?>
                        <li class="col-md-2">
                            <input type="radio" name="avatar_gallery" id="kavatar-gallery-<?php echo (int) $index ?>"
                                   value="<?php echo htmlspecialchars("gallery/{$image}", ENT_QUOTES, 'UTF-8'); ?>"/>
                            <label class="radio thumbnail" for="kavatar-gallery-<?php echo (int) $index ?>">
                                <img loading="lazy" src="<?php echo htmlspecialchars($this->galleryUri . '/' . implode('/', array_map(rawurlencode(...), explode('/', $image))), ENT_QUOTES, 'UTF-8'); ?>" alt="avatar"/>
                            </label>
                        </li>
                    <?php endforeach; ?>

                </ul>

            </td>
        </tr>
    <?php endif; ?>

</table>
