<?php

/**
 * Kunena Component
 *
 * @package         Kunena.Administrator.Template
 * @subpackage      Smilies
 *
 * @copyright       Copyright (C) 2008 - @currentyear@ Kunena Team. All rights reserved.
 * @license         https://www.gnu.org/copyleft/gpl.html GNU/GPL
 * @link            https://www.kunena.org
 **/

defined('_JEXEC') or die();

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\WebAsset\WebAssetManager;
use Kunena\Forum\Libraries\Factory\KunenaFactory;
use Kunena\Forum\Libraries\Route\KunenaRoute;
use Kunena\Forum\Libraries\Version\KunenaVersion;

$iconPath = json_encode(Uri::root(true) . '/');
$this->document->addScriptDeclaration(
    "document.addEventListener('DOMContentLoaded', function () {
	// The image which is chosen in the list.
	var list = document.getElementById('smiley_url');
	var image = document.getElementById('ksmiley-image');
	var show = function () {
		image.src = {$iconPath} + list.value;
	};

	if (!list || !image) {
		return;
	}

	list.addEventListener('change', show);

	// A new one has no image yet: the first of the list is chosen.
	if (!image.getAttribute('src')) {
		show();
	}
});"
);

/** @var WebAssetManager $wa */
$wa = $this->document->getWebAssetManager();
$wa->useScript('multiselect');

// A double click on "Save" of a new emoticon made two of them.
$this->document->addScript(Uri::root() . 'components/com_kunena/template/aurelia/assets/js/submitonce.js');
?>

<div id="kunena" class="container-fluid">
    <div class="row">
        <div id="j-main-container" class="col-md-12" role="main">
            <form action="<?php echo KunenaRoute::_('administrator/index.php?option=com_kunena') ?>" method="post"
                  id="adminForm" name="adminForm" data-kunena-submit-once>
                <input type="hidden" name="view" value="smilies"/>
                <input type="hidden" name="task" value="smiley.save"/>
                <?php if ($this->state->get('item.id')) :
                    ?><input type="hidden" name="smileyId"
                             value="<?php echo $this->state->get('item.id') ?>" /><?php
                endif; ?>
                <?php echo HTMLHelper::_('form.token'); ?>

                <fieldset>
                    <legend><?php echo !$this->state->get('item.id') ? Text::_('COM_KUNENA_EMOTICONS_NEW_SMILEY') : Text::_('COM_KUNENA_EMOTICONS_EDIT_SMILEY'); ?></legend>
                    <table class="table table-bordered table-striped">
                        <tr>
                            <td style="width: 20%">
                                <label for="ksmiley-code"><?php echo Text::_('COM_KUNENA_EMOTICONS_CODE'); ?></label>
                            </td>
                            <td style="width: 80%">
                                <input id="ksmiley-code" class="form-control" type="text" name="smileyCode" maxlength="12"
                                           value="<?php echo $this->escape((string) ($this->smileySelected->code ?? '')) ?>"/>
                                <img loading=lazy id="ksmiley-image"
                                     src="<?php echo isset($this->smileySelected) ? $this->escape(KunenaFactory::getTemplate()->getSmileyPath($this->smileySelected->location, true)) : '' ?>"
                                     alt="<?php echo $this->escape((string) ($this->smileySelected->code ?? 'smiley')) ?>"/>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <label for="smiley_url"><?php echo Text::_('COM_KUNENA_EMOTICONS_URL'); ?></label>
                            </td>
                            <td>
                                <?php echo $this->listSmileys; ?>
                            </td>
                        </tr>
                        <tr>
                            <td>
                                <label for="ksmiley-bar"><?php echo Text::_('COM_KUNENA_EMOTICONS_EMOTICONBAR'); ?></label>
                            </td>
                            <td>
                                <input id="ksmiley-bar" type="checkbox" name="smileyEmoticonBar" value="1"
                                        <?php echo ($this->smileySelected->emoticonbar ?? 0) == 1 ? 'checked="checked"' : ''; ?> />
                            </td>
                        </tr>
                    </table>
                </fieldset>
            </form>
        </div>
    </div>
    <div class="float-end small">
        <?php echo KunenaVersion::getLongVersionHTML(); ?>
    </div>
</div>
